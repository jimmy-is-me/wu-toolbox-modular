<?php
defined('ABSPATH') || exit;
require_once __DIR__.'/settings.php';
require_once __DIR__.'/account.php';
require_once __DIR__.'/services.php';

function wutm_commerce_page_mode(string $section): string {
    $id = wc_get_page_id($section);
    $page = $id > 0 ? get_post($id) : null;
    if (!$page) return 'unconfirmed';
    if (has_block('woocommerce/'.$section, $page)) return 'blocks';
    return has_shortcode($page->post_content, 'woocommerce_'.$section) ? 'classic' : 'unconfirmed';
}

function wutm_commerce_surface(): string {
    if (!function_exists('is_cart') || is_admin() || is_feed()) return '';
    if (is_account_page() && wutm_commerce_enabled('account')) return 'account';
    if (is_cart() && wutm_commerce_enabled('cart') && wutm_commerce_page_mode('cart')==='classic') return 'cart';
    if (is_checkout() && !is_wc_endpoint_url() && wutm_commerce_enabled('checkout') && wutm_commerce_page_mode('checkout')==='classic') return 'checkout';
    if ((is_product() || is_shop() || is_product_taxonomy()) && wutm_commerce_enabled('products')) return 'products';
    return '';
}

add_filter('body_class', static function (array $classes): array {
    $surface = wutm_commerce_surface();
    if ($surface) { $classes[] = 'wutm-commerce-experience'; $classes[] = 'wutm-commerce-'.$surface; }
    return $classes;
});

add_action('wp_enqueue_scripts', static function (): void {
    if (!wutm_commerce_surface()) return;
    wutm_commerce_styles();
    $css = '';
    $options = wutm_commerce_options();
    foreach (wutm_commerce_colors() as $key=>$label) {
        $value = sanitize_hex_color($options[$key] ?? '');
        if ($value) $css .= '--wce-'.$key.':'.$value.';';
    }
    foreach (wutm_commerce_sizes() as $key=>[$label,$min,$max,$default]) {
        $value = min($max,max($min,(int)($options[$key] ?? $default)));
        $css .= '--wce-'.$key.':'.$value.'px;';
    }
    wp_add_inline_style('wutm-commerce', '.wutm-commerce-experience{'.$css.'}');
    if (wutm_commerce_surface()==='cart' && is_user_logged_in() && class_exists('WC_Member_Points_Rewards')) {
        wp_enqueue_script('wutm-commerce', WUTM_URL.'modules/commerce-experience/commerce.js', ['jquery','wc-cart'], WUTM_VERSION, true);
        wp_localize_script('wutm-commerce','wceCartPoints',['url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('wcmp_points_nonce')]);
    }
});

function wutm_commerce_styles(): void {
    wp_enqueue_style('wutm-commerce', WUTM_URL.'modules/commerce-experience/commerce.css', [], WUTM_VERSION);
}

add_action('template_redirect', static function (): void {
    if ((is_account_page() && (wutm_commerce_enabled('account') || wutm_commerce_enabled('favorites') || wutm_commerce_enabled('invoice')))
        || (is_cart() && wutm_commerce_enabled('cart')) || (is_checkout() && wutm_commerce_enabled('checkout')) || (is_user_logged_in() && wutm_commerce_enabled('favorites',false) && (is_product() || is_shop() || is_product_taxonomy())) || (wutm_commerce_enabled('drawer',false) && WC()->session && WC()->session->has_session()) || wutm_commerce_preview()) {
        if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
        nocache_headers();
    }
}, 0);

add_action('woocommerce_proceed_to_checkout', static function (): void {
    if (wutm_commerce_surface()!=='cart' || !wutm_commerce_enabled('sticky')) return;
    printf('<div class="wce-cart-dock"><span>%s %s</span><a class="wce-action" href="%s">%s</a></div>',
        esc_html__('合計','wu-toolbox-modular'), wp_kses_post(WC()->cart->get_total()),
        esc_url(wc_get_checkout_url()), esc_html__('前往結帳','wu-toolbox-modular'));
}, 30);

add_action('woocommerce_before_cart_totals', static function (): void {
    if (wutm_commerce_surface()!=='cart' || !class_exists('WC_Member_Points_Rewards') || !is_user_logged_in()) return;
    ob_start();
    WC_Member_Points_Rewards::instance()->wcmp_render_points_box();
    $box=ob_get_clean();
    if ($box!=='') echo '<section data-wce-points>'.$box.'<p class="wce-point-status" role="status"></p></section>';
});

add_shortcode('wutm_commerce_drawer', static function (): string {
    if (!wutm_commerce_enabled('drawer',false) || !did_action('wp') || is_checkout() || !WC()->cart) return '';
    wutm_commerce_styles();
    wp_enqueue_script('wc-cart-fragments');
    wp_enqueue_script('wutm-commerce', WUTM_URL.'modules/commerce-experience/commerce.js', [], WUTM_VERSION, true);
    ob_start();
    echo '<details class="wce-mini-cart"><summary>購物車</summary><div class="wce-drawer"><button type="button" data-wce-close>關閉購物車</button><div class="widget_shopping_cart_content">';
    woocommerce_mini_cart();
    echo '</div></div></details>';
    return ob_get_clean();
});
