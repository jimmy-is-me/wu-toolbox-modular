<?php
defined('ABSPATH') || exit;

if (is_admin()) require_once __DIR__.'/admin.php';

add_filter('script_loader_tag', static function ($tag, $handle) {
    if ($handle !== 'wutm-pdf') return $tag;
    return str_replace('<script ', '<script data-cfasync="false" data-no-optimize="1" data-no-defer="1" ', $tag);
}, 10, 2);

function wutm_pdf_options(array $raw): array {
    $a = array_merge(['id'=>0,'title'=>'','height'=>640,'mobile'=>560,'zoom'=>'width','download'=>true,
        'heading'=>true,'open'=>true,'sidebar'=>true,'search'=>true,'full'=>true,'page'=>1,'radius'=>13,'border'=>true],$raw);
    $out = ['id'=>(int)filter_var($a['id'], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]), 'title'=>sanitize_text_field($a['title']),
        'zoom'=>in_array($a['zoom'], ['width','page','actual'], true) ? $a['zoom'] : 'width'];
    foreach (['height'=>[320,1200],'mobile'=>[260,1000],'page'=>[1,999999],'radius'=>[0,40]] as $field=>$range) {
        $out[$field] = min($range[1], max($range[0], (int)$a[$field]));
    }
    foreach (['download','heading','open','sidebar','search','full','border'] as $field) {
        $out[$field] = filter_var($a[$field], FILTER_VALIDATE_BOOLEAN);
    }
    return $out;
}

function wutm_pdf_record($id) {
    $post = $id ? get_post($id) : null;
    return $post && $post->post_type === 'wutm_pdf_viewer' && $post->post_status === 'publish' && !$post->post_password ? $post : null;
}

add_action('init', static function () {
    register_post_type('wutm_pdf_viewer', ['public'=>false,'show_ui'=>false,'rewrite'=>false,
        'query_var'=>false,'supports'=>['title'],'can_export'=>true,'delete_with_user'=>false,
        'capabilities'=>array_fill_keys(['create_posts','edit_post','read_post','delete_post','edit_posts',
            'edit_others_posts','delete_posts','publish_posts','read_private_posts'],'manage_options')]);
    $attributes = [
        'id' => ['type' => 'integer', 'default' => 0],
        'title' => ['type' => 'string', 'default' => ''],
        'height' => ['type' => 'integer', 'default' => 640],
        'zoom' => ['type' => 'string', 'default' => 'width'],
        'download' => ['type' => 'boolean', 'default' => true],
    ];
    wp_register_script('wutm-pdf-editor', WUTM_URL . 'modules/pdf-viewer/editor.js',
        ['wp-blocks','wp-element','wp-components','wp-block-editor','wp-core-data','wp-data'], WUTM_VERSION, true);
    wp_localize_script('wutm-pdf-editor', 'wutmPdfAttributes', $attributes);
    register_block_type('wumetax/pdf', [
        'api_version' => 3, 'attributes' => $attributes,
        'editor_script' => 'wutm-pdf-editor', 'render_callback' => 'wutm_pdf_render',
    ]);
    add_shortcode('wutm_pdf', 'wutm_pdf_render');
});

function wutm_pdf_source($id) {
    $pdf = $id ? get_post($id) : null;

    if (!$pdf || $pdf->post_type !== 'attachment' || $pdf->post_mime_type !== 'application/pdf'
        || !in_array($pdf->post_status, ['inherit','publish'], true) || $pdf->post_password || get_post_status($pdf) !== 'publish') return false;
    if ($pdf->post_parent) {
        $parent = get_post($pdf->post_parent);
        if (!$parent || $parent->post_password || !is_post_publicly_viewable($parent)) return false;
    }
    $uploads = wp_get_upload_dir();
    $base = realpath($uploads['basedir']);
    $file = realpath(get_attached_file($id) ?: '');
    $url = wp_get_attachment_url($id);
    if (!$file || !$base || !str_starts_with(wp_normalize_path($file), trailingslashit(wp_normalize_path($base)))
        || !is_file($file) || !is_readable($file) || strtolower(pathinfo($file, PATHINFO_EXTENSION)) !== 'pdf'
        || !$url || !str_starts_with($url, trailingslashit($uploads['baseurl']))
        || !in_array(wp_parse_url($url, PHP_URL_SCHEME), ['https','http'], true)
        || !apply_filters('wutm_pdf_public_attachment', true, $id)) return false;

    return $url;
}

function wutm_pdf_render($attrs): string {
    $attrs = (array)$attrs;
    if (isset($attrs['viewer_id'])) {
        $record = wutm_pdf_record(filter_var($attrs['viewer_id'], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]));
        if (!$record) return '<p role="status">這份文件設定已移除，請聯絡網站管理員。</p>';
        $attrs = (array)get_post_meta($record->ID, '_wutm_pdf', true);
    }
    $a = wutm_pdf_options($attrs);
    $id = $a['id'];
    $url = wutm_pdf_source($id);
    if (!$url) return '<p role="status">找不到 PDF 或文件未公開，請聯絡網站管理員。</p>';
    $title = $a['title'] ?: (get_the_title($id) ?: 'PDF 文件');
    $zoom = $a['zoom'];
    $height = $a['height'];
    $style = sprintf('--pdf-mobile:%dpx;--pdf-radius:%dpx;--pdf-border:%dpx;', $a['mobile'], $a['radius'], $a['border'] ? 1 : 0);
    $assets = WUTM_URL . 'modules/pdf-viewer/';
    wp_enqueue_style('wutm-pdf', $assets . 'viewer.css', [], WUTM_VERSION);
    wp_enqueue_script('wutm-pdf', $assets . 'viewer.js', [], WUTM_VERSION, true);
    ob_start();
    ?>
    <section class="wutm-pdf" data-options="<?php echo esc_attr(wp_json_encode(array_intersect_key($a,array_flip(['page','sidebar','search','full'])))); ?>" aria-label="<?php echo esc_attr($title); ?>" data-zoom="<?php echo esc_attr($zoom); ?>" data-engine="<?php echo esc_url($assets . 'pdfjs/'); ?>" style="--pdf-height:<?php echo $height; ?>px;<?php echo esc_attr($style); ?>">
        <div class="pdf-bar">
            <?php if ($a['heading']): ?><strong><?php echo esc_html($title); ?></strong><?php endif; ?>
            <a class="pdf-open" <?php if (!$a['open']) echo 'hidden'; ?> href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer">另開 PDF</a>
            <?php if (filter_var($a['download'], FILTER_VALIDATE_BOOLEAN)): ?>
                <a class="pdf-download" href="<?php echo esc_url($url); ?>" download>下載</a>
            <?php endif; ?>
        </div>
        <div class="pdf-status" role="status">正在準備閱讀器，請啟用 JavaScript 或另開文件。</div>
        <noscript><a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer">另開 PDF</a></noscript>
    </section>
    <?php
    return ob_get_clean();
}
