<?php
if (PHP_SAPI!=='cli'||!defined('ABSPATH')||!((DB_NAME==='sac_fixture' && DB_HOST==='127.0.0.1:34229') ||
    (DB_NAME==='wci_fixture' && $GLOBALS['wpdb']->prefix==='wme_wp_' && getenv('WUTM_MEDIA_INTEGRATION')==='1'))) exit(1);
error_reporting(E_ALL & ~E_DEPRECATED);
if (!defined('WUTM_VERSION')) define('WUTM_VERSION','integration');
if (!defined('WUTM_PATH')) define('WUTM_PATH',dirname(__DIR__).'/');
if (!defined('WUTM_URL')) define('WUTM_URL','https://fixture.test/');
function pfs_check($pass,$name){if (!$pass) throw new RuntimeException($name); echo "OK $name\n";}
require WUTM_PATH.'modules/product-free-shipping/module.php';
require_once WUTM_PATH.'modules/product-free-shipping/admin.php';
require WUTM_PATH.'modules/free-shipping-notice/module.php';
require WUTM_PATH.'modules/shipping-temperature/module.php';
require WUTM_PATH.'modules/product-shipping-restrict/module.php';
require WUTM_PATH.'core/woocommerce-tools.php';
require WUTM_PATH.'modules/newebpay-tools/runtime.php';
define('WU_NP_WT_PLUGIN_DIR',WUTM_PATH.'modules/newebpay-tools/vendor/');
require WU_NP_WT_PLUGIN_DIR.'woocommerce/shipping/newebpay/newebpay-shipping-cvs.php';
define('PAYUNI_SHIPPING_PLUGIN_DIR',WUTM_PATH.'modules/payuni-shipping/vendor/');
foreach (['Utils/GoodsType','Utils/LgsType','Utils/ShipType','Providers/ShippingBase','Providers/SevenEleven/C2CNormal'] as $class)
    require PAYUNI_SHIPPING_PLUGIN_DIR.'src/'.$class.'.php';
