<?php
defined('ABSPATH') || exit;

// Keep the actual lines intact for availability, pickup, tax classification and fulfillment.
function wutm_pfs_split(array $items): array {
    $free=[]; $paid=[];
    foreach ($items as $key=>$line) {
        if (($line['quantity']??0)<=0) continue;
        $p=$line['data']??null;
        if ($p instanceof WC_Product && !$p->needs_shipping()) continue;
        if (wutm_is_free_shipping_product($p)) $free[$key]=$line;
        else $paid[$key]=$line;
    }
    return [$free,$paid];
}

function wutm_pfs_cart(): array {
    return wutm_pfs_split(WC()->cart ? WC()->cart->get_cart() : []);
}

function wutm_pfs_total(array $lines,string $field): float {
    return (float)array_sum(array_column($lines,$field));
}

// Existing thresholds are order-wide. Exclude the free lines across all parcels,
// without subtracting their discount a second time.
function wutm_pfs_threshold(float $amount,string $basis='net'): float {
    if (wutm_pfs_settings()['include'] || !WC()->cart) return $amount;
    [$free]=wutm_pfs_cart();
    if (!$free) return $amount;
    $gross=$basis==='gross' || $basis==='payuni';
    $subtract=wutm_pfs_total($free,$gross?'line_subtotal':'line_total');
    if ($basis!=='net' && WC()->cart->display_prices_including_tax()) {
        $subtract+=wutm_pfs_total($free,$basis==='gross'?'line_subtotal_tax':'line_tax');
    }
    return max(0,round($amount-$subtract,wc_get_price_decimals()));
}

add_filter('woocommerce_cart_shipping_packages',static function($packages){
    $s=wutm_pfs_settings();
    [$all]=wutm_pfs_cart();
    $signature=[$s['mode'],$s['include'],array_keys($all),WUTM_VERSION];
    foreach ($packages as &$package) {
        [$free,$paid]=wutm_pfs_split($package['contents']??[]);
        $package['wutm_pfs']=[
            'signature'=>$signature, 'keys'=>array_keys($free),
            'zero'=>($free && !$paid) || ($all && $s['mode']==='order'),
        ];
    }
    unset($package);
    return $packages;
},PHP_INT_MAX);

// Newer WooCommerce can suppress all pickup methods before package_rates runs.
// Keep calculated methods available for the usual shipping restriction filters.
add_filter('pre_option_woocommerce_shipping_hide_rates_when_free',static function($value){
    if (!WC()->cart || (is_admin() && !wp_doing_ajax())) return $value;
    [$free]=wutm_pfs_cart();
    return $free?'no':$value;
});

add_filter('woocommerce_shipping_free_shipping_is_available',static function($available,$package,$method){
    if (!$available || !WC()->cart || !in_array($method->requires,['min_amount','both','either'],true)) return $available;
    if (wutm_pfs_settings()['include'] || !wutm_pfs_cart()[0]) return $available;
    $gross=$method->ignore_discounts==='yes';
    $cart=WC()->cart;
    $amount=$cart->get_displayed_subtotal();
    if (!$gross) $amount-=$cart->get_discount_total()+($cart->display_prices_including_tax()?$cart->get_discount_tax():0);
    if (wutm_pfs_threshold($amount,$gross?'gross':'display') >= (float)$method->min_amount) return $available;
    if ($method->requires==='either') {
        foreach ($cart->get_coupons() as $coupon) if ($coupon->get_free_shipping() && $coupon->is_valid()) return true;
    }
    return false;
},90,3);

// Stop a cloned, local method at add_rate, before WooCommerce persists any rate
// or fires the provider's shipping_add_rate action. Never rerun is_available().
final class WUTM_PFS_Quoted extends RuntimeException {}

function wutm_pfs_quote(array $args,$method): array {
    static $busy=false;
    $package=$args['package']??null;
    if ($busy || empty($package['wutm_pfs']) || !WC()->cart) return $args;
    $rule=$package['wutm_pfs'];
    if ($rule['zero']) return $args;
    $flat=get_class($method)==='WC_Shipping_Flat_Rate';
    $np=$method instanceof WU_NP_NewebPay_Shipping_CVS;
    $payuni=$method instanceof \WuDigital\Payuni\Shipping\Providers\ShippingBase;
    if (!$flat && !$np && !$payuni) return $args;
    if ($flat && !$rule['keys']) return $args;
    if (!$rule['keys'] && (empty($rule['signature'][2]) || $rule['signature'][1])) return $args;
    $package['contents']=array_diff_key($package['contents'],array_flip($rule['keys']));
    if (!$package['contents']) return $args;
    $package['contents_cost']=wutm_pfs_total($package['contents'],'line_total');
    $clone=clone $method;
    $capture=static function($rate,$owner)use($clone,&$quote){
        if ($owner===$clone) {
            $quote=$rate;
            throw new WUTM_PFS_Quoted();
        }
        return $rate;
    };
    $filters=[];
    if ($np) {
        $weight=0;
        foreach ($package['contents'] as $line) $weight+=(float)$line['data']->get_weight()*$line['quantity'];
        $filters['woocommerce_cart_contents_weight']=static function()use($weight){return $weight;};
    }
    if (($np || $payuni) && !$rule['signature'][1]) {
        [$free]=wutm_pfs_cart();
        $subtract=[
            'subtotal'=>wutm_pfs_total($free,'line_subtotal'),
            'subtotal_tax'=>wutm_pfs_total($free,'line_subtotal_tax'),
        ];
        $subtract['discount_total']=$subtract['subtotal']-wutm_pfs_total($free,'line_total');
        $subtract['discount_tax']=$subtract['subtotal_tax']-wutm_pfs_total($free,'line_tax');
        foreach ($subtract as $field=>$delta) {
            $filters['woocommerce_cart_get_'.$field]=static function($value)use($delta){return max(0,$value-$delta);};
        }
    }
    $busy=true;
    try {
        add_filter('woocommerce_shipping_method_add_rate_args',$capture,PHP_INT_MIN,2);
        foreach ($filters as $key=>$fn) add_filter($key,$fn,PHP_INT_MAX);
        $clone->calculate_shipping($package);
        // A flat rate consisting solely of the exempt shipping class has no charge left.
        if ($flat) $args['cost']=0;
    } catch (WUTM_PFS_Quoted $signal) {
        if ($quote['id']===$args['id']) {
            $args['cost']=$quote['cost'];
            if ($np) $args['meta_data']=array_replace($args['meta_data'],$quote['meta_data']);
        }
    } finally {
        foreach ($filters as $key=>$fn) remove_filter($key,$fn,PHP_INT_MAX);
        remove_filter('woocommerce_shipping_method_add_rate_args',$capture,PHP_INT_MIN);
        $busy=false;
    }
    return $args;
}
add_filter('woocommerce_shipping_method_add_rate_args','wutm_pfs_quote',1,2);

add_filter('woocommerce_package_rates',static function($rates,$package){
    if (empty($package['wutm_pfs']['zero'])) return $rates;
    foreach ($rates as $rate) {
        $rate->set_cost(0);
        $rate->set_taxes(array_fill_keys(array_keys((array)$rate->get_taxes()),0));
        if ($rate->get_method_id()==='wu_np_newebpay_shipping_cvs') $rate->add_meta_data('diff',0);
        if ($rate->get_method_id()!=='free_shipping' && strpos($rate->get_label(),'免運')===false)
            $rate->set_label($rate->get_label().'（免運）');
    }
    return $rates;
},PHP_INT_MAX,2);
