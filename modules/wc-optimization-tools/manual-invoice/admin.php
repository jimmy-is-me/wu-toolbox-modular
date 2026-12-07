<?php
defined('ABSPATH') || exit;

final class WUTM_Manual_Invoice_Admin {
    const AJAX = 'wutm_manual_invoice';
    private static $settings;
    private static $screen;
    private static $panel_hook;

    public static function register(array $settings): void {
        self::$settings = $settings;
        add_action('admin_menu', [self::class, 'menu'], 20);
        add_action('current_screen', [self::class, 'screen']);
        add_action('wp_ajax_' . self::AJAX, [self::class, 'ajax']);
    }

    public static function allowed(): bool {
        // Panel access covers all orders and therefore requires the all-orders capabilities.
        return current_user_can('manage_woocommerce') && current_user_can('edit_shop_orders')
            && current_user_can('edit_others_shop_orders') && current_user_can('read_private_shop_orders');
    }

    public static function can_edit(int $id): bool {
        return self::allowed() && current_user_can('edit_shop_order', $id);
    }

    public static function menu(): void {
        if (self::allowed()) {
            self::$panel_hook = add_submenu_page(
                'wu-toolbox-modular', '發票管理', '發票管理', 'manage_woocommerce',
                WUTM_Manual_Invoice_Settings::PAGE, [self::class, 'panel']
            );
        }
    }

    public static function screen($screen): void {
        if (!self::allowed()) {
            return;
        }
        $hpos = $screen->id === 'woocommerce_page_wc-orders';
        $hpos_edit = $hpos && self::request($_GET, 'action') === 'edit';
        $legacy_edit = $screen->id === 'shop_order' && $screen->base === 'post'
            && self::request($_GET, 'action') === 'edit';
        if (($hpos && !$hpos_edit) || $screen->id === 'edit-shop_order') {
            self::$screen = 'list';
            require_once __DIR__ . '/order-list.php';
            WUTM_Manual_Invoice_Order_List::register(self::$settings, $hpos);
        } elseif ($hpos_edit || $legacy_edit) {
            self::$screen = 'detail';
            add_action('woocommerce_admin_order_data_after_order_details', [self::class, 'detail'], 30);
        } elseif (self::$panel_hook && $screen->id === self::$panel_hook) {
            self::$screen = 'panel';
        }
        if (self::$screen) {
            add_action('admin_enqueue_scripts', [self::class, 'assets']);
            add_action('admin_footer', [self::class, 'dialog']);
        }
    }

    public static function assets(): void {
        $dir = 'modules/wc-optimization-tools/manual-invoice/';
        wp_enqueue_style('wutm-manual-invoice', WUTM_URL . $dir . 'admin.css', [], WUTM_VERSION);
        wp_enqueue_script('wutm-manual-invoice', WUTM_URL . $dir . 'admin.js', [], WUTM_VERSION, true);
    }

    public static function request(array $source, string $key): string {
        return isset($source[$key]) && is_string($source[$key]) ? wp_unslash($source[$key]) : '';
    }

    public static function button(int $id, string $mode = 'edit'): void {
        if (self::can_edit($id)) {
            printf(
                ' <button type="button" class="button button-small wutm-mi-open" data-wutm-mi-id="%d" data-wutm-mi-mode="%s">%s</button>',
                $id, esc_attr($mode), $mode === 'history' ? '異動紀錄' : '快速編輯發票'
            );
        }
    }

    public static function copy(string $number): void {
        if ($number !== '') {
            echo ' <button type="button" class="button button-small wutm-mi-copy">複製</button>';
        }
    }

    public static function detail($order): void {
        if (!$order instanceof WC_Order || !self::can_edit($order->get_id())) {
            return;
        }
        require_once __DIR__ . '/service.php';
        echo '<div class="wutm-mi-editor wutm-mi-detail" data-wutm-mi-order="' . esc_attr((string) $order->get_id()) . '">';
        echo '<h3>手動發票管理</h3>';
        self::readonly_order($order);
        self::editor(WUTM_Manual_Invoice_Service::state($order), WUTM_Manual_Invoice_Service::providers($order), 'detail');
        self::button($order->get_id(), 'history');
        echo '</div>';
    }

