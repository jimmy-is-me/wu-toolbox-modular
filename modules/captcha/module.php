<?php
/**
 * Module: captcha
 * Loaded only when enabled in WU Toolbox Modular.
 */

if (!defined('ABSPATH')) exit;

/*
 * GDPR-friendly Image CAPTCHA for WP/WooCommerce forms
 * Version: 3.9 - Streamlined Production Version
 * 
 * FEATURES:
 * - Native WordPress/WooCommerce forms integration
 * - Fluent Forms support
 * - GDPR compliant (no third-party services)
 * - HMAC-based token validation
 * - Anti-replay attack protection
 */

// ===== Core Functions =====

function wu_captcha_secret_key() {
	$stored_key = get_option('wu_captcha_secret_key');
	if (!$stored_key) {
		$base = defined('AUTH_KEY') && AUTH_KEY ? AUTH_KEY : (ABSPATH . wp_hash(__FILE__));
		$stored_key = hash_hmac('sha256', 'wu-captcha-' . time(), $base);
		update_option('wu_captcha_secret_key', $stored_key);
	}
	return $stored_key;
}

function wu_captcha_generate_token($code, $timestamp) {
	$secret = wu_captcha_secret_key();
	$payload = $code . '|' . $timestamp;
	$mac = hash_hmac('sha256', $payload, $secret);
	return base64_encode($payload . '|' . $mac);
}

function wu_captcha_decode_token($token) {
	$decoded = base64_decode((string) $token, true);
	if (!$decoded) return false;

	list($code, $ts, $mac) = array_pad(explode('|', $decoded, 3), 3, null);
	if (!$code || !$ts || !$mac || !ctype_digit((string) $ts)) return false;
	if (!preg_match('/^[A-Za-z0-9]{3,8}$/', $code)) return false;

	$expected = hash_hmac('sha256', $code . '|' . $ts, wu_captcha_secret_key());
	if (!hash_equals($expected, $mac)) return false;

	return array('code' => $code, 'timestamp' => (int) $ts);
}

function wu_captcha_validate_token($token, $user_input) {
	if (empty($token) || empty($user_input)) {
		return new WP_Error('wu_captcha_missing', '請輸入驗證碼');
	}
	
	$payload = wu_captcha_decode_token($token);
	if (!$payload) {
		return new WP_Error('wu_captcha_invalid', '驗證碼無效');
	}
	$code = $payload['code'];
	$ts = $payload['timestamp'];
	
	if (abs(time() - (int)$ts) > 600) {
		return new WP_Error('wu_captcha_expired', '驗證碼已過期,請重新整理');
	}
	
	$token_hash = md5($token);
	if (get_transient('wu_captcha_used_' . $token_hash)) {
		return new WP_Error('wu_captcha_replay', '此驗證碼已被使用');
	}
	
	if (strtoupper(trim($user_input)) !== strtoupper($code)) {
		return new WP_Error('wu_captcha_mismatch', '驗證碼錯誤');
	}
	
	set_transient('wu_captcha_used_' . $token_hash, 1, 600);
	
	return true;
}

function wu_captcha_get_charset() {
	$type = get_option('wu_captcha_type', 'numeric');
	$case = get_option('wu_captcha_case', 'lower');
	$letters = 'abcdefghijklmnopqrstuvwxyz';
	$digits = '0123456789';
	
	if ($case === 'upper') {
		$letters = strtoupper($letters);
	} elseif ($case === 'lower') {
		$letters = strtolower($letters);
	} else {
		$letters = $letters . strtoupper($letters);
	}
	
	if ($type === 'numeric') return $digits;
	if ($type === 'alpha') return $letters;
	return $letters . $digits;
}

function wu_captcha_generate_code($length = 4) {
	$charset = wu_captcha_get_charset();
	$len = max(3, min(8, intval(get_option('wu_captcha_length', $length))));
	$code = '';
	for ($i = 0; $i < $len; $i++) {
		$code .= $charset[wp_rand(0, strlen($charset) - 1)];
	}
	return $code;
}

function wu_captcha_get_font_path() {
	$font_dir = WP_CONTENT_DIR . '/plugins/wu-toolbox-main/includes/fonts/captcha.ttf';
	if (file_exists($font_dir)) {
		return $font_dir;
	}
	
	$upload_dir = wp_upload_dir();
	$upload_font = $upload_dir['basedir'] . '/wu-captcha/captcha.ttf';
	if (file_exists($upload_font)) {
		return $upload_font;
	}
	
	return null;
}

