<?php
/**
 * Module: post-optimization
 * Loaded only when enabled in WU Toolbox Modular.
 */

if (!defined('ABSPATH')) exit;

/*
 * WumetaxToolkit - Post Optimization
 * - 文章瀏覽量統計（真實計數 + 管理員調整 + Cookie 防重複）
 * - 自動文章目錄（TOC）
 * - 平滑捲動與偏移量設定
 */

// ========== 常數快取（避免重複 get_option）==========

// ✅ 修正：加入 $reset 參數，避免同一 request 快取舊值
function wu_post_opts( bool $reset = false ): array {
    static $opts = null;
    if ( $reset || $opts === null ) {
        $opts = [
            'auto_display'  => (int) get_option('wu_views_auto_display', 0),
            'admin_display' => (int) get_option('wu_views_admin_display', 0),
            'display_mode'  => get_option('wu_views_display_mode', 'total'),
            'toc_enable'    => (int) get_option('wu_toc_enable', 1),
            'toc_min'       => (int) get_option('wu_toc_min_headings', 2),
            'toc_offset'    => (int) get_option('wu_toc_scroll_offset', 100),
        ];
    }
    return $opts;
}

// ========== 瀏覽量功能 ==========

function wu_get_post_views(int $post_id = 0, string $mode = 'total'): int {
    $post_id = $post_id ?: (int) get_the_ID();
    if (!$post_id) return 0;
    $real   = (int) get_post_meta($post_id, '_wu_views_real',   true);
    $offset = (int) get_post_meta($post_id, '_wu_views_offset', true);
    return $mode === 'real' ? $real : max(0, $real + $offset);
}

// ✅ 修正：改用 SQL 原子累加，避免高流量競態條件（Race Condition）
function wu_increment_post_views(): void {
    if (!is_singular('post')) return;
    if (is_user_logged_in() && current_user_can('manage_options')) return;

    $post_id = (int) get_queried_object_id();
    if (!$post_id) return;

    $cookie_key = 'wu_viewed_' . $post_id;
    if (!empty($_COOKIE[$cookie_key])) return;

    global $wpdb;
    $existing = get_post_meta($post_id, '_wu_views_real', true);

    if ($existing === '') {
        add_post_meta($post_id, '_wu_views_real', 1, true);
    } else {
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->postmeta}
             SET meta_value = meta_value + 1
             WHERE post_id = %d AND meta_key = '_wu_views_real'",
            $post_id
        ));
    }

    if (!headers_sent()) {
        setcookie($cookie_key, '1', time() + DAY_IN_SECONDS, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true);
    }
}
add_action('template_redirect', 'wu_increment_post_views');

// 短代碼 [wu_views id="" show="real|total"]
add_shortcode('wu_views', function(array $atts): string {
    $atts = shortcode_atts(['id' => 0, 'show' => 'total'], $atts, 'wu_views');
    $id   = (int) $atts['id'] ?: (int) get_the_ID();
    $show = $atts['show'] === 'real' ? 'real' : 'total';
    return (string) wu_get_post_views($id, $show);
});

// 前台自動顯示瀏覽量
add_filter('the_content', function(string $content): string {
    if (!is_singular('post')) return $content;
    $opts = wu_post_opts();
    if (!$opts['auto_display']) return $content;
    $mode  = $opts['display_mode'] === 'real' ? 'real' : 'total';
    $views = wu_get_post_views((int) get_the_ID(), $mode);
    if ($views > 0 && !is_feed()) {
        wp_enqueue_script('wu-post-views', WUTM_URL.'assets/js/post-views.js', [], WUTM_VERSION, true);
    }
    // Announce the actual count once. Only the decorative copy animates.
    return $content . '<div class="wu-views" style="opacity:.8;font-size:.9em;margin-top:1em;">'
        . '<svg aria-hidden="true" width="1em" height="1em" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" style="display:inline-block;vertical-align:-.14em;margin-inline-end:.35em">'
        . '<path d="M2 12Q6 5 12 5T22 12Q18 19 12 19T2 12Z"/><circle cx="12" cy="12" r="3"/></svg>'
        . '瀏覽量：<span role="img" aria-label="'.esc_attr((string)$views).'">'
        . '<span aria-hidden="true" data-wu-count style="display:inline-block;font-weight:600;font-variant-numeric:tabular-nums;min-width:'.strlen((string)$views).'ch">'
        . esc_html((string)$views).'</span></span></div>';
});

// 後台文章列表欄位
add_filter('manage_post_posts_columns', function(array $cols): array {
    if (wu_post_opts()['admin_display']) {
        $cols['wu_views'] = '瀏覽量';
    }
    return $cols;
});

