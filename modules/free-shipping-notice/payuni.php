<?php
defined('ABSPATH') || exit;

function wutm_fs_is_payuni(string $id): bool {
    return in_array($id, [
        'payuni_shipping_711_c2c_normal', 'payuni_shipping_711_c2c_frozen',
        'payuni_shipping_711_c2c_forzen', 'payuni_shipping_tcat_normal',
        'payuni_shipping_tcat_refrigerated', 'payuni_shipping_tcat_frozen',
    ], true);
}

function wutm_fs_missing_text(array $options, float $amount): string {
    return str_replace('{amount}', wp_strip_all_tags(wc_price($amount)), $options['missing_text']);
}

function wutm_fs_payuni_notice($rate, array $options): string {
    if (!WC()->cart || (int) $rate->instance_id <= 0) return '';

    $method = WC_Shipping_Zones::get_shipping_method((int) $rate->instance_id);
    if (!$method || $method->id !== $rate->method_id
        || !is_callable([$method, 'free_shipping_subtotal'])
        || !is_callable([$method, 'free_shipping_coupon_applied'])) return '';

    $condition = $method->get_option('free_shipping_requires');
    if (!in_array($condition, ['min_amount', 'coupon', 'either', 'both'], true)) return '';

    $threshold = (float) $method->get_option('free_shipping_min_amount', 0);
    $amount=$method->free_shipping_subtotal();
    if (function_exists('wutm_pfs_threshold')) $amount=wutm_pfs_threshold($amount,'payuni');
    $remaining = max(0, $threshold - $amount);
    $has_coupon = $condition !== 'min_amount' && $method->free_shipping_coupon_applied();
    $met_amount = $remaining <= 0;
    $qualified = [
        'min_amount' => $met_amount,
        'coupon' => $has_coupon,
        'either' => $met_amount || $has_coupon,
        'both' => $met_amount && $has_coupon,
    ][$condition];
    $zero_cost = (float) $rate->get_cost() === 0.0;

    if ($qualified) return $zero_cost ? $options['success_text'] : '';
    if ($zero_cost) return '';

    if ($condition === 'coupon' || ($condition === 'both' && $met_amount)) {
        return '使用有效免運折價券即可享免運費！';
    }
    if ($condition === 'both' && !$has_coupon) {
        return '再買 ' . wp_strip_all_tags(wc_price($remaining)) . ' 並使用有效免運折價券，即可享免運費！';
    }

    $text = wutm_fs_missing_text($options, $remaining);
    return $condition === 'either' ? $text . ' 也可使用免運折價券。' : $text;
}

function wutm_fs_payuni_summary($method): string {
    $condition = $method->get_option('free_shipping_requires');
    if ($condition === 'coupon') return '免運折價券';

    $amount = wc_price((float) $method->get_option('free_shipping_min_amount', 0));
    if ($condition === 'min_amount') return $amount;
    if ($condition === 'either') return $amount . ' 或免運折價券';
    if ($condition === 'both') return $amount . ' 加免運折價券';
    return '未啟用';
}
