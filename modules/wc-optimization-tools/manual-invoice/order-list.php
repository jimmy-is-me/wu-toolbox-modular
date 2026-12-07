<?php
defined('ABSPATH') || exit;

require_once __DIR__ . '/service.php';
require_once __DIR__ . '/repository.php';

final class WUTM_Manual_Invoice_Order_List {
    private static $settings;
    private static $rows = [];
    private static $primed = false;

    const COUNT_SEARCH_FILTER = 'wutm_mi_count';
    const COLUMNS = ['number' => '發票號碼', 'status' => '發票狀態', 'date' => '發票開立日期'];

    public static function register(array $settings, bool $hpos): void {
        self::$settings = $settings;
        if ($hpos) {
            add_filter('manage_woocommerce_page_wc-orders_columns', [self::class, 'columns']);
            add_action('manage_woocommerce_page_wc-orders_custom_column', [self::class, 'column'], 10, 2);
            add_action('woocommerce_order_list_table_restrict_manage_orders', [self::class, 'hpos_controls'], 20, 2);
            add_filter('woocommerce_shop_order_list_table_request', [self::class, 'hpos_request']);
            add_filter('woocommerce_shop_order_list_table_prepare_items_query_args', [self::class, 'hpos_query']);
            add_filter('woocommerce_order_query', [self::class, 'hpos_results'], 10, 2);
        } else {
            add_filter('manage_edit-shop_order_columns', [self::class, 'columns']);
            add_action('manage_shop_order_posts_custom_column', [self::class, 'column'], 10, 2);
            add_action('restrict_manage_posts', [self::class, 'hpos_controls'], 20, 2);
            add_action('pre_get_posts', [self::class, 'legacy_query']);
            add_filter('the_posts', [self::class, 'legacy_results'], 10, 2);
        }
        if ($settings['quick']) {
            add_action('woocommerce_admin_order_actions_end', static function ($order): void {
                if ($order instanceof WC_Order && $order->get_type() === 'shop_order') {
                    WUTM_Manual_Invoice_Admin::button($order->get_id());
                }
            });
        }
    }

    public static function columns(array $columns): array {
        foreach (self::COLUMNS as $key => $label) {
            if (self::$settings[$key]) {
                $columns['wutm_mi_' . $key] = $label;
            }
        }
        return $columns;
    }

    private static function prime(array $orders): void {
        if (self::$primed || !array_intersect_key(array_filter(self::$settings), self::COLUMNS)) {
            return;
        }
        self::$primed = true;
        $ids = array_map(static function ($order) {
            return $order instanceof WC_Order ? $order->get_id() : (int) $order->ID;
        }, $orders);
        // Use bounded SQL batches even when the native list has a large per-user screen limit.
        foreach (array_chunk($ids, 100) as $chunk) {
            self::$rows += WUTM_Manual_Invoice_Repository::columns($chunk);
        }
    }

    public static function hpos_results($results, array $args) {
        if (!empty($args['wutm_mi_native']) && isset($results->orders) && is_array($results->orders)) {
            self::prime($results->orders);
        }
        return $results;
    }

    public static function legacy_results(array $posts, WP_Query $query): array {
        if ($query->is_main_query() && $query->get('post_type') === 'shop_order') {
            self::prime($posts);
        }
        return $posts;
    }

    public static function column(string $column, $order): void {
        $key = substr($column, strlen('wutm_mi_'));
        if (strpos($column, 'wutm_mi_') !== 0 || !isset(self::COLUMNS[$key])) {
            return;
        }
        $id = $order instanceof WC_Order ? $order->get_id() : (int) $order;
        if (!WUTM_Manual_Invoice_Admin::can_edit($id)) {
            return;
        }
        $row = self::$rows[$id] ?? [];
        self::value($key, $row[$key] ?? ($key === 'status' ? 'pending' : ''));
        if ($key === 'number' && self::$settings['quick']) {
            WUTM_Manual_Invoice_Admin::button($id);
        }
    }

