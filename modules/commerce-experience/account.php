<?php
defined('ABSPATH') || exit;

function wutm_commerce_account_link(string $endpoint): string {
    return add_query_arg($endpoint, '1', wc_get_page_permalink('myaccount'));
}

add_filter('woocommerce_get_query_vars', static function (array $vars): array {
    if (wutm_commerce_enabled('favorites',false)) $vars['wce-favorites']='wce-favorites';
    if (wutm_commerce_invoice_available()) $vars['wce-invoice']='wce-invoice';
    return $vars;
});

add_filter('woocommerce_get_endpoint_url', static function ($url,$endpoint,$value,$permalink) {
    return in_array($endpoint,['wce-favorites','wce-invoice'],true)?add_query_arg($endpoint,'1',$permalink):$url;
}, 10, 4);

add_filter('woocommerce_account_menu_items', static function (array $items): array {
    $signout = $items['customer-logout'] ?? '';
    unset($items['customer-logout']);
    if (wutm_commerce_enabled('favorites',false)) $items['wce-favorites']='我的收藏';
    if (wutm_commerce_invoice_available()) $items['wce-invoice']='常用發票';
    if ($signout) $items['customer-logout']=$signout;
    if (!wutm_commerce_enabled('account')) return $items;
    $options=wutm_commerce_options();
    foreach (array_intersect(['downloads','wce-favorites','wce-invoice'], explode(',',$options['hidden']??'')) as $key) unset($items[$key]);
    $prioritized=[];
    foreach (explode(',',$options['order']??'') as $key) if (isset($items[$key])) $prioritized[$key]=$items[$key];
    return $prioritized+$items;
}, 90);

function wutm_commerce_order_status(): string {
    $selected=sanitize_key(wp_unslash($_GET['wce_status']??''));
    return isset(wc_get_order_statuses()[$selected])?$selected:'';
}

function wutm_commerce_order_links(): void {
    $url=wc_get_account_endpoint_url('orders');
    $selected=wutm_commerce_order_status();
    printf('<nav class="wce-shortcuts" aria-label="依訂單狀態篩選"><a href="%s"%s>所有訂單</a>',esc_url($url),$selected===''?' aria-current="page"':'');
    foreach (wc_get_order_statuses() as $status=>$label) {
        printf('<a href="%s"%s>%s</a>',esc_url(add_query_arg('wce_status',$status,$url)),$status===$selected?' aria-current="page"':'',esc_html($label));
    }
    echo '</nav>';
}
add_action('woocommerce_before_account_orders', static function (): void {
    if (wutm_commerce_enabled('account')) wutm_commerce_order_links();
});
add_filter('woocommerce_my_account_my_orders_query', static function (array $args): array {
    if (wutm_commerce_enabled('account') && ($status=wutm_commerce_order_status())) $args['status']=[$status];
    return $args;
});
add_filter('woocommerce_get_endpoint_url', static function ($url,$endpoint) {
    if ($endpoint==='orders' && wutm_commerce_enabled('account') && is_account_page() && is_wc_endpoint_url('orders') && ($status=wutm_commerce_order_status())) {
        $url=add_query_arg('wce_status',$status,$url);
    }
    return $url;
}, 20, 2);

add_action('woocommerce_account_dashboard', static function (): void {
    if (!wutm_commerce_enabled('account') || !is_user_logged_in()) return;
    $user=wp_get_current_user();
    $items=wc_get_account_menu_items();
    $order_status=wc_get_order_statuses();
    $orders=wc_get_orders(['customer_id'=>$user->ID,'limit'=>3,'orderby'=>'date','order'=>'DESC','return'=>'objects','status'=>array_keys($order_status)]);
    echo '<section class="wce-card wce-account-intro">';
    if (has_custom_logo()) echo get_custom_logo(); // WordPress supplies the escaped site logo.
    printf('<h2>%s</h2>',esc_html(sprintf('您好，%s',$user->display_name)));
    if (isset($items['my-points']) && !(class_exists('WUTM_Loyalty_Card') && !empty(WUTM_Loyalty_Card::settings()['enabled']))) {
        echo do_shortcode('[wcmp_points_balance]');
    }
    if (isset($items['my-points']) && class_exists('WC_Member_Points_Rewards')) {
        $expires=WC_Member_Points_Rewards::instance()->wcmp_get_expiring_soon($user->ID,30);
        if ($expires) printf('<p>%s</p>',esc_html(sprintf('%s 點將於 %s 到期。',number_format_i18n($expires[0]->pts),$expires[0]->expire_date)));
    }
    echo '<div class="wce-shortcuts">';
    foreach ($items as $key=>$label) {
        if (!in_array($key,['dashboard','customer-logout','orders'],true)) {
            printf('<a href="%s">%s</a>',esc_url(wc_get_account_endpoint_url($key)),esc_html($label));
        }
    }
    echo '</div></section><section class="wce-card"><h2>最近訂單</h2>';
    wutm_commerce_order_links();
    if (!$orders) printf('<p>目前沒有訂單。 <a href="%s">繼續選購</a></p>',esc_url(wc_get_page_permalink('shop')));
    foreach ($orders as $order) {
        printf('<div class="wce-order"><a href="%s">#%s</a><span>%s</span><span>%s</span></div>',
            esc_url($order->get_view_order_url()),esc_html($order->get_order_number()),
            esc_html(wc_get_order_status_name($order->get_status())),wp_kses_post($order->get_formatted_order_total()));
    }
    echo '</section>';
}, 5);
