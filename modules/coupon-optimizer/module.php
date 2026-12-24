<?php
/** WooCommerce 折價券展示、套用與推廣工具。 */
defined('ABSPATH') || exit;
require_once dirname(__DIR__, 2) . '/core/frontend-offers.php';

final class WUTM_Coupon_Optimizer {
    private const PAGE = 'wu-coupon-optimizer';
    private const OPTION = 'wutm_coupon_optimizer_options';
    private const ENDPOINT = 'my-coupons';
    private const RULES_VERSION = '1';
    private $options;

    public function __construct() {
        if (!class_exists('WooCommerce')) return;
        $this->options = wp_parse_args((array) get_option(self::OPTION, array()), array(
            'show_cart' => true,
            'show_checkout' => true,
            'show_guest_notice' => true,
            'guest_notice' => '登入或註冊會員，即可查看可使用的專屬折價券！',
            'show_account' => true,
            'show_share_tools' => true,
            'max_coupons' => 12,
        ));
        add_action('admin_menu', array($this, 'menu'));
        add_action('admin_init', array($this, 'settings'));
        add_action('woocommerce_before_cart_table', array($this, 'render_offer'), 5);
        add_action('woocommerce_before_checkout_form', array($this, 'render_offer'), 8);
        add_filter('woocommerce_update_order_review_fragments', function (array $fragments): array {
            if (!empty($this->options['show_checkout'])) $fragments['.wutm-coupon-box'] = $this->offer_html(true);
            return $fragments;
        });
        add_filter('wutm_offer_panels', array($this, 'block_offers'), 10, 2);
        add_action('wp_loaded', array($this, 'apply_from_url'), 30);
        add_action('woocommerce_coupon_options', array($this, 'coupon_share_tools'), 10, 2);
        add_action('woocommerce_coupon_options_usage_restriction', array($this, 'allowed_email_selector'), 20, 2);
        add_action('woocommerce_coupon_options', array($this, 'coupon_visibility_field'), 20, 2);
        add_action('woocommerce_process_shop_coupon_meta', array($this, 'save_allowed_email_selector'), 99, 2);
        add_action('wp_ajax_wutm_coupon_email_search', array($this, 'search_customer_emails'));
        add_filter('woocommerce_package_rates', array($this, 'make_coupon_shipping_free'), 100, 2);
        add_action('woocommerce_applied_coupon', array($this, 'reset_shipping_rate_cache'));
        add_action('woocommerce_removed_coupon', array($this, 'reset_shipping_rate_cache'));
        add_action('admin_footer-post.php', array($this, 'coupon_admin_enhancements'));
        add_action('admin_footer-post-new.php', array($this, 'coupon_admin_enhancements'));
        add_action('add_meta_boxes_shop_coupon',static function(){remove_meta_box('pageparentdiv','shop_coupon','side');});
        add_action('post_submitbox_misc_actions', array($this, 'coupon_publish_note'));
        add_filter('manage_edit-shop_coupon_columns', array($this, 'coupon_columns'));
        add_action('manage_shop_coupon_posts_custom_column', array($this, 'coupon_column'), 10, 2);
        add_action('init', array($this, 'endpoint'));
        add_action('init', array($this, 'maybe_flush_rules'), 99);
        add_filter('query_vars', array($this, 'query_vars'));
        add_filter('woocommerce_account_menu_items', array($this, 'account_menu'));
        add_action('woocommerce_account_' . self::ENDPOINT . '_endpoint', array($this, 'account_page'));
        add_action('wp_enqueue_scripts', array($this, 'styles'));
    }

    public function menu(): void {
        add_submenu_page('wu-toolbox-modular', '折價券優化', '折價券優化', 'manage_woocommerce', self::PAGE, array($this, 'settings_page'));
    }

    public function settings(): void {
        register_setting('wutm_coupon_optimizer_group', self::OPTION, array('sanitize_callback' => array($this, 'sanitize')));
    }

