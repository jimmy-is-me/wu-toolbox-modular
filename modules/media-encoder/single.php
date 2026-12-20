<?php
defined('ABSPATH') || exit;

function wme_single_allowed(int $id): bool {
    return current_user_can('upload_files') && current_user_can('edit_post',$id) &&
        in_array(get_post_mime_type($id),['image/jpeg','image/png','image/webp'],true);
}

function wme_single_markup(int $id): string {
    if (!wme_single_allowed($id)) return '';
    $initial=['row'=>wutm_media_library_row($id),'webp'=>wutm_media_get_system_status()['supported']];
    return '<div class="wme-single" data-id="'.esc_attr((string)$id).'" data-initial="'.esc_attr(wp_json_encode($initial)).'"><button type="button" class="button" data-wme-single="inspect">重新讀取狀態</button><div aria-live="polite"></div></div>';
}

add_filter('attachment_fields_to_edit',static function($fields,$post){
    $markup=wme_single_markup((int)$post->ID);
    if ($markup) $fields['wme_single']=['label'=>'媒體編碼器','input'=>'html','html'=>$markup];
    return $fields;
},10,2);

add_action('attachment_submitbox_misc_actions',static function(){
    global $post;
    echo '<div id="wme-attachment" class="misc-pub-section">'.wme_single_markup((int)$post->ID).'</div>';
});

add_filter('media_row_actions',static function($actions,$post){
    if (wme_single_allowed((int)$post->ID)) {
        $url=get_edit_post_link($post->ID,'raw');
        if ($url) $actions['wme_single']='<a href="'.esc_url($url.'#wme-attachment').'">圖片處理</a>';
    }
    return $actions;
},10,2);

add_action('admin_enqueue_scripts',static function($hook=''){
    if (!current_user_can('upload_files')) return;
    if ($hook!=='upload.php' && ($hook!=='post.php' || get_current_screen()->post_type!=='attachment')) return;
    wp_enqueue_style('wme-single',plugins_url('single.css',__FILE__),[],WUTM_VERSION);
    wp_enqueue_script('wme-single',plugins_url('single.js',__FILE__),[],WUTM_VERSION,true);
    wp_add_inline_script('wme-single','window.wmeSingle='.wp_json_encode([
        'url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('wme_single'),
        'batch'=>admin_url('admin.php?page=wu-media-encoder&tab=library'),
        'manage'=>current_user_can('manage_options'),
    ]).';','before');
});

add_action('wp_ajax_wme_single',static function(){
    check_ajax_referer('wme_single','nonce');
    $id=absint(wme_job_input('id'));
    if ($id<1 || !current_user_can('upload_files') || !current_user_can('edit_post',$id) || get_post_type($id)!=='attachment') {
        wp_send_json_error(['message'=>'沒有編輯此附件的權限'],403);
    }
    $action=wme_job_input('operation');
    if (!in_array($action,['inspect','verify','stamp','remove','restore','convert'],true)) wp_send_json_error(['message'=>'不支援此操作'],400);
    $result=null;
    if ($action==='verify') {
        $stamp=get_post_meta($id,'_wutm_stamp',true);
        $file=wutm_media_local_file((string)get_attached_file($id));
        try {
            wme_original((array)get_post_meta($id,'_wutm_master',true));
            if (!$file || !is_array($stamp) || ($stamp['digest']??'')!==hash_file('sha256',$file)) throw new RuntimeException('目前圖片與處理紀錄不符');
            $stamp['stat']=wme_file_stat($file);
            $stamp['legacy_verified']=true;
            update_post_meta($id,'_wutm_stamp',$stamp);
            $result=['status'=>'verified','message'=>'目前圖片及原圖備份驗證成功'];
        } catch (Throwable $e) { $result=['status'=>'failed','message'=>wme_reason($e)]; }
    } elseif ($action!=='inspect') $result=wme_run_media_task($id,$action);
    wp_send_json_success(['row'=>wutm_media_library_row($id),'result'=>$result,'attachment'=>$result && $result['status']==='success'?wp_prepare_attachment_for_js($id):null,
        'webp'=>wutm_media_get_system_status()['supported']]);
});
