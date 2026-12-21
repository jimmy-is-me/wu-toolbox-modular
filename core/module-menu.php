<?php
defined('ABSPATH') || exit;

require_once __DIR__ . '/admin-design.php';

/**
 * Keep the WordPress submenu in the exact same grouped order and naming
 * as the dashboard cards. Modules may register their own pages, so we
 * normalize the existing submenu entries after all modules have loaded.
 */
/** Compare a registered menu slug with either a plain slug or an admin URL. */
function wutm_menu_slug_matches(string $entry_slug, string $needle): bool {
    if ($entry_slug === $needle) return true;

    $entry_query = wp_parse_url($entry_slug, PHP_URL_QUERY);
    $needle_query = wp_parse_url($needle, PHP_URL_QUERY);
    $entry_args = [];
    $needle_args = [];
    if (is_string($entry_query)) parse_str($entry_query, $entry_args);
    if (is_string($needle_query)) parse_str($needle_query, $needle_args);
    if (!$entry_args && strpos($entry_slug, '&') !== false) parse_str('page=' . $entry_slug, $entry_args);
    if (!$needle_args && strpos($needle, '&') !== false) parse_str('page=' . $needle, $needle_args);
    $entry_page = isset($entry_args['page']) ? (string) $entry_args['page'] : $entry_slug;
    $needle_page = isset($needle_args['page']) ? (string) $needle_args['page'] : $needle;

    if ($entry_page !== $needle_page) return false;
    foreach ($needle_args as $key => $value) {
        if ($key === 'page') continue;
        if (!isset($entry_args[$key]) || (string) $entry_args[$key] !== (string) $value) return false;
    }
    return true;
}

add_action('admin_menu', function (): void {
    global $submenu;
    $parent = 'wu-toolbox-modular';
    if (empty($submenu[$parent]) || !function_exists('wutm_modules')) return;

    $groups = wutm_grouped_modules();

    $entries = $submenu[$parent];
    $ordered = [];
    $used = [];

    // Keep the dashboard link first.
    foreach ($entries as $index => $entry) {
        if (($entry[2] ?? '') === $parent) {
            $ordered[] = $entry;
            $used[$index] = true;
            break;
        }
    }

    foreach ($entries as $index => $entry) {
        if (($entry[2] ?? '') === 'wutm-sharing-overview') {
            if (wutm_toolbox_hidden() && wutm_toolbox_is_owner()) $ordered[] = $entry;
            $used[$index] = true;
        }
    }

    foreach ($groups as $group => $items) {
        $group_entries = [];
        foreach ($items as $key => $module) {
            $external_settings_active = !empty($module['settings_when_active'])
                && function_exists('wutm_third_party_plugin_active')
                && wutm_third_party_plugin_active($key);
            if ((!wutm_is_enabled($key) && !$external_settings_active) || ((($module['tag'] ?? '') === '第三方外掛') && !$external_settings_active)) continue;
            $needles = ['wu-' . $key];
            if (!empty($module['settings_page'])) $needles[] = (string) $module['settings_page'];
            if (!empty($module['settings_url'])) {
                $query = wp_parse_url((string) $module['settings_url'], PHP_URL_QUERY);
                if (is_string($query)) {
                    $settings_args = [];
                    parse_str($query, $settings_args);
                    if (!empty($settings_args['page'])) $needles[] = (string) $settings_args['page'];
                }
            }
            foreach ($entries as $index => $entry) {
                $slug = (string) ($entry[2] ?? '');
                if (isset($used[$index]) || !array_filter($needles, static fn($needle) => wutm_menu_slug_matches($slug, $needle))) continue;
                $entry[0] = $module['name'];
                $group_entries[] = $entry;
                $used[$index] = true;
                break;
            }
            foreach ((array) ($module['related_pages'] ?? []) as $related_slug) {
                foreach ($entries as $index => $entry) {
                    if (isset($used[$index]) || !wutm_menu_slug_matches((string) ($entry[2] ?? ''), (string) $related_slug)) continue;
                    $group_entries[] = $entry;
                    $used[$index] = true;
                    break;
                }
            }
        }
        if ($group_entries) {
            $group_slug = 'wutm-group-' . sanitize_title($group);
            $ordered[] = ['<span class="wutm-submenu-group-label">' . esc_html($group) . '</span>', 'read', $group_slug];
            foreach ($group_entries as $entry) $ordered[] = $entry;
        }
    }

    // Preserve any third-party/custom submenu entries not represented in the registry.
    foreach ($entries as $index => $entry) {
        if (!isset($used[$index])) $ordered[] = $entry;
    }
    $submenu[$parent] = $ordered;
}, 9999);

function wutm_hidden_installer_menu_slugs(): array {
    if (!function_exists('wutm_modules')) return [];
    $slugs = [];
    foreach (wutm_modules() as $key => $module) {
        if (($module['tag'] ?? '') !== '第三方外掛' || !empty($module['settings_when_active'])) continue;
        $slugs[] = 'wu-' . sanitize_key($key);
    }
    return $slugs;
}

/** Hide installer shortcuts without removing registered page access or native plugin menus. */
add_action('admin_head', function (): void {
    $selectors = [];
    foreach (wutm_hidden_installer_menu_slugs() as $slug) {
        $selectors[] = '#adminmenu .wp-submenu li:has(>a[href="admin.php?page=' . $slug . '"])';
    }
    if ($selectors) echo '<style>' . implode(',', $selectors) . '{display:none!important}</style>';
    // Keep category dividers as non-interactive labels, but let WordPress own
    // submenu visibility, positioning, and folded/mobile behavior again.
    echo '<style>#adminmenu .wp-submenu a:has(>.wutm-submenu-group-label){pointer-events:none!important;cursor:default!important;text-decoration:none!important}#adminmenu .wutm-submenu-group-label{display:block!important;margin:9px 10px 2px!important;padding:7px 10px 5px!important;border-top:1px solid rgba(255,255,255,.2)!important;color:#72aee6!important;font-size:11px!important;font-weight:700!important;letter-spacing:.03em!important;line-height:18px!important;white-space:normal!important;overflow-wrap:anywhere!important}</style>';
});

