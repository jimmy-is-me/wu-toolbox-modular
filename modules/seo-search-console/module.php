<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wumetax_SEO_Core_v120' ) ) return;
Wumetax_SEO_Core_v120::search_console_init();

function wutm_gsc_managed_request( string $operation, array $data = [], ?array $settings = null ) {
    $settings ??= (array) get_option( 'wutm_gsc_managed', [] );
    $base = defined( 'WUTM_GSC_SERVICE_URL' ) ? WUTM_GSC_SERVICE_URL : ( $settings['url'] ?? '' );
    if ( wp_parse_url( $base, PHP_URL_SCHEME ) !== 'https' || empty( $settings['key'] ) ) {
        return new WP_Error( 'auth', '尚未設定 Wumetax 授權服務網址與連線金鑰。' );
    }
    $response = wp_safe_remote_post( untrailingslashit( $base ) . '/' . $operation, [
        'timeout' => 18, 'redirection' => 0, 'limit_response_size' => 1048576,
        'headers' => [ 'Authorization' => 'Bearer ' . $settings['key'], 'Content-Type' => 'application/json' ],
        'body' => wp_json_encode( $data ),
    ] );
    if ( is_wp_error( $response ) ) return new WP_Error( 'google', '無法連線 Wumetax 授權服務。', [ 'retry' => true ] );
    $status = wp_remote_retrieve_response_code( $response );
    $result = json_decode( wp_remote_retrieve_body( $response ), true );
    if ( 200 === $status && is_array( $result ) ) return $result;
    $code = match ( $status ) { 401 => 'auth', 403 => 'permission', 429 => 'quota', default => 'google' };
    $messages = [ 'auth'=>'連線金鑰或 Google 授權失效。', 'permission'=>'此連線無權讀取該資源。', 'quota'=>'查詢頻率已達上限，請稍後重試。', 'google'=>'授權服務無法完成請求，請確認服務設定。' ];
    return new WP_Error( $code, $messages[$code], [ 'http'=>$status, 'retry'=>$status >= 500 || 429 === $status ] );
}

add_action( 'admin_menu', static function () {
    add_submenu_page( 'wu-toolbox-modular', 'Search Console 成效', 'Search Console 成效', 'manage_options',
        'wu-seo-search-console', 'wutm_gsc_connection_page' );
} );

