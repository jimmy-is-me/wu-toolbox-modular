<?php
/** Local service behavior with mocked WordPress HTTP and storage. */
define('ABSPATH', __DIR__);
define('WUTM_GSC_GOOGLE_ID', 'fixture');
define('WUTM_GSC_GOOGLE_SECRET', 'fixture');
define('WUTM_GSC_ENCRYPTION_KEY', str_repeat('a', 64));
define('WUTM_GSC_SITES', json_encode([
    'alpha' => ['url'=>'https://alpha.example/', 'user_id'=>42, 'key_hash'=>hash('sha256', str_repeat('b',64))],
    'beta' => ['url'=>'https://beta.example/', 'key_hash'=>hash('sha256', str_repeat('c',64))],
]));
class WP_Error {
    public function __construct(public $code, public $message, public $data) {}
}
class WP_REST_Request {
    public function __construct(private $route, private $authorization, private $data) {}
    public function get_route() { return '/wutm-gsc/v1/' . $this->route; }
    public function get_header($name) { return $this->authorization; }
    public function get_body() { return json_encode($this->data); }
    public function get_param($name) { return $this->data[$name] ?? null; }
}
function add_action(...$args) {}
function add_filter(...$args) {}
function get_option($id,$default=[]) { return $GLOBALS['stored'][$id] ?? $default; }
function update_option($id,$value,...$args) { $GLOBALS['stored'][$id]=$value; return true; }
function delete_option($id) { unset($GLOBALS['stored'][$id]); }
function get_transient($id) { return $GLOBALS['temporary'][$id] ?? false; }
function set_transient($id,$value,...$args) { $GLOBALS['temporary'][$id]=$value; }
function delete_transient($id) { $found=isset($GLOBALS['temporary'][$id]); unset($GLOBALS['temporary'][$id]); return $found; }
function rest_url($route) { return 'https://service.example/wp-json/' . $route; }
function is_ssl() { return true; }
function admin_url($path) { return 'https://service.example/wp-admin/' . $path; }
function add_query_arg($args,$url) { return $url . '?' . http_build_query($args); }
function is_wp_error($value) { return $value instanceof WP_Error; }
function wp_parse_url($url,$part=-1) { return parse_url($url,$part); }
function trailingslashit($url) { return rtrim($url,'/') . '/'; }
function wp_json_encode($value) { return json_encode($value); }
function wp_remote_retrieve_response_code($response) { return $response['status']; }
function wp_remote_retrieve_body($response) { return json_encode($response['data']); }
function wp_remote_request($url,$args) {
    $GLOBALS['requests'][]=[$url,$args];
    $data = match ($url) {
        'https://oauth2.googleapis.com/token' => ['access_token'=>'mock-access','refresh_token'=>'mock-refresh'],
        'https://www.googleapis.com/webmasters/v3/sites' => ['siteEntry'=>[
            ['siteUrl'=>'https://alpha.example/','permissionLevel'=>'siteOwner'],
            ['siteUrl'=>'https://beta.example/','permissionLevel'=>'siteOwner'],
        ]],
        default => ['rows'=>[['clicks'=>3]]],
    };
    return ['status'=>200,'data'=>$data];
}
require dirname(__DIR__) . '/services/search-console/wutm-gsc-service.php';
use function Wumetax\SearchConsoleService\api;
use function Wumetax\SearchConsoleService\callback;
use function Wumetax\SearchConsoleService\crypt;
function check($pass,$name) { if (!$pass) throw new RuntimeException($name); }
$alpha='Bearer alpha.'.str_repeat('b',64);
$beta='Bearer beta.'.str_repeat('c',64);
$call=static fn($route,$auth,$body=[]) => api(new WP_REST_Request($route,$auth,$body));
check(is_wp_error($call('status','')),'Missing site key');
check(is_wp_error($call('start',$beta)),'Unprovisioned Wumetax account denied');
$launch=$call('start',$alpha)['authorization_url'];
check(str_starts_with($launch,'https://service.example/wp-admin/admin-post.php?action=wutm_gsc_link'), 'Site launch goes through Wumetax login');
parse_str(parse_url($launch, PHP_URL_QUERY),$launch_query);
check(is_wp_error(callback(new WP_REST_Request('callback','',['state'=>$launch_query['ticket'],'code'=>'fixture-code']))), 'Launch ticket cannot replace Google state');
parse_str(parse_url(Wumetax\SearchConsoleService\google_authorization_url('alpha'),PHP_URL_QUERY),$query);
check($query['scope']==='https://www.googleapis.com/auth/webmasters.readonly','Read-only OAuth');
$return=new WP_REST_Request('callback','',['state'=>$query['state'],'code'=>'fixture-code']);
check(!is_wp_error(callback($return)) && is_wp_error(callback($return)),'OAuth callback is single-use');
check(crypt('beta',$GLOBALS['stored']['wutm_gsc_site_alpha']['refresh'],true)==='', 'Token ciphertext is tenant bound');
check($call('properties',$alpha)['properties']===['https://alpha.example/'],'Other properties omitted');
check(is_wp_error($call('select',$alpha,['property'=>'https://beta.example/'])),'Other property denied');
$property=$call('select',$alpha,['property'=>'https://alpha.example/'])['property'];
$args=['property'=>$property,'path'=>'/searchAnalytics/query','body'=>['rowLimit'=>25]];
check(is_wp_error($call('report',$beta,$args)),'Other key has no access');
check($call('report',$alpha,$args)['rows'][0]['clicks']===3,'Report works');
$last=end($GLOBALS['requests']);
check(json_decode($last[1]['body'],true)['dimensionFilterGroups'][0]['filters'][0]['dimension']==='page','Report limited to site URLs');
check(is_wp_error($call('report',$alpha,['property'=>$property,'path'=>'/anything'])),'Only known report routes');
$call('disconnect',$alpha);
check(is_wp_error($call('report',$alpha,$args)),'Disconnect removes access');
echo "Search Console service fixtures passed.\n";