    public static function value(string $key, string $value): void {
        $text = $key === 'status' ? (WUTM_Manual_Invoice_Service::STATUS[$value] ?? '—') : ($value === '' ? '—' : $value);
        $badge = $key === 'status' ? ' class="wutm-mi-badge" data-mi-status="' . esc_attr($value) . '"' : '';
        echo '<span data-mi-value="' . esc_attr($key) . '"' . $badge . '>' . esc_html($text) . '</span>';
        if ($key === 'number') {
            WUTM_Manual_Invoice_Admin::copy($value);
        }
    }

    private static function filters(): array {
        $filters = [];
        foreach (['number', 'status', 'opened_from', 'opened_to'] as $key) {
            $filters[$key] = WUTM_Manual_Invoice_Admin::request($_GET, 'wutm_mi_' . $key);
        }
        $filters['number'] = WUTM_Manual_Invoice_Service::number(sanitize_text_field($filters['number']));
        if (!preg_match('/^[A-Z0-9][A-Z0-9.\/_-]{0,63}$/D', $filters['number'])) {
            $filters['number'] = '';
        }
        if (!isset(WUTM_Manual_Invoice_Service::STATUS[$filters['status']])) {
            $filters['status'] = '';
        }
        foreach (['opened_from', 'opened_to'] as $key) {
            if (!WUTM_Manual_Invoice_Service::valid_date($filters[$key])) {
                $filters[$key] = '';
            }
        }
        return $filters;
    }

    private static function meta_query(array $filters): array {
        $keys = WUTM_Manual_Invoice_Service::META;
        $meta = [];
        if ($filters['number'] !== '') {
            $meta[] = ['key' => $keys['number'], 'value' => $filters['number'], 'compare' => '='];
        }
        if ($filters['status'] !== '') {
            $clause = ['key' => $keys['status'], 'value' => $filters['status'], 'compare' => '='];
            $meta[] = $filters['status'] === 'pending'
                ? ['relation' => 'OR', $clause, ['key' => $keys['status'], 'compare' => 'NOT EXISTS']]
                : $clause;
        }
        if ($filters['opened_from'] !== '' || $filters['opened_to'] !== '') {
            $meta[] = [
                'key' => $keys['date'], 'type' => 'CHAR',
                'value' => [$filters['opened_from'] ?: '1000-01-01', $filters['opened_to'] ?: '9999-12-31'],
                'compare' => 'BETWEEN',
            ];
        }
        return $meta;
    }

    private static function append_filters(array $args, array $meta): array {
        if ($meta) {
            $existing = $args['meta_query'] ?? [];
            $args['meta_query'] = $existing ? ['relation' => 'AND', $existing, $meta] : $meta;
        }
        return $args;
    }

    public static function hpos_request(array $request): array {
        // WooCommerce uses its unfiltered status counts unless a native search argument
        // is present. Keep the marker in the list controller, then strip it from SQL args.
        if (empty($request['search-filter']) && self::meta_query(self::filters())) {
            $request['search-filter'] = self::COUNT_SEARCH_FILTER;
        }
        return $request;
    }

    public static function hpos_query(array $args): array {
        if (($args['search_filter'] ?? '') === self::COUNT_SEARCH_FILTER) {
            unset($args['search_filter']);
        }
        $args['wutm_mi_native'] = true;
        return self::append_filters($args, self::meta_query(self::filters()));
    }

    public static function legacy_query(WP_Query $query): void {
        if ($query->is_main_query() && $query->get('post_type') === 'shop_order') {
            $meta = self::meta_query(self::filters());
            if ($meta) {
                $args = self::append_filters(['meta_query' => $query->get('meta_query')], $meta);
                $query->set('meta_query', $args['meta_query']);
            }
        }
    }

    public static function hpos_controls(string $type, string $which = 'top'): void {
        if ($type !== 'shop_order' || $which !== 'top') {
            return;
        }
        self::inputs(self::filters());
        echo '<a class="button" href="' . esc_url(admin_url('admin.php?page=' . WUTM_Manual_Invoice_Settings::PAGE . '&wutm_mi_status=pending')) . '">查看未開立發票</a>';
    }

