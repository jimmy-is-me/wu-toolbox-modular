<?php
if (!defined('ABSPATH') || !function_exists('pfs_check') || PHP_SAPI!=='cli') exit;
$priorRules=get_option('wcpsr_whitelist');
$key='flat_rate:9001';
$regular='flat_rate:9002';
$second='flat_rate:9003';
$rates=[];
foreach ([$key,$regular,$second] as $k) {
    $rates[$k]=new WC_Shipping_Rate($k,'same',65,[2=>3],'flat_rate',(int)explode(':',$k)[1]);
}
$normal=[$regular=>$rates[$regular]];
$pair=[$key=>$rates[$key]]+$normal;
$line=static function($product){
    return ['data'=>$product,'product_id'=>$product->get_parent_id()?:$product->get_id(),'variation_id'=>$product->get_parent_id()?$product->get_id():0,'quantity'=>1];
};
$filter=static function($items,$options) {
    return wcpsr_filter_special($options,['contents'=>$items]);
};
$rule=['only'=>false,'cats'=>[]];
$cat=wp_insert_term('Shipping test '.wp_rand(),'product_cat');
try {
    $x=$line($a);$y=$line($b);
    update_option('wcpsr_whitelist',[]);
    pfs_check($filter([$x],$pair)===$pair,'legacy');
    update_option('wcpsr_whitelist',[$key=>$rule]);
    pfs_check($filter([$x],$pair)===$normal,'empty whitelist');
    $before=pfs_packages()[0]['wcpsr_policy'];
    update_post_meta($b->get_id(),wcpsr_key($key),'yes');
    pfs_check(pfs_packages()[0]['wcpsr_policy']!==$before,'grant busts cache');
    pfs_check($filter([$y],$pair)===$pair && $filter([$x,$y],$pair)===$normal,'one and mixed');
    $y['quantity']=5;
    pfs_check($filter([$y],$pair)===$pair,'five units');
    $virtual=clone $a;$virtual->set_virtual(true);
    pfs_check($filter([$y,$line($virtual)],$pair)===$pair,'virtual ignored');
    $rule['only']=true;
    update_option('wcpsr_whitelist',[$key=>$rule]);
    pfs_check($filter([$y],$pair)===[$key=>$rates[$key]] && $filter([$x],$pair)===$normal,'exclusive split');
    pfs_check($filter([$y],$normal)===$normal,'unavailable fallback');
    update_post_meta($b->get_id(),'_wcpsr_allowed_shipping_methods',[$regular]);
    pfs_check($filter([$y],WC_Product_Shipping_Restrict::filter_package_rates($pair,['contents'=>[$y]]))===$normal,'intersection');
    delete_post_meta($b->get_id(),'_wcpsr_allowed_shipping_methods');
    $rule['cats']=[(int)$cat['term_id']];
    update_option('wcpsr_whitelist',[$key=>$rule,$second=>$rule]);
    $new=pfs_make(10);
    pfs_check($filter([$line($new)],$rates)===$normal,'future product denied');
    wp_set_object_terms($new->get_id(),$rule['cats'],'product_cat');
    pfs_check(array_keys($filter([$line($new)],$rates))===[$key,$second],'category and multiple exclusive');
    pfs_check(array_keys($filter([$line($new),$y],$rates))===[$key],'all authorized');
    update_post_meta($v->get_id(),wcpsr_key($key),'yes');
    pfs_check(array_keys($filter([$line($v)],$rates))===[$key],'variation grant');
    delete_post_meta($v->get_id(),wcpsr_key($key));
    update_post_meta($parent->get_id(),wcpsr_key($second),'yes');
    pfs_check(array_keys($filter([$line($v)],$rates))===[$second],'parent grant');
    pfs_check((float)$rates[$key]->get_cost()===65.0 && $rates[$key]->get_taxes()===[2=>3],'cost and tax intact');
} finally {
    if (!is_wp_error($cat)) wp_delete_term($cat['term_id'],'product_cat');
    if ($priorRules===false) delete_option('wcpsr_whitelist'); else update_option('wcpsr_whitelist',$priorRules);
}