    public function sanitize($input): array {
        $input = is_array($input) ? $input : array();
        return array(
            'show_cart' => !empty($input['show_cart']),
            'show_checkout' => !empty($input['show_checkout']),
            'show_guest_notice' => !empty($input['show_guest_notice']),
            'guest_notice' => sanitize_text_field(wp_unslash($input['guest_notice'] ?? '')),
            'show_account' => !empty($input['show_account']),
            'show_share_tools' => !empty($input['show_share_tools']),
            'max_coupons' => max(1, min(50, absint($input['max_coupons'] ?? 12))),
        );
    }

    public function settings_page(): void {
        if (!current_user_can('manage_woocommerce')) wp_die('您沒有管理折價券優化的權限。');
        $o = $this->options;
        ?>
        <div class="wrap"><h1>折價券優化</h1><p>集中設定前台可用折價券、一鍵套用連結、推廣 QR Code 與會員中心折價券頁面。</p>
            <form method="post" action="options.php"><div style="max-width:860px;padding:20px 24px;background:#fff;border:1px solid #c3c4c7;border-radius:7px"><?php settings_fields('wutm_coupon_optimizer_group'); ?>
                <table class="form-table"><tr><th>顯示位置</th><td><?php foreach (array('show_cart'=>'購物車頁面顯示可用折價券','show_checkout'=>'結帳頁面顯示可用折價券','show_account'=>'會員中心加入「我的折價券」','show_share_tools'=>'折價券後台顯示推廣連結、QR Code 與統計') as $key=>$label) : ?><label style="display:block;margin-bottom:9px"><input type="checkbox" name="<?php echo esc_attr(self::OPTION . '[' . $key . ']'); ?>" value="1" <?php checked(!empty($o[$key])); ?>> <?php echo esc_html($label); ?></label><?php endforeach; ?></td></tr>
                    <tr><th>訪客提示</th><td><label><input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[show_guest_notice]" value="1" <?php checked(!empty($o['show_guest_notice'])); ?>> 未登入時顯示登入／註冊提示</label><br><input type="text" class="large-text" style="margin-top:9px" name="<?php echo esc_attr(self::OPTION); ?>[guest_notice]" value="<?php echo esc_attr($o['guest_notice']); ?>"></td></tr>
                    <tr><th><label for="wutm-coupon-limit">最多顯示張數</label></th><td><input id="wutm-coupon-limit" type="number" min="1" max="50" name="<?php echo esc_attr(self::OPTION); ?>[max_coupons]" value="<?php echo esc_attr((string) $o['max_coupons']); ?>"><p class="description">避免優惠券很多時影響購物車載入速度，預設顯示 12 張。</p></td></tr>
                </table><?php submit_button('儲存折價券設定'); ?></div></form>
        </div>
        <?php
    }

    public function render_offer(): void {
        static $rendered = false;
        if ($rendered || (is_cart() && empty($this->options['show_cart'])) || (is_checkout() && empty($this->options['show_checkout']))) return;
        if (!is_cart() && !is_checkout()) return;
        $rendered = true;
        echo $this->offer_html(is_checkout());
    }

    private function offer_html(bool $checkout): string {
        if (!is_user_logged_in()) {
            if (empty($this->options['show_guest_notice'])) return '';
            return '<div class="wutm-coupon-guest"><span>' . esc_html($this->options['guest_notice']) . '</span><a class="wutm-offer-button wutm-coupon-login" href="' . esc_url(wc_get_page_permalink('myaccount')) . '">前往登入／註冊</a></div>';
        }
        $coupons = $this->available_coupons(true);
        if (!$coupons) return '<div class="wutm-coupon-box" hidden></div>';
        $destination = $checkout ? wc_get_checkout_url() : wc_get_cart_url();
        $html = '<section class="wutm-offer-surface wutm-coupon-box"><h3>可用折價券</h3><p class="wutm-offer-muted">依目前購物車篩選，套用結果以結帳驗證為準。</p><div class="wutm-coupon-grid">';
        foreach ($coupons as $coupon) $html .= $this->coupon_card($coupon, 'available', $destination);
        return $html . '</div></section>';
    }