function wu_captcha_render_image_from_code($code) {
	$char_count = strlen($code);
	$width = max(200, 35 * $char_count + 40);
	$height = 70;
	if (!function_exists('imagecreatetruecolor')) {
		header('Content-Type: image/svg+xml; charset=UTF-8');
		header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
		header('X-Robots-Tag: noindex, nofollow');
		$safe_code = esc_html($code);
		echo '<svg xmlns="http://www.w3.org/2000/svg" width="' . (int) $width . '" height="70" viewBox="0 0 ' . (int) $width . ' 70"><rect width="100%" height="100%" rx="10" fill="#f8fafc"/><path d="M0 18L' . (int) $width . ' 52M0 55L' . (int) $width . ' 12" stroke="#cbd5e1"/><text x="50%" y="46" text-anchor="middle" font-family="monospace" font-size="30" font-weight="700" letter-spacing="12" fill="#172033">' . $safe_code . '</text></svg>';
		exit;
	}
	
	$img = imagecreatetruecolor($width, $height);
	$bg = imagecolorallocate($img, 255, 255, 255);
	$fg = imagecolorallocate($img, 30, 30, 30);
	$noise = imagecolorallocate($img, 200, 200, 200);
	$line_color = imagecolorallocate($img, 180, 180, 180);
	
	imagefilledrectangle($img, 0, 0, $width, $height, $bg);
	
	for ($i = 0; $i < 5; $i++) {
		imageline($img, wp_rand(0, $width), wp_rand(0, $height), 
		          wp_rand(0, $width), wp_rand(0, $height), $line_color);
	}
	
	for ($i = 0; $i < 100; $i++) {
		imagesetpixel($img, wp_rand(0, $width), wp_rand(0, $height), $noise);
	}
	
	for ($x = 0; $x < $width; $x += 20) {
		imageline($img, $x, 0, $x, $height, $noise);
	}
	for ($y = 0; $y < $height; $y += 20) {
		imageline($img, 0, $y, $width, $y, $noise);
	}
	
	$font = wu_captcha_get_font_path();
	$use_ttf = function_exists('imagettftext') && $font;
	$font_size = 28;
	$baseline_y = 48;
	$spacing = ($width - 40) / max(1, $char_count);
	
	for ($i = 0; $i < $char_count; $i++) {
		$ch = $code[$i];
		$x = 20 + intval($i * $spacing + wp_rand(-3, 3));
		$angle = wp_rand(-10, 10);
		
		if ($use_ttf) {
			imagettftext($img, $font_size, $angle, $x, $baseline_y, $fg, $font, $ch);
		} else {
			imagestring($img, 5, $x, 25, $ch, $fg);
		}
	}
	
	header('Content-Type: image/png');
	header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
	header('Pragma: no-cache');
	header('Expires: 0');
	header('X-Robots-Tag: noindex, nofollow');
	imagepng($img);
	imagedestroy($img);
	exit;
}

function wu_captcha_image_response() {
    $token = sanitize_text_field(wp_unslash($_GET['token'] ?? ''));
    $payload = wu_captcha_decode_token($token);
    if (!$payload || abs(time() - $payload['timestamp']) > 600) {
        status_header(404);
        exit;
	}

    wu_captcha_render_image_from_code($payload['code']);
}
add_action('wp_ajax_wu_captcha_image', 'wu_captcha_image_response');
add_action('wp_ajax_nopriv_wu_captcha_image', 'wu_captcha_image_response');

function wu_captcha_image_url($token) {
    return add_query_arg(array('action' => 'wu_captcha_image', 'token' => $token), admin_url('admin-ajax.php'));
}

// ===== Directory Security =====

// ===== Render Field =====

