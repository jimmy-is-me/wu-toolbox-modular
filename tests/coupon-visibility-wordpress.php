<?php
/** Run against a disposable WordPress installation with WooCommerce active. */
if ( PHP_SAPI !== 'cli' ) exit;
require rtrim( $argv[1], '/\\' ) . '/wp-load.php';
if ( ! class_exists( 'WooCommerce' ) ) throw new RuntimeException( 'WooCommerce is required.' );
require_once dirname( __DIR__ ) . '/modules/coupon-optimizer/module.php';
function coupon_visibility_assert( $condition, $message ) {
    if ( ! $condition ) throw new RuntimeException( $message );
}
$user = wp_create_user( 'coupon_fixture_' . wp_generate_password( 8, false ), wp_generate_password(), wp_generate_password( 8, false ) . '@example.test' );
( new WP_User( $user ) )->set_role( 'administrator' );
wp_set_current_user( $user );
$coupon = new WC_Coupon();
$coupon->set_code( 'visibility-fixture-' . strtolower( wp_generate_password( 8, false ) ) );
$coupon->set_discount_type( 'fixed_cart' );
$coupon->set_amount( 0 );
$coupon->set_free_shipping( true );
$id = $coupon->save();
try {
    $optimizer = new WUTM_Coupon_Optimizer();
    $available = new ReflectionMethod( $optimizer, 'available_coupons' );
    $discount = new ReflectionMethod( $optimizer, 'discount_text' );
    $ids = static fn( $coupons ) => array_map( static fn( $c ) => $c->get_id(), $coupons );
    coupon_visibility_assert( in_array( $id, $ids( $available->invoke( $optimizer ) ), true ), 'Existing coupons keep their visibility' );
    coupon_visibility_assert( $discount->invoke( $optimizer, $coupon ) === '免運費', 'Free shipping is described clearly' );
    $_POST['wutm_coupon_visibility_present'] = '1';
    $_POST['wutm_allowed_customer_emails'] = [];
    $optimizer->save_allowed_email_selector( $id );
    coupon_visibility_assert( get_post_meta( $id, '_wutm_coupon_visibility', true ) === 'hidden', 'Unchecked selection is hidden' );
    coupon_visibility_assert( ! in_array( $id, $ids( $available->invoke( $optimizer ) ), true ), 'Hidden coupon is excluded from lists' );
    coupon_visibility_assert( ( new WC_Coupon( $coupon->get_code() ) )->get_id() === $id, 'Hidden coupon can still be found by code' );
    $_POST['wutm_coupon_public'] = '1';
    $_POST['wutm_allowed_customer_emails'] = [ 'other@example.test' ];
    $optimizer->save_allowed_email_selector( $id );
    coupon_visibility_assert( ! in_array( $id, $ids( $available->invoke( $optimizer ) ), true ), 'Email restricted coupon is hidden from other members' );
    $_POST['wutm_allowed_customer_emails'] = [];
    $optimizer->save_allowed_email_selector( $id );
    coupon_visibility_assert( in_array( $id, $ids( $available->invoke( $optimizer ) ), true ), 'Public coupon is visible again' );
    echo "Coupon visibility and existing email restrictions passed.\n";
} finally {
    unset( $_POST['wutm_coupon_visibility_present'], $_POST['wutm_coupon_public'], $_POST['wutm_allowed_customer_emails'] );
    wp_delete_post( $id, true );
    require_once ABSPATH . 'wp-admin/includes/user.php';
    wp_delete_user( $user );
}
