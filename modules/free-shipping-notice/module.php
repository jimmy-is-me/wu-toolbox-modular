<?php
defined('ABSPATH') || exit;
require_once dirname(__DIR__, 2) . '/core/frontend-offers.php';

function wutm_fs_defaults(): array { return ['enabled'=>1,'missing_text'=>'再買 {amount} 即可享免運費！','success_text'=>'您的訂單已達免運門檻！','bg_color'=>'#ffffff','text_color'=>'#515d6a']; }
function wutm_fs_options(): array { return wp_parse_args((array)get_option('wutm_free_shipping_notice',[]),wutm_fs_defaults()); }
function wutm_fs_sanitize($input): array { $input=is_array($input)?$input:[];$default=wutm_fs_defaults();return ['enabled'=>empty($input['enabled'])?0:1,'missing_text'=>sanitize_text_field($input['missing_text']??''),'success_text'=>sanitize_text_field($input['success_text']??''),'bg_color'=>sanitize_hex_color($input['bg_color']??'')?:$default['bg_color'],'text_color'=>sanitize_hex_color($input['text_color']??'')?:$default['text_color']]; }

function wutm_fs_add_threshold_field(array $fields): array { $fields['wutm_free_shipping_threshold']=['title'=>'免運門檻 (NT$)','type'=>'price','description'=>'商品金額扣除折價券與新會員優惠後的小計（不含運費及稅）達此金額時，此運送方式自動免運。留空或 0 表示停用。','default'=>'','desc_tip'=>true];return $fields; }
add_filter('woocommerce_shipping_instance_form_fields_flat_rate','wutm_fs_add_threshold_field');
add_filter('woocommerce_shipping_instance_form_fields_local_pickup','wutm_fs_add_threshold_field');

/**
 * 免運門檻採用折扣後商品小計：一般折價券與新會員優惠都會扣除。
 * 新會員優惠為 fee，運費通常會在 fee 建立前計算，因此同步預估其金額。
 */
function wutm_fs_cart_subtotal(): float {
    if (!function_exists('WC') || !WC()->cart) return 0.0;
    $subtotal = (float) WC()->cart->get_cart_contents_total();
    $new_member_discount = 0.0;
    foreach ((array) WC()->cart->get_fees() as $fee) {
        if (strpos((string) $fee->name, '新會員優惠') === 0 && (float) $fee->total < 0) {
            $new_member_discount = abs((float) $fee->total);
            break;
        }
    }
    if ($new_member_discount <= 0 && function_exists('wutm_nmd_cart_discount_amount')) {
        $new_member_discount = wutm_nmd_cart_discount_amount(WC()->cart);
    }
    if (function_exists('wutm_pfs_threshold')) $subtotal=wutm_pfs_threshold($subtotal);
    return max(0, $subtotal - $new_member_discount);
}

/** 已套用且設定「允許免運費」的折價券，優先提供真正的免運。 */
function wutm_fs_has_coupon_free_shipping(): bool {
    if (!function_exists('WC') || !WC()->cart || !class_exists('WC_Coupon')) return false;
    foreach ((array) WC()->cart->get_applied_coupons() as $code) {
        try {
            $coupon = new WC_Coupon($code);
            if ($coupon->get_id() && $coupon->get_free_shipping()) return true;
        } catch (Throwable $error) {
            continue;
        }
    }
    return false;
}

function wutm_fs_zero_rate($rate): void {
    if (!is_object($rate)) return;
    if (method_exists($rate, 'set_cost')) $rate->set_cost(0);
    else $rate->cost = 0;
    $taxes = method_exists($rate, 'get_taxes') ? (array) $rate->get_taxes() : (array) ($rate->taxes ?? array());
    $taxes = array_fill_keys(array_keys($taxes), 0);
    if (method_exists($rate, 'set_taxes')) $rate->set_taxes($taxes);
    else $rate->taxes = $taxes;
}
function wutm_fs_threshold($rate): float { $settings=get_option('woocommerce_'.$rate->method_id.'_'.$rate->instance_id.'_settings',[]);return max(0,(float)($rate->method_id==='seven_eleven_pickup'?($settings['free_shipping_threshold']??get_option('wu_woo_711_free_shipping_threshold',0)):($settings['wutm_free_shipping_threshold']??0))); }
require_once __DIR__ . '/payuni.php';

