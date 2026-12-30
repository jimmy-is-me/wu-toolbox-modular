<?php
defined('ABSPATH') || exit;

/** Read-only presentation taxonomy. Registry metadata remains authoritative for settings and access. */
function wutm_presentation_categories(): array {
    return [
        '後台介面與操作' => ['admin-bar-cleaner', 'admin-menu-editor', 'postbox-manager', 'classic-features', 'notice-center'],
        '前台介面與互動' => ['marquee-announcements', 'contact-widgets', 'contact-form', 'custom-cursor', 'season-effects', 'page-transition', 'timeline', 'homepage-popup', 'google-maps', 'simple-message-board'],
        '內容管理' => ['content-overview', 'gutenberg-manager', 'knowledge-base', 'content-duplicator', 'content-ordering', 'faq-shortcode', 'privacy-policy', 'refund-policy', 'post-optimization', 'revision-manager', 'disable-comments'],
        '媒體管理' => ['media-library-manager', 'auto-upload-images', 'default-featured-image', 'instant-images', 'clean-youtube-player', 'media-safe-cleaner', 'chunk-upload', 'media-sync', 'enhanced-downloader', 'media-encoder', 'pdf-viewer'],
        'SEO 與流量追蹤' => ['seo-core', '404-redirector', 'smart-301-redirects', 'visitor-tracking', 'advanced-tracking-manager'],
        '效能與系統監控' => ['page-cache', 'website-optimization', 'disk-space-manager', 'disable-emojis', 'transients-manager', 'dashboard-status', 'system-monitor', 'error-monitor'],
        '安全與使用者管理' => ['wordfence', 'captcha', 'hide-login-page', 'login-limiter', 'audit-logger', 'enhanced-user-list', 'role-cleanup-manager', 'spam-cleaner', 'user-switcher'],
        'AI 與多語系' => ['site-ai-connector', 'knowledge-base-ai', 'ai-translate-translatepress', 'wu-ai-card', 'translatepress', 'translatepress-addons', 'gtranslate', 'loco-translate'],
        '郵件工具' => ['fluent-smtp', 'email-tracking'],
        '備份、搬遷與維護' => ['updraftplus', 'wpvivid', 'go-live-update-urls', 'data-import-export', 'moving-mode', 'disable-wordpress-updates', 'wp-downgrade', 'site-optimization', 'global-text-replace'],
        '開發與診斷工具' => ['layout-inspector', 'all-fields-overview', 'wpcode', 'head-footer-code'],
        '電商商品與營運' => ['woocommerce', 'homepage-products', 'product-category-menu', 'product-custom-price', 'product-badges', 'product-sales-count', 'product-size-chart', 'product-faq', 'product-scheduled-unpublish', 'member-loyalty', 'coupon-optimizer', 'new-member-discount', 'shopcom-integration', 'wc-live-insights', 'shipping-notification-email', 'order-receipt', 'order-report-export', 'order-status-manager', 'order-bulk-actions-manager', 'discord-notifications'],
        '電商配送與物流' => ['free-shipping-notice', 'product-shipping-restrict', 'shipping-temperature', 'product-free-shipping', 'payuni-shipping'],
        '電商金流與發票' => ['atm-transfer-optimizer', 'ecpay-tools', 'newebpay-tools', 'payuni-payment', 'payuni-subscriptions', 'linepay-payment'],
        '電商輔助工具' => ['missing-product-images', 'wc-coming-soon-customizer', 'wc-confetti', 'test-orders', 'order-status-migrator', 'checkout-login-optimizer', 'wc-optimization-tools', 'woocommerce-optimizer', 'product-list-layout', 'order-list-layout'],
        '獨立外掛與網頁工具' => ['wp-booking', 'web-tools'],
    ];
}

function wutm_module_category(string $key): string {
    static $lookup;
    if ($lookup===null) {
        $lookup=[];
        foreach (wutm_presentation_categories() as $category=>$keys) {
            foreach ($keys as $slug) $lookup[$slug]=$category;
        }
    }
    return $lookup[$key]??'其他工具／待分類';
}
