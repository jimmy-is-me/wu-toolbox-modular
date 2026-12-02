<?php
defined('ABSPATH') || exit;

add_action('admin_menu', function () {
    $hook = add_submenu_page('wu-toolbox-modular', '時間軸 Timeline', '時間軸 Timeline', 'manage_options', 'wu-timeline', 'wutm_timeline_admin');
    add_action('load-' . $hook, function () {
        wp_enqueue_style('wutm-timeline', WUTM_URL . 'modules/timeline/timeline.css', [], WUTM_VERSION);
        wp_enqueue_script('wutm-timeline-admin', WUTM_URL . 'modules/timeline/admin.js', [], WUTM_VERSION, true);
    });
});

add_action('admin_post_wutm_timeline_save', function () {
    if (!current_user_can('manage_options')) wp_die('權限不足。', '', ['response' => 403]);
    check_admin_referer('wutm_timeline_save');
    $id = absint($_POST['timeline_id'] ?? 0);
    $groups = wutm_timeline_groups();
    if ($id && !isset($groups[$id])) wp_die('找不到時間軸。', '', ['response' => 404]);
    if (isset($_POST['delete_group']) && $id) {
        unset($groups[$id]);
        $id = 0;
    } else {
        if (!$id) {
            $id = max(absint(get_option('wutm_timeline_last_id', 0)), $groups ? max(array_keys($groups)) : 0) + 1;
            update_option('wutm_timeline_last_id', $id, false);
        }
        $groups[$id] = wutm_timeline_clean((array) wp_unslash($_POST['timeline'] ?? []));
    }
    update_option('wutm_timeline_groups', $groups, false);
    wp_safe_redirect(add_query_arg(['page' => 'wu-timeline', 'timeline' => $id, 'saved' => 1], admin_url('admin.php')));
    exit;
});

function wutm_timeline_admin_row(array $item, $index): void {
    $name = 'timeline[items][' . $index . ']';
    ?>
    <fieldset data-item style="margin:16px 0;padding:16px;border:1px solid #dcdcde;background:white">
        <legend>時間軸項目</legend>
        <p><label>年份／日期 <input name="<?php echo esc_attr($name . '[date]'); ?>" value="<?php echo esc_attr($item['date']); ?>"></label></p>
        <p><label>標題 <input class="regular-text" name="<?php echo esc_attr($name . '[title]'); ?>" value="<?php echo esc_attr($item['title']); ?>"></label></p>
        <p><label>內文<br><textarea class="large-text" rows="3" name="<?php echo esc_attr($name . '[body]'); ?>"><?php echo esc_textarea($item['body']); ?></textarea></label></p>
        <p><label>狀態 <select name="<?php echo esc_attr($name . '[status]'); ?>">
            <?php foreach (wutm_timeline_statuses() as $key => $label) : ?>
                <option value="<?php echo esc_attr($key); ?>" <?php selected($item['status'], $key); ?>><?php echo esc_html($label); ?></option>
            <?php endforeach; ?>
        </select></label> <label>人物縮寫 <input maxlength="4" size="5" name="<?php echo esc_attr($name . '[initials]'); ?>" value="<?php echo esc_attr($item['initials']); ?>"></label></p>
        <button type="button" class="button" data-move="up">上移</button>
        <button type="button" class="button" data-move="down">下移</button>
        <button type="button" class="button" data-remove>移除項目</button>
    </fieldset>
    <?php
}

function wutm_timeline_admin(): void {
    if (!current_user_can('manage_options')) return;
    $groups = wutm_timeline_groups();
    $id = absint($_GET['timeline'] ?? 0);
    if (!isset($groups[$id])) $id = 0;
    $blank = ['date' => '', 'title' => '', 'body' => '', 'status' => '', 'initials' => ''];
    $group = $groups[$id] ?? ['title' => '', 'style' => 'vertical', 'items' => [$blank]];
    $url = admin_url('admin.php?page=wu-timeline');
    wutm_admin_page_open('時間軸 Timeline', '建立時間軸後，將短代碼貼入文章、頁面或短代碼區塊。');
    ?>
    <?php if (isset($_GET['saved'])) : ?><div class="notice notice-success inline"><p>設定已儲存。</p></div><?php endif; ?>
    <p><a class="button" href="<?php echo esc_url($url); ?>">新增時間軸</a></p>
    <?php if ($groups) : ?>
        <ul>
            <?php foreach ($groups as $key => $existing) : ?>
                <li><a href="<?php echo esc_url(add_query_arg('timeline', $key, $url)); ?>"><?php echo esc_html($existing['title'] ?: '時間軸 #' . $key); ?></a></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($id) : ?>
        <p><label>短代碼 <input readonly id="wutm-timeline-shortcode" value="<?php echo esc_attr('[wu_timeline id="' . $id . '"]'); ?>"></label>
            <button type="button" class="button" data-copy>複製</button> <span role="status" data-copy-status></span></p>
        <details><summary>預覽已儲存的時間軸</summary><?php echo wutm_timeline_render($group); ?></details>
    <?php endif; ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="wutm-timeline-form">
        <input type="hidden" name="action" value="wutm_timeline_save">
        <input type="hidden" name="timeline_id" value="<?php echo esc_attr($id); ?>">
        <?php wp_nonce_field('wutm_timeline_save'); ?>
        <p><label>時間軸名稱 <input class="regular-text" name="timeline[title]" value="<?php echo esc_attr($group['title']); ?>"></label></p>
        <p><label>預設版型 <select name="timeline[style]">
            <?php foreach (wutm_timeline_styles() as $key => $label) : ?><option value="<?php echo esc_attr($key); ?>" <?php selected($group['style'], $key); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?>
        </select></label></p>
        <p>里程碑進度以第一個「進行中」項目為準。沒有進行中項目時，使用最後一個「已完成」項目。</p>
        <div data-items><?php foreach ($group['items'] as $index => $item) wutm_timeline_admin_row($item, $index); ?></div>
        <template><?php wutm_timeline_admin_row($blank, '__INDEX__'); ?></template>
        <p><button type="button" class="button" data-add>新增項目</button> <button type="submit" class="button button-primary">儲存時間軸</button>
        <?php if ($id) : ?><button type="submit" class="button" name="delete_group" value="1">刪除整組</button><?php endif; ?></p>
    </form>
    <?php
    wutm_admin_page_close();
}
