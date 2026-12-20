<?php
if (!function_exists('wme_fixture') || !defined('WP_CLI') || !WP_CLI) exit;
$fontFixture=getenv('WME_TEST_FONT_FILE');
wme_assert(is_file($fontFixture) && hash_file('sha256',$fontFixture)===WME_FONT_SHA256,'Pinned font test fixture');

$dir=wme_font_directory();
wme_assert(!is_dir($dir),'Test starts without a watermark font directory');
wme_assert(wme_fonts(true)===[],'Fresh install does not download or supply a font');
try { wme_require_font(['font'=>'']); throw new LogicException('Missing font accepted'); }
catch (WmeFontUnavailable $expected) {}
wme_assert(!wme_font_id('../NotoSansTC.ttf') && !wme_font_id("fake\\NotoSansTC.ttf") && !wme_font_id('invalid.woff2'),'Unsafe IDs refused');

$fontRoom=wp_get_font_dir();
wp_mkdir_p($fontRoom['basedir']);
$registered=$fontRoom['basedir'].'/registered-fixture.ttf';
copy($fontFixture,$registered);
$registeredFilter=static function($data)use($fontRoom){
    return $data->update_with(['version'=>3,'settings'=>['typography'=>['fontFamilies'=>[[
        'name'=>'Registered fixture','slug'=>'wme-fixture','fontFamily'=>'Registered fixture',
        'fontFace'=>[['fontFamily'=>'Registered fixture','src'=>[$fontRoom['baseurl'].'/registered-fixture.ttf']]],
    ]]]]]);
};
add_filter('wp_theme_json_data_theme',$registeredFilter);
wp_clean_theme_json_cache();
$choices=wme_font_candidates();
wme_assert(count(array_filter($choices,static function($font){return $font['source']==='網站本機字型' && $font['file'] && wme_font_usable($font['file']);}))===1,'WordPress-registered local font resolves and renders');
remove_filter('wp_theme_json_data_theme',$registeredFilter);
wp_clean_theme_json_cache();
wp_delete_file($registered);

file_put_contents($dir,'directory blocked');
wme_assert(wme_install_font('download')==='directory','Unwritable font destination fails before networking');
wp_delete_file($dir);
wp_mkdir_p($dir);
copy($fontFixture,$dir.'/NotoSansTC.ttf');
file_put_contents($dir.'/invalid.ttf','not a font');
$fonts=wme_fonts(true);
wme_assert(isset($fonts['NotoSansTC.ttf'],$fonts['']) && !isset($fonts['invalid.ttf']),'Existing wutm-fonts supported and invalid format excluded');
$profile=wme_profile();
$before=wme_mark_key($profile,get_current_user_id(),true);
$oldId=wme_fixture('font-existing-record.png');
$oldFile=wutm_media_local_file(get_attached_file($oldId));
$oldState=wme_record_state($oldFile,'legacy',true,$profile,(int)get_post_field('post_author',$oldId));
update_post_meta($oldId,'_wutm_stamp',$oldState);

wme_assert(wme_install_font('restore')==='missing','Missing WordPress rollback directory is reported');
$mode='network';
$requests=0;
$http=static function($pre,$args,$url)use(&$mode,&$requests,$fontFixture){
    if ($url!==WME_FONT_URL) return $pre;
    $requests++;
    wme_assert($args['redirection']===0 && $args['sslverify'] && $args['limit_response_size']===WME_FONT_BYTES+1,'Pinned transport disables redirects and limits bytes');
    if ($mode==='network') return new WP_Error('fixture','Offline');
    if ($mode==='redirect') return ['response'=>['code'=>302]];
    copy($fontFixture,$args['filename']);
    if ($mode==='hash') {
        $file=fopen($args['filename'],'r+b');
        fseek($file,1000);
        fwrite($file,random_bytes(8));
        fclose($file);
    }
    return ['response'=>['code'=>200]];
};
add_filter('pre_http_request',$http,10,3);
wme_assert(wme_install_font('download')==='network','Network failure');
$mode='redirect';
wme_assert(wme_install_font('download')==='network','Redirect refused');
$mode='hash';
wme_assert(wme_install_font('download')==='integrity' && !file_exists($dir.'/'.WME_FONT_FILENAME),'Same-length incorrect bytes rejected');
$mode='success';
wme_assert(wme_install_font('download')==='installed' && wme_install_font('download')==='already' && $requests===4,'Explicit download installs verified copy once');