    private static function inputs(array $filters): void {
        echo '<span class="wutm-mi-filters"><input type="search" name="wutm_mi_number" aria-label="發票號碼" placeholder="發票號碼" maxlength="64" value="' . esc_attr($filters['number']) . '">';
        echo '<select name="wutm_mi_status" aria-label="發票狀態"><option value="">所有發票狀態</option>';
        foreach (WUTM_Manual_Invoice_Service::STATUS as $key => $label) {
            echo '<option value="' . esc_attr($key) . '"' . selected($filters['status'], $key, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select>';
        foreach (['opened_from' => '開立起日', 'opened_to' => '開立迄日'] as $key => $label) {
            echo '<label>' . esc_html($label) . ' <input type="date" name="wutm_mi_' . esc_attr($key) . '" value="' . esc_attr($filters[$key]) . '"></label> ';
        }
        echo '</span>';
    }

    private static function orders(array $args, array $filters) {
        $meta = self::meta_query($filters);
        if (WUTM_Manual_Invoice_Repository::hpos()) {
            return wc_get_orders(self::append_filters($args, $meta));
        }
        $apply = static function (array $query, array $original) use ($meta): array {
            return !empty($original['wutm_mi_panel']) ? self::append_filters($query, $meta) : $query;
        };
        add_filter('woocommerce_order_data_store_cpt_get_orders_query', $apply, 10, 2);
        try {
            return wc_get_orders($args + ['wutm_mi_panel' => true]);
        } finally {
            remove_filter('woocommerce_order_data_store_cpt_get_orders_query', $apply);
        }
    }

    public static function panel(): void {
        $filters = self::filters();
        $today = current_datetime();
        $from = WUTM_Manual_Invoice_Admin::request($_GET, 'wutm_mi_from') ?: $today->format('Y-m-01');
        $to = WUTM_Manual_Invoice_Admin::request($_GET, 'wutm_mi_to') ?: $today->format('Y-m-t');
        $order_number = WUTM_Manual_Invoice_Admin::request($_GET, 'wutm_mi_order');
        $page = max(1, absint(WUTM_Manual_Invoice_Admin::request($_GET, 'paged')));
        $limit = absint(WUTM_Manual_Invoice_Admin::request($_GET, 'wutm_mi_limit'));
        $limit = in_array($limit, [20, 50, 100], true) ? $limit : 20;
        $settings = WUTM_Manual_Invoice_Settings::get();

        wutm_admin_page_open('發票管理', '依訂單建立日期查看手動登錄的發票。可再依開立日期、號碼與狀態篩選。');
        echo '<div class="wutm-mi-panel"><form method="get" class="wutm-mi-panel-form">';
        echo '<input type="hidden" name="page" value="' . esc_attr(WUTM_Manual_Invoice_Settings::PAGE) . '">';
        echo '<label>訂單起日 <input type="date" name="wutm_mi_from" required value="' . esc_attr($from) . '"></label>';
        echo '<label>訂單迄日 <input type="date" name="wutm_mi_to" required value="' . esc_attr($to) . '"></label>';
        echo '<label>訂單編號 <input type="text" inputmode="numeric" name="wutm_mi_order" maxlength="20" value="' . esc_attr($order_number) . '"></label> ';
        self::inputs($filters);
        echo '<label>每頁 <select name="wutm_mi_limit">';
        foreach ([20, 50, 100] as $size) {
            echo '<option value="' . esc_attr((string) $size) . '"' . selected($limit, $size, false) . '>' . esc_html((string) $size) . '</option>';
        }
        echo '</select></label> <button class="button button-primary">查詢</button></form>';
        if (!WUTM_Manual_Invoice_Service::valid_date($from) || !WUTM_Manual_Invoice_Service::valid_date($to)
            || $from > $to || (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days > 366
            || ($filters['opened_from'] && $filters['opened_to'] && $filters['opened_from'] > $filters['opened_to'])
            || ($order_number !== '' && !preg_match('/^#?[1-9][0-9]{0,17}$/D', $order_number))) {
            echo '<p role="alert">請輸入有效的日期、最長一年的訂單區間與 WooCommerce 訂單編號。</p></div>';
            wutm_admin_page_close();
            return;
        }

        $args = [
            'type' => 'shop_order', 'status' => array_keys(wc_get_order_statuses()),
            'date_created' => $from . '...' . $to, 'paginate' => true,
        ];
        if ($order_number !== '') {
            $args['include'] = [(int) ltrim($order_number, '#')];
        }
        $result = self::orders($args + ['limit' => $limit, 'page' => $page], $filters);
        echo '<div class="wutm-mi-totals" aria-label="目前查詢範圍的發票統計">';
        foreach (WUTM_Manual_Invoice_Service::STATUS as $key => $label) {
            $count = $key === $filters['status'] ? $result->total : self::orders(
                $args + ['limit' => 1, 'return' => 'ids'], ['status' => $key] + $filters
            )->total;
            $link = add_query_arg(
                ['page' => WUTM_Manual_Invoice_Settings::PAGE, 'wutm_mi_status' => $key, 'paged' => false,
                    'wutm_mi_from' => $from, 'wutm_mi_to' => $to, 'wutm_mi_order' => $order_number,
                    'wutm_mi_number' => $filters['number'], 'wutm_mi_opened_from' => $filters['opened_from'],
                    'wutm_mi_opened_to' => $filters['opened_to'], 'wutm_mi_limit' => $limit],
                admin_url('admin.php')
            );
            echo '<a href="' . esc_url($link) . '">' . esc_html($label) . ' <strong>' . esc_html(number_format_i18n($count)) . '</strong></a>';
        }
        echo '</div>';
        self::panel_table($result->orders, (bool) $settings['quick']);
        if ($result->max_num_pages > 1) {
            echo '<nav aria-label="發票訂單分頁">' . wp_kses_post(paginate_links([
                'current' => $page, 'total' => $result->max_num_pages, 'prev_text' => '上一頁', 'next_text' => '下一頁',
            ])) . '</nav>';
        }
        echo '</div>';
        wutm_admin_page_close();
    }

    private static function panel_table(array $orders, bool $quick): void {
        echo '<div class="wutm-ui-table-scroll"><table class="widefat striped"><thead><tr>';
        foreach (['訂單編號', '訂單日期', '訂購人', '訂單金額', '發票類型', '發票號碼', '開立日期', '發票狀態', '操作'] as $label) {
            echo '<th scope="col">' . esc_html($label) . '</th>';
        }
        echo '</tr></thead><tbody>';
        if (!$orders) {
            echo '<tr><td colspan="9">查無符合條件的訂單。</td></tr>';
        }
        foreach ($orders as $order) {
            if (!$order instanceof WC_Order || !WUTM_Manual_Invoice_Admin::can_edit($order->get_id())) {
                continue;
            }
            $created = $order->get_date_created();
            $state = WUTM_Manual_Invoice_Service::state($order);
            echo '<tr data-wutm-mi-row="' . esc_attr((string) $order->get_id()) . '">';
            echo '<th scope="row">#' . esc_html($order->get_order_number()) . '</th>';
            echo '<td>' . esc_html($created ? $created->date_i18n('Y-m-d') : '—') . '</td>';
            echo '<td>' . esc_html($order->get_formatted_billing_full_name() ?: '—') . '</td>';
            echo '<td>' . wp_kses_post(wc_price($order->get_total(), ['currency' => $order->get_currency()])) . '</td>';
            echo '<td>' . esc_html(WUTM_Manual_Invoice_Service::checkout($order, 'type') ?: '—') . '</td>';
            foreach (['number', 'date', 'status'] as $key) {
                echo '<td>';
                self::value($key, $state[$key]);
                echo '</td>';
            }
            echo '<td><a href="' . esc_url($order->get_edit_order_url()) . '">查看訂單</a>';
            if ($quick) {
                WUTM_Manual_Invoice_Admin::button($order->get_id());
            }
            WUTM_Manual_Invoice_Admin::button($order->get_id(), 'history');
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
}
