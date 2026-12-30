<?php
/**
 * Plugin Name: Wu Toolbox Modular
 * Plugin URI: https://wumetax.com/
 * Description: Wu Toolbox 的按需載入模組化版本。每項功能獨立，只有啟用後才會載入。
 * Version: 4.6.13
 * Author: Wumetax 末特數位科技
 * Author URI: https://wumetax.com/
 * License: GPL-2.0-or-later
 * Text Domain: wu-toolbox-modular
 * Update URI: https://github.com/jimmy-is-me/wu-toolbox-modular
 */

defined('ABSPATH') || exit;

define('WUTM_FILE', __FILE__);
// Keep the plugin header and the WordPress update dialog changelog in sync with this version.
define('WUTM_VERSION', '4.6.13');
define('WUTM_PATH', plugin_dir_path(__FILE__));
define('WUTM_URL', plugin_dir_url(__FILE__));

defined('WUMETAX_VERSION') || define('WUMETAX_VERSION', WUTM_VERSION);
defined('WUMETAX_PATH') || define('WUMETAX_PATH', WUTM_PATH);
defined('WUMETAX_URL') || define('WUMETAX_URL', WUTM_URL);


add_filter('plugin_action_links_' . plugin_basename(WUTM_FILE), function (array $links): array {
    if (wutm_toolbox_can_view()) {
        array_unshift(
            $links,
            '<a href="' . esc_url(admin_url('admin.php?page=wu-toolbox-modular')) . '">' .
            esc_html__('設定', 'wu-toolbox-modular') .
            '</a>'
        );
    }
    return $links;
});

add_filter('plugin_row_meta', function (array $links, string $file): array {
    if ($file !== plugin_basename(WUTM_FILE)) return $links;

    $details_url = add_query_arg([
        'tab' => 'plugin-information',
        'plugin' => 'wu-toolbox-modular',
        'TB_iframe' => 'true',
        'width' => '772',
        'height' => '620',
    ], network_admin_url('plugin-install.php'));

    $has_details_link = false;
    $has_website_link = false;
    foreach ($links as $link) {
        $plain_text = wp_strip_all_tags($link);
        if (
            strpos($link, 'open-plugin-details-modal') !== false
            || strpos($link, 'plugin-information') !== false
            || strpos($plain_text, '檢視詳細資料') !== false
        ) {
            $has_details_link = true;
        }
        if (strpos($link, 'wumetax.com') !== false) {
            $has_website_link = true;
        }
    }

    if (!$has_details_link) {
        $links[] = '<a href="' . esc_url($details_url) . '" class="thickbox open-plugin-details-modal" aria-label="' .
            esc_attr__('檢視 Wu Toolbox Modular 詳細資料', 'wu-toolbox-modular') . '">' .
            esc_html__('檢視詳細資料', 'wu-toolbox-modular') .
            '</a>';
    }
    if (!$has_website_link) {
        $links[] = '<a href="https://wumetax.com/" target="_blank" rel="noopener noreferrer">' .
            esc_html__('造訪外掛網站', 'wu-toolbox-modular') .
            '</a>';
    }

    return $links;
}, 10, 2);

require_once WUTM_PATH . 'core/module-registry.php';
require_once WUTM_PATH . 'core/module-access.php';
require_once WUTM_PATH . 'core/license-manager.php';
require_once WUTM_PATH . 'core/module-loader.php';
require_once WUTM_PATH . 'core/legacy-esun-orders.php';
require_once WUTM_PATH . 'core/admin-page.php';
require_once WUTM_PATH . 'core/module-menu.php';
require_once WUTM_PATH . 'core/sharing-overview.php';
require_once WUTM_PATH . 'core/github-release-updater.php';

register_activation_hook(__FILE__, function () {
    wutm_initialize_install();
    add_option('wutm_activation_redirect', true, '', false);
    wutm_sync_transients_cleanup_schedule(wutm_is_enabled('transients-manager'));
    if (wutm_is_enabled('website-optimization')) wutm_invalidate_optimization_rewrites();
});
register_deactivation_hook(__FILE__, function () {
    if (wutm_is_enabled('website-optimization')) wutm_invalidate_optimization_rewrites();
    wp_clear_scheduled_hook('wu_transients_auto_cleanup');
    wp_clear_scheduled_hook('wutm_vt_daily_cleanup');
    wp_clear_scheduled_hook('wutm_vt_hourly_health_check');
    wp_clear_scheduled_hook('wutm_product_unpublish_recovery');
    if (class_exists('WUTM_LINEPay_Payment_Module', false)) {
        WUTM_LINEPay_Payment_Module::cancel_scheduled_confirmations();
    }
});