function wutm_fs_managed_method(string $id): bool {
    return in_array($id, ['flat_rate', 'local_pickup', 'seven_eleven_pickup'], true);
}

add_filter('woocommerce_package_rates', function ($rates, $package) {
    if (is_admin() && !wp_doing_ajax()) return $rates;

    $coupon = wutm_fs_has_coupon_free_shipping();
    $subtotal = wutm_fs_cart_subtotal();
    foreach ($rates as $rate) {
        if (!wutm_fs_managed_method($rate->method_id)) continue;
        if ($coupon) {
            wutm_fs_zero_rate($rate);
            continue;
        }

        $threshold = wutm_fs_threshold($rate);
        if ($rate->method_id !== 'seven_eleven_pickup' && $threshold > 0 && $subtotal >= $threshold) {
            wutm_fs_zero_rate($rate);
        }
    }
    return $rates;
}, 20, 2);

function wutm_fs_rate_notice($rate): string {
    $options = wutm_fs_options();
    if (!$options['enabled']) return '';
    $zero_cost = (float) $rate->get_cost() === 0.0;
    if (function_exists('wutm_pfs_threshold') && $zero_cost && wutm_pfs_cart()[0]) return '';

    if (wutm_fs_is_payuni($rate->method_id)) {
        return wutm_fs_payuni_notice($rate, $options);
    } elseif (wutm_fs_managed_method($rate->method_id)) {
        $threshold = wutm_fs_threshold($rate);
        if ($zero_cost && wutm_fs_has_coupon_free_shipping()) return '已套用免運折價券，此運送方式免運費。';
        if ($threshold <= 0) return '';
        $subtotal = wutm_fs_cart_subtotal();
        if ($subtotal >= $threshold) return $zero_cost ? $options['success_text'] : '';
        return $zero_cost ? '' : wutm_fs_missing_text($options, $threshold - $subtotal);
    }
    return '';
}

function wutm_fs_selected_rates(): array {
    if (empty(WC()->session)) return [];
    $chosen = (array) WC()->session->get('chosen_shipping_methods', []);
    $rates = [];
    foreach (WC()->shipping()->get_packages() as $index => $package) {
        $key = $chosen[$index] ?? '';
        if (!isset($package['rates'][$key])) return [];
        $rates[] = $package['rates'][$key];
    }
    return $rates;
}

add_filter('woocommerce_cart_shipping_method_full_label', static function ($label, $rate) {
    $text = wutm_fs_rate_notice($rate);
    if ($text === '') return $label;
    if ((float) $rate->get_cost() > 0) {
        $selected = wutm_fs_selected_rates();
        if ($selected && !array_filter($selected, static fn($chosen) => (float) $chosen->get_cost() > 0)) return $label;
    }
    $options = wutm_fs_options();
    return $label . '<span class="wutm-fs-notice" style="--wu-fs-bg:' . esc_attr($options['bg_color']) . ';--wu-fs-text:' . esc_attr($options['text_color']) . '">' . esc_html($text) . '</span>';
}, 10, 2);

add_filter('wutm_offer_panels', static function (array $panels): array {
    foreach (wutm_fs_selected_rates() as $rate) {
        $message = wutm_fs_rate_notice($rate);
        if ($message !== '') $panels[] = ['title' => '運費提示', 'text' => wutm_offer_plain($rate->get_label() . '：' . $message)];
    }
    return $panels;
}, 40);
add_action('wp_enqueue_scripts', static function (): void {
    if ((is_cart() || is_checkout()) && wutm_fs_options()['enabled']) wutm_offer_styles();
});

