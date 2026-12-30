<?php
/**
 * Module: revision-manager
 * Loaded only when enabled in WU Toolbox Modular.
 */

/**
 * 修訂版本管理模組
 * 功能：限制文章修訂版本數量，防止資料庫膨脹
 */

if (!defined('ABSPATH')) exit;

class WU_Revision_Manager {
    
    private $option_name = 'wu_revision_manager_settings';
    private $settings;
    
    public function __construct() {
        $this->settings = get_option($this->option_name, array(
            'enabled' => false,
            'max_revisions' => 5,
            'post_types' => array('post', 'page')
        ));
        
        $this->settings = wp_parse_args((array)$this->settings, ['enabled'=>false,'max_revisions'=>5,'post_types'=>['post','page']]);
        $this->settings['post_types'] = (array)$this->settings['post_types'];
        $this->init_hooks();
    }
    
    /**
     * 初始化鉤子
     */
    private function init_hooks() {
        // 管理員頁面
        add_action('admin_menu', array($this, 'add_admin_menu'), 65);
        add_action('admin_init', array($this, 'init_settings'));
        
        // 修訂版本限制
        if ($this->settings['enabled']) {
            add_filter('wp_revisions_to_keep', array($this, 'limit_revisions'), 10, 2);
            add_filter('wp_save_post_revision_revisions_before_deletion', [$this,'pruning_candidates'], 10, 2);
        }
        
        // AJAX 處理
        add_action('wp_ajax_wu_remove_all_revisions', array($this, 'ajax_remove_all_revisions'));
        add_action('wp_ajax_wu_get_revision_stats', array($this, 'ajax_get_revision_stats'));
    }
    
    /**
     * 添加管理員選單
     */
    public function add_admin_menu() {
        add_submenu_page(
            'wu-toolbox-modular',
            '修訂版本管理',
            '修訂版本管理',
            'manage_options',
            'wu-revision-manager',
            array($this, 'admin_page')
        );
    }
    
    /**
     * 初始化設定
     */
    public function init_settings() {
        if (!wutm_can_configure('revision-manager')) return;
        register_setting(
            'wu_revision_manager_group',
            $this->option_name,
            array($this, 'sanitize_settings')
        );
        
        add_settings_section(
            'wu_revision_manager_section',
            '修訂版本管理設定',
            array($this, 'section_callback'),
            'wu_revision_manager'
        );
        
        add_settings_field(
            'enabled',
            '啟用修訂版本數量限制',
            array($this, 'enabled_callback'),
            'wu_revision_manager',
            'wu_revision_manager_section'
        );
        
        add_settings_field(
            'max_revisions',
            '最大修訂版本數量',
            array($this, 'max_revisions_callback'),
            'wu_revision_manager',
            'wu_revision_manager_section'
        );
        
        add_settings_field(
            'post_types',
            '適用的文章類型',
            array($this, 'post_types_callback'),
            'wu_revision_manager',
            'wu_revision_manager_section'
        );
    }
    
    /**
     * 設定區段說明
     */
    public function section_callback() {
        echo '<p>超過設定數量後，WordPress 會在後續儲存時依規則移除較舊版本。</p>';
    }
    
    /**
     * 啟用設定欄位
     */
    public function enabled_callback() {
        $enabled = isset($this->settings['enabled']) ? $this->settings['enabled'] : false;
        echo '<input type="checkbox" id="enabled" name="' . $this->option_name . '[enabled]" value="1" ' . checked(1, $enabled, false) . ' />';
        echo '<label for="enabled">啟用修訂版本數量限制</label>';
    }
    
    /**
     * 最大修訂版本數量欄位
     */
    public function max_revisions_callback() {
        $max_revisions = isset($this->settings['max_revisions']) ? $this->settings['max_revisions'] : 5;
        echo '<input type="number" id="max_revisions" name="' . $this->option_name . '[max_revisions]" value="' . esc_attr($max_revisions) . '" min="1" max="100" />';
        echo '<p class="description">每篇保留 1 至 100 筆一般修訂，不含自動儲存。</p>';
    }
    
