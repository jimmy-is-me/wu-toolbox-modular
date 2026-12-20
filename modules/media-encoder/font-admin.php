<?php
defined('ABSPATH') || exit;

function wme_font_upgrade_source(): string {
    $folder=defined('WUTM_FILE') ? basename(dirname(WUTM_FILE)) : 'wu-toolbox-modular';
    $backup=WP_CONTENT_DIR.'/upgrade-temp-backup/plugins/'.$folder.'/modules/media-encoder/fonts';
    foreach ([__DIR__.'/fonts',$backup] as $dir) {
        $file=wme_font_local($dir.'/NotoSansTC.ttf',$dir);
        if ($file && filesize($file)===WME_FONT_BYTES && hash_equals(WME_FONT_SHA256,wme_font_digest($file,true))) return $file;
    }
    return '';
}

/** Write a fully validated font before advertising its stable identifier. */
function wme_install_font(string $method, array $upload=[]): string {
    $dir=wme_font_directory();
    if ((!is_dir($dir) && !wp_mkdir_p($dir)) || is_link($dir) || !is_writable($dir)) return 'directory';
    require_once ABSPATH.'wp-admin/includes/file.php';
    $lock=@fopen($dir.'/.wutm-font-install.lock','c');
    if (!$lock) return 'directory';
    if (!flock($lock,LOCK_EX|LOCK_NB)) { fclose($lock); return 'busy'; }
    $temp='';
    try {
        $expected=WME_FONT_FILENAME;
        $name='';
        if ($method!=='upload' && is_file($dir.'/'.$expected)) {
            $existing=wme_font_local($dir.'/'.$expected,$dir);
            return $existing && hash_equals(WME_FONT_SHA256,wme_font_digest($existing,true)) && wme_font_usable($existing) ? 'already' : 'conflict';
        }
        $temp=wp_tempnam('wutm-font',trailingslashit($dir));
        if (!$temp || realpath(dirname($temp))!==realpath($dir)) return 'directory';
        if ($method==='download') {
            $response=wp_safe_remote_get(WME_FONT_URL,[
                'timeout'=>45,'redirection'=>0,'stream'=>true,'filename'=>$temp,
                'limit_response_size'=>WME_FONT_BYTES+1,'sslverify'=>true,
            ]);
            if (is_wp_error($response) || wp_remote_retrieve_response_code($response)!==200) return 'network';
        } elseif ($method==='restore') {
            $file=wme_font_upgrade_source();
            if (!$file) return 'missing';
            if (!copy($file,$temp)) return 'directory';
        } elseif ($method==='upload') {
            $name=isset($upload['name']) && is_string($upload['name']) ? $upload['name'] : '';
            $input=isset($upload['tmp_name']) && is_string($upload['tmp_name']) ? $upload['tmp_name'] : '';
            if (!empty($upload['error']) || !$name || !wme_font_id($name) || !is_uploaded_file($input)
                || filesize($input)>16777216 || !move_uploaded_file($input,$temp)) return 'invalid';
        } else return 'invalid';

        clearstatcache(true,$temp);
        $size=filesize($temp);
        $digest=$size>=12 && $size<=16777216?wme_font_digest($temp,true):'';
        if (!$digest || ($method!=='upload' && ($size!==WME_FONT_BYTES || !hash_equals(WME_FONT_SHA256,$digest)))) return 'integrity';
        $bundled=hash_equals(WME_FONT_SHA256,$digest);
        if (!$bundled) $expected='local-'.substr($digest,0,24).'.'.strtolower(pathinfo($name,PATHINFO_EXTENSION));
        $stage=$dir.'/.'.basename($temp).'.'.pathinfo($expected,PATHINFO_EXTENSION);
        if (!rename($temp,$stage)) return 'directory';
        $temp=$stage;
        $path=wme_font_local($temp,$dir);
        if (!$path || !wme_font_usable($path)) return 'invalid';
        $target=$dir.'/'.$expected;
        if (file_exists($target) || is_link($target)) {
            $safe=wme_font_local($target,$dir);
            return $safe && hash_equals($digest,wme_font_digest($safe,true)) ? 'already' : 'conflict';
        }
        if ($bundled) {
            $license=$dir.'/NotoSansTC-WUTM-OFL.txt';
            $original=__DIR__.'/fonts/OFL.txt';
            if (is_link($license) || (!file_exists($license) && !copy($original,$license))
                || !is_readable($license) || hash_file('sha256',$license)!==hash_file('sha256',$original)) return 'directory';
        }
        if (!rename($temp,$target)) return 'directory';
        $temp='';
        $info=get_option('wme_font_provenance',[]);
        $info[$expected]=['method'=>$method,'name'=>$bundled?'Noto Sans TC':$name,'sha256'=>$digest,
            'version'=>$bundled?WME_FONT_VERSION:'','url'=>$bundled?WME_FONT_URL:''];
        update_option('wme_font_provenance',$info,false);
        wme_fonts(true);
        return 'installed';
    } finally {
        if ($temp && is_file($temp)) wp_delete_file($temp);
        flock($lock,LOCK_UN);
        fclose($lock);
    }
}

function wme_font_messages(): array {
    return [
        'already'=>'此字型已驗證並安裝。','installed'=>'字型已安裝。請確認設定檔所用字型並預覽。',
        'directory'=>'無法寫入 wp-content/wutm-fonts。請確認主機檔案權限，或由主機管理員手動安裝。',
        'network'=>'無法從指定 HTTPS 來源下載字型。請下載後手動上傳，或請主機管理員放入字型目錄。',
        'missing'=>'WordPress 暫存備份內找不到可驗證的舊字型。請從舊 ZIP 拿出字型，或下載備用字型。',
        'integrity'=>'字型大小或完整性驗證失敗，請重新取得原始檔案。',
        'invalid'=>'字型檔無法使用。請確認是可由主機渲染的 TTF／OTF，且不超過 16 MB。',
        'conflict'=>'已有同名檔案，內容與預期不同。請先從主機確認檔案。',
        'busy'=>'已有字型安裝工作進行中，請稍候。',
    ];
}

add_action('admin_post_wme_install_font',static function(){
    if (!current_user_can('manage_options')) wp_die('沒有管理浮水印字型的權限','',['response'=>403]);
    check_admin_referer('wme_install_font');
    $method=isset($_POST['source']) && is_string($_POST['source']) ? sanitize_key($_POST['source']) : '';
    $result=wme_install_font($method,(array)($_FILES['font_file']??[]));
    wp_safe_redirect(admin_url('admin.php?page=wu-media-encoder&tab=stamp&font_result='.$result));
    exit;
});

add_action('admin_notices',static function(){
    if (!current_user_can('manage_options')) return;
    $profile=wme_profile();
    if (empty($profile['auto']) || trim($profile['text'])==='') return;
    $file=wme_fonts()[$profile['font']]??'';
    if ($file && wme_font_usable($file)) return;
    echo '<div class="notice notice-warning"><p>媒體編碼器找不到自動文字浮水印所用的本機字型。新圖片會保留，符合條件的 WebP 轉換仍會執行。<a href="'.
        esc_url(admin_url('admin.php?page=wu-media-encoder&tab=stamp')).'">前往字型管理</a></p></div>';
});
