<?php
if (PHP_SAPI!=='cli' || !defined('ABSPATH') || !function_exists('wme_fixture') || !in_array(DB_NAME,['sac_fixture','wci_fixture'],true)) exit(1);
$prior=get_option(WUTM_MEDIA_OPTION);
try {
    $id=wme_fixture('studio.png');
    $logo=wme_fixture('logo.png',300);
    $master=hash_file('sha256',get_attached_file($id));
    $profile=wme_clean(['logo'=>$logo,'text'=>'','angle'=>18,'scale'=>1,'opacity'=>42,'position'=>'mc','tile'=>1]);
    $settings=['profiles'=>['A'=>$profile],'profile'=>'A'];
    update_option(WUTM_MEDIA_OPTION,$settings);
    wme_assert(is_wp_error(wutm_media_convert_attachment($logo,false,'stamp')),'Logo excluded');
    $result=wutm_media_convert_attachment($id,false,'stamp');
    wme_assert(!is_wp_error($result),is_wp_error($result)?$result->get_error_message():'Apply logo and rebuild thumbnails');
    $file=get_attached_file($id);
    $ref=get_post_meta($id,'_wutm_master',true);
    wme_assert(hash('sha256',wme_original($ref))===$master && hash_file('sha256',wme_archive_path($ref['token']))!==$master,'Encrypted verified master');
    wme_assert(is_wp_error(wutm_media_convert_attachment($id,false,'stamp')) && get_attached_file($id)===$file,'Duplicate skipped');
    $settings['profiles']['A']['angle']=0;
    update_option(WUTM_MEDIA_OPTION,$settings);
    wme_assert(!is_wp_error(wutm_media_convert_attachment($id,false,'stamp')),'Restamp from backup');
    wme_assert(!is_wp_error(wutm_media_convert_attachment($id,false,'remove')),'Remove from backup');
    wme_assert(!is_wp_error(wutm_media_convert_attachment($id,false,'restore')) && hash_file('sha256',get_attached_file($id))===$master,'Byte exact restore');
    file_put_contents(wme_archive_path($ref['token']),'damage');
    $current=get_attached_file($id);
    wme_assert(is_wp_error(wutm_media_convert_attachment($id,false,'restore')) && get_attached_file($id)===$current,'Reject corrupted backup');
    $s=wme_profile();
    $s['logo']=0;
    $s['privacy']=true;
    $s['camera']=$s['date']=false;
    $img=imagecreatetruecolor(160,90);
    imagealphablending($img,false); imagesavealpha($img,true);imagefill($img,0,0,0x7f000000);
    ob_start();imagepng($img);$png=ob_get_clean();
    ob_start();imagejpeg($img);$jpeg=ob_get_clean();
    $exif=wme_exif([315=>'Author',33432=>'Owner',272=>'Camera',36867=>'2026:01:01 12:00:00',42033=>'serial',34853=>'GPS'],['privacy'=>false]);
    $bare=$jpeg;
    $jpeg=wme_attach_profiles($jpeg,'',$exif);
    foreach (['jpeg','png','webp'] as $format) {
        $out=wme_render($jpeg,$s,false,$format);
        [, $fields]=wme_profiles($out);
        wme_assert($fields===[315=>'Author',33432=>'Owner'],$format.' EXIF whitelist');
        if ($format!=='jpeg') {
            $decoded=imagecreatefromstring(wme_render($png,$s,false,$format));
            wme_assert(imagecolorsforindex($decoded,imagecolorat($decoded,0,0))['alpha']===127,$format.' transparent pixel');
        }
    }
    $oriented=wme_attach_profiles($bare,'',"II*\0".pack('VvvvVVV',8,1,274,3,1,6,0));
    $rotated=wme_render($oriented,$s,false,'jpeg');
    wme_assert(getimagesizefromstring($rotated)[0]===90,'Orientation corrected');
    $s['camera']=$s['date']=true;
    [, $fields]=wme_profiles(wme_render($jpeg,$s,false,'jpeg'));
    wme_assert(isset($fields[272],$fields[36867]),'Optional camera and date');
    $font=array_key_first(wme_fonts());
    if ($font!==null) {
        $s['font']=$font;
        $s['text']='測試 {site_name}';
        $s['stroke']=1;
        $s['shadow']=true;
        $s['text']=strtr($s['text'],wme_variables(get_current_user_id()));
        $out=wme_render($png,$s,true,'png');
        wme_assert($out!==wme_render($png,$s,false,'png'),'Chinese text layer');
    }
    $s['font']='missing';$s['text']='test';
    try {wme_render($png,$s,true,'png');throw new LogicException('Missing font accepted');}
    catch (RuntimeException $error) {wme_assert(true,'Missing font safely skipped');}
    $gif=get_attached_file($id).'.gif';
    imagegif($img,$gif);
    $single=file_get_contents($gif);
    wme_guard($gif);
    $start=13+((ord($single[10])&128)?(6<<(ord($single[10])&7)):0);
    file_put_contents($gif,substr($single,0,-1).substr($single,$start));
    try {wme_guard($gif);throw new LogicException('Animation accepted');}
    catch (RuntimeException $error) {wme_assert(true,'Animated GIF skipped');}
    wp_delete_file($gif);
    $direct=wme_clean(['auto'=>1,'text'=>'測試','size'=>20,'position'=>'mc','opacity'=>100,'color'=>'#ffffff']);
    update_option(WUTM_MEDIA_OPTION,['profiles'=>['A'=>$direct],'profile'=>'A','webp_enabled'=>false,'resize_enabled'=>false]);
    ob_start();do_action('pre-upload-ui');$template=ob_get_clean();
    wme_assert(strpos($template,'wme-skip')!==false && stripos($template,'</script>')===false,'Media template intact');
    $uploads=wp_upload_dir();
    $name=wp_unique_filename($uploads['path'],'library.png');
    $up=['file'=>$uploads['path'].'/'.$name,'url'=>$uploads['url'].'/'.$name,'type'=>'image/png'];
    file_put_contents($up['file'],$png);
    $_REQUEST['action']='upload-attachment';
    $_COOKIE['wutm_skip_stamp']=1;
    wme_assert(wme_upload($up)===$up,'Opt out');
    unset($_COOKIE['wutm_skip_stamp']);
    $library=wme_upload($up);
    unset($_REQUEST['action']);
    $aid=wp_insert_attachment(['post_mime_type'=>$library['type'],'post_title'=>'Auto'],$library['file']);
    wme_assert(!empty(get_post_meta($aid,'_wutm_stamp',true)['marked']),'Media library auto stamp');
    $decoded=imagecreatefromstring(file_get_contents($library['file']));
    $visible=false;
    for ($x=0;$x<160;$x++) for ($y=0;$y<90;$y++) if ((imagecolorat($decoded,$x,$y)>>24)<127) $visible=true;
    wme_assert($visible,'Visible watermark pixels');
    // Gutenberg may post raw media with no parent and no classic AJAX action.
    update_option(WUTM_MEDIA_OPTION,['webp_enabled'=>true,'replace_original'=>true,
        'resize_enabled'=>true,'max_width'=>600,'profile'=>'A','profiles'=>['A'=>$direct]]);
    $black=imagecreatetruecolor(900,600);
    ob_start(); imagejpeg($black); $payload=ob_get_clean();
    foreach ([false,true] as $skip) {
        $request=new WP_REST_Request('POST','/wp/v2/media');
        $request->set_header('Content-Type','image/jpeg');
        $request->set_header('Content-Disposition','attachment; filename="wm-test.jpg"');
        $request->set_param('context','edit');
        if ($skip) $request->set_param('wutm_skip_stamp',1);
        $request->set_body($payload);
        $response=rest_do_request($request);
        wme_assert($response->get_status()===201,'REST upload succeeded');
        $attachment=$response->get_data()['id'];
        $path=get_attached_file($attachment);
        wme_assert(wp_get_image_mime($path)==='image/webp','REST WebP');
        $decoded=imagecreatefromwebp($path);
        wme_assert(imagesx($decoded)===600 && imagesy($decoded)===400,'REST resize');
        $visible=false;
        for ($x=0;$x<600;$x++) for ($y=0;$y<400;$y++) {
            if ((imagecolorat($decoded,$x,$y)&255)>30) $visible=true;
        }
        wme_assert($visible===!$skip && empty($GLOBALS['wme_requests']),'REST watermark pixels and request cleanup');
        wme_assert(wme_original(get_post_meta($attachment,'_wutm_master',true))===$payload,'REST original retained');
        wme_assert(!empty(wp_get_attachment_metadata($attachment)['sizes']),'REST thumbnails');
        wp_delete_attachment($attachment,true);
    }
    $settings+=['resize_enabled'=>true,'max_width'=>80,'webp_enabled'=>true,'replace_original'=>true];
    update_option(WUTM_MEDIA_OPTION,$settings);
    $uploads=wp_upload_dir();
    $name=wp_unique_filename($uploads['path'],'uploaded.jpg');
    $up=['file'=>$uploads['path'].'/'.$name,'url'=>$uploads['url'].'/'.$name,'type'=>'image/jpeg'];
    file_put_contents($up['file'],$jpeg);
    $new=wme_upload($up);
    wme_assert($new['type']==='image/webp' && getimagesize($new['file'])[0]===80 && file_exists($up['file']),'Resize and WebP before attachment commit');
    $aid=wp_insert_attachment(['post_mime_type'=>$new['type'],'post_title'=>'fixture'],$new['file']);
    wme_assert(!file_exists($up['file']) && wme_original(get_post_meta($aid,'_wutm_master',true))===$jpeg,'Verified backup before replace_original');
} finally {
    if ($prior===false) delete_option(WUTM_MEDIA_OPTION); else update_option(WUTM_MEDIA_OPTION,$prior);
}