    public function apply_from_url(): void {
        if (empty($_GET['wutm_apply_coupon']) || is_admin()) return;
        if (!function_exists('WC') || !WC()->cart) return;
        $code = wc_format_coupon_code(wp_unslash($_GET['wutm_apply_coupon']));
        if ($code === '') return;
        if (!WC()->cart->has_discount($code)) {
            $applied = WC()->cart->apply_coupon($code);
            if ($applied) wc_add_notice('折價券「' . $code . '」已成功套用。', 'success');
        }
        $redirect = remove_query_arg('wutm_apply_coupon');
        wp_safe_redirect($redirect ?: wc_get_cart_url());
        exit;
    }

    private function available_coupons(bool $validate_cart = false): array {
        return $this->coupon_groups($validate_cart)['available'];
    }

    private function coupon_groups(bool $validate_cart, bool $include_unavailable = false): array {
        $limit = (int) $this->options['max_coupons'];
        $scan_limit = min(200, max(50, $limit * 5));
        $ids = get_posts(array('post_type'=>'shop_coupon','post_status'=>'publish','posts_per_page'=>$scan_limit,'orderby'=>'date','order'=>'DESC','fields'=>'ids','no_found_rows'=>true));
        $groups = ['available' => [], 'pending' => [], 'ended' => []];
        $discounts = $validate_cart && WC()->cart ? new WC_Discounts(WC()->cart) : null;
        foreach ($ids as $id) {
            try {
                $coupon = new WC_Coupon($id);
                if (!$coupon->get_id()) continue;
                if (get_post_meta($id, '_wutm_coupon_visibility', true) === 'hidden') continue;
                if (!$this->email_allowed($coupon)) continue;
                $expiry = $coupon->get_date_expires();
                $per_member = $coupon->get_usage_limit_per_user();
                $ended = ($expiry && $expiry->getTimestamp() < time())
                    || ($coupon->get_usage_limit() > 0 && $coupon->get_usage_count() >= $coupon->get_usage_limit());
                $used = ($per_member > 0 || ($ended && $include_unavailable && !$coupon->get_email_restrictions())) ? $this->current_user_uses($coupon) : 0;
                $ended = $ended || ($per_member > 0 && $used >= $per_member);
                $state = 'available';
                if ($ended) {
                    // History is relevant only to members who used the coupon or are explicitly eligible.
                    if (!$include_unavailable || (!$used && !$coupon->get_email_restrictions())) continue;
                    $state = 'ended';
                } elseif ($discounts && $discounts->is_coupon_valid($coupon) !== true) {
                    $state = 'pending';
                } elseif ($include_unavailable && !$discounts) {
                    $state = 'pending';
                }
                if (!$include_unavailable && $state !== 'available') continue;
                if (count($groups[$state]) < $limit) $groups[$state][] = $coupon;
                if (!$include_unavailable && count($groups['available']) >= $limit) break;
            } catch (Throwable $error) {
                continue;
            }
        }
        return $groups;
    }

    private function email_allowed(WC_Coupon $coupon): bool {
        $restrictions = array_filter(array_map('strtolower', $coupon->get_email_restrictions()));
        if (!$restrictions) return true;
        $user = wp_get_current_user();
        if (!$user->exists()) return false;
        $email = strtolower((string) $user->user_email);
        foreach ($restrictions as $pattern) {
            if ($email === $pattern) return true;
            $regex = '/^' . str_replace('\\*', '.*', preg_quote($pattern, '/')) . '$/i';
            if (preg_match($regex, $email)) return true;
        }
        return false;
    }

    private function current_user_uses(WC_Coupon $coupon): int {
        $user = wp_get_current_user();
        if (!$user->exists()) return 0;
        $user_id = (string) $user->ID;
        $email = strtolower((string) $user->user_email);
        $used = 0;
        foreach ($coupon->get_used_by() as $identifier) {
            $identifier = strtolower((string) $identifier);
            if ($identifier === $user_id || $identifier === $email) $used++;
        }
        return $used;
    }

