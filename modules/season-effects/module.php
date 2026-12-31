<?php
defined('ABSPATH') || exit;

const WUTM_SEASONS = ['spring'=>'春季櫻花','summer'=>'夏季螢火蟲','autumn'=>'秋季落葉','winter'=>'冬季飄雪'];
const WUTM_SEASON_DEVICES = ['desktop'=>'桌機','tablet'=>'平板','mobile'=>'手機'];
const WUTM_SEASON_PARAMS = ['power'=>'粒子密度 %','count'=>'基準數量','size'=>'粒子大小 %','speed'=>'飄動速度 %','opacity'=>'透明度 %','wind'=>'風力強度 %'];

function wutm_season_settings($raw) {
    $raw = is_array($raw) ? $raw : [];
    $out = [];
    foreach (['mode'=>['manual','auto','dates'],'season'=>array_keys(WUTM_SEASONS),'scope'=>['all','home','selected']] as $key=>$choices) {
        $out[$key] = in_array($raw[$key] ?? '', $choices, true) ? $raw[$key] : $choices[0];
    }
    foreach (['active'=>0,'commerce'=>1,'desktop'=>1,'tablet'=>1,'mobile'=>1] as $k=>$default)
        $out[$k] = !empty($raw[$k] ?? $default);
    foreach (['include','exclude'] as $k)
        $out[$k] = implode(',',array_filter(wp_parse_id_list((string)($raw[$k] ?? ''))));
    foreach (WUTM_SEASON_DEVICES as $k=>$label)
        $out[$k.'_power'] = max(0,min(150,(int)($raw[$k.'_power'] ?? 100)));
    foreach (array_keys(WUTM_SEASONS) as $i=>$key) {
        $out[$key.'_repeat'] = !empty($raw[$key.'_repeat'] ?? true);
        foreach (['start','end'] as $field) {
            $k = $key.'_'.$field;
            $v = (string)($raw[$k] ?? '');
            $out[$k] = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$v,$m) && checkdate($m[2],$m[3],$m[1]) ? $v : '';
        }
        foreach (WUTM_SEASON_PARAMS as $field=>$label) {
            $k = $key.'_'.$field;
            $default = ['opacity'=>85,'count'=>[34,26,22,90][$i]][$field] ?? 100;
            $out[$k] = max(in_array($field,['size','speed','count'],true)?1:0,min($field==='opacity'?100:200,(int)($raw[$k] ?? $default)));
        }
    }
    return $out;
}

function wutm_season_load($options, $preview=false) {
    $options['zone'] = wp_timezone_string();
    $options['preview'] = $preview;
    add_filter('script_loader_tag', static function ($tag,$handle) {
        return $handle==='wutm-seasons' ? str_replace('<script ', '<script data-cfasync="false" ', $tag) : $tag;
    }, 10, 2);
    wp_enqueue_script('wutm-seasons',WUTM_URL.'modules/season-effects/seasons.js',[],WUTM_VERSION . '-' . filemtime(__DIR__.'/seasons.js'),true);
    wp_add_inline_script('wutm-seasons','window.wutmSeasons='.wp_json_encode($options).';','before');
}

add_action('wp_enqueue_scripts',static function () {
    $o = wutm_season_settings(get_option('wutm_seasons',[]));
    if (!$o['active'] || is_feed() || is_embed() || (!$o['desktop'] && !$o['tablet'] && !$o['mobile'])) return;
    if ($o['commerce'] && ((function_exists('is_cart') && is_cart()) || (function_exists('is_checkout') && is_checkout()) || (function_exists('is_account_page') && is_account_page()))) return;
    $id = is_singular() ? (string)get_queried_object_id() : '0';
    if (in_array($id,explode(',',$o['exclude']),true)) return;
    if ($o['scope']==='home' && !is_front_page()) return;
    if ($o['scope']==='selected' && !in_array($id,explode(',',$o['include']),true)) return;
    unset($o['include'],$o['exclude']);
    wutm_season_load($o);
});

if (is_admin()) require_once __DIR__.'/admin.php';