add_action('admin_init',function():void{register_setting('wutm_fs_group','wutm_free_shipping_notice',['type'=>'array','sanitize_callback'=>'wutm_fs_sanitize','default'=>wutm_fs_defaults()]);});
add_action('admin_menu',function():void{add_submenu_page('wu-toolbox-modular','免運門檻提示設定','免運門檻提示','manage_woocommerce','wu-free-shipping-notice','wutm_fs_admin_page');});
function wutm_fs_admin_page():void{if(!current_user_can('manage_woocommerce'))return;$o=wutm_fs_options();$zones=WC_Shipping_Zones::get_zones();$zones[]=['id'=>0,'zone_name'=>'世界其他地區（預設）'];?>
<div class="wrap"><h1>免運門檻提示</h1><p class="wutm-module-subtitle">管理單一費率、自行取貨、7-11 超商物流與 PAYUNi 的免運提示。PAYUNi 依各運送方式原有的免運條件及計費金額判斷。免運門檻以套用折價券與新會員優惠後的小計計算（不含運費及稅）；商品 NT$2,000 折 NT$100 後為 NT$1,900，尚未達 NT$2,000 免運。單一費率、自行取貨與原 7-11 超商物流可使用免運折價券。</p><form method="post" action="options.php"><?php settings_fields('wutm_fs_group');?><table class="form-table"><tr><th>顯示免運提示</th><td><label><input type="checkbox" name="wutm_free_shipping_notice[enabled]" value="1" <?php checked($o['enabled']);?>> 在購物車與結帳頁顯示</label></td></tr><tr><th>未達門檻文字</th><td><input class="regular-text" name="wutm_free_shipping_notice[missing_text]" value="<?php echo esc_attr($o['missing_text']);?>"><p class="description"><code>{amount}</code> 會替換成尚差金額。</p></td></tr><tr><th>已達門檻文字</th><td><input class="regular-text" name="wutm_free_shipping_notice[success_text]" value="<?php echo esc_attr($o['success_text']);?>"></td></tr><tr><th>提示背景色</th><td><input type="color" name="wutm_free_shipping_notice[bg_color]" value="<?php echo esc_attr($o['bg_color']);?>"></td></tr><tr><th>提示文字色</th><td><input type="color" name="wutm_free_shipping_notice[text_color]" value="<?php echo esc_attr($o['text_color']);?>"></td></tr></table><?php submit_button('儲存提示設定');?></form>
<h2>運送方式門檻</h2><p>請點擊「編輯運送方式」管理免運門檻。PAYUNi 顯示該物流實例的原有條件。</p><table class="widefat striped"><thead><tr><th>運送區域</th><th>運送方式</th><th>目前門檻</th><th>設定</th></tr></thead><tbody><?php $found=false;foreach($zones as $zone_data):$zone=new WC_Shipping_Zone((int)$zone_data['id']);foreach($zone->get_shipping_methods() as $method):if(!wutm_fs_managed_method($method->id)&&!wutm_fs_is_payuni($method->id))continue;$found=true;$threshold=$method->get_option($method->id==='seven_eleven_pickup'?'free_shipping_threshold':'wutm_free_shipping_threshold', $method->id==='seven_eleven_pickup'?get_option('wu_woo_711_free_shipping_threshold',0):0);$url=admin_url('admin.php?page=wc-settings&tab=shipping&instance_id='.(int)$method->instance_id);?><tr><td><?php echo esc_html($zone->get_zone_name());?></td><td><?php echo esc_html($method->get_title());?></td><td><?php echo wutm_fs_is_payuni($method->id) ? wp_kses_post(wutm_fs_payuni_summary($method)) : ((float)$threshold > 0 ? wp_kses_post(wc_price((float)$threshold)) : '未啟用');?></td><td><a class="button" href="<?php echo esc_url($url);?>">編輯運送方式</a></td></tr><?php endforeach;endforeach;if(!$found):?><tr><td colspan="4">尚未找到支援的運送方式。請先啟用 7-11 超商物流，並在 WooCommerce 運送區域新增配送方式。</td></tr><?php endif;?></tbody></table></div><?php }