    private function discount_text(WC_Coupon $coupon): string {
        if ($coupon->get_free_shipping() && (float) $coupon->get_amount() === 0.0) return '免運費';
        if ($coupon->get_free_shipping()) return ($coupon->get_discount_type() === 'percent' ? esc_html(wc_format_decimal($coupon->get_amount())) . '% 折扣' : '折抵 ' . wc_price($coupon->get_amount())) . ' ＋免運費';
        if ($coupon->get_discount_type() === 'percent') return esc_html(wc_format_decimal($coupon->get_amount())) . '% 折扣';
        return '折抵 ' . wc_price($coupon->get_amount());
    }

    private function share_url(WC_Coupon $coupon, string $destination = ''): string {
        return add_query_arg('wutm_apply_coupon', $coupon->get_code(), $destination ?: wc_get_cart_url());
    }

    public function coupon_share_tools($coupon_id, $coupon): void {
        if (empty($this->options['show_share_tools']) || !($coupon instanceof WC_Coupon)) return;
        $url = $this->share_url($coupon);
        $qr = 'https://api.qrserver.com/v1/create-qr-code/?size=180x180&data=' . rawurlencode($url);
        echo '<div class="options_group"><p class="form-field"><label>一鍵套用網址</label><input type="text" readonly value="' . esc_attr($url) . '" style="width:60%;background:#f6f7f7" onclick="this.select()"><span class="description">顧客開啟後會進入購物車並套用這張折價券。</span></p><p class="form-field"><label>活動 QR Code</label><img loading="lazy" referrerpolicy="no-referrer" src="' . esc_url($qr) . '" width="150" height="150" alt="折價券 QR Code" style="display:block;margin:5px 0 10px;border:1px solid #ccd0d4;padding:4px;background:#fff"><span class="description">QR Code 由 api.qrserver.com 產生，適合用於印刷或活動宣傳。</span></p></div>';
    }

    /**
     * 以可搜尋下拉選單取代 WooCommerce 原生的純文字 Email 限制欄位。
     * 已註冊會員會成為選項，也保留手動輸入 Email 或 *@domain.com 的能力。
     */
    public function allowed_email_selector($coupon_id, $coupon): void {
        if (!($coupon instanceof WC_Coupon)) $coupon = new WC_Coupon($coupon_id);
        $selected = $coupon instanceof WC_Coupon ? array_values(array_filter($coupon->get_email_restrictions())) : array();
        echo '<p class="form-field wutm-allowed-email-field"><label for="wutm_allowed_customer_emails">允許的電子郵件</label>';
        echo '<select id="wutm_allowed_customer_emails" name="wutm_allowed_customer_emails[]" multiple="multiple" style="width:50%" data-placeholder="搜尋會員或輸入電子郵件" data-nonce="' . esc_attr(wp_create_nonce('wutm_coupon_email_search')) . '">';
        foreach ($selected as $email) {
            echo '<option value="' . esc_attr(strtolower((string) $email)) . '" selected>' . esc_html((string) $email) . '</option>';
        }
        echo '</select><span class="description">可下拉搜尋已註冊會員，也可直接輸入完整 Email；多筆請按 Enter 加入。支援 *@example.com 網域規則。</span></p>';
    }

    public function coupon_visibility_field($coupon_id, $coupon): void {
        $saved = get_post_meta($coupon_id, '_wutm_coupon_visibility', true);
        $is_new = !$coupon_id || get_post_status($coupon_id) === 'auto-draft';
        $visible = $saved === 'public' || ($saved === '' && !$is_new);
        echo '<div class="options_group"><p class="form-field"><label for="wutm_coupon_public">折價券公開顯示</label>';
        echo '<input type="hidden" name="wutm_coupon_visibility_present" value="1">';
        echo '<input type="checkbox" id="wutm_coupon_public" name="wutm_coupon_public" value="1" ' . checked($visible, true, false) . '>';
        echo '<span class="description"><strong>不公開只會隱藏清單中的折價券。</strong>勾選後，符合條件的會員可在清單看到。取得代碼或連結的顧客仍可依使用限制套用，代碼可能被轉傳。限定對象請設定「允許的電子郵件」。</span></p></div>';
    }

