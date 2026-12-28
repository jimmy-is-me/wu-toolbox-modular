<?php
defined('ABSPATH') || exit;

add_action('admin_menu', static function () {
    add_submenu_page('wu-toolbox-modular', 'PDF 檢視器', 'PDF 檢視器', 'manage_options', 'wu-pdf-viewer', static function () {
        if (!current_user_can('manage_options') || (!wutm_toolbox_can_manage() && !wutm_module_is_shared('pdf-viewer'))) {
            wp_die('權限不足。', '', ['response' => 403]);
        }
        wp_enqueue_media();
        wp_enqueue_script('wutm-pdf-picker', WUTM_URL . 'modules/pdf-viewer/picker.js', ['media-editor'], WUTM_VERSION, true);
        wutm_admin_page_open('PDF 檢視器', '在文章插入「PDF 檢視器」區塊，或選取公開文件後複製短代碼。');
        ?>
        <div class="card" id="wutm-pdf-picker">
            <h2>建立短代碼</h2>
            <p>請使用本站媒體庫的公開 PDF。隱藏下載按鈕仍可透過「另開 PDF」存取檔案。</p>
            <button type="button" class="button button-primary">選取 PDF</button>
            <span role="status"></span>
            <p><label>顯示標題 <input type="text" placeholder="預設使用附件標題"></label></p>
            <p><label>閱讀區高度（像素） <input type="number" min="320" max="1200" value="640"></label></p>
            <p><label>初始縮放 <select><option value="width">符合寬度</option><option value="page">整頁</option><option value="actual">100%</option></select></label></p>
            <p><label><input type="checkbox" checked> 顯示下載按鈕</label></p>
            <label>短代碼 <textarea class="widefat" rows="3" readonly placeholder="選取文件後產生"></textarea></label>
            <p>選取上方文字複製到文章。變更這裡的選項不會修改已插入的文件。</p>
        </div>
        <?php
        wutm_admin_page_close();
    });
});

add_action('init', static function () {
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

function wutm_pdf_render($attrs): string {
    $a = shortcode_atts(['id'=>0, 'title'=>'', 'height'=>640, 'zoom'=>'width', 'download'=>true], (array) $attrs);
    $id = filter_var($a['id'], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    $pdf = $id ? get_post($id) : null;
    $error = '<p role="status">找不到 PDF 或文件未公開，請聯絡網站管理員。</p>';
    if (!$pdf || $pdf->post_type !== 'attachment' || $pdf->post_mime_type !== 'application/pdf'
        || !in_array($pdf->post_status, ['inherit','publish'], true) || $pdf->post_password || get_post_status($pdf) !== 'publish') return $error;
    if ($pdf->post_parent) {
        $parent = get_post($pdf->post_parent);
        if (!$parent || $parent->post_password || !is_post_publicly_viewable($parent)) return $error;
    }
    $uploads = wp_get_upload_dir();
    $base = realpath($uploads['basedir']);
    $file = realpath(get_attached_file($id) ?: '');
    $url = wp_get_attachment_url($id);
    if (!$file || !$base || !str_starts_with(wp_normalize_path($file), trailingslashit(wp_normalize_path($base)))
        || !is_file($file) || !is_readable($file) || strtolower(pathinfo($file, PATHINFO_EXTENSION)) !== 'pdf'
        || !$url || !str_starts_with($url, trailingslashit($uploads['baseurl']))
        || !in_array(wp_parse_url($url, PHP_URL_SCHEME), ['https','http'], true)
        || !apply_filters('wutm_pdf_public_attachment', true, $id)) return $error;

    $title = sanitize_text_field($a['title']) ?: (get_the_title($id) ?: 'PDF 文件');
    $zoom = in_array($a['zoom'], ['width','page','actual'], true) ? $a['zoom'] : 'width';
    $height = min(1200, max(320, (int) $a['height']));
    $assets = WUTM_URL . 'modules/pdf-viewer/';
    wp_enqueue_style('wutm-pdf', $assets . 'viewer.css', [], WUTM_VERSION);
    wp_enqueue_script('wutm-pdf', $assets . 'viewer.js', [], WUTM_VERSION, true);
    ob_start();
    ?>
    <section class="wutm-pdf" aria-label="<?php echo esc_attr($title); ?>" data-zoom="<?php echo esc_attr($zoom); ?>" data-engine="<?php echo esc_url($assets . 'pdfjs/'); ?>" style="--pdf-height:<?php echo $height; ?>px">
        <div class="pdf-bar">
            <strong><?php echo esc_html($title); ?></strong>
            <a class="pdf-open" href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer">另開 PDF</a>
            <?php if (filter_var($a['download'], FILTER_VALIDATE_BOOLEAN)): ?>
                <a class="pdf-download" href="<?php echo esc_url($url); ?>" download>下載</a>
            <?php endif; ?>
        </div>
        <div class="pdf-status" role="status">可直接另開 PDF。內嵌閱讀需要支援 JavaScript 的瀏覽器。</div>
    </section>
    <?php
    return ob_get_clean();
}
