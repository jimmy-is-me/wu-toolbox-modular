<?php
/** Isolated WP-CLI fixture: wp eval-file tests/pdf-viewer.php with PDF viewer enabled. */
if (!defined('WP_CLI') || !WP_CLI) exit;
if (!shortcode_exists('wutm_pdf')) throw new RuntimeException('Enable pdf-viewer in the test site.');
$check = static function ($ok, $case) {
    if (!$ok) throw new RuntimeException($case);
};
$parent = wp_insert_post(['post_type'=>'page','post_status'=>'private','post_title'=>'PDF test']);
$file = wp_upload_bits(wp_generate_uuid4().'.pdf', null, '%PDF-1.4');
if ($file['error']) throw new RuntimeException($file['error']);
$id = wp_insert_attachment(['post_mime_type'=>'application/pdf','post_status'=>'inherit'], $file['file'], $parent);
try {
    $shortcode = '[wutm_pdf id="'.$id.'" height="9000" download="0"]';
    $check(!str_contains(do_shortcode($shortcode), 'pdf-open'), 'Private parent');
    wp_update_post(['ID'=>$parent,'post_status'=>'publish','post_password'=>'secret']);
    $check(!str_contains(do_shortcode($shortcode), 'pdf-open'), 'Protected parent');
    wp_update_post(['ID'=>$parent,'post_password'=>'']);
    $html = do_shortcode($shortcode);
    $check(str_contains($html,'pdf-open') && str_contains($html,'1200px') && !str_contains($html,'pdf-download'), 'Shortcode');
    $check(str_contains(do_blocks('<!-- wp:wumetax/pdf {"id":'.$id.'} /-->'),'pdf-download'), 'Block');
    $check(!str_contains(do_shortcode('[wutm_pdf id="'.$parent.'"]'), 'pdf-open'), 'Non-attachment');
    $viewer = wp_insert_post(['post_type'=>'wutm_pdf_viewer','post_status'=>'publish','post_title'=>'PDF config',
        'meta_input'=>['_wutm_pdf'=>['id'=>$id,'height'=>488,'title'=>'Managed','download'=>false]]]);
    $fixed = '[wutm_pdf viewer_id="'.$viewer.'"]';
    $managed = do_shortcode($fixed);
    $check(str_contains($managed,'488px') && str_contains($managed,'Managed') && !str_contains($managed,'pdf-download'), 'Saved viewer');
    update_post_meta($viewer,'_wutm_pdf',['id'=>$id,'title'=>'Updated']);
    $check(str_contains(do_shortcode($fixed),'Updated'), 'Synchronized settings');
    wp_delete_post($viewer,true);
    $check(!str_contains(do_shortcode($fixed),'pdf-open') && get_post($id) && is_file($file['file']), 'Remove settings only');
    add_filter('wutm_pdf_public_attachment','__return_false');
    $check(!str_contains(do_shortcode($shortcode), 'pdf-open'), 'Access filter');
    WP_CLI::success('PDF visibility, shortcode and block passed.');
} finally {
    remove_filter('wutm_pdf_public_attachment','__return_false');
    if (!empty($viewer) && wutm_pdf_record($viewer)) wp_delete_post($viewer,true);
    wp_delete_attachment($id,true);
    wp_delete_post($parent,true);
}