    public function save_allowed_email_selector($coupon_id, $coupon = null): void {
        if (!current_user_can('manage_woocommerce')) return;
        if (isset($_POST['wutm_coupon_visibility_present'])) {
            update_post_meta($coupon_id, '_wutm_coupon_visibility', isset($_POST['wutm_coupon_public']) ? 'public' : 'hidden');
        }
        if (!isset($_POST['wutm_allowed_customer_emails']) && !isset($_POST['wutm_coupon_visibility_present'])) return;
        $values = isset($_POST['wutm_allowed_customer_emails']) ? (array) wp_unslash($_POST['wutm_allowed_customer_emails']) : array();
        $emails = array();
        foreach ($values as $value) {
            $value = strtolower(trim(wc_clean((string) $value)));
            if ($value === '') continue;
            $validation_value = str_replace('*', 'wildcard', $value);
            if (!is_email($validation_value)) continue;
            $emails[] = $value;
        }
        update_post_meta($coupon_id, 'customer_email', array_values(array_unique($emails)));
    }

    public function search_customer_emails(): void {
        check_ajax_referer('wutm_coupon_email_search', 'nonce');
        if (!current_user_can('manage_woocommerce')) wp_send_json_error(array('message' => '權限不足。'), 403);
        $term = sanitize_text_field(wp_unslash($_GET['term'] ?? ''));
        $args = array(
            'number' => 20,
            'orderby' => 'display_name',
            'order' => 'ASC',
            'fields' => array('ID', 'display_name', 'user_email'),
        );
        if ($term !== '') {
            $args['search'] = '*' . $term . '*';
            $args['search_columns'] = array('user_login', 'user_email', 'display_name');
        }
        $results = array();
        foreach (get_users($args) as $user) {
            $email = strtolower(trim((string) $user->user_email));
            if ($email === '') continue;
            $results[] = array(
                'id' => $email,
                'text' => trim((string) $user->display_name) !== '' ? $user->display_name . ' (' . $user->user_email . ')' : $user->user_email,
            );
        }
        wp_send_json(array('results' => $results));
    }

    /** 勾選折價券的允許免運費後，直接將目前可用的運送方式費用歸零。 */
    public function make_coupon_shipping_free(array $rates, array $package): array {
        if (!function_exists('WC') || !WC()->cart || !$this->cart_has_free_shipping_coupon()) return $rates;
        foreach ($rates as $rate) {
            if (function_exists('wutm_fs_zero_rate')) {
                wutm_fs_zero_rate($rate);
                continue;
            }
            if (!is_object($rate)) continue;
            if (method_exists($rate, 'set_cost')) $rate->set_cost(0);
            else $rate->cost = 0;

            $taxes = method_exists($rate, 'get_taxes') ? (array) $rate->get_taxes() : (array) ($rate->taxes ?? array());
            $zero_taxes = array_fill_keys(array_keys($taxes), 0);
            if (method_exists($rate, 'set_taxes')) $rate->set_taxes($zero_taxes);
            else $rate->taxes = $zero_taxes;
        }
        return $rates;
    }