add_action('manage_post_posts_custom_column', function(string $col, int $post_id): void {
    if ($col !== 'wu_views' || !wu_post_opts()['admin_display']) return;
    $real   = (int) get_post_meta($post_id, '_wu_views_real',   true);
    $offset = (int) get_post_meta($post_id, '_wu_views_offset', true);
    echo '<span title="真實：' . $real . ' + 調整：' . $offset . '">' . ($real + $offset) . '</span>';
}, 10, 2);

// 可排序欄位
add_filter('manage_edit-post_sortable_columns', function(array $columns): array {
    if (wu_post_opts()['admin_display']) {
        $columns['wu_views'] = 'wu_views';
    }
    return $columns;
});

add_action('pre_get_posts', function(WP_Query $query): void {
    if (!is_admin() || !$query->is_main_query()) return;
    if ($query->get('orderby') !== 'wu_views') return;
    // total = real + offset，WordPress 無法直接加總，以 real 排序作為近似
    $query->set('meta_key', '_wu_views_real');
    $query->set('orderby',  'meta_value_num');
});

// 快速編輯欄位
add_action('quick_edit_custom_box', function(string $column_name, string $post_type): void {
    if ($post_type !== 'post' || $column_name !== 'wu_views') return;
    if (!wu_post_opts()['admin_display']) return;
    wp_nonce_field('wu_views_quick_edit_nonce', 'wu_views_quick_edit_nonce_field');
    echo '<fieldset class="inline-edit-col-left"><div class="inline-edit-col">';
    echo '<label class="inline-edit-group"><span class="title">瀏覽量調整</span>';
    echo '<input type="number" name="wu_views_offset" value="0" class="ptitle" style="width:100px;">';
    echo '</label></div></fieldset>';
}, 10, 2);

// save_post 雙路徑 nonce 驗證
add_action('save_post_post', function(int $post_id): void {
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (!current_user_can('edit_post', $post_id)) return;

    // Meta box 儲存
    if (isset($_POST['wu_views_meta_box_nonce'])
        && wp_verify_nonce($_POST['wu_views_meta_box_nonce'], 'wu_views_meta_box')) {
        update_post_meta($post_id, '_wu_views_offset', (int) ($_POST['wu_views_offset'] ?? 0));
        wu_post_opts(true);
        return;
    }

    // Quick Edit 儲存
    if (isset($_POST['wu_views_quick_edit_nonce_field'])
        && wp_verify_nonce($_POST['wu_views_quick_edit_nonce_field'], 'wu_views_quick_edit_nonce')
        && isset($_POST['wu_views_offset'])) {
        update_post_meta($post_id, '_wu_views_offset', (int) $_POST['wu_views_offset']);
        wu_post_opts(true);
    }
});

// Meta Box（文章編輯頁）
add_action('add_meta_boxes', function(): void {
    if (!wu_post_opts()['admin_display']) return;
    add_meta_box('wu_views_box', '瀏覽量', function(WP_Post $post): void {
        $real   = (int) get_post_meta($post->ID, '_wu_views_real',   true);
        $offset = (int) get_post_meta($post->ID, '_wu_views_offset', true);
        ?>
        <p>真實瀏覽量：<strong><?php echo $real; ?></strong></p>
        <p>總瀏覽量：<strong><?php echo $real + $offset; ?></strong></p>
        <p>
            <label>
                瀏覽量調整（顯示加總）<br>
                <input type="number" name="wu_views_offset" value="<?php echo esc_attr($offset); ?>" style="width:120px;">
            </label>
        </p>
        <p class="description">調整值可為正數或負數，不影響真實計數。</p>
        <?php
        wp_nonce_field('wu_views_meta_box', 'wu_views_meta_box_nonce');
    }, 'post', 'side', 'default');
});

// ========== 文章目錄（TOC）==========

require_once __DIR__.'/toc-settings.php';
require_once __DIR__.'/toc-index.php';