function wu_captcha_render_field($context = 'default') {
	if (!get_option('wu_captcha_enabled', 0)) return;
	
	$code = wu_captcha_generate_code();
	$ts = time();
	$token = wu_captcha_generate_token($code, $ts);
    $img_url = esc_url(wu_captcha_image_url($token));
	$unique_id = 'wu_captcha_' . wp_rand(1000, 9999);
	$numeric_mode = get_option('wu_captcha_type', 'numeric') === 'numeric';
	$input_hint = $numeric_mode
		? sprintf('輸入上方 %d 位數字', strlen($code))
		: sprintf('輸入上方 %d 個字元', strlen($code));
	
	?>
	<div class="wu-captcha-field" data-captcha-id="<?php echo esc_attr($unique_id); ?>">
		<label for="<?php echo esc_attr($unique_id); ?>_input">
			人機驗證 <span style="color:#d63638;">*</span>
		</label>
		
		<div class="wu-captcha-challenge">
			<div class="wu-captcha-wrapper">
				<img id="<?php echo esc_attr($unique_id); ?>_img" 
				     src="<?php echo $img_url; ?>" 
				     alt="人機驗證碼">
			</div>
			<button type="button" 
			        class="wu-captcha-refresh-btn" 
			        data-captcha-id="<?php echo esc_js($unique_id); ?>"
			        title="重新整理驗證碼">
				<span aria-hidden="true">↻</span> 重新整理
			</button>
		</div>
		
		<div>
			<input type="text" 
			       id="<?php echo esc_attr($unique_id); ?>_input" 
			       name="wu_captcha_input"
			       autocomplete="off" 
			       placeholder="<?php echo esc_attr($input_hint); ?>"
			       inputmode="<?php echo $numeric_mode ? 'numeric' : 'text'; ?>"
			       <?php if ($numeric_mode): ?>pattern="[0-9]*"<?php endif; ?>
			       maxlength="8"
			       <?php if ($context !== 'preview'): ?>required<?php endif; ?>>
			<input type="hidden" 
			       id="<?php echo esc_attr($unique_id); ?>_token" 
			       name="wu_captcha_token"
			       value="<?php echo esc_attr($token); ?>">
		</div>
		<small>
			本站本機產生，不會將資料傳送給第三方
		</small>
	</div>
	<?php
}

// ===== Script Loading =====

function wu_captcha_print_scripts() {
	if (!get_option('wu_captcha_enabled', 0)) return;
	
	static $script_loaded = false;
	if ($script_loaded) return;
	$script_loaded = true;
	
	?>
	<script>
	(function() {
		'use strict';
		
		if (window.wuCaptchaInitialized) return;
		window.wuCaptchaInitialized = true;
		
		document.addEventListener('click', function(e) {
            if (!e.target) return;
            var btn = e.target.closest ? e.target.closest('.wu-captcha-refresh-btn') : null;
            if (!btn) return;
			
			e.preventDefault();
			e.stopPropagation();
			
            var uniqueId = btn.getAttribute('data-captcha-id');
			if (!uniqueId) return;
			
			var img = document.getElementById(uniqueId + '_img');
			var tokenField = document.getElementById(uniqueId + '_token');
			var inputField = document.getElementById(uniqueId + '_input');
			
			if (!img || !tokenField || !inputField) return;
			
            var originalText = btn.innerHTML;
			btn.innerHTML = '載入中...';
			btn.disabled = true;
			
			var xhr = new XMLHttpRequest();
			xhr.open('POST', '<?php echo admin_url('admin-ajax.php'); ?>', true);
			xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
			xhr.onload = function() {
				if (xhr.status === 200) {
					try {
						var response = JSON.parse(xhr.responseText);
						if (response.success) {
							img.src = response.data.img_url + '&t=' + Date.now();
							tokenField.value = response.data.token;
							inputField.value = '';
							inputField.focus();
						}
					} catch(e) {
						alert('驗證碼重新整理失敗');
					}
				}
				btn.innerHTML = originalText;
				btn.disabled = false;
			};
			xhr.onerror = function() {
				btn.innerHTML = originalText;
				btn.disabled = false;
				alert('網路錯誤');
			};
			xhr.send('action=wu_captcha_refresh');
		}, true);
	})();
	</script>
	<?php
}

add_action('wp_footer', 'wu_captcha_print_scripts', 999);
add_action('login_footer', 'wu_captcha_print_scripts', 999);
add_action('admin_footer', function() {
	if (sanitize_key(wp_unslash($_GET['page'] ?? '')) === 'wu-captcha') wu_captcha_print_scripts();
}, 999);

// ===== AJAX Handlers =====

add_action('wp_ajax_wu_captcha_refresh', 'wu_captcha_ajax_refresh');
add_action('wp_ajax_nopriv_wu_captcha_refresh', 'wu_captcha_ajax_refresh');

function wu_captcha_ajax_refresh() {
	$code = wu_captcha_generate_code();
	$ts = time();
	$token = wu_captcha_generate_token($code, $ts);
    $img_url = wu_captcha_image_url($token);
	
	wp_send_json_success(array(
		'token' => $token,
		'img_url' => $img_url
	));
}

// ===== Shortcode =====

add_shortcode('wu_captcha', function($atts) {
	ob_start();
	wu_captcha_render_field('shortcode');
	return ob_get_clean();
});

// ===== CSS =====

