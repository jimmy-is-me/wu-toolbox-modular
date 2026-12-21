<?php
defined('ABSPATH') || exit;

function wutm_commerce_invoice_available(): bool {
    return wutm_commerce_enabled('invoice',false) && wutm_is_enabled('wc-optimization-tools') && (bool)get_option('wu_woo_enable_einvoice');
}
function wutm_commerce_invoice_fields(): array {
    return [
        'einvoice_type'=>['發票類型',['personal'=>'個人','company'=>'公司','donate'=>'捐贈']],
        'einvoice_carrier_type'=>['載具類型',['paper'=>'紙本發票','mobile'=>'手機載具']],
        'einvoice_mobile_carrier'=>['手機載具',[]],'einvoice_tax_id'=>['統一編號',[]],
        'einvoice_company_name'=>['公司名稱',[]],'einvoice_donate_code'=>['捐贈碼',[]],
    ];
}

function wutm_commerce_validate_invoice(array $data): ?array {
    $values = [];
    foreach (wutm_commerce_invoice_fields() as $key=>[$label]) {
        $values[$key]=sanitize_text_field($data[$key]??'');
    }
    $type=$values['einvoice_type'];
    $result=['einvoice_type'=>$type];
    if ($type==='personal') {
        $carrier=$values['einvoice_carrier_type'];
        if (!in_array($carrier,['mobile','paper'],true)) return null;
        $result['einvoice_carrier_type']=$carrier;
        if ($carrier==='paper') return $result;
        $mobile=strtoupper($values['einvoice_mobile_carrier']);
        return preg_match('~^/[A-Z0-9.+-]{7}$~D',$mobile)?$result+['einvoice_mobile_carrier'=>$mobile]:null;
    }
    if ($type==='company') {
        $name=$values['einvoice_company_name'];
        return preg_match('/^[0-9]{8}$/D',$values['einvoice_tax_id']) && $name!=='' && strlen($name)<=240
            ?$result+array_intersect_key($values,array_flip(['einvoice_tax_id','einvoice_company_name'])):null;
    }
    return $type==='donate' && preg_match('/^[0-9]{3,7}$/D',$values['einvoice_donate_code'])?$result+['einvoice_donate_code'=>$values['einvoice_donate_code']]:null;
}

add_action('woocommerce_account_wce-invoice_endpoint', static function (): void {
    if (!is_user_logged_in() || !wutm_commerce_invoice_available()) return;
    $values=(array)get_user_meta(get_current_user_id(),'_wutm_wce_invoice',true);
    echo '<section class="wce-card"><h2>常用發票</h2><p>結帳時可調整本單資訊。只有勾選儲存時才會修改常用偏好。</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
    wp_nonce_field('wce_invoice');
    echo '<input type="hidden" name="action" value="wce_invoice">';
    foreach (wutm_commerce_invoice_fields() as $key=>[$label,$options]) {
        woocommerce_form_field($key,['type'=>$options?'select':'text','label'=>$label,'options'=>$options],$values[$key]??'');
    }
    echo '<button class="button" type="submit">儲存偏好</button> <button class="button" type="submit" name="clear" value="1">清空偏好</button></form></section>';
});

add_action('admin_post_wce_invoice', static function (): void {
    if (!is_user_logged_in() || !wutm_commerce_invoice_available()) wp_die('權限不足','',['response'=>403]);
    check_admin_referer('wce_invoice');
    $id=get_current_user_id();
    if (isset($_POST['clear'])) {
        delete_user_meta($id,'_wutm_wce_invoice');
    } elseif ($values=wutm_commerce_validate_invoice(wp_unslash($_POST))) {
        update_user_meta($id,'_wutm_wce_invoice',wp_slash($values));
    }
    wp_safe_redirect(add_query_arg('wce_result',isset($_POST['clear'])?'cleared':(!empty($values)?'saved':'invalid'),wutm_commerce_account_link('wce-invoice')));
    exit;
});

add_action('woocommerce_account_wce-invoice_endpoint', static function (): void {
    $state=sanitize_key(wp_unslash($_GET['wce_result']??''));
    $messages=['cleared'=>'已清空常用發票。','saved'=>'已儲存常用發票。','invalid'=>'請檢查發票類型及對應欄位格式。'];
    if (is_user_logged_in() && wutm_commerce_invoice_available() && isset($messages[$state])) printf('<p role="status">%s</p>',esc_html($messages[$state]));
}, 2);

add_filter('woocommerce_checkout_get_value', static function ($value,$key) {
    if ($value!==null || isset($_POST[$key]) || !is_user_logged_in() || !wutm_commerce_invoice_available() || !isset(wutm_commerce_invoice_fields()[$key]) || wutm_commerce_page_mode('checkout')!=='classic') return $value;
    $defaults=(array)get_user_meta(get_current_user_id(),'_wutm_wce_invoice',true);
    return $defaults[$key]??$value;
}, 20, 2);

add_action('woocommerce_after_order_notes', static function (): void {
    if (!is_user_logged_in() || !wutm_commerce_invoice_available() || wutm_commerce_page_mode('checkout')!=='classic') return;
    wp_nonce_field('wce_invoice_checkout','wce_invoice_nonce',false);
    echo '<p><label><input type="checkbox" name="wce_save_invoice" value="1"> 儲存為常用發票</label></p>';
}, 30);

