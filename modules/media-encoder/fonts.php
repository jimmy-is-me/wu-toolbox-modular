<?php
defined('ABSPATH') || exit;

const WME_FONT_SHA256 = '864727d210d54f2537bbe23b3a839436c3992af72de9322af5270897246bd44f';
const WME_FONT_BYTES = 11941968;
const WME_FONT_RELEASE = 'v4.6.3';
const WME_FONT_VERSION = '2.004-H2';
const WME_FONT_URL = 'https://raw.githubusercontent.com/jimmy-is-me/wu-toolbox-modular/e1b7b0d8d5d371bd6387fa31997ff7286beeda4e/modules/media-encoder/fonts/NotoSansTC.ttf';
const WME_FONT_FILENAME = 'NotoSansTC-WUTM.ttf';
const WME_FONT_TEST = '繁體中文浮水印 · 臺灣與準確預覽 · Sample 123';

class WmeFontUnavailable extends WmeSkipImage {}

function wme_font_directory(): string {
    return WP_CONTENT_DIR.'/wutm-fonts';
}

function wme_font_id(string $value): bool {
    return $value==='' || (strlen($value)<=255 && basename($value)===$value
        && strpos($value,chr(92))===false && !preg_match('/[[:cntrl:]]/',$value)
        && preg_match('/\\.(ttf|otf)$/iD',$value));
}

/** Filtered paths and URLs still have to resolve inside a permitted directory. */
function wme_font_local(string $file, string $root): string {
    if (!preg_match('/\\.(ttf|otf)$/iD',$file)) return '';
    $base=realpath($root);
    $path=realpath($file);
    if (!$base || !$path || !is_file($path) || !is_readable($path)) return '';
    $base=trailingslashit(wp_normalize_path($base));
    $path=wp_normalize_path($path);
    $inside=DIRECTORY_SEPARATOR==='\\' ? stripos($path,$base)===0 : strpos($path,$base)===0;
    if (!$inside || filesize($path)<12 || filesize($path)>16777216) return '';
    $handle=@fopen($path,'rb');
    if (!$handle) return '';
    $magic=fread($handle,4);
    fclose($handle);
    return in_array($magic,["\x00\x01\x00\x00",'OTTO','true'],true)?$path:'';
}

/** Validate that FreeType or Imagick can open the file, with a request-local cache. */
function wme_font_usable(string $file, ?bool $imagick=null): bool {
    static $tested=[];
    $key=$file.'|'.json_encode(wme_file_stat($file)).'|'.json_encode($imagick);
    if (isset($tested[$key])) return $tested[$key];
    $passes=false;
    if ($imagick!==true && function_exists('imagettfbbox')) {
        $passes=(bool)@imagettfbbox(24,0,$file,WME_FONT_TEST);
    }
    if (!$passes && $imagick!==false && class_exists('Imagick')) {
        try {
            $draw=new ImagickDraw();
            $draw->setFont($file);
            $draw->setFontSize(24);
            $image=new Imagick();
            $passes=!empty($image->queryFontMetrics($draw,WME_FONT_TEST)['textWidth']);
        } catch (Throwable $failure) { $passes=false; }
    }
    return $tested[$key]=$passes;
}

function wme_font_candidates(): array {
    $dir=wme_font_directory();
    $candidates=[];
    $provenance=(array)get_option('wme_font_provenance',[]);
    foreach (array_slice(is_link($dir)?[]:(glob($dir.'/*') ?: []),0,100) as $file) {
        $id=basename($file);
        if ($id[0]==='.' || !preg_match('/\\.(ttf|otf|woff2?)$/iD',$id)) continue;
        $candidates[$id]=['name'=>$provenance[$id]['name']??$id,'source'=>$id===WME_FONT_FILENAME?'備用字型':'自行提供',
            'file'=>wme_font_local($file,$dir)];
    }
    if (function_exists('wp_get_global_settings') && function_exists('get_stylesheet_directory')) {
        $families=wp_get_global_settings(['typography','fontFamilies']);
        $roots=[
            [get_stylesheet_directory_uri(),get_stylesheet_directory(),'stylesheet'],
            [get_template_directory_uri(),get_template_directory(),'template'],
        ];
        if (function_exists('wp_get_font_dir')) {
            $fontDir=wp_get_font_dir();
            if (isset($fontDir['baseurl'],$fontDir['basedir'])) $roots[]=[$fontDir['baseurl'],$fontDir['basedir'],'library'];
        }
        foreach ((array)$families as $set) foreach ((array)$set as $family) {
            if (count($candidates)>=150 || !is_array($family)) continue;
            foreach ((array)($family['fontFace']??[]) as $face) foreach ((array)($face['src']??[]) as $src) {
                if (!is_string($src) || !preg_match('/\\.(ttf|otf|woff2?)$/iD',$src)) continue;
                foreach ($roots as [$url,$root,$scope]) {
                    $prefix=trailingslashit($url);
                    if (strpos($src,$prefix)===0) $relative=rawurldecode(substr($src,strlen($prefix)));
                    elseif ($scope!=='library' && strpos($src,'file:./')===0) $relative=substr($src,7);
                    else continue;
                    if (!$relative || strpos($relative,chr(92))!==false || preg_match('~(?:^|/)\.{1,2}(?:/|$)|[[:cntrl:]]~',$relative)) continue;
                    $id='site-'.substr(hash('sha256',$scope.'/'.$relative),0,32).'.'.strtolower(pathinfo($relative,PATHINFO_EXTENSION));
                    $local=wme_font_local($root.'/'.$relative,$root);
                    if (!$local && $scope==='stylesheet' && strpos($src,'file:./')===0 && !is_file($root.'/'.$relative)) continue;
                    $candidates[$id]=['name'=>($family['name']??$family['fontFamily']??'網站字型').' · '.basename($relative),
                        'source'=>'網站本機字型','file'=>$local];
                    break;
                }
            }
        }
    }
    return $candidates;
}

function wme_fonts(bool $refresh=false): array {
    static $fonts;
    if (!$refresh && $fonts!==null) return $fonts;
    $fonts=[];
    foreach (wme_font_candidates() as $id=>$candidate) {
        if ($candidate['file']) $fonts[$id]=$candidate['file'];
    }
    $default=$fonts[WME_FONT_FILENAME]??$fonts['NotoSansTC.ttf']??'';
    if ($default && wme_font_usable($default)) return $fonts=[''=>$default]+$fonts;
    return $fonts;
}

function wme_require_font(array $profile, ?bool $imagick=null): string {
    $file=wme_fonts()[$profile['font']??'']??'';
    if (!$file || !wme_font_usable($file,$imagick)) {
        throw new WmeFontUnavailable('略過文字浮水印：字型遺失或不相容，請到媒體編碼器安裝或選擇字型');
    }
    return $file;
}

function wme_font_digest(string $file, bool $verify=false): string {
    static $hashes=[];
    $key=sha1($file.serialize(wme_file_stat($file)));
    if ($verify || !isset($hashes[$key])) $hashes[$key]=hash_file('sha256',$file) ?: '';
    return $hashes[$key];
}
