<?php
defined('ABSPATH') || exit;

function wme_file_stat(string $path): array {
    if (!$path) return [];
    clearstatcache(true, $path);
    $stat = @stat($path);
    return $stat ? [$stat['size'], $stat['mtime'], $stat['ctime'], $stat['ino']] : [];
}

function wme_assets(array $profile, bool $verify, bool $cached=false): array {
    $logo = !empty($profile['logo']) ? wutm_media_local_file((string)get_attached_file($profile['logo'])) : '';
    $font = $profile['text'] !== '' ? (wme_fonts()[$profile['font']] ?? '') : '';
    return array_map(static function ($file) use ($verify,$cached) {
        if (!$file || !is_readable($file)) return null;
        return $verify ? wme_font_digest($file,!$cached) : wme_file_stat($file);
    }, ['logo'=>$logo, 'font'=>$font]);
}

function wme_mark_key(array $profile, int $author, bool $verify = false, bool $cached=false): string {
    $profile['text'] = strtr($profile['text'], ($profile['_variables']??[])+wme_variables($author));
    $keys = ['text','logo','scale','opacity','angle','tile','margin'];
    if ($profile['text'] !== '') $keys = array_merge($keys, ['font','size','color','shadow','stroke']);
    if ($profile['logo']) $keys[] = 'width';
    if (!$profile['tile']) {
        $keys[] = 'position';
        if ($profile['position'] === 'xy') $keys = array_merge($keys, ['x','y']);
    }
    $values=array_intersect_key($profile,array_flip($keys));
    ksort($values);
    return hash('sha256', serialize([$values, wme_assets($profile, $verify,$cached)]));
}

function wme_record_state(string $file, string $signature, bool $mark, array $profile, int $author): array {
    return ['hash'=>$signature,'marked'=>$mark,'digest'=>hash_file('sha256',$file),
        'stat'=>wme_file_stat($file),'mark_key'=>$mark ? wme_mark_key($profile,$author) : '',
        'mark_verified'=>$mark ? wme_mark_key($profile,$author,true) : '',
        'profile'=>$profile['profile'] ?? '預設','at'=>current_time('mysql')];
}

function wme_file_changed(string $file, array $stamp): bool {
    return !$file || (!empty($stamp['stat']) && $stamp['stat'] !== wme_file_stat($file));
}

function wme_state(int $id, string $file, ?array $profile = null): array {
    $stamp = (array)get_post_meta($id,'_wutm_stamp',true);
    $master = get_post_meta($id,'_wutm_master',true);
    $attempt = get_post_meta($id,'_wutm_media_attempt',true);
    $status = 'unknown';
    if (!empty($stamp['digest'])) {
        if (wme_file_changed($file,$stamp) || (!empty($stamp['marked']) && empty($stamp['mark_key']) && empty($stamp['legacy_verified']))) $status='check';
        elseif (!$stamp['marked']) $status='clear';
        else {
            $profile=$profile ?? wme_profile();
            $author=(int)get_post_field('post_author',$id);
            $font=wme_fonts()[$profile['font']]??'';
            if (trim($profile['text'])!=='' && (!$font || !wme_font_usable($font))) $status='font';
            else {
                $same=($stamp['mark_key']??'')===wme_mark_key($profile,$author);
                if (!$same && !empty($stamp['mark_verified'])) $same=$stamp['mark_verified']===wme_mark_key($profile,$author,true,true);
                $status=$same?'current':'stale';
            }
        }
    }
    $backup = is_array($master) && !empty($master['token']) && preg_match('/^[a-f0-9]{48}$/D',$master['token']);
    $present = $backup && is_file(wme_archive_path($master['token'],false));
    return ['status'=>$status,'marked'=>!empty($stamp['marked']),'backup'=>$present?'indexed':($backup?'missing':'none'),
        'at'=>$stamp['at'] ?? '', 'profile'=>$stamp['profile'] ?? '', 'attempt'=>is_array($attempt)?$attempt:null];
}

function wme_attempt(int $id, string $action, string $status, string $message): void {
    update_post_meta($id, '_wutm_media_attempt', ['action'=>$action,'status'=>$status,'message'=>$message,'at'=>current_time('mysql')]);
}

function wme_keep_previous(int $id, string $file, array $meta): void {
    $names = [basename($file), $meta['original_image'] ?? ''];
    foreach (array_slice((array)($meta['sizes'] ?? []),0,200) as $size) $names[] = $size['file'] ?? '';
    foreach (array_unique($names) as $name) {
        if (!$name || basename($name)!==$name) continue;
        $path = wutm_media_local_file(dirname($file).'/'.$name);
        if ($path) {
            $relative=_wp_relative_upload_path(wme_wp_path($path));
            if (!in_array($relative,get_post_meta($id,'_wutm_media_retained',false) ?: [],true)) {
                add_post_meta($id,'_wutm_media_retained',$relative,false);
            }
        }
    }
}

/** Conservatively retain any file also named by another attachment or its generated sizes. */
function wme_shared_file(string $file, int $id): bool {
    global $wpdb;
    $relative = _wp_relative_upload_path(wme_wp_path($file));
    $leaf = basename($file);
    $found = $wpdb->get_var($wpdb->prepare(
        "SELECT post_id FROM {$wpdb->postmeta} WHERE post_id<>%d AND
        ((meta_key IN ('_wp_attached_file','_wutm_media_retained') AND (meta_value=%s OR meta_value LIKE %s))
         OR (meta_key IN ('_wp_attachment_metadata','_wp_attachment_backup_sizes') AND meta_value LIKE %s)) LIMIT 1",
        $id,$relative,'%/'.$wpdb->esc_like($relative),'%"'.$wpdb->esc_like($leaf).'"%'));
    return (bool)$found || !empty($wpdb->last_error);
}

function wme_referenced(string $file): bool {
    global $wpdb;
    $leaf = '%'.$wpdb->esc_like(basename($file)).'%';
    $id = $wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_content LIKE %s LIMIT 1",$leaf));
    if ($id || !empty($wpdb->last_error)) return true;
    $relative='%'.$wpdb->esc_like(_wp_relative_upload_path(wme_wp_path($file))).'%';
    $meta=$wpdb->get_var($wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta}
        WHERE meta_key NOT IN ('_wutm_media_retained','_wutm_master','_wp_attachment_metadata') AND meta_value LIKE %s LIMIT 1",$relative));
    return (bool)$meta || !empty($wpdb->last_error);
}

add_action('delete_attachment',static function($id){
    if (!function_exists('get_attached_file')) return;
    $path = wutm_media_local_file((string)get_attached_file($id));
    if (!$path) return;
    $meta=(array)wp_get_attachment_metadata($id);
    $files=wme_image_files($path,$meta);
    $names=[$meta['thumb']??''];
    foreach ((array)get_post_meta($id,'_wp_attachment_backup_sizes',true) as $backup) $names[]=$backup['file']??'';
    foreach ($names as $name) {
        if ($name && basename($name)===$name) $files[]=wutm_media_local_file(dirname($path).'/'.$name);
    }
    $protect=static function($file) use ($id,$files){
        $safe = wutm_media_local_file($file);
        if ($safe && in_array($safe,$files,true) && wme_shared_file($safe,(int)$id)) return '';
        return $file;
    };
    add_filter('wp_delete_file',$protect);

},10);
