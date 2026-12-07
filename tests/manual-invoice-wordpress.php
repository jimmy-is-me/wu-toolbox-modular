<?php
/** Run with wp eval-file tests/manual-invoice-wordpress.php <legacy|hpos|sync> --user=fixture. */
if (!defined('WP_CLI') || !WP_CLI || getenv('WUTM_MANUAL_INVOICE_INTEGRATION') !== '1'
    || !in_array(DB_NAME, ['invoice_fixture', 'wci_fixture'], true)) {
    throw new RuntimeException('Run manual invoice integration tests against an explicitly enabled disposable database.');
}

require_once WUTM_PATH . 'modules/wc-optimization-tools/manual-invoice/settings.php';
require_once WUTM_PATH . 'modules/wc-optimization-tools/manual-invoice/admin.php';
require_once WUTM_PATH . 'modules/wc-optimization-tools/manual-invoice/bootstrap.php';
require_once WUTM_PATH . 'modules/wc-optimization-tools/manual-invoice/order-list.php';
require_once WUTM_PATH . 'modules/wc-optimization-tools/manual-invoice/export.php';

function wutm_mi_assert($condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function wutm_mi_reject(callable $callback, int $code): void {
    try {
        $callback();
    } catch (DomainException $error) {
        wutm_mi_assert($error->getCode() === $code, 'Unexpected rejection: ' . $error->getMessage());
        return;
    }
    throw new RuntimeException('Expected invoice operation to fail.');
}

function wutm_mi_input(array $overrides = []): array {
    return $overrides + [
        'number' => ' ab-00001234 ', 'date' => '2024-02-29', 'status' => 'issued',
        'note' => "internal \\ finance", 'reason' => '', 'revision' => 0, 'override' => false,
    ];
}

$mode = $args[0] ?? '';
add_filter('pre_wp_mail', '__return_true');
$settings = ['format' => true, 'duplicates' => true, 'quick' => true, 'number' => true, 'status' => true, 'date' => true];
wutm_mi_assert(WUTM_Manual_Invoice_Repository::hpos() === ($mode !== 'legacy'), 'Wrong datastore fixture.');
wutm_mi_assert((get_option('woocommerce_custom_orders_table_data_sync_enabled') === 'yes') === ($mode === 'sync'), 'Wrong sync fixture.');

$admin = get_current_user_id();
wutm_mi_assert($admin > 0 && current_user_can('manage_options'), 'Set a fixture administrator via --user.');
$shop = wp_insert_user(['user_login' => 'wutm-shop-' . wp_generate_password(10, false), 'user_pass' => wp_generate_password(), 'role' => 'shop_manager']);
$customer = wp_insert_user(['user_login' => 'wutm-customer-' . wp_generate_password(10, false), 'user_pass' => wp_generate_password(), 'role' => 'customer']);
$orders = [];

try {
    foreach (range(1, 4) as $index) {
        $order = wc_create_order(['status' => 'pending', 'customer_id' => $customer]);
        wutm_mi_assert($order instanceof WC_Order, 'Could not create temporary WooCommerce order.');
        $orders[] = $order->get_id();
    }

    [$a, $b, $c, $d] = $orders;
    $first = wc_get_order($a);
    $first->update_meta_data('發票類型', '公司');
    $first->update_meta_data('統一編號', '01234567');
    $first->save_meta_data();
    wutm_mi_assert(WUTM_Manual_Invoice_Admin::can_edit($a), 'Administrator cannot edit order.');
    wp_set_current_user($shop);
    wutm_mi_assert(WUTM_Manual_Invoice_Admin::can_edit($a), 'Shop manager cannot edit order.');
    wp_set_current_user($customer);
    wutm_mi_assert(!WUTM_Manual_Invoice_Admin::can_edit($a), 'Customer can edit invoice.');
    wp_set_current_user($admin);

    wutm_mi_reject(static function () use ($a, $settings) {
        WUTM_Manual_Invoice_Repository::save($a, wutm_mi_input(['date' => '2025-02-29']), $settings);
    }, 422);
    wutm_mi_reject(static function () use ($a, $settings) {
        WUTM_Manual_Invoice_Repository::save($a, wutm_mi_input(['number' => 'A00001234']), $settings);
    }, 422);
    // Force the audit write to fail and verify that the order data is untouched.
    global $wpdb;
    $fail_audit = static function (string $sql) use ($wpdb): string {
        return strpos($sql, 'INSERT INTO `' . $wpdb->comments . '`') === 0
            && strpos($sql, WUTM_Manual_Invoice_Repository::AUDIT_TYPE) !== false
            ? 'INSERT INTO wutm_mi_missing_fixture_table VALUES (1)' : $sql;
    };
    add_filter('query', $fail_audit);
    try {
        try {
            WUTM_Manual_Invoice_Repository::save($a, wutm_mi_input(), $settings);
            throw new LogicException('Audit failure did not abort write.');
        } catch (RuntimeException $error) {
            wutm_mi_assert($error->getMessage() === '無法寫入發票異動紀錄。', 'Unexpected audit failure.');
        }
    } finally {
        remove_filter('query', $fail_audit);
    }
    wutm_mi_assert(!WUTM_Manual_Invoice_Repository::history($a, 0)['entries'], 'Failed save left an audit entry.');
    wutm_mi_assert(WUTM_Manual_Invoice_Service::state(wc_get_order($a))['revision'] === 0, 'Failed save changed order.');

    if ($mode === 'sync') {
        $fail_backup = static function ($check, $id, $key) use ($a) {
            return (int) $id === $a && $key === '_wutm_mi_note' ? false : $check;
        };
        add_filter('add_post_metadata', $fail_backup, 10, 3);
        try {
            try {
                WUTM_Manual_Invoice_Repository::save($a, wutm_mi_input(), $settings);
                throw new LogicException('A missing backup record did not abort the transaction.');
            } catch (RuntimeException $error) {
                wutm_mi_assert($error->getMessage() === '無法確認 HPOS 相容模式的發票資料同步。', 'Unexpected backup failure.');
            }
        } finally {
            remove_filter('add_post_metadata', $fail_backup, 10);
        }
        wutm_mi_assert(!WUTM_Manual_Invoice_Repository::history($a, 0)['entries'], 'A failed backup left history.');
        wutm_mi_assert(WUTM_Manual_Invoice_Service::state(wc_get_order($a))['revision'] === 0, 'A failed backup left current meta.');
        wutm_mi_assert(!get_post_meta($a, '_wutm_mi_revision', true), 'A failed backup left mirrored meta.');
    }

    $issued = WUTM_Manual_Invoice_Repository::save($a, wutm_mi_input(), $settings);
    wutm_mi_assert($issued['number'] === 'AB00001234' && $issued['revision'] === 1, 'Normalization or revision failed.');
    wutm_mi_assert($issued === WUTM_Manual_Invoice_Repository::save($a, wutm_mi_input(), $settings), 'Duplicate submission incorrectly created a revision.');
    wutm_mi_assert(count(WUTM_Manual_Invoice_Repository::history($a, 0)['entries']) === 1, 'Duplicate submission appended history.');
    wutm_mi_assert(wc_get_order($a)->get_status() === 'pending', 'Invoice save changed order status.');
    wutm_mi_assert(WUTM_Manual_Invoice_Service::checkout(wc_get_order($a), 'tax_id') === '01234567', 'Checkout tax data changed.');

    wutm_mi_reject(static function () use ($b, $settings) {
        WUTM_Manual_Invoice_Repository::save($b, wutm_mi_input(['date' => '2024-01-10']), $settings);
    }, 409);
    wp_set_current_user($shop);
    wutm_mi_reject(static function () use ($b, $settings) {
        WUTM_Manual_Invoice_Repository::save($b, wutm_mi_input(['override' => true, 'reason' => '共用']), $settings);
    }, 409);
    wp_set_current_user($admin);
    WUTM_Manual_Invoice_Repository::save($b, wutm_mi_input(['override' => true, 'reason' => '共用']), $settings);
    wutm_mi_assert(WUTM_Manual_Invoice_Repository::history($b, 0)['entries'][0]['override'], 'Duplicate override not audited.');
    WUTM_Manual_Invoice_Repository::save($c, wutm_mi_input(['date' => '2025-01-01']), $settings);

    wutm_mi_reject(static function () use ($a, $settings) {
        WUTM_Manual_Invoice_Repository::save($a, wutm_mi_input(['note' => 'changed']), $settings);
    }, 409);
    wutm_mi_reject(static function () use ($a, $settings) {
        WUTM_Manual_Invoice_Repository::save($a, wutm_mi_input(['number' => 'AB00001235', 'revision' => 1]), $settings);
    }, 422);
    WUTM_Manual_Invoice_Repository::save($a, wutm_mi_input(['status' => 'void', 'reason' => 'fixture void', 'revision' => 1]), $settings);
    $next = WUTM_Manual_Invoice_Repository::save($a, wutm_mi_input([
        'number' => 'AB00001235', 'note' => '=internal fixture', 'reason' => 'fixture reissue', 'revision' => 2,
    ]), $settings);
    wutm_mi_assert($next['revision'] === 3 && count(WUTM_Manual_Invoice_Repository::history($a, 0)['entries']) === 3, 'Void/reissue history failed.');
    wutm_mi_reject(static function () use ($d, $settings) {
        WUTM_Manual_Invoice_Repository::save($d, wutm_mi_input(), $settings);
    }, 409);

    $third_party = wc_get_order($d);
    foreach (['_wooecpay_invoice_no', '_ezpay_invoice_number'] as $key) {
        $third_party->update_meta_data($key, 'AB00009999');
        $third_party->save_meta_data();
        wutm_mi_reject(static function () use ($d, $settings) {
            WUTM_Manual_Invoice_Repository::save($d, wutm_mi_input(['number' => 'AB00005678']), $settings);
        }, 409);
        $third_party->delete_meta_data($key);
        $third_party->save_meta_data();
    }

    $columns = WUTM_Manual_Invoice_Repository::columns($orders);
    wutm_mi_assert(($columns[$a]['status'] ?? '') === 'issued' && !isset($columns[$d]), 'Native list batch column query failed.');
    wutm_mi_assert(count(WUTM_Manual_Invoice_Export::definitions([])) === 9, 'Invoice export options incomplete.');
    wutm_mi_assert(WUTM_Manual_Invoice_Export::value('', 'wutm_mi_note', wc_get_order($a)) === '=internal fixture', 'Explicit export cannot read note.');
    require_once WUTM_PATH . 'modules/order-report-export/source.php';
    WUTM_Manual_Invoice_Export::register();
    $batch = new ReflectionMethod('WUTM_Order_Report_Export_V3', 'invoice_export_batch');
    $query = ['type' => 'shop_order', 'include' => $orders, 'limit' => 2, 'page' => 1,
        'orderby' => 'ID', 'order' => 'DESC', 'paginate' => false];
    $ids = static function (array $orders): array {
        return array_map(static function (WC_Order $order): int { return $order->get_id(); }, $orders);
    };
    wutm_mi_assert($ids($batch->invoke(null, $query, 0)) === [$d, $c], 'First invoice export batch returned wrong IDs.');
    wutm_mi_assert($ids($batch->invoke(null, $query, $c)) === [$b, $a], 'Invoice export cursor skipped or repeated orders.');
    wutm_mi_assert(!$batch->invoke(null, $query, $a), 'Invoice export cursor did not finish.');
    $report = new ReflectionMethod('WUTM_Order_Report_Export_V3', 'export_rows');
    $fields = WUTM_Manual_Invoice_Export::definitions([]);
    $picked = array_intersect_key($fields, array_flip(['wutm_mi_number', 'wutm_mi_tax_id', 'wutm_mi_note']));
    foreach (['order', 'item'] as $row_mode) {
        $values = iterator_to_array($report->invoke(null, wc_get_order($a), [
            'mode' => $row_mode, 'repeat_order' => 'repeat', 'text_guard' => 0,
        ], $picked));
        wutm_mi_assert($values === [['AB00001235', "'01234567", "'=internal fixture"]], 'Native report failed text protections or selected-field export.');
    }
    ob_start();
    WUTM_Manual_Invoice::email(wc_get_order($a), false, false, new WC_Email_Customer_Processing_Order());
    $email = ob_get_clean();
    wutm_mi_assert(strpos($email, 'AB00001235') !== false && strpos($email, 'internal fixture') === false, 'Email exposed the wrong invoice fields.');
    ob_start();
    WUTM_Manual_Invoice::email(wc_get_order($a), true, false, new WC_Email_Customer_Processing_Order());
    wutm_mi_assert(ob_get_clean() === '', 'Added invoice to an administrative email.');

    global $wp;
    $endpoint = WC()->query->get_query_vars()['view-order'];
    $previous_endpoint = $wp->query_vars[$endpoint] ?? null;
    add_filter('woocommerce_is_account_page', '__return_true');
    $wp->query_vars[$endpoint] = $a;
    try {
        ob_start();
        WUTM_Manual_Invoice::account(wc_get_order($a));
        wutm_mi_assert(ob_get_clean() === '', 'Another user can read the order invoice.');
        wp_set_current_user($customer);
        ob_start();
        WUTM_Manual_Invoice::account(wc_get_order($a));
        $account = ob_get_clean();
        wutm_mi_assert(strpos($account, 'AB00001235') !== false && strpos($account, 'internal fixture') === false, 'Member invoice data is missing or exposes private fields.');
    } finally {
        remove_filter('woocommerce_is_account_page', '__return_true');
        if ($previous_endpoint === null) {
            unset($wp->query_vars[$endpoint]);
        } else {
            $wp->query_vars[$endpoint] = $previous_endpoint;
        }
    }
    wp_set_current_user($shop);
    wutm_mi_assert(WUTM_Manual_Invoice_Export::value('', 'wutm_mi_note', wc_get_order($a)) === '', 'Shop manager can export restricted note.');
    wp_set_current_user($admin);

    if ($mode === 'sync') {
        wutm_mi_assert(get_post_meta($a, '_wutm_mi_number', true) === 'AB00001235', 'Backup postmeta was not synchronized.');
    }
    for ($i = 3; $i < 12; $i++) {
        WUTM_Manual_Invoice_Repository::save($a, wutm_mi_input([
            'number' => 'AB00001235', 'note' => 'fixture edit ' . $i, 'revision' => $i,
        ]), $settings);
    }
    $part = WUTM_Manual_Invoice_Repository::history($a, 0);
    wutm_mi_assert(count($part['entries']) === 10 && $part['before'] > 0, 'Audit keyset pagination did not limit rows.');
    $last = WUTM_Manual_Invoice_Repository::history($a, $part['before']);
    wutm_mi_assert(count($last['entries']) === 2 && !$last['before'], 'Audit pagination omitted history.');

    wutm_mi_assert((int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_type = 'wutm_mi_audit' AND comment_approved = '1'") === 0, 'Audit entry is approved.');
    wutm_mi_assert(!wc_get_order_notes(['order_id' => $a]), 'Audit entry leaked into regular WooCommerce order notes.');

    echo 'Manual invoice WordPress checks passed: ' . $mode . PHP_EOL;
} finally {
    wp_set_current_user($admin);
    foreach ($orders as $id) {
        WUTM_Manual_Invoice_Repository::delete_history($id);
        $order = wc_get_order($id);
        if ($order) {
            $order->delete(true);
        }
    }
    require_once ABSPATH . 'wp-admin/includes/user.php';
    wp_delete_user($shop);
    wp_delete_user($customer);
}
