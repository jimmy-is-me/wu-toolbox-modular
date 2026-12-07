<?php
defined('ABSPATH') || exit;

final class WUTM_Manual_Invoice_Settings {
    const OPTION = 'wutm_manual_invoice_settings';
    const PAGE = 'wutm-manual-invoice';

    const FIELDS = [
        'enabled' => ['啟用手動發票管理', false],
        'number' => ['訂單列表顯示發票號碼', true],
        'status' => ['訂單列表顯示發票狀態', true],
        'date' => ['訂單列表顯示發票開立日期', true],
        'quick' => ['啟用 AJAX 快速編輯', true],
        'format' => ['啟用台灣統一發票格式驗證', true],
        'duplicates' => ['啟用重複發票檢查', true],
        'account' => ['會員中心顯示發票資訊', false],
        'email' => ['顧客訂單通知信顯示發票資訊', false],
        'export' => ['訂單報表匯出整合', false],
    ];

    public static function get(): array {
        $saved = get_option(self::OPTION, []);
        $defaults = array_map(static function ($field) {
            return $field[1];
        }, self::FIELDS);
        return (is_array($saved) ? $saved : []) + $defaults;
    }

    public static function register(): void {
        if (is_admin()) {
            add_action('wutm_wc_invoice_settings', [self::class, 'render']);
            add_action('wutm_wc_save_invoice_settings', [self::class, 'save']);
        }

        $settings = self::get();
        if ($settings['enabled']) {
            require_once __DIR__ . '/bootstrap.php';
            WUTM_Manual_Invoice::register($settings);
        }
    }

    public static function save(): void {
        if (!current_user_can('manage_options') || !isset($_POST[self::OPTION]) || !is_array($_POST[self::OPTION])) {
            return;
        }
        check_admin_referer('wu_wc_optimization_settings-options');
        $settings = [];
        foreach (self::FIELDS as $key => $field) {
            $settings[$key] = ($_POST[self::OPTION][$key] ?? '') === '1';
        }
        update_option(self::OPTION, $settings, false);
    }

    public static function render(): void {
        $settings = self::get();
        echo '<h4>手動發票管理</h4><p class="description">登錄已在外部處理的發票，並保存異動紀錄。作廢狀態僅用於內部管理。</p>';
        echo '<fieldset><legend class="screen-reader-text">手動發票管理</legend>';
        foreach (self::FIELDS as $key => $field) {
            printf(
                '<label style="display:block;margin:6px 0"><input type="checkbox" name="%s[%s]" value="1" %s> %s</label>',
                esc_attr(self::OPTION),
                esc_attr($key),
                checked(true, (bool) $settings[$key], false),
                esc_html($field[0])
            );
        }
        // Distinguish a submitted set with every checkbox unchecked from an unrelated request.
        echo '<input type="hidden" name="' . esc_attr(self::OPTION) . '[_present]" value="1"></fieldset>';
        if ($settings['enabled']) {
            echo '<p><a class="button" href="' . esc_url(admin_url('admin.php?page=' . self::PAGE)) . '">前往發票管理</a></p>';
        }
    }
}
