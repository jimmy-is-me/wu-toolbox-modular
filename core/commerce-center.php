<?php
defined('ABSPATH') || exit;

function wutm_commerce_admin_url(array $args = []): string {
    return add_query_arg(['page'=>'wu-commerce-center'] + $args, admin_url('admin.php'));
}

add_action('admin_menu', static function (): void {
    if (wutm_toolbox_can_manage()) {
        add_submenu_page('wu-toolbox-modular', '電商中心', '電商中心', 'manage_options', 'wu-commerce-center', 'wutm_commerce_center');
    }
}, 25);

function wutm_commerce_center(): void {
    if (!wutm_toolbox_can_manage()) wp_die('權限不足', '', ['response'=>403]);
    $sections = ['overview'=>['電商總覽',[]]] + wutm_commerce_sections();
    $section = sanitize_key(wp_unslash($_GET['section'] ?? 'overview'));
    if (!isset($sections[$section])) $section = 'overview';
    $search = sanitize_text_field(wp_unslash($_GET['q'] ?? ''));
    $status = sanitize_key(wp_unslash($_GET['state'] ?? ''));
    $woo = class_exists('WooCommerce');
    $links = wutm_admin_navigation();
    $rows = [];
    $operational = 0;
    foreach (wutm_modules() as $key=>$module) {
        $area = wutm_commerce_section($key, $module);
        if (!$area) continue;
        $enabled = $key==='woocommerce' ? $woo : wutm_is_enabled($key);
        $blocked = (!$woo && ($module['requires'] ?? '')==='woocommerce')
            || (!empty($module['min_php']) && version_compare(PHP_VERSION,$module['min_php'],'<'))
            || (!empty($module['requires_module']) && !wutm_is_enabled($module['requires_module']));
        if ($enabled && !$blocked) $operational++;
        $state = $blocked?'blocked':($enabled?'active':'inactive');
        if (($section!=='overview' && $section!==$area) || ($status && $status!==$state)) continue;
        if ($search!=='' && stripos($key.' '.$module['name'].' '.$module['description'].' '.($module['search_keywords']??'').' '.$module['group'],$search)===false) continue;
        $slug = $module['settings_page'] ?? 'wu-'.$key;
        $url = $links[$slug]['url'] ?? '';
        $relative = $module['settings_url'] ?? '';
        if ($url==='' && current_user_can('manage_woocommerce') && preg_match('~^(admin\.php\?page=wc-settings(?:&|$)|edit(?:-tags)?\.php\?.*post_type=product)~',$relative)) {
            $url = admin_url($relative);
        }
        $rows[] = [$module,$key,$state,$area,$enabled && !$blocked ? $url : ''];
    }
    wutm_admin_page_open('電商中心', '搜尋 WooCommerce 模組，前往原有設定或管理前台購物體驗。');
    echo '<nav class="nav-tab-wrapper" aria-label="電商中心">';
    foreach ($sections as $key=>[$title]) {
        printf('<a href="%s" class="nav-tab%s"%s>%s</a>',esc_url(wutm_commerce_admin_url(['section'=>$key])),
            $key===$section?' nav-tab-active':'',$key===$section?' aria-current="page"':'',esc_html($title));
    }
    echo '</nav>';
    printf('<p>WooCommerce %s · %d 項已啟用且符合基本相依條件。</p>',$woo?'已啟用':'尚未啟用',$operational);
    if ($section==='experience' && function_exists('wutm_commerce_settings_panel')) wutm_commerce_settings_panel();
    if ($section==='experience' && !function_exists('wutm_commerce_settings_panel')) {
        printf('<p>請先在 <a href="%s">功能總覽</a> 啟用「前台電商體驗」。既有商店可繼續使用原介面。</p>',esc_url(admin_url('admin.php?page=wu-toolbox-modular')));
    }
    if ($section==='shipping' || $section==='payments') {
        $targets = ['wu-shipping-optimization-tools'=>'運送優化功能','wu-ecpay-tools'=>'綠界工具','wu-newebpay-tools'=>'藍新工具','wu-wc-optimization-tools'=>'WC 優化工具','wutm-manual-invoice'=>'手動發票'];
        echo '<p>';
        foreach ($targets as $slug=>$title) {
            if (!empty($links[$slug]['url'])) printf('<a class="button" href="%s">%s</a> ',esc_url($links[$slug]['url']),esc_html($title));
        }
        echo '</p>';
    }
    ?>
    <section class="wutm-ui-panel">
        <form method="get" class="wutm-section-actions">
            <input type="hidden" name="page" value="wu-commerce-center">
            <input type="hidden" name="section" value="<?php echo esc_attr($section); ?>">
            <label>搜尋模組 <input type="search" name="q" value="<?php echo esc_attr($search); ?>"></label>
            <label>狀態 <select name="state">
                <?php foreach ([''=>'全部','active'=>'已啟用','inactive'=>'未啟用','blocked'=>'相依不足'] as $value=>$label) : ?>
                    <option value="<?php echo esc_attr($value); ?>" <?php selected($status,$value); ?>><?php echo esc_html($label); ?></option>
                <?php endforeach; ?>
            </select></label>
            <button class="button" type="submit">篩選</button>
        </form>
        <ul>
            <?php foreach ($rows as [$module,$key,$state,$area,$url]) : ?>
                <li><strong><?php echo esc_html($module['name']); ?></strong>
                    <span> · <?php echo esc_html($sections[$area][0]); ?> · <?php echo esc_html(['active'=>'已啟用','inactive'=>'未啟用','blocked'=>'相依不足'][$state]); ?></span>
                    <?php if ($url) : ?> · <a href="<?php echo esc_url($key==='commerce-experience'?wutm_commerce_admin_url(['section'=>'experience']):$url); ?>">設定</a><?php endif; ?>
                    <p class="description"><?php echo esc_html($module['description']); ?></p>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if (!$rows) : ?><p>找不到符合條件的模組。</p><?php endif; ?>
    </section>
    <?php
    wutm_admin_page_close();
}
