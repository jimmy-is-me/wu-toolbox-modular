<?php
defined('ABSPATH') || exit;

add_action('admin_menu', static function (): void {
    if (!wutm_toolbox_hidden() || !wutm_toolbox_is_owner()) return;
    $hook = add_submenu_page('wu-toolbox-modular', '其他管理員開放清單', '其他管理員開放清單',
        'manage_options', 'wutm-sharing-overview', 'wutm_render_sharing_overview');
    if ($hook) add_action('load-' . $hook, static function (): void {
        wp_enqueue_script('wutm-sharing-overview', WUTM_URL . 'assets/js/sharing-overview.js', [], WUTM_VERSION, true);
    });
}, 90);

function wutm_render_sharing_overview(): void {
    if (!wutm_toolbox_hidden() || !wutm_toolbox_is_owner()) {
        wp_die('只有 Toolbox 主帳號可以查看開放清單。', '', ['response'=>403]);
    }
    $states = ['open'=>'已開放', 'pending'=>'已勾選但暫不可用', 'closed'=>'未開放'];
    $lists = wutm_sharing_lists();
    $view = $_GET['view'] ?? 'open';
    if (!is_string($view) || !isset($states[$view])) $view = 'open';
    $base = admin_url('admin.php?page=wutm-sharing-overview');
    wutm_admin_page_open('其他管理員開放清單', '依照其他管理員的 Toolbox 模組清單顯示。各頁仍須符合 WordPress 角色與外掛權限。');
    ?>
    <div id="wutm-sharing" data-nonce="<?php echo esc_attr(wp_create_nonce('wutm_share_module')); ?>">
        <nav class="nav-tab-wrapper" aria-label="開放狀態">
        <?php foreach ($states as $key=>$label): ?>
            <a class="nav-tab<?php echo $view===$key?' nav-tab-active':''; ?>" <?php if ($view===$key) echo 'aria-current="page"'; ?> href="<?php echo esc_url(add_query_arg('view',$key,$base)); ?>"><?php echo esc_html($label.'（'.count($lists[$key]).'）'); ?></a>
        <?php endforeach; ?>
        </nav>
        <p><?php echo esc_html([
            'open'=>'取消開放後，其他管理員下次載入後台時就看不到該功能。模組仍會繼續運作。',
            'pending'=>'目前未開放。模組或相依功能恢復後會自動開放，若不需要請取消勾選。',
            'closed'=>'僅列出可獨立開放的模組。請先在 Wu Toolbox 啟用模組及必要的相依功能。',
        ][$view]); ?></p>
        <p><input type="search" placeholder="搜尋功能或分類" aria-label="搜尋功能或分類"> <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=wu-toolbox-modular')); ?>">返回全部模組</a></p>
        <p role="status" aria-live="polite"></p>
        <div class="wutm-ui-table-scroll" tabindex="0" role="region" aria-label="開放狀態表格"><table class="widefat striped">
        <thead><tr><th>分類</th><th>功能</th><th>開放設定</th></tr></thead>
        <tbody>
        <?php foreach ($lists[$view] as $key=>$module): ?>
            <tr><td><?php echo esc_html($module['group']); ?></td><td><strong><?php echo esc_html($module['name']); ?></strong></td><td>
            <?php if ($view==='closed' && !wutm_shared_module_available($key,$module)): ?>
                暫不可用
            <?php else: ?>
                <button type="button" class="button" data-key="<?php echo esc_attr($key); ?>" data-enable="<?php echo $view==='closed'?'1':'0'; ?>"><?php echo $view==='closed'?'開放使用':'取消開放'; ?></button>
            <?php endif; ?>
            </td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <p data-empty <?php if ($lists[$view]) echo 'hidden'; ?>>此清單目前沒有符合的功能。</p>
    </div>
    <?php
    wutm_admin_page_close();
}
