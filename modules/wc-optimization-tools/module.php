<?php
defined('ABSPATH') || exit;
require_once dirname(__DIR__, 2) . '/core/woocommerce-tools.php';
require_once __DIR__ . '/custom-features.php';
new WU_WooCommerce_Optimizer('commerce');

if (class_exists('WooCommerce')) {
    require_once __DIR__ . '/manual-invoice/settings.php';
    WUTM_Manual_Invoice_Settings::register();
}
