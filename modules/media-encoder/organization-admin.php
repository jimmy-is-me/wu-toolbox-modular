<?php
defined('ABSPATH') || exit;

add_action('wp_ajax_wme_organize',static function(): void {
    if (!current_user_can('manage_options') || !current_user_can('upload_files')) wp_send_json_error(['message'=>'權限不足'],403);
    check_ajax_referer('wutm_media_admin','nonce');
    global $wpdb;
    $owner=get_current_user_id();
    $serial=absint(wme_job_input('file_id'));
    $command=wme_job_input('command');
    $job=get_option('wme_job_scan_'.$owner,[]);
    if (($job['phase']??'')!=='done' || !hash_equals($job['token'],wme_job_input('token'))) {
        wp_send_json_error(['message'=>'掃描資料已更新，請重新載入結果'],409);
    }
    $lock='wutm_media_'.md5(DB_NAME.$wpdb->prefix);
    if ((string)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)',$lock))!=='1') {
        wp_send_json_error(['message'=>'其他圖片正在處理，請稍後再試'],409);
    }
    $result=[];
    $error='';
    try {
        $row=wme_retained_entry($owner,$serial);
        $id=(int)$row['attachment'];
        $leaf=basename($row['relative']);
        if ($command==='articles') $result=wme_article_report($id,$leaf,absint(wme_job_input('after')));
        elseif (in_array($command,['apply','undo'],true)) {
            $result=wme_apply_article($id,absint(wme_job_input('post_id')),$leaf,wme_job_input('approval'),$command==='undo');
            $result+=wme_article_report($id,$leaf);
        } elseif ($command==='preview') $result=wme_cleanup_report($owner,$serial,$row);
        elseif (in_array($command,['cleanup','restore'],true)) {
            if ($command==='cleanup' && wme_job_input('confirm_copy')!=='1') throw new RuntimeException('請先下載復原副本');
            $result=wme_cleanup_mutate($serial,$row,wme_job_input('approval'),$command==='restore');
            // Refresh capacity without requiring a full re-scan. A fresh scan also reconciles these records.
            $table=wme_work_table();
            $relative=$row['relative'];
            $payload=wp_json_encode(['relative'=>$relative,'name'=>$leaf]);
            $kind=$command==='cleanup'?'retired':'retained';
            $bytes=$command==='cleanup'?0:$result['bytes'];
            $path=wutm_media_local_file(wp_get_upload_dir()['basedir'].'/'.$relative);
            $keyPath=$path?(DIRECTORY_SEPARATOR==='\\'?strtolower($path):$path):$relative;
            $wpdb->delete($table,['serial'=>$serial,'owner'=>$owner]);
            wme_job_add($owner,$kind,$id,hash('sha256',$keyPath),$bytes,$payload);
        } else throw new RuntimeException('不支援此操作');
    } catch (Throwable $e) {
        $error=$e instanceof RuntimeException?$e->getMessage():'操作失敗，請重新整理結果';
    } finally {
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));
    }
    if ($error) wp_send_json_error(['message'=>$error],409);
    wp_send_json_success($result);
});