    /**
     * 文章類型欄位
     */
    public function post_types_callback() {
        $post_types = get_post_types(array('public' => true), 'objects');
        $selected_types = isset($this->settings['post_types']) ? $this->settings['post_types'] : array('post', 'page');
        
        foreach ($post_types as $post_type) {
            $checked = in_array($post_type->name, $selected_types) ? 'checked' : '';
            echo '<label style="display: block; margin: 5px 0;">';
            echo '<input type="checkbox" name="' . $this->option_name . '[post_types][]" value="' . esc_attr($post_type->name) . '" ' . $checked . ' />';
            echo ' ' . esc_html($post_type->label);
            echo '</label>';
        }
    }
    
    /**
     * 清理設定
     */
    public function sanitize_settings($input) {
        if (!wutm_can_configure('revision-manager')) return $this->settings;
        $sanitized = array();
        
        $sanitized['enabled'] = !empty($input['enabled']);
        $sanitized['max_revisions'] = absint($input['max_revisions'] ?? 10);
        $sanitized['max_revisions'] = max(1, min(100, $sanitized['max_revisions']));
        
        if (isset($input['post_types']) && is_array($input['post_types'])) {
            $sanitized['post_types'] = array_map('sanitize_text_field', $input['post_types']);
        } else {
            $sanitized['post_types'] = [];
        }
        
        return $sanitized;
    }
    
    /**
     * 限制修訂版本數量
     */
    public function limit_revisions($num, $post) {
        if (!$this->settings['enabled']) {
            return $num;
        }
        
        if (!in_array($post->post_type, $this->settings['post_types'])) {
            return $num;
        }
        
        $limit = max(1, (int) $this->settings['max_revisions']);
        return $num < 0 ? $limit : min($num, $limit);
    }

    public function pruning_candidates($rows, $id) {
        if (!in_array(get_post_type($id), $this->settings['post_types'], true)) return $rows;
        $rows = array_filter($rows, static function ($row) {
            return !wp_is_post_autosave($row);
        });
        // Core prunes during wp_update_post, before restore copies revision metadata.
        // The visual editor saves restored content through REST without sending a revision ID.
        $limit = wp_revisions_to_keep(get_post($id));
        if ($limit > 0 && count($rows) > $limit) {
            $source = null;
            if (defined('REST_REQUEST') && REST_REQUEST) {
                $latest = end($rows);
                foreach (array_slice($rows, 0, count($rows)-$limit) as $candidate) {
                    if ($candidate->post_content === $latest->post_content &&
                        $candidate->post_title === $latest->post_title &&
                        $candidate->post_excerpt === $latest->post_excerpt) {
                        $source = $candidate;
                        break;
                    }
                }
            }
            foreach (debug_backtrace(0, 20) as $frame) {
                if ($frame['function'] !== 'wp_restore_post_revision') continue;
                $arg = $frame['args'][0] ?? null;
                $source = $rows[is_array($arg) ? ($arg['ID'] ?? 0) : absint($arg)] ?? null;
                break;
            }
            if ($source) {
                unset($rows[$source->ID]);
                if ($limit > 1) $rows[$source->ID] = $source;
            }
        }
        return $rows;
    }