function wu_generate_toc(string $content): string {
    if (!is_singular('post') || !is_main_query() || get_the_ID() !== get_queried_object_id()
        || post_password_required() || str_contains($content, 'data-wu-toc-root')
        || (function_exists('is_feed') && is_feed())) return $content;
    $opts = wu_post_opts();
    if (!$opts['toc_enable']) return $content;
    $config = wu_toc_settings();
    $toc_items = wu_toc_index($content, $config['levels']);
    if (!$toc_items || count($toc_items) < $opts['toc_min']) return $content;
    $island = $config['mode'] !== 'inline' && ($config['desktop'] || $config['mobile']);
    wu_toc_assets($island);

    // Stream the original bytes once, changing only missing, invalid or duplicate IDs.
    $result = '';
    $cursor = 0;
    foreach ($toc_items as $item) {
        if (!$item['edit']) continue;
        [$at,$length] = $item['edit'];
        $result .= substr($content,$cursor,$at-$cursor).' id="'.esc_attr($item['id']).'"';
        $cursor = $at + $length;
    }
    $content = $result.substr($content,$cursor);
    $toc_id = wp_unique_id( 'wu-toc-' );
    $render = function ( $items ) use ( &$render, $toc_id, $config ) {
        $html = '';
        for ( $i = 0, $count = count( $items ); $i < $count; $i++ ) {
            $item = $items[$i];
            $children = [];
            while ( $i + 1 < $count && $items[$i + 1]['level'] > $item['level'] ) $children[] = $items[++$i];
            $child_id = wp_unique_id( $toc_id . '-children-' );
            $html .= '<div class="wu-toc-group"><div class="wu-toc-row"><a href="#' . esc_attr( rawurlencode($item['id']) ) . '" class="wu-toc-link">' . ($config['numbers'] ? '<span class="wu-toc-num">' . esc_html( $item['number'] ) . '</span>' : '') . '<span class="wu-toc-text">' . esc_html( $item['text'] ) . '</span></a>';
            if ( $children ) $html .= '<button type="button" class="wu-toc-toggle" aria-expanded="true" aria-controls="' . esc_attr( $child_id ) . '" aria-label="' . esc_attr( $item['text'] . '：展開或收合子章節' ) . '" hidden><span aria-hidden="true"></span></button>';
            $html .= '</div>';
            if ( $children ) $html .= '<div class="wu-toc-children" id="' . esc_attr( $child_id ) . '"><div>' . $render( $children ) . '</div></div>';
            $html .= '</div>';
        }
        return $html;
    };
    $extra = $island ? ' data-wu-island="'.esc_attr(wp_json_encode($config)).'"' : '';
    $toc_html = '<nav class="wu-toc-container" data-wu-toc-root="'.esc_attr($toc_id).'"'.$extra.' aria-label="文章目錄" data-scroll-offset="' . (int) $opts['toc_offset'] . '"><div class="wu-toc-header"><div class="wu-toc-title">目錄 <span class="wu-toc-count">' . count( $toc_items ) . ' 個標題</span></div><div class="wu-toc-actions" role="group" aria-label="子章節操作" hidden><button type="button" data-toc-action="expand">全部展開</button><button type="button" data-toc-action="collapse">收合子項目</button></div></div><div class="wu-toc-nav">' . $render( $toc_items ) . '</div></nav>';

    $at = $toc_items[0]['start'];
    if (!preg_match('/^<h[2-6]\b/i',substr($content,$at,5))) $at = 0;
    $output = substr_replace($content, $toc_html, $at, 0);
    if (!$island) return $output;
    return '<span class="wu-toc-bound" data-wu-start="'.esc_attr($toc_id).'" aria-hidden="true"></span>'
        .$output.'<span class="wu-toc-bound" data-wu-end="'.esc_attr($toc_id).'" aria-hidden="true"></span>';
}
// Index rendered blocks and shortcodes, before the connector appends its FAQ.
add_filter('the_content', 'wu_generate_toc', 20);

// ========== 設定頁面 ==========

add_action('admin_menu', function(): void {
    add_submenu_page(
        'wu-toolbox-modular',
        '文章目錄設定',
        '文章目錄設定',
        'manage_options',
        'wu-post-optimization',
        'wu_post_optimization_settings_page'
    );
});

