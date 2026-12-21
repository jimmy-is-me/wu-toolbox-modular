<?php
defined('ABSPATH') || exit;

function wutm_commerce_sections(): array {
    return [
        'experience' => ['前台體驗', ['commerce-experience','wc-confetti','wc-coming-soon-customizer']],
        'products' => ['商品與展示', ['homepage-products','product-category-menu','product-badges','product-sales-count','product-size-chart','product-faq','product-custom-price','product-scheduled-unpublish','product-list-layout']],
        'marketing' => ['會員與行銷', ['member-loyalty','coupon-optimizer','new-member-discount','shopcom-integration']],
        'checkout' => ['購物車與結帳', ['wc-optimization-tools','checkout-login-optimizer']],
        'orders' => ['訂單與營運', ['shipping-notification-email','atm-transfer-optimizer','order-receipt','order-report-export','wc-live-insights','order-status-manager','order-list-layout','order-bulk-actions-manager','discord-notifications']],
        'shipping' => ['配送與物流', ['free-shipping-notice','product-free-shipping','product-shipping-restrict','shipping-temperature','payuni-shipping']],
        'payments' => ['金流與發票', ['ecpay-tools','newebpay-tools','payuni-payment','payuni-subscriptions','linepay-payment']],
        'tools' => ['電商進階工具', []],
    ];
}

function wutm_commerce_section(string $key, array $module): string {
    foreach (wutm_commerce_sections() as $section => [, $keys]) {
        if (in_array($key, $keys, true)) return $section;
    }
    return $key === 'woocommerce' || ($module['requires'] ?? '') === 'woocommerce'
        || in_array($module['group'], ['電商工具','電商優化工具','電商第三方金物流'], true) && $key !== 'simple-message-board' ? 'tools' : '';
}

function wutm_module_category(string $key, array $module): string {
    if (wutm_commerce_section($key, $module)) return '電商中心';
    if (preg_match('/media|image|webp|upload|download|thumbnail/', $key)) return '媒體工具';
    if (preg_match('/security|captcha|firewall|audit|login-log|cache|transient|performance/', $key)) return '效能與安全';
    if (preg_match('/translate|ai-connector|tracking|integration/', $key)) return 'AI、語系與外部整合';
    $sections=[
        '網站與外觀'=>['後台介面','前台介面','外觀','網站管理'],
        '內容與 SEO'=>['內容總覽','內容管理','SEO','短代碼注入','代碼注入'],
        '媒體工具'=>['媒體工具'],
        '效能與安全'=>['效能優化','安全性','監控追蹤'],
        'AI、語系與外部整合'=>['AI功能','語系','網站翻譯','第三方整合','郵件工具'],
        '備份、維護與進階工具'=>['備份','備份還原','特殊工具','專業工具','獨立外掛','測試工具','網頁工具'],
    ];
    foreach ($sections as $title=>$groups) {
        if (in_array($module['group'],$groups,true)) return $title;
    }
    return '其他既有功能';
}
