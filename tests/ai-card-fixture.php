<?php
if ( PHP_SAPI !== 'cli' ) exit;
define( 'ABSPATH', __DIR__ . '/' );
$styles = $scripts = [];
$option = [];
function add_action( ...$args ) {}
function add_filter( ...$args ) {}
function add_shortcode( ...$args ) {}
function get_option( $key, $default = [] ) { return $GLOBALS['option'] ?: $default; }
function home_url( $path = '/' ) { return 'https://example.test' . $path; }
function is_admin() { return false; }
function wp_parse_args( $value, $defaults ) { return array_merge( $defaults, $value ); }
function shortcode_atts( $defaults, $value, $name ) { return array_merge( $defaults, $value ); }
function wp_register_style( ...$args ) {}
function wp_enqueue_style( ...$args ) {}
function wp_add_inline_style( $handle, $css ) { $GLOBALS['styles'][] = $css; }
function wp_register_script( ...$args ) {}
function wp_enqueue_script( ...$args ) {}
function wp_add_inline_script( $handle, $js, ...$args ) { $GLOBALS['scripts'][] = $js; }
function plugins_url( $path, $file ) { return '/modules/wu-ai-card/' . $path; }
function esc_html( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $value ) { return esc_html( $value ); }
function esc_url( $value ) { return esc_html( $value ); }
function esc_url_raw( $value ) { return $value; }
function wp_strip_all_tags( $value ) { return strip_tags( $value ); }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( $value ) ); }
function wp_rand( ...$args ) { return 1234; }
function wp_json_encode( $value ) { return json_encode( $value ); }
function current_user_can( ...$args ) { return false; }
function is_user_logged_in() { return false; }
function wp_doing_ajax() { return false; }
function is_embed() { return false; }
function is_feed() { return false; }
function is_404() { return false; }
function get_query_var( ...$args ) { return false; }
function do_shortcode( $value ) { return wu_aic_shortcode( [ 'mode' => 'floating' ] ); }
require dirname( __DIR__ ) . '/modules/wu-ai-card/implementation.php';
$mode = $argv[1] ?? 'html';
if ( $mode === 'policy' ) {
    $option = [ 'name' => '原品牌', 'theme' => 'purple', 'slug' => 'existing-card', 'blocks' => [ [ 'type' => 'link', 'label' => '原服務', 'url' => 'https://example.test/service' ] ] ];
    $data = wu_aic_get_option();
    if ( $data['theme'] !== 'purple' || $data['slug'] !== 'existing-card' || $data['name'] !== '原品牌' ) throw new RuntimeException( 'Saved data changed' );
    $html = wu_aic_shortcode();
    if ( strpos( $html, '原服務' ) === false || strpos( $html, 'copy-ai' ) === false || strpos( $html, 'toggle-qr' ) === false ) throw new RuntimeException( 'Card functionality missing' );
    $option = [ 'enabled' => '0' ]; wu_aic_enqueue_assets();
    if ( $styles || $scripts || wu_aic_shortcode() !== '' ) throw new RuntimeException( 'Disabled card loads resources' );
    echo "AI card saved settings, links, tools and disabled-resource policies passed.\n"; exit;
}
if ( $mode === 'dark' ) $option = [ 'dark_mode' => '1' ];
wu_aic_enqueue_assets();
echo '<!doctype html><html lang="zh-Hant"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>' . implode( "\n", $styles ) . '</style><body class="wu-aic-page-body">';
echo wu_aic_shortcode(); wu_aic_render_floating();
echo '<script src="/modules/wu-ai-card/assets/qrcode.min.js"></script><script>' . implode( "\n", $scripts ) . '</script></body></html>';