    private function cart_has_free_shipping_coupon(): bool {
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

    public function reset_shipping_rate_cache(): void {
        if (!function_exists('WC') || !WC()->session || !WC()->shipping()) return;
        foreach ((array) WC()->shipping()->get_packages() as $index => $package) {
            WC()->session->set('shipping_for_package_' . $index, null);
        }
    }

    public function coupon_admin_enhancements(): void {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || $screen->post_type !== 'shop_coupon') return;
        ?>
        <script>
        jQuery(function($) {
            $('#pageparentdiv').remove();
            var explanation=$('<p class="description" id="wutm-coupon-discount-help" role="status"></p>');
            $('#coupon_amount').attr('aria-describedby','wutm-coupon-discount-help').after(explanation);
            function explainDiscount(){
                var type=$('#discount_type').val(), amount=parseFloat($('#coupon_amount').val())||0;
                $('label[for="coupon_amount"]').text(type==='percent'?'折抵百分比（%）':type==='fixed_product'?'每件商品折抵金額':'整張購物車折抵金額');
                explanation.text(type==='percent'?'填寫「折掉的百分比」，不是付款成數。例如填 10 = 減少 10%，原價 100 元付 90 元，也就是 9 折；填 20 = 8 折。'+(amount>=0&&amount<=100?'目前設定：減少 '+amount+'%，原價 100 元付 '+(100-amount)+' 元。':'請填 0～100。'):type==='fixed_product'?'填寫每件符合條件商品要扣除的金額。例如填 10，每件商品折抵 10 元。':'填寫整張購物車要扣除的金額。例如填 100，整張訂單折抵 100 元，不是打 1 折。');
            }
            $('#discount_type,#coupon_amount').on('change input',explainDiscount);explainDiscount();
            $('#discount_type option[value="percent"]').text('百分比折扣（輸入折掉的 %）');
            $('#discount_type option[value="fixed_cart"]').text('整張購物車折抵固定金額');
            $('#discount_type option[value="fixed_product"]').text('每件商品折抵固定金額');
            var $nativeEmail = $('#customer_email');
            if ($nativeEmail.length) $nativeEmail.closest('.form-field').hide();

            var $emailSelect = $('#wutm_allowed_customer_emails');
            if ($emailSelect.length && $.fn.selectWoo && !$emailSelect.hasClass('select2-hidden-accessible')) {
                $emailSelect.selectWoo({
                    tags: true,
                    tokenSeparators: [',', ';'],
                    width: '50%',
                    placeholder: $emailSelect.data('placeholder'),
                    minimumInputLength: 0,
                    ajax: {
                        url: ajaxurl,
                        dataType: 'json',
                        delay: 250,
                        data: function(params) {
                            return { action: 'wutm_coupon_email_search', nonce: $emailSelect.data('nonce'), term: params.term || '' };
                        },
                        processResults: function(data) {
                            return data && data.results ? data : { results: [] };
                        },
                        cache: true
                    },
                    createTag: function(params) {
                        var value = $.trim(params.term).toLowerCase();
                        if (!value || value.indexOf('@') < 1) return null;
                        return { id: value, text: value };
                    }
                });
            }

            var freeShipping = document.getElementById('free_shipping');
            if (freeShipping) {
                var row = freeShipping.closest('.form-field');
                var description = row ? row.querySelector('.description') : null;
                if (description) description.textContent = '勾選後，顧客套用此折價券時，目前選擇的運送方式會直接變成免運費，不必另外設定「免運送方式」。';
            }
        });
        </script>
        <?php
    }

    public function coupon_publish_note(): void {
        $post_type = get_post_type();
        if ($post_type !== 'shop_coupon') return;
        echo '<div class="misc-pub-section" style="line-height:1.6"><span class="dashicons dashicons-info-outline" aria-hidden="true" style="color:#2271b1;margin-right:5px"></span><strong>使用狀態說明</strong><br>折價券必須設為「已發佈」才會生效；若設為「草稿」或「私密」，顧客將無法在前台查看或使用。</div>';
    }

    public function coupon_columns(array $columns): array {
        if (empty($this->options['show_share_tools'])) return $columns;
        $columns['wutm_coupon_link'] = '套用連結';
        $columns['wutm_coupon_qr'] = 'QR Code';
        $columns['wutm_coupon_usage'] = '使用統計';
        $columns['wutm_coupon_visibility'] = '前台顯示';
        return $columns;
    }

