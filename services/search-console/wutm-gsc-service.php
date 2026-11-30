<?php
/**
 * Plugin Name: Wumetax Search Console Service
 * Description: Central OAuth and read-only Search Console reports for provisioned Toolbox sites.
 */
namespace Wumetax\SearchConsoleService;

defined( 'ABSPATH' ) || exit;

const ROUTE = 'wutm-gsc/v1';

function setting( string $name ): string {
    return defined( $name ) && is_string( constant( $name ) ) ? constant( $name ) : '';
}

function tenants(): array {
    $sites = json_decode( setting( 'WUTM_GSC_SITES' ), true );
    return is_array( $sites ) ? $sites : [];
}

function option( string $site ): string {
    return 'wutm_gsc_site_' . $site;
}

function callback_url(): string {
    return rest_url( ROUTE . '/callback' );
}

function ready(): bool {
    return is_ssl() && wp_parse_url( callback_url(), PHP_URL_SCHEME ) === 'https'
        && setting( 'WUTM_GSC_GOOGLE_ID' ) && setting( 'WUTM_GSC_GOOGLE_SECRET' )
        && preg_match( '/^[a-f0-9]{64}$/D', setting( 'WUTM_GSC_ENCRYPTION_KEY' ) )
        && function_exists( 'openssl_encrypt' ) && function_exists( 'openssl_decrypt' );
}

function error( string $code, int $status ) {
    return new \WP_Error( $code, 'Search Console service request could not be completed.', [ 'status'=>$status ] );
}

function crypt( string $site, string $value, bool $decrypt = false ): string {
    $key = hex2bin( setting( 'WUTM_GSC_ENCRYPTION_KEY' ) );
    if ( $decrypt ) {
        $raw = base64_decode( $value, true );
        return $raw && strlen( $raw ) > 28
            ? ( openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ), $site ) ?: '' ) : '';
    }
    $iv = random_bytes( 12 );
    $encrypted = openssl_encrypt( $value, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $site, 16 );
    return false === $encrypted ? '' : base64_encode( $iv . $tag . $encrypted );
}

function google( string $url, array $args = [] ) {
    $response = wp_remote_request( $url, $args + [ 'timeout'=>7, 'redirection'=>0, 'limit_response_size'=>1048576 ] );
    $status = wp_remote_retrieve_response_code( $response );
    $data = json_decode( wp_remote_retrieve_body( $response ), true );
    if ( 200 === $status && is_array( $data ) ) return $data;
    if ( 401 === $status || ( $data['error'] ?? '' ) === 'invalid_grant' ) return error( 'google_auth', 401 );
    if ( 429 === $status || in_array( $data['error']['errors'][0]['reason'] ?? '', [ 'rateLimitExceeded','userRateLimitExceeded','quotaExceeded' ], true ) ) return error( 'google_quota', 429 );
    return error( 'google_error', 403 === $status ? 403 : 502 );
}

function exchange( array $body ) {
    return google( 'https://oauth2.googleapis.com/token', [ 'method'=>'POST', 'body'=>$body + [
        'client_id'=>setting( 'WUTM_GSC_GOOGLE_ID' ), 'client_secret'=>setting( 'WUTM_GSC_GOOGLE_SECRET' ),
    ] ] );
}

function token( string $site, array $saved ) {
    $refresh = crypt( $site, $saved['refresh'] ?? '', true );
    if ( ! $refresh ) return error( 'not_linked', 401 );
    $key = 'wutm_gsc_access_' . hash( 'sha256', $site . '|' . $saved['refresh'] );
    $cached = get_transient( $key );
    if ( is_string( $cached ) && ( $value = crypt( $site, $cached, true ) ) ) return $value;
    $data = exchange( [ 'grant_type'=>'refresh_token', 'refresh_token'=>$refresh ] );
    if ( is_wp_error( $data ) ) return $data;
    if ( empty( $data['access_token'] ) ) return error( 'google_auth', 401 );
    set_transient( $key, crypt( $site, $data['access_token'] ), max( 1, min( 3300, (int) ( $data['expires_in'] ?? 3600 ) - 60 ) ) );
    return $data['access_token'];
}

