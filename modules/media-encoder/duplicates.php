<?php
defined('ABSPATH') || exit;

function wme_scan_entry(int $owner,int $id,string $kind,string $path,string $name): void {
    if (!$path || !is_file($path)) return;
    $bytes=wp_filesize($path);
    $relative=$kind==='vault'?'':wme_file_relative($path);
    $data=wp_json_encode(['path'=>$path,'name'=>$name,'stat'=>wme_file_stat($path),'relative'=>$relative]);
    $keyPath=DIRECTORY_SEPARATOR==='\\'?strtolower($path):$path;
    $stat=@stat($path);
    if ($stat && $stat['ino'] && $stat['nlink']>1) $keyPath='inode:'.$stat['dev'].':'.$stat['ino'];
    wme_job_add($owner,$kind,$id,hash('sha256',$keyPath),(int)$bytes,$data);
}

function wme_scan_step(int $owner,array &$job): void {
    global $wpdb;
    $table=wme_work_table();
    if ($job['phase']==='collect') {
        $ids=wme_find_media(['format'=>'files'],$job['cursor'],20,$job['ceiling']);
        foreach ($ids as $id) {
            if (!current_user_can('edit_post',$id)) continue;
            $path=wutm_media_local_file((string)get_attached_file($id));
            wme_scan_entry($owner,$id,'scan',$path,basename($path));
            foreach (array_unique(wme_image_files($path,(array)wp_get_attachment_metadata($id))) as $size) {
                if ($size!==$path) wme_scan_entry($owner,$id,'sizes',$size,basename($size));
            }
            foreach (get_post_meta($id,'_wutm_media_retired',false) as $relative) {
                if (wutm_media_local_file(wp_get_upload_dir()['basedir'].'/'.$relative)) continue;
                wme_job_add($owner,'retired',$id,hash('sha256',$relative),0,wp_json_encode(['relative'=>$relative,'name'=>basename($relative)]));
            }
            $retained=get_post_meta($id,'_wutm_media_retained',false);
            $legacy=get_post_meta($id,'_wutm_media_conversion',true);
            if ($path && !empty($legacy['original_kept']) && !empty($legacy['name']) && basename($legacy['name'])===$legacy['name']) {
                $retained[]=_wp_relative_upload_path(wme_wp_path(dirname($path).'/'.$legacy['name']));
            }
            foreach (array_unique($retained) as $relative) {
                $old=wutm_media_local_file(wp_get_upload_dir()['basedir'].'/'.$relative);
                if ($old && $old!==$path) wme_scan_entry($owner,$id,'retained',$old,basename($old));
            }
            $ref=get_post_meta($id,'_wutm_master',true);
            if (is_array($ref) && preg_match('/^[a-f0-9]{48}$/D',$ref['token']??'')) {
                wme_scan_entry($owner,$id,'vault',wme_archive_path($ref['token'],false),$ref['name']??'原圖');
            }
        }
        $job['visited']+=count($ids);
        if ($ids) $job['cursor']=end($ids);
        if (count($ids)<20) $job['phase']='hash';
        return;
    }
    $rows=$wpdb->get_results($wpdb->prepare("SELECT a.serial,a.pathkey,a.payload FROM $table a INNER JOIN {$wpdb->posts} p ON p.ID=a.attachment
        WHERE a.owner=%d AND a.kind='scan' AND p.post_mime_type LIKE 'image/%%'
        AND a.status='' AND a.bytes<=67108864 AND EXISTS (SELECT 1 FROM $table b INNER JOIN {$wpdb->posts} q ON q.ID=b.attachment WHERE b.owner=a.owner AND b.kind='scan' AND q.post_mime_type LIKE 'image/%%'
        AND b.bytes=a.bytes AND b.pathkey<>a.pathkey) ORDER BY a.serial LIMIT 4",$owner));
    if ($wpdb->last_error) throw new RuntimeException('候選檔案比對失敗');
    if (!$rows) { $job['phase']='done'; return; }
    $hashed=[];
    foreach ($rows as $row) {
        if (isset($hashed[$row->pathkey])) continue;
        $hashed[$row->pathkey]=true;
        $data=json_decode($row->payload,true);
        $path=wutm_media_local_file($data['path']??'');
        $digest=$path && $data['stat']===wme_file_stat($path) ? hash_file('sha256',$path) : '';
        if ($digest && $data['stat']!==wme_file_stat($path)) $digest='';
        if ($wpdb->update($table,['digest'=>$digest?:'','status'=>$digest?'hashed':'changed'],['owner'=>$owner,'kind'=>'scan','pathkey'=>$row->pathkey])===false) throw new RuntimeException('無法保存比對結果');
        $job['hashed']=($job['hashed']??0)+1;
    }
}

function wme_scan_results(int $owner,string $group,string $after): array {
    global $wpdb;
    $table=wme_work_table();
    $condition=$wpdb->prepare('owner=%d',$owner);
    $counts=[];
    foreach (['scan','sizes','retained','vault','total'] as $kind) {
        $scope=$kind==='total'?"kind IN ('scan','sizes','retained','vault')":$wpdb->prepare('kind=%s',$kind);
        $result=$wpdb->get_row("SELECT COUNT(*) AS files,COALESCE(SUM(bytes),0) AS bytes FROM
           (SELECT pathkey,MAX(bytes) AS bytes FROM $table WHERE $condition AND $scope GROUP BY pathkey) AS distinct_files",ARRAY_A);
        $result['attachments']=(int)$wpdb->get_var("SELECT COUNT(DISTINCT attachment) FROM $table WHERE $condition AND $scope");
        $counts[$kind]=$result;
    }
    $kind=['shared'=>'scan','equal'=>'scan','retained'=>'retained','article'=>'retained','retired'=>'retired','vault'=>'vault'][$group]??'scan';
    $by=$group==='equal'?'digest':'pathkey';
    $having=$group==='equal'?' HAVING COUNT(DISTINCT pathkey)>1':($group==='shared'?' HAVING COUNT(DISTINCT attachment)>1':'');
    $keys=$wpdb->get_col($wpdb->prepare("SELECT $by FROM $table WHERE $condition AND kind=%s AND $by>%s GROUP BY $by $having ORDER BY $by LIMIT 6",$kind,$after));
    $groups=[];
    foreach (array_slice($keys,0,5) as $key) {
        $members=$wpdb->get_results($wpdb->prepare("SELECT serial,attachment,bytes,payload FROM $table WHERE $condition AND kind=%s AND $by=%s ORDER BY attachment LIMIT 21",$kind,$key));
        $groupRows=[];
        foreach (array_slice($members,0,20) as $member) {
            $id=(int)$member->attachment;
            if (!current_user_can('edit_post',$id)) continue;
            $data=json_decode($member->payload,true);
            $groupRows[]=['id'=>$id,'name'=>$data['name'],'bytes'=>(int)$member->bytes,'date'=>get_post_field('post_date',$id),
                'thumb'=>wp_get_attachment_image_url($id,'thumbnail'),'edit'=>get_edit_post_link($id,'raw'),
                'kind'=>$kind,'file_id'=>(int)$member->serial,'format'=>strtoupper(pathinfo($data['name'],PATHINFO_EXTENSION))];
        }
        $stat=$wpdb->get_row($wpdb->prepare("SELECT COUNT(*) AS files,COALESCE(SUM(bytes),0) AS bytes FROM
            (SELECT pathkey,MAX(bytes) AS bytes FROM $table WHERE $condition AND kind=%s AND $by=%s GROUP BY pathkey) AS grouped_files",$kind,$key),ARRAY_A);
        $groups[]=['key'=>$key,'rows'=>$groupRows,'more'=>count($members)>20,'files'=>(int)$stat['files'],'bytes'=>(int)$stat['bytes']];
    }
    return ['groups'=>$groups,'more'=>count($keys)>5,'next'=>$groups?end($groups)['key']:'','totals'=>$counts];
}

/** Reference checks are opt-in and limited to a single displayed result. */
function wme_scan_references(int $owner,int $serial): array {
    global $wpdb;
    $table=wme_work_table();
    $entry=$wpdb->get_row($wpdb->prepare("SELECT attachment,kind,payload FROM $table WHERE owner=%d AND serial=%d AND kind IN ('scan','retained','vault')",$owner,$serial));
    if (!$entry || !current_user_can('edit_post',(int)$entry->attachment)) throw new RuntimeException('找不到可查看的媒體');
    $id=(int)$entry->attachment;
    $data=json_decode($entry->payload,true);
    $references=[];
    if ($entry->kind==='scan') {
        $references=$wpdb->get_col($wpdb->prepare("SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE (meta_key='_thumbnail_id' AND meta_value=%s)
                 OR (meta_key='_product_image_gallery' AND FIND_IN_SET(%d,meta_value)) LIMIT 20",(string)$id,$id));
    }
    $urls=[];
    if ($entry->kind!=='vault' && !empty($data['path'])) {
        $relative=_wp_relative_upload_path(wme_wp_path($data['path']));
        $urls=$wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type<>'attachment' AND post_content LIKE %s LIMIT 20",'%'.$wpdb->esc_like($relative).'%'));
    }
    $links=[];
    foreach (array_unique(array_merge($references,$urls)) as $ref) {
        if (!current_user_can('edit_post',(int)$ref)) continue;
        $links[]=['title'=>get_the_title($ref)?:'#'.$ref,'url'=>get_edit_post_link($ref,'raw'),
            'source'=>in_array($ref,$references,true)?'精選圖片或商品圖庫':'文章內容含檔案路徑'];
    }
    return ['references'=>$links];
}
