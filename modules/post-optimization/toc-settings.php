<?php
defined('ABSPATH') || exit;

// Label, default, then choices or numeric bounds. Shared by validation and controls.
function wu_toc_fields(): array {
    return [
        'mode'=>['目錄顯示模式','inline',['inline'=>'傳統內嵌式目錄','island'=>'Dynamic Island 動態島目錄','both'=>'傳統目錄＋Dynamic Island']],
        'numbers'=>['顯示階層編號',true],
        'desktop'=>['桌面版啟用',true], 'mobile'=>['手機版啟用',true],
        'position'=>['底部位置','center',['left'=>'左側','center'=>'中央','right'=>'右側']],
        'gap'=>['底部間距',30,0,320], 'width'=>['收合寬度',280,160,560],
        'expanded'=>['展開寬度',340,260,760], 'height'=>['展開最大高度',400,220,900],
        'chapter'=>['顯示目前章節',true], 'ring'=>['閱讀進度圓環',true],
        'percent'=>['面板進度百分比',true], 'arrow'=>['展開箭頭',false],
        'overlay'=>['背景遮罩',true], 'blur'=>['背景模糊（需開啟遮罩）',true],
        'close'=>['選擇章節後收合',true], 'motion'=>['動畫效果',true],
        'z'=>['Z-index',9990,1,2147483646],
        'timing'=>['顯示時機','now',['now'=>'立即顯示','article'=>'進入文章內容後']],
        'theme'=>['配色','site',['site'=>'跟隨網站配色','system'=>'跟隨系統深淺色','light'=>'固定淺色','dark'=>'固定深色','custom'=>'自訂背景與文字']],
        'accent'=>['主題色','#5379fa'], 'background'=>['自訂背景色','#141820'], 'ink'=>['自訂文字色','#ffffff'],
        'radius'=>['展開圓角',24,0,48],
    ];
}

function wu_toc_settings($input = null): array {
    $saving = $input !== null;
    $input = (array) ($input ?? get_option('wu_toc_island', []));
    $out = [];
    foreach (wu_toc_fields() as $key=>$field) {
        $default = $field[1];
        $value = is_scalar($input[$key] ?? null) ? $input[$key] : $default;
        if (is_bool($default)) $value = isset($input[$key]) ? in_array($input[$key], [1,'1',true], true) : (!$saving && $default);
        elseif (is_int($default)) $value = is_numeric($value) ? max($field[2], min($field[3], (int)$value)) : $default;
        elseif (isset($field[2])) $value = isset($field[2][$value]) ? $value : $default;
        elseif (!preg_match('/^#[a-f0-9]{6}$/iD', $value)) $value = $default;
        $out[$key] = $value;
    }
    $levels = array_intersect(['2','3','4','5','6'], array_filter((array)($input['levels'] ?? []), 'is_scalar'));
    $out['levels'] = array_values($levels ?: ['2','3','4','5','6']);
    return $out;
}

function wu_toc_assets(bool $island, bool $preview = false): void {
    wp_enqueue_style('wu-post-toc', WUTM_URL.'assets/css/post-toc.css', [], WUTM_VERSION);
    if (!$preview) wp_enqueue_script('wu-post-toc', WUTM_URL.'assets/js/post-toc.js', [], WUTM_VERSION, true);
    if (!$island) return;
    wp_enqueue_style('wu-toc-island', WUTM_URL.'assets/css/toc-island.css', ['wu-post-toc'], WUTM_VERSION);
    wp_enqueue_script('wu-toc-island', WUTM_URL.'assets/js/toc-island.js', $preview ? [] : ['wu-post-toc'], WUTM_VERSION, true);
}

add_action('admin_enqueue_scripts', static function () {
    if (($_GET['page'] ?? '') === 'wu-post-optimization' && current_user_can('manage_options')) wu_toc_assets(true, true);
});

function wu_toc_controls(): void {
    $values = wu_toc_settings();
    ?>
    <tr><th>標題階層</th><td>
        <?php foreach (range(2,6) as $level) : ?>
            <label><input type="checkbox" name="wu_toc[levels][]" value="<?php echo $level; ?>" <?php checked(in_array($level,$values['levels'])); ?>> H<?php echo $level; ?></label>
        <?php endforeach; ?>
        <p class="description">全部取消時沿用 H2～H6。未啟用動態島的裝置會保留內嵌目錄。</p>
    </td></tr>
    <?php foreach (wu_toc_fields() as $key=>$field) :
        if ($key === 'desktop' || $key === 'theme') : ?>
            <tr><th colspan="2"><h3><?php echo $key === 'desktop' ? 'Dynamic Island 動態島' : '動態島外觀'; ?></h3></th></tr>
        <?php endif;
        $id = 'wu-toc-'.$key;
        $name = 'wu_toc['.$key.']';
        $v = $values[$key]; ?>
        <tr><th scope="row"><label for="<?php echo esc_attr($id); ?>"><?php echo esc_html($field[0]); ?></label></th><td>
        <?php if (is_bool($field[1])) : ?>
            <input type="checkbox" id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>" value="1" <?php checked($v); ?>>
        <?php elseif (is_int($field[1])) : ?>
            <input type="number" id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>" min="<?php echo $field[2]; ?>" max="<?php echo $field[3]; ?>" value="<?php echo (int)$v; ?>"> <?php echo $key==='z' ? '' : 'px'; ?>
        <?php elseif (isset($field[2])) : ?>
            <select id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>">
                <?php foreach ($field[2] as $value=>$label) : ?>
                    <option value="<?php echo esc_attr($value); ?>" <?php selected($v,$value); ?>><?php echo esc_html($label); ?></option>
                <?php endforeach; ?>
            </select>
        <?php else : ?>
            <input type="color" id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr($v); ?>">
        <?php endif; ?>
        </td></tr>
    <?php endforeach; ?>
    <tr><th>動態島即時預覽</th><td>
        <label>模擬閱讀進度 <input type="range" min="0" max="100" value="35" id="wu-toc-demo-progress"></label>
        <div class="wu-toc-demo" data-wu-preview></div>
        <p class="description">點擊膠囊、章節或拖動滑桿。預覽不受前台裝置開關限制，底部固定工具列可透過間距避開。</p>
    </td></tr>
    <?php
}
