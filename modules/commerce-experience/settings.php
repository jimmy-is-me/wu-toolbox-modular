<?php
defined('ABSPATH') || exit;

function wutm_commerce_flags(): array {
    return ['account'=>'會員中心','cart'=>'購物車','checkout'=>'傳統結帳','products'=>'商品外觀','sticky'=>'手機購物車結帳列',
        'favorites'=>'我的收藏','invoice'=>'常用發票','drawer'=>'短代碼側邊購物車'];
}
function wutm_commerce_colors(): array {
    return ['accent'=>'主要顏色','focus'=>'焦點色','background'=>'背景','card'=>'卡片背景','text'=>'主要文字','muted'=>'次要文字','border'=>'邊框'];
}
function wutm_commerce_sizes(): array {
    return ['radius'=>['圓角',0,32,14],'gap'=>['區塊間距',8,40,20],'width'=>['最大寬度',640,1600,1200],'shadow'=>['陰影距離',0,24,0]];
}
function wutm_commerce_options(): array {
    return (array)get_option('wutm_commerce_experience_v1', []);
}
function wutm_commerce_preview(): bool {
    return wutm_toolbox_can_manage() && is_string($_GET['wce_preview'] ?? null)
        && (bool)wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['wce_preview'])), 'wce_preview');
}
function wutm_commerce_enabled(string $flag, bool $preview = true): bool {
    $options = wutm_commerce_options();
    return !empty($options[$flag]) || ($preview && wutm_commerce_preview() && in_array($flag,['account','cart','checkout','products','sticky'], true));
}

function wutm_commerce_sanitize_options(array $values): array {
    $settings = ['schema'=>1];
    foreach (wutm_commerce_flags() as $key=>$label) $settings[$key] = ($values[$key] ?? '')==='1';
    foreach (wutm_commerce_colors() as $key=>$label) {
        $input = $values[$key] ?? '';
        $settings[$key] = is_string($input)?sanitize_hex_color($input) ?: '':'';
    }
    foreach (wutm_commerce_sizes() as $key=>[$label,$min,$max,$default]) {
        $input = $values[$key] ?? $default;
        $settings[$key] = is_scalar($input)?min($max,max($min,(int)$input)):$default;
    }
    foreach (['order','hidden'] as $key) {
        $input = $values[$key] ?? '';
        $settings[$key] = is_string($input)?implode(',',array_unique(array_filter(array_map('sanitize_key',explode(',',$input))))):'';
    }
    return $settings;
}

add_action('admin_post_wutm_commerce_save', static function (): void {
    if (!wutm_toolbox_can_manage()) wp_die('權限不足', '', ['response'=>403]);
    check_admin_referer('wutm_commerce_save');
    if (isset($_POST['reset'])) delete_option('wutm_commerce_experience_v1');
    else update_option('wutm_commerce_experience_v1',wutm_commerce_sanitize_options(wp_unslash($_POST)),false);
    wp_safe_redirect(wutm_commerce_admin_url(['section'=>'experience','saved'=>1]));
    exit;
});

function wutm_commerce_settings_panel(): void {
    $options = wutm_commerce_options();
    $limit = ['classic'=>'傳統頁面','blocks'=>'WooCommerce Blocks，維持原生流程','unconfirmed'=>'未辨識為指定的傳統頁面，維持原生流程'];
    ?>
    <section class="wutm-ui-panel">
        <h2>前台體驗設定</h2>
        <?php if (isset($_GET['saved'])) : ?><p role="status">設定已儲存。</p><?php endif; ?>
        <p>分區預設關閉。停用模組即回到原介面，購物、會員及訂單資料由原服務管理。</p>
        <p>購物車 · <?php echo esc_html($limit[wutm_commerce_page_mode('cart')]); ?>　結帳 · <?php echo esc_html($limit[wutm_commerce_page_mode('checkout')]); ?></p>
        <p>常用發票需使用 WC 優化工具的傳統發票欄位。抽屜僅在放置 <code>[wutm_commerce_drawer]</code> 後顯示，請選用一套迷你購物車入口。</p>
        <p>目前帳號預覽
            <?php foreach (['myaccount'=>'會員中心','cart'=>'購物車','checkout'=>'結帳'] as $page=>$label) :
                $url = wc_get_page_permalink($page, ''); if (!$url) continue; ?>
                <a class="button" href="<?php echo esc_url(add_query_arg('wce_preview',wp_create_nonce('wce_preview'),$url)); ?>"><?php echo esc_html($label); ?></a>
            <?php endforeach; ?>
        </p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="wutm_commerce_save"><?php wp_nonce_field('wutm_commerce_save'); ?>
            <fieldset><legend>啟用分區</legend>
            <?php foreach (wutm_commerce_flags() as $key=>$label) : ?>
                <p><label><input type="checkbox" name="<?php echo esc_attr($key); ?>" value="1" <?php checked(!empty($options[$key])); ?>> <?php echo esc_html($label); ?></label></p>
            <?php endforeach; ?></fieldset>
            <details><summary>品牌與會員導覽</summary>
            <?php foreach (wutm_commerce_colors() as $key=>$label) : ?>
                <p><label><?php echo esc_html($label); ?> <input type="text" name="<?php echo esc_attr($key); ?>" placeholder="#273f6c" value="<?php echo esc_attr($options[$key]??''); ?>" pattern="#[a-fA-F0-9]{3}([a-fA-F0-9]{3})?"></label></p>
            <?php endforeach; ?>
            <?php foreach (wutm_commerce_sizes() as $key=>[$label,$min,$max,$default]) : ?>
                <p><label><?php echo esc_html($label); ?> <input type="number" name="<?php echo esc_attr($key); ?>" min="<?php echo (int)$min; ?>" max="<?php echo (int)$max; ?>" value="<?php echo esc_attr($options[$key]??$default); ?>"> px</label></p>
            <?php endforeach; ?>
                <p><label>優先排序（以逗號分隔端點） <input name="order" value="<?php echo esc_attr($options['order']??''); ?>" placeholder="dashboard,orders,my-points"></label></p>
                <p><label>收起非必要項目 <input name="hidden" value="<?php echo esc_attr($options['hidden']??''); ?>" placeholder="downloads,wce-favorites"></label></p>
                <p>可收起下載、自有收藏及常用發票，原本網址依然有效。安全必要及第三方端點保持可見。</p>
            </details>
            <?php submit_button('儲存前台體驗'); ?>
            <button type="submit" name="reset" value="1" class="button" formnovalidate>恢復預設</button>
        </form>
    </section>
    <?php
}