/** Preserve the classic grouped list: category rows are labels, never fake links. */
add_action('admin_footer', function (): void {
    echo '<script>document.querySelectorAll("#adminmenu .wutm-submenu-group-label").forEach(function(label){var link=label.closest("a");if(!link)return;link.setAttribute("aria-disabled","true");link.setAttribute("tabindex","-1");link.addEventListener("click",function(event){event.preventDefault();});});</script>';
});

/** Record registered Toolbox links before any menu editor moves or renames them. */
add_action('admin_menu', static function (): void {
    global $menu, $submenu;
    foreach (array_merge([''=> (array)$menu], (array)$submenu) as $parent=>$entries) {
        foreach ($entries as $entry) {
            $slug=(string)($entry[2]??'');
            if ($slug==='' || empty($entry[1])) continue;
            $hook=get_plugin_page_hook($slug,$parent);
            if (!$hook || !wutm_admin_design_hook($hook)) continue;
            $GLOBALS['wutm_registered_admin_pages'][$slug]=['hook'=>$hook,'cap'=>$entry[1]];
        }
    }
}, 9998);

/** Read the final WordPress menu so hidden links stay hidden in the Toolbox. */
function wutm_admin_navigation(): array {
    global $menu, $submenu;
    if (!wutm_toolbox_can_view()) return [];
    $registered=$GLOBALS['wutm_registered_admin_pages']??[];
    $registered=array_diff_key($registered,array_flip(wutm_hidden_installer_menu_slugs()));
    $links=[];
    foreach (array_merge([(array)$menu],array_values((array)$submenu)) as $entries) {
        foreach ($entries as $entry) {
            $slug=(string)($entry[2]??'');
            if (!isset($registered[$slug]) || isset($links[$slug]) ||
                !current_user_can($entry[1]) || !current_user_can($registered[$slug]['cap'])) continue;
            $url=menu_page_url($slug,false);
            if (!$url) continue;
            $links[$slug]=['url'=>$url,'hook'=>$registered[$slug]['hook'],'name'=>wp_strip_all_tags($entry[0]),'group'=>'管理'];
        }
    }
    if (!wutm_toolbox_hidden() || !wutm_toolbox_is_owner()) unset($links['wutm-sharing-overview']);
    $shared=wutm_toolbox_can_manage()?null:wutm_toolbox_shared_modules();
    $modules=[];
    foreach (wutm_grouped_modules() as $group=>$items) {
        foreach ($items as $key=>$module) {
            $targets=array_merge(['wu-'.$key,$module['settings_page']??''],(array)($module['related_pages']??[]));
            $query=wp_parse_url($module['settings_url']??'',PHP_URL_QUERY);
            if (is_string($query)) {
                parse_str($query,$parts);
                if (!empty($parts['page'])) $targets[]=$parts['page'];
            }
            foreach ($links as $slug=>$link) {
                if (!array_filter($targets,static fn($target)=>$target!=='' && wutm_menu_slug_matches($slug,(string)$target))) continue;
                if ($shared!==null && !isset($shared[$key])) continue;
                $links[$slug]['group']=$group;
                $links[$slug]['description']=$module['description'];
                $modules[$slug]=true;
            }
        }
    }
    if ($shared!==null) {
        $links=array_intersect_key($links,$modules+['wu-toolbox-modular'=>true]);
    }
    return $links;
}

function wutm_render_admin_navigation(): void {
    if (!function_exists('menu_page_url')) return;
    $links=wutm_admin_navigation();
    if (!$links) return;
    $screen=get_current_screen();
    $groups=[];
    $current=null;
    foreach ($links as $slug=>$link) {
        $link['current']=$link['hook']===$screen->id;
        if ($link['current']) $current=$link;
        if ($slug!=='wu-toolbox-modular') $groups[$link['group']][]=$link;
    }
    $render=static function(array $link): void {
        printf('<a href="%s"%s>%s</a>',esc_url($link['url']),$link['current']?' aria-current="page"':'',esc_html($link['name']));
    };
    ?>
    <div class="wutm-admin-masthead">
        <div class="wutm-admin-identity">
            <span class="wutm-admin-brand" aria-hidden="true"><svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="m3 7 9-4 9 4v10l-9 4-9-4zM3 7l9 4 9-4M12 11v10"/></svg></span>
            <div><strong>Wu Toolbox</strong> <span class="wutm-admin-release">v<?php echo esc_html(WUTM_VERSION); ?></span>
            <p><?php echo esc_html($current['description']??'網站工具與模組設定'); ?></p></div>
        </div>
        <nav class="wutm-admin-nav" aria-label="Toolbox 設定導覽">
            <?php if (isset($links['wu-toolbox-modular'])) $render(['name'=>'功能總覽','current'=>$links['wu-toolbox-modular']['hook']===$screen->id]+$links['wu-toolbox-modular']); ?>
            <?php foreach ($groups as $group=>$items): ?>
                <details<?php if (array_filter($items,static fn($link)=>$link['current'])) echo ' class="wutm-current-group"'; ?>>
                    <summary><?php echo esc_html($group); ?></summary>
                    <div class="wutm-admin-nav-list"><?php foreach ($items as $link) $render($link); ?></div>
                </details>
            <?php endforeach; ?>
        </nav>
    </div>
    <?php
}
