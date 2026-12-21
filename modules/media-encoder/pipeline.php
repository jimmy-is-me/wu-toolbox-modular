<?php
defined('ABSPATH') || exit;
require_once __DIR__.'/archive.php';
require_once __DIR__.'/profile.php';
require_once __DIR__.'/metadata.php';
require_once __DIR__.'/render.php';
require_once __DIR__.'/state.php';
require_once __DIR__.'/organization-files.php';

function wme_output(string $source,string $data,string $format): string {
    $dir=dirname($source);
    $name=pathinfo($source,PATHINFO_FILENAME).'.'.($format==='jpeg'?'jpg':$format);
    $path=$dir.'/'.wp_unique_filename($dir,$name);
    $handle=fopen($path,'xb');
    if (!$handle) throw new RuntimeException('無法建立新檔');
    try { $written=fwrite($handle,$data); } finally { fclose($handle); }
    if ($written!==strlen($data) || hash_file('sha256',$path)!==hash('sha256',$data) || wp_get_image_mime($path)!=='image/'.$format) {
        wp_delete_file($path);
        throw new RuntimeException('寫入驗證失敗');
    }
    return $path;
}

function wme_signature(array &$s,int $author,bool $mark,string $format): string {
    $s['text']=strtr($s['text'],($s['_variables']??[])+wme_variables($author));
    $assets=[];
    if ($mark) {
        $logo=$s['logo']?wutm_media_local_file((string)get_attached_file($s['logo'])):'';
        if ($logo) { wme_guard($logo); $assets[]=hash_file('sha256',$logo); }
        $font=$s['text']!==''?(wme_fonts()[$s['font']]??''):'';
        if ($font && is_readable($font)) $assets[]=hash_file('sha256',$font);
    }
    unset($s['profiles'],$s['disabled_sizes']);
    return hash('sha256',serialize([$s,$assets,$mark,$format]));
}

// Raw REST uploads use wp_handle_sideload and may not populate PHP form fields.
// Track the active request only, including nested REST dispatches.
add_filter('rest_request_before_callbacks',static function($response,$handler,$request){
    $GLOBALS['wme_requests'][]=$request;
    return $response;
},0,3);
add_filter('rest_request_after_callbacks',static function($response,$handler,$request){
    if (!empty($GLOBALS['wme_requests']) && end($GLOBALS['wme_requests'])===$request) {
        array_pop($GLOBALS['wme_requests']);
    }
    return $response;
},PHP_INT_MAX,3);

function wme_upload_origin(): array {
    $request=empty($GLOBALS['wme_requests'])?null:end($GLOBALS['wme_requests']);
    $media=$request && $request->get_method()==='POST' && rtrim($request->get_route(),'/')==='/wp/v2/media';
    $parent=absint($media?$request->get_param('post'):($_POST['post_id']??$_POST['post']??0));
    if (!empty($_COOKIE['wutm_skip_stamp']) || !empty($_REQUEST['wutm_skip_stamp']) ||
        ($media && $request->get_param('wutm_skip_stamp'))) return [$parent,'已選擇略過浮水印'];
    $context=$media?$request->get_param('context'):($_REQUEST['context']??'');
    if (!in_array($context,[null,'','edit','view'],true) || !empty($_REQUEST['customize_changeset_uuid'])
        || !in_array($_POST['post_data']['context']??'',['','edit','view'],true)) return [$parent,'自訂器或特殊素材上傳'];
    if (!current_user_can('upload_files')) return [$parent,'無上傳權限'];
    if ($parent) {
        if (!current_user_can('edit_post',$parent) || !in_array(get_post_type($parent),['post','page','product','product_variation'],true)) {
            return [$parent,'未支援的父文章或無編輯權限'];
        }
    } elseif (!$media && !in_array($_REQUEST['action']??'',['upload-attachment','post-attachment'],true)
        && !in_array($GLOBALS['pagenow']??'',['async-upload.php','media-new.php'],true)) {
        return [0,'無法確認上傳來源'];
    }
    return [$parent,''];
}

