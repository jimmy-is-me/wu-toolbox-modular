<?php
defined('ABSPATH') || exit;

function wcpsr_rules(): array {
    return (array)get_option('wcpsr_whitelist',[]);
}

function wcpsr_key($method): string {
    return '_wcpsr_grant_'.md5($method);
}

// Direct grants, parent grants and explicit category membership are additive.
function wcpsr_sources($id,$parent,$key,$rule): array {
    $sources=[];
    $meta=wcpsr_key($key);
    if (get_post_meta($id,$meta,true)==='yes') $sources[]='直接授權';
    if ($parent && get_post_meta($parent,$meta,true)==='yes') $sources[]='主商品';
    if ($rule['cats']) {
        $terms=get_the_terms($parent?:$id,'product_cat');
        if (is_array($terms)) foreach ($terms as $term) {
            if (in_array((int)$term->term_id,$rule['cats'],true)) $sources[]='分類 · '.$term->name;
        }
    }
    return $sources;
}

function wcpsr_eligible($items,$key,$rule): bool {
    $physical=false;
    foreach ($items as $item) {
        if (($item['quantity']??1)<=0) continue;
        $p=$item['data']??null;
        if ($p instanceof WC_Product && !$p->needs_shipping()) continue;
        $parent=(int)($item['product_id']??0);
        $variation=(int)($item['variation_id']??0);
        if (!$parent || !wcpsr_sources($variation?:$parent,$variation?$parent:0,$key,$rule)) return false;
        $physical=true;
    }
    return $physical;
}

function wcpsr_rate_key($rate,$fallback): string {
    if (!is_object($rate) || !is_callable([$rate,'get_method_id'])) return $fallback;
    $method=$rate->get_method_id();
    $instance=is_callable([$rate,'get_instance_id'])?(int)$rate->get_instance_id():0;
    // Some carriers only populate the canonical method:instance[:service] rate key.
    if (!$instance && preg_match('/^([^:]+):([0-9]+)(?:$|:)/D',(string)$fallback,$parts)
        && (!$method || $method===$parts[1])) return $parts[1].':'.$parts[2];
    return $method.':'.$instance;
}

function wcpsr_filter_special($rates,$package) {
    $rules=wcpsr_rules();
    if (!$rules) return $rates;
    $exclusive=[];
    foreach ($rates as $id=>$rate) {
        $key=wcpsr_rate_key($rate,$id);
        if (!isset($rules[$key])) continue;
        $rule=$rules[$key];
        if (!wcpsr_eligible($package['contents']??[],$key,$rule)) unset($rates[$id]);
        elseif ($rule['only']) $exclusive[$id]=$rate;
    }
    return $exclusive?:$rates;
}
add_filter('woocommerce_package_rates','wcpsr_filter_special',PHP_INT_MAX,2);

// A native free rate may otherwise suppress every paid option before package_rates.
add_filter('woocommerce_shipping_free_shipping_is_available',static function($available,$package,$method){
    $rule=wcpsr_rules()[$method->id.':'.$method->instance_id]??null;
    return $available && (!$rule || wcpsr_eligible($package['contents']??[],'free_shipping:'.$method->instance_id,$rule));
},PHP_INT_MAX,3);

// Keep alternatives until temperature and product filters finish, only for affected zones.
add_action('woocommerce_before_get_rates_for_package',static function($package,$method){
    if (isset(wcpsr_rules()[$method->id.':'.$method->instance_id])) {
        add_filter('pre_option_woocommerce_shipping_hide_rates_when_free','wcpsr_keep_rates');
    }
},10,2);
function wcpsr_keep_rates(){return 'no';}
add_filter('woocommerce_package_rates',static function($rates){
    remove_filter('pre_option_woocommerce_shipping_hide_rates_when_free','wcpsr_keep_rates');
    return $rates;
},1);

add_filter('woocommerce_cart_shipping_packages',static function($packages){
    $rules=wcpsr_rules();
    foreach ($packages as &$pkg) {
        $state=[];
        foreach ($rules as $key=>$rule) {
            $state[$key]=[wcpsr_eligible($pkg['contents'],$key,$rule),$rule['only']];
        }
        foreach ($pkg['contents'] as $item) {
            foreach (['product_id','variation_id'] as $field) if (!empty($item[$field])) {
                $state[] = get_post_meta($item[$field],'_wcpsr_allowed_shipping_methods',true);
            }
        }
        $pkg['wcpsr_policy']=md5(serialize($state));
    }
    unset($pkg);
    return $packages;
},999);

add_filter('woocommerce_duplicate_product_exclude_meta',static function($keys){
    foreach (array_keys(wcpsr_rules()) as $method) $keys[]=wcpsr_key($method);
    return $keys;
});

if (is_admin()) require_once __DIR__.'/allow-admin.php';