    public function admin_page() {
        if (!wutm_can_configure('revision-manager')) wp_die('權限不足。');
        global $wpdb;
        $stats = $this->get_revision_stats();
        $recent = $wpdb->get_results("SELECT post_parent, MAX(ID) AS rid FROM {$wpdb->posts}
            WHERE post_type='revision' AND post_name NOT LIKE '%-autosave-%'
            GROUP BY post_parent ORDER BY rid DESC LIMIT 10");
        wutm_admin_page_open('修訂版本管理','保留文章的歷史版本，方便修改錯誤時還原。');
        ?>
        <section class="wu-info-panel">
            <?php settings_errors(); ?>
            <form method="post" action="options.php">
                <?php settings_fields('wu_revision_manager_group'); do_settings_sections('wu_revision_manager'); ?>
                <p>目前生效的上限（仍受文章類型及網站政策限制）</p>
                <?php foreach (get_post_types(['public'=>true],'objects') as $type):
                    $limit = wp_revisions_to_keep(new WP_Post((object)['post_type'=>$type->name]));
                    $hint = !post_type_supports($type->name,'revisions') ? '此類型不支援修訂' :
                        ($limit === 0 ? (!WP_POST_REVISIONS ? '網站 WP_POST_REVISIONS 已停用' : '網站規則已停用') :
                        ($limit < 0 ? '不限' : $limit.' 筆')); ?>
                    <div><?php echo esc_html($type->label.' · '.$hint); ?></div>
                <?php endforeach; submit_button('儲存設定'); ?>
            </form>
        </section>
        <section class="wu-info-panel">
            <h2>修訂紀錄</h2>
            <p><?php echo (int)$stats['affected_posts']; ?> 篇內容，合計 <?php echo (int)$stats['total_revisions']; ?> 筆一般修訂。</p>
            <?php foreach ($recent as $row):
                if (!current_user_can('edit_post',$row->post_parent)) continue; ?>
                <p><a href="<?php echo esc_url(admin_url('revision.php?revision='.(int)$row->rid)); ?>"><?php echo esc_html(get_the_title($row->post_parent) ?: '未命名內容'); ?></a></p>
            <?php endforeach; ?>
            <details><summary>進階管理</summary>
                <p>永久清除全站所有文章類型的一般修訂，保留目前內容和自動儲存。無法復原，建議先備份。</p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
                    onsubmit="return confirm('永久清除全站 <?php echo (int)$stats['total_revisions']; ?> 筆一般修訂？此操作無法復原。')">
                    <input type="hidden" name="action" value="wu_remove_all_revisions">
                    <input type="hidden" name="quantity" value="<?php echo (int)$stats['total_revisions']; ?>">
                    <?php wp_nonce_field('wu_remove_revisions','nonce'); ?>
                    <label><input type="checkbox" name="confirm" value="1" required> 我了解會失去歷史版本</label>
                    <button class="button">清除全部一般修訂版本</button>
                </form>
            </details>
        </section>
        <?php
        wutm_admin_page_close();
    }

    private function get_revision_stats() {
        global $wpdb;
        return $wpdb->get_row("SELECT COUNT(*) total_revisions, COUNT(DISTINCT post_parent) affected_posts
            FROM {$wpdb->posts} WHERE post_type='revision' AND post_name NOT LIKE '%-autosave-%'", ARRAY_A);
    }

    public function ajax_remove_all_revisions() {
        if (!wutm_can_configure('revision-manager')) wp_die('權限不足。');
        check_ajax_referer('wu_remove_revisions','nonce');
        if (empty($_POST['confirm']) || (int)($_POST['quantity'] ?? -1) !== (int)$this->get_revision_stats()['total_revisions']) {
            wp_die('請重新確認清除範圍。');
        }
        global $wpdb;
        $last = (int)$wpdb->get_var("SELECT MAX(ID) FROM {$wpdb->posts} WHERE post_type='revision'");
        do {
            $ids = $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type='revision'
                AND post_name NOT LIKE '%%-autosave-%%' AND ID <= %d ORDER BY ID LIMIT 100", $last));
            foreach ($ids as $id) {
                if (!wp_delete_post_revision($id)) wp_die('清除未完成，請返回檢查剩餘筆數。');
            }
        } while ($ids);
        wp_safe_redirect(admin_url('admin.php?page=wu-revision-manager'));
        exit;
    }

    public function ajax_get_revision_stats() {
        if (!wutm_can_configure('revision-manager')) wp_die('權限不足。');
        check_ajax_referer('wu_get_stats','nonce');
        wp_send_json_success($this->get_revision_stats());
    }
}

new WU_Revision_Manager();