function wu_post_optimization_settings_page(): void {
    if (!current_user_can('manage_options')) wp_die('權限不足');

    if (isset($_POST['submit'])) {
        check_admin_referer('wu_post_optimization_settings');

        update_option('wu_views_auto_display',  isset($_POST['wu_views_auto_display'])  ? 1 : 0);
        update_option('wu_views_admin_display', isset($_POST['wu_views_admin_display']) ? 1 : 0);
        update_option('wu_views_display_mode',  ($_POST['wu_views_display_mode'] ?? '') === 'real' ? 'real' : 'total');
        update_option('wu_toc_enable',          isset($_POST['wu_toc_enable']) ? 1 : 0);
        update_option('wu_toc_min_headings',    min(100, max(1, (int) ($_POST['wu_toc_min_headings'] ?? 2))));
        update_option('wu_toc_scroll_offset',   min(500, max(0, (int) ($_POST['wu_toc_scroll_offset'] ?? 100))));
        if (isset($_POST['wu_toc']) && is_array($_POST['wu_toc'])) {
            update_option('wu_toc_island', wu_toc_settings(wp_unslash($_POST['wu_toc'])));
        }

        // ✅ 儲存後清除快取，確保頁面即時反映新設定
        wu_post_opts(true);

        echo '<div class="notice notice-success is-dismissible"><p>✅ 設定已儲存。</p></div>';
    }

    $v_auto   = (int) get_option('wu_views_auto_display', 0);
    $v_admin  = (int) get_option('wu_views_admin_display', 0);
    $v_mode   = get_option('wu_views_display_mode', 'total');
    $t_enable = (int) get_option('wu_toc_enable', 1);
    $t_min    = (int) get_option('wu_toc_min_headings', 2);
    $t_offset = (int) get_option('wu_toc_scroll_offset', 100);
    ?>
    <div class="wrap">
        <h1>文章目錄設定</h1>
        <form method="post">
            <?php wp_nonce_field('wu_post_optimization_settings'); ?>
            <table class="form-table" role="presentation">

                <tr><th colspan="2"><h2 style="margin:0;">📊 瀏覽量設定</h2></th></tr>
                <tr>
                    <th scope="row">前台自動顯示</th>
                    <td><label>
                        <input type="checkbox" name="wu_views_auto_display" value="1" <?php checked(1, $v_auto); ?>>
                        在文章內容後自動顯示瀏覽量
                    </label></td>
                </tr>
                <tr>
                    <th scope="row">後台顯示設定</th>
                    <td><label>
                        <input type="checkbox" name="wu_views_admin_display" value="1" <?php checked(1, $v_admin); ?>>
                        在文章列表和編輯頁面顯示瀏覽量欄位
                    </label></td>
                </tr>
                <tr>
                    <th scope="row">顯示模式</th>
                    <td>
                        <label><input type="radio" name="wu_views_display_mode" value="total" <?php checked('total', $v_mode); ?>> 真實 + 管理員調整</label><br>
                        <label><input type="radio" name="wu_views_display_mode" value="real"  <?php checked('real',  $v_mode); ?>> 只顯示真實瀏覽量</label>
                    </td>
                </tr>

                <tr><th colspan="2"><h2 style="margin:2em 0 0;">📋 文章目錄設定</h2></th></tr>
                <tr>
                    <th scope="row">啟用目錄功能</th>
                    <td>
                        <label>
                            <input type="checkbox" name="wu_toc_enable" value="1" <?php checked(1, $t_enable); ?>>
                            自動產生文章目錄
                        </label>
                        <p class="description">內嵌目錄顯示於第一個標題前，動態島固定於畫面底部。</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">最少標題數量</th>
                    <td>
                        <input type="number" name="wu_toc_min_headings" value="<?php echo esc_attr($t_min); ?>" min="1" max="100" style="width:80px;"> 個
                        <p class="description">文章至少需要幾個標題才顯示目錄</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">捲動偏移量</th>
                    <td>
                        <input type="number" name="wu_toc_scroll_offset" value="<?php echo esc_attr($t_offset); ?>" min="0" max="500" style="width:80px;"> px
                        <p class="description">點擊目錄時，標題與畫面頂端的距離（防止被固定選單遮住）</p>
                    </td>
                </tr>

                <?php wu_toc_controls(); ?>
            </table>
            <?php submit_button('儲存設定'); ?>
        </form>

        <hr>
        <h2>使用說明</h2>
        <h3>瀏覽量功能</h3>
        <ul>
            <li><strong>短代碼：</strong><code>[wu_views id="" show="real|total"]</code></li>
            <li><strong>累計計算：</strong>所有瀏覽量為累計數值，不會每日重置</li>
            <li><strong>防重複：</strong>同一訪客 24 小時內重複瀏覽不計入（Cookie 判斷）</li>
            <li><strong>管理員免計：</strong>管理員身份瀏覽不計入統計</li>
            <li><strong>調整功能：</strong>可在文章編輯頁面或快速編輯中調整顯示數字</li>
        </ul>
        <h3>目錄功能</h3>
        <ul>
            <li>自動偵測文章中的 H2~H6 標題，支援含 class/style 等屬性的標題</li>
            <li>達到最少標題數量才會顯示目錄</li>
            <li>自動產生階層編號（H2=1, H3=1.1, H4=1.1.1）</li>
            <li>點擊目錄項目會平滑捲動並更新網址 hash，方便直接分享</li>
            <li>可使用 data-toc-ignore 排除標題、data-toc-title 自訂文字、data-toc-depth 指定 2～6 階，或 data-toc 納入其他文字元素。</li>
        </ul>
    </div>
    <?php
}
