<?php
defined('ABSPATH') || exit;

final class WUTM_Manual_Invoice_Export {
    const FIELDS = [
        'number' => ['發票號碼', 'code'],
        'status' => ['發票狀態', 'text'],
        'date' => ['發票開立日期', 'text'],
        'type' => ['發票類型', 'text'],
        'tax_id' => ['統一編號', 'code'],
        'company' => ['公司名稱', 'text'],
        'carrier' => ['手機載具', 'code'],
        'donation' => ['捐贈碼', 'code'],
        'note' => ['發票內部備註', 'text'],
    ];
    const PRIVATE_FIELDS = ['tax_id', 'company', 'carrier', 'donation', 'note'];

    public static function register(): void {
        add_filter('wutm_order_report_field_definitions', [self::class, 'definitions']);
        add_filter('wutm_order_report_invoice_value', [self::class, 'value'], 10, 3);
    }

    public static function definitions(array $definitions): array {
        if (!WUTM_Manual_Invoice_Admin::allowed()) {
            return $definitions;
        }
        foreach (self::FIELDS as $key => [$label, $type]) {
            if (in_array($key, self::PRIVATE_FIELDS, true) && !current_user_can('manage_options')) {
                continue;
            }
            $definitions['wutm_mi_' . $key] = ['label' => $label, 'type' => $type, 'level' => 'order'];
        }
        return $definitions;
    }

    public static function value(string $value, string $key, $order): string {
        if (!$order instanceof WC_Order || !WUTM_Manual_Invoice_Admin::can_edit($order->get_id())) {
            return '';
        }
        $key = substr($key, strlen('wutm_mi_'));
        if (!isset(self::FIELDS[$key]) || (in_array($key, self::PRIVATE_FIELDS, true) && !current_user_can('manage_options'))) {
            return '';
        }
        require_once __DIR__ . '/service.php';
        if (isset(WUTM_Manual_Invoice_Service::CHECKOUT[$key])) {
            return WUTM_Manual_Invoice_Service::checkout($order, $key);
        }
        $value = WUTM_Manual_Invoice_Service::field($order, $key);
        if ($key === 'status') {
            return WUTM_Manual_Invoice_Service::STATUS[$value ?: 'pending'] ?? '';
        }
        return $value;
    }
}