add_action('admin_init', function () {
    if (($GLOBALS['pagenow'] ?? '') === 'admin-post.php'
        && in_array($_REQUEST['action'] ?? '', ['sac_oauth_authorize', 'sac_confirm_change', 'sac_upload_image', 'sac_revoke_own'], true)) return;
    if (!get_option('wutm_activation_redirect') || wp_doing_ajax() || is_network_admin() || !wutm_toolbox_can_manage()) return;
    delete_option('wutm_activation_redirect');
    if (!isset($_GET['activate-multi'])) {
        wp_safe_redirect(admin_url('admin.php?page=wu-toolbox-modular'));
        exit;
    }
});

add_action('admin_menu', function () {
    add_menu_page(
        __('Wu Toolbox Modular', 'wu-toolbox-modular'),
        __('Wu Toolbox', 'wu-toolbox-modular'),
        'manage_options',
        'wu-toolbox-modular',
        'wutm_render_admin_page',
        wutm_toolbox_menu_icon(),
        80
    );
}, 5);

// Refresh the previous default label even when a menu layout stored it verbatim.
add_action('admin_menu',static function(){
    global $menu,$submenu;
    foreach((array)$menu as $index=>$entry)if(($entry[2]??'')==='wu-toolbox-modular'&&in_array(wp_strip_all_tags((string)($entry[0]??'')),['WU Toolbox','WU TOOLBOX'],true))$menu[$index][0]='Wu Toolbox';
    foreach((array)($submenu['wu-toolbox-modular']??[]) as $index=>$entry)if(($entry[2]??'')==='wu-toolbox-modular'&&in_array(wp_strip_all_tags((string)($entry[0]??'')),['WU Toolbox','WU TOOLBOX'],true))$submenu['wu-toolbox-modular'][$index][0]='Wu Toolbox';
},PHP_INT_MAX);

add_action('wp_ajax_wutm_toggle_module', function () {
    check_ajax_referer('wutm_toggle_module', 'nonce');
    if (!wutm_toolbox_can_manage()) wp_send_json_error(['message' => 'forbidden'], 403);

    $key = sanitize_key(wp_unslash($_POST['module'] ?? ''));
    $module = wutm_get_module($key);
    if (!$module) wp_send_json_error(['message' => 'unknown_module'], 400);
    if ($key === 'admin-menu-editor' && !wutm_admin_menu_editor_can_edit()) {
        wp_send_json_error(['message' => '只有指定的主帳號可以管理後台選單編輯器。'], 403);
    }

    $enable = !empty($_POST['enabled']);
    if ($enable && !empty($module['min_php']) && version_compare(PHP_VERSION, $module['min_php'], '<')) wp_send_json_error(['message'=>'此模組需要 PHP ' . $module['min_php'] . ' 以上。'], 400);
    if ($enable && !empty($module['exclusive_group'])) {
        foreach (wutm_modules() as $other_key => $other_module) {
            if ($other_key !== $key && ($other_module['exclusive_group'] ?? '') === $module['exclusive_group'] && wutm_is_enabled($other_key)) wp_send_json_error(['message'=>'請先關閉另一種電子發票模組，避免重複開票。'],400);
        }
    }
    $requires_module = (string) ($module['requires_module'] ?? '');
    if ($enable && $requires_module !== '' && !wutm_is_enabled($requires_module)) {
        $required = wutm_get_module($requires_module);
        wp_send_json_error([
            'message' => '請先啟用「' . (string) ($required['name'] ?? $requires_module) . '」。',
        ], 400);
    }
    if ($enable && wutm_requires_license($module) && (!function_exists('wutm_license_is_valid') || !wutm_license_is_valid())) {
        wp_send_json_error([
            'message' => '請先完成 Wu Toolbox 授權驗證，才能啟用新的進階模組。',
            'license_url' => admin_url('admin.php?page=wu-toolbox-modular#wutm-license'),
        ], 403);
    }

    if ($key === 'wp-booking' && $enable) {
        require_once WUTM_PATH . 'core/wp-booking-installer.php';
        $installed = wutm_enable_wp_booking();
        if (is_wp_error($installed)) wp_send_json_error(['message' => $installed->get_error_message()], 400);
    }

    if ($key==='media-encoder' && $enable && !wutm_is_enabled($key)
        && get_option(wutm_module_option($key),null)===null
        && get_option('wumetax_module_media_encoder',null)===null
        && get_option('wutm_media_history',null)===null
        && get_option('wutm_media_recent',null)===null) {
        add_option('wutm_media_encoder_settings',['webp_enabled'=>true,'replace_original'=>false],'',false);
    }
    update_option(wutm_module_option($key), $enable ? 1 : 0, false);
    if (!$enable) {
        foreach (wutm_modules() as $dependent_key => $dependent_module) {
            if (($dependent_module['requires_module'] ?? '') === $key) {
                update_option(wutm_module_option($dependent_key), 0, false);
            }
        }
    }
    do_action('wutm_module_toggled', $key, $enable);
    wp_send_json_success(['module' => $key, 'enabled' => (bool) get_option(wutm_module_option($key))]);
});

