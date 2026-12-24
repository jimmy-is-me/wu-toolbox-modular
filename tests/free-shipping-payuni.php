<?php
define('ABSPATH', __DIR__);
$hooks = [];
$cart = new class {
    public $subtotal = 798;
    public $coupon = false;
    function get_displayed_subtotal() { return $this->subtotal; }
    function display_prices_including_tax() { return false; }
    function get_coupons() { return $this->coupon ? [new WC_Coupon()] : []; }
    function get_applied_coupons() { return $this->coupon ? ['free'] : []; }
    function get_cart_contents_total() { return 700; }
    function get_fees() { return []; }
};
class WC_Coupon {
    function get_id() { return 1; }
    function get_free_shipping() { return true; }
    function is_valid() { return true; }
}
class WC_Shipping_Method { public $supports; }
class WC_Shipping_Zones {
    public static $method;
    static function get_shipping_method($id) { return $id === 7 ? self::$method : false; }
}
function WC() { return (object) ['cart' => $GLOBALS['cart']]; }
function add_action(...$args) {}
function did_action($name) { return 0; }
function add_filter($name, $callback, ...$args) { $GLOBALS['hooks'][$name] = $callback; }
function wc_get_price_decimals() { return 0; }
function get_option($key, $default = false) { return $default; }
function wp_parse_args($value, $defaults) { return array_merge($defaults, $value); }
function wc_price($amount) { return 'NT$' . number_format($amount); }
function wp_strip_all_tags($value) { return strip_tags($value); }
function esc_attr($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function esc_html($value) { return esc_attr($value); }
function is_admin() { return false; }
function check_notice($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}

require dirname(__DIR__) . '/modules/payuni-shipping/vendor/src/Providers/ShippingBase.php';
require dirname(__DIR__) . '/modules/free-shipping-notice/module.php';
$method = new class extends \WuDigital\Payuni\Shipping\Providers\ShippingBase {
    public $id = 'payuni_shipping_711_c2c_normal';
    public $cost = 65;
    public function charge() { return $this->get_cost(); }
    public function get_option($key, $default = '') { return $this->$key ?? $default; }
};
$method->free_shipping_min_amount = 2000;
WC_Shipping_Zones::$method = $method;
$options = wutm_fs_defaults();
$rate = new class {
    public $instance_id = 7;
    public $method_id = 'payuni_shipping_711_c2c_normal';
    public $cost = 65;
    public function get_cost() { return $this->cost; }
};
foreach ([
    ['min_amount', 798, false, 65, 'NT$1,202'],
    ['min_amount', 798, true, 65, 'NT$1,202'],
    ['min_amount', 2000, false, 0, $options['success_text']],
    ['coupon', 2000, false, 65, '使用有效免運折價券'],
    ['coupon', 798, true, 0, $options['success_text']],
    ['either', 798, false, 65, 'NT$1,202'],
    ['either', 798, true, 0, $options['success_text']],
    ['both', 798, false, 65, '並使用有效免運折價券'],
    ['both', 798, true, 65, 'NT$1,202'],
    ['both', 2000, false, 65, '使用有效免運折價券'],
    ['both', 2000, true, 0, $options['success_text']],
    ['', 2000, true, 65, ''],
] as [$condition, $subtotal, $coupon, $charge, $expected]) {
    $method->free_shipping_requires = $condition;
    $cart->subtotal = $subtotal;
    $cart->coupon = $coupon;
    $rate->cost = $method->charge();
    $flat = (object) ['method_id' => 'flat_rate', 'instance_id' => 1, 'cost' => 150];
    $external = (object) ['method_id' => 'other', 'cost' => 90];
    $filtered = $hooks['woocommerce_package_rates'](['payuni' => $rate, 'flat' => $flat, 'other' => $external], []);
    check_notice($filtered['payuni']->cost === $charge, 'PAYUNi charge preserved for ' . $condition);
    check_notice($filtered['flat']->cost === ($coupon ? 0 : 150), 'Managed method still accepts free coupon');
    check_notice($filtered['other']->cost === 90, 'Other provider owns its charge');
    $label = $hooks['woocommerce_cart_shipping_method_full_label']('PAYUNi', $rate);
    check_notice($expected === '' ? $label === 'PAYUNi' : strpos($label, $expected) !== false, 'Expected label for ' . $condition);
}
$method->free_shipping_requires = 'either';
$rate->instance_id = 8;
check_notice(wutm_fs_payuni_notice($rate, $options) === '', 'Unknown instance cannot borrow configured threshold');
check_notice($hooks['woocommerce_package_rates']([], []) === [], 'Unavailable rates are not restored');
echo "PAYUNi shipping charge and notice rules passed.\n";
