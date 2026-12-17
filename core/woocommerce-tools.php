<?php
/**
 * Module: woocommerce-optimizer
 * Loaded only when enabled in WU Toolbox Modular.
 */

/**
 * WooCommerce 優化器模組
 * 功能:清理和優化 WooCommerce 設定
 * 版本:4.3 - 新增電子發票功能
 */

if (!defined('ABSPATH')) exit;

class WU_WooCommerce_Optimizer {

    private $mode;
    private static $taiwan_address_registered = false;
    public function __construct($mode = 'visibility') {
        if ($mode === true) $mode = 'commerce';
        if ($mode === false) $mode = 'visibility';
        $this->mode = in_array($mode, array('visibility', 'commerce', 'shipping'), true) ? $mode : 'visibility';
        if (!class_exists('WooCommerce')) {
            return;
        }

        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'admin_init'));
        if ($this->mode === 'visibility') {
        add_action('admin_footer', array($this, 'marketing_link'));
        add_action('admin_head', array($this, 'admin_visibility_styles'));
        add_action('admin_menu', array($this, 'rename_woocommerce_menu'), 999);
        add_filter('admin_footer_text', array($this, 'footer_text'), PHP_INT_MAX);
        add_filter('woocommerce_settings_tabs_array', array($this, 'hide_settings_tabs'), PHP_INT_MAX);
        add_action('admin_enqueue_scripts', array($this, 'product_visibility_assets'));
        }
        $this->load_optimizations();
    }


    private function admin_visibility_options() {
        return array(
            'wu_woo_hide_home' => '隱藏 WC 首頁',
            'wu_woo_hide_extensions' => '隱藏擴充功能',
            'wu_woo_hide_status' => '隱藏狀態',
            'wu_woo_hide_pos' => '隱藏銷售時點情報系統',
            'wu_woo_hide_advanced' => '隱藏進階',
            'wu_woo_hide_marketing' => '隱藏行銷概觀',
            'wu_woo_hide_integration' => '隱藏整合',
            'wu_woo_hide_embedded_primary' => '隱藏 WooCommerce 嵌入式推廣區塊',
            'wu_woo_hide_more_payments' => '隱藏更多付款選項',
            'wu_woo_hide_official_payments' => '隱藏官方付款推薦（不會停用已啟用金流）',
            'wu_woo_hide_payments_menu' => '隱藏主選單付款',
            'wu_woo_hide_reports' => '隱藏報表',
            'wu_woo_hide_sales_channel_filter' => '隱藏銷售通路篩選',
            'wu_woo_hide_product_advanced' => '隱藏商品編輯：進階',
            'wu_woo_hide_product_grouped' => '隱藏商品類型：組合商品（現有組合商品保留原類型）',
            'wu_woo_hide_product_shipping' => '隱藏商品編輯：運送方式',
            'wu_woo_hide_product_linked' => '隱藏商品編輯：連結商品',
            'wu_woo_hide_quick_weight' => '隱藏快速編輯：重量',
            'wu_woo_hide_quick_dimensions' => '隱藏快速編輯：長寬高',
            'wu_woo_hide_quick_shipping_class' => '隱藏快速編輯：運送類別',
            'wu_woo_hide_quick_featured' => '隱藏快速編輯：精選內容',
            'wu_woo_hide_product_reviews' => '隱藏商品評價選單',
            'wu_woo_hide_product_import' => '隱藏商品匯入入口',
            'wu_woo_hide_product_export' => '隱藏商品匯出入口',
            'wu_woo_custom_footer' => '頁尾顯示 Woocommerce X Wumetax（預設開啟）'
        );
    }

    public function visibility_field($args) {
        $option = $args['option'];
        echo '<input type="hidden" name="' . esc_attr($option) . '" value="0">';
        echo '<label><input type="checkbox" name="' . esc_attr($option) . '" value="1" ' . checked(1, get_option($option, $option === 'wu_woo_custom_footer'), false) . '> ' . esc_html($args['label']) . '</label>';
    }

    // CSS-only: leave menu registrations intact for WordPress page access checks.
    public function visibility_css() {
        $rules = array(
            'wu_woo_hide_home' => '#adminmenu .wp-submenu li:has(>a[href="admin.php?page=wc-admin"]),#adminmenu .wp-submenu li:has(>a[href="admin.php?page=wc-admin&path=%2F"])',
            'wu_woo_hide_extensions' => '#adminmenu .wp-submenu li:has(>a[href*="path=%2Fextensions"]),#adminmenu .wp-submenu li:has(>a[href*="path=/extensions"]),#adminmenu .wp-submenu li:has(>a[href="admin.php?page=wc-addons"])',
            'wu_woo_hide_status' => '#adminmenu .wp-submenu li:has(>a[href="admin.php?page=wc-status"])',
            'wu_woo_hide_reports' => '#adminmenu .wp-submenu li:has(>a[href="admin.php?page=wc-reports"])',
            'wu_woo_hide_marketing' => '#adminmenu .wp-submenu li:has(>a[href*="path=%2Fmarketing"]),#adminmenu .wp-submenu li:has(>a[href*="path=/marketing"])',
            'wu_woo_hide_payments_menu' => '#adminmenu>li:has(>a[href*="page=wc-admin&task=payments"]),#adminmenu>li:has(>a[href*="page=wc-admin&task=woocommerce-payments"]),#adminmenu>li:has(>a[href*="page=wc-settings&tab=checkout"]),#adminmenu>li:has(>a[href="admin.php?page=wc-admin&path=%2Fpayments"])'
        );
        $css = '';
        foreach (array('reviews'=>'product-reviews','import'=>'product_importer','export'=>'product_exporter') as $key=>$slug) {
            if (get_option('wu_woo_hide_product_'.$key,false)) $css .= '#adminmenu .wp-submenu li:has(>a[href*="page='.$slug.'"]){display:none!important;}';
        }
        $screen=get_current_screen();
        if ($screen && ($screen->id??'')==='edit-product') {
            foreach (array('weight'=>'label:has(input[name="_weight"])','dimensions'=>'.dimensions','shipping_class'=>'label:has(select[name="_shipping_class"])','featured'=>'label:has(input[name="_featured"])') as $key=>$selector) {
                if(get_option('wu_woo_hide_quick_'.$key,false))$css.='#the-list .inline-edit-row '.$selector.'{display:none!important;}';
            }
            if(get_option('wu_woo_hide_product_import',false))$css.='a.page-title-action[href*="page=product_importer"]{display:none!important;}';
            if(get_option('wu_woo_hide_product_export',false))$css.='a.page-title-action[href*="page=product_exporter"]{display:none!important;}';
        }
        foreach ($rules as $option => $selector) {
            if (get_option($option, false)) $css .= $selector . '{display:none!important;}';
        }
        if ($this->is_wc_screen()) {
            if (get_option('wu_woo_hide_embedded_primary', false)) $css .= '.woocommerce-embedded-layout__primary{display:none!important;}';
            if (get_option('wu_woo_hide_more_payments', false)) $css .= '.more-payment-options{display:none!important;}';
            if (get_option('wu_woo_hide_official_payments', false)) $css .= '.settings-payment-gateways__list .sortable-item:has([id^="_wc_pes_"]){display:none!important;}';
            if (get_option('wu_woo_hide_sales_channel_filter', false)) $css .= 'select[name="sales_channel"],select#filter-by-created-via,select[name="created_via"],.woocommerce-orders-filter [data-filter="sales_channel"],.woocommerce-orders-filter .woocommerce-select-control:has(option[value="sales_channel"]){display:none!important;}';
        }
        if ($this->is_product_editor()) {
            foreach (array('advanced' => 'advanced_product_data', 'shipping' => 'shipping_product_data', 'linked' => 'linked_product_data') as $key => $panel) {
                if (get_option('wu_woo_hide_product_' . $key, false)) $css .= '#woocommerce-product-data .product_data_tabs li:has(a[href="#' . $panel . '"]),#woocommerce-product-data #' . $panel . '{display:none!important;}';
            }
            if (get_option('wu_woo_hide_product_grouped', false)) $css .= '#product-type option[value="grouped"]:not(:checked){display:none;}';
        }
        return $css;
    }

    private function is_product_editor() {
        $screen = get_current_screen();
        return $screen && ($screen->post_type ?? '') === 'product' && ($screen->base ?? '') === 'post';
    }

    public function product_visibility_assets() {
        if (!$this->is_product_editor()) return;
        $active = false;
        foreach (array('advanced', 'grouped', 'shipping', 'linked') as $key) if (get_option('wu_woo_hide_product_' . $key, false)) $active = true;
        if ($active) wp_enqueue_script('wutm-wc-product-visibility', WUTM_URL . 'assets/js/wc-product-visibility.js', array('jquery'), WUTM_VERSION, true);
    }

    public function admin_visibility_styles() {
        $css = $this->visibility_css();
        if ($this->is_wc_screen()) $css .= '.wc-settings-marketplace-link{display:none!important;}';
        if ($css !== '') echo '<style id="wutm-wc-visibility">' . $css . '</style>';
    }

    public function rename_woocommerce_menu() {
        global $menu;
        foreach ($menu as &$item) {
            if (!isset($item[0], $item[2])) continue;
            if ($item[2] === 'woocommerce' || $item[2] === 'wc-admin' || wp_strip_all_tags($item[0]) === 'WooCommerce') {
                // Keep the original slug intact: WooCommerce uses it as the
                // key for all child menus. Only change the visible label.
                $item[0] = '電商系統';
            }
        }
        unset($item);
    }

    private function is_wc_screen() {
        $screen = get_current_screen();
        if (!$screen) return false;
        return strpos($screen->id, 'woocommerce') !== false ||
            strpos($screen->id, 'wc-') !== false ||
            in_array($screen->post_type ?? '', array('product', 'shop_order', 'shop_coupon'), true);
    }

    public function footer_text($text) {
        return $this->is_wc_screen() && get_option('wu_woo_custom_footer', true)
            ? 'Woocommerce X Wumetax' : $text;
    }

    public function hide_settings_tabs($tabs) {
        if (get_option('wu_woo_hide_pos', false)) {
            unset($tabs['point-of-sale']);
        }
        if (get_option('wu_woo_hide_advanced', false)) {
            unset($tabs['advanced']);
        }
        if (get_option('wu_woo_hide_integration', false)) unset($tabs['integration']);
        return $tabs;
    }


    public function marketing_link() {
        if (!get_option('wu_woo_hide_marketing', false) && !get_option('wu_woo_hide_home', false)) return;
        ?>
        <script>
        (function(){
            var coupon = <?php echo wp_json_encode(admin_url('edit.php?post_type=shop_coupon')); ?>;
            var orders = <?php echo wp_json_encode(admin_url('admin.php?page=wc-orders')); ?>;
            document.querySelectorAll('#adminmenu > li > a').forEach(function(link){
                var url = new URL(link.href, location.href);
                var label = (link.textContent || '').replace(/\s+/g, ' ').trim();
                var isMarketing = url.searchParams.get('page') === 'wc-admin' && url.searchParams.get('path') === '/marketing';
                if (!isMarketing && (label === '行銷' || label === 'Marketing')) isMarketing = true;
                if (<?php echo get_option('wu_woo_hide_marketing', false) ? 'true' : 'false'; ?> && isMarketing) {
                    link.href = coupon;
                    link.addEventListener('click', function(event){
                        event.preventDefault();
                        event.stopImmediatePropagation();
                        window.location.assign(coupon);
                    }, true);
                }
                if (<?php echo get_option('wu_woo_hide_home', false) ? 'true' : 'false'; ?> && (url.searchParams.get('page') === 'wc-admin' || url.searchParams.get('page') === 'woocommerce')) {
                    link.href = orders;
                }
            });
        })();
        </script>
        <?php
    }

    private function page_slug() {
        if ($this->mode === 'shipping') return 'wu-shipping-optimization-tools';
        return $this->mode === 'commerce' ? 'wu-wc-optimization-tools' : 'wu-woocommerce-optimizer';
    }
    private function page_title() {
        if ($this->mode === 'shipping') return '運送優化功能';
        return $this->mode === 'commerce' ? 'WC 優化工具' : '隱藏WC工具';
    }
    private function settings_group() {
        if ($this->mode === 'shipping') return 'wu_shipping_optimization_settings';
        return $this->mode === 'commerce' ? 'wu_wc_optimization_settings' : 'wu_woocommerce_settings';
    }
    private function fields() {
        if ($this->mode === 'shipping') return array(
            'wu_woo_enable_island_shipping' => array('啟用台灣離島運送', 'enable_island_shipping_callback'),
            'wu_woo_enable_711_shipping' => array('7-11 超商物流', 'enable_711_shipping_callback')
        );
        return $this->mode === 'commerce' ? array(
            'wu_woo_taiwan_address' => array('台灣地址選單優化', 'taiwan_address_callback'),
            'wu_woo_enable_order_comments' => array('啟用訂單備註欄位', 'enable_order_comments_callback'),
            'wu_woo_enable_einvoice' => array('發票資訊與管理', 'enable_einvoice_callback'),
            'wutm_wc_onepage_checkout' => array('啟用一頁式結帳', 'onepage_checkout_callback'),
            'wutm_wc_attr_enter_add' => array('按 Enter 新增屬性數值', 'attribute_enter_add_callback'),
            'wutm_wc_variation_tags' => array('按鈕標籤顯示可變屬性', 'variation_tags_callback'),
            'wutm_wc_virtual_order_autocomplete' => array('虛擬商品自動完成訂單', 'virtual_order_autocomplete_callback'),
            'wu_woo_enable_island_shipping' => array('台灣離島配送', 'enable_island_shipping_callback'),
            'wu_woo_enable_711_shipping' => array('7-11 超商取貨', 'enable_711_shipping_callback')
        ) : array(
            'wu_woo_disable_notifications' => array('停用 WooCommerce 通知欄', 'disable_notifications_callback')
        );
    }
    public function add_admin_menu() {
        add_submenu_page('wu-toolbox-modular', $this->page_title(), $this->page_title(), 'manage_options', $this->page_slug(), array($this, 'admin_page'));
    }
    public function admin_init() {
        $group = $this->settings_group();
        add_settings_section($group, $this->page_title(), array($this, 'settings_section_callback'), $group);
        if ($this->mode === 'commerce') {
            add_settings_section($group . '_shipping', '運送與取貨', array($this, 'shipping_section_callback'), $group);
        }
        foreach ($this->fields() as $option => $field) {
            $section = $this->mode === 'commerce' && in_array($option, array('wu_woo_enable_island_shipping', 'wu_woo_enable_711_shipping'), true) ? $group . '_shipping' : $group;
            add_settings_field($option, $field[0], array($this, $field[1]), $group, $section);
        }
        if ($this->mode === 'visibility') {
            foreach ($this->admin_visibility_options() as $option => $label) {
                add_settings_field($option, $label, array($this, 'visibility_field'), $group, $group, array('option'=>$option,'label'=>$label));
            }
        }
    }

    public function settings_section_callback() {
        if ($this->mode === 'commerce') { echo '<p>選擇需要啟用的結帳與商品管理功能。發票資訊僅收集並顯示訂單資料，不會自動開立發票或串接發票服務。</p>'; return; }
        if ($this->mode === 'shipping') { echo '<p>集中管理台灣離島配送與 7-11 超商物流。7-11 支援買家手動填寫或綠界電子地圖選店，並將完整門市資訊保存至訂單。</p>'; return; }
        echo '<p>配置 WooCommerce 後台顯示。隱藏選項僅整理選單、設定分頁與商品編輯介面，不刪除欄位、不改變商品類型或權限，不停用運送、庫存、關聯商品及前台結帳。商品編輯隱藏項目預設關閉；取消勾選並儲存即可恢復。已是組合商品的商品仍保留目前類型，避免儲存時誤變更。</p>';
    }

    public function shipping_section_callback() {
        echo '<p>依需求啟用離島配送或 7-11 取貨；運費、免運門檻及選店方式仍在各 WooCommerce 運送區域設定。原有運送設定會保留。</p>';
    }

    public function disable_notifications_callback() {
        $value = get_option('wu_woo_disable_notifications', false);
        echo '<input type="checkbox" id="wu_woo_disable_notifications" name="wu_woo_disable_notifications" value="1" ' . checked(1, $value, false) . ' />';
        echo '<label for="wu_woo_disable_notifications">停用 WooCommerce 通知欄</label>';
        echo '<p class="description">隱藏 WooCommerce 管理介面通知標題欄。</p>';
    }

    public function taiwan_address_callback() {
        $value = get_option('wu_woo_taiwan_address', false);
        echo '<input type="checkbox" id="wu_woo_taiwan_address" name="wu_woo_taiwan_address" value="1" ' . checked(1, $value, false) . ' />';
        echo '<label for="wu_woo_taiwan_address">啟用台灣地址下拉選單</label>';
        echo '<p class="description">縣市/鄉鎮市區/郵遞區號自動關聯。</p>';
        echo '<div style="margin-top:10px;padding:12px 14px;background:#f6f7f7;border-left:4px solid #2271b1"><strong>啟用後的結帳欄位調整：</strong><ul style="margin:8px 0 0 18px;list-style:disc"><li>帳單姓名改為單一姓名欄位，隱藏姓氏欄位</li><li>隱藏帳單公司與地址第二行；國家固定顯示台灣</li><li>隱藏收件姓氏、公司與地址第二行；國家固定顯示台灣</li><li>縣市、鄉鎮市區改為連動下拉選單並自動填入郵遞區號</li><li>勾選不同收件地址後，隱藏帳單地址並取消其必填；姓名、電話與電子郵件仍保留</li></ul></div>';
    }

    public function enable_island_shipping_callback() {
        $value = get_option('wu_woo_enable_island_shipping', false);
        echo '<input type="checkbox" id="wu_woo_enable_island_shipping" name="wu_woo_enable_island_shipping" value="1" ' . checked(1, $value, false) . ' />';
        echo '<label for="wu_woo_enable_island_shipping">啟用台灣離島運送選項</label>';
        echo '<p class="description"><strong>重要:</strong>啟用後,結帳頁面會顯示「台灣本島」或「台灣離島」選項。請確保已在 WooCommerce 運送區域設定離島運費。</p>';
    }

    public function enable_711_shipping_callback() {
        $value = get_option('wu_woo_enable_711_shipping', false);
        echo '<input type="checkbox" id="wu_woo_enable_711_shipping" name="wu_woo_enable_711_shipping" value="1" ' . checked(1, $value, false) . ' />';
        echo '<label for="wu_woo_enable_711_shipping"><strong>啟用 7-11 超商物流運送方式</strong></label>';
        echo '<p class="description">啟用並儲存後，請到 WooCommerce「運送區域」加入或編輯 7-11 超商取貨。</p>';
        echo '<div class="wutm-shipping-guide">';
        echo '<h3>可用功能</h3><ul><li>每個運送區域可分別設定顯示名稱、運費及免運門檻。</li><li>可選擇買家手動填寫門市，或串接綠界 7-11 電子地圖。</li><li>結帳會收集門市店號、門市名稱與完整地址。</li><li>感謝頁、訂單編輯與訂單列表會清楚標示 7-11 取貨門市。</li></ul>';
        echo '<p><a class="button" href="' . esc_url(admin_url('admin.php?page=wc-settings&tab=shipping')) . '">前往設定運送區域</a></p>';
        echo '</div>';
    }

    public function enable_order_comments_callback() {
        $value = get_option('wu_woo_enable_order_comments', false);
        echo '<input type="checkbox" id="wu_woo_enable_order_comments" name="wu_woo_enable_order_comments" value="1" ' . checked(1, $value, false) . ' />';
        echo '<label for="wu_woo_enable_order_comments">顯示訂單備註欄位</label>';
        echo '<p class="description">啟用後,結帳頁面會顯示「訂單備註」欄位供顧客填寫。</p>';
    }

    public function enable_einvoice_callback() {
        echo '<h4>結帳發票資訊</h4>';
        $value = get_option('wu_woo_enable_einvoice', false);
        echo '<input type="checkbox" id="wu_woo_enable_einvoice" name="wu_woo_enable_einvoice" value="1" ' . checked(1, $value, false) . ' />';
        echo '<label for="wu_woo_enable_einvoice">啟用發票資訊功能</label>';
        echo '<p class="description"><strong>僅顯示資訊，無任何發票服務串接。</strong> 啟用後只會在結帳頁收集個人、公司或捐贈資訊並儲存於訂單，不會自動開立、上傳或作廢電子發票。</p>';
        do_action('wutm_wc_invoice_settings');
    }

    private function commerce_checkbox($option, $label, $description, $default = false) {
        $value = (bool) get_option($option, $default);
        echo '<label><input type="checkbox" name="' . esc_attr($option) . '" value="1" ' . checked(true, $value, false) . '> ' . esc_html($label) . '</label>';
        echo '<p class="description">' . esc_html($description) . '</p>';
    }

    public function onepage_checkout_callback() {
        $this->commerce_checkbox('wutm_wc_onepage_checkout', '啟用一頁式結帳', '購物車頁自動導向結帳頁，並在結帳頁上方顯示可調整數量的購物車內容。');
    }

    public function attribute_enter_add_callback() {
        $this->commerce_checkbox('wutm_wc_attr_enter_add', '啟用 Enter 快速新增', '在商品編輯頁的自訂屬性數值欄按 Enter，自動補上分隔符號。', true);
    }

    public function variation_tags_callback() {
        $this->commerce_checkbox('wutm_wc_variation_tags', '啟用按鈕標籤規格', '將商品頁的顏色、尺寸等可變商品下拉選單顯示為按鈕標籤。', true);
    }

    public function virtual_order_autocomplete_callback() {
        $this->commerce_checkbox('wutm_wc_virtual_order_autocomplete', '啟用虛擬商品自動完成', '訂單內全部都是虛擬商品時，付款成功後自動轉為已完成。');
    }

    private function load_optimizations() {
        if ($this->mode === 'visibility') {
        if (get_option('wu_woo_disable_notifications')) {
            add_action('admin_init', array($this, 'disable_notifications'));
        }

        return;
        }
        if (($this->mode === 'commerce' && (get_option('wu_woo_taiwan_address') || get_option('wu_woo_enable_island_shipping'))) || ($this->mode === 'shipping' && get_option('wu_woo_enable_island_shipping'))) {
            add_action('init', array($this, 'register_taiwan_address'));
            add_filter('woocommerce_checkout_posted_data', array($this, 'preserve_saved_billing_fields'), 5);
        }

        if (in_array($this->mode, array('commerce', 'shipping'), true) && get_option('wu_woo_enable_711_shipping')) {
            add_action('init', array($this, 'register_711_shipping'));
        }

        if ($this->mode === 'commerce' && get_option('wu_woo_enable_einvoice')) {
            add_action('init', array($this, 'register_einvoice'));
        }

        // 訂單備註欄位控制
        if ($this->mode === 'commerce' && !get_option('wu_woo_enable_order_comments', false)) {
            add_filter('woocommerce_enable_order_notes_field', '__return_false');
        }

        // 載入錯誤訊息樣式
        if ($this->mode === 'commerce' || $this->mode === 'shipping') add_action('wp_enqueue_scripts', array($this, 'enqueue_error_message_styles'), 999);

        // 修改「商品明細」標題
        if ($this->mode === 'commerce') add_filter('gettext', array($this, 'change_order_review_heading'), 20, 3);
    }

    public function change_order_review_heading($translated_text, $text, $domain) {
        if ($domain === 'woocommerce' && $text === 'Your order') {
            return '商品明細';
        }
        return $translated_text;
    }

    public function disable_notifications() {
        add_action('admin_head', function() {
            echo '<style>.woocommerce-layout__header,.woocommerce-admin-notices,.wc-admin-notice,#woocommerce-admin-notices{display:none!important}</style>';
        });
    }

    /**
     * 註冊電子發票功能
     */
    public function register_einvoice() {
        add_action('woocommerce_after_order_notes', array($this, 'add_einvoice_fields'));
        add_action('wp_footer', array($this, 'add_einvoice_script'));
        add_action('woocommerce_checkout_process', array($this, 'validate_einvoice_fields'));
        add_action('woocommerce_checkout_create_order', array($this, 'save_einvoice_fields'));
        add_action('woocommerce_admin_order_data_after_billing_address', array($this, 'display_einvoice_in_admin'));

        // AJAX 查詢公司名稱
        add_action('wp_ajax_get_company_name', array($this, 'ajax_get_company_name'));
        add_action('wp_ajax_nopriv_get_company_name', array($this, 'ajax_get_company_name'));
    }

    /**
     * 添加電子發票欄位到結帳頁面
     */
    public function add_einvoice_fields($checkout) {
        echo '<div id="einvoice_fields" style="margin-top:20px;padding:20px;background:#f8f8f8;border:1px solid #ddd;border-radius:4px;">';
        echo '<h3 style="margin-top:0;">電子發票資訊</h3>';

        woocommerce_form_field('einvoice_type', array(
            'type' => 'select',
            'label' => '發票類型',
            'required' => true,
            'class' => array('form-row-wide'),
            'options' => array(
                '' => '請選擇發票類型',
                'personal' => '個人',
                'company' => '公司',
                'donate' => '捐贈'
            )
        ), $checkout->get_value('einvoice_type'));

        // 個人發票欄位
        echo '<div id="einvoice_personal" style="display:none;">';
        woocommerce_form_field('einvoice_carrier_type', array(
            'type' => 'select',
            'label' => '載具類型',
            'required' => false,
            'class' => array('form-row-wide'),
            'options' => array(
                'mobile' => '手機載具',
                'paper' => '紙本發票'
            )
        ), $checkout->get_value('einvoice_carrier_type'));

        woocommerce_form_field('einvoice_mobile_carrier', array(
            'type' => 'text',
            'label' => '手機載具',
            'required' => false,
            'placeholder' => '請輸入手機載具條碼 (例如:/ABCD123)',
            'class' => array('form-row-wide'),
            'custom_attributes' => array('pattern' => '^/[A-Z0-9.+-]{7}$')
        ), $checkout->get_value('einvoice_mobile_carrier'));
        echo '</div>';

        // 公司發票欄位
        echo '<div id="einvoice_company" style="display:none;">';
        woocommerce_form_field('einvoice_tax_id', array(
            'type' => 'text',
            'label' => '統一編號',
            'required' => false,
            'placeholder' => '請輸入8位數統一編號',
            'class' => array('form-row-wide'),
            'custom_attributes' => array('pattern' => '[0-9]{8}', 'maxlength' => '8')
        ), $checkout->get_value('einvoice_tax_id'));

        woocommerce_form_field('einvoice_company_name', array(
            'type' => 'text',
            'label' => '公司名稱',
            'required' => false,
            'placeholder' => '請輸入公司名稱',
            'class' => array('form-row-wide')
        ), $checkout->get_value('einvoice_company_name'));

        echo '<p class="description" style="color:#c62828;background:#ffebee;padding:8px;border-radius:4px;font-size:12px;margin-top:-10px;">輸入統一編號後將自動查詢公司名稱</p>';
        echo '</div>';

        // 捐贈發票欄位
        echo '<div id="einvoice_donate" style="display:none;">';
        woocommerce_form_field('einvoice_donate_code', array(
            'type' => 'text',
            'label' => '捐贈碼',
            'required' => false,
            'placeholder' => '請輸入3-7位數捐贈碼',
            'class' => array('form-row-wide'),
            'custom_attributes' => array('pattern' => '[0-9]{3,7}')
        ), $checkout->get_value('einvoice_donate_code'));
        echo '</div>';

        echo '</div>';
    }

    /**
     * JavaScript 控制電子發票欄位顯示/隱藏
     */
    public function add_einvoice_script() {
        if (!is_checkout()) return;
        ?>
        <script>
        jQuery(function($){
            function toggleEinvoiceFields(){
                let type = $('#einvoice_type').val();
                $('#einvoice_personal, #einvoice_company, #einvoice_donate').hide();

                if(type === 'personal'){
                    $('#einvoice_personal').slideDown();
                    toggleCarrierFields();
                } else if(type === 'company'){
                    $('#einvoice_company').slideDown();
                } else if(type === 'donate'){
                    $('#einvoice_donate').slideDown();
                }
            }

            function toggleCarrierFields(){
                let carrierType = $('#einvoice_carrier_type').val();
                if(carrierType === 'mobile'){
                    $('#einvoice_mobile_carrier_field').slideDown();
                } else {
                    $('#einvoice_mobile_carrier_field').slideUp();
                }
            }

            // 監聽發票類型變更
            $(document).on('change', '#einvoice_type', toggleEinvoiceFields);

            // 監聽載具類型變更
            $(document).on('change', '#einvoice_carrier_type', toggleCarrierFields);

            // 監聽統一編號變更 - 自動查詢公司名稱
            var taxIdTimer;
            $(document).on('input', '#einvoice_tax_id', function(){
                clearTimeout(taxIdTimer);
                let taxId = $(this).val().trim();
                if(taxId.length === 8){
                    taxIdTimer = setTimeout(function(){
                        $.post('<?php echo admin_url('admin-ajax.php'); ?>', {
                            action: 'get_company_name',
                            tax_id: taxId
                        }, function(response){
                            if(response.success && response.data.company_name){
                                $('#einvoice_company_name').val(response.data.company_name);
                            }
                        });
                    }, 500);
                }
            });

            $(document.body).on('updated_checkout', toggleEinvoiceFields);
            toggleEinvoiceFields();
        });
        </script>
        <?php
    }

    /**
     * 驗證電子發票欄位
     */
    public function validate_einvoice_fields() {
        if (empty($_POST['einvoice_type'])) {
            wc_add_notice('請選擇發票類型', 'error');
            return;
        }

        $type = sanitize_text_field($_POST['einvoice_type']);

        if ($type === 'personal') {
            $carrier_type = isset($_POST['einvoice_carrier_type']) ? sanitize_text_field($_POST['einvoice_carrier_type']) : '';
            if ($carrier_type === 'mobile') {
                if (empty($_POST['einvoice_mobile_carrier'])) {
                    wc_add_notice('請輸入手機載具', 'error');
                } else {
                    $carrier = sanitize_text_field($_POST['einvoice_mobile_carrier']);
                    if (!preg_match('/^\/[A-Z0-9.+-]{7}$/', $carrier)) {
                        wc_add_notice('手機載具格式不正確 (例如:/ABCD123)', 'error');
                    }
                }
            }
        } elseif ($type === 'company') {
            if (empty($_POST['einvoice_tax_id'])) {
                wc_add_notice('請輸入統一編號', 'error');
            } else {
                $tax_id = sanitize_text_field($_POST['einvoice_tax_id']);
                if (!preg_match('/^[0-9]{8}$/', $tax_id)) {
                    wc_add_notice('統一編號格式不正確 (需8位數字)', 'error');
                }
            }
            if (empty($_POST['einvoice_company_name'])) {
                wc_add_notice('請輸入公司名稱', 'error');
            }
        } elseif ($type === 'donate') {
            if (empty($_POST['einvoice_donate_code'])) {
                wc_add_notice('請輸入捐贈碼', 'error');
            } else {
                $donate_code = sanitize_text_field($_POST['einvoice_donate_code']);
                if (!preg_match('/^[0-9]{3,7}$/', $donate_code)) {
                    wc_add_notice('捐贈碼格式不正確 (需3-7位數字)', 'error');
                }
            }
        }
    }

    /**
     * 儲存電子發票資訊到訂單
     */
    public function save_einvoice_fields($order) {
        if (isset($_POST['einvoice_type'])) {
            $type = sanitize_text_field($_POST['einvoice_type']);
            $order->update_meta_data('_einvoice_type', $type);

            $type_labels = array(
                'personal' => '個人',
                'company' => '公司',
                'donate' => '捐贈'
            );
            $order->update_meta_data('發票類型', $type_labels[$type]);

            if ($type === 'personal') {
                $carrier_type = isset($_POST['einvoice_carrier_type']) ? sanitize_text_field($_POST['einvoice_carrier_type']) : 'paper';
                $order->update_meta_data('_einvoice_carrier_type', $carrier_type);
                $order->update_meta_data('載具類型', $carrier_type === 'mobile' ? '手機載具' : '紙本發票');

                if ($carrier_type === 'mobile' && !empty($_POST['einvoice_mobile_carrier'])) {
                    $carrier = sanitize_text_field($_POST['einvoice_mobile_carrier']);
                    $order->update_meta_data('_einvoice_mobile_carrier', $carrier);
                    $order->update_meta_data('手機載具', $carrier);
                }
            } elseif ($type === 'company') {
                if (!empty($_POST['einvoice_tax_id'])) {
                    $tax_id = sanitize_text_field($_POST['einvoice_tax_id']);
                    $order->update_meta_data('_einvoice_tax_id', $tax_id);
                    $order->update_meta_data('統一編號', $tax_id);
                }
                if (!empty($_POST['einvoice_company_name'])) {
                    $company_name = sanitize_text_field($_POST['einvoice_company_name']);
                    $order->update_meta_data('_einvoice_company_name', $company_name);
                    $order->update_meta_data('公司名稱', $company_name);
                }
            } elseif ($type === 'donate') {
                if (!empty($_POST['einvoice_donate_code'])) {
                    $donate_code = sanitize_text_field($_POST['einvoice_donate_code']);
                    $order->update_meta_data('_einvoice_donate_code', $donate_code);
                    $order->update_meta_data('捐贈碼', $donate_code);
                }
            }
        }
    }

    /**
     * 在後台訂單詳情顯示電子發票資訊
     */
    public function display_einvoice_in_admin($order) {
        $type = $order->get_meta('發票類型');

        if ($type) {
            echo '<div style="margin-top:15px;padding:10px;background:#f8f8f8;border:1px solid #ddd;">';
            echo '<h4 style="margin-top:0;">電子發票資訊</h4>';
            echo '<p><strong>發票類型:</strong> ' . esc_html($type) . '</p>';

            if ($type === '個人') {
                $carrier_type = $order->get_meta('載具類型');
                echo '<p><strong>載具類型:</strong> ' . esc_html($carrier_type) . '</p>';
                if ($carrier_type === '手機載具') {
                    $carrier = $order->get_meta('手機載具');
                    if ($carrier) {
                        echo '<p><strong>手機載具:</strong> ' . esc_html($carrier) . '</p>';
                    }
                }
            } elseif ($type === '公司') {
                $tax_id = $order->get_meta('統一編號');
                $company_name = $order->get_meta('公司名稱');
                if ($tax_id) {
                    echo '<p><strong>統一編號:</strong> ' . esc_html($tax_id) . '</p>';
                }
                if ($company_name) {
                    echo '<p><strong>公司名稱:</strong> ' . esc_html($company_name) . '</p>';
                }
            } elseif ($type === '捐贈') {
                $donate_code = $order->get_meta('捐贈碼');
                if ($donate_code) {
                    echo '<p><strong>捐贈碼:</strong> ' . esc_html($donate_code) . '</p>';
                }
            }

            echo '</div>';
        }
    }

    /**
     * AJAX 查詢公司名稱 (使用政府開放資料API)
     */
    public function ajax_get_company_name() {
        $tax_id = isset($_POST['tax_id']) ? sanitize_text_field($_POST['tax_id']) : '';

        if (empty($tax_id) || !preg_match('/^[0-9]{8}$/', $tax_id)) {
            wp_send_json_error(array('message' => '統一編號格式不正確'));
        }

        // 使用財政部開放資料API查詢公司名稱
        $api_url = 'https://data.gcis.nat.gov.tw/od/data/api/5F64D864-61CB-4D0D-8AD9-492047CC1EA6?$format=json&$filter=Business_Accounting_NO eq ' . $tax_id;

        $response = wp_remote_get($api_url, array('timeout' => 10));

        if (is_wp_error($response)) {
            wp_send_json_error(array('message' => '無法連接API'));
        }

        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if (!empty($data) && is_array($data) && count($data) > 0) {
            $company_name = isset($data[0]['Company_Name']) ? $data[0]['Company_Name'] : '';
            if ($company_name) {
                wp_send_json_success(array('company_name' => $company_name));
            }
        }

        wp_send_json_error(array('message' => '查無此統一編號'));
    }

    /**
     * 註冊 7-11 超商取貨運送方式
     */
    public function register_711_shipping() {
        add_filter('woocommerce_shipping_methods', array($this, 'add_711_shipping_method'));
        add_action('woocommerce_shipping_init', array($this, 'init_711_shipping_method'));
        add_action('woocommerce_after_checkout_shipping_form', array($this, 'add_711_store_fields'));
        add_action('wp_footer', array($this, 'add_711_toggle_script'));
        add_action('woocommerce_checkout_process', array($this, 'validate_711_fields'));
        add_action('woocommerce_checkout_create_order', array($this, 'save_711_fields'));
        add_action('woocommerce_admin_order_data_after_shipping_address', array($this, 'display_711_in_admin'));
        add_action('woocommerce_process_shop_order_meta', array($this, 'save_711_tracking_code'), 30, 2);
        add_action('woocommerce_order_details_after_order_table', array($this, 'display_711_tracking_for_customer'), 20);
        add_filter('woocommerce_order_get_formatted_shipping_address', array($this, 'format_711_shipping_address'), 10, 3);
        // Free-shipping labels are rendered once by the integrated notice module.
        add_filter('woocommerce_checkout_fields', array($this, 'modify_711_checkout_fields'), 1001);
        add_action('template_redirect', array($this, 'handle_711_map_return'));
        add_action('admin_footer', array($this, 'admin_711_settings_js'));
        add_action('woocommerce_shipping_zone_method_added', array($this, 'clear_shipping_cache'));
        add_action('woocommerce_shipping_zone_method_deleted', array($this, 'clear_shipping_cache'));
        add_action('woocommerce_shipping_zone_method_status_toggled', array($this, 'clear_shipping_cache'));
    }

    public function clear_shipping_cache() {
        WC_Cache_Helper::get_transient_version('shipping', true);
    }

    public function add_711_shipping_method($methods) {
        $methods['seven_eleven_pickup'] = 'WC_Seven_Eleven_Pickup';
        return $methods;
    }

    public function init_711_shipping_method() {
        // 類別已在檔案末尾定義
    }

    private function is_711_rate($rate_id) {
        return strpos((string) $rate_id, 'seven_eleven_pickup') !== false || strpos((string) $rate_id, 'cvs_711_shipping') !== false;
    }

    private function selected_711_rate() {
        $methods = array();
        if (!empty($_POST['shipping_method']) && is_array($_POST['shipping_method'])) {
            $methods = wp_unslash($_POST['shipping_method']);
        } elseif (!empty($_POST['post_data']) && is_scalar($_POST['post_data'])) {
            $posted = array();
            parse_str(wp_unslash((string) $_POST['post_data']), $posted);
            $methods = isset($posted['shipping_method']) && is_array($posted['shipping_method']) ? $posted['shipping_method'] : array();
        } elseif (function_exists('WC') && WC()->session) {
            $methods = (array) WC()->session->get('chosen_shipping_methods', array());
        }
        foreach ($methods as $method) {
            if (!is_scalar($method)) continue;
            $method = sanitize_text_field((string) $method);
            if ($this->is_711_rate($method)) return $method;
        }
        return '';
    }

    private function get_711_instance_settings($rate_id) {
        $instance_id = 0;
        if (preg_match('/:(\d+)/', (string) $rate_id, $matches)) $instance_id = absint($matches[1]);
        $settings = (array) get_option('woocommerce_seven_eleven_pickup_' . $instance_id . '_settings', array());
        $settings = wp_parse_args($settings, array(
            'title' => '7-11 超商取貨',
            'cost' => get_option('wu_woo_711_shipping_cost', 60),
            'free_shipping_threshold' => get_option('wu_woo_711_free_shipping_threshold', 0),
            'select_mode' => 'manual',
            'merchant_id' => '',
        ));
        $settings['select_mode'] = $settings['select_mode'] === 'map' ? 'map' : 'manual';
        $settings['merchant_id'] = preg_replace('/\D+/', '', (string) $settings['merchant_id']);
        if ($settings['merchant_id'] === '') $settings['merchant_id'] = '2000132';
        return $settings;
    }

    private function get_711_checkout_configs() {
        $configs = array();
        $zone_ids = array(0);
        foreach ((array) WC_Shipping_Zones::get_zones() as $zone_id => $zone_data) {
            $zone_ids[] = absint($zone_data['zone_id'] ?? $zone_id);
        }
        foreach (array_unique($zone_ids) as $zone_id) {
            $zone = new WC_Shipping_Zone($zone_id);
            foreach ($zone->get_shipping_methods(true) as $method) {
                if (($method->id ?? '') !== 'seven_eleven_pickup') continue;
                $rate_id = $method->get_rate_id();
                $settings = $this->get_711_instance_settings($rate_id);
                $configs[$rate_id] = array(
                    'mode' => $settings['select_mode'],
                    'merchantId' => $settings['merchant_id'],
                    'mapUrl' => $settings['merchant_id'] === '2000132' ? 'https://logistics-stage.ecpay.com.tw/Express/map' : 'https://logistics.ecpay.com.tw/Express/map',
                );
            }
        }
        return $configs;
    }

    public function add_711_store_fields($checkout = null) {
        $user_id = get_current_user_id();
        $saved_store_id = '';
        $saved_store_name = '';
        $saved_store_address = '';
        if ($user_id > 0) {
            $saved_store_id = get_user_meta($user_id, '_wu_711_store_id', true);
            $saved_store_name = get_user_meta($user_id, '_wu_711_store_name', true);
            $saved_store_address = get_user_meta($user_id, '_wu_711_store_address', true);
        }
        $get_value = is_object($checkout) && is_callable(array($checkout, 'get_value')) ? array($checkout, 'get_value') : null;
        $store_id = $get_value ? call_user_func($get_value, 'cvs_store_id') : '';
        $store_name = $get_value ? call_user_func($get_value, 'cvs_store_name') : '';
        $store_address = $get_value ? call_user_func($get_value, 'cvs_store_address') : '';
        $issued_at = time();
        $token = $issued_at . '.' . hash_hmac('sha256', $issued_at . '|' . home_url('/'), wp_salt('nonce'));
        $return_url = add_query_arg('wutm_711_map_return', '1', home_url('/'));
        $configs = $this->get_711_checkout_configs();

        echo '<div id="wutm_711_store_field" class="wutm-711-store-box" style="display:none">';
        echo '<div class="wutm-711-store-heading"><div><h3>7-11 取貨門市資訊</h3><p>請完整確認門市店號、名稱與地址。</p></div></div>';
        echo '<div class="wutm-711-map-panel"><p id="wutm_711_store_info" class="wutm-711-store-status">目前尚未選擇門市</p><button type="button" class="button alt" id="wutm_open_711_map">開啟 7-11 電子地圖</button></div>';
        echo '<div class="wutm-711-manual-help">請先至 <a href="https://www.ibon.com.tw/retail_inquiry.aspx" target="_blank" rel="noopener">7-11 門市查詢</a> 確認資料，再填寫下列欄位。</div>';
        echo '<div class="wutm-711-store-fields">';
        woocommerce_form_field('cvs_store_id', array(
            'type' => 'text',
            'label' => '門市店號',
            'required' => true,
            'placeholder' => '例如：123456',
            'class' => array('form-row-wide'),
            'custom_attributes' => array('maxlength' => '9', 'inputmode' => 'numeric'),
        ), $store_id ?: $saved_store_id);
        woocommerce_form_field('cvs_store_name', array(
            'type' => 'text',
            'label' => '門市名稱',
            'required' => true,
            'placeholder' => '例如：忠孝門市',
            'class' => array('form-row-wide'),
            'custom_attributes' => array('maxlength' => '40'),
        ), $store_name ?: $saved_store_name);
        woocommerce_form_field('cvs_store_address', array(
            'type' => 'text',
            'label' => '門市地址',
            'required' => true,
            'placeholder' => '例如：台北市中正區忠孝東路一段 100 號',
            'class' => array('form-row-wide'),
            'custom_attributes' => array('maxlength' => '100'),
        ), $store_address ?: $saved_store_address);
        echo '</div></div>';
        echo '<script id="wutm-711-config">window.wutm711Checkout=' . wp_json_encode(array('rates' => $configs, 'returnUrl' => $return_url, 'token' => $token)) . ';</script>';
    }

    public function add_711_toggle_script() {
        if (!is_checkout()) return;
        ?>
        <style>
        #wutm_711_store_field{margin:24px 0;padding:22px;border:1px solid #e1e5e9;border-radius:12px;background:#fff;box-shadow:0 8px 24px rgba(22,39,58,.06)}
        #wutm_711_store_field .wutm-711-store-heading{display:flex;align-items:flex-start;gap:12px;margin-bottom:18px}
        #wutm_711_store_field h3{margin:0 0 3px;font-size:19px}#wutm_711_store_field .wutm-711-store-heading p{margin:0;color:#68717a;font-size:14px}
        #wutm_711_store_field .wutm-711-map-panel,#wutm_711_store_field .wutm-711-manual-help{margin:0 0 16px;padding:14px 16px;border-radius:8px;background:#f6f8f7}
        #wutm_711_store_field .wutm-711-store-status{margin:0 0 12px;color:#b32d2e;font-weight:700;line-height:1.65}
        #wutm_711_store_field .wutm-711-store-status.is-selected{color:#087a42}
        #wutm_711_store_field .form-row{margin-bottom:14px}#wutm_711_store_field input.input-text{min-height:48px;border-color:#d6dce1;border-radius:7px;background:#fff}
        #wutm_711_store_field #wutm_open_711_map{padding:10px 18px;border-radius:7px;background:#00844a;color:#fff;font-weight:700}
        .wutm-711-free-shipping-note{display:block;width:max-content;max-width:100%;margin-top:8px;padding:7px 11px;border-radius:6px;background:#171717;color:#fff;font-size:14px;font-weight:600;line-height:1.45}
        @media(max-width:600px){#wutm_711_store_field{padding:17px}}
        </style>
        <script>
        jQuery(function($){
            const data=window.wutm711Checkout||{rates:{}};
            const $box=$('#wutm_711_store_field'),$id=$('#cvs_store_id'),$name=$('#cvs_store_name'),$address=$('#cvs_store_address');
            let was711=false;
            function requirePickupPhone(active){
                const $phone=$('#shipping_phone'),$field=$('#shipping_phone_field'),$label=$field.find('label[for="shipping_phone"]');
                let original=$phone.attr('data-wutm-phone-required-default');
                if(original===undefined){original=$phone.prop('required')||$field.hasClass('validate-required')?'1':'0';$phone.attr('data-wutm-phone-required-default',original);}
                const required=active||original==='1';
                $phone.prop('required',required).attr('aria-required',required?'true':'false');
                $field.toggleClass('validate-required',required);
                if(required&&!$label.find('.required').length)$label.append(' <abbr class="required" title="必填">*</abbr>');
                if(!required&&!$label.find('.optional').length)$label.append(' <span class="optional">（選填）</span>');
                $label.find('.required').toggle(required);$label.find('.optional').toggle(!required);
                if(!required)$field.removeClass('woocommerce-invalid-required-field');
            }
            function selectedRate(){
                const $methods=$('input[name^="shipping_method"],select[name^="shipping_method"]');
                const rates=$methods.filter(':checked,input[type="hidden"],select').map(function(){return String($(this).val()||'')}).get();
                return rates.find(rate=>rate.indexOf('seven_eleven_pickup')!==-1||rate.indexOf('cvs_711_shipping')!==-1)||rates[0]||'';
            }
            function selectedConfig(){const rate=selectedRate();return data.rates[rate]||{mode:'manual',merchantId:'2000132',mapUrl:'https://logistics-stage.ecpay.com.tw/Express/map'}}
            function refreshStoreInfo(){const complete=$id.val()&&$name.val()&&$address.val();$('#wutm_711_store_info').toggleClass('is-selected',!!complete).html(complete?'<strong>已選擇門市</strong><br>'+ $('<div>').text($name.val()+'（店號 '+$id.val()+'）').html()+'<br>'+ $('<div>').text($address.val()).html():'目前尚未選擇門市')}
            function toggle711(){
                const shipping=selectedRate(),active=shipping.indexOf('seven_eleven_pickup')!==-1||shipping.indexOf('cvs_711_shipping')!==-1,cfg=selectedConfig(),manual=cfg.mode!=='map';
                requirePickupPhone(active);
                if(active){
                    $box.stop(true,true).slideDown();
                    // Keep the pickup recipient fields open while 7-11 is selected.
                    const $differentAddress=$('#ship-to-different-address-checkbox');
                    if(!$differentAddress.is(':checked'))$differentAddress.prop('checked',true).trigger('change');
                    $('#billing_country_field,#billing_state_field,#billing_city_field,#billing_postcode_field,#billing_address_1_field,#billing_address_2_field,#billing_company_field,#billing_region_type_field').hide();
                    $('#shipping_country_field,#shipping_state_field,#shipping_city_field,#shipping_postcode_field,#shipping_address_1_field,#shipping_address_2_field,#shipping_company_field,#shipping_region_type_field').hide();
                    $('#shipping_phone_field').slideDown();
                    if(!$('#shipping_country').val())$('#shipping_country').val('TW');
                    if(!$('#shipping_city').val())$('#shipping_city').val('超商取貨');
                    if(!$('#shipping_address_1').val())$('#shipping_address_1').val('7-11 超商取貨');
                    if(!$('#shipping_postcode').val())$('#shipping_postcode').val('000');
                    $('.wutm-711-map-panel').toggle(!manual);$('.wutm-711-manual-help').toggle(manual);
                    $('.wutm-711-store-fields').toggle(manual);$id.add($name).add($address).prop('readonly',!manual).prop('required',manual);
                    refreshStoreInfo();
                } else {
                    $box.stop(true,true).slideUp();
                    const $differentAddress=$('#ship-to-different-address-checkbox');
                    if(was711&&$differentAddress.is(':checked'))$differentAddress.prop('checked',false).trigger('change');
                    $('#billing_country_field,#billing_state_field,#billing_city_field,#billing_postcode_field,#billing_address_1_field,#billing_address_2_field,#billing_company_field,#billing_region_type_field').show();
                    $('#shipping_country_field,#shipping_state_field,#shipping_city_field,#shipping_postcode_field,#shipping_address_1_field,#shipping_address_2_field,#shipping_company_field,#shipping_region_type_field').show();
                }
                was711=active;
            }
            $(document).on('change','input[name^="shipping_method"],select[name^="shipping_method"]',toggle711);
            $(document.body).on('updated_checkout', toggle711);
            $id.add($name).add($address).on('input change',refreshStoreInfo);
            $(document).on('click','#wutm_open_711_map',function(e){e.preventDefault();const cfg=selectedConfig(),form=document.createElement('form');form.method='post';form.action=cfg.mapUrl;form.target='wutm_711_map_window';const params={MerchantID:cfg.merchantId,LogisticsType:'CVS',LogisticsSubType:'UNIMART',IsCollection:'N',ServerReplyURL:data.returnUrl,ExtraData:data.token,Device:/Mobi|Android/i.test(navigator.userAgent)?1:0};Object.keys(params).forEach(function(key){const input=document.createElement('input');input.type='hidden';input.name=key;input.value=params[key];form.appendChild(input)});document.body.appendChild(form);window.open('','wutm_711_map_window','width=1024,height=768,status=no,resizable=yes,scrollbars=yes');form.submit();form.remove()});
            toggle711();
        });
        </script>
        <?php
    }

    public function validate_711_fields() {
        if (!$this->selected_711_rate()) return;
        $store_id = sanitize_text_field(wp_unslash($_POST['cvs_store_id'] ?? $_POST['seven_store_id'] ?? ''));
        $store_name = sanitize_text_field(wp_unslash($_POST['cvs_store_name'] ?? $_POST['seven_store_name'] ?? ''));
        $store_address = sanitize_text_field(wp_unslash($_POST['cvs_store_address'] ?? $_POST['seven_store_address'] ?? ''));
        if ($store_id === '' || $store_name === '' || $store_address === '') wc_add_notice('請完整填寫或選擇 7-11 門市店號、名稱與地址。', 'error');
        if ($store_id !== '' && !preg_match('/^[A-Za-z0-9]{3,9}$/', $store_id)) wc_add_notice('7-11 門市店號格式不正確，請輸入 3 至 9 碼英數字。', 'error');
        $phone = isset($_POST['shipping_phone']) && is_scalar($_POST['shipping_phone'])
            ? trim(sanitize_text_field(wp_unslash((string) $_POST['shipping_phone']))) : '';
        if ($phone === '') wc_add_notice('7-11 取貨請填寫收件者聯絡電話。', 'error');
    }

    public function save_711_fields($order) {
        if (!$this->selected_711_rate()) return;
        $store_id = sanitize_text_field(wp_unslash($_POST['cvs_store_id'] ?? $_POST['seven_store_id'] ?? ''));
        $store_name = sanitize_text_field(wp_unslash($_POST['cvs_store_name'] ?? $_POST['seven_store_name'] ?? ''));
        $store_address = sanitize_text_field(wp_unslash($_POST['cvs_store_address'] ?? $_POST['seven_store_address'] ?? ''));
        if ($store_id === '' || $store_name === '' || $store_address === '') return;
        $order->update_meta_data('_wutm_711_shipping', 'yes');
        $order->update_meta_data('_cvs_store_id', $store_id);
        $order->update_meta_data('_cvs_store_name', $store_name);
        $order->update_meta_data('_cvs_store_address', $store_address);
        $order->update_meta_data('_seven_store_id', $store_id);
        $order->update_meta_data('_seven_store_name', $store_name);
        $order->update_meta_data('_seven_store_address', $store_address);
        $order->update_meta_data('7-11 門市', $store_name . '（' . $store_id . '）');
        $order->update_meta_data('門市地址', $store_address);
        $order->set_shipping_company('7-11 ' . $store_name . '（店號 ' . $store_id . '）');
        $order->set_shipping_address_1($store_address);
        $order->set_shipping_address_2('');
        $order->set_shipping_city('');
        $order->set_shipping_state('');
        $order->set_shipping_postcode('');
        $order->set_shipping_country('TW');
        $user_id = get_current_user_id();
        if ($user_id) {
            update_user_meta($user_id, '_wu_711_store_id', $store_id);
            update_user_meta($user_id, '_wu_711_store_name', $store_name);
            update_user_meta($user_id, '_wu_711_store_address', $store_address);
        }
    }

    private function get_711_order_store($order) {
        if (!$order instanceof WC_Order) return array('id' => '', 'name' => '', 'address' => '');
        $id = (string) ($order->get_meta('_cvs_store_id') ?: $order->get_meta('_seven_store_id'));
        $name = (string) ($order->get_meta('_cvs_store_name') ?: $order->get_meta('_seven_store_name') ?: $order->get_meta('7-11 門市'));
        $address = (string) ($order->get_meta('_cvs_store_address') ?: $order->get_meta('_seven_store_address') ?: $order->get_meta('門市地址'));
        return array('id' => $id, 'name' => $name, 'address' => $address);
    }

    private function is_711_order($order) {
        if (!$order instanceof WC_Order) return false;
        $store = $this->get_711_order_store($order);
        if ($store['id'] !== '' || $store['name'] !== '' || $store['address'] !== '') return true;
        foreach ($order->get_items('shipping') as $item) {
            $method_id = is_callable(array($item, 'get_method_id')) ? $item->get_method_id() : '';
            $method_title = is_callable(array($item, 'get_method_title')) ? $item->get_method_title() : '';
            if ($this->is_711_rate($method_id) || strpos((string) $method_title, '7-11') !== false) return true;
        }
        return false;
    }

    private function get_711_tracking_code($order) {
        if (!$order instanceof WC_Order) return '';
        return sanitize_text_field((string) ($order->get_meta('_wutm_711_tracking_code') ?: $order->get_meta('交貨便服務代碼')));
    }

    public function display_711_in_admin($order) {
        $store = $this->get_711_order_store($order);
        if (!$this->is_711_order($order)) return;
        echo '<div style="margin-top:15px;padding:12px 14px;border:1px solid #b8dfca;border-radius:6px;background:#f1fbf5">';
        echo '<h4 style="margin:0 0 8px;color:#087a42">運送方式：7-11 超商取貨</h4>';
        if ($store['id'] !== '') echo '<p style="margin:4px 0"><strong>門市店號：</strong>' . esc_html($store['id']) . '</p>';
        if ($store['name'] !== '') echo '<p style="margin:4px 0"><strong>門市名稱：</strong>' . esc_html($store['name']) . '</p>';
        if ($store['address'] !== '') echo '<p style="margin:4px 0"><strong>門市地址：</strong>' . esc_html($store['address']) . '</p>';
        echo '<p style="margin:12px 0 5px"><label for="wutm_711_tracking_code"><strong>取貨編號／交貨便服務代碼</strong></label></p>';
        echo '<input type="text" id="wutm_711_tracking_code" name="wutm_711_tracking_code" value="' . esc_attr($this->get_711_tracking_code($order)) . '" class="widefat" maxlength="60" placeholder="輸入交貨便服務代碼">';
        echo '<p style="margin:5px 0 0;color:#646970">儲存訂單後，會員可在訂單明細查看此代碼與包裹查詢連結。</p>';
        wp_nonce_field('wutm_save_711_tracking_' . $order->get_id(), 'wutm_711_tracking_nonce');
        echo '</div>';
    }

    public function save_711_tracking_code($order_id, $order = null) {
        $order = $order instanceof WC_Order ? $order : wc_get_order($order_id);
        if (!$this->is_711_order($order) || !current_user_can('edit_shop_order', $order->get_id())) return;
        $nonce = isset($_POST['wutm_711_tracking_nonce']) && is_scalar($_POST['wutm_711_tracking_nonce']) ? sanitize_text_field(wp_unslash((string) $_POST['wutm_711_tracking_nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'wutm_save_711_tracking_' . $order->get_id())) return;
        $code = isset($_POST['wutm_711_tracking_code']) && is_scalar($_POST['wutm_711_tracking_code']) ? sanitize_text_field(wp_unslash((string) $_POST['wutm_711_tracking_code'])) : '';
        if ($code === '') {
            $order->delete_meta_data('_wutm_711_tracking_code');
            $order->delete_meta_data('交貨便服務代碼');
        } else {
            $order->update_meta_data('_wutm_711_tracking_code', $code);
            $order->update_meta_data('交貨便服務代碼', $code);
        }
        $order->save();
    }

    public function display_711_tracking_for_customer($order) {
        if (!function_exists('is_account_page') || !is_account_page() || !$this->is_711_order($order)) return;
        $code = $this->get_711_tracking_code($order);
        echo '<section class="woocommerce-order-details wutm-711-tracking" style="margin-top:24px;padding:20px;border:1px solid #dcdcde;border-radius:10px;background:#fff">';
        echo '<h2 style="margin-top:0">7-11 超商取貨</h2>';
        echo '<p><strong>取貨編號／交貨便服務代碼：</strong> ' . ($code !== '' ? '<code>' . esc_html($code) . '</code>' : '尚未提供') . '</p>';
        echo '<p style="margin-bottom:0"><a class="button" href="https://tracking.shopmore.com.tw/" target="_blank" rel="noopener noreferrer">前往包裹查詢</a></p>';
        echo '</section>';
    }

    public function format_711_shipping_address($formatted, $raw_address, $order) {
        $store = $this->get_711_order_store($order);
        if ($store['id'] === '' && $store['name'] === '' && $store['address'] === '') return $formatted;
        $parts = array('7-11 超商取貨');
        if ($store['name'] !== '') $parts[] = $store['name'];
        if ($store['id'] !== '') $parts[] = '店號：' . $store['id'];
        if ($store['address'] !== '') $parts[] = $store['address'];
        if (is_admin()) return implode('，', $parts);
        $parts = array_map('esc_html', $parts);
        $heading = array_shift($parts);
        return '<strong>' . $heading . '</strong>' . ($parts ? '<br>' . implode('<br>', $parts) : '');
    }

    public function add_711_free_shipping_notice($label, $method) {
        if (!$method instanceof WC_Shipping_Rate || !$this->is_711_rate($method->get_id())) return $label;
        if (function_exists('wutm_pfs_threshold') && (float)$method->get_cost()===0.0 && wutm_pfs_cart()[0]) return $label;
        $settings = $this->get_711_instance_settings($method->get_id());
        $threshold = max(0, (float) $settings['free_shipping_threshold']);
        if ($threshold <= 0 || !function_exists('WC') || !WC()->cart) return $label;
        $cart_total = function_exists('wutm_fs_cart_subtotal') ? wutm_fs_cart_subtotal() : max(0, (float) WC()->cart->get_cart_contents_total());
        if (!function_exists('wutm_fs_cart_subtotal') && function_exists('wutm_pfs_threshold')) $cart_total=wutm_pfs_threshold($cart_total);
        if ($cart_total >= $threshold) {
            $message = '您的訂單已達免運門檻！';
        } else {
            $message = '再買 ' . wc_price($threshold - $cart_total) . ' 即可享免運費！';
        }
        return $label . '<span class="wutm-711-free-shipping-note" style="display:block;width:max-content;max-width:100%;margin-top:8px;padding:7px 11px;border-radius:6px;background:#171717;color:#fff;font-size:14px;font-weight:600;line-height:1.45">' . wp_kses_post($message) . '</span>';
    }

    public function handle_711_map_return() {
        if (empty($_GET['wutm_711_map_return'])) return;
        nocache_headers();
        header('Content-Type: text/html; charset=' . get_bloginfo('charset'));
        $received_token = sanitize_text_field(wp_unslash($_POST['ExtraData'] ?? ''));
        $token_parts = explode('.', $received_token, 2);
        $issued_at = isset($token_parts[0]) ? absint($token_parts[0]) : 0;
        $expected_signature = $issued_at ? hash_hmac('sha256', $issued_at . '|' . home_url('/'), wp_salt('nonce')) : '';
        $valid = count($token_parts) === 2 && $issued_at > 0 && abs(time() - $issued_at) <= 2 * HOUR_IN_SECONDS && hash_equals($expected_signature, (string) $token_parts[1]);
        $payload = array(
            'valid' => $valid,
            'id' => sanitize_text_field(wp_unslash($_POST['CVSStoreID'] ?? '')),
            'name' => sanitize_text_field(wp_unslash($_POST['CVSStoreName'] ?? '')),
            'address' => sanitize_text_field(wp_unslash($_POST['CVSAddress'] ?? '')),
        );
        echo '<!doctype html><html><head><meta charset="' . esc_attr(get_bloginfo('charset')) . '"><title>7-11 門市選擇</title></head><body><script>(function(){const data=' . wp_json_encode($payload) . ';if(!data.valid){alert("門市選擇已逾時，請回到結帳頁重新開啟電子地圖。");window.close();return}if(!window.opener||window.opener.closed){alert("找不到原本的結帳頁面。");return}const doc=window.opener.document,values={cvs_store_id:data.id,cvs_store_name:data.name,cvs_store_address:data.address};Object.keys(values).forEach(function(key){const field=doc.getElementById(key);if(field){field.value=values[key];field.dispatchEvent(new Event("change",{bubbles:true}))}});window.close()})();</script></body></html>';
        exit;
    }

    public function admin_711_settings_js() {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || $screen->id !== 'woocommerce_page_wc-settings') return;
        ?>
        <script>jQuery(function($){function toggleWutm711Merchant(){const $modes=$('select[id*="seven_eleven_pickup"][id$="_select_mode"],select[name*="seven_eleven_pickup"][name$="[select_mode]"]');$modes.each(function(){const $mode=$(this),$scope=$mode.closest('form,.wc-backbone-modal-content'),$merchant=$scope.find('input[id*="seven_eleven_pickup"][id$="_merchant_id"],input[name*="seven_eleven_pickup"][name$="[merchant_id]"]').first();$merchant.closest('tr,.form-field').toggle($mode.val()==='map')})}$(document.body).on('change','select[id*="seven_eleven_pickup"][id$="_select_mode"],select[name*="seven_eleven_pickup"][name$="[select_mode]"]',toggleWutm711Merchant);$(document.body).on('wc_backbone_modal_loaded',function(){setTimeout(toggleWutm711Merchant,0)});toggleWutm711Merchant()});</script>
        <?php
    }

    public function modify_711_checkout_fields($fields) {
        if (!isset($fields['shipping']['shipping_phone'])) {
            $fields['shipping']['shipping_phone'] = array(
                'label' => '收件者電話',
                'required' => false,
                'type' => 'tel',
                'class' => array('form-row-wide'),
                'priority' => 25,
                'validate' => array('phone')
            );
        }
        // Preserve another extension's normal delivery requirement when leaving pickup.
        if (!isset($fields['shipping']['shipping_phone']['custom_attributes']['data-wutm-phone-required-default'])) {
            $fields['shipping']['shipping_phone']['custom_attributes']['data-wutm-phone-required-default'] =
                !empty($fields['shipping']['shipping_phone']['required']) ? '1' : '0';
        }
        if ($this->selected_711_rate()) {
            foreach (array('billing_country','billing_state','billing_city','billing_postcode','billing_address_1','billing_address_2','billing_company') as $key) {
                if (isset($fields['billing'][$key])) $fields['billing'][$key]['required'] = false;
            }
            foreach (array('shipping_country','shipping_state','shipping_city','shipping_postcode','shipping_address_1','shipping_address_2','shipping_company') as $key) {
                if (isset($fields['shipping'][$key])) $fields['shipping'][$key]['required'] = false;
            }
            $fields['shipping']['shipping_phone']['required'] = true;
        }
        return $fields;
    }

    public function enqueue_error_message_styles() {
        if (!is_checkout()) return;

        wp_add_inline_style('woocommerce-general', "
.woocommerce form .form-row .woocommerce-error,
.woocommerce form .form-row .woocommerce-message,
.woocommerce form .form-row ul.woocommerce-error,
.woocommerce-error,
.woocommerce-message,
.woocommerce-info {
    background-color: #ffebee !important;
    color: #c62828 !important;
    font-size: 12px !important;
    padding: 8px 12px !important;
    border-left: 3px solid #ef5350 !important;
}

.woocommerce form .form-row.woocommerce-invalid label,
.woocommerce form .form-row.woocommerce-invalid .select2-container,
.woocommerce form .form-row.woocommerce-invalid input.input-text,
.woocommerce form .form-row.woocommerce-invalid select {
    border-color: #ef5350 !important;
}

.woocommerce form .form-row.woocommerce-invalid label {
    color: #c62828 !important;
}

.woocommerce-NoticeGroup .woocommerce-error,
.woocommerce-notices-wrapper .woocommerce-error {
    background-color: #ffebee !important;
    color: #c62828 !important;
    font-size: 12px !important;
    border-left: 3px solid #ef5350 !important;
}

.woocommerce-NoticeGroup .woocommerce-error li,
.woocommerce-notices-wrapper .woocommerce-error li {
    font-size: 12px !important;
    color: #c62828 !important;
}
        ");
    }

    public function register_taiwan_address() {
        if (self::$taiwan_address_registered) return;
        self::$taiwan_address_registered = true;
        add_filter('woocommerce_checkout_fields', array($this, 'customize_taiwan_address_fields'), 999);
        add_filter('woocommerce_form_field_hidden', array($this,'taiwan_country_label'),10,4);
        add_filter('woocommerce_checkout_get_value', static function($value,$key){return in_array($key,array('billing_country','shipping_country'),true)?'TW':$value;},999,2);
        add_filter('woocommerce_ship_to_different_address_checked', '__return_false');
        add_filter('gettext', array($this, 'change_ship_to_different_text'), 999, 3);
        add_action('wp_enqueue_scripts', array($this, 'enqueue_taiwan_address_assets'), 999);
        add_action('wp_footer', array($this, 'fix_ship_to_different_markup'), 999);
    }

    public function change_ship_to_different_text($translated_text, $text, $domain) {
        if ($domain === 'woocommerce' && $text === 'Ship to a different address?') {
            return '需寄送到其他收件地址';
        }
        return $translated_text;
    }

    public function fix_ship_to_different_markup() {
        if (!function_exists('is_checkout') || !is_checkout() || is_order_received_page()) return;
        ?>
        <script id="wutm-ship-to-different-label">
        (function () {
            document.querySelectorAll('#ship-to-different-address .wu-ship-text').forEach(function (node) {
                node.textContent = '需寄送到其他收件地址';
            });
        }());
        </script>
        <?php
    }

    public function customize_taiwan_address_fields($fields) {
        $enable_island = get_option('wu_woo_enable_island_shipping', false);

        // === Billing 欄位 ===
        unset($fields['billing']['billing_last_name']);
        unset($fields['billing']['billing_address_2']);
        // WooCommerce shipping/tax validation still needs a country value even
        // when Taiwan is the only available country. Keep it as a hidden field
        // so AJAX checkout refreshes always submit a complete address.
        if (isset($fields['billing']['billing_country'])) {
            $fields['billing']['billing_country']['type'] = 'hidden';
            $fields['billing']['billing_country']['default'] = 'TW';
            $fields['billing']['billing_country']['required'] = true;
        }

        if (isset($fields['billing']['billing_first_name'])) {
            $fields['billing']['billing_first_name']['label'] = '帳單姓名';
            $fields['billing']['billing_first_name']['class'] = array('form-row-wide');
            $fields['billing']['billing_first_name']['priority'] = 10;
        }

        // Company is optional in Taiwan checkout.  Invoice company data is
        // validated separately by the electronic-invoice fields.
        unset($fields['billing']['billing_company']);

        if (isset($fields['billing']['billing_email'])) {
            $fields['billing']['billing_email']['priority'] = 20;
        }

        if (isset($fields['billing']['billing_phone'])) {
            $fields['billing']['billing_phone']['priority'] = 30;
        }

        if ($enable_island) {
            $fields['billing']['billing_region_type'] = array(
                'type' => 'select',
                'label' => '地區',
                'required' => true,
                'class' => array('form-row-wide', 'wu-region-type'),
                'priority' => 35,
                'default' => 'mainland',
                'options' => array(
                    'mainland' => '台灣本島',
                    'island' => '台灣離島'
                )
            );
        }

        if (isset($fields['billing']['billing_state'])) {
            $fields['billing']['billing_state']['type'] = 'select';
            $fields['billing']['billing_state']['options'] = $this->get_taiwan_mainland_cities();
            $fields['billing']['billing_state']['class'] = array('form-row-wide', 'wu-tw-city');
            $fields['billing']['billing_state']['priority'] = 40;
            $fields['billing']['billing_state']['label'] = '縣 / 市';
        }

        if (isset($fields['billing']['billing_city'])) {
            $fields['billing']['billing_city']['type'] = 'select';
            $billing_state = $this->checkout_address_value('billing', 'state');
            $billing_city = $this->checkout_address_value('billing', 'city');
            $fields['billing']['billing_city']['options'] = $this->district_options($billing_state, $billing_city);
            $fields['billing']['billing_city']['class'] = array('form-row-wide', 'wu-tw-district');
            $fields['billing']['billing_city']['priority'] = 50;
            $fields['billing']['billing_city']['label'] = '鄉鎮市區';
        }

        if (isset($fields['billing']['billing_postcode'])) {
            $fields['billing']['billing_postcode']['type'] = 'text';
            $fields['billing']['billing_postcode']['class'] = array('form-row-wide', 'wu-tw-postcode');
            $fields['billing']['billing_postcode']['priority'] = 60;
            $fields['billing']['billing_postcode']['label'] = '郵遞區號';
        }

        if (isset($fields['billing']['billing_address_1'])) {
            $fields['billing']['billing_address_1']['label'] = '詳細地址';
            $fields['billing']['billing_address_1']['placeholder'] = '';
            $fields['billing']['billing_address_1']['priority'] = 70;
        }

        // === Shipping 欄位 ===
        unset($fields['shipping']['shipping_last_name']);
        unset($fields['shipping']['shipping_address_2']);
        if (isset($fields['shipping']['shipping_country'])) {
            $fields['shipping']['shipping_country']['type'] = 'hidden';
            $fields['shipping']['shipping_country']['default'] = 'TW';
            $fields['shipping']['shipping_country']['required'] = true;
        }
        unset($fields['shipping']['shipping_company']);

        if (isset($fields['shipping']['shipping_first_name'])) {
            $fields['shipping']['shipping_first_name']['label'] = '收件人姓名';
            $fields['shipping']['shipping_first_name']['class'] = array('form-row-wide');
            $fields['shipping']['shipping_first_name']['priority'] = 10;
        }

        if ($enable_island) {
            $fields['shipping']['shipping_region_type'] = array(
                'type' => 'select',
                'label' => '地區',
                'required' => true,
                'class' => array('form-row-wide', 'wu-region-type'),
                'priority' => 15,
                'default' => 'mainland',
                'options' => array(
                    'mainland' => '台灣本島',
                    'island' => '台灣離島'
                )
            );
        }

        if (isset($fields['shipping']['shipping_state'])) {
            $fields['shipping']['shipping_state']['type'] = 'select';
            $fields['shipping']['shipping_state']['options'] = $this->get_taiwan_mainland_cities();
            $fields['shipping']['shipping_state']['class'] = array('form-row-wide', 'wu-tw-city');
            $fields['shipping']['shipping_state']['priority'] = 20;
            $fields['shipping']['shipping_state']['label'] = '縣 / 市';
        }

        if (isset($fields['shipping']['shipping_city'])) {
            $fields['shipping']['shipping_city']['type'] = 'select';
            $shipping_state = $this->checkout_address_value('shipping', 'state');
            $shipping_city = $this->checkout_address_value('shipping', 'city');
            $fields['shipping']['shipping_city']['options'] = $this->district_options($shipping_state, $shipping_city);
            $fields['shipping']['shipping_city']['class'] = array('form-row-wide', 'wu-tw-district');
            $fields['shipping']['shipping_city']['priority'] = 30;
            $fields['shipping']['shipping_city']['label'] = '鄉鎮市區';
        }

        if (isset($fields['shipping']['shipping_postcode'])) {
            $fields['shipping']['shipping_postcode']['type'] = 'text';
            $fields['shipping']['shipping_postcode']['class'] = array('form-row-wide', 'wu-tw-postcode');
            $fields['shipping']['shipping_postcode']['priority'] = 40;
            $fields['shipping']['shipping_postcode']['label'] = '郵遞區號';
        }

        if (isset($fields['shipping']['shipping_address_1'])) {
            $fields['shipping']['shipping_address_1']['label'] = '詳細地址';
            $fields['shipping']['shipping_address_1']['placeholder'] = '';
            $fields['shipping']['shipping_address_1']['priority'] = 50;
        }

        foreach(array('country','state','city','postcode','address_1','address_2','region_type') as $part){
            $key='billing_'.$part;
            if(isset($fields['billing'][$key])){
                $fields['billing'][$key]['custom_attributes']['data-wutm-required']=empty($fields['billing'][$key]['required'])?'0':'1';
                if($this->taiwan_different_address()){$fields['billing'][$key]['required']=false;$fields['billing'][$key]['validate']=array();}
            }
        }
        return $fields;
    }

    private function taiwan_different_address() {
        $data=$_POST;
        if(isset($_POST['post_data'])&&is_string($_POST['post_data']))parse_str(wp_unslash($_POST['post_data']),$data);
        return !empty($data['ship_to_different_address']) && (!function_exists('wc_ship_to_billing_address_only')||!wc_ship_to_billing_address_only());
    }

    public function taiwan_country_label($field,$key,$args,$value) {
        if(in_array($key,array('billing_country','shipping_country'),true))return str_replace('<input','<span class="wutm-fixed-country">台灣</span><input',$field);
        return $field;
    }

    private function checkout_address_value($prefix, $field) {
        $key = $prefix . '_' . $field;
        if (isset($_POST[$key]) && is_scalar($_POST[$key])) {
            $posted = sanitize_text_field(wp_unslash($_POST[$key]));
            if ($posted !== '') return $posted;
        }
        // update_order_review submits checkout fields inside post_data. Reading
        // it here keeps the server-rendered district option in every refresh.
        if (!empty($_POST['post_data']) && is_string($_POST['post_data'])) {
            $checkout_data = array();
            parse_str(wp_unslash($_POST['post_data']), $checkout_data);
            if (!empty($checkout_data[$key]) && is_scalar($checkout_data[$key])) {
                return sanitize_text_field($checkout_data[$key]);
            }
        }
        if (function_exists('WC') && WC()->customer) {
            $getter = 'get_' . $prefix . '_' . $field;
            if (is_callable(array(WC()->customer, $getter))) return (string) WC()->customer->{$getter}();
        }
        return '';
    }

    private function district_options($state, $selected = '') {
        $state = str_replace('臺', '台', (string) $state);
        $data = array_merge($this->get_taiwan_mainland_data(), $this->get_taiwan_island_data());
        $options = array('' => $state ? '請選擇鄉鎮市區' : '請先選擇縣市');
        foreach ((array) ($data[$state] ?? array()) as $district => $postcode) {
            $options[$district] = $district;
        }
        // Preserve an older/custom value so WooCommerce does not discard it
        // during an AJAX refresh before the browser rebuilds the select.
        if ($selected !== '' && !isset($options[$selected])) $options[$selected] = $selected;
        return $options;
    }

    private function get_taiwan_mainland_cities() {
        return array(
            '' => '請選擇縣市',
            '台北市' => '台北市',
            '新北市' => '新北市',
            '基隆市' => '基隆市',
            '桃園市' => '桃園市',
            '新竹市' => '新竹市',
            '新竹縣' => '新竹縣',
            '苗栗縣' => '苗栗縣',
            '台中市' => '台中市',
            '彰化縣' => '彰化縣',
            '南投縣' => '南投縣',
            '雲林縣' => '雲林縣',
            '嘉義市' => '嘉義市',
            '嘉義縣' => '嘉義縣',
            '台南市' => '台南市',
            '高雄市' => '高雄市',
            '屏東縣' => '屏東縣',
            '宜蘭縣' => '宜蘭縣',
            '花蓮縣' => '花蓮縣',
            '台東縣' => '台東縣'
        );
    }

    private function get_taiwan_island_cities() {
        return array(
            '' => '請選擇縣市',
            '澎湖縣' => '澎湖縣',
            '金門縣' => '金門縣',
            '連江縣' => '連江縣'
        );
    }

    private function get_taiwan_mainland_data() {
        return array(
            '台北市' => array('中正區' => '100','大同區' => '103','中山區' => '104','松山區' => '105','大安區' => '106','萬華區' => '108','信義區' => '110','士林區' => '111','北投區' => '112','內湖區' => '114','南港區' => '115','文山區' => '116'),
            '新北市' => array('板橋區' => '220','三重區' => '241','中和區' => '235','永和區' => '234','新莊區' => '242','新店區' => '231','樹林區' => '238','鶯歌區' => '239','三峽區' => '237','淡水區' => '251','汐止區' => '221','瑞芳區' => '224','土城區' => '236','蘆洲區' => '247','五股區' => '248','泰山區' => '243','林口區' => '244','深坑區' => '222','石碇區' => '223','坪林區' => '232','三芝區' => '252','石門區' => '253','八里區' => '249','平溪區' => '226','雙溪區' => '227','貢寮區' => '228','金山區' => '208','萬里區' => '207','烏來區' => '233'),
            '基隆市' => array('仁愛區' => '200','信義區' => '201','中正區' => '202','中山區' => '203','安樂區' => '204','暖暖區' => '205','七堵區' => '206'),
            '桃園市' => array('桃園區' => '330','中壢區' => '320','平鎮區' => '324','八德區' => '334','楊梅區' => '326','蘆竹區' => '338','大溪區' => '335','龍潭區' => '325','龜山區' => '333','大園區' => '337','觀音區' => '328','新屋區' => '327','復興區' => '336'),
            '新竹市' => array('東區' => '300','北區' => '300','香山區' => '300'),
            '新竹縣' => array('竹北市' => '302','竹東鎮' => '310','新埔鎮' => '305','關西鎮' => '306','湖口鄉' => '303','新豐鄉' => '304','芎林鄉' => '307','橫山鄉' => '312','北埔鄉' => '314','寶山鄉' => '308','峨眉鄉' => '315','尖石鄉' => '313','五峰鄉' => '311'),
            '苗栗縣' => array('苗栗市' => '360','頭份市' => '351','竹南鎮' => '350','後龍鎮' => '356','通霄鎮' => '357','苑裡鎮' => '358','卓蘭鎮' => '369','造橋鄉' => '361','西湖鄉' => '368','頭屋鄉' => '362','公館鄉' => '363','銅鑼鄉' => '366','三義鄉' => '367','大湖鄉' => '364','獅潭鄉' => '354','三灣鄉' => '352','南庄鄉' => '353','泰安鄉' => '365'),
            '台中市' => array('中區' => '400','東區' => '401','南區' => '402','西區' => '403','北區' => '404','西屯區' => '407','南屯區' => '408','北屯區' => '406','豐原區' => '420','大里區' => '412','太平區' => '411','清水區' => '436','沙鹿區' => '433','大甲區' => '437','東勢區' => '423','梧棲區' => '435','烏日區' => '414','神岡區' => '429','大肚區' => '432','大雅區' => '428','后里區' => '421','霧峰區' => '413','潭子區' => '427','龍井區' => '434','外埔區' => '438','和平區' => '424','石岡區' => '422','大安區' => '439','新社區' => '426'),
            '彰化縣' => array('彰化市' => '500','員林市' => '510','和美鎮' => '508','鹿港鎮' => '505','溪湖鎮' => '514','二林鎮' => '526','田中鎮' => '520','北斗鎮' => '521','花壇鄉' => '503','芬園鄉' => '502','大村鄉' => '515','永靖鄉' => '512','伸港鄉' => '509','線西鄉' => '507','福興鄉' => '506','秀水鄉' => '504','埔心鄉' => '513','埔鹽鄉' => '516','大城鄉' => '527','芳苑鄉' => '528','竹塘鄉' => '525','社頭鄉' => '511','二水鄉' => '530','田尾鄉' => '522','埤頭鄉' => '523','溪州鄉' => '524'),
            '南投縣' => array('南投市' => '540','埔里鎮' => '545','草屯鎮' => '542','竹山鎮' => '557','集集鎮' => '552','名間鄉' => '551','鹿谷鄉' => '558','中寮鄉' => '541','魚池鄉' => '555','國姓鄉' => '544','水里鄉' => '553','信義鄉' => '556','仁愛鄉' => '546'),
            '雲林縣' => array('斗六市' => '640','斗南鎮' => '630','虎尾鎮' => '632','西螺鎮' => '648','土庫鎮' => '633','北港鎮' => '651','林內鄉' => '643','古坑鄉' => '646','大埤鄉' => '631','莿桐鄉' => '647','褒忠鄉' => '634','二崙鄉' => '649','崙背鄉' => '637','麥寮鄉' => '638','臺西鄉' => '636','東勢鄉' => '635','元長鄉' => '655','四湖鄉' => '654','口湖鄉' => '653','水林鄉' => '652'),
            '嘉義市' => array('東區' => '600','西區' => '600'),
            '嘉義縣' => array('太保市' => '612','朴子市' => '613','布袋鎮' => '625','大林鎮' => '622','民雄鄉' => '621','溪口鄉' => '623','新港鄉' => '616','六腳鄉' => '615','東石鄉' => '614','義竹鄉' => '624','鹿草鄉' => '611','水上鄉' => '608','中埔鄉' => '606','竹崎鄉' => '604','梅山鄉' => '603','番路鄉' => '602','大埔鄉' => '607','阿里山鄉' => '605'),
            '台南市' => array('中西區' => '700','東區' => '701','南區' => '702','北區' => '704','安平區' => '708','安南區' => '709','永康區' => '710','歸仁區' => '711','新化區' => '712','左鎮區' => '713','玉井區' => '714','楠西區' => '715','南化區' => '716','仁德區' => '717','關廟區' => '718','龍崎區' => '719','官田區' => '720','麻豆區' => '721','佳里區' => '722','西港區' => '723','七股區' => '724','將軍區' => '725','學甲區' => '726','北門區' => '727','新營區' => '730','後壁區' => '731','白河區' => '732','東山區' => '733','六甲區' => '734','下營區' => '735','柳營區' => '736','鹽水區' => '737','善化區' => '741','大內區' => '742','山上區' => '743','新市區' => '744','安定區' => '745'),
            '高雄市' => array('楠梓區' => '811','左營區' => '813','鼓山區' => '804','三民區' => '807','鹽埕區' => '803','前金區' => '801','新興區' => '800','苓雅區' => '802','前鎮區' => '806','旗津區' => '805','小港區' => '812','鳳山區' => '830','大寮區' => '831','鳥松區' => '833','林園區' => '832','仁武區' => '814','大樹區' => '840','大社區' => '815','岡山區' => '820','路竹區' => '821','橋頭區' => '825','梓官區' => '826','彌陀區' => '827','永安區' => '828','燕巢區' => '824','田寮區' => '823','阿蓮區' => '822','茄萣區' => '852','湖內區' => '829','旗山區' => '842','美濃區' => '843','內門區' => '845','杉林區' => '846','甲仙區' => '847','六龜區' => '844','茂林區' => '851','桃源區' => '848','那瑪夏區' => '849'),
            '屏東縣' => array('屏東市' => '900','潮州鎮' => '920','東港鎮' => '928','恆春鎮' => '946','萬丹鄉' => '913','長治鄉' => '908','麟洛鄉' => '909','九如鄉' => '904','里港鄉' => '905','鹽埔鄉' => '907','高樹鄉' => '906','萬巒鄉' => '923','內埔鄉' => '912','竹田鄉' => '911','新埤鄉' => '925','枋寮鄉' => '940','新園鄉' => '932','崁頂鄉' => '924','林邊鄉' => '927','南州鄉' => '926','佳冬鄉' => '931','琉球鄉' => '929','車城鄉' => '944','滿州鄉' => '947','枋山鄉' => '941','霧台鄉' => '902','瑪家鄉' => '903','泰武鄉' => '921','來義鄉' => '922','春日鄉' => '942','獅子鄉' => '943','牡丹鄉' => '945','三地門鄉' => '901'),
            '宜蘭縣' => array('宜蘭市' => '260','羅東鎮' => '265','蘇澳鎮' => '270','頭城鎮' => '261','礁溪鄉' => '262','壯圍鄉' => '263','員山鄉' => '264','冬山鄉' => '269','五結鄉' => '268','三星鄉' => '266','大同鄉' => '267','南澳鄉' => '272'),
            '花蓮縣' => array('花蓮市' => '970','鳳林鎮' => '975','玉里鎮' => '981','新城鄉' => '971','吉安鄉' => '973','壽豐鄉' => '974','光復鄉' => '976','豐濱鄉' => '977','瑞穗鄉' => '978','富里鄉' => '983','秀林鄉' => '972','萬榮鄉' => '979','卓溪鄉' => '982'),
            '台東縣' => array('台東市' => '950','成功鎮' => '961','關山鎮' => '956','卑南鄉' => '954','鹿野鄉' => '955','池上鄉' => '958','東河鄉' => '959','長濱鄉' => '962','太麻里鄉' => '963','大武鄉' => '965','綠島鄉' => '951','海端鄉' => '957','延平鄉' => '953','金峰鄉' => '964','達仁鄉' => '966','蘭嶼鄉' => '952')
        );
    }

    private function get_taiwan_island_data() {
        return array(
            '澎湖縣' => array('馬公市' => '880','湖西鄉' => '885','白沙鄉' => '884','西嶼鄉' => '881','望安鄉' => '882','七美鄉' => '883'),
            '金門縣' => array('金城鎮' => '893','金湖鎮' => '891','金沙鎮' => '890','金寧鄉' => '892','烈嶼鄉' => '894','烏坵鄉' => '896'),
            '連江縣' => array('南竿鄉' => '209','北竿鄉' => '210','莒光鄉' => '211','東引鄉' => '212')
        );
    }

    public function enqueue_taiwan_address_assets() {
        if (!is_checkout() || is_order_received_page()) {
            return;
        }

        $enable_island = get_option('wu_woo_enable_island_shipping', false);

        wp_localize_script('jquery', 'wuTaiwanAddress', array(
            'enableIsland' => $enable_island,
            'mainland' => array(
                'cities' => $this->get_taiwan_mainland_cities(),
                'data' => $this->get_taiwan_mainland_data()
            ),
            'island' => array(
                'cities' => $this->get_taiwan_island_cities(),
                'data' => $this->get_taiwan_island_data()
            )
        ));

        wp_add_inline_script('jquery', $this->get_taiwan_address_js());
    }

    private function get_taiwan_address_js() {
        return "
jQuery(document).ready(function($) {
    var billingAddressRows = '#billing_country_field,#billing_state_field,#billing_city_field,#billing_postcode_field,#billing_address_1_field,#billing_address_2_field,#billing_region_type_field';
    $('<style>.wutm-tw-different '+billingAddressRows.split(',').join(',.wutm-tw-different ')+'{display:none!important}</style>').appendTo('head');
    function toggleBillingAddress(){
        var different=$('#ship-to-different-address-checkbox').is(':checked');
        $(document.body).toggleClass('wutm-tw-different',different);
        $(billingAddressRows).each(function(){
            var row=$(this);if(row.data('wutm-required')===undefined){var baseline=row.find('[data-wutm-required]').first().attr('data-wutm-required');row.data('wutm-required',baseline===undefined?row.hasClass('validate-required'):baseline==='1');}
            row.toggleClass('validate-required',!different&&!!row.data('wutm-required')).removeClass('woocommerce-invalid woocommerce-invalid-required-field');
            row.find('input,select').prop('required',!different&&!!row.data('wutm-required')).attr('aria-required',different?'false':(row.data('wutm-required')?'true':'false'));
        });
    }
    $(document.body).on('change','#ship-to-different-address-checkbox',toggleBillingAddress).on('updated_checkout',toggleBillingAddress);
    toggleBillingAddress();
    var addressData = wuTaiwanAddress;
    var isUpdating = false;
    var currentRegion = 'mainland';
    var enableIsland = addressData.enableIsland;
    var updateTimer = null;

    var postcodeIndex = {
        mainland: {},
        island: {}
    };

    $.each(['mainland', 'island'], function(idx, region) {
        $.each(addressData[region].data, function(city, districts) {
            $.each(districts, function(district, postcode) {
                if (!postcodeIndex[region][postcode]) {
                    postcodeIndex[region][postcode] = [];
                }
                postcodeIndex[region][postcode].push({city: city, district: district});
            });
        });
    });

    function updateCitiesByRegion(prefix, selectedCity, selectedDistrict) {
        var regionType = enableIsland ? $('#' + prefix + '_region_type').val() || 'mainland' : 'mainland';
        var \$city = $('#' + prefix + '_state');

        selectedCity = selectedCity || \$city.val();
        selectedDistrict = selectedDistrict || $('#' + prefix + '_city').val();

        \$city.empty();
        $('#' + prefix + '_city').empty().append('<option value=\"\">請先選擇縣市</option>');

        if (regionType && addressData[regionType]) {
            currentRegion = regionType;
            $.each(addressData[regionType].cities, function(key, city) {
                \$city.append('<option value=\"' + city + '\">' + city + '</option>');
            });
        }

        if (selectedCity) {
            \$city.val(selectedCity);
            updateDistricts(prefix, selectedDistrict);
        }

        triggerShippingUpdate(prefix);
    }

    function updateDistricts(prefix, selectedDistrict) {
        var regionType = enableIsland ? $('#' + prefix + '_region_type').val() || 'mainland' : 'mainland';
        var city = $('#' + prefix + '_state').val();
        var \$district = $('#' + prefix + '_city');

        \$district.empty().append('<option value=\"\">請選擇鄉鎮市區</option>');

        if (city && addressData[regionType] && addressData[regionType].data[city]) {
            $.each(addressData[regionType].data[city], function(district, postcode) {
                var selected = (district === selectedDistrict) ? ' selected' : '';
                \$district.append('<option value=\"' + district + '\"' + selected + '>' + district + '</option>');
            });
        }
    }

    function updatePostcode(prefix) {
        var regionType = enableIsland ? $('#' + prefix + '_region_type').val() || 'mainland' : 'mainland';
        var city = $('#' + prefix + '_state').val();
        var district = $('#' + prefix + '_city').val();

        if (city && district && addressData[regionType] && addressData[regionType].data[city] && addressData[regionType].data[city][district]) {
            var postcode = addressData[regionType].data[city][district];
            var \$postcodeField = $('#' + prefix + '_postcode');
            \$postcodeField.val(postcode);
            triggerShippingUpdate(prefix);
        }
    }

    function triggerShippingUpdate(prefix) {
        clearTimeout(updateTimer);
        updateTimer = setTimeout(function() {
            $(document.body).trigger('update_checkout');
        }, 300);
    }

    function updateAddressByPostcode(prefix, postcode) {
        if (!postcode || postcode.length < 3) return;

        var found = null;
        var foundRegion = null;

        $.each(['mainland', 'island'], function(idx, region) {
            if (postcodeIndex[region][postcode] && postcodeIndex[region][postcode].length > 0) {
                found = postcodeIndex[region][postcode][0];
                foundRegion = region;
                return false;
            }
        });

        if (found) {
            isUpdating = true;

            if (enableIsland && foundRegion) {
                $('#' + prefix + '_region_type').val(foundRegion);
                updateCitiesByRegion(prefix);
            }

            $('#' + prefix + '_state').val(found.city);
            updateDistricts(prefix, found.district);
            $('#' + prefix + '_city').val(found.district);

            triggerShippingUpdate(prefix);

            isUpdating = false;
        }
    }

    if (enableIsland) {
        $(document.body).on('change', '#billing_region_type, #shipping_region_type', function() {
            if (isUpdating) return;
            isUpdating = true;
            var prefix = $(this).attr('id').replace('_region_type', '');
            updateCitiesByRegion(prefix, '', '');
            isUpdating = false;
        });
    }

    $(document.body).on('change', '#billing_state, #shipping_state', function() {
        if (isUpdating) return;
        isUpdating = true;
        var prefix = $(this).attr('id').replace('_state', '');
        updateDistricts(prefix, '');
        isUpdating = false;
    });

    $(document.body).on('change', '#billing_city, #shipping_city', function() {
        if (isUpdating) return;
        isUpdating = true;
        var prefix = $(this).attr('id').replace('_city', '');
        updatePostcode(prefix);
        isUpdating = false;
    });

    $(document.body).on('blur', '#billing_postcode, #shipping_postcode', function() {
        if (isUpdating) return;
        var prefix = $(this).attr('id').replace('_postcode', '');
        var postcode = $(this).val().trim();
        if (postcode.length >= 3) {
            isUpdating = true;
            updateAddressByPostcode(prefix, postcode);
            isUpdating = false;
        }
    });

    $(document.body).on('updated_checkout', function() {
        var billingCity = $('#billing_state').val();
        var billingDistrict = $('#billing_city').val();
        if (billingCity && billingDistrict) {
            updateDistricts('billing', billingDistrict);
        }

        if ($('#ship-to-different-address-checkbox').is(':checked')) {
            var shippingCity = $('#shipping_state').val();
            var shippingDistrict = $('#shipping_city').val();
            if (shippingCity && shippingDistrict) {
                updateDistricts('shipping', shippingDistrict);
            }
        }
    });

    var initialBillingState = $('#billing_state').val();
    var initialBillingDistrict = $('#billing_city').val();
    updateCitiesByRegion('billing', initialBillingState, initialBillingDistrict);

    if ($('#ship-to-different-address-checkbox').is(':checked')) {
        var initialShippingState = $('#shipping_state').val();
        var initialShippingDistrict = $('#shipping_city').val();
        updateCitiesByRegion('shipping', initialShippingState, initialShippingDistrict);
    }
});
        ";
    }

    /**
     * Keep saved account values when a checkout refresh briefly submits an
     * empty dynamic select. This prevents false required-field errors while
     * still requiring genuinely missing address information.
     */
    public function preserve_saved_billing_fields($data) {
        if (!is_array($data) || !function_exists('WC') || !WC()->customer) {
            return $data;
        }

        foreach (array('billing', 'shipping') as $prefix) {
            foreach (array('state', 'city', 'postcode', 'address_1') as $field) {
                $key = $prefix . '_' . $field;
                if (!empty($data[$key])) continue;
                $getter = 'get_' . $prefix . '_' . $field;
                if (!is_callable(array(WC()->customer, $getter))) continue;
                $saved = (string) WC()->customer->{$getter}();
                if ($saved !== '') $data[$key] = $saved;
            }
            $country_key = $prefix . '_country';
            $data[$country_key] = 'TW';
        }

        return $data;
    }


    public function admin_page() {
        if (!current_user_can('manage_options')) wp_die('您沒有管理此設定的權限。');
        $group = $this->settings_group();
        $bulk_action = isset($_POST['wutm_visibility_bulk']) ? sanitize_key(wp_unslash($_POST['wutm_visibility_bulk'])) : '';
        if (isset($_POST['submit']) || in_array($bulk_action, array('enable', 'disable'), true)) {
            check_admin_referer($group . '-options');
            if ($this->mode === 'commerce') {
                do_action('wutm_wc_save_invoice_settings');
            }
            $options = array_keys($this->fields());
            if ($this->mode === 'visibility') $options = array_merge($options, array_keys($this->admin_visibility_options()));
            foreach ($options as $option) {
                $value = $bulk_action === 'enable' ? 1 : ($bulk_action === 'disable' ? 0 : (isset($_POST[$option]) && $_POST[$option] === '1' ? 1 : 0));
                update_option($option, $value);
            }
            if ($this->mode === 'shipping' || $this->mode === 'commerce') {
                foreach (array('wu_woo_711_shipping_cost','wu_woo_711_free_shipping_threshold') as $option) {
                    if (isset($_POST[$option]) && is_scalar($_POST[$option])) update_option($option, max(0, intval($_POST[$option])));
                }
                WC_Cache_Helper::get_transient_version('shipping', true);
            }
            echo '<div class="notice notice-success"><p>設定已儲存。新設定於下次載入頁面生效。</p></div>';
        }
        echo '<div class="wrap' . (in_array($this->mode, array('commerce', 'shipping'), true) ? ' wutm-shipping-admin' : '') . '">';
        if (in_array($this->mode, array('commerce', 'shipping'), true)) echo '<style>.wutm-shipping-admin{max-width:1080px}.wutm-shipping-admin>form{margin-top:20px;padding:22px 26px;border:1px solid #dcdcde;border-radius:12px;background:#fff}.wutm-shipping-admin .form-table th{width:230px}.wutm-shipping-guide{margin-top:16px;padding:16px 18px;border-left:4px solid #2271b1;border-radius:4px;background:#f6f7f7}.wutm-shipping-guide h3{margin:0 0 8px}.wutm-shipping-guide ul{margin:0 0 14px 20px;list-style:disc}.wutm-shipping-guide li{margin:6px 0}@media(max-width:782px){.wutm-shipping-admin>form{padding:16px}.wutm-shipping-admin .form-table th{width:auto}}</style>';
        echo '<h1>' . esc_html($this->page_title()) . '</h1>';
        if ($this->mode === 'commerce') echo '<p>結帳、商品與運送設定集中於此；原有台灣地址、離島配送及 7-11 運送區域設定會保留。每項功能可單獨調整。</p>';
        if ($this->mode === 'shipping') echo '<p>啟用需要的運送工具後，再到各 WooCommerce 運送區域調整 7-11 的個別運費與門市選擇方式。停用本卡片即可停止載入這些功能。</p>';
        echo '<form method="post">';
        wp_nonce_field($group . '-options');
        if ($this->mode === 'visibility') {
            echo '<p><button type="submit" class="button button-primary" name="wutm_visibility_bulk" value="enable">一鍵開啟所有設定</button> ';
            echo '<button type="submit" class="button" name="wutm_visibility_bulk" value="disable">一鍵關閉所有設定</button></p>';
        }
        do_settings_sections($group);
        submit_button();
        echo '</form></div>';
    }

    private function display_wc_status() {
        echo '<table class="widefat">';
        echo '<tr><th>WooCommerce 版本</th><td>' . esc_html(WC()->version) . '</td></tr>';
        echo '<tr><th>WordPress 版本</th><td>' . esc_html(get_bloginfo('version')) . '</td></tr>';
        echo '<tr><th>PHP 版本</th><td>' . esc_html(phpversion()) . '</td></tr>';

        $theme = wp_get_theme();
        echo '<tr><th>主題</th><td>' . esc_html($theme->get('Name')) . '</td></tr>';
        echo '</table>';
    }
}

/**
 * 7-11 超商取貨運送方式類別
 */
if (!class_exists('WC_Seven_Eleven_Pickup')) {
    class WC_Seven_Eleven_Pickup extends WC_Shipping_Method {

        public $cost = 60;
        public $free_shipping_threshold = 0;
        public $select_mode = 'manual';
        public $merchant_id = '';

        public function __construct($instance_id = 0) {
            $this->id = 'seven_eleven_pickup';
            $this->instance_id = absint($instance_id);
            $this->method_title = '7-11 超商物流';
            $this->method_description = '提供 7-11 超商取貨，可選擇手動填寫門市或串接綠界電子地圖。';
            $this->supports = array(
                'shipping-zones',
                'instance-settings',
                'instance-settings-modal',
            );
            $this->init();
        }

        public function init() {
            $this->init_form_fields();
            $this->init_settings();
            $this->enabled = $this->get_option('enabled', 'yes');
            $this->title = $this->get_option('title', '7-11 超商取貨');
            $this->cost = max(0, (float) $this->get_option('cost', get_option('wu_woo_711_shipping_cost', 60)));
            $this->free_shipping_threshold = max(0, (float) $this->get_option('free_shipping_threshold', get_option('wu_woo_711_free_shipping_threshold', 0)));
            $this->select_mode = $this->get_option('select_mode', 'manual') === 'map' ? 'map' : 'manual';
            $this->merchant_id = preg_replace('/\D+/', '', (string) $this->get_option('merchant_id', ''));
            add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'process_admin_options'));
        }

        public function init_form_fields() {
            $this->instance_form_fields = array(
                'title' => array(
                    'title' => '結帳顯示名稱',
                    'type' => 'text',
                    'default' => '7-11 超商取貨',
                    'desc_tip' => true,
                    'description' => '顧客在結帳頁看到的運送方式名稱。',
                ),
                'cost' => array(
                    'title' => '運費',
                    'type' => 'price',
                    'default' => (string) get_option('wu_woo_711_shipping_cost', 60),
                    'description' => '此運送區域的 7-11 取貨運費。',
                ),
                'free_shipping_threshold' => array(
                    'title' => '免運門檻',
                    'type' => 'price',
                    'default' => (string) get_option('wu_woo_711_free_shipping_threshold', 0),
                    'description' => '商品金額扣除折價券與新會員優惠後的小計（不含運費及稅）達此金額時免運；填 0 表示不啟用。',
                ),
                'select_mode' => array(
                    'title' => '門市選擇方式',
                    'type' => 'select',
                    'default' => 'manual',
                    'options' => array(
                        'manual' => '買家手動填寫',
                        'map' => '綠界 7-11 電子地圖',
                    ),
                    'description' => '手動模式由買家填寫店號、店名及地址；電子地圖模式由地圖自動帶回完整資料。',
                ),
                'merchant_id' => array(
                    'title' => 'MerchantID',
                    'type' => 'text',
                    'default' => '',
                    'description' => '僅電子地圖模式使用。留空會使用綠界測試商店代號 2000132；正式營運請填入自己的綠界 MerchantID。',
                    'custom_attributes' => array('inputmode' => 'numeric'),
                ),
            );
        }

        public function calculate_shipping($package = array()) {
            if (isset($package['destination']['country']) && $package['destination']['country'] !== 'TW') {
                return;
            }

            $cost = $this->cost;
            $free_threshold = $this->free_shipping_threshold;

            $cart_total = function_exists('wutm_fs_cart_subtotal') ? wutm_fs_cart_subtotal() : (WC()->cart ? (float) WC()->cart->get_cart_contents_total() : 0);
            if (!function_exists('wutm_fs_cart_subtotal') && function_exists('wutm_pfs_threshold')) $cart_total=wutm_pfs_threshold($cart_total);

            if ($free_threshold > 0 && $cart_total >= $free_threshold) {
                $cost = 0;
            }

            $this->add_rate(array(
                'id'    => $this->get_rate_id(),
                'label' => $this->title . ($cost == 0 ? '（免運）' : ''),
                'cost'  => $cost,
                'package' => $package,
            ));
        }
    }
}

