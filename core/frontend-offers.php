<?php
defined('ABSPATH') || exit;

function wutm_offer_styles(): void {
    wp_enqueue_style('wutm-frontend-offers', WUTM_URL . 'assets/css/frontend-offers.css', [], WUTM_VERSION);
}

function wutm_offer_plain(string $html): string {
    return html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES, 'UTF-8');
}

// Store API supplies current display data. The Blocks cart store owns coupon mutations.
function wutm_offer_register_store_data(): void {
    if (!function_exists('woocommerce_store_api_register_endpoint_data')) return;
    woocommerce_store_api_register_endpoint_data([
        'endpoint' => \Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema::IDENTIFIER,
        'namespace' => 'wutm-offers',
        'data_callback' => static function (): array {
            $panels = [];
            foreach (['cart', 'checkout'] as $view) {
                $panels[$view] = array_values(apply_filters('wutm_offer_panels', [], $view));
            }
            return $panels;
        },
        'schema_callback' => static function (): array {
            $field = ['type' => 'array', 'items' => ['type' => 'object'], 'readonly' => true];
            return ['cart' => $field, 'checkout' => $field];
        },
        'schema_type' => ARRAY_A,
    ]);
}

if (did_action('woocommerce_blocks_loaded')) wutm_offer_register_store_data();
else add_action('woocommerce_blocks_loaded', 'wutm_offer_register_store_data');

foreach (['cart', 'checkout'] as $wutm_offer_view) {
    add_filter('render_block_woocommerce/' . $wutm_offer_view, static function ($html) use ($wutm_offer_view) {
        if (is_admin() || !has_filter('wutm_offer_panels')) return $html;
        wutm_offer_styles();
        wp_enqueue_script('wutm-frontend-offers', WUTM_URL . 'assets/js/frontend-offers.js', ['wp-data', 'wc-blocks-data-store'], WUTM_VERSION, true);
        return '<div class="wutm-offer-blocks" data-wutm-offers="' . esc_attr($wutm_offer_view) . '">'
            . '<p class="wutm-offer-result" role="status"></p><div data-wutm-offer-content></div></div>' . $html;
    });
}
unset($wutm_offer_view);
