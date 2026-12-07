<?php
defined('ABSPATH') || exit;

final class WUTM_Manual_Invoice {
    public static function register(array $settings): void {
        if (is_admin()) {
            require_once __DIR__ . '/admin.php';
            WUTM_Manual_Invoice_Admin::register($settings);
        }
        if ($settings['account']) {
            add_action('woocommerce_order_details_after_order_table', [self::class, 'account']);
        }
        if ($settings['email']) {
            add_action('woocommerce_email_order_meta', [self::class, 'email'], 20, 4);
        }
        if ($settings['export'] && is_admin() && wutm_is_enabled('order-report-export')) {
            require_once __DIR__ . '/export.php';
            WUTM_Manual_Invoice_Export::register();
        }
        add_action('woocommerce_delete_order', [self::class, 'delete_history']);
    }

    public static function delete_history(int $id): void {
        require_once __DIR__ . '/repository.php';
        WUTM_Manual_Invoice_Repository::delete_history($id);
    }

    public static function account($order): void {
        if (!$order instanceof WC_Order || !is_account_page() || !is_wc_endpoint_url('view-order')
            || !is_user_logged_in() || (int) $order->get_customer_id() !== get_current_user_id()
            || !current_user_can('view_order', $order->get_id())) {
            return;
        }
        self::customer_details($order, false);
    }

    public static function email($order, $sent_to_admin, $plain_text, $email): void {
        $allowed = ['customer_on_hold_order', 'customer_processing_order', 'customer_completed_order',
            'customer_refunded_order', 'customer_invoice', 'customer_note'];
        if (!$sent_to_admin && $order instanceof WC_Order && $email instanceof WC_Email
            && in_array($email->id, $allowed, true)) {
            self::customer_details($order, (bool) $plain_text);
        }
    }

    private static function customer_details(WC_Order $order, bool $plain): void {
        require_once __DIR__ . '/service.php';
        // Read only the public fields from this order.
        $keys = WUTM_Manual_Invoice_Service::META;
        $status = $order->get_meta($keys['status']);
        if (!in_array($status, ['issued', 'void', 'exempt'], true)) {
            return;
        }
        $parts = array_filter([
            WUTM_Manual_Invoice_Service::STATUS[$status],
            $order->get_meta($keys['number']),
            $order->get_meta($keys['date']),
        ], 'is_string');
        $text = implode(' ／ ', array_filter($parts, 'strlen'));
        if ($plain) {
            echo "\n" . '發票資訊　' . wp_strip_all_tags($text) . "\n";
        } else {
            echo '<p><strong>發票資訊</strong>　' . esc_html($text) . '</p>';
        }
    }
}
