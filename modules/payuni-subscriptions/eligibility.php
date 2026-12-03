<?php
defined('ABSPATH') || exit;

function wutm_payuni_is_subscription_order($order): bool {
    return $order instanceof WC_Order
        && function_exists('wcs_order_contains_subscription')
        && wcs_order_contains_subscription($order, 'any');
}

function wutm_payuni_filter_subscription_gateway(array $gateways): array {
    $gateway_id = 'payuni-credit-subscription';
    if (!isset($gateways[$gateway_id])) return $gateways;

    if (is_wc_endpoint_url('order-pay')) {
        // A payable order may have no cart, or an unrelated cart in the same session.
        global $wp;
        $order_id = absint($wp->query_vars['order-pay'] ?? 0);
        $eligible = $order_id && wutm_payuni_is_subscription_order(wc_get_order($order_id));
    } elseif (is_checkout() || (defined('WC_DOING_AJAX') && WC_DOING_AJAX)) {
        // WCS resolves the active purchase scheme, including single purchases of products with optional plans.
        $eligible = WC()->cart && (
            (function_exists('wcs_cart_contains_renewal') && wcs_cart_contains_renewal())
            || (is_callable(['WC_Subscriptions_Cart', 'cart_contains_subscription']) && WC_Subscriptions_Cart::cart_contains_subscription())
        );
    } else {
        return $gateways;
    }

    if (!$eligible) unset($gateways[$gateway_id]);
    return $gateways;
}