    public function coupon_column(string $column, $post_id): void {
        if (empty($this->options['show_share_tools'])) return;
        $coupon = new WC_Coupon($post_id);
        if (!$coupon->get_id()) return;
        $url = $this->share_url($coupon);
        if ($column === 'wutm_coupon_visibility') {
            $hidden = get_post_meta($post_id, '_wutm_coupon_visibility', true) === 'hidden';
            echo esc_html($hidden ? '不公開顯示' : ($coupon->get_email_restrictions() ? '公開顯示・限指定 Email' : '公開顯示'));
        }
        if ($column === 'wutm_coupon_link') echo '<input type="text" readonly value="' . esc_attr($url) . '" style="width:100%;font-size:11px" onclick="this.select()">';
        if ($column === 'wutm_coupon_qr') {
            $qr = 'https://api.qrserver.com/v1/create-qr-code/?size=160x160&data=' . rawurlencode($url);
            echo '<a href="' . esc_url($qr) . '" target="_blank" rel="noopener"><img loading="lazy" referrerpolicy="no-referrer" src="' . esc_url($qr) . '" width="44" height="44" alt="QR Code"></a>';
        }
        if ($column === 'wutm_coupon_usage') {
            $used = absint($coupon->get_usage_count());
            $limit = absint($coupon->get_usage_limit());
            echo $limit ? '<strong>' . esc_html($used . '／' . $limit) . '</strong>（' . esc_html((string) round(($used / $limit) * 100, 1)) . '%）' : '已用 <strong>' . esc_html((string) $used) . '</strong> 次（無上限）';
        }
    }

    public function endpoint(): void {
        add_rewrite_endpoint(self::ENDPOINT, EP_ROOT | EP_PAGES);
    }

    public function maybe_flush_rules(): void {
        if (get_option('wutm_coupon_optimizer_rules_version') === self::RULES_VERSION) return;
        flush_rewrite_rules(false);
        update_option('wutm_coupon_optimizer_rules_version', self::RULES_VERSION, false);
    }

    public function query_vars(array $vars): array {
        $vars[] = self::ENDPOINT;
        return $vars;
    }

    public function account_menu(array $items): array {
        if (empty($this->options['show_account'])) return $items;
        $new = array();
        foreach ($items as $key => $label) {
            $new[$key] = $label;
            if ($key === 'orders') $new[self::ENDPOINT] = '我的折價券';
        }
        if (!isset($new[self::ENDPOINT])) $new[self::ENDPOINT] = '我的折價券';
        return $new;
    }

    private function coupon_conditions(WC_Coupon $coupon): array {
        $minimum = (float) $coupon->get_minimum_amount();
        $expiry = $coupon->get_date_expires();
        $conditions = [
            $minimum > 0 ? '最低消費：' . wutm_offer_plain(wc_price($minimum)) : '無最低消費門檻',
            $expiry ? '有效期限：' . $expiry->date_i18n('Y-m-d') : '無使用期限',
        ];
        if ((float) $coupon->get_maximum_amount() > 0) {
            $conditions[] = '最高消費：' . wutm_offer_plain(wc_price($coupon->get_maximum_amount()));
        }
        if ($coupon->get_product_ids() || $coupon->get_product_categories()) $conditions[] = '限指定商品或分類';
        if ($coupon->get_excluded_product_ids() || $coupon->get_excluded_product_categories()) $conditions[] = '部分商品或分類不適用';
        if ($coupon->get_exclude_sale_items()) $conditions[] = '特價商品不適用';
        if ($coupon->get_individual_use()) $conditions[] = '不可與其他折價券併用';
        $per_member = (int) $coupon->get_usage_limit_per_user();
        if ($per_member > 0) $conditions[] = sprintf('每位會員限用 %d 次', $per_member);
        if ($coupon->get_usage_limit() > 0) $conditions[] = sprintf('活動限用 %d 次', $coupon->get_usage_limit());
        return $conditions;
    }

