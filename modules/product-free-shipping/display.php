<?php
defined('ABSPATH') || exit;
require_once dirname(__DIR__, 2) . '/core/frontend-offers.php';

function wutm_pfs_notice(bool $checkout): string {
    $s=wutm_pfs_settings();
    if (!$s[$checkout?'checkout':'cart']) return '';
    [$free,$paid]=wutm_pfs_cart();
    return !$free?'':$s[($paid && $s['mode']!=='order')?'mixed':'free'];
}

function wutm_pfs_notice_html(bool $checkout): string {
    return '<div class="wutm-pfs-message" role="status">'.esc_html(wutm_pfs_notice($checkout)).'</div>';
}
add_action('woocommerce_before_cart_table',static function(){echo wutm_pfs_notice_html(false);});
add_action('woocommerce_checkout_before_order_review',static function(){echo wutm_pfs_notice_html(true);});
add_filter('woocommerce_update_order_review_fragments',static function($fragments){
    $fragments['.wutm-pfs-message']=wutm_pfs_notice_html(true);
    return $fragments;
});

add_action('woocommerce_after_shop_loop_item_title',static function(){
    if (wutm_pfs_settings()['loop']) echo wutm_product_free_shipping_badge($GLOBALS['product']??0);
},7);
add_action('woocommerce_single_product_summary',static function(){
    if (!wutm_pfs_settings()['single']) return;
    echo '<div class="wutm-pfs-product" aria-live="polite">'.wutm_product_free_shipping_badge($GLOBALS['product']??0).'</div>';
},7);
add_filter('woocommerce_available_variation',static function($data,$p,$variation){
    if (wutm_pfs_settings()['single']) $data['wutm_pfs']=wutm_product_free_shipping_badge($variation);
    return $data;
},10,3);

function wutm_pfs_blocks(): void {
    if (!function_exists('woocommerce_store_api_register_endpoint_data')) return;
    woocommerce_store_api_register_endpoint_data([
        'endpoint'=>\Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema::IDENTIFIER,
        'namespace'=>'wutm-pfs',
        'data_callback'=>static function(){
            return ['cart'=>wutm_pfs_notice(false),'checkout'=>wutm_pfs_notice(true)];
        },
        'schema_callback'=>static function(){
            $field=['type'=>'string','readonly'=>true,'description'=>'指定商品免運提示'];
            return ['cart'=>$field,'checkout'=>$field];
        },
        'schema_type'=>ARRAY_A,
    ]);
}
if (did_action('woocommerce_blocks_loaded')) wutm_pfs_blocks();
else add_action('woocommerce_blocks_loaded','wutm_pfs_blocks');

foreach (['cart','checkout'] as $view) {
    add_filter('render_block_woocommerce/'.$view,static function($html)use($view){
        if (!wutm_pfs_settings()[$view] || is_admin()) return $html;
        wp_enqueue_script('wutm-pfs-blocks',plugins_url('blocks.js',__FILE__),['wp-data','wc-blocks-data-store'],WUTM_VERSION,true);
        return '<div data-wutm-pfs="'.esc_attr($view).'" role="status"></div>'.$html;
    });
}
add_action('wp_enqueue_scripts',static function(){
    if ((is_cart() && wutm_pfs_settings()['cart']) || (is_checkout() && wutm_pfs_settings()['checkout'])) wutm_offer_styles();
    if (is_product() && wutm_pfs_settings()['single']) {
        wp_enqueue_script('wutm-pfs-product',plugins_url('variation.js',__FILE__),['jquery'],WUTM_VERSION,true);
    }
});
