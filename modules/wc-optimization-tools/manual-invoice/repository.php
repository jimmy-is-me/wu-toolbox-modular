<?php
defined('ABSPATH') || exit;

use Automattic\WooCommerce\Internal\Caches\OrderCache;
use Automattic\WooCommerce\Internal\DataStores\Orders\OrdersTableDataStore;
use Automattic\WooCommerce\Utilities\OrderUtil;

final class WUTM_Manual_Invoice_Repository {
    const AUDIT_TYPE = 'wutm_mi_audit';
    const AUDIT_STATUS = 'wutm_mi_private';

    public static function hpos(): bool {
        return class_exists(OrderUtil::class) && OrderUtil::custom_orders_table_usage_is_enabled();
    }

    private static function storage(): array {
        global $wpdb;
        return self::hpos()
            ? [OrdersTableDataStore::get_orders_table_name(), 'id', 'type', 'status',
                OrdersTableDataStore::get_meta_table_name(), 'order_id']
            : [$wpdb->posts, 'ID', 'post_type', 'post_status', $wpdb->postmeta, 'post_id'];
    }

    private static function verify_query(): void {
        global $wpdb;
        if ($wpdb->last_error !== '') {
            throw new RuntimeException('手動發票資料庫操作失敗。');
        }
    }

    /** Read only requested fields for the current native order-list page. */
    public static function columns(array $ids): array {
        global $wpdb;
        if (!$ids) {
            return [];
        }
        [, , , , $meta_table, $meta_owner] = self::storage();
        $keys = array_intersect_key(WUTM_Manual_Invoice_Service::META, array_flip(['number', 'status', 'date']));
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT {$meta_owner} AS order_id, meta_key, meta_value FROM {$meta_table}
             WHERE {$meta_owner} IN ({$placeholders}) AND meta_key IN (%s,%s,%s)",
            array_merge($ids, array_values($keys))
        ), ARRAY_A);
        $fields = array_flip($keys);
        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row['order_id']][$fields[$row['meta_key']]] = $row['meta_value'];
        }
        return $result;
    }

    private static function state_value(int $order_id, string $key): ?string {
        global $wpdb;
        [, , , , $meta_table, $owner] = self::storage();
        $value = $wpdb->get_var($wpdb->prepare(
            "SELECT meta_value FROM {$meta_table} WHERE {$owner} = %d AND meta_key = %s LIMIT 1",
            $order_id, $key
        ));
        self::verify_query();
        return $value;
    }

    private static function verified_meta(int $order_id, array $expected): void {
        global $wpdb;
        [, , , , $meta_table, $owner] = self::storage();
        $placeholders = implode(',', array_fill(0, count($expected), '%s'));
        $actual = $wpdb->get_results($wpdb->prepare(
            "SELECT meta_key, meta_value FROM {$meta_table}
             WHERE {$owner} = %d AND meta_key IN ({$placeholders})",
            array_merge([$order_id], array_keys($expected))
        ), OBJECT_K);
        self::verify_query();
        foreach ($expected as $key => $value) {
            if (!isset($actual[$key]) || $actual[$key]->meta_value !== (string) $value) {
                throw new RuntimeException('手動發票資料寫入未完成。');
            }
        }
    }

    private static function matching_order(int $order_id, string $claim): bool {
        global $wpdb;
        [$orders, $id, $type, , $meta, $owner] = self::storage();
        $found = $wpdb->get_var($wpdb->prepare(
            "SELECT m.{$owner} FROM {$meta} m INNER JOIN {$orders} o ON o.{$id} = m.{$owner}
             WHERE m.meta_key = %s AND m.{$owner} <> %d AND o.{$type} = 'shop_order' LIMIT 1",
            $claim, $order_id
        ));
        self::verify_query();
        return $found !== null;
    }

    private static function require_transactions(): void {
        global $wpdb;
        [$orders, , , , $meta] = self::storage();
        $tables = array_values(array_unique([$orders, $meta, $wpdb->comments, $wpdb->postmeta]));
        $placeholders = implode(',', array_fill(0, count($tables), '%s'));
        $engines = $wpdb->get_col($wpdb->prepare(
            "SELECT ENGINE FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ({$placeholders})", $tables
        ));
        if (count($engines) !== count($tables) || array_diff(array_map('strtolower', $engines), ['innodb'])) {
            throw new RuntimeException('手動發票管理需要 InnoDB 交易支援。');
        }
    }

    private static function append_audit(int $order_id, array $old, array $next, string $reason, bool $override): void {
        global $wpdb;
        $content = wp_json_encode([
            'before' => $old, 'after' => $next, 'reason' => $reason, 'override' => $override,
        ], JSON_UNESCAPED_UNICODE);
        // Private internal records use neither ordinary comments nor public WooCommerce notes.
        if (!$content || !$wpdb->insert($wpdb->comments, [
            'comment_post_ID' => $order_id,
            'comment_author' => '',
            'comment_content' => $content,
            'comment_type' => self::AUDIT_TYPE,
            'comment_approved' => self::AUDIT_STATUS,
            'comment_date' => current_time('mysql'),
            'comment_date_gmt' => $next['changed_at'],
            'user_id' => $next['actor'],
        ])) {
            throw new RuntimeException('無法寫入發票異動紀錄。');
        }
    }

    public static function history(int $order_id, int $before): array {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT comment_ID, comment_content FROM {$wpdb->comments}
             WHERE comment_post_ID = %d AND comment_type = %s AND comment_approved = %s
               AND (%d = 0 OR comment_ID < %d)
             ORDER BY comment_ID DESC LIMIT 11",
            $order_id, self::AUDIT_TYPE, self::AUDIT_STATUS, $before, $before
        ), ARRAY_A);
        self::verify_query();
        $has_more = count($rows) > 10;
        $rows = array_slice($rows, 0, 10);
        return [
            'entries' => array_values(array_filter(array_map(static function ($row) {
                return json_decode($row['comment_content'], true);
            }, $rows), 'is_array')),
            'before' => $has_more ? (int) end($rows)['comment_ID'] : 0,
        ];
    }

    public static function delete_history(int $order_id): void {
        global $wpdb;
        $wpdb->delete($wpdb->comments, [
            'comment_post_ID' => $order_id,
            'comment_type' => self::AUDIT_TYPE,
            'comment_approved' => self::AUDIT_STATUS,
        ], ['%d', '%s', '%s']);
    }

    private static function invalidate(int $order_id): void {
        wp_cache_delete($order_id, 'post_meta');
        if (class_exists(OrderCache::class)) {
            wc_get_container()->get(OrderCache::class)->remove($order_id);
        }
        $meta_cache = WC_Data::generate_meta_cache_key($order_id, 'orders');
        wp_cache_delete($meta_cache, 'orders');
    }

    public static function save(int $order_id, array $input, array $settings): array {
        global $wpdb;
        self::require_transactions();
        // Serialize the duplicate check and writes across all manual-invoice editors for this site.
        $lock = 'wutm_mi_' . substr(hash('sha256', DB_NAME . ':' . $wpdb->prefix), 0, 48);
        if ((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 3)', $lock)) !== '1') {
            throw new DomainException('目前有其他人正在儲存發票，請稍後再試。', 409);
        }
        $transaction = false;
        $suppress = $wpdb->suppress_errors(true);
        try {
            if ($wpdb->query('START TRANSACTION') === false) {
                throw new RuntimeException('無法開始發票資料交易。');
            }
            $transaction = true;
            [$table, $id, $type, $status] = self::storage();
            $exists = $wpdb->get_var($wpdb->prepare(
                "SELECT {$id} FROM {$table} WHERE {$id} = %d AND {$type} = 'shop_order'
                 AND {$status} NOT IN ('trash','auto-draft','draft','wc-checkout-draft') FOR UPDATE",
                $order_id
            ));
            self::verify_query();
            if (!$exists || !($order = wc_get_order($order_id)) || !$order instanceof WC_Order) {
                throw new DomainException('找不到可編輯的訂單。', 404);
            }
            $order->read_meta_data(true);
            $previous = WUTM_Manual_Invoice_Service::state($order);
            if (WUTM_Manual_Invoice_Service::providers($order)) {
                throw new DomainException('已讀到第三方發票號碼，請先確認服務商紀錄。', 409);
            }
            [$next, $reason] = WUTM_Manual_Invoice_Service::validate($input, $previous, $settings['format']);
            if ($next === array_intersect_key($previous, $next)) {
                return $previous;
            }
            if ($input['revision'] !== $previous['revision']) {
                throw new DomainException('資料已被其他人更新，請重新開啟並確認最新內容。', 409);
            }

            $override = false;
            $claim = null;
            if ($next['status'] === 'issued' && $previous['status'] !== 'issued') {
                $identity = WUTM_Manual_Invoice_Service::identity($next['number'], $next['date']);
                if (self::state_value($order_id, $identity) !== null) {
                    throw new DomainException('這張發票已登錄於本訂單的歷史，請使用不同的號碼或期別。', 409);
                }
                if ($settings['duplicates'] && self::matching_order($order_id, $identity)) {
                    $override = current_user_can('manage_options') && $input['override'] && $reason !== '';
                    if (!$override) {
                        throw new DomainException('此號碼已用於同一期別的另一筆訂單。如屬同一張發票，請由管理員確認共用並填寫原因。', 409);
                    }
                }
                $claim = $identity;
            }

            $next += [
                'revision' => $previous['revision'] + 1,
                'actor' => get_current_user_id(),
                'changed_at' => current_time('mysql', true),
            ];
            $expected = [];
            foreach (WUTM_Manual_Invoice_Service::META as $field => $key) {
                if ($next[$field] !== $previous[$field] || !$previous['revision']) {
                    $value = $field === 'note' ? base64_encode($next[$field]) : $next[$field];
                    $order->update_meta_data($key, $value);
                    $expected[$key] = $value;
                }
            }
            if ($claim !== null) {
                $order->add_meta_data($claim, '1', true);
                $expected[$claim] = '1';
            }
            self::append_audit($order_id, $previous, $next, $reason, $override);
            // Cache invalidation and compatibility-mode backfill still belong to WooCommerce.
            // Avoid a full order save and its unrelated business hooks for this meta-only edit.
            add_filter('woocommerce_orders_table_datastore_should_save_after_meta_change', '__return_false', PHP_INT_MAX);
            try {
                $order->save_meta_data();
            } finally {
                remove_filter('woocommerce_orders_table_datastore_should_save_after_meta_change', '__return_false', PHP_INT_MAX);
            }
            self::verified_meta($order_id, $expected);
            if (self::hpos() && get_option('woocommerce_custom_orders_table_data_sync_enabled') === 'yes') {
                self::verify_backup($order_id, $expected);
            }
            if ($wpdb->query('COMMIT') === false) {
                throw new RuntimeException('無法確認發票資料交易結果。');
            }
            $transaction = false;
            return $next;
        } finally {
            if ($transaction) {
                $wpdb->query('ROLLBACK');
            }
            self::invalidate($order_id);
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
            $wpdb->suppress_errors($suppress);
        }
    }

    private static function verify_backup(int $order_id, array $expected): void {
        global $wpdb;
        wp_cache_delete($order_id, 'post_meta');
        foreach ($expected as $key => $value) {
            if (get_post_meta($order_id, $key, true) !== (string) $value) {
                throw new RuntimeException('無法確認 HPOS 相容模式的發票資料同步。');
            }
        }
        self::verify_query();
    }
}
