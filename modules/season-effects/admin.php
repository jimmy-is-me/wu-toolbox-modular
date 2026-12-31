<?php
defined('ABSPATH') || exit;
add_action('admin_menu',static function () {
    add_submenu_page('wu-toolbox-modular','四季特效','四季特效','manage_options','wu-season-effects','wutm_season_page');
},999);

function wutm_season_page() {
    if (!wutm_can_configure('season-effects')) wp_die('權限不足。');
    $saved = isset($_POST['season_options']);
    if ($saved) {
        check_admin_referer('wutm_season_save');
        update_option('wutm_seasons', wutm_season_settings(wp_unslash($_POST['season_options'])), false);
    }
    $o = wutm_season_settings(get_option('wutm_seasons',[]));
    $o['defaults'] = wutm_season_settings([]);
    wutm_season_load($o,true);
    wutm_admin_page_open('四季特效','在網站前景加入季節動畫。預覽可獨立試看，儲存後才會變更前台。');
    if ($saved) echo '<div class="notice notice-success"><p>已儲存設定。</p></div>';
    $field = static function ($key,$label,$type='checkbox',$max=200) use ($o) {
        $name = 'season_options['.esc_attr($key).']';
        $v = $o[$key];
        echo '<label style="display:inline-grid;gap:6px;margin:6px 12px 10px 0;vertical-align:bottom">'.esc_html($label);
        if (is_array($type)) {
            echo '<select name="'.$name.'">';
            foreach ($type as $value=>$title) echo '<option value="'.esc_attr($value).'" '.selected($v,$value,false).'>'.esc_html($title).'</option>';
            echo '</select>';
        } elseif ($type==='checkbox') {
            echo '<input type="hidden" name="'.$name.'" value="0"><input type="checkbox" name="'.$name.'" value="1" '.checked($v,true,false).'>';
        } elseif ($type==='number') {
            $min = preg_match('/_(count|size|speed)$/',$key)?1:0;
            echo '<input type="range" name="'.$name.'" min="'.$min.'" max="'.(int)$max.'" value="'.(int)$v.'">';
            echo '<output>'.(int)$v.'</output>';
        } else {
            echo '<input type="'.esc_attr($type).'" name="'.$name.'" value="'.esc_attr($v).'">';
        }
        echo '</label>';
    };
    ?>
    <form method="post" id="wutm-seasons">
    <?php wp_nonce_field('wutm_season_save'); ?>
    <section class="card" style="max-width:none">
    <h2>顯示規則</h2>
    <?php
    $field('active','啟用特效');
    $field('mode','切換方式',['manual'=>'手動指定','auto'=>'自動依季節','dates'=>'自訂日期']);
    $field('season','手動季節',WUTM_SEASONS);
    echo '<p>依網站時區，3、6、9、12 月起依序為春夏秋冬。自訂日期包含首尾兩天，未填完整不播放，重疊時依春夏秋冬優先。</p>';
    $field('scope','顯示範圍',['all'=>'全站','home'=>'僅首頁','selected'=>'指定文章或頁面']);
    $field('include','指定 ID（逗號分隔）','text');
    $field('exclude','排除 ID（優先）','text');
    $field('commerce','排除購物車、結帳及會員中心');
    echo '<h3>裝置與密度</h3>';
    foreach (WUTM_SEASON_DEVICES as $key=>$label) {
        $field($key,$label);
        $field($key.'_power',$label.'密度 %','number',150);
    }
    ?>
    </section>
    <section class="card" style="max-width:none">
    <h2>調整與即時預覽</h2>
    <p>基準數量乘以季節與裝置密度，手機再自動減量。速度 100% 為原速，調整密度不影響速度。每年重複只看月日，起日較晚即跨年。單次排程請填完整年份。</p>
    <label>試看季節 <select id="ws-season"><?php foreach(WUTM_SEASONS as $key=>$label) echo '<option value="'.esc_attr($key).'" '.selected($key,$o['season'],false).'>'.esc_html($label).'</option>'; ?></select></label>
    <label><input type="checkbox" id="ws-dark" checked> 深色背景</label>
    <label><input type="checkbox" id="ws-phone"> 手機預覽</label>
    <label>快捷預設 <select id="ws-preset">
        <option value="soft">輕柔</option><option value="natural" selected>自然</option>
        <option value="strong">明顯</option><option value="custom">自訂</option>
    </select></label>
    <p>套用預設只會調整試看季節的六個滑桿。調整滑桿即可自訂。</p>
    <button type="button" class="button" id="ws-replay">重新播放</button>
    <button type="button" class="button" id="ws-pause">暫停預覽</button>
    <canvas id="ws-canvas" aria-hidden="true" style="display:block;width:100%;height:260px;margin:14px auto;border-radius:10px"></canvas>
    <p id="ws-note" role="status"></p>
    <?php foreach(WUTM_SEASONS as $key=>$label): ?>
    <div data-season="<?php echo esc_attr($key); ?>">
    <?php
    foreach(WUTM_SEASON_PARAMS as $suffix=>$title) $field($key.'_'.$suffix,$title,'number',$suffix==='opacity'?100:200);
    echo '<div>';
    $field($key.'_start','排程開始','date');
    $field($key.'_end','排程結束','date');
    $field($key.'_repeat','每年重複');
    echo '</div>';
    ?>
    </div>
    <?php endforeach; ?>
    </section>
    <p><button class="button button-primary" type="submit">儲存設定</button> <button type="button" class="button" id="ws-reset">恢復預設值（儲存後生效）</button></p>
    </form>
    <?php wutm_admin_page_close();
}