function wme_upload($upload) {
    if (!is_array($upload) || !empty($upload['error']) || empty($upload['file']) ||
        !in_array($upload['type']??'',['image/jpeg','image/png','image/webp','image/gif'],true)) return $upload;
    $s=wme_profile();
    $convert=$s['webp_enabled'] && wutm_media_convertible($upload['type'],$s);
    if (!$convert && !$s['resize_enabled'] && !$s['privacy'] && !$s['auto']) return $upload;
    try {
        $source=wutm_media_local_file($upload['file']);
        if (!$source || wp_get_image_mime($source)!==$upload['type']) return $upload;
        if (function_exists('wp_raise_memory_limit')) wp_raise_memory_limit('image');
        wme_guard($source);
        [$w,$h]=getimagesize($source);
        $resize=$s['resize_enabled'] && (($s['max_width'] && $w>$s['max_width']) || ($s['max_height'] && $h>$s['max_height']));
        [$parent,$reason]=wme_upload_origin();
        $mark=$s['auto'] && $reason==='';
        if ($s['auto'] && !$mark) $GLOBALS['wme_attempts'][$source]=['skipped','略過浮水印：'.$reason];
        $format=$convert?'webp':substr($upload['type'],6);
        if ($mark && trim(strtr($s['text'],wme_variables(get_current_user_id())))!=='') {
            try { wme_require_font($s,wme_imagick($format)); }
            catch (WmeFontUnavailable $error) {
                $mark=false;
                $GLOBALS['wme_attempts'][$source]=['skipped',$error->getMessage()];
                wme_log(0,'上傳',$error->getMessage());
            }
        }
        if (!$convert && !$resize && !$mark && !$s['privacy']) return $upload;
        if (wme_excluded($s,0,$parent,$source)) { $GLOBALS['wme_attempts'][$source]=['skipped','符合排除條件']; return $upload; }
        $ref=wme_backup($source);
        $profile=$s;
        $signature=wme_signature($s,get_current_user_id(),$mark,$format);
        $data=wme_render(wme_original($ref),$s,$mark,$format);
        $new=wme_output($source,$data,$format);
        $GLOBALS['wme_pending'][$new]=[$ref,$source,$signature,$mark,$profile,($convert && $s['replace_original']) || $s['privacy'] || !$convert];
        if (isset($GLOBALS['wme_attempts'][$source])) {
            $GLOBALS['wme_attempts'][$new]=$GLOBALS['wme_attempts'][$source];
            unset($GLOBALS['wme_attempts'][$source]);
        }
        $upload['url']=substr($upload['url'],0,strrpos($upload['url'],'/')+1).basename($new);
        $upload['file']=wme_wp_path($new);
        $upload['type']='image/'.$format;
        $upload['ext']=pathinfo($new,PATHINFO_EXTENSION);
    } catch (Throwable $e) {
        if (!empty($source)) $GLOBALS['wme_attempts'][$source]=[$e instanceof WmeSkipImage?'skipped':'failed',wme_reason($e)];
        wme_log(0,'上傳',wme_reason($e));
    }
    return $upload;
}

function wme_reason(Throwable $e): string {
    if ($e instanceof WmeFontUnavailable) return $e->getMessage();
    return $e instanceof RuntimeException && preg_match('/^[\p{Han}A-Za-z0-9 、]+$/u',$e->getMessage())
        ? $e->getMessage() : '處理失敗，請檢查格式、字型、函式庫與備份空間';
}

add_filter('wp_handle_upload','wme_upload',20);
add_action('add_attachment',static function($id){
    if (empty($GLOBALS['wme_pending']) && empty($GLOBALS['wme_attempts'])) return;
    $file=wutm_media_local_file((string)get_attached_file($id));
    if (isset($GLOBALS['wme_attempts'][$file])) {
        [$status,$reason]=$GLOBALS['wme_attempts'][$file];
        wme_attempt((int)$id,'上傳',$status,$reason);
        unset($GLOBALS['wme_attempts'][$file]);
    }
    if (!isset($GLOBALS['wme_pending'][$file])) return;
    [$ref,$old,$signature,$mark,$profile,$remove]=$GLOBALS['wme_pending'][$file];
    unset($GLOBALS['wme_pending'][$file]);
    try {
        update_post_meta($id,'_wutm_master',wp_slash($ref));
        if (get_post_meta($id,'_wutm_master',true)!==$ref) throw new RuntimeException('備份索引寫入失敗');
        wme_original($ref);
        update_post_meta($id,'_wutm_stamp',wme_record_state($file,$signature,$mark,$profile,(int)get_post_field('post_author',$id)));
        if ($remove && $file!==$old && hash_file('sha256',$old)===$ref['sha'] && !wme_shared_file($old,$id) && !wme_referenced($old)) wp_delete_file($old);
        if (is_file($old)) {
            wme_keep_previous($id,$old,[]);
            wme_record_previous((int)$id,$old,[],$file,[]);
        }
        $result=$mark?'已套印':'已處理';
        if (wp_get_image_mime($file)==='image/webp') $result.=' · WebP';
        wme_log($id,'上傳',$result);
    } catch (Throwable $e) { wme_log($id,'上傳',wme_reason($e)); }
});

// WordPress may replace an uploaded image with its own -scaled version.
add_filter('wp_generate_attachment_metadata',static function($meta,$id,$context){
    if ($context==='create' && !empty($meta['original_image'])) {
        $stamp=get_post_meta($id,'_wutm_stamp',true);
        $path=wutm_media_local_file((string)get_attached_file($id));
        if ($stamp && $path && basename($meta['original_image'])===$meta['original_image']) {
            $old=wutm_media_local_file(dirname($path).'/'.$meta['original_image']);
            if ($old && hash_file('sha256',$old)===$stamp['digest']) {
                $stamp['digest']=hash_file('sha256',$path);
                $stamp['stat']=wme_file_stat($path);
                update_post_meta($id,'_wutm_stamp',$stamp);
            }
        }
    }
    return $meta;
},20,3);