WC()->initialize_session();WC()->initialize_cart();
$cart=WC()->cart;
$cart->empty_cart();
WC()->customer->set_shipping_country('TW');
$prior=get_option(WUTM_PFS_OPTION);
$GLOBALS['pfs_ids']=[];
function pfs_make($price,$free=false){
    $p=new WC_Product_Simple();
    $p->set_name('PFS fixture '.$price);$p->set_regular_price($price);$p->set_weight($free?'15':'1');
    $p->save();$GLOBALS['pfs_ids'][]=$p->get_id();
    if ($free) wutm_pfs_set($p,'yes');
    return $p;
}
function pfs_packages(){
    WC()->cart->calculate_totals();
    return WC()->cart->get_shipping_packages();
}
function pfs_rate($method,$pack){
    $method->rates=[];
    $method->calculate_shipping($pack);
    $rates=apply_filters('woocommerce_package_rates',$method->rates,$pack);
    return reset($rates);
}
add_filter('pre_option_woocommerce_flat_rate_457_settings',static function(){return ['wutm_free_shipping_threshold'=>2000,'cost'=>'60 + 10 * [qty]'];});
$flat=new WC_Shipping_Flat_Rate(457);
$pickup=new WC_Seven_Eleven_Pickup(458);$pickup->free_shipping_threshold=2000;$pickup->cost=65;
$pay=new \WuDigital\Payuni\Shipping\Providers\SevenEleven\C2CNormal(459);
$pay->cost=65;$pay->title='PAYUNi';$pay->free_shipping_requires='min_amount';$pay->free_shipping_min_amount=2000;
$np=new WU_NP_NewebPay_Shipping_CVS(460);
$np->cost=90;$np->title='CVS';$np->weight_plus_cost=2;$np->requires='min_amount';$np->min_amount=2000;
$native=new WC_Shipping_Free_Shipping(461);$native->min_amount=2000;$native->requires='min_amount';
try {
    update_option(WUTM_PFS_OPTION,[]);
    $a=pfs_make(1500,true);$b=pfs_make(600);$c=pfs_make(200,true);
    $ka=$cart->add_to_cart($a->get_id());
    $one=pfs_packages()[0];
    $rate=pfs_rate($pickup,$one);
    pfs_check((float)$rate->get_cost()===0.0 && $rate->get_id()===$pickup->get_rate_id(),'single retains pickup');
    $rate->set_cost(80);$rate->set_taxes([7=>4]);$rate->add_meta_data('store_code','fixture');
    $checked=apply_filters('woocommerce_package_rates',[$rate],$one);
    pfs_check($checked[0]->get_taxes()===[7=>0] && $checked[0]->get_meta_data()['store_code']==='fixture','tax & pickup metadata');
    $cart->set_quantity($ka,5);
    pfs_check((float)pfs_rate($flat,pfs_packages()[0])->get_cost()===0.0,'multiple units');
    $kc=$cart->add_to_cart($c->get_id());
    pfs_check((float)pfs_rate($flat,pfs_packages()[0])->get_cost()===0.0,'multiple free products');
    $cart->remove_cart_item($kc);$cart->set_quantity($ka,1);
    $kb=$cart->add_to_cart($b->get_id());
    $mix=pfs_packages()[0];
    pfs_check((float)pfs_rate($flat,$mix)->get_cost()===70.0,'mixed flat quantity');
    pfs_check(wutm_fs_cart_subtotal()===600.0 && !$native->is_available($mix),'exclude 1500 from threshold');
    pfs_check((float)pfs_rate($pickup,$mix)->get_cost()===65.0,'7-11 mixed');
    pfs_check((float)pfs_rate($pay,$mix)->get_cost()===65.0,'PAYUNi mixed');
    pfs_check((float)pfs_rate($np,$mix)->get_cost()===90.0,'NewebPay weight & subtotal');
    pfs_check((float)$cart->get_subtotal()===2100.0 && count($mix['contents'])===2,'cart intact');
    $two=[$mix,$mix];unset($two[0]['contents'][$kb],$two[1]['contents'][$ka]);
    $split=apply_filters('woocommerce_cart_shipping_packages',$two);
    pfs_check($split[0]['wutm_pfs']['zero'] && !$split[1]['wutm_pfs']['zero'],'separate packages');
    update_option(WUTM_PFS_OPTION,['mode'=>'order']);
    $order=apply_filters('woocommerce_cart_shipping_packages',$two);
    pfs_check($order[1]['wutm_pfs']['zero'] && $order[1]['wutm_pfs']!==$split[1]['wutm_pfs'],'whole order and cache signature');
    update_option(WUTM_PFS_OPTION,['include'=>true]);
    pfs_check((float)pfs_rate($flat,pfs_packages()[0])->get_cost()===0.0 && $native->is_available($mix),'optional inclusion');
    update_option(WUTM_PFS_OPTION,[]);
    update_post_meta($a->get_id(),'_shipping_temperature','room');
    update_post_meta($b->get_id(),'_shipping_temperature','cold');
    pfs_check(!pfs_rate($flat,$mix),'temperature conflict');
    delete_post_meta($a->get_id(),'_shipping_temperature');delete_post_meta($b->get_id(),'_shipping_temperature');
    update_post_meta($a->get_id(),'_wcpsr_allowed_shipping_methods',[$pickup->get_rate_id()]);
    pfs_check(!pfs_rate($flat,$mix),'product restrictions');
    delete_post_meta($a->get_id(),'_wcpsr_allowed_shipping_methods');
    $cart->remove_cart_item($ka);
    pfs_check((float)pfs_rate($flat,pfs_packages()[0])->get_cost()===70.0,'regular only');
    $cart->set_quantity($kb,4);
    pfs_check((float)pfs_rate($flat,pfs_packages()[0])->get_cost()===0.0,'regular threshold reached');
    $cart->set_quantity($kb,1);
    foreach ([false,true] as $free) {
        $coupon=new WC_Coupon();$coupon->set_code('fixture'.wp_rand());$coupon->set_amount(50);$coupon->set_free_shipping($free);$coupon->save();
        $cart->apply_coupon($coupon->get_code());
        pfs_check((float)pfs_rate($flat,pfs_packages()[0])->get_cost()===($free?0.0:70.0),$free?'free shipping coupon':'ordinary coupon');
        $cart->remove_coupon($coupon->get_code());$coupon->delete(true);
    }
    $parent=new WC_Product_Variable();$parent->set_name('PFS parent');$parent->save();$GLOBALS['pfs_ids'][]=$parent->get_id();
    wutm_pfs_set($parent,'yes');
    foreach (['inherit','no'] as $value) {
        $v=new WC_Product_Variation();$v->set_parent_id($parent->get_id());$v->set_regular_price('100');$v->save();
        wutm_pfs_set($v,$value);
        pfs_check(wutm_is_free_shipping_product($v)===($value==='inherit'),'variation '.$value);
    }
    pfs_check(wutm_pfs_state(wc_get_product($parent->get_id()))==='partial','partial badge');
    wutm_pfs_set($v,'yes');
    pfs_check(wutm_is_free_shipping_product($v),'force variation');
    require WUTM_PATH.'tests/whitelist.php';
    echo "Product shipping passed\n";
} finally {
    $cart->empty_cart();
    foreach ($GLOBALS['pfs_ids']??[] as $id) wp_delete_post($id,true);
    if ($prior===false) delete_option(WUTM_PFS_OPTION);else update_option(WUTM_PFS_OPTION,$prior);
}
