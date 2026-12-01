<?php
/**
 * Module: custom-cursor
 * WUMETAX Minimal Cursor adapted for WU Toolbox Modular.
 */
defined('ABSPATH') || exit;

const WUTM_CUSTOM_CURSOR_OPTION = 'wutm_custom_cursor_options';

function wutm_custom_cursor_defaults(): array {
    return [
        'ring_color'  => '#b7ab98',
        'dot_color'   => '#b7ab98',
        'hover_color' => '#eb5939',
    ];
}

function wutm_custom_cursor_options(): array {
    $saved = get_option(WUTM_CUSTOM_CURSOR_OPTION, []);
    return wp_parse_args(is_array($saved) ? $saved : [], wutm_custom_cursor_defaults());
}

function wutm_custom_cursor_sanitize($input): array {
    $input = is_array($input) ? $input : [];
    $defaults = wutm_custom_cursor_defaults();
    $clean = [];
    foreach (array_keys($defaults) as $key) {
        $clean[$key] = sanitize_hex_color($input[$key] ?? '') ?: $defaults[$key];
    }
    return $clean;
}

add_action('admin_init', function (): void {
    register_setting('wutm_custom_cursor_group', WUTM_CUSTOM_CURSOR_OPTION, [
        'type' => 'array',
        'sanitize_callback' => 'wutm_custom_cursor_sanitize',
        'default' => wutm_custom_cursor_defaults(),
    ]);
});

add_action('admin_menu', function (): void {
    add_submenu_page(
        'wu-toolbox-modular',
        '自訂網站鼠標',
        '自訂網站鼠標',
        'manage_options',
        'wu-custom-cursor',
        'wutm_custom_cursor_settings_page'
    );
}, 999);

function wutm_custom_cursor_settings_page(): void {
    if (!current_user_can('manage_options')) return;
    $options = wutm_custom_cursor_options();
    wp_enqueue_script('wutm-custom-cursor', WUTM_URL . 'assets/js/custom-cursor.js', [], WUTM_VERSION, true);
    wutm_custom_cursor_styles(true);
    ?>
    <div class="wrap wutm-module-wrap">
        <h1>自訂網站鼠標</h1>
        <p class="wutm-module-subtitle">在使用滑鼠的桌面裝置顯示極簡圓環鼠標；手機與觸控裝置會自動使用原生操作方式。</p>
        <form method="post" action="options.php">
            <?php settings_fields('wutm_custom_cursor_group'); ?>
            <div class="card" style="max-width:900px;padding:24px;">
                <h2 style="margin-top:0;">鼠標顏色</h2>
                <section class="wutm-cursor-preview" aria-label="鼠標即時預覽" tabindex="0">
                    <p>即時預覽 · 移動滑鼠查看，顏色調整不需先儲存</p>
                    <button type="button" class="button">試試互動效果</button><label>輸入欄位連續預覽 <input type="text" placeholder="移入或輸入文字"></label><label>下拉欄位 <select><option>選項一</option><option>選項二</option></select></label>
                </section>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="wutm-cursor-ring">圓環顏色</label></th>
                        <td><input id="wutm-cursor-ring" type="color" name="<?php echo esc_attr(WUTM_CUSTOM_CURSOR_OPTION); ?>[ring_color]" value="<?php echo esc_attr($options['ring_color']); ?>"> <code><?php echo esc_html($options['ring_color']); ?></code><p class="description">一般狀態的外圈顏色。</p></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="wutm-cursor-dot">中心點顏色</label></th>
                        <td><input id="wutm-cursor-dot" type="color" name="<?php echo esc_attr(WUTM_CUSTOM_CURSOR_OPTION); ?>[dot_color]" value="<?php echo esc_attr($options['dot_color']); ?>"> <code><?php echo esc_html($options['dot_color']); ?></code><p class="description">一般狀態的中心圓點顏色。</p></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="wutm-cursor-hover">互動顏色</label></th>
                        <td><input id="wutm-cursor-hover" type="color" name="<?php echo esc_attr(WUTM_CUSTOM_CURSOR_OPTION); ?>[hover_color]" value="<?php echo esc_attr($options['hover_color']); ?>"> <code><?php echo esc_html($options['hover_color']); ?></code><p class="description">移到連結、按鈕與可點擊元件時使用。</p></td>
                    </tr>
                </table>
                <?php submit_button('儲存設定'); ?>
            </div>
        </form>
    </div>
    <?php
}

// Both instances use the same rules. The admin instance only owns its preview.
function wutm_custom_cursor_styles(bool $preview = false): void {
    $options = wutm_custom_cursor_options();
    ?>
    <style id="wutm-minimal-cursor-css"<?php if ($preview) echo ' data-preview'; ?>>
    @media (hover:hover) and (pointer:fine){
        html.wutm-cursor-enabled,html.wutm-cursor-enabled body,html.wutm-cursor-enabled body *,
        .wutm-cursor-preview.wutm-cursor-enabled,.wutm-cursor-preview.wutm-cursor-enabled *{cursor:none!important}
        <?php echo $preview ? '.wutm-cursor-preview' : '#wutm-minimal-cursor'; ?>{
            --cursor-ring:<?php echo esc_attr($options['ring_color']); ?>;
            --cursor-dot:<?php echo esc_attr($options['dot_color']); ?>;
            --cursor-hover:<?php echo esc_attr($options['hover_color']); ?>;
        }
        #wutm-minimal-cursor{position:fixed;inset:0 auto auto 0;width:0;height:0;pointer-events:none;opacity:0;contain:layout style;margin:0;padding:0;border:0;background:transparent;overflow:visible}
        .wutm-cursor-visible #wutm-minimal-cursor:popover-open{opacity:1}
        #wutm-minimal-cursor::backdrop{display:none}
        #wutm-minimal-cursor>i{position:absolute;top:0;left:0;display:block;box-sizing:border-box;border-radius:50%;pointer-events:none}
        #wutm-minimal-cursor .wutm-cursor-ring{width:28px;height:28px;border:1px solid var(--cursor-ring);background:transparent;transition:width 180ms cubic-bezier(.16,1,.3,1),height 180ms cubic-bezier(.16,1,.3,1),border-color 180ms cubic-bezier(.16,1,.3,1),background-color 180ms cubic-bezier(.16,1,.3,1)}
        #wutm-minimal-cursor .wutm-cursor-dot{width:8px;height:8px;border:1px solid rgba(20,28,43,.45);background:var(--cursor-dot);transition:background-color 180ms cubic-bezier(.16,1,.3,1)}
        #wutm-minimal-cursor.wutm-cursor-hover .wutm-cursor-ring{width:42px;height:42px;border-color:var(--cursor-hover);background-color:color-mix(in srgb,var(--cursor-hover) 6%,transparent)}
        #wutm-minimal-cursor.wutm-cursor-hover .wutm-cursor-dot{background:var(--cursor-hover)}
    }
    @media (prefers-reduced-motion:reduce){#wutm-minimal-cursor>i{transition:none!important}}
    </style>
    <?php
}

add_action('wp_head', function (): void {
    if (!is_admin()) wutm_custom_cursor_styles();
}, 1);
add_action('wp_enqueue_scripts', function (): void {
    if (!is_admin()) wp_enqueue_script('wutm-custom-cursor', WUTM_URL . 'assets/js/custom-cursor.js', [], WUTM_VERSION, true);
});