    private function coupon_card(WC_Coupon $coupon, string $state, string $destination): string {
        $code = $coupon->get_code();
        $applied = WC()->cart && WC()->cart->has_discount($code);
        $labels = ['available' => '現在可用', 'pending' => '待符合條件', 'ended' => '已使用或已過期'];
        $html = '<article class="wutm-coupon-card' . ($applied ? ' is-applied' : '') . '"><span class="wutm-offer-pill' . ($state === 'available' ? '' : ' is-muted') . '">' . esc_html($applied ? '已套用' : $labels[$state]) . '</span>';
        $html .= '<strong>' . esc_html($code) . '</strong><p>' . wp_kses_post($this->discount_text($coupon)) . '</p><ul class="wutm-offer-conditions">';
        foreach ($this->coupon_conditions($coupon) as $line) $html .= '<li>' . esc_html($line) . '</li>';
        $html .= '</ul>';
        if ($coupon->get_description()) $html .= '<p class="wutm-offer-muted">' . esc_html($coupon->get_description()) . '</p>';
        if (!$applied && $state === 'available') {
            $html .= '<a class="wutm-offer-button wutm-coupon-apply" aria-label="' . esc_attr('套用折價券 ' . $code) . '" href="' . esc_url($this->share_url($coupon, $destination)) . '">套用折價券</a>';
        }
        return $html . '</article>';
    }

    public function block_offers(array $panels, string $view): array {
        if (empty($this->options[$view === 'checkout' ? 'show_checkout' : 'show_cart'])) return $panels;
        if (!WC()->cart || WC()->cart->is_empty()) return $panels;
        if (!is_user_logged_in()) {
            if (!empty($this->options['show_guest_notice'])) $panels[] = ['title' => '折價券', 'text' => $this->options['guest_notice'], 'url' => wc_get_page_permalink('myaccount'), 'action' => '前往登入／註冊'];
            return $panels;
        }
        $cards = [];
        foreach ($this->available_coupons(true) as $coupon) {
            $cards[] = [
                'code' => $coupon->get_code(),
                'applied' => WC()->cart->has_discount($coupon->get_code()),
                'benefit' => wutm_offer_plain($this->discount_text($coupon)),
                'details' => implode(' · ', $this->coupon_conditions($coupon)),
            ];
        }
        if ($cards) $panels[] = ['title' => '可用折價券', 'text' => '依目前購物車篩選，套用結果以結帳驗證為準。', 'coupons' => $cards];
        return $panels;
    }

    public function account_page(): void {
        if (empty($this->options['show_account']) || !is_user_logged_in()) return;
        $cart_has_items = WC()->cart && !WC()->cart->is_empty();
        $groups = $this->coupon_groups($cart_has_items, true);
        $labels = ['available' => '現在可用', 'pending' => '尚未符合條件', 'ended' => '已使用或已過期'];
        echo '<section class="wutm-offer-surface wutm-account-coupons"><h2>我的折價券</h2>';
        if (!array_filter($groups)) {
            echo '<p class="wutm-offer-empty">目前沒有可查看的折價券。</p></section>';
            return;
        }
        echo '<p class="wutm-offer-muted">' . ($cart_has_items ? '優惠依目前購物車與商品條件判定。' : '購物車尚無商品，選購後即可確認適用的折價券。') . '</p>';
        $remaining = (int) $this->options['max_coupons'];
        foreach ($groups as $state => $coupons) {
            if (!$remaining) break;
            if (!$coupons) continue;
            $coupons = array_slice($coupons, 0, $remaining);
            $remaining -= count($coupons);
            echo '<section class="wutm-coupon-group"><h3>' . esc_html($state === 'pending' && !$cart_has_items ? '等待購物車確認' : $labels[$state]) . '</h3><div class="wutm-coupon-grid">';
            foreach ($coupons as $coupon) echo $this->coupon_card($coupon, $state, wc_get_cart_url());
            echo '</div></section>';
        }
        echo '</section>';
    }

    public function styles(): void {
        if ((is_cart() && !empty($this->options['show_cart']))
            || (is_checkout() && !empty($this->options['show_checkout']))
            || (is_account_page() && is_wc_endpoint_url(self::ENDPOINT) && !empty($this->options['show_account']))) {
            wutm_offer_styles();
        }
    }
}

new WUTM_Coupon_Optimizer();
