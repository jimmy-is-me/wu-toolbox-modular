<?php
defined('ABSPATH') || exit;

function wme_work_table(): string {
    global $wpdb;
    return $wpdb->prefix.'wme_work';
}

function wme_work_install(): void {
    global $wpdb;
    if (get_option('wme_work_schema') === '1') return;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $table=wme_work_table();
    dbDelta("CREATE TABLE $table (
      serial bigint unsigned NOT NULL AUTO_INCREMENT,
      owner bigint unsigned NOT NULL,
      kind varchar(10) NOT NULL,
      attachment bigint unsigned NOT NULL,
      pathkey char(64) NOT NULL DEFAULT '',
      bytes bigint unsigned NOT NULL DEFAULT 0,
      digest char(64) NOT NULL DEFAULT '',
      status varchar(12) NOT NULL DEFAULT '',
      payload text NOT NULL,
      PRIMARY KEY  (serial),
      UNIQUE KEY item (owner,kind,attachment,pathkey),
      KEY lookup (owner,kind,status,serial),
      KEY size_lookup (owner,kind,bytes),
      KEY digest_lookup (owner,kind,digest,pathkey)
    ) ".$wpdb->get_charset_collate().';');
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))!==$table) throw new RuntimeException('無法建立媒體工作資料表');
    update_option('wme_work_schema','1',false);
}

function wme_job_input(string $key): string {
    return isset($_POST[$key]) && is_string($_POST[$key]) ? sanitize_text_field(wp_unslash($_POST[$key])) : '';
}

function wme_unchanged_stamp_message(): string {
    return '目前浮水印已套用，略過重複壓縮';
}