function property_matches( string $property, string $site_url ): bool {
    $site = wp_parse_url( $site_url );
    $host = strtolower( $site['host'] ?? '' );
    if ( ! $host || ( $site['scheme'] ?? '' ) !== 'https' ) return false;
    if ( str_starts_with( $property, 'sc-domain:' ) ) {
        $domain = strtolower( substr( $property, 10 ) );
        return $domain && ( $host === $domain || str_ends_with( $host, '.' . $domain ) );
    }
    return str_starts_with( trailingslashit( $site_url ), trailingslashit( $property ) );
}

function properties( string $site_url, array $headers ) {
    $result = google( 'https://www.googleapis.com/webmasters/v3/sites', [ 'headers'=>$headers ] );
    if ( is_wp_error( $result ) ) return $result;
    $allowed = [];
    foreach ( (array) ( $result['siteEntry'] ?? [] ) as $entry ) {
        $property = $entry['siteUrl'] ?? '';
        if ( is_string( $property ) && ( $entry['permissionLevel'] ?? '' ) !== 'siteUnverifiedUser'
            && property_matches( $property, $site_url ) ) $allowed[] = $property;
    }
    return $allowed;
}

function api( \WP_REST_Request $request ) {
    if ( ! ready() ) return error( 'service_unavailable', 503 );
    if ( ! preg_match( '/^Bearer ([a-z0-9_-]{1,48})\.([a-f0-9]{64})$/D', $request->get_header( 'authorization' ), $match ) ) return error( 'unauthorized', 401 );
    [ , $site, $secret ] = $match;
    $tenant = tenants()[$site] ?? [];
    if ( empty( $tenant['key_hash'] ) || ! hash_equals( $tenant['key_hash'], hash( 'sha256', $secret ) ) ) return error( 'unauthorized', 401 );
    $operation = basename( $request->get_route() );
    $limit = 'wutm_gsc_limit_' . $site;
    $calls = (int) get_transient( $limit );
    if ( $calls >= 60 ) return error( 'site_quota', 429 );
    set_transient( $limit, $calls + 1, 60 );
    $saved = (array) get_option( option( $site ), [] );
    $pending = 'wutm_gsc_pending_' . $site;
    if ( 'status' === $operation ) return [ 'property'=>$saved['property'] ?? '' ];
    if ( 'start' === $operation ) {
        if ( empty( $tenant['user_id'] ) ) return error( 'account_not_provisioned', 403 );
        $launch = $site . '.' . bin2hex( random_bytes( 32 ) );
        set_transient( 'wutm_gsc_launch_' . $site, hash( 'sha256', $launch ), 600 );
        return [ 'authorization_url'=>add_query_arg( [ 'action'=>'wutm_gsc_link', 'ticket'=>$launch ], admin_url( 'admin-post.php' ) ) ];
    }
    if ( 'disconnect' === $operation ) {
        delete_transient( $pending );
        delete_transient( 'wutm_gsc_launch_' . $site );
        delete_option( option( $site ) );
        return [ 'property'=>'' ];
    }
    if ( strlen( $request->get_body() ) > 32768 ) return error( 'request_size', 400 );
    $access = token( $site, $saved );
    if ( is_wp_error( $access ) ) return $access;
    $headers = [ 'Authorization'=>'Bearer ' . $access, 'Content-Type'=>'application/json' ];
    $site_url = (string) ( $tenant['url'] ?? '' );
    if ( in_array( $operation, [ 'properties','select' ], true ) ) {
        $available = properties( $site_url, $headers );
        if ( is_wp_error( $available ) ) return $available;
        if ( 'properties' === $operation ) return [ 'properties'=>$available ];
        $property = $request->get_param( 'property' );
        if ( ! in_array( $property, $available, true ) ) return error( 'property', 403 );
        $saved['property'] = $property;
        update_option( option( $site ), $saved, false );
        return [ 'property'=>$property ];
    }
    $property = $saved['property'] ?? '';
    if ( ! $property || $property !== $request->get_param( 'property' ) || ! property_matches( $property, $site_url ) ) return error( 'property', 403 );
    $path = $request->get_param( 'path' );
    $body = $request->get_param( 'body' );
    $url = 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode( $property );
    if ( true === $request->get_param( 'inspection' ) ) {
        $page = $body['inspectionUrl'] ?? '';
        if ( ! is_string( $page ) || ! str_starts_with( trailingslashit( $page ), trailingslashit( $site_url ) ) ) return error( 'inspection_scope', 403 );
        return google( 'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect', [
            'headers'=>$headers, 'method'=>'POST', 'body'=>wp_json_encode( [ 'siteUrl'=>$property, 'inspectionUrl'=>$page, 'languageCode'=>'zh-TW' ] ),
        ] );
    }
    if ( '/searchAnalytics/query' === $path && is_array( $body ) ) {
        $group = [ 'groupType'=>'and', 'filters'=>[ [
            'dimension'=>'page', 'operator'=>'includingRegex', 'expression'=>'^' . preg_quote( trailingslashit( $site_url ) ),
        ] ] ];
        $body['dimensionFilterGroups'] = array_merge( (array) ( $body['dimensionFilterGroups'] ?? [] ), [ $group ] );
        if ( ( $body['aggregationType'] ?? '' ) === 'byProperty' ) $body['aggregationType'] = 'auto';
        $body['rowLimit'] = min( 500, max( 1, (int) ( $body['rowLimit'] ?? 25 ) ) );
        return google( $url . $path, [ 'headers'=>$headers, 'method'=>'POST', 'body'=>wp_json_encode( $body ) ] );
    }
    if ( '/sitemaps' === $path || ( is_string( $path ) && str_starts_with( $path, '/sitemaps?sitemapIndex=' ) ) ) {
        $index = '/sitemaps' === $path ? '' : rawurldecode( substr( $path, strlen( '/sitemaps?sitemapIndex=' ) ) );
        if ( $index && ! str_starts_with( trailingslashit( $index ), trailingslashit( $site_url ) ) ) return error( 'sitemap_scope', 403 );
        $data = google( $url . '/sitemaps' . ( $index ? '?sitemapIndex=' . rawurlencode( $index ) : '' ), [ 'headers'=>$headers ] );
        if ( is_wp_error( $data ) ) return $data;
        return [ 'sitemap'=>array_values( array_filter( (array) ( $data['sitemap'] ?? [] ), static function ( $row ) use ( $site_url ) {
            return is_string( $row['path'] ?? null ) && str_starts_with( $row['path'], trailingslashit( $site_url ) );
        } ) ) ];
    }
    return error( 'invalid_operation', 400 );
}

