<?php
defined('ABSPATH') || exit;

// Only authenticated ciphertext reaches disk. Keep the random per-site key in
// a non-autoloaded option so rotating login salts does not invalidate archives.
function wme_key(): string {
    $key = get_option('wutm_media_archive_key', '');
    if (!$key) {
        add_option('wutm_media_archive_key', bin2hex(random_bytes(32)), '', false);
        $key = get_option('wutm_media_archive_key');
    }
    if (!is_string($key) || !preg_match('/^[a-f0-9]{64}$/D', $key)) throw new RuntimeException('備份金鑰無法讀取');
    return hex2bin($key);
}

function wme_archive_path(string $token, bool $create = true): string {
    if (!preg_match('/^[a-f0-9]{48}$/D', $token)) throw new RuntimeException('備份識別錯誤');
    $dir = defined('WUTM_MEDIA_PRIVATE_DIR') ? WUTM_MEDIA_PRIVATE_DIR : wp_get_upload_dir()['basedir'].'/wutm-vault';
    if ($create && !is_dir($dir) && !wp_mkdir_p($dir)) throw new RuntimeException('無法建立備份目錄');
    return rtrim($dir, '/\\').'/'.$token.'.bin';
}

function wme_original(array $ref): string {
    $path = wme_archive_path($ref['token']);
    if (!is_file($path) || filesize($path) > 16777244) throw new RuntimeException('備份遺失或過大');
    $blob = file_get_contents($path);
    $data = openssl_decrypt(substr($blob,28), 'aes-256-gcm', wme_key(), OPENSSL_RAW_DATA,
        substr($blob,0,12), substr($blob,12,16), $ref['token']);
    if (!$data || !hash_equals($ref['sha'], hash('sha256',$data))) throw new RuntimeException('備份驗證失敗');
    return $data;
}

function wme_backup(string $path): array {
    wme_guard($path);
    if (!function_exists('openssl_encrypt') || !function_exists('openssl_decrypt')) throw new RuntimeException('需要 OpenSSL');
    $ref = ['token'=>bin2hex(random_bytes(24)), 'sha'=>hash_file('sha256',$path), 'name'=>basename($path)];
    $target = wme_archive_path($ref['token']);
    $iv = random_bytes(12);
    $body = openssl_encrypt(file_get_contents($path),'aes-256-gcm',wme_key(),OPENSSL_RAW_DATA,$iv,$tag,$ref['token']);
    if (!$body || file_put_contents($target,$iv.$tag.$body,LOCK_EX) !== strlen($body)+28) throw new RuntimeException('無法寫入備份');
    unset($body);
    wme_original($ref);
    return $ref;
}

function wme_ensure_backup(int $id, string $path): array {
    $ref = get_post_meta($id,'_wutm_master',true);
    if ($ref) {
        wme_original($ref);
        return $ref;
    }
    $ref = wme_backup($path);
    update_post_meta($id,'_wutm_master',wp_slash($ref));
    if (get_post_meta($id,'_wutm_master',true) !== $ref) throw new RuntimeException('備份索引寫入失敗');
    return $ref;
}

class WmeSkipImage extends RuntimeException {}

function wme_guard(string $path): void {
    $size = @getimagesize($path);
    if (!$size || !in_array($size[2],[IMAGETYPE_JPEG,IMAGETYPE_WEBP,IMAGETYPE_PNG,IMAGETYPE_GIF],true)
        || filesize($path)>16777216 || max($size[0],$size[1])>12000 || $size[0]*$size[1]>24000000
        || !wutm_media_has_memory($path)) throw new WmeSkipImage('格式不支援或超過安全容量');
    $data = file_get_contents($path);
    $type=$size[2];
    if (($type===IMAGETYPE_PNG && strpos($data,'acTL')!==false)
        || ($type===IMAGETYPE_WEBP && strpos($data,'ANIM')!==false)
        || ($type===IMAGETYPE_GIF && !wme_single_gif($data))
        || ($type===IMAGETYPE_JPEG && ($size['channels']??3)===4))
        throw new WmeSkipImage('略過動畫、CMYK 或無法確認的圖片');
}

function wme_log(int $id,string $action,string $result): void {
    $records = (array)get_option('wutm_media_history',[]);
    array_unshift($records,[current_time('mysql'),$id,$action,$result]);
    update_option('wutm_media_history',array_slice($records,0,80),false);
}


// Count image descriptors, not delimiter bytes inside LZW data.
function wme_single_gif(string $data): bool {
    $n=strlen($data);
    if ($n<14) return false;
    $palette=static function($flags){return ($flags&128)?(6<<($flags&7)):0;};
    $p=13+$palette(ord($data[10]));
    $frames=0;
    while ($p<$n) {
        $tag=ord($data[$p++]);
        if ($tag===59) return $frames===1 && $p===$n;
        if ($tag===44 && $p+9<$n && ++$frames===1) $p+=10+$palette(ord($data[$p+8]));
        elseif ($tag===33) $p++;
        else return false;
        while ($p<$n && ord($data[$p])) $p+=ord($data[$p])+1;
        $p++;
    }
    return false;
}
