<?php
/** Presentation only. Never changes balances, tier qualifications or coupons. */
defined('ABSPATH') || exit;
function wutm_loyalty_center_assets(): void {
    if (function_exists('wutm_offer_styles')) wutm_offer_styles();
    wp_enqueue_style('wutm-loyalty-account', WUTM_URL.'modules/member-loyalty/account.css', [], WUTM_VERSION);
    wp_enqueue_script('wutm-loyalty-center', WUTM_URL.'modules/member-loyalty/member-center.js', [], WUTM_VERSION, true);
}

add_action('woocommerce_account_dashboard', static function (): void {
    if (!is_user_logged_in()) return;
    $items = wc_get_account_menu_items();
    $loyalty = array_intersect_key($items, ['my-points' => true, 'vip-tier' => true, 'my-coupons' => true]);
    if (!$loyalty) return;
    $user = wp_get_current_user();
    echo '<section class="wutm-offer-surface wutm-loyalty-overview"><h2>會員總覽</h2><p class="wutm-offer-muted">' . esc_html($user->display_name) . '，歡迎回來。</p><div class="wutm-coupon-grid">';
    foreach ($loyalty as $endpoint => $label) {
        echo '<section class="wutm-coupon-card"><h3>' . esc_html($label) . '</h3>';
        if ($endpoint === 'my-points' && class_exists('WC_Member_Points_Rewards')) {
            $balance = WC_Member_Points_Rewards::instance()->wcmp_get_balance($user->ID);
            echo '<strong class="wutm-overview-value">' . esc_html(number_format_i18n($balance)) . ' 點可用</strong>';
        } elseif ($endpoint === 'vip-tier' && class_exists('WC_Membership_Tiers')) {
            $tier = WC_Membership_Tiers::instance()->wmt_get_user_current_tier($user->ID);
            echo '<strong class="wutm-overview-value">' . esc_html($tier ? $tier->name : '目前沒有會員階級') . '</strong>';
        } else {
            echo '<p class="wutm-offer-muted">查看折價券與適用條件。</p>';
        }
        echo '<a class="wutm-offer-button" href="' . esc_url(wc_get_account_endpoint_url($endpoint)) . '">查看' . esc_html($label) . '</a></section>';
    }
    echo '</div></section>';
});
function wutm_loyalty_center_nav(): string {
    return ''; // WooCommerce already provides account navigation.
}
function wutm_loyalty_expiry(string $date): string {
    if (!$date) return '<span class="wutm-expiry">永久有效</span>';
    $invalid='<span>請聯絡客服確認會員效期</span>';
    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $date)) return $invalid;
    $end=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $date, wp_timezone());
    if (!$end || $end->format('Y-m-d H:i:s') !== $date) return $invalid;
    $seconds=$end->getTimestamp()-time();
    $days=max(0,(int)ceil($seconds/86400));
    return '<span class="wutm-expiry'.($days<=7?' is-soon':'').'" data-member-expires="'.esc_attr($end->getTimestamp()).'">'.esc_html($seconds<=0?'效期已到，等待系統確認會員資格':'會員效期剩 '.$days.' 天').'</span>';
}
