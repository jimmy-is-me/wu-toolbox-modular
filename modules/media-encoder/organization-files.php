<?php
defined('ABSPATH') || exit;

/** Snapshot the attachment's actual files, indexed by their WordPress size slots. */
function wme_image_files(string $file, array $meta): array {
    if (!$file) return [];
    $files=['full'=>$file];
    $names=['original'=>$meta['original_image']??''];
    foreach ((array)($meta['sizes']??[]) as $size=>$data) $names['size:'.$size]=$data['file']??'';
    foreach ($names as $slot=>$name) {
        if (is_string($name) && $name!=='' && basename($name)===$name) {
            $path=wutm_media_local_file(dirname($file).'/'.$name);
            if ($path && preg_match('/\.(jpe?g|png|gif|webp)$/iD',$name)) $files[$slot]=$path;
        }
    }
    return $files;
}

function wme_file_relative(string $file): string {
    return _wp_relative_upload_path(wme_wp_path($file));
}

function wme_public_image_url(string $relative): string {
    return trailingslashit(wp_get_upload_dir()['baseurl']).implode('/',array_map('rawurlencode',explode('/',$relative)));
}

function wme_record_previous(int $id, string $old, array $before, string $new, array $after): void {
    $current=wme_image_files($new,$after);
    $recorded=array_column((array)get_post_meta($id,'_wutm_media_source',false),null,'file');
    foreach (array_unique(wme_image_files($old,$before)) as $slot=>$path) {
        if (in_array($path,$current,true)) continue;
        $relative=wme_file_relative($path);
        if (isset($recorded[$relative])) continue;
        if (!in_array(wp_get_image_mime($path),['image/jpeg','image/png','image/gif','image/webp'],true)) continue;
        $digest=hash_file('sha256',$path);
        if (!$digest) continue;
        add_post_meta($id,'_wutm_media_source',['file'=>$relative,'slot'=>$slot,'sha'=>$digest],false);
    }
}

/** Use named size slots for new work and exact dimensions for unambiguous legacy thumbnails. */
function wme_replacement_urls(int $id): array {
    $source=wutm_media_local_file((string)get_attached_file($id));
    $current=wme_image_files($source,(array)wp_get_attachment_metadata($id));
    if (!$source || !$current) return [];
    $stamp=get_post_meta($id,'_wutm_stamp',true);
    if (!empty($stamp['digest']) && !hash_equals($stamp['digest'],hash_file('sha256',$source)?:'')) return [];
    $history=array_column((array)get_post_meta($id,'_wutm_media_source',false),null,'file');
    $urls=[];
    $sizes=[];
    foreach (array_unique($current) as $path) {
        $info=@getimagesize($path);
        if ($info) $sizes[$info[0].'x'.$info[1]][]=$path;
    }
    $legacy=get_post_meta($id,'_wutm_media_conversion',true);
    $retained=get_post_meta($id,'_wutm_media_retained',false);
    if (!empty($legacy['original_kept']) && !empty($legacy['name']) && basename($legacy['name'])===$legacy['name']) {
        $retained[]=wme_file_relative(dirname($source).'/'.$legacy['name']);
    }
    foreach (array_unique($retained) as $relative) {
        $path=wutm_media_local_file(wp_get_upload_dir()['basedir'].'/'.$relative);
        if (!$path || in_array($path,$current,true) || wme_shared_file($path,$id)) continue;
        $old=$history[$relative]??null;
        if ($old && !hash_equals($old['sha'],hash_file('sha256',$path)?:'')) continue;
        $slot=$old['slot']??'';
        $size=@getimagesize($path);
        $matches=$size?($sizes[$size[0].'x'.$size[1]]??[]):[];
        // A known full image must link to the current full image, even after resizing.
        $target=$slot==='original'?$source:($current[$slot]??'');
        if (!$old && isset($legacy['name']) && basename($path)===$legacy['name']) $target=$source;
        if (!$target && !$old && count($matches)===1) $target=$matches[0];
        if ($target && $path!==$target) $urls[wme_public_image_url($relative)]=wme_public_image_url(wme_file_relative($target));
    }
    return $urls;
}
