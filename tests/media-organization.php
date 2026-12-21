<?php
/** Called by the existing disposable WordPress/GD integration fixture. */
defined('WP_CLI') && WP_CLI && function_exists('wme_fixture') || exit;

$previous=get_option(WUTM_MEDIA_OPTION);
$nonce=substr(wp_generate_uuid4(),0,8);
$png=wme_fixture('organize-'.$nonce.'.png');
$logo=wme_fixture('organize-logo-'.$nonce.'.png');
$source=wutm_media_local_file(get_attached_file($png));
$sourceMeta=wp_get_attachment_metadata($png);
$old=wme_public_image_url(wme_file_relative($source));
$thumb=wme_public_image_url(wme_file_relative(wme_image_files($source,$sourceMeta)['size:thumbnail']));
$medium=wme_public_image_url(wme_file_relative(wme_image_files($source,$sourceMeta)['size:medium']));
$original='<!-- wp:image {"id":'.$png.',"sizeSlug":"large","linkDestination":"none"} -->'."\n".'<figure class="wp-block-image"><img class="wp-image-'.$png.'" alt="保留 ALT" src="'.$old.'" srcset="'.$thumb.' 150w, '.$medium.' 300w"><figcaption>保留圖說</figcaption></figure>'."\n".'<!-- /wp:image -->';
$post=wp_insert_post(wp_slash(['post_title'=>'媒體整理文章','post_status'=>'publish','post_content'=>$original]));
$external='<img src="https://example.net/x/'.basename($source).'">';
$builder=wp_insert_post(['post_title'=>'頁面編輯器測試','post_status'=>'publish','post_content'=>$external]);
update_post_meta($builder,'_elementor_data',wp_slash(wp_json_encode(['image'=>$old])));
update_option(WUTM_MEDIA_OPTION,['profiles'=>['org'=>['text'=>'','logo'=>$logo,'opacity'=>70]],'profile'=>'org']);
wme_assert(wme_run_media_task($png,'stamp')['status']==='success','Case: batch target stamped');
$first=get_attached_file($png);
wme_assert(get_post_field('post_content',$post,'raw')===$original,'Processing does not automatically edit posts');
$profile=get_option(WUTM_MEDIA_OPTION);
$profile['profiles']['org']['opacity']=45;
update_option(WUTM_MEDIA_OPTION,$profile);
wme_assert(wme_run_media_task($png,'stamp')['status']==='success' && get_attached_file($png)!==$first && is_file($first),'Same-format restamp leaves old URL available');
wme_assert(wme_run_media_task($png,'convert')['status']==='success','PNG/WebP conversion uses same metadata history');
$current=wutm_media_local_file(get_attached_file($png));
wme_assert(wp_get_image_mime($current)==='image/webp','Current file is WebP');
$history=array_column(get_post_meta($png,'_wutm_media_source',false),null,'file');
$relative=wme_file_relative($source);
wme_assert(isset($history[$relative]) && $history[$relative]['slot']==='full','Old main-file role persists across processing');
$report=wme_article_report($png,basename($source));
$entries=array_column($report['articles'],null,'id');
wme_assert($report['candidates']>=2 && count($entries[$post]['changes'])===3 && $entries[$builder]['manual'] && !$entries[$builder]['approve'],'Separate trusted HTML and manual builder refs');
$record=['attachment'=>$png,'path'=>$source,'relative'=>$relative,'sha'=>$history[$relative]['sha']];
wme_assert(wme_cleanup_reason($record)!=='','Old active links block cleanup');
$custom=wme_article_plan('<!-- wp:greenshift-blocks/image {"url":"'.$old.'"} /-->'.$external,wme_replacement_urls($png),basename($source));
wme_assert(!$custom['changes'] && $custom['manual'],'Unsupported block and external URL unchanged');
wme_apply_article($png,$post,basename($source),$entries[$post]['approve'],false);
$updated=get_post_field('post_content',$post,'raw');
wme_assert(str_contains($updated,'.webp') && !str_contains($updated,$old) && !str_contains($updated,$thumb) && !str_contains($updated,$medium),'Main image and two srcset sizes point to the new WebP');
wme_assert(str_contains($updated,'保留 ALT') && str_contains($updated,'保留圖說') && parse_blocks($updated)[0]['attrs']['id']===$png,'Alt, caption and Gutenberg ID retained');
wme_assert(get_post_field('post_content',$builder,'raw')===$external,'Builder post untouched');
$rows=array_column(wme_article_report($png,basename($source))['articles'],null,'id');
wme_assert(!empty($rows[$post]['undo']) && !$rows[$post]['changes'],'Recheck sees no old URL in updated core block and provides undo');
wme_apply_article($png,$post,basename($source),$rows[$post]['undo'],true);
wme_assert(get_post_field('post_content',$post,'raw')===$original,'Exact article undo');
$rows=array_column(wme_article_report($png,basename($source))['articles'],null,'id');
wme_apply_article($png,$post,basename($source),$rows[$post]['approve'],false);
wp_delete_post($builder,true);
$shared=wp_insert_attachment(['post_mime_type'=>'image/png','post_title'=>'Shared'],wme_wp_path($source));
wme_assert(wme_cleanup_reason($record)!=='','Another attachment pointing at source blocks cleanup');
update_attached_file($shared,wme_wp_path($current)); // Detach without deleting either physical file.
$ref=get_post_meta($png,'_wutm_master',true);
$vault=wme_archive_path($ref['token'],false);
rename($vault,$vault.'.hold');
try { wme_assert(wme_cleanup_reason($record)==='私人原圖備份缺失或驗證失敗','Missing backup blocks cleanup'); }
finally { rename($vault.'.hold',$vault); }
$raw=file_get_contents($source);
file_put_contents($source,$raw.'external-change');
wme_assert(wme_cleanup_reason($record)!=='','Externally edited historical file blocks cleanup');
file_put_contents($source,$raw);
wme_assert(wme_cleanup_reason($record)==='','Known references gone, backup and old bytes verified '.wme_cleanup_reason($record));
$bytes=wp_filesize($source);
$result=wme_cleanup_mutate(999,$record,wp_create_nonce('wme_cleanup_999_'.$record['sha']),false);
wme_assert($result['bytes']===$bytes && !file_exists($source) && is_file($current) && wme_original($ref)===$raw,'Explicit cleanup releases measured old bytes and preserves verified original');
$rows=array_column(wme_article_report($png,basename($source))['articles'],null,'id');
$blocked=false;
try { wme_apply_article($png,$post,basename($source),$rows[$post]['undo'],true); }
catch (RuntimeException $e) { $blocked=$e->getMessage()==='請先復原這篇文章需要的舊檔'; }
wme_assert($blocked,'Undo cannot restore a broken public URL');
update_option(WUTM_MEDIA_OPTION,$previous);
WP_CLI::success('Media organization passed: old main and multi-size URLs, same-format stamp, WebP, builder scope, exact post undo, shared files, missing backup, external changes, explicit cleanup and byte accounting.');