wme_assert($before===wme_mark_key($profile,get_current_user_id(),true),'Exact legacy bytes keep verified output signature after relocation');
wme_assert(wme_state($oldId,$oldFile)['status']==='current','Existing image remains current after exact-font migration');
wme_assert(is_file($dir.'/NotoSansTC-WUTM-OFL.txt'),'SIL license kept with installed font');
remove_filter('pre_http_request',$http,10);
wme_assert(!glob($dir.'/*.tmp*'),'No temporary download remains');
$logoId=wme_fixture('font-test-logo.png',450);
$logoImage=imagecreatetruecolor(450,450);
imagefill($logoImage,0,0,imagecolorallocate($logoImage,246,112,32));
imagepng($logoImage,get_attached_file($logoId));
unset($logoImage);
$photo=wme_fixture('font-test-photo.png');
$bytes=file_get_contents(get_attached_file($photo));
foreach (['繁體中文臺灣','Sample','繁體中文 Sample 123'] as $sample) {
    $s=['text'=>$sample,'logo'=>0]+wme_profile();
    wme_assert(wme_render($bytes,$s,true,'png')!==wme_render($bytes,$s,false,'png'),'GD draws text: '.$sample);
}
$missing=['font'=>'missing-font.ttf','text'=>'測試','logo'=>$logoId]+wme_profile();
$logoOnly=['text'=>'']+$missing;
$logoRender=wme_render($bytes,$logoOnly,true,'png');
wme_assert($logoRender!==wme_render($bytes,$logoOnly,false,'png'),'Logo-only works without a font');
$combined=['font'=>'','text'=>'繁體中文 Logo 123']+$missing;
wme_assert(wme_render($bytes,$combined,true,'png')!==$logoRender,'Combined text and Logo renders with a compatible font');
try { wme_render($bytes,$missing,true,'png'); throw new LogicException('Combination missing text font accepted'); }
catch (WmeFontUnavailable $expected) {}
$saved=get_option(WUTM_MEDIA_OPTION);
update_option(WUTM_MEDIA_OPTION,['webp_enabled'=>true,'profile'=>'font-test','profiles'=>['font-test'=>['auto'=>true]+array_intersect_key($missing,wme_fields()['stamp']+wme_fields()['privacy'])]]);
$uploads=wp_upload_dir();
$name=wp_unique_filename($uploads['path'],'font-missing-upload.png');
$upload=['file'=>$uploads['path'].'/'.$name,'type'=>'image/png','url'=>$uploads['url'].'/'.$name];
file_put_contents($upload['file'],$bytes);
$_REQUEST['action']='upload-attachment';
try { $converted=wme_upload($upload); }
finally { unset($_REQUEST['action']); update_option(WUTM_MEDIA_OPTION,$saved); }
wme_assert($converted['type']==='image/webp' && is_file($upload['file']),'Missing text font leaves originals and independent WebP conversion intact');
$uploaded=wp_insert_attachment(['post_mime_type'=>'image/webp','post_status'=>'inherit'],$converted['file']);
wme_assert(wme_state($uploaded,get_attached_file($uploaded))['attempt']['status']==='skipped' &&
    !wme_state($uploaded,get_attached_file($uploaded))['marked'],'Skipped watermark recorded separately from successful conversion');
$job=['action'=>'stamp','phase'=>'run','settings'=>$missing+['_assets'=>['font'=>WME_FONT_SHA256]]];
wme_batch_step(get_current_user_id(),$job);
wme_assert($job['paused'] && !empty($job['notice']),'Lost font pauses outstanding stamp job before attachment work');
echo "Media font integration passed: local registration, legacy copy, pinned download, validation, GD glyphs, upload fallback and batch pause.\n";
