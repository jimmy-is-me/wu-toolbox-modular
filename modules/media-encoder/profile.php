<?php
defined('ABSPATH') || exit;

function wme_fonts(): array {
    static $localFonts;
    if ($localFonts!==null) return apply_filters('wutm_media_fonts',$localFonts);
    $fonts=[''=>__DIR__.'/fonts/NotoSansTC.ttf'];
    foreach (glob(WP_CONTENT_DIR.'/wutm-fonts/*') ?: [] as $path) {
        if (preg_match('/\.(ttf|otf)$/iD',$path) && is_file($path) && is_readable($path)) $fonts[basename($path)]=$path;
    }
    $localFonts=$fonts;
    return apply_filters('wutm_media_fonts',$localFonts);
}

function wme_fields(): array {
    return [
        'stamp'=>[
            'auto'=>['上傳時自動套印',false],
            'text'=>['文字（只用 Logo 請留空）','{site_name}'],
            'logo'=>['透明 Logo 附件 ID',0,0,2147483647],
            'font'=>['字型','',[]],
            'size'=>['字級 px',40,8,180],
            'color'=>['文字顏色','#ffffff'],
            'shadow'=>['文字陰影',true],
            'stroke'=>['深色描邊 px',0,0,5],
            'width'=>['Logo 寬度 px',100,12,500],
            'scale'=>['依圖寬等比縮放（基準 1200 px）',true],
            'opacity'=>['不透明度 %',65,1,100],
            'angle'=>['逆時針角度',0,-180,180],
            'position'=>['定位','br',['tl'=>'左上','tc'=>'上中','tr'=>'右上','ml'=>'左中','mc'=>'中央','mr'=>'右中','bl'=>'左下','bc'=>'下中','br'=>'右下','xy'=>'自訂']],
            'x'=>['自訂 X %',50,0,100], 'y'=>['自訂 Y %',50,0,100],
            'margin'=>['邊距 / 平鋪間距 px',32,0,500],
            'tile'=>['重複平鋪',false],
            'minw'=>['略過寬度小於 px',0,0,12000],
            'minh'=>['略過高度小於 px',0,0,12000],
            'ids'=>['排除附件 ID',''], 'names'=>['排除檔名含有',''],
            'cats'=>['排除父文章分類 ID',''], 'types'=>['排除父文章類型',''],
            'products'=>['排除 WooCommerce 商品',false],
        ],
        'privacy'=>[
            'privacy'=>['清除 GPS、序號與裝置識別資訊',false],
            'date'=>['保留拍攝日期',false],
            'camera'=>['保留相機型號',false],
        ],
    ];
}

function wme_clean(array $input): array {
    $out=[];
    foreach (wme_fields() as $fields) foreach ($fields as $key=>$spec) {
        $default=$spec[1];
        $value=is_scalar($input[$key]??null)?$input[$key]:$default;
        if (is_bool($default)) $out[$key]=!empty($input[$key]);
        elseif (is_int($default)) $out[$key]=max($spec[2],min($spec[3],(int)$value));
        elseif ($key==='font') $out[$key]=isset(wme_fonts()[$value])?$value:'';
        elseif ($key==='color') $out[$key]=sanitize_hex_color($value) ?: $default;
        elseif (isset($spec[2])) $out[$key]=isset($spec[2][$value])?$value:$default;
        else $out[$key]=wp_html_excerpt(sanitize_text_field($value),$key==='text'?100:500,'');
    }
    if ($out['logo'] && !current_user_can('edit_post',$out['logo'])) wp_die('無法使用該素材');
    return $out;
}

function wme_profile(): array {
    $settings=wutm_media_settings();
    $defaults=[];
    foreach (wme_fields() as $group) foreach ($group as $key=>$field) $defaults[$key]=$field[1];
    return (array)($settings['profiles'][$settings['profile']??'']??[])+$defaults+$settings;
}

function wme_variables(int $author): array {
    $name=get_bloginfo('name');
    return ['{site_name}'=>$name,'{site_domain}'=>wp_parse_url(home_url(),PHP_URL_HOST),
        '{year}'=>wp_date('Y'),'{author}'=>get_the_author_meta('display_name',$author),
        '{copyright}'=>'© '.wp_date('Y').' '.$name];
}

function wme_excluded(array $s,int $id,int $parent,string $file): bool {
    $values=static function($v){return preg_split('/[,，\s]+/u',$v,-1,PREG_SPLIT_NO_EMPTY);};
    $protected=[(int)get_theme_mod('custom_logo'),(int)get_option('site_icon')];
    foreach ($s['profiles']??[] as $profile) $protected[]=(int)($profile['logo']??0);
    if ($id && (in_array($id,$protected,true) || in_array($id,array_map('intval',$values($s['ids'])),true))) return true;
    foreach ($values($s['names']) as $part) if (stripos(basename($file),$part)!==false) return true;
    $size=getimagesize($file);
    if (!$size || $size[0]<$s['minw'] || $size[1]<$s['minh']) return true;
    if ($parent) {
        $type=get_post_type($parent);
        if (!$type || in_array($type,$values($s['types']),true) || ($s['products'] && in_array($type,['product','product_variation'],true))) return true;
        foreach (['category','product_cat'] as $tax) if ($s['cats'] && taxonomy_exists($tax)
            && has_term(array_map('intval',$values($s['cats'])),$tax,$parent)) return true;
    }
    if ($id && $s['products'] && class_exists('WooCommerce')) {
        global $wpdb;
        $found=$wpdb->get_var($wpdb->prepare("SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON p.ID=m.post_id
            WHERE p.post_type IN ('product','product_variation') AND ((m.meta_key='_thumbnail_id' AND m.meta_value=%s)
            OR (m.meta_key='_product_image_gallery' AND FIND_IN_SET(%d,m.meta_value))) LIMIT 1",(string)$id,$id));
        if ($found || $wpdb->last_error) return true;
    }
    return false;
}