function wme_find_media(array $filter, int $cursor, int $limit, int $ceiling = PHP_INT_MAX): array {
    global $wpdb;
    $where=$wpdb->prepare("post_type='attachment' AND post_status IN ('inherit','private','publish') AND ID<=%d",$ceiling);
    if ($cursor) $where.=$wpdb->prepare(' AND ID<%d',$cursor);
    $formats=['jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','gif'=>'image/gif'];
    $format=$filter['format']??'';
    if ($format==='ready') $where.=" AND post_mime_type IN ('image/jpeg','image/png')";
    elseif (isset($formats[$format])) $where.=$wpdb->prepare(' AND post_mime_type=%s',$formats[$format]);
    elseif ($format !== 'files') $where.=" AND post_mime_type LIKE 'image/%'";
    if (!empty($filter['q'])) {
        $pattern='%'.$wpdb->esc_like($filter['q']).'%';
        $where.=$wpdb->prepare(" AND (post_title LIKE %s OR ID IN (SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key='_wp_attached_file' AND meta_value LIKE %s))",$pattern,$pattern);
    }
    $ids=array_map('intval',$wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE $where ORDER BY ID DESC LIMIT ".(int)$limit));
    if ($wpdb->last_error) throw new RuntimeException('無法查詢媒體');
    if ($ids) _prime_post_caches($ids,false,true);
    return $ids;
}

function wme_matches_state(int $id, array $filter, ?array $profile=null): bool {
    if (!current_user_can('edit_post',$id)) return false;
    return empty($filter['status']) || wme_state($id,wutm_media_local_file((string)get_attached_file($id)),$profile)['status']===$filter['status'];
}

function wme_job_add(int $owner, string $kind, int $attachment, string $pathkey='', int $bytes=0, string $payload=''): void {
    global $wpdb;
    $table=wme_work_table();
    if ($wpdb->query($wpdb->prepare("INSERT IGNORE INTO $table (owner,kind,attachment,pathkey,bytes,payload) VALUES (%d,%s,%d,%s,%d,%s)",$owner,$kind,$attachment,$pathkey,$bytes,$payload))===false) {
        throw new RuntimeException('無法保存工作項目');
    }
}

function wme_run_media_task(int $id, string $operation, ?array $snapshot=null): array {
    if (current_user_can('edit_post',$id) && $operation==='convert' && get_post_mime_type($id)==='image/webp') {
        return ['status'=>'skipped','message'=>'已是 WebP'];
    }
    $result=wutm_media_convert_attachment($id,false,$operation,$snapshot);
    $code=is_wp_error($result)?$result->get_error_code():'';
    $status=$code===''?'success':(in_array($code,['same','excluded','media_format','media_skip','font_missing'],true)?'skipped':'failed');
    $message=$code===''?'處理完成':$result->get_error_message();
    if ($code!=='media_busy' && current_user_can('edit_post',$id)) {
        wme_attempt($id,$operation,$status,$message);
        wme_log($id,$operation,$message);
    }
    return ['status'=>$status,'message'=>$message,'code'=>$code];
}

function wme_batch_step(int $owner, array &$job): void {
    global $wpdb;
    $table=wme_work_table();
    if ($job['action']==='stamp' && trim($job['settings']['text'])!=='') {
        try {
            $font=wme_require_font($job['settings']);
            $expected=$job['settings']['_assets']['font']??'';
            if ($expected && !hash_equals($expected,wme_font_digest($font,true))) {
                throw new WmeFontUnavailable('字型與這批工作建立時不同。請復原原字型後繼續，或取消並用新設定建立工作');
            }
        } catch (WmeFontUnavailable $error) {
            $job['paused']=true;
            $job['notice']=$error->getMessage();
            return;
        }
    }
    unset($job['notice']);
    if ($job['phase']==='collect') {
        $ids=wme_find_media($job['filter'],$job['cursor'],40,$job['ceiling']);
        foreach ($ids as $id) {
            if (wme_matches_state($id,$job['filter'],$job['settings'])) wme_job_add($owner,'batch',$id);
        }
        if ($ids) $job['cursor']=end($ids);
        if (count($ids)<40) $job['phase']='ready';
        return;
    }
    // If PHP stopped during processing, do not blindly replay a file mutation.
    $wpdb->query($wpdb->prepare("UPDATE $table SET status='uncertain',payload='上次請求中斷，請先檢查附件結果再重試' WHERE owner=%d AND kind='batch' AND status='running'",$owner));
    $item=$wpdb->get_row($wpdb->prepare("SELECT serial,attachment FROM $table WHERE owner=%d AND kind='batch' AND status='' ORDER BY serial LIMIT 1",$owner));
    if (!$item) { $job['phase']='done'; return; }
    if ($wpdb->update($table,['status'=>'running'],['serial'=>$item->serial])!==1) throw new RuntimeException('無法鎖定工作項目');
    $result=wme_run_media_task((int)$item->attachment,$job['action'],$job['settings']);
    $status=($result['code']??'')==='media_busy'?'':$result['status'];
    if ($wpdb->update($table,['status'=>$status,'payload'=>$result['message']],['serial'=>$item->serial])===false) throw new RuntimeException('無法儲存處理結果');
}

function wme_jobs_ajax(): void {
    if (!current_user_can('manage_options') || !current_user_can('upload_files')) wp_send_json_error(['message'=>'權限不足'],403);
    check_ajax_referer('wutm_media_admin','nonce');
    global $wpdb;
    $owner=get_current_user_id();
    $kind=wme_job_input('kind')==='scan'?'scan':'batch';
    $key='wme_job_'.$kind.'_'.$owner;
    $lock='wme_job_'.md5(DB_NAME.$wpdb->prefix.$key);
    if ((string)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)',$lock))!=='1') wp_send_json_success(['busy'=>true]);
    $output=[];
    $error='';
    try {
        wme_work_install();
        $table=wme_work_table();
        $job=get_option($key,[]);
        $command=wme_job_input('command');
        if ($command==='start') {
            if ($job && !in_array($job['phase'],['done','cancelled'],true)) throw new RuntimeException('請先完成或取消目前工作');
            $action=wme_job_input('task');
            if ($kind==='batch' && !in_array($action,['convert','stamp','remove','clean','restore'],true)) throw new RuntimeException('不支援此操作');
            $selected=array_slice(array_unique(array_filter(array_map('absint',explode(',',wme_job_input('ids'))))),0,20);
            $all=wme_job_input('all')==='1';
            if ($kind==='batch' && !$all && !$selected) throw new RuntimeException('請先選取圖片');
            $settings=$kind==='batch'?wme_profile():[];
            if ($kind==='batch') {
                if ($action==='stamp' && trim($settings['text'])!=='') wme_require_font($settings);
                $settings['_assets']=wme_assets($settings,true);
                $settings['_variables']=wme_variables(0);
                unset($settings['_variables']['{author}']);
            }
            $wpdb->delete($table,['owner'=>$owner,'kind'=>$kind]);
            if ($kind==='scan') {
                $wpdb->delete($table,['owner'=>$owner,'kind'=>'retained']);
                $wpdb->delete($table,['owner'=>$owner,'kind'=>'vault']);
                $wpdb->delete($table,['owner'=>$owner,'kind'=>'sizes']);
                $wpdb->delete($table,['owner'=>$owner,'kind'=>'retired']);
            }
            $job=['token'=>wp_generate_uuid4(),'phase'=>$kind==='scan'||$all?'collect':'ready','paused'=>false,'action'=>$action,'settings'=>$settings,
                'cursor'=>0,'ceiling'=>(int)$wpdb->get_var("SELECT MAX(ID) FROM {$wpdb->posts}"),
                'filter'=>['q'=>wme_job_input('q'),'format'=>wme_job_input('format'),'status'=>wme_job_input('status')],
                'all'=>$all,'visited'=>0,'inventory_version'=>1];
            if ($kind==='batch' && !$all) foreach ($selected as $id) {
                if (current_user_can('edit_post',$id)) wme_job_add($owner,'batch',$id);
            }
        } elseif ($job) {
            if (!in_array($command,['status','results','references'],true) && wme_job_input('token')!==$job['token']) throw new RuntimeException('此工作已更新，請重新載入狀態');
            if ($command === 'clear') {
                if ($kind !== 'batch' || $job['phase'] !== 'done') throw new RuntimeException('只能清除已完成的批次工作紀錄');
                if ($wpdb->delete($table, ['owner' => $owner, 'kind' => 'batch']) === false) throw new RuntimeException('無法清除批次工作結果，請重試');
                if (!delete_option($key)) throw new RuntimeException('未能清除工作摘要，請重新載入後重試');
                $job = [];
            }
        }
        if ($job && $command !== 'start') {
            if ($command==='pause') $job['paused']=true;
            if ($command==='resume' && !in_array($job['phase'],['done','cancelled'],true)) {
                $job['paused']=false;
                if ($job['phase']==='ready') $job['phase']='run';
            }
            if ($command==='cancel' && $job['phase']!=='done') $job['phase']='cancelled';
            if ($command==='retry' && $kind==='batch' && in_array($job['phase'],['done','cancelled'],true)) {
                $id=absint(wme_job_input('id'));
                if (!$id || !current_user_can('edit_post',$id)) throw new RuntimeException('請先選擇可編輯的失敗附件');
                $wpdb->query($wpdb->prepare("UPDATE $table SET status='cancelled' WHERE owner=%d AND kind='batch' AND status=''",$owner));
                $count=$wpdb->query($wpdb->prepare("UPDATE $table SET status='' WHERE owner=%d AND kind='batch' AND attachment=%d AND status IN ('failed','uncertain')",$owner,$id));
                if (!$count) throw new RuntimeException('此項目無法重試');
                $job['phase']='run';
                $job['paused']=false;
            }
            if ($command==='step' && !$job['paused'] && in_array($job['phase'],['collect','run','hash'],true)) {
                if ($kind==='batch') wme_batch_step($owner,$job);
                else wme_scan_step($owner,$job);
            }
        }
        if ($job) {
            if (!in_array($command,['status','results','references'],true)) update_option($key,$job,false);
            $output=['token'=>$job['token'],'phase'=>$job['phase'],'paused'=>$job['paused'],'notice'=>$job['notice']??'','all'=>$job['all'],'visited'=>$job['visited'],'hashed'=>$job['hashed']??0,'cursor'=>$job['cursor']];
            if ($kind==='batch') {
                $output['counts']=$wpdb->get_results($wpdb->prepare("SELECT status,COUNT(*) AS qty FROM $table WHERE owner=%d AND kind='batch' GROUP BY status",$owner),ARRAY_A);
                $after=absint(wme_job_input('after'));
                if ($command!=='step' || in_array($job['phase'],['done','cancelled'],true)) {
                    $repeated = wme_unchanged_stamp_message();
                    $output['unchangedStamp'] = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE owner=%d AND kind='batch' AND status='skipped' AND payload=%s", $owner, $repeated));
                    $output['errors']=$wpdb->get_results($wpdb->prepare("SELECT serial,attachment,payload,status FROM $table WHERE owner=%d AND kind='batch' AND status IN ('failed','uncertain','skipped') AND NOT (status='skipped' AND payload=%s) AND serial>%d ORDER BY serial LIMIT 21",$owner,$repeated,$after),ARRAY_A);
                }
            } elseif ($job['phase']==='done' && $command==='references') {
                $output+=wme_scan_references($owner,absint(wme_job_input('file_id')));
            } elseif ($job['phase']==='done' && $command==='results') {
                $output+=wme_scan_results($owner,wme_job_input('group'),wme_job_input('after'));
                $output['inventoryComplete']=!empty($job['inventory_version']);
            }
        }
    } catch (Throwable $failure) { $error=wme_reason($failure); }
    finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock)); }
    if ($error) wp_send_json_error(['message'=>$error],400);
    wp_send_json_success($output);
}
add_action('wp_ajax_wme_jobs','wme_jobs_ajax');