    private static function readonly_order(WC_Order $order): void {
        echo '<dl class="wutm-mi-readonly"><div><dt>訂單編號</dt><dd>' . esc_html($order->get_order_number()) . '</dd></div>';
        echo '<div><dt>訂單金額</dt><dd>' . wp_kses_post(wc_price($order->get_total(), ['currency' => $order->get_currency()])) . '</dd></div>';
        foreach (WUTM_Manual_Invoice_Service::CHECKOUT as $key => $definition) {
            $value = WUTM_Manual_Invoice_Service::checkout($order, $key);
            echo '<div><dt>' . esc_html($definition[0]) . '</dt><dd>' . esc_html($value === '' ? '—' : $value) . '</dd></div>';
        }
        echo '</dl>';
    }

    private static function editor(array $state, array $providers, string $context): void {
        // The detail page already has a WooCommerce form. Use a fieldset and a button to avoid nesting forms.
        $author = $state['actor'] ? get_userdata($state['actor']) : false;
        $last = $state['changed_at'] ? get_date_from_gmt($state['changed_at'], 'Y-m-d H:i:s') : '—';
        $actor = $author ? $author->display_name : ($state['actor'] ? '#' . $state['actor'] : '—');
        echo '<p>最後修改人員 <span data-mi-summary="actor">' . esc_html($actor) . '</span>　最後修改時間 <span data-mi-summary="date">' . esc_html($last) . '</span></p>';
        echo '<p class="wutm-mi-provider" ' . ($providers ? '' : 'hidden') . '>';
        if ($providers) {
            echo esc_html('已讀到 ' . implode('、', $providers) . ' 發票號碼，請先確認服務商紀錄。');
        }
        echo '</p>';
        echo '<fieldset class="wutm-mi-fields"' . disabled((bool) $providers, true, false) . '>';
        echo '<legend class="screen-reader-text">手動發票資料</legend>';
        echo '<label>發票號碼<input type="text" data-mi-field="number" maxlength="64" autocomplete="off" placeholder="AB00001234" value="' . esc_attr($state['number']) . '"></label>';
        echo '<label>開立日期<input type="date" data-mi-field="date" value="' . esc_attr($state['date']) . '"></label>';
        echo '<label>發票狀態<select data-mi-field="status">';
        foreach (WUTM_Manual_Invoice_Service::STATUS as $key => $label) {
            echo '<option value="' . esc_attr($key) . '"' . selected($state['status'], $key, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select></label>';
        echo '<label class="wutm-mi-wide">內部備註<textarea data-mi-field="note" rows="3" maxlength="1200">' . esc_textarea($state['note']) . '</textarea></label>';
        echo '<label class="wutm-mi-wide">異動原因<textarea data-mi-field="reason" rows="2" maxlength="400" placeholder="作廢、作廢後重新登錄或共用同張發票時必填"></textarea></label>';
        if (current_user_can('manage_options') && self::$settings['duplicates']) {
            echo '<label class="wutm-mi-wide"><input type="checkbox" data-mi-field="override"> 已確認多筆訂單共用同一張發票</label>';
        }
        echo '<input type="hidden" data-mi-field="revision" value="' . esc_attr((string) $state['revision']) . '">';
        echo '<div class="wutm-mi-wide"><button type="button" class="button button-primary wutm-mi-save">儲存發票資訊</button>';
        if ($context === 'detail') {
            echo ' <button type="button" class="button wutm-mi-reload">重新載入</button>';
        }
        echo '</div></fieldset><p class="wutm-mi-message" role="status" aria-live="polite"></p>';
    }

    public static function dialog(): void {
        require_once __DIR__ . '/service.php';
        echo '<div id="wutm-mi-config" hidden data-url="' . esc_url(admin_url('admin-ajax.php')) . '" data-nonce="' . esc_attr(wp_create_nonce(self::AJAX)) . '" data-action="' . esc_attr(self::AJAX) . '"></div>';
        echo '<dialog id="wutm-mi-dialog" aria-labelledby="wutm-mi-dialog-title"><div class="wutm-mi-dialog-heading">';
        echo '<h2 id="wutm-mi-dialog-title">手動發票管理</h2><button type="button" class="button wutm-mi-close">關閉</button></div>';
        echo '<p class="wutm-mi-dialog-feedback" role="status"></p>';
        echo '<div class="wutm-mi-editor" data-wutm-mi-order="0" hidden>';
        self::editor(WUTM_Manual_Invoice_Service::empty_state(), [], 'dialog');
        echo '</div><div class="wutm-mi-history" hidden><div class="wutm-mi-history-items"></div>';
        echo '<p><button type="button" class="button wutm-mi-more" hidden>顯示較早紀錄</button></p></div></dialog>';
    }

    private static function payload(array $state, array $providers): array {
        $author = $state['actor'] ? get_userdata($state['actor']) : false;
        return [
            'state' => $state,
            'label' => WUTM_Manual_Invoice_Service::STATUS[$state['status']] ?? '',
            'changed' => $state['changed_at'] ? get_date_from_gmt($state['changed_at'], 'Y-m-d H:i:s') : '—',
            'actor' => $author ? $author->display_name : ($state['actor'] ? '#' . $state['actor'] : '—'),
            'provider' => $providers ? '已讀到 ' . implode('、', $providers) . ' 發票號碼，請先確認服務商紀錄。' : '',
        ];
    }

    public static function ajax(): void {
        if (!check_ajax_referer(self::AJAX, 'nonce', false)) {
            wp_send_json_error(['message' => '工作階段已過期，請重新載入頁面。'], 403);
        }
        $id = absint(self::request($_POST, 'order_id'));
        if (!$id || !self::can_edit($id)) {
            wp_send_json_error(['message' => '您沒有操作此訂單的權限。'], 403);
        }
        $order = wc_get_order($id);
        if (!$order instanceof WC_Order || $order->get_type() !== 'shop_order'
            || $order->has_status(['trash', 'auto-draft', 'draft', 'checkout-draft'])) {
            wp_send_json_error(['message' => '找不到可編輯的訂單。'], 404);
        }

        require_once __DIR__ . '/service.php';
        require_once __DIR__ . '/repository.php';
        $operation = self::request($_POST, 'operation');
        try {
            if ($operation === 'history') {
                $history = WUTM_Manual_Invoice_Repository::history($id, absint(self::request($_POST, 'before')));
                foreach ($history['entries'] as &$entry) {
                    $entry['after'] = self::payload($entry['after'], []);
                    $entry['before_label'] = WUTM_Manual_Invoice_Service::STATUS[$entry['before']['status']] ?? '';
                }
                unset($entry);
                wp_send_json_success($history);
            }
            if ($operation === 'read') {
                wp_send_json_success(self::payload(
                    WUTM_Manual_Invoice_Service::state($order),
                    WUTM_Manual_Invoice_Service::providers($order)
                ));
            }
            if ($operation === 'save') {
                $input = [];
                foreach (['number', 'date', 'note', 'reason', 'status'] as $field) {
                    $input[$field] = self::request($_POST, $field);
                }
                $revision = self::request($_POST, 'revision');
                if (!preg_match('/^[0-9]{1,10}$/D', $revision)) {
                    wp_send_json_error(['message' => '發票版本資料無效，請重新載入。'], 422);
                }
                $input['revision'] = (int) $revision;
                $input['override'] = self::request($_POST, 'override') === '1';
                $state = WUTM_Manual_Invoice_Repository::save($id, $input, self::$settings);
                wp_send_json_success(self::payload($state, []));
            }
        } catch (DomainException $error) {
            wp_send_json_error(['message' => $error->getMessage()], $error->getCode());
        } catch (Throwable $error) {
            wp_send_json_error(['message' => '無法完成發票操作，請重新載入並確認資料庫支援與訂單狀態。'], 503);
        }
        wp_send_json_error(['message' => '未知的發票操作。'], 400);
    }

    public static function panel(): void {
        if (!self::allowed()) {
            wp_die('您沒有管理發票的權限。', '', ['response' => 403]);
        }
        require_once __DIR__ . '/order-list.php';
        WUTM_Manual_Invoice_Order_List::panel();
    }
}