add_action('woocommerce_checkout_order_created', static function ($order): void {
    $id=get_current_user_id();
    if (!$id || (int)$order->get_customer_id()!==$id || !wutm_commerce_invoice_available()
        || empty($_POST['wce_save_invoice']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['wce_invoice_nonce']??'')), 'wce_invoice_checkout')) return;
    $snapshot=[];
    foreach (wutm_commerce_invoice_fields() as $key=>$_) $snapshot[$key]=$order->get_meta('_'.$key);
    if ($values=wutm_commerce_validate_invoice($snapshot)) update_user_meta($id,'_wutm_wce_invoice',wp_slash($values));
});

function wutm_commerce_favorites(int $user): array {
    return array_values(array_filter(array_unique(array_map('absint',(array)get_user_meta($user,'_wutm_wce_favorites',true)))));
}

function wutm_commerce_favorite_form(int $id, bool $selected, bool $account = false): void {
    if (!is_user_logged_in()) {
        printf('<a class="wce-favorite" href="%s">登入後收藏</a>',esc_url(wc_get_page_permalink('myaccount')));
        return;
    }
    printf('<form class="wce-favorite" method="post" action="%s"><input type="hidden" name="action" value="wce_favorite"><input type="hidden" name="product" value="%d"><input type="hidden" name="intent" value="%s"><input type="hidden" name="account" value="%d">',
        esc_url(admin_url('admin-post.php')),$id,$selected?'remove':'add',$account?1:0);
    wp_nonce_field('wce_favorite_'.$id);
    printf('<button class="button" type="submit">%s</button></form>',$selected?'取消收藏':'加入收藏');
}

add_action('admin_post_wce_favorite', static function (): void {
    if (!is_user_logged_in() || !wutm_commerce_enabled('favorites',false)) wp_die('權限不足','',['response'=>403]);
    $id=absint($_POST['product']??0);
    check_admin_referer('wce_favorite_'.$id);
    $user=get_current_user_id();
    $ids=wutm_commerce_favorites($user);
    $product=wc_get_product($id);
    $intent=sanitize_key(wp_unslash($_POST['intent']??''));
    $result='saved';
    if ($intent==='remove') $ids=array_values(array_diff($ids,[$id]));
    elseif ($intent==='add' && $product && $product->get_status()==='publish' && $product->is_visible() && !post_password_required($product->get_id())) {
        if (!in_array($id,$ids,true) && count($ids)>=200) $result='limit';
        else $ids=array_unique(array_merge([$id],$ids));
    } else $result='unavailable';
    if ($result==='saved') update_user_meta($user,'_wutm_wce_favorites',$ids);
    if (empty($_POST['account']) && $product) {
        $redirect=wp_get_referer() ?: $product->get_permalink();
    } else $redirect=wutm_commerce_account_link('wce-favorites');
    wp_safe_redirect(add_query_arg('wce_favorite_result',$result,$redirect));
    exit;
});

function wutm_commerce_favorite_status(): void {
    $messages=['saved'=>'收藏已更新。','limit'=>'已達 200 項收藏上限。','unavailable'=>'商品目前無法收藏。'];
    $state=sanitize_key(wp_unslash($_GET['wce_favorite_result']??''));
    if (isset($messages[$state])) printf('<p role="status">%s</p>',esc_html($messages[$state]));
}

add_action('woocommerce_after_add_to_cart_form', static function (): void {
    global $product;
    if ($product instanceof WC_Product && wutm_commerce_enabled('favorites',false) && $product->is_visible()) {
        wutm_commerce_favorite_status();
        wutm_commerce_favorite_form($product->get_id(),in_array($product->get_id(),wutm_commerce_favorites(get_current_user_id()),true));
    }
});
add_action('woocommerce_after_shop_loop_item', static function (): void {
    global $product;
    if ($product instanceof WC_Product && wutm_commerce_enabled('favorites',false) && $product->is_visible()) {
        wutm_commerce_favorite_form($product->get_id(),in_array($product->get_id(),wutm_commerce_favorites(get_current_user_id()),true));
    }
}, 20);

add_action('woocommerce_account_wce-favorites_endpoint', static function (): void {
    if (!is_user_logged_in() || !wutm_commerce_enabled('favorites',false)) return;
    $page=max(1,min(20,absint($_GET['wce_page']??1)));
    $ids=wutm_commerce_favorites(get_current_user_id());
    echo '<section class="wce-card"><h2>我的收藏</h2>';
    wutm_commerce_favorite_status();
    if (!$ids) echo '<p>尚未收藏商品。</p>';
    foreach (array_slice($ids,($page-1)*10,10) as $id) {
        $product=wc_get_product($id);
        echo '<div class="wce-order">';
        if ($product && $product->is_visible() && $product->get_status()==='publish' && !post_password_required($id)) {
            printf('<a href="%s">%s</a>',esc_url($product->get_permalink()),esc_html($product->get_name()));
            if ($product->is_in_stock() && $product->is_purchasable()) {
                printf('<a href="%s">%s</a>',esc_url($product->add_to_cart_url()),esc_html($product->add_to_cart_text()));
            } else echo '<span>目前無法購買</span>';
        } else echo '<span>商品已下架或無法查看</span>';
        wutm_commerce_favorite_form($id,true,true);
        echo '</div>';
    }
    $url=wutm_commerce_account_link('wce-favorites');
    if ($page>1) printf('<a class="button" href="%s">上一頁</a> ',esc_url(add_query_arg('wce_page',$page-1,$url)));
    if (count($ids)>$page*10) printf('<a class="button" href="%s">下一頁</a>',esc_url(add_query_arg('wce_page',$page+1,$url)));
    echo '</section>';
});
