<?php
/** Run only inside the disposable media integration fixture. */
if (!function_exists('wme_fixture') || !defined('WP_CLI') || !WP_CLI) exit;

$previous=get_option(WUTM_MEDIA_OPTION);
$profile=['text'=>'測試','font'=>'','position'=>'br','opacity'=>60];
update_option(WUTM_MEDIA_OPTION,['profiles'=>['fixture'=>$profile],'profile'=>'fixture']);
$test=wme_fixture('workflow-test.png');
$original=get_attached_file($test);
$sourceDigest=hash_file('sha256',$original);
wme_assert(wme_state($test,$original)['status']==='unknown','Old image without recorded stamp is unknown');
wme_assert(wme_run_media_task($test,'stamp')['status']==='success','Manual watermark');
$stamped=get_attached_file($test);
wme_assert(wme_state($test,$stamped)['status']==='current','Current watermark status');
$saved=wutm_media_settings();
update_option(WUTM_MEDIA_OPTION,['quality'=>33,'replace_original'=>true]+$saved);
wme_assert(wme_run_media_task($test,'stamp')['status']==='skipped' && get_attached_file($test)===$stamped,'Unrelated settings do not cause recompression');
$profile['opacity']=80;
update_option(WUTM_MEDIA_OPTION,['profiles'=>['fixture'=>$profile]]+$saved);
wme_assert(wme_state($test,$stamped)['status']==='stale','Real watermark setting changes detected');
$ref=get_post_meta($test,'_wutm_master',true);
$vault=wme_archive_path($ref['token'],false);
rename($vault,$vault.'.tmp');
wme_assert(wme_run_media_task($test,'stamp')['status']==='failed','Missing archive prevents re-stamp');
$state=wme_state($test,$stamped);
wme_assert($state['marked'] && $state['attempt']['status']==='failed','Failed re-stamp preserves recorded watermark');
rename($vault.'.tmp',$vault);
$archiveKey=get_option('wutm_media_archive_key');
try {
    update_option('wutm_media_archive_key',str_repeat('0',64));
    wme_assert(wme_run_media_task($test,'stamp')['status']==='failed','Wrong backup key prevents rebuild');
} finally { update_option('wutm_media_archive_key',$archiveKey); }
wme_assert(hash('sha256',wme_original($ref))===$sourceDigest,'Correct key, backup index and ciphertext allow verified recovery');
$bytes=file_get_contents($stamped);
file_put_contents($stamped,$bytes.'extra bytes');
wme_assert(wme_state($test,$stamped)['status']==='check','External file modification detected');
wme_assert(wme_run_media_task($test,'remove')['status']==='failed','External modification blocks removal');
file_put_contents($stamped,$bytes);
wme_assert(wme_run_media_task($test,'stamp')['status']==='success','Re-stamp uses original backup');
wme_assert(wme_run_media_task($test,'convert')['status']==='success','WebP conversion from stamped attachment');
wme_assert(wme_run_media_task($test,'remove')['status']==='success' && get_post_mime_type($test)==='image/webp','Remove preserves WebP');
wme_assert(wme_state($test,get_attached_file($test))['status']==='clear','Removal recorded separately');
wme_assert(wme_run_media_task($test,'restore')['status']==='success' && hash_file('sha256',get_attached_file($test))===$sourceDigest,'Restore returns exact master bytes');

class WmeAjaxComplete extends RuntimeException {}
class WmeDenied extends RuntimeException {}
add_filter('wp_doing_ajax','__return_true');
add_filter('wp_die_ajax_handler',static function(){
    return static function($message){throw $message ? new WmeDenied((string)$message) : new WmeAjaxComplete();};
});
function wme_fixture_request(string $kind,string $command,array $fields=[]): array {
    $_POST=$_REQUEST=$fields+['kind'=>$kind,'command'=>$command,'nonce'=>wp_create_nonce('wutm_media_admin')];
    ob_start();
    try { wme_jobs_ajax(); }
    catch (WmeAjaxComplete $done) {
        $reply=json_decode(ob_get_contents(),true);
        wme_assert(is_array($reply) && $reply['success'], 'Successful job request: '.json_encode($reply,JSON_UNESCAPED_UNICODE));
        return $reply['data'];
    } finally { ob_end_clean(); $_POST=$_REQUEST=[]; }
    return [];
}

$ids=[];
$batchSearch='workflow-batch-'.substr(wp_generate_uuid4(),0,8);
for($i=0;$i<22;$i++) {
    // Reuse tiny bytes to exercise pagination without generating 22 sets of thumbnails.
    $path=wp_upload_dir()['path'].'/'.$batchSearch.'-'.$i.'.png';
    copy($original,$path);
    $ids[]=wp_insert_attachment(['post_mime_type'=>'image/png','post_title'=>$batchSearch,'post_status'=>'inherit'],$path);
}
$job=wme_fixture_request('batch','start',['task'=>'stamp','all'=>'1','q'=>$batchSearch,'format'=>'png']);
$token=['token'=>$job['token']];
$late=wme_fixture($batchSearch.'-later.png');
$job=wme_fixture_request('batch','step',$token);
wme_assert($job['phase']==='ready' && $job['counts'][0]['qty']==22,'Across-page selection freezes initial ID cutoff');
wme_fixture_request('batch','resume',$token);
wme_fixture_request('batch','step',$token);
$job=wme_fixture_request('batch','pause',$token);
wme_assert($job['paused'],'Pause persisted');
$unchanged=wme_fixture_request('batch','step',$token);
wme_assert($unchanged['counts']===$job['counts'],'Paused worker cannot advance');
$profile['opacity']=99;
update_option(WUTM_MEDIA_OPTION,['profiles'=>['fixture'=>$profile]]+$saved);
wme_fixture_request('batch','resume',$token);
$job=wme_fixture_request('batch','step',$token);
$marks=[];
foreach ($ids as $candidate) {
    $stamp=get_post_meta($candidate,'_wutm_stamp',true);
    if ($stamp) $marks[]=$stamp['mark_key'];
}
wme_assert(count($marks)===2 && count(array_unique($marks))===1,'Batch uses fixed watermark settings');
$job=wme_fixture_request('batch','cancel',$token);
wme_assert($job['phase']==='cancelled' && wme_fixture_request('batch','step',$token)['counts']===$job['counts'],'Cancellation retains completed items and stops remainder');

