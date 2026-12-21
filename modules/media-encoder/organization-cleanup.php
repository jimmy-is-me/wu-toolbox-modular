<?php
defined('ABSPATH') || exit;

function wme_retained_entry(int $owner, int $serial): array {
    global $wpdb;
    $table=wme_work_table();
    $row=$wpdb->get_row($wpdb->prepare("SELECT attachment,payload,bytes,kind FROM $table
        WHERE owner=%d AND serial=%d AND kind IN ('retained','retired')",$owner,$serial),ARRAY_A);
    $id=(int)($row['attachment']??0);
    if (!$id || get_post_type($id)!=='attachment' || !current_user_can('edit_post',$id)) throw new RuntimeException('找不到可管理的保留檔案');
    $data=json_decode($row['payload'],true);
    $relative=$data['relative']??'';
    if (!$relative && !empty($data['path'])) {
        $existing=wutm_media_local_file($data['path']);
        if ($existing) $relative=wme_file_relative($existing);
    }
    if (!$relative || str_contains($relative,'\\') || preg_match('~(^|/)(?:\.|\.\.)(?:/|$)|^/|:~',$relative)) throw new RuntimeException('檔案位置無法確認');
    $history=array_column((array)get_post_meta($id,'_wutm_media_source',false),null,'file');
    $row['relative']=$relative;
    $row['path']=wutm_media_local_file(wp_get_upload_dir()['basedir'].'/'.$relative);
    if ($row['path'] && wme_file_relative($row['path'])!==$relative) throw new RuntimeException('舊檔位置已被重新指向');
    $row['sha']=$history[$relative]['sha']??'';
    return $row;
}

/** Search within the site's active stored content. Revisions and recovery records are excluded. */
function wme_cleanup_reference(string $relative): bool {
    global $wpdb;
    $leaf=basename($relative);
    $raw='%'.$wpdb->esc_like($leaf).'%';
    $encoded='%'.$wpdb->esc_like(rawurlencode($leaf)).'%';
    $queries=[
        $wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type NOT IN ('attachment','revision')
            AND (post_content LIKE %s OR post_content LIKE %s OR post_excerpt LIKE %s OR post_excerpt LIKE %s) LIMIT 1",$raw,$encoded,$raw,$encoded),
        $wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key NOT IN
            ('_wutm_media_retained','_wutm_media_source','_wutm_media_retired','_wutm_media_conversion','_wutm_master')
            AND meta_key NOT LIKE %s AND (meta_value LIKE %s OR meta_value LIKE %s) LIMIT 1",$wpdb->esc_like('_wme_article_undo_').'%',$raw,$encoded),
        $wpdb->prepare("SELECT option_id FROM {$wpdb->options} WHERE option_name<>%s
            AND option_name NOT LIKE %s AND option_name NOT LIKE %s AND (option_value LIKE %s OR option_value LIKE %s) LIMIT 1",
            'wutm_media_recent',$wpdb->esc_like('_transient_').'%',$wpdb->esc_like('_site_transient_').'%',$raw,$encoded),
    ];
    foreach ($queries as $query) {
        if ($wpdb->get_var($query) || $wpdb->last_error) return true;
    }
    return false;
}

function wme_cleanup_reason(array $row): string {
    $id=(int)$row['attachment'];
    $path=$row['path'];
    if (!$path) return '舊檔不存在，請確認是否已清理';
    if (wp_filesize($path)>16777216) return '舊檔超過個別下載與復原的安全容量';
    if (!in_array($row['relative'],get_post_meta($id,'_wutm_media_retained',false),true)) return '缺少可驗證的保留紀錄';
    $source=wutm_media_local_file((string)get_attached_file($id));
    $meta=(array)wp_get_attachment_metadata($id);
    if (!$source || in_array($path,wme_image_files($source,$meta),true) || wme_shared_file($path,$id)) return '仍是目前主圖或縮圖，或與其他附件共用';
    if (!preg_match('/\.(jpe?g|png|gif|webp)$/iD',$path) || !$row['sha'] || !hash_equals($row['sha'],hash_file('sha256',$path)?:'')) return '缺少舊檔完整性紀錄，或檔案已被其他工具改動';
    $stat=@stat($path);
    if (!$stat || $stat['nlink']>1) return '檔案有其他硬連結或無法確認實體狀態';
    if (wme_cleanup_reference($row['relative'])) return '仍有已知引用，或查詢無法完成';
    $stamp=get_post_meta($id,'_wutm_stamp',true);
    if (empty($stamp['digest']) || !hash_equals($stamp['digest'],hash_file('sha256',$source)?:'')) return '目前主圖無法通過處理後完整性驗證';
    try {
        $ref=get_post_meta($id,'_wutm_master',true);
        if (!is_array($ref) || empty($ref['token']) || empty($ref['sha'])) return '私人原圖備份缺失或驗證失敗';
        $backup=wme_original($ref);
        if (!@getimagesizefromstring($backup)) return '私人備份無法辨識為圖片';
    } catch (Throwable $e) {
        return '私人原圖備份缺失或驗證失敗';
    }
    return '';
}

function wme_cleanup_report(int $owner, int $serial, array $row): array {
    $reason=wme_cleanup_reason($row);
    $action='wme_cleanup_'.$serial.'_'.$row['sha'];
    return ['reason'=>$reason,'approval'=>$reason?'':wp_create_nonce($action),
        'download'=>!$reason?add_query_arg(['action'=>'wme_download_retained','file_id'=>$serial,'_wpnonce'=>wp_create_nonce('wme_download_'.$serial)],admin_url('admin-post.php')):'',
        'restorable'=>!$row['path'] && in_array($row['relative'],get_post_meta((int)$row['attachment'],'_wutm_media_retired',false),true)];
}

function wme_cleanup_mutate(int $serial, array $row, string $approval, bool $restore): array {
    $id=(int)$row['attachment'];
    $relative=$row['relative'];
    if ($restore) {
        if (!in_array($relative,get_post_meta($id,'_wutm_media_retired',false),true) || !$row['sha'] || $row['path']) throw new RuntimeException('沒有可復原的清理紀錄，或原網址已存在檔案');
        $file=$_FILES['recovery']??[];
        $temp=$file['tmp_name']??'';
        if (!preg_match('/\.(jpe?g|png|gif|webp)$/iD',$relative) || !is_string($temp) || !is_uploaded_file($temp) || filesize($temp)>16777216
            || !hash_equals($row['sha'],hash_file('sha256',$temp)?:'')) throw new RuntimeException('請上傳清理前下載的相同檔案');
        $uploads=wp_get_upload_dir()['basedir'];
        $dir=realpath(dirname($uploads.'/'.$relative));
        $root=realpath($uploads);
        if (!$dir || !$root || !str_starts_with(trailingslashit(wp_normalize_path($dir)),trailingslashit(wp_normalize_path($root)))) {
            throw new RuntimeException('原上傳目錄不存在或超出允許範圍');
        }
        $target=$dir.'/'.basename($relative);
        if (is_link($target)) throw new RuntimeException('原網址已被佔用');
        $data=file_get_contents($temp);
        if ($data===false || !($out=@fopen($target,'xb'))) throw new RuntimeException('無法建立復原檔案');
        try { $written=fwrite($out,$data); } finally { fclose($out); }
        if ($written!==strlen($data) || hash_file('sha256',$target)!==$row['sha']) {
            unlink($target);
            throw new RuntimeException('復原檔案寫入失敗');
        }
        delete_post_meta($id,'_wutm_media_retired',$relative);
        return ['message'=>'舊網址的檔案已復原','bytes'=>strlen($data)];
    }
    if (!wp_verify_nonce($approval,'wme_cleanup_'.$serial.'_'.$row['sha'])) throw new RuntimeException('請先預覽清理');
    $reason=wme_cleanup_reason($row);
    if ($reason) throw new RuntimeException($reason);
    if (!add_post_meta($id,'_wutm_media_retired',$relative,false)) throw new RuntimeException('無法記錄清理與復原資料');
    $bytes=(int)wp_filesize($row['path']);
    if (!hash_equals($row['sha'],hash_file('sha256',$row['path'])?:'')) {
        delete_post_meta($id,'_wutm_media_retired',$relative);
        throw new RuntimeException('清理前檔案已變更');
    }
    $deleted=wp_delete_file($row['path']);
    clearstatcache(true,$row['path']);
    if (!$deleted || is_file($row['path'])) {
        delete_post_meta($id,'_wutm_media_retired',$relative);
        throw new RuntimeException('主機未能清理檔案');
    }
    return ['message'=>'已清理公開舊檔。需要復原時請上傳先前下載的副本。','bytes'=>$bytes];
}

add_action('admin_post_wme_download_retained',static function(): void {
    if (!current_user_can('manage_options') || !current_user_can('upload_files')) wp_die('權限不足','媒體編碼器',['response'=>403]);
    $serial=absint($_GET['file_id']??0);
    check_admin_referer('wme_download_'.$serial);
    try {
        $row=wme_retained_entry(get_current_user_id(),$serial);
        if ($reason=wme_cleanup_reason($row)) throw new RuntimeException($reason);
        $path=$row['path'];
        $data=file_get_contents($path);
        if (!$data || !hash_equals($row['sha'],hash('sha256',$data))) throw new RuntimeException('檔案已變更，請重新檢查');
    } catch (Throwable $e) {
        wp_die(esc_html($e->getMessage()),'媒體編碼器',['response'=>409]);
    }
    nocache_headers();
    header('Content-Type: application/octet-stream');
    header('X-Content-Type-Options: nosniff');
    header("Content-Disposition: attachment; filename*=UTF-8''".rawurlencode(basename($path)));
    header('Content-Length: '.strlen($data));
    echo $data;
    exit;
});