function google_authorization_url( string $site ): string {
    $state = $site . '.' . bin2hex( random_bytes( 32 ) );
    set_transient( 'wutm_gsc_pending_' . $site, hash( 'sha256', $state ), 600 );
    return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query( [
        'client_id'=>setting( 'WUTM_GSC_GOOGLE_ID' ), 'redirect_uri'=>callback_url(), 'response_type'=>'code',
        'scope'=>'https://www.googleapis.com/auth/webmasters.readonly', 'access_type'=>'offline', 'prompt'=>'consent', 'state'=>$state,
    ], '', '&', PHP_QUERY_RFC3986 );
}

function link_account(): void {
    nocache_headers();
    header( 'Referrer-Policy: no-referrer' );
    if ( ! ready() || ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'GET' ) wp_die( '無法開始授權。', '', [ 'response'=>400 ] );
    $ticket = $_GET['ticket'] ?? '';
    if ( ! is_string( $ticket ) || ! preg_match( '/^([a-z0-9_-]{1,48})\.[a-f0-9]{64}$/D', $ticket, $match ) ) wp_die( '連線已逾時。', '', [ 'response'=>400 ] );
    $site = $match[1];
    $tenant = tenants()[$site] ?? [];
    $launch = 'wutm_gsc_launch_' . $site;
    $digest = get_transient( $launch );
    if ( empty( $tenant['user_id'] ) || ! is_string( $digest ) || ! hash_equals( $digest, hash( 'sha256', $ticket ) ) ) wp_die( '連線已逾時。', '', [ 'response'=>400 ] );
    if ( ! is_user_logged_in() ) {
        wp_safe_redirect( wp_login_url( add_query_arg( [ 'action'=>'wutm_gsc_link', 'ticket'=>$ticket ], admin_url( 'admin-post.php' ) ) ) );
        exit;
    }
    if ( get_current_user_id() !== (int) $tenant['user_id'] || ! delete_transient( $launch ) ) {
        wp_die( '此 Wumetax 帳號未獲本站的連線授權。', '', [ 'response'=>403 ] );
    }
    wp_redirect( google_authorization_url( $site ) );
    exit;
}
add_action( 'admin_post_nopriv_wutm_gsc_link', __NAMESPACE__ . '\link_account' );
add_action( 'admin_post_wutm_gsc_link', __NAMESPACE__ . '\link_account' );

