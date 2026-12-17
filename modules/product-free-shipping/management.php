<?php
defined('ABSPATH') || exit;
add_action('admin_post_wutm_pfs_save',static function(){
    if (!wutm_pfs_manage()) wp_die('沒有管理權限。');
    check_admin_referer('wutm_pfs_save');
    $o=wutm_pfs_settings();
    $design=($_POST['tab']??'')==='design';
    $values=array_filter(wp_unslash($_POST),'is_string');
    if ($design) {
        foreach (['bg','fg'] as $key) $o[$key]=sanitize_hex_color($values[$key]??'')?:wutm_pfs_defaults()[$key];
        $o['radius']=min(60,max(0,(int)($values['radius']??4)));
        foreach (['label','free','mixed'] as $key) $o[$key]=sanitize_text_field($values[$key]??'')?:wutm_pfs_defaults()[$key];
    } else {
        $o['mode']=($values['mode']??'')==='order'?'order':'items';
        foreach (['include','single','loop','cart','checkout'] as $key) $o[$key]=isset($values[$key]);
    }
    update_option(WUTM_PFS_OPTION,$o,false);
    wp_safe_redirect(admin_url('admin.php?page='.WUTM_PFS_PAGE.'&saved=1&tab='.($design?'design':'rules')));
    exit;
});

add_action('wp_ajax_wutm_pfs',static function(){
    check_ajax_referer('wutm_pfs','nonce');
    if (!wutm_pfs_manage() || !current_user_can('edit_products')) wp_send_json_error('沒有管理權限。',403);
    $input=array_filter(wp_unslash($_POST),'is_string');
    $op=$input['op']??'list';
    if (in_array($op,['yes','no','inherit'],true)) {
        $ids=array_unique(array_filter(array_map('absint',explode(',',$input['ids']??''))));
        if (!$ids || count($ids)>50) wp_send_json_error('每次請選取 1 至 50 筆。');
        $products=[];
        foreach ($ids as $id) {
            $p=wc_get_product($id);
            if (!$p || !current_user_can('edit_post',$id) || !in_array(get_post_type($id),['product','product_variation'],true)
                || ($op==='inherit' && !$p->is_type('variation'))) wp_send_json_error('有商品無法編輯，請重新整理。');
            $products[]=$p;
        }
        foreach ($products as $p) wutm_pfs_set($p,$op);
        wp_send_json_success(count($products));
    }

    global $wpdb;
    $page=max(1,min(1000000,absint($input['page']??1)));
    $key=WUTM_PFS_META;
    $from=" FROM {$wpdb->posts} p LEFT JOIN {$wpdb->posts} parent ON parent.ID=p.post_parent
        LEFT JOIN {$wpdb->postmeta} flag ON flag.post_id=p.ID AND flag.meta_key='_wutm_product_free_shipping'
        WHERE p.post_type IN ('product','product_variation') AND p.post_status IN ('publish','private','draft','pending','future')";
    if (!current_user_can('edit_others_products')) $from.=$wpdb->prepare(' AND p.post_author=%d',get_current_user_id());
    $count=(int)$wpdb->get_var("SELECT COUNT(DISTINCT p.ID) $from AND flag.meta_value='yes'");
    $scope=$input['scope']??'enabled';
    if ($scope==='exceptions') $from.=" AND p.post_type='product_variation' AND flag.meta_value='no'";
    elseif ($scope!=='search') $from.=" AND flag.meta_value='yes'";
    if (($input['type']??'')==='variation') $from.=" AND p.post_type='product_variation'";
    if (($input['type']??'')==='product') $from.=" AND p.post_type='product'";
    $term=sanitize_text_field($input['q']??'');
    if ($term!=='') {
        $like='%'.$wpdb->esc_like($term).'%';
        $from.=$wpdb->prepare(" AND (p.ID=%d OR p.post_title LIKE %s OR parent.post_title LIKE %s OR
            EXISTS (SELECT 1 FROM {$wpdb->postmeta} sku WHERE sku.post_id=p.ID AND sku.meta_key='_sku' AND sku.meta_value LIKE %s))",
            preg_match('/^[0-9]+$/D',$term)?(int)$term:0,$like,$like,$like);
    }
    $ids=$wpdb->get_col("SELECT DISTINCT p.ID $from ORDER BY p.ID DESC ".$wpdb->prepare('LIMIT 16 OFFSET %d',15*($page-1)));
    $rows=[];
    foreach (array_slice($ids,0,15) as $id) {
        if (!current_user_can('edit_post',$id)) continue;
        $p=wc_get_product($id);
        if (!$p) continue;
        $var=$p->is_type('variation');
        $parent=$var?$p->get_parent_id():$id;
        $state=wutm_pfs_state($p);
        $raw=$p->get_meta($key);
        $rows[]=[
            'id'=>(int)$id,'name'=>get_the_title($parent),'sku'=>$p->get_sku(),
            'variation'=>$var?wc_get_formatted_variation($p,true,true,true):'',
            'category'=>wp_strip_all_tags(wc_get_product_category_list($parent,', ')),
            'price'=>html_entity_decode(wp_strip_all_tags($p->get_price_html()),ENT_QUOTES,'UTF-8'),
            'stock'=>wc_get_product_stock_status_options()[$p->get_stock_status()]??'—',
            'image'=>wp_get_attachment_image_url($p->get_image_id(),'thumbnail')?:wc_placeholder_img_src('thumbnail'),
            'url'=>get_edit_post_link($parent,'raw'),
            'state'=>['yes'=>'免運','no'=>'未免運','partial'=>'部分規格免運'][$state].($var?($raw?' · 個別':' · 繼承'):''),
            'enabled'=>$var?$state==='yes':$raw==='yes','override'=>$var && (bool)$raw,
        ];
    }
    wp_send_json_success(['rows'=>$rows,'more'=>count($ids)>15,'count'=>$count]);
});