$missing=wme_fixture('workflow-retry.png');
$retryFile=get_attached_file($missing);
rename($retryFile,$retryFile.'.tmp');
$retryJob=wme_fixture_request('batch','start',['task'=>'stamp','ids'=>(string)$missing]);
$retryToken=['token'=>$retryJob['token']];
wme_fixture_request('batch','resume',$retryToken);
wme_fixture_request('batch','step',$retryToken);
$failed=wme_fixture_request('batch','step',$retryToken);
wme_assert($failed['phase']==='done' && $failed['errors'][0]['status']==='failed','Failed attempt persisted on server');
rename($retryFile.'.tmp',$retryFile);
wme_fixture_request('batch','retry',$retryToken+['id'=>(string)$missing]);
wme_fixture_request('batch','step',$retryToken);
$done=wme_fixture_request('batch','step',$retryToken);
wme_assert($done['phase']==='done' && $done['counts'][0]['status']==='success','Retry succeeds once original is restored');

$one=wme_fixture('workflow-shared.png');
$file=get_attached_file($one);
$two=wp_insert_attachment(['post_mime_type'=>'image/png','post_title'=>'workflow-shared-two','post_status'=>'inherit'],$file);
$third=wme_fixture('workflow-equal.png');
copy($file,get_attached_file($third));
$uploadPath=wp_upload_dir()['path'];
$otherDir=$uploadPath.'/wme-'.substr(wp_generate_uuid4(),0,8);
wp_mkdir_p($otherDir);
$otherFile=$otherDir.'/'.basename($file);
$otherImage=imagecreatetruecolor(450,400);
imagepng($otherImage,$otherFile);
$otherId=wp_insert_attachment(['post_mime_type'=>'image/png','post_title'=>'Same name different bytes','post_status'=>'inherit'],$otherFile);
$scan=wme_fixture_request('scan','start');
$token=['token'=>$scan['token']];
wme_fixture_request('scan','pause',$token);
wme_assert(wme_fixture_request('scan','step',$token)['visited']===0,'Paused scan does not read attachments');
wme_fixture_request('scan','resume',$token);
for($i=0;$i<120 && $scan['phase']!=='done';$i++) $scan=wme_fixture_request('scan','step',$token);
wme_assert($scan['phase']==='done','Bounded scan terminates');
$shared=wme_fixture_request('scan','results',['group'=>'shared']);
wme_assert(count($shared['groups'])>0 && $shared['totals']['scan']['attachments']>$shared['totals']['scan']['files'],'Shared physical files counted once');
$equal=wme_fixture_request('scan','results',['group'=>'equal']);
wme_assert(count($equal['groups'])>0 && $equal['totals']['vault']['files']>0 && $equal['totals']['retained']['files']>0,'Equal content grouped separately from retained files and backups');
$group=$shared['groups'][0]['rows'][0];
$table=wme_work_table();
global $wpdb;
$hashFor=$wpdb->get_var($wpdb->prepare("SELECT digest FROM $table WHERE owner=%d AND kind='scan' AND attachment=%d",get_current_user_id(),$one));
$otherHash=$wpdb->get_var($wpdb->prepare("SELECT digest FROM $table WHERE owner=%d AND kind='scan' AND attachment=%d",get_current_user_id(),$otherId));
wme_assert($hashFor && $hashFor!==$otherHash,'Same basename does not group different file contents');
$references=wme_fixture_request('scan','references',['file_id'=>(string)$group['file_id']]);
wme_assert(isset($references['references']),'Reference lookups are separately requested');
wp_delete_attachment($one,true);
wme_assert(file_exists($file) && get_attached_file($two)===$file,'Deleting an attachment retains files shared by other attachments');

$_POST=$_REQUEST=['id'=>(string)$test,'operation'=>'inspect','nonce'=>'invalid'];
ob_start();
try { do_action('wp_ajax_wme_single'); throw new LogicException('Invalid nonce accepted'); }
catch (WmeDenied $expected) {}
finally { ob_end_clean(); $_POST=$_REQUEST=[]; }
$editor=get_current_user_id();
wp_set_current_user(0);
$_POST=$_REQUEST=['id'=>(string)$test,'operation'=>'inspect','nonce'=>wp_create_nonce('wme_single')];
ob_start();
try { do_action('wp_ajax_wme_single'); throw new LogicException('Unauthorized operation accepted'); }
catch (WmeAjaxComplete $expected) {
    $response=json_decode(ob_get_contents(),true);
    wme_assert($response && $response['success']===false,'Attachment operations require appropriate capability');
}
finally { ob_end_clean(); $_POST=$_REQUEST=[]; wp_set_current_user($editor); }
update_option(WUTM_MEDIA_OPTION,$previous);
echo "Media workflow integration passed: lifecycle, stale state, verification, persistent batch and scan, shared-file protection.\n";
