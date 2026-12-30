<?php
defined('ABSPATH') || exit;
require_once __DIR__ . '/dashboard-health.php';
require_once __DIR__ . '/module-icons.php';

function wutm_third_party_plugin_file(string $key): string {
    $plugins = [
        'wp-booking' => 'wp-booking/wp-booking.php',
        'wp-downgrade' => 'wp-downgrade/wp-downgrade.php',
        'wordfence' => 'wordfence/wordfence.php',
        'rank-math-seo' => 'seo-by-rank-math/rank-math.php',
        'instant-images' => 'instant-images/instant-images.php',
        'updraftplus' => 'updraftplus/updraftplus.php',
        'wpvivid' => 'wpvivid-backuprestore/wpvivid-backuprestore.php',
        'translatepress' => 'translatepress-multilingual/index.php',
        'gtranslate' => 'gtranslate/gtranslate.php',
        'loco-translate' => 'loco-translate/loco.php',
        'fluent-smtp' => 'fluent-smtp/fluent-smtp.php',
        'wpcode' => 'insert-headers-and-footers/ihaf.php',
        'woocommerce' => 'woocommerce/woocommerce.php',
    ];
    return $plugins[$key] ?? '';
}

function wutm_third_party_plugin_active(string $key): bool {
    $plugin = wutm_third_party_plugin_file($key);
    if ($plugin === '') return false;
    if (!function_exists('is_plugin_active')) require_once ABSPATH . 'wp-admin/includes/plugin.php';
    return (bool) wutm_dashboard_optional('plugin-status', static function () use ($plugin): bool {
        return is_plugin_active($plugin) || (is_multisite() && is_plugin_active_for_network($plugin));
    }, false);
}

function wutm_module_settings_url(array $module, string $key): string {
    if (!empty($module['settings_url'])) return admin_url(ltrim((string) $module['settings_url'], '/'));
    return admin_url('admin.php?page=' . ($module['settings_page'] ?? ('wu-' . $key)));
}