function wutm_pfs_page(): void {
    if (!wutm_pfs_manage()) wp_die('沒有管理權限。');
    $tabs=['products'=>'免運商品管理','rules'=>'免運規則','design'=>'外觀與提示文字'];
    $tab=in_array($_GET['tab']??'',array_keys($tabs),true)?$_GET['tab']:'products';
    $o=wutm_pfs_settings();
    wutm_admin_page_open('指定商品免運','依商品或規格減免運費，保留原本的配送方式及取貨流程。');
    echo '<div id="wutm-pfs"><nav class="nav-tab-wrapper">';
    foreach ($tabs as $k=>$label) echo '<a class="nav-tab '.($tab===$k?'nav-tab-active':'').'" href="'.esc_url(admin_url('admin.php?page='.WUTM_PFS_PAGE.'&tab='.$k)).'">'.esc_html($label).'</a>';
    echo '</nav><div class="pfs-panel">';
    if (isset($_GET['saved'])) echo '<p role="status">已儲存設定。</p>';
    if ($tab==='products'): ?>
    <h2>免運清單 <span id="pfs-count"></span></h2>
    <p>搜尋後勾選商品，再按「加入免運清單」。數量只計直接設定的商品與規格。修改主商品保留個別規格的例外。</p>
    <div class="pfs-tools">
        <input type="search" id="pfs-q" placeholder="商品名稱、SKU 或 ID" aria-label="搜尋商品">
        <select id="pfs-scope" aria-label="搜尋範圍"><option value="enabled">免運清單</option><option value="search">全部商品與規格</option><option value="exceptions">不適用免運的規格</option></select>
        <select id="pfs-type" aria-label="商品類別"><option value="">全部類型</option><option value="product">主商品</option><option value="variation">個別規格</option></select>
        <button class="button button-primary" data-do="yes">加入免運清單</button>
        <button class="button" data-do="no">批次取消免運</button>
    </div>
    <p id="pfs-result" role="status"></p>
    <div class="pfs-scroll"><table class="widefat striped"><thead><tr><th><input type="checkbox" id="pfs-all" aria-label="選取本頁"></th><th>商品名稱 / SKU</th><th>商品規格</th><th>商品分類</th><th>價格</th><th>庫存</th><th>免運狀態</th><th>操作</th></tr></thead><tbody></tbody></table></div>
    <div class="pfs-tools"><button id="pfs-prev" class="button">上一頁</button><span id="pfs-page"></span><button id="pfs-next" class="button">下一頁</button></div>
    <?php else: ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
    <input type="hidden" name="action" value="wutm_pfs_save"><input type="hidden" name="tab" value="<?php echo esc_attr($tab); ?>">
    <?php wp_nonce_field('wutm_pfs_save'); if ($tab==='rules'): ?>
    <h2>免運適用方式</h2>
    <label><input type="radio" name="mode" value="items" <?php checked($o['mode'],'items'); ?>> 僅指定商品免運</label>
    <p>指定商品 1,500 元搭配一般商品 600 元，預設以 600 元判斷 2,000 元免運門檻。各包裹按應收費商品計費。</p>
    <label><input type="radio" name="mode" value="order" <?php checked($o['mode'],'order'); ?>> 包含指定商品即整筆訂單免運</label>
    <p>優先於滿額規則。即使只買 1 件指定商品，也會免除其他包裹的運費。配送限制仍然有效。</p>
    <?php foreach ([
        'include'=>['免運商品金額計入滿額免運門檻','只影響第一種模式。勾選後上述訂單以 2,100 元判斷門檻，不增加計費重量或數量。'],
        'single'=>['商品頁顯示免運標籤','選擇不同規格後，標籤會依該規格更新。'],
        'loop'=>['商品列表顯示免運標籤','只有部分規格免運時會特別標示。'],
        'cart'=>['購物車顯示免運提示','說明本次訂購是否仍有商品需付運費。'],
        'checkout'=>['結帳頁顯示免運提示','讓顧客確認混合購物車的計費方式。'],
    ] as $key=>$row): ?>
    <label><input type="checkbox" name="<?php echo esc_attr($key); ?>" <?php checked($o[$key]); ?>> <?php echo esc_html($row[0]); ?></label><p><?php echo esc_html($row[1]); ?></p>
    <?php endforeach; else: ?>
    <h2>標籤預覽　<span id="pfs-preview"></span></h2>
    <?php foreach (['label'=>'標籤文字','bg'=>'背景顏色','fg'=>'文字顏色','radius'=>'圓角（px）','free'=>'享有免運提示','mixed'=>'混合購物車提示'] as $k=>$label): ?>
    <label class="pfs-field"><?php echo esc_html($label); ?><input name="<?php echo esc_attr($k); ?>" type="<?php echo $k==='radius'?'number':(in_array($k,['bg','fg'],true)?'color':'text'); ?>" <?php if ($k==='radius') echo 'min="0" max="60"'; ?> value="<?php echo esc_attr($o[$k]); ?>" required></label>
    <?php endforeach; ?>
    <button type="button" id="pfs-reset" class="button">恢復預設值</button>
    <?php endif; submit_button('儲存設定'); ?></form>
    <?php endif;
    echo '</div></div>';
    wutm_admin_page_close();
}