function wutm_gsc_connection_page(): void {
    if ( ! current_user_can( 'manage_options' ) ) return;
    $settings = (array) get_option( 'wutm_gsc_managed', [] );
    $properties = [];
    $action = isset( $_POST['wutm_gsc_action'] ) && is_string( $_POST['wutm_gsc_action'] ) ? sanitize_key( wp_unslash( $_POST['wutm_gsc_action'] ) ) : '';
    $result = null;
    if ( $action ) {
        check_admin_referer( 'wutm_gsc_managed' );
        if ( 'save' === $action ) {
            $base = defined( 'WUTM_GSC_SERVICE_URL' ) ? WUTM_GSC_SERVICE_URL : esc_url_raw( wp_unslash( $_POST['service_url'] ?? '' ), [ 'https' ] );
            $key = trim( sanitize_text_field( wp_unslash( $_POST['site_key'] ?? '' ) ) );
            if ( ! $key && $base === ( $settings['url'] ?? '' ) ) $key = $settings['key'] ?? '';
            $candidate = [ 'url'=>$base, 'key'=>$key ];
            $result = wutm_gsc_managed_request( 'status', [], $candidate );
            if ( ! is_wp_error( $result ) && $candidate !== array_intersect_key( $settings, $candidate ) ) {
                $settings = $candidate;
                update_option( 'wutm_gsc_managed', $settings, false );
            }
        } elseif ( in_array( $action, [ 'start','properties','disconnect','select' ], true ) ) {
            $args = 'select' === $action ? [ 'property'=>sanitize_text_field( wp_unslash( $_POST['property'] ?? '' ) ) ] : [];
            $result = wutm_gsc_managed_request( $action, $args );
            if ( ! is_wp_error( $result ) ) {
                if ( 'select' === $action || 'disconnect' === $action ) {
                    $settings['property'] = $result['property'] ?? '';
                    $settings['generation'] = wp_generate_uuid4();
                    update_option( 'wutm_gsc_managed', $settings, false );
                }
                $properties = (array) ( $result['properties'] ?? [] );
            }
        } elseif ( 'local' === $action ) {
            unset( $settings['property'] );
            update_option( 'wutm_gsc_managed', $settings, false );
        }
    }

    wutm_admin_page_open( 'Search Console 成效' );
    if ( is_wp_error( $result ) ) echo '<div class="notice notice-error"><p>' . esc_html( $result->get_error_message() ) . '</p></div>';
    elseif ( $action && 'start' !== $action ) echo '<div class="notice notice-success"><p>操作已完成。</p></div>';
    echo '<h2>Wumetax 連線</h2><p>先儲存服務網址與連線金鑰，再用 Google 帳號授權，最後讀取並選擇本站資源。</p>';
    echo '<form method="post">'; wp_nonce_field( 'wutm_gsc_managed' );
    if ( ! defined( 'WUTM_GSC_SERVICE_URL' ) ) echo '<p><label>服務網址 <input type="url" name="service_url" class="regular-text" value="' . esc_attr( $settings['url'] ?? '' ) . '" required></label></p>';
    echo '<p><label>站點連線金鑰 <input type="password" name="site_key" autocomplete="new-password" placeholder="留空保留"></label></p><button class="button" name="wutm_gsc_action" value="save">連接 Wumetax</button></form>';
    if ( ! empty( $settings['key'] ) ) {
        echo '<form method="post">'; wp_nonce_field( 'wutm_gsc_managed' );
        echo '<p><button class="button" name="wutm_gsc_action" value="start">準備 Google 授權</button> <button class="button" name="wutm_gsc_action" value="properties">讀取可用資源</button> <button class="button" name="wutm_gsc_action" value="disconnect">解除中央授權</button></p>';
        if ( $properties ) {
            echo '<label>Search Console 資源 <select name="property">';
            foreach ( $properties as $property ) echo '<option value="' . esc_attr( $property ) . '">' . esc_html( $property ) . '</option>';
            echo '</select></label> <button class="button" name="wutm_gsc_action" value="select">使用這個資源</button>';
        } elseif ( 'properties' === $action && ! is_wp_error( $result ) ) echo '<p>沒有符合本站的 Search Console 資源。</p>';
        echo '</form>';
    }
    $authorization = is_array( $result ) ? ( $result['authorization_url'] ?? '' ) : '';
    $base = defined( 'WUTM_GSC_SERVICE_URL' ) ? WUTM_GSC_SERVICE_URL : ( $settings['url'] ?? '' );
    if ( $authorization && wp_parse_url( $authorization, PHP_URL_HOST ) === wp_parse_url( $base, PHP_URL_HOST )
        && wp_parse_url( $authorization, PHP_URL_SCHEME ) === 'https' ) {
        echo '<p><a class="button button-primary" target="_blank" rel="noopener noreferrer" href="' . esc_url( $authorization ) . '">登入 Wumetax 並授權 Google</a></p><p>授權完成後回到此頁，按「讀取可用資源」。</p>';
    }
    if ( ! empty( $settings['property'] ) ) {
        echo '<p>目前資源 <code>' . esc_html( $settings['property'] ) . '</code></p><form method="post">';
        wp_nonce_field( 'wutm_gsc_managed' );
        echo '<button class="button" name="wutm_gsc_action" value="local">切換至自備 OAuth</button></form>';
    }
    echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=wu-seo-tools' ) ) . '">開啟 SEO 儀表板</a></p>';
    Wumetax_SEO_Core_v120::search_console_page();
    wutm_admin_page_close();
}