add_action('wp_head', function() {
	if (!get_option('wu_captcha_enabled', 0)) return;
	?>
	<style>
	.wu-captcha-field{clear:both;margin:18px 0;padding:16px;border:1px solid #dbe4ef;border-radius:12px;background:linear-gradient(145deg,#fff,#f6f9fc);box-shadow:0 6px 20px rgba(15,35,60,.06);box-sizing:border-box}
	.wu-captcha-field label{display:block;font-weight:700;margin-bottom:11px;color:#172033}
	.wu-captcha-challenge{display:flex;align-items:center;gap:10px;margin-bottom:12px;flex-wrap:wrap}
	.wu-captcha-wrapper{display:inline-block;max-width:100%;padding:5px;border:1px solid #d7e0ea;border-radius:10px;background:#fff}
	.wu-captcha-wrapper img{display:block;max-width:100%;height:auto;border:0;border-radius:7px;background:#fff}
	.wu-captcha-refresh-btn{display:inline-flex;align-items:center;gap:5px;min-height:42px;background:#1677b8;color:#fff;border:0;padding:9px 14px;cursor:pointer;border-radius:9px;font-size:14px;font-weight:600;transition:background .2s,transform .2s}
	.wu-captcha-refresh-btn:hover:not(:disabled){background:#105f94;transform:translateY(-1px)}
	.wu-captcha-refresh-btn:disabled{opacity:.6;cursor:not-allowed}
	.wu-captcha-field input[type="text"]{width:100%;max-width:320px;padding:12px 14px;border:1px solid #cbd5e1;border-radius:9px;font-size:16px;letter-spacing:.08em;box-sizing:border-box;background:#fff}
	.wu-captcha-field input[type="text"]:focus{border-color:#1677b8;box-shadow:0 0 0 3px rgba(22,119,184,.14);outline:0}
	.wu-captcha-field small{display:block;color:#64748b;margin-top:8px;font-size:12px}
	@media (max-width:768px){.wu-captcha-field input[type="text"]{max-width:100%}}
	</style>
	<?php
}, 1);
add_action('login_head', function() {
	if (!get_option('wu_captcha_enabled', 0)) return;
	echo '<style>.wu-captcha-field{clear:both;margin:18px 0;padding:14px;border:1px solid #dbe4ef;border-radius:12px;background:#f8fafc}.wu-captcha-field label{display:block;font-weight:700;margin-bottom:10px}.wu-captcha-challenge{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px}.wu-captcha-wrapper{padding:4px;border:1px solid #d7e0ea;border-radius:9px;background:#fff}.wu-captcha-wrapper img{display:block;max-width:100%;height:auto;border-radius:6px}.wu-captcha-refresh-btn{min-height:40px;padding:8px 12px;border:0;border-radius:8px;background:#1677b8;color:#fff;font-weight:600;cursor:pointer}.wu-captcha-field input[type=text]{box-sizing:border-box;width:100%;padding:11px;border:1px solid #cbd5e1;border-radius:8px;font-size:16px}.wu-captcha-field small{display:block;margin-top:7px;color:#64748b}</style>';
}, 20);

// Shared scoped presentation for login, frontend forms and the settings preview.
function wu_captcha_wireframe_style() {
    if (!get_option('wu_captcha_enabled', 0)) return;
    echo '<style id="wu-captcha-wireframe">' . file_get_contents(__DIR__ . '/wireframe.css') . '</style>';
}
add_action('login_head', 'wu_captcha_wireframe_style', 30);
add_action('wp_head', 'wu_captcha_wireframe_style', 30);
add_action('admin_footer', function() {
    if (isset($_GET['page']) && $_GET['page'] === 'wu-captcha') wu_captcha_wireframe_style();
}, 100);

// ===== Standard Forms Integration =====

add_action('login_form', 'wu_captcha_render_field');
add_action('register_form', 'wu_captcha_render_field');
add_action('lostpassword_form', 'wu_captcha_render_field');
add_action('woocommerce_login_form', 'wu_captcha_render_field');
add_action('woocommerce_register_form', 'wu_captcha_render_field');
add_action('woocommerce_lostpassword_form', 'wu_captcha_render_field');
add_action('comment_form_after_fields', 'wu_captcha_render_field');
add_action('comment_form_logged_in_after', 'wu_captcha_render_field');

// ===== Validation Functions =====

function wu_captcha_validate_login($user) {
	if (is_wp_error($user)) return $user;
	if (!get_option('wu_captcha_enabled', 0)) return $user;
	if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') return $user;
	if (($GLOBALS['pagenow'] ?? '') !== 'wp-login.php') return $user;
	if (isset($_POST['woocommerce-login-nonce'])) return $user;
	
	$token = isset($_POST['wu_captcha_token']) ? sanitize_text_field(wp_unslash($_POST['wu_captcha_token'])) : '';
	$input = isset($_POST['wu_captcha_input']) ? sanitize_text_field(wp_unslash($_POST['wu_captcha_input'])) : '';
	$result = wu_captcha_validate_token($token, $input);
	
	if ($result === true) return $user;
	return new WP_Error('wu_captcha_error', $result->get_error_message());
}
add_filter('authenticate', 'wu_captcha_validate_login', 30, 1);

function wu_captcha_validate_registration($errors, $sanitized_user_login, $user_email) {
	if (!get_option('wu_captcha_enabled', 0)) return $errors;
	if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') return $errors;
	if (isset($_POST['woocommerce-register-nonce'])) return $errors;
	
	$token = isset($_POST['wu_captcha_token']) ? sanitize_text_field(wp_unslash($_POST['wu_captcha_token'])) : '';
	$input = isset($_POST['wu_captcha_input']) ? sanitize_text_field(wp_unslash($_POST['wu_captcha_input'])) : '';
	$result = wu_captcha_validate_token($token, $input);
	
	if ($result !== true) {
		$errors->add('wu_captcha_error', $result->get_error_message());
	}
	return $errors;
}
add_filter('registration_errors', 'wu_captcha_validate_registration', 30, 3);

function wu_captcha_validate_lostpassword($errors) {
	if (!get_option('wu_captcha_enabled', 0)) return $errors;
	if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') return $errors;
	
	$token = isset($_POST['wu_captcha_token']) ? sanitize_text_field(wp_unslash($_POST['wu_captcha_token'])) : '';
	$input = isset($_POST['wu_captcha_input']) ? sanitize_text_field(wp_unslash($_POST['wu_captcha_input'])) : '';
	$result = wu_captcha_validate_token($token, $input);
	
	if ($result !== true) {
		$errors->add('wu_captcha_error', $result->get_error_message());
	}
	return $errors;
}
add_filter('lostpassword_errors', 'wu_captcha_validate_lostpassword');

add_filter('preprocess_comment', function($commentdata) {
	if (!get_option('wu_captcha_enabled', 0)) return $commentdata;
	if (is_admin() || (defined('REST_REQUEST') && REST_REQUEST)) return $commentdata;
	if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') return $commentdata;
	
	$token = isset($_POST['wu_captcha_token']) ? sanitize_text_field(wp_unslash($_POST['wu_captcha_token'])) : '';
	$input = isset($_POST['wu_captcha_input']) ? sanitize_text_field(wp_unslash($_POST['wu_captcha_input'])) : '';
	$result = wu_captcha_validate_token($token, $input);
	
	if ($result !== true) {
		wp_die(esc_html($result->get_error_message()), '驗證碼錯誤', array('back_link' => true));
	}
	return $commentdata;
});

function wu_captcha_validate_wc_login($error, $user) {
	if (!get_option('wu_captcha_enabled', 0)) return $error;
	if (!isset($_POST['woocommerce-login-nonce'])) return $error;
	
	$token = isset($_POST['wu_captcha_token']) ? sanitize_text_field(wp_unslash($_POST['wu_captcha_token'])) : '';
	$input = isset($_POST['wu_captcha_input']) ? sanitize_text_field(wp_unslash($_POST['wu_captcha_input'])) : '';
	$result = wu_captcha_validate_token($token, $input);
	
	if ($result !== true) {
		return new WP_Error('wu_captcha_error', $result->get_error_message());
	}
	return $error;
}
add_filter('woocommerce_process_login_errors', 'wu_captcha_validate_wc_login', 30, 2);

function wu_captcha_validate_wc_registration($errors, $username, $password, $email) {
	if (!get_option('wu_captcha_enabled', 0)) return $errors;
	if (!isset($_POST['woocommerce-register-nonce'])) return $errors;
	
	$token = isset($_POST['wu_captcha_token']) ? sanitize_text_field(wp_unslash($_POST['wu_captcha_token'])) : '';
	$input = isset($_POST['wu_captcha_input']) ? sanitize_text_field(wp_unslash($_POST['wu_captcha_input'])) : '';
	$result = wu_captcha_validate_token($token, $input);
	
	if ($result !== true) {
		$errors->add('wu_captcha_error', $result->get_error_message());
	}
	return $errors;
}
add_filter('woocommerce_process_registration_errors', 'wu_captcha_validate_wc_registration', 30, 4);

// ===== Fluent Forms Integration =====

add_action('fluentform/render_item_submit_button', function($data, $form) {
	if (!get_option('wu_captcha_enabled', 0)) return;
	if (!get_option('wu_captcha_fluent_forms', 1)) return;
	
	wu_captcha_render_field('fluentform');
}, 9, 2);

add_action('fluentform/before_insert_submission', function($insertData, $data, $form) {
	if (!get_option('wu_captcha_enabled', 0)) return;
	if (!get_option('wu_captcha_fluent_forms', 1)) return;
	
	$token = isset($data['wu_captcha_token']) ? sanitize_text_field($data['wu_captcha_token']) : '';
	$input = isset($data['wu_captcha_input']) ? sanitize_text_field($data['wu_captcha_input']) : '';
	
	if (empty($token) || empty($input)) {
		wp_send_json_error(array(
			'errors' => array('wu_captcha_input' => array('請完成人機驗證')),
		), 422);
	}
	
	$result = wu_captcha_validate_token($token, $input);
	
	if ($result !== true) {
		wp_send_json_error(array(
			'errors' => array('wu_captcha_input' => array($result->get_error_message())),
		), 422);
	}
}, 10, 3);

// ===== Settings =====

add_action('admin_init', function() {
	add_option('wu_captcha_enabled', 0);
	add_option('wu_captcha_type', 'numeric');
	add_option('wu_captcha_case', 'lower');
	add_option('wu_captcha_length', 4);
	add_option('wu_captcha_fluent_forms', 1);

	if (!get_option('wu_captcha_defaults_migrated_209')) {
		if (get_option('wu_captcha_type', 'alnum') === 'alnum') update_option('wu_captcha_type', 'numeric');
		if (get_option('wu_captcha_case', 'mixed') === 'mixed') update_option('wu_captcha_case', 'lower');
		if ((int) get_option('wu_captcha_length', 5) === 5) update_option('wu_captcha_length', 4);
		update_option('wu_captcha_defaults_migrated_209', 1, false);
	}
});

add_action('admin_menu', function() {
	add_submenu_page(
		'wu-toolbox-modular',
		'驗證碼設定',
		'驗證碼設定',
		'manage_options',
		'wu-captcha',
		'wu_captcha_settings_page'
	);
});

add_action('admin_post_wu_captcha_reset_key', function() {
	if (!current_user_can('manage_options')) {
		wp_die('權限不足');
	}
	
	check_admin_referer('wu_captcha_reset_key');
	delete_option('wu_captcha_secret_key');
	wu_captcha_secret_key();
	
	wp_redirect(add_query_arg(array(
		'page' => 'wu-captcha',
		'key_reset' => '1'
	), admin_url('admin.php')));
	exit;
});

function wu_captcha_settings_page() {
	if (!current_user_can('manage_options')) wp_die('權限不足');
	if (isset($_POST['submit'])) {
		check_admin_referer('wu_captcha_settings');
		update_option('wu_captcha_enabled', isset($_POST['wu_captcha_enabled']) ? 1 : 0);
		update_option('wu_captcha_fluent_forms', isset($_POST['wu_captcha_fluent_forms']) ? 1 : 0);
		$type = sanitize_key(wp_unslash($_POST['wu_captcha_type'] ?? 'numeric'));
		$case = sanitize_key(wp_unslash($_POST['wu_captcha_case'] ?? 'lower'));
		update_option('wu_captcha_type', in_array($type, array('alnum', 'alpha', 'numeric'), true) ? $type : 'numeric');
		update_option('wu_captcha_case', in_array($case, array('upper', 'lower', 'mixed'), true) ? $case : 'lower');
		$len = max(3, min(8, intval($_POST['wu_captcha_length'] ?? 4)));
		update_option('wu_captcha_length', $len);
		echo '<div class="notice notice-success is-dismissible"><p><strong>✅ 設定已儲存。</strong></p></div>';
	}
	
	if (isset($_GET['key_reset']) && $_GET['key_reset'] === '1') {
		echo '<div class="notice notice-success is-dismissible"><p><strong>✅ HMAC 私鑰已重設。</strong></p></div>';
	}
	
	$fluent_active = defined('FLUENTFORM');
	
	?>
	<div class="wrap wu-captcha-admin">
		<style>.wu-captcha-admin{max-width:1080px}.wu-captcha-admin>h1{padding:18px 22px;margin:18px 0;border-radius:14px;background:linear-gradient(135deg,#092542,#18558e);color:#fff}.wu-captcha-admin .notice-info{border:0;border-left:4px solid #2c8bc7;border-radius:10px;background:#eef7fd}.wu-captcha-admin form,.wu-captcha-admin>div[style*="background:#fff"]{border-color:#dbe4ef!important;border-radius:12px!important;box-shadow:0 6px 22px rgba(15,35,60,.06)}.wu-captcha-admin .form-table th{padding-left:8px}.wu-captcha-admin select,.wu-captcha-admin input[type=number]{min-height:40px;border-radius:7px}.wu-captcha-admin .button-primary{border-radius:8px;padding-inline:20px}.wu-captcha-admin hr{border:0;border-top:1px solid #dbe4ef}.wu-captcha-admin .wu-captcha-field{clear:both;margin:18px 0;padding:16px;border:1px solid #dbe4ef;border-radius:12px;background:linear-gradient(145deg,#fff,#f6f9fc);box-shadow:0 6px 20px rgba(15,35,60,.06);box-sizing:border-box}.wu-captcha-admin .wu-captcha-field label{display:block;font-weight:700;margin-bottom:11px;color:#172033}.wu-captcha-admin .wu-captcha-challenge{display:flex;align-items:center;gap:10px;margin-bottom:12px;flex-wrap:wrap}.wu-captcha-admin .wu-captcha-wrapper{display:inline-block;max-width:100%;padding:5px;border:1px solid #d7e0ea;border-radius:10px;background:#fff}.wu-captcha-admin .wu-captcha-wrapper img{display:block;max-width:100%;height:auto;border:0;border-radius:7px;background:#fff}.wu-captcha-admin .wu-captcha-refresh-btn{display:inline-flex;align-items:center;gap:5px;min-height:42px;background:#1677b8;color:#fff;border:0;padding:9px 14px;cursor:pointer;border-radius:9px;font-size:14px;font-weight:600}.wu-captcha-admin .wu-captcha-field input[type=text]{width:100%;max-width:320px;padding:12px 14px;border:1px solid #cbd5e1;border-radius:9px;font-size:16px;letter-spacing:.08em;box-sizing:border-box;background:#fff}.wu-captcha-admin .wu-captcha-field small{display:block;color:#64748b;margin-top:8px;font-size:12px}</style>
		<h1>🔐 驗證碼設定</h1>
		
		<div class="notice notice-info" style="padding:15px;">
			<h3 style="margin-top:0;">功能說明</h3>
			<ul style="margin-left:20px;line-height:2;">
				<li><strong>原生表單支援</strong>:自動整合 WordPress/WooCommerce 登入、註冊、留言等原生表單</li>
				<li><strong>Fluent Forms 整合</strong>:可選擇是否在 Fluent Forms 表單加入驗證碼</li>
				<li><strong>符合 GDPR</strong>:完全本地生成,無第三方服務</li>
				<li><strong>HMAC 簽章驗證</strong>:使用 SHA-256 防止偽造與重放攻擊</li>
				<li><strong>自動過期機制</strong>:驗證碼 10 分鐘後自動失效</li>
				<li><strong>不區分大小寫</strong>:降低用戶輸入錯誤率</li>
			</ul>
		</div>
		
		<form method="post" style="background:#fff;padding:20px;border:1px solid #ddd;border-radius:5px;margin-top:20px;">
			<?php wp_nonce_field('wu_captcha_settings'); ?>
			
			<table class="form-table">
				<tr>
					<th scope="row">
						<label for="wu_captcha_enabled">啟用驗證碼</label>
					</th>
					<td>
						<label>
							<input type="checkbox" id="wu_captcha_enabled" name="wu_captcha_enabled" value="1" <?php checked(1, get_option('wu_captcha_enabled', 0)); ?>>
							<strong>在所有原生表單啟用驗證碼</strong>
						</label>
						<p class="description">
							包含:WordPress 登入/註冊、WooCommerce 登入/註冊、留言表單等原生表單。<br>
							第三方表單外掛請使用下方「表單外掛整合」選項。
						</p>
					</td>
				</tr>
				
				<tr>
					<th scope="row">表單外掛整合</th>
					<td>
						<fieldset>
							<label style="display:block;margin-bottom:12px;">
								<input type="checkbox" name="wu_captcha_fluent_forms" value="1" <?php checked(1, get_option('wu_captcha_fluent_forms', 1)); ?> <?php disabled(!$fluent_active); ?>>
								<strong>Fluent Forms</strong>
								<?php echo $fluent_active ? '<span style="color:#46b450;">(已安裝)</span>' : '<span style="color:#dc3232;">(未安裝)</span>'; ?>
							</label>
							<p class="description" style="margin:5px 0 0 24px;">
								自動在所有 Fluent Forms 表單底部加入驗證碼欄位。
							</p>
						</fieldset>
					</td>
				</tr>
				
				<tr>
					<th scope="row"><label for="wu_captcha_type">驗證碼類型</label></th>
					<td>
						<select id="wu_captcha_type" name="wu_captcha_type" style="min-width:200px;">
							<?php foreach (array('numeric' => '僅數字（預設）', 'alpha' => '僅英文字母', 'alnum' => '英數混合') as $k => $label): ?>
								<option value="<?php echo esc_attr($k); ?>" <?php selected(get_option('wu_captcha_type', 'numeric'), $k); ?>>
									<?php echo esc_html($label); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<p class="description">預設使用容易辨識的純數字驗證碼。</p>
					</td>
				</tr>
				
				<tr>
					<th scope="row"><label for="wu_captcha_case">大小寫設定</label></th>
					<td>
						<select id="wu_captcha_case" name="wu_captcha_case" style="min-width:200px;">
							<?php foreach (array('lower' => '僅小寫（預設）', 'upper' => '僅大寫', 'mixed' => '大小寫混合') as $k => $label): ?>
								<option value="<?php echo esc_attr($k); ?>" <?php selected(get_option('wu_captcha_case', 'lower'), $k); ?>>
									<?php echo esc_html($label); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<p class="description">混合大小寫提供較高安全性,驗證時不區分大小寫</p>
					</td>
				</tr>
				
				<tr>
					<th scope="row"><label for="wu_captcha_length">字元長度</label></th>
					<td>
						<input type="number" id="wu_captcha_length" name="wu_captcha_length" min="3" max="8" value="<?php echo intval(get_option('wu_captcha_length', 4)); ?>" style="width:80px;">
						<span class="description">字元（3–8 個，預設 4 個）</span>
					</td>
				</tr>
			</table>
			
			<?php submit_button('儲存設定', 'primary large'); ?>
		</form>
		
		<hr style="margin:40px 0 30px;">
		
		<h2>🔒 安全性管理</h2>
		<div style="background:#fff;padding:20px;border:1px solid #ddd;border-radius:5px;">
			<h3 style="margin-top:0;">重設 HMAC 私鑰</h3>
			<p style="color:#666;">
				重設後所有現存的驗證碼 token 將立即失效,用戶需重新載入頁面。<br>
				建議在懷疑私鑰洩露時執行此操作。
			</p>
			<form method="post" action="<?php echo admin_url('admin-post.php'); ?>" style="margin-top:15px;">
				<?php wp_nonce_field('wu_captcha_reset_key'); ?>
				<input type="hidden" name="action" value="wu_captcha_reset_key">
				<button type="submit" class="button button-secondary" onclick="return confirm('確定要重設私鑰嗎?\n現存驗證碼將立即失效。');">
					重設 HMAC 私鑰
				</button>
			</form>
		</div>
		
		<hr style="margin:40px 0 30px;">
		
		<h2>🧪 驗證碼預覽</h2>
		<div style="background:#fff;padding:20px;border:1px solid #ddd;border-radius:5px;">
			<?php if (get_option('wu_captcha_enabled', 0)): ?>
				<p style="color:#666;margin-bottom:15px;">
					以下為驗證碼在前台的顯示效果(預覽模式,不進行驗證):
				</p>
				<?php wu_captcha_render_field('preview'); ?>
			<?php else: ?>
				<p style="color:#999;">驗證碼功能未啟用,無法顯示預覽。</p>
			<?php endif; ?>
		</div>
		
		<hr style="margin:40px 0 30px;">
		
		<h2>📋 整合說明</h2>
		<div style="background:#fff;padding:20px;border:1px solid #ddd;border-radius:5px;">
			<h4 style="margin-top:0;">自動整合表單</h4>
			<ul style="line-height:1.8;">
				<li><strong>WordPress 原生</strong>:登入、註冊、密碼重設表單</li>
				<li><strong>WooCommerce</strong>:登入、註冊、密碼重設表單</li>
				<li><strong>留言系統</strong>:文章留言表單</li>
				<li><strong>Fluent Forms</strong>:啟用後自動在所有表單加入驗證碼</li>
			</ul>
			
			<h4>手動整合 (Shortcode)</h4>
			<p style="line-height:1.8;">
				如需在其他位置使用驗證碼,可以使用 shortcode:<br>
				<code>[wu_captcha]</code>
			</p>
			
			<h4>技術特性</h4>
			<ul style="line-height:1.8;">
				<li><strong>GDPR 合規</strong>:無第三方服務,完全本地生成</li>
				<li><strong>防重放攻擊</strong>:每個 token 僅能使用一次</li>
				<li><strong>自動過期</strong>:驗證碼 10 分鐘後失效</li>
				<li><strong>HMAC 簽章</strong>:SHA-256 防偽造</li>
				<li><strong>用戶友善</strong>:驗證不區分大小寫,可重新整理</li>
			</ul>
		</div>
	</div>
	<?php
}