function wutm_render_admin_page(): void {
    $level = ob_get_level(); ob_start();
    try {
        wutm_render_admin_page_content();
        $html = (string) ob_get_clean();
        wutm_dashboard_problem_notice(); echo $html;
    } catch (Throwable $error) {
        while (ob_get_level() > $level) ob_end_clean();
        wutm_dashboard_record('dashboard-render', $error);
        echo '<div class="wrap wutm-ui-root"><h1>Wu Toolbox Modular</h1><p>面板載入遇到錯誤，已保留原有模組、授權及帳號設定。請重新載入；若仍有問題，請提供檢查編號協助定位。</p>';
        wutm_dashboard_problem_notice();
        echo '<p><a class="button" href="' . esc_url(admin_url('admin.php?page=wu-toolbox-modular')) . '">重新載入面板</a></p></div>';
    }
}
function wutm_render_admin_page_content(): void {
    if (!wutm_toolbox_can_view()) {
        echo '<div class="wrap wutm-ui-root"><h1>Wu Toolbox Modular</h1><p role="status">此帳號目前沒有面板存取權限，或沒有已開放且啟用的模組。請由指定主帳號確認「授權與更新」的顯示設定。系統未自動變更任何權限。</p></div>';
        return;
    }
    require_once __DIR__ . '/admin-guides.php';
    $shared_view = !wutm_toolbox_can_manage();
    $modules = wutm_modules();
    $groups = wutm_grouped_modules();
    if ($shared_view) {
        $modules = wutm_toolbox_shared_modules();
        foreach ($groups as $name => $items) {
            $groups[$name] = array_intersect_key($items, $modules);
            if (!$groups[$name]) unset($groups[$name]);
        }
    }
    if (!wutm_admin_menu_editor_can_edit()) {
        unset($modules['admin-menu-editor'], $groups[wutm_module_category('admin-menu-editor')]['admin-menu-editor']);
    }
    // Resolve optional plugin status before rendering any mutable controls.
    foreach ($modules as $key => $module) {
        if (($module['tag'] ?? '') === '第三方外掛') wutm_third_party_plugin_active($key);
    }
    $licensed = function_exists('wutm_license_is_valid') && wutm_dashboard_optional('license-status', static function (): bool { return wutm_license_is_valid(); }, false);
    $real_modules = array_filter($modules, static function (array $module): bool { return empty($module['navigation']); });
    $enabled = count(array_filter($real_modules, static function (array $module, string $key): bool {
        return (wutm_is_enabled($key) && ($key !== 'wp-booking' || wutm_third_party_plugin_active($key)))
            || (($module['tag'] ?? '') === '第三方外掛' && wutm_third_party_plugin_active($key));
    }, ARRAY_FILTER_USE_BOTH));
    $dashboard_degraded = (bool) wutm_dashboard_problems();
    if ($dashboard_degraded) $licensed = false;
    ?>
    <div class="wrap wutm-wrap">
      <header class="wutm-header"><div><h1>功能總覽</h1><p>搜尋並管理可用的網站工具。</p></div><div class="wutm-hero-metrics"><span class="wutm-metric-label">已啟用模組</span><div class="wutm-metric-value"><strong class="wutm-enabled-count"><?php echo esc_html((string) $enabled); ?></strong><span>/ <?php echo esc_html((string) count($real_modules)); ?></span></div></div></header>
      <?php if (!$licensed && !$shared_view): ?><div class="notice notice-warning inline"><p><strong><?php echo $dashboard_degraded ? '面板資訊讀取異常，模組開關已暫時鎖定。' : '目前可使用 ' . count(array_filter($modules, static function ($item) { return !wutm_requires_license($item); })) . ' 項免費功能，完成授權後即可啟用其他進階模組。'; ?></strong>既有模組設定保持不變。 <a class="button button-small" href="#wutm-license">前往授權與更新</a></p></div><?php endif; ?>
      <div class="wutm-search-panel">
        <form class="wutm-module-search" role="search"><label class="screen-reader-text" for="wutm-module-search-input">搜尋功能</label><input id="wutm-module-search-input" type="search" placeholder="搜尋功能，例如：工具、版本、通知、結帳" autocomplete="off"><button type="submit" class="button button-primary">搜尋</button>
          <div class="wutm-module-tabs" role="tablist" aria-label="顯示模組">
            <span class="wutm-tab-indicator" aria-hidden="true"></span>
            <?php foreach (['all' => '全部模組', 'enabled' => '已開啟模組', 'disabled' => '未開啟模組', 'shared' => '開放模組'] as $filter_key => $filter_label): ?>
              <button type="button" id="wutm-tab-<?php echo esc_attr($filter_key); ?>" role="tab" class="wutm-module-tab" data-filter="<?php echo esc_attr($filter_key); ?>" aria-selected="<?php echo $filter_key === 'all' ? 'true' : 'false'; ?>" aria-controls="wutm-module-panels" tabindex="<?php echo $filter_key === 'all' ? '0' : '-1'; ?>"><?php echo esc_html($filter_label); ?><span class="wutm-tab-count" aria-hidden="true"></span></button>
            <?php endforeach; ?>
          </div>
        </form>
        <label class="wutm-category-picker">模組分類 <select id="wutm-category-select"><option value="">全部分類</option>
          <?php foreach ($groups as $group => $items): if (!$items) continue; ?>
            <option value="<?php echo esc_attr(substr(sha1($group),0,12)); ?>"><?php echo esc_html($group); ?></option>
          <?php endforeach; ?>
        </select></label>
        <nav class="wutm-category-nav" aria-label="模組分類快速導覽">
          <?php foreach ($groups as $group => $items): if (!$items) continue; ?>
            <a href="#wutm-group-<?php echo esc_attr(substr(sha1($group), 0, 12)); ?>"><?php echo esc_html($group); ?></a>
          <?php endforeach; ?>
        </nav>
        <div class="wutm-search-results" hidden><strong class="wutm-search-status" aria-live="polite"></strong><div class="wutm-search-result-list"></div></div>
      </div>
      <div class="wutm-notice-slot" aria-live="polite"></div>
      <div id="wutm-module-panels" role="tabpanel" aria-labelledby="wutm-tab-all">
      <p class="wutm-filter-empty" hidden>目前沒有符合此狀態的模組。</p>
      <?php foreach ($groups as $group => $items): if (!$items) continue; ?><section id="wutm-group-<?php echo esc_attr(substr(sha1($group), 0, 12)); ?>" class="wutm-module-group" tabindex="-1"><h2><?php echo esc_html($group); ?></h2><div class="wutm-grid">
        <?php foreach ($items as $key => $module):
            $is_navigation = !empty($module['navigation']);
            $parent_enabled = $is_navigation && wutm_is_enabled((string) ($module['parent_module'] ?? ''));
            $module_enabled = wutm_is_enabled($key) && ($key !== 'wp-booking' || wutm_third_party_plugin_active($key));
            $third_party_active = !empty($module['tag']) && $module['tag'] === '第三方外掛' && wutm_third_party_plugin_active($key);
            $on = $module_enabled || $third_party_active;
            $requires = $module['requires'] ?? '';
            $requires_module = (string) ($module['requires_module'] ?? '');
            $module_dependency_available = $requires_module === '' || wutm_is_enabled($requires_module);
            $requires_plugin = (string) ($module['external_plugin'] ?? '');
            $plugin_dependency_available = $requires_plugin === '' || wutm_third_party_plugin_active($requires_plugin);
            $available = $is_navigation ? $parent_enabled : ($module_dependency_available && $plugin_dependency_available && (empty($module['min_php']) || version_compare(PHP_VERSION, $module['min_php'], '>=')) && (!$requires || ($requires === 'woocommerce' && class_exists('WooCommerce')) || ($requires === 'translatepress' && class_exists('TRP_Translate_Press'))));
            $settings_url = wutm_module_settings_url($module, $key);
        ?>
        <article id="wutm-module-<?php echo esc_attr($key); ?>" class="wutm-card <?php echo $on ? 'on' : ''; ?>" tabindex="-1" data-module-name="<?php echo esc_attr($module['name']); ?>" data-search="<?php echo esc_attr($key . ' ' . $group . ' ' . $module['group'] . ' ' . $module['name'] . ' ' . $module['description'] . ' ' . ($module['search_keywords'] ?? '')); ?>" data-settings-url="<?php echo esc_url($settings_url); ?>" data-navigation="<?php echo $is_navigation ? '1' : '0'; ?>"><div class="wutm-icon"><?php echo wutm_module_icon($key,$module); ?></div><div class="wutm-card-body"><h3><?php echo esc_html($module['name']); ?><?php if (!wutm_requires_license($module)): ?> <span class="wutm-card-badge" style="background:#f5f6f7;color:#41454b;border:1px solid #dfe2e7">免費</span><?php endif; ?><?php if (!empty($module['development'])) : ?> <span class="wutm-development-badge">開發中</span><?php endif; ?><?php if (!empty($module['tag'])) : ?> <span class="wutm-card-badge"><?php echo esc_html($module['tag']); ?></span><?php endif; ?><?php if (!empty($module['badge'])) : ?> <span class="wutm-card-badge"><?php echo esc_html($module['badge']); ?></span><?php endif; ?><?php if ($is_navigation) : ?> <span class="wutm-card-badge">連接器功能</span><?php endif; ?><?php if ($third_party_active) : ?> <span class="wutm-card-badge">已開啟</span><?php endif; ?></h3><p><?php echo esc_html($module['description']); ?></p><?php wutm_admin_guide($key); if (!$available): ?><small><?php echo $requires_plugin !== '' ? '請先安裝並啟用 WU AI Card 外掛' : ($is_navigation ? '請先啟用 AI 連接器' : ($requires_module !== '' ? '請先啟用「' . esc_html($modules[$requires_module]['name'] ?? $requires_module) . '」' : '需要 ' . esc_html($requires === 'translatepress' ? 'TranslatePress Multilingual' : 'WooCommerce'))); ?></small><?php elseif (!$licensed && wutm_requires_license($module) && !$on): ?><small>完成授權後可啟用</small><?php endif; ?><div class="wutm-card-actions"><?php if (!$dashboard_degraded) wutm_render_module_share($key, $module, $on && $available); ?><?php if (($module_enabled || (!empty($module['settings_when_active']) && $third_party_active)) && $available): ?><a class="wutm-settings" href="<?php echo esc_url($settings_url); ?>"><?php echo esc_html($module['settings_label'] ?? ($is_navigation ? '開啟' : '設定')); ?></a><?php endif; ?></div></div><?php if (!$shared_view): ?><label class="wutm-switch"><input type="checkbox" role="switch" aria-label="<?php echo esc_attr($module['name']); ?>" data-module="<?php echo esc_attr($key); ?>" <?php checked($on); disabled($dashboard_degraded || !$available || $third_party_active || (!$licensed && wutm_requires_license($module) && !$on)); ?>><span aria-hidden="true"></span><small class="wutm-toggle-label" aria-hidden="true"></small></label><?php endif; ?></article>
            <?php endforeach; ?></div></section><?php endforeach; ?>
      </div>
      <?php if (!$shared_view) echo wutm_dashboard_fragment('license-panel', static function (): void { WUTM_License_Manager::instance()->render_panel(); }); ?>
      <footer class="wutm-footer">此模組由 <a href="https://wumetax.com/" target="_blank" rel="noopener noreferrer">Wumetax</a> 開發與維護 - <a href="https://wumetax.com/" target="_blank" rel="noopener noreferrer">Wumetax</a> 提供主機管理及網站開發</footer>
      <div class="wutm-floating-actions"><button type="button" class="wutm-float-button wutm-back-to-top">回到最上面</button></div>
    </div>
    <script>
    (function(){
        const slot=document.querySelector('.wutm-notice-slot');
        if(slot) document.querySelectorAll('#wpbody-content > .notice,.wutm-wrap > .notice,.wutm-header .notice').forEach(function(n){if(!slot.contains(n))slot.appendChild(n);});
        const form=document.querySelector('.wutm-module-search'),input=document.getElementById('wutm-module-search-input'),tabs=Array.from(document.querySelectorAll('.wutm-module-tab')),results=document.querySelector('.wutm-search-results'),status=document.querySelector('.wutm-search-status'),list=document.querySelector('.wutm-search-result-list');
        let activeFilter='all';
        const categorySelect=document.getElementById('wutm-category-select');
        categorySelect.addEventListener('change',applyFilter);
        const tabList=document.querySelector('.wutm-module-tabs'),panels=document.getElementById('wutm-module-panels');
        function clearMatches(){document.querySelectorAll('.wutm-card.is-search-match').forEach(function(card){card.classList.remove('is-search-match');});}
        function applyFilter(){
            let totalVisible=0;
            document.querySelectorAll('.wutm-module-group').forEach(function(group){
                let visible=0;
                group.querySelectorAll('.wutm-card').forEach(function(card){
                    card.hidden=activeFilter==='enabled'&&!card.classList.contains('on')||activeFilter==='disabled'&&card.classList.contains('on')||activeFilter==='shared'&&!card.querySelector('.wutm-share-toggle:checked');
                    if(!card.hidden)visible++;
                });
                const matchesCategory=!categorySelect.value||group.id==='wutm-group-'+categorySelect.value;
                group.hidden=visible===0||!matchesCategory;
                if(!group.hidden)totalVisible+=visible;
                const link=document.querySelector('.wutm-category-nav a[href="#'+group.id+'"]');if(link)link.hidden=group.hidden;
            });
            const cards=Array.from(document.querySelectorAll('.wutm-card')).filter(function(card){return card.dataset.navigation!=='1';});
            const enabledCount=document.querySelector('.wutm-header p strong');
            if(enabledCount)enabledCount.textContent=cards.filter(function(card){return card.classList.contains('on');}).length;
            tabs.forEach(function(tab,index){
                const selected=tab.dataset.filter===activeFilter;
                tab.setAttribute('aria-selected',String(selected));tab.tabIndex=selected?0:-1;
                const count=cards.filter(function(card){return tab.dataset.filter==='all'||(tab.dataset.filter==='shared'?!!card.querySelector('.wutm-share-toggle:checked'):(tab.dataset.filter==='enabled')===card.classList.contains('on'));}).length;
                tab.querySelector('.wutm-tab-count').textContent=count;tab.hidden=tab.dataset.filter==='shared'&&count===0&&activeFilter!=='shared';
                if(selected){tabList.style.setProperty('--wutm-tab-index',index);panels.setAttribute('aria-labelledby',tab.id);}
            });
            tabList.style.setProperty('--wutm-tab-count',tabs.filter(function(t){return !t.hidden;}).length);
            const empty=document.querySelector('.wutm-filter-empty');if(empty)empty.hidden=totalVisible!==0;
            if(results){results.hidden=true;list.replaceChildren();clearMatches();}
        }
        function selectFilter(tab,focus){
            if(activeFilter===tab.dataset.filter){if(focus)tab.focus();return;}
            activeFilter=tab.dataset.filter;applyFilter();if(focus)tab.focus();
            if(panels&&panels.animate&&!window.matchMedia('(prefers-reduced-motion: reduce)').matches){
                if(panels.getAnimations)panels.getAnimations().forEach(function(animation){animation.cancel();});
                panels.animate([{opacity:.65,transform:'translateY(4px)'},{opacity:1,transform:'translateY(0)'}],{duration:160,easing:'ease-out'});
            }
        }
        tabs.forEach(function(tab,index){
            tab.addEventListener('click',function(){selectFilter(tab,false);});
            tab.addEventListener('keydown',function(event){
                const visibleTabs=tabs.filter(function(t){return !t.hidden;}),position=visibleTabs.indexOf(tab);
                let next=null;
                if(event.key==='ArrowRight')next=(position+1)%visibleTabs.length;
                if(event.key==='ArrowLeft')next=(position-1+visibleTabs.length)%visibleTabs.length;
                if(event.key==='Home')next=0;if(event.key==='End')next=visibleTabs.length-1;
                if(next!==null){event.preventDefault();selectFilter(visibleTabs[next],true);}
            });
        });
        document.addEventListener('wutm-module-state-changed',applyFilter);document.addEventListener('wutm-module-share-changed',applyFilter);applyFilter();
        const categoryNav=document.querySelector('.wutm-category-nav');
        if (categoryNav) categoryNav.addEventListener('wheel', function(event) {
            if (event.ctrlKey || event.shiftKey || Math.abs(event.deltaX) >= Math.abs(event.deltaY)) return;
            const scale = event.deltaMode === 1 ? 16 : event.deltaMode === 2 ? categoryNav.clientWidth : 1;
            const current = categoryNav.scrollLeft;
            const next = Math.max(0, Math.min(current + event.deltaY * scale, categoryNav.scrollWidth - categoryNav.clientWidth));
            if (next === current) return;
            event.preventDefault();
            categoryNav.scrollLeft = next;
        }, {passive: false});
        if(categoryNav)categoryNav.addEventListener('click',function(event){
            const link=event.target.closest('a');if(!link)return;
            const group=document.getElementById(link.hash.slice(1));if(!group||group.hidden)return;
            event.preventDefault();group.scrollIntoView({behavior:window.matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth',block:'start'});group.focus({preventScroll:true});
        });
        if(form&&input&&results&&status&&list){
            form.addEventListener('submit',function(e){
                e.preventDefault();clearMatches();list.replaceChildren();
                const raw=input.value.trim(),query=raw.toLocaleLowerCase();
                if(!query){results.hidden=false;status.textContent='請輸入要尋找的功能名稱。';input.focus();return;}
                const matches=Array.from(document.querySelectorAll('.wutm-module-group:not([hidden]) .wutm-card:not([hidden])')).filter(function(card){return (card.dataset.search||'').toLocaleLowerCase().includes(query);});
                results.hidden=false;
                if(!matches.length){status.textContent='找不到符合「'+raw+'」的功能。';return;}
                status.textContent='已找到 '+matches.length+' 筆：'+matches.map(function(card){return card.dataset.moduleName||'';}).join('、');
                matches.forEach(function(card){const button=document.createElement('button');button.type='button';button.className='wutm-search-result';button.dataset.target=card.id;button.textContent=card.dataset.moduleName||'';list.appendChild(button);});
            });
            list.addEventListener('click',function(e){
                const button=e.target.closest('.wutm-search-result');if(!button)return;
                const card=document.getElementById(button.dataset.target);if(!card)return;
                clearMatches();card.classList.add('is-search-match');card.scrollIntoView({behavior:'smooth',block:'center'});setTimeout(function(){card.focus({preventScroll:true});},450);
            });
            input.addEventListener('input',function(){if(!input.value.trim()){results.hidden=true;list.replaceChildren();clearMatches();}});
        }
    }());
    document.addEventListener('change',function(e){if(!e.target.matches('.wutm-switch input'))return;const i=e.target;if(i.dataset.module==='product-shipping-restrict'&&!i.checked&&!confirm('停用後，商品限制與白名單將不再生效，專屬物流可能開放給所有商品。設定會保留。確定停用？')){i.checked=true;return}i.disabled=true;fetch(ajaxurl,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({action:'wutm_toggle_module',module:i.dataset.module,enabled:i.checked?1:0,nonce:'<?php echo esc_js(wp_create_nonce('wutm_toggle_module')); ?>'})}).then(r=>r.json()).then(r=>{const card=i.closest('.wutm-card');if(!r.success){i.checked=!i.checked;const message=r.data&&r.data.message?r.data.message:'設定儲存失敗。';const slot=document.querySelector('.wutm-notice-slot');if(slot){const notice=document.createElement('div');notice.className='notice notice-error';notice.innerHTML='<p></p>';notice.querySelector('p').textContent=message;slot.replaceChildren(notice)}return}if(i.dataset.module==='wp-booking'){window.location.reload();return}card.classList.toggle('on',i.checked);const share=card.querySelector('.wutm-share-toggle');if(share)share.disabled=!i.checked;document.dispatchEvent(new Event('wutm-module-state-changed'));const link=card.querySelector('.wutm-settings');if(i.checked&&!link){const a=document.createElement('a');a.className='wutm-settings';a.href=card.dataset.settingsUrl;a.textContent=card.dataset.navigation==='1'?'開啟':'設定';card.querySelector('.wutm-card-actions').appendChild(a)}else if(!i.checked&&link){link.remove()}}).catch(()=>i.checked=!i.checked).finally(()=>i.disabled=false)});
    document.addEventListener('change',function(e){
        const input=e.target;if(!input.matches('.wutm-share-toggle'))return;
        const old=!input.checked;input.disabled=true;
        fetch(ajaxurl,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({action:'wutm_share_module',module:input.dataset.shareModule,enabled:input.checked?1:0,nonce:'<?php echo esc_js(wp_create_nonce('wutm_share_module')); ?>'})})
        .then(r=>r.json()).then(r=>{if(!r.success)throw new Error(r.data&&r.data.message||'開放設定儲存失敗。');input.checked=!!r.data.enabled;input.closest('label').title='已儲存；其他管理員下次載入後台時生效。';})
        .catch(error=>{input.checked=old;const slot=document.querySelector('.wutm-notice-slot');if(slot){const notice=document.createElement('div');notice.className='notice notice-error';const p=document.createElement('p');p.textContent=error.message||'連線失敗，請重試。';notice.appendChild(p);slot.replaceChildren(notice);}})
        .finally(()=>{input.disabled=!input.closest('.wutm-card').classList.contains('on');document.dispatchEvent(new Event('wutm-module-share-changed'));});
    });
    (function(){
        const topButton=document.querySelector('.wutm-back-to-top');
        if(topButton)topButton.addEventListener('click',function(){window.scrollTo({top:0,behavior:'smooth'});});
    }());
    </script>
    <?php
}