function callback( \WP_REST_Request $request ) {
    if ( ! ready() ) return error( 'service_unavailable', 503 );
    $state = $request->get_param( 'state' );
    if ( ! is_string( $state ) || ! preg_match( '/^([a-z0-9_-]{1,48})\.[a-f0-9]{64}$/D', $state, $match ) || ! isset( tenants()[$match[1]] ) ) return error( 'state', 400 );
    $site = $match[1];
    $pending = 'wutm_gsc_pending_' . $site;
    $digest = get_transient( $pending );
    if ( ! is_string( $digest ) || ! hash_equals( $digest, hash( 'sha256', $state ) ) || ! delete_transient( $pending ) ) return error( 'state', 400 );
    $code = $request->get_param( 'code' );
    if ( ! is_string( $code ) || ! $code || strlen( $code ) > 2048 ) return error( 'consent_not_completed', 400 );
    $data = exchange( [ 'grant_type'=>'authorization_code', 'redirect_uri'=>callback_url(), 'code'=>$code ] );
    if ( is_wp_error( $data ) ) return $data;
    $refresh = crypt( $site, $data['refresh_token'] ?? '' );
    if ( empty( $data['refresh_token'] ) || ! $refresh ) return error( 'missing_grant', 401 );
    update_option( option( $site ), [ 'refresh'=>$refresh ], false );
    return [ 'message'=>'Google 授權已完成。請關閉本頁，回到 WordPress 並讀取可用資源。' ];
}

add_action( 'rest_api_init', static function () {
    register_rest_route( ROUTE, '/(?P<operation>status|start|properties|select|disconnect|report)', [
        'methods'=>'POST', 'permission_callback'=>'__return_true', 'callback'=>__NAMESPACE__ . '\api',
    ] );
    register_rest_route( ROUTE, '/callback', [ 'methods'=>'GET', 'permission_callback'=>'__return_true', 'callback'=>__NAMESPACE__ . '\callback' ] );
} );
add_filter( 'rest_post_dispatch', static function ( $response, $server, $request ) {
    if ( str_starts_with( $request->get_route(), '/' . ROUTE . '/' ) ) {
        $response->header( 'Cache-Control', 'private, no-store' );
        $response->header( 'Referrer-Policy', 'no-referrer' );
    }
    return $response;
}, 10, 3 );
