<?php
/** CLI-only component regression and browser fixture; never a public endpoint. */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', __DIR__ . '/' );
define( 'WUTM_URL', '/' );
define( 'WUTM_VERSION', 'test' );
$hooks = $assets = [];
$options = [];
$singular = $main = $loop = true;
$password = $foreign = false;
$faqs = [ [ 'question' => '如何確認網址與索引？', 'answer' => '<p>先檢查 <strong>公開網址</strong>，再核對狀態。<a href="#article-end">更多說明</a></p>' ],
    [ 'question' => '可以保留多個答案嗎？', 'answer' => '<p>可以同時展開，也可改成單項展開。</p>' ],
    [ 'question' => '如何更新？', 'answer' => '<p>沿用 AI 連接器原有審核流程。</p>' ] ];
function add_action( $hook, $callback, ...$args ) { $GLOBALS['hooks'][$hook][] = $callback; }
function add_filter( ...$args ) { add_action( ...$args ); }
function add_shortcode( ...$args ) {}
function is_singular( ...$args ) { return $GLOBALS['singular']; }
function is_preview() { return false; }
function post_password_required( ...$args ) { return $GLOBALS['password']; }
function get_post_type( ...$args ) { return 'post'; }
function get_post( $id ) { return (object) [ 'ID' => $id, 'post_type' => 'post' ]; }
function is_post_publicly_viewable( $post ) { return true; }
function sac_content_types() { return [ 'post' => true ]; }
function sac_content_extensions( $type ) { return [ 'faq' => true ]; }
function get_post_meta( ...$args ) { return $GLOBALS['faqs']; }
function get_queried_object_id() { return 7; }
function get_the_ID() { return 7; }
function in_the_loop() { return $GLOBALS['loop']; }
function is_main_query() { return $GLOBALS['main']; }
function sac_faq_block_exists( $id ) { return $GLOBALS['foreign']; }
function get_option( $key, $default = false ) { return $GLOBALS['options'][$key] ?? $default; }
function wp_enqueue_style( ...$args ) { $GLOBALS['assets'][] = $args[0]; }
function wp_enqueue_script( ...$args ) { $GLOBALS['assets'][] = $args[0]; }
function wp_unique_id( $prefix = '' ) { static $n = 0; return $prefix . ++$n; }
function esc_attr( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
function esc_html( $value ) { return esc_attr( $value ); }
function wp_strip_all_tags( $value ) { return strip_tags( $value ); }
function wp_kses_post( $value ) { return strip_tags( $value, '<p><strong><em><a><ul><li><br>' ); }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
require dirname( __DIR__ ) . '/modules/site-ai-connector/faq-frontend.php';
require dirname( __DIR__ ) . '/modules/post-optimization/module.php';
$article = '<p>文章內容</p><h2 id="existing">保留既有錨點</h2><h3>子章節一</h3><h4>更深層章節</h4><h3>子章節二</h3><h2>第二個主章節</h2><h3>第二組子章節</h3><h2 id="article-end">文章結尾</h2>';
if ( ( $argv[1] ?? 'policy' ) === 'policy' ) {
    function check( $condition, $message ) { if ( ! $condition ) throw new RuntimeException( $message ); }
    preg_match( '~<script[^>]*>(.*?)</script>~s', sac_render_frontend_faq( '' ), $m );
    $decoded = json_decode( $m[1], true );
    check( $decoded['@type'] === 'FAQPage' && count( $decoded['mainEntity'] ) === 3, 'Legacy FAQ list emits schema without saved schema meta.' );
    check( $decoded['mainEntity'][0]['acceptedAnswer']['text'] === $faqs[0]['answer'], 'Schema matches sanitized visible rich answer.' );
    $faqs[] = [ 'question' => '', 'answer' => 'bad' ]; $faqs[] = [ 'question' => 'empty answer', 'answer' => '<p></p>' ]; $faqs[] = 'invalid';
    check( count( sac_frontend_faqs( 7 ) ) === 3, 'Invalid rows excluded from both outputs.' );
    $html = sac_render_frontend_faq( '' );
    check( substr_count( $html, '<details' ) === 3 && substr_count( $html, ' open' ) === 1, 'Accessible native accordion and first answer open.' );
    check( sac_render_frontend_faq( $html ) === $html, 'An already rendered body is unchanged.' );
    $foreign = true; check( ! str_contains( sac_render_frontend_faq( '' ), 'FAQPage' ), 'Existing Yoast/Rank Math FAQ block retains schema ownership.' ); $foreign = false;
    $assets = [];
    $password = true; check( sac_render_frontend_faq( 'locked' ) === 'locked', 'Password protected answers remain private.' ); check( ! $assets, 'Protected content loads no FAQ assets.' ); $password = false;
    $loop = false; check( sac_render_frontend_faq( 'loop' ) === 'loop', 'No FAQ added outside main loop.' ); $loop = true;
    $singular = false; check( sac_frontend_faqs( 7 ) === [], 'No archive FAQ schema.' ); check( ! $assets, 'No archive assets.' ); $singular = true;
    $html = wu_generate_toc( $article );
    check( substr_count( $html, 'class="wu-toc-link"' ) === 7, 'All heading levels retained.' );
    check( strpos( $html, 'href="#existing"' ) !== false && substr_count( $html, 'id="existing"' ) === 1, 'Existing anchor preserved.' );
    check( strpos( $html, '1.1.1' ) !== false && substr_count( $html, 'class="wu-toc-children"' ) === 3, 'Hierarchical groups and numbering.' );
    check( strpos( $html, 'data-scroll-offset="100"' ) !== false, 'Existing scroll offset used.' );
    $options['wu_toc_enable'] = 0; wu_post_opts( true ); check( wu_generate_toc( $article ) === $article, 'Disabled TOC leaves content unchanged.' );
    $options['wu_toc_enable'] = 1; wu_post_opts( true );
    check( wu_generate_toc( '<h2>One</h2>' ) === '<h2>One</h2>', 'Minimum heading behavior retained.' );
    echo "FAQ and TOC component policies passed.\n"; exit;
}
echo '<!doctype html><html lang="zh-Hant"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/assets/css/sac-faq.css"><link rel="stylesheet" href="/assets/css/post-toc.css"><style>body{margin:0;background:#fafbfc;font:16px/1.7 system-ui;color:#141c2b}main{max-width:880px;margin:auto;padding:24px}main>h2[id],main>h3[id],main>h4[id]{margin-block:180px 20px}@media(max-width:600px){main{padding:12px}}</style><main>';
echo sac_render_frontend_faq( '' );
echo wu_generate_toc( $article );
echo '</main><script src="/assets/js/sac-faq.js"></script><script src="/assets/js/post-toc.js"></script></html>';
