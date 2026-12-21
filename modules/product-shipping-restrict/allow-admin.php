<?php
defined('ABSPATH') || exit;
function wcpsr_manage(): bool {
    return current_user_can('manage_options') && current_user_can('manage_woocommerce')
        && (wutm_toolbox_can_manage() || wutm_module_is_shared('product-shipping-restrict'));
}
function wcpsr_active(): array {
    return array_intersect_key(WC_Product_Shipping_Restrict::get_enabled_shipping_methods(),wcpsr_rules());
}
function wcpsr_status($id,$key): string {
    $parent=get_post_type($id)==='product_variation'?wp_get_post_parent_id($id):0;
    $sources=wcpsr_sources($id,$parent,$key,wcpsr_rules()[$key]);
    $methods=get_post_meta($id,'_wcpsr_allowed_shipping_methods',true);
    if (!$methods && $parent) $methods=get_post_meta($parent,'_wcpsr_allowed_shipping_methods',true);
    $conflict=$methods && !in_array($key,(array)$methods,true);
    return ($sources?implode('、',$sources):'尚未授權').($conflict?' · 原物流限制衝突，請同步調整':'');
}
function wcpsr_grant($id,$key,$yes){
    if ($yes) update_post_meta($id,wcpsr_key($key),'yes');
    else delete_post_meta($id,wcpsr_key($key));
}
function wcpsr_fields($id,$kind){
    if (!wcpsr_manage() || !($methods=wcpsr_active())) return;
    echo '<div class="wcpsr-special" style="clear:both;padding:12px"><strong>特殊物流（需額外授權）</strong><p>以下配送方式預設不開放，勾選後才允許此商品使用。取消直接授權仍保留主商品及分類授權。</p>';
    wp_nonce_field('wcpsr_edit','wcpsr_token_'.$kind,false);
    foreach ($methods as $key=>$m) {
        $name='wcpsr_'.$kind.'['.md5($key).']';
        echo '<label style="display:block;margin:8px 0">'.esc_html($m['zone'].' / '.$m['label']).' ';
        if ($id) {
            echo '<input type="hidden" name="wcpsr_seen_'.esc_attr($kind).'['.esc_attr(md5($key)).']" value="1">';
            echo '<input type="checkbox" name="'.esc_attr($name).'" value="yes" '.checked(get_post_meta($id,wcpsr_key($key),true),'yes',false).'>';
            echo '<small>'.esc_html(wcpsr_status($id,$key)).'</small>';
        } else {
            echo '<select name="'.esc_attr($name).'"><option value="">不變更</option><option value="yes">允許</option><option value="no">取消允許</option></select>';
        }
        echo '</label>';
    }
    echo '</div>';
}
function wcpsr_save_fields($id,$kind){
    $token=$_REQUEST['wcpsr_token_'.$kind]??'';
    if (!is_string($token) || !wp_verify_nonce($token,'wcpsr_edit') || !wcpsr_manage() || !current_user_can('edit_post',$id) || wp_is_post_autosave($id)) return;
    foreach (wcpsr_active() as $key=>$m) {
        $value=$_REQUEST['wcpsr_'.$kind][md5($key)]??(isset($_REQUEST['wcpsr_seen_'.$kind][md5($key)])?'no':'');
        if (in_array($value,['yes','no'],true)) wcpsr_grant($id,$key,$value==='yes');
    }
}
add_action('save_post_product',static function($id){wcpsr_save_fields($id,'main');});
add_action('woocommerce_product_after_variable_attributes',static function($i,$data,$v){wcpsr_fields($v->ID,'v'.$v->ID);},20,3);
add_action('woocommerce_save_product_variation',static function($id){wcpsr_save_fields($id,'v'.$id);},20);
foreach (['quick','bulk'] as $kind) {
    add_action('woocommerce_product_'.$kind.'_edit_end',static function()use($kind){wcpsr_fields(0,$kind);});
    add_action('woocommerce_product_'.$kind.'_edit_save',static function($p)use($kind){wcpsr_save_fields($p->get_id(),$kind);});
}

add_action('admin_enqueue_scripts',static function(){
    if (($_GET['page']??'')!=='wu-product-shipping-restrict' || ($_GET['tab']??'')!=='allow' || !wcpsr_manage()) return;
    wp_enqueue_style('wcpsr-list',plugins_url('allow.css',__FILE__),[],WUTM_VERSION);
    wp_enqueue_script('wcpsr-list',plugins_url('allow.js',__FILE__),[],WUTM_VERSION,true);
    wp_localize_script('wcpsr-list','wcpsrConfig',['nonce'=>wp_create_nonce('wcpsr_list')]);
});

function wcpsr_page(){
    if (!wcpsr_manage()) wp_die('權限不足');
    global $wpdb;
    $methods=WC_Product_Shipping_Restrict::get_enabled_shipping_methods();
    $rules=wcpsr_rules();
    $current=sanitize_text_field(wp_unslash($_GET['method']??''));
    $base=admin_url('admin.php?page=wu-product-shipping-restrict&tab=allow');
    if (isset($_POST['wcpsr_mode'])) {
        check_admin_referer('wcpsr_mode');
        $key=sanitize_text_field(wp_unslash($_POST['method']??''));
        if (!isset($methods[$key])) wp_die('配送方式不存在');
        if ($_POST['wcpsr_mode']==='normal') unset($rules[$key]);
        elseif ($_POST['wcpsr_mode']==='allow') {
            $rules[$key]=['only'=>isset($_POST['only']),'cats'=>array_values(array_filter(wp_parse_id_list($_POST['cats']??[])))];
        } else wp_die('無效的模式');
        update_option('wcpsr_whitelist',$rules,false);
        echo '<div class="notice notice-success"><p>物流模式已儲存。</p></div>';
    }
    echo '<div id="wcpsr-list"><details class="wutm-task-guide" open><summary>第一次設定專屬配送</summary><ol><li>先到 WooCommerce 的運送區域新增並啟用配送方式。若要免運，可將單一費率設為 0。白名單只限制使用資格，不改運費。請留意，白名單生效前其他商品也可能使用新配送方式。</li><li>在下表核對區域和配送方式，按「設定」，選「白名單模式」，再按「儲存物流設定」。</li><li>下方出現「管理商品」後，搜尋品名、SKU 或 ID，勾選商品並按「加入白名單」，立即生效。</li></ol><p>白名單為空時，配送方式立即隱藏。每個包裹內所有實體商品都須獲授權，且仍須符合原物流與溫層限制。</p>';
    echo '<p><strong>停用模組或恢復一般模式，可能讓所有商品重新使用原本的專屬物流。</strong> 恢復一般模式會清除分類與專屬選項，保留直接授權。</p></details>';
    echo '<div class="rail" tabindex="0" role="region" aria-label="物流白名單表格"><table class="widefat striped"><thead><tr><th>運送區域</th><th>配送方式</th><th>使用模式</th><th>直接加入數（不含繼承）</th><th>操作</th></tr></thead><tbody>';
    $counts=$wpdb->get_results($wpdb->prepare("SELECT m.meta_key,COUNT(DISTINCT p.ID) qty FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID=m.post_id WHERE m.meta_key LIKE %s AND m.meta_value='yes' AND p.post_type IN ('product','product_variation') AND p.post_status NOT IN ('trash','auto-draft') GROUP BY m.meta_key",$wpdb->esc_like('_wcpsr_grant_').'%'),OBJECT_K);
    foreach ($methods as $key=>$m) {
        $on=isset($rules[$key]);
        echo '<tr><td>'.esc_html($m['zone']).'</td><td>'.esc_html($m['label']).'<small>'.esc_html($key).'</small></td><td>'.($on?($rules[$key]['only']?'白名單 · 專屬':'白名單'):'一般模式').'</td><td data-count="'.esc_attr($key).'">'.($on?(int)($counts[wcpsr_key($key)]->qty??0).' 項':'不限制').'</td><td><a class="button" href="'.esc_url(add_query_arg('method',$key,$base).'#policy').'">'.($on?'管理商品':'設定').'</a></td></tr>';
    }
    echo '</tbody></table></div>';
    if (!isset($methods[$current])) {echo '</div>';return;}
    $rule=$rules[$current]??null;
    $m=$methods[$current];
    ?>
    <form id="policy" class="wutm-ui-panel" method="post">
    <h2><?php echo esc_html($m['zone'].' / '.$m['label']); ?></h2>
    <?php wp_nonce_field('wcpsr_mode'); ?>
    <input type="hidden" name="method" value="<?php echo esc_attr($current); ?>">
    <div class="wutm-setting-row"><label for="wcpsr-mode">使用模式</label><div class="wutm-setting-fields"><select name="wcpsr_mode" id="wcpsr-mode"><option value="normal">一般模式</option><option value="allow" <?php selected((bool)$rule); ?>>白名單模式</option></select>
    <label><input type="checkbox" name="only" <?php checked(!empty($rule['only'])); ?>> 符合資格時，僅顯示此專屬物流</label>
    <p>不勾選時，顧客仍可選一般配送。勾選後，若只有年菜獲授權，單買一份或多份年菜時只顯示可用的專屬配送。同一包裹混入未授權實體商品時，這項配送就會隱藏。</p>
    <p>專屬物流不可用時，仍保留符合條件的一般物流。同時符合多個專屬物流時全部保留。</p></div></div>
    <details class="wutm-setting-fields"><summary>授權商品分類（已選 <?php echo count($rule['cats']??[]); ?>）</summary>
    <p>直接屬於勾選分類的商品及未來新增商品皆可使用。子分類請另外勾選。</p>
    <?php foreach (get_terms(['taxonomy'=>'product_cat','hide_empty'=>false]) as $term): ?>
    <label><input type="checkbox" name="cats[]" value="<?php echo (int)$term->term_id; ?>" <?php checked(in_array($term->term_id,$rule['cats']??[],true)); ?>> <?php echo esc_html($term->name); ?></label>
    <?php endforeach; ?></details>
    <p>模式及分類需儲存才生效。<?php if (!$rule): ?><strong>請先選擇白名單模式並儲存，才會出現「管理商品」。</strong><?php endif; ?></p>
    <?php submit_button('儲存物流設定'); ?></form>
    <?php if ($rule): ?>
    <section class="wutm-ui-panel" data-method="<?php echo esc_attr($current); ?>">
    <h2>管理商品 · 授權統計 <span id="pfs-count"></span></h2>
    <p>加入與移除立即生效。數量只計直接授權的商品與規格，移除不會刪除商品，也不會取消來自主商品或分類的授權。</p>
    <div class="wutm-section-actions"><input id="pfs-q" type="search" placeholder="商品名稱、SKU 或 ID" aria-label="搜尋商品">
    <select id="pfs-scope" aria-label="範圍"><option value="eligible">所有已授權（含主商品與分類）</option><option value="enabled">直接授權</option><option value="search">全部商品與規格</option></select>
    <select id="pfs-type" aria-label="類型"><option value="">全部類型</option><option value="product">商品</option><option value="variation">個別規格</option></select>
    <button class="button button-primary" data-do="yes">加入白名單</button> <button class="button" data-do="no">移除直接授權</button></div>
    <p id="pfs-result" role="status"></p>
    <div class="rail" tabindex="0" role="region" aria-label="物流白名單表格"><table class="widefat striped"><thead><tr><th><input type="checkbox" id="pfs-all" aria-label="全選本頁"></th><th>商品 / SKU</th><th>規格</th><th>分類</th><th>價格</th><th>庫存</th><th>授權來源與限制</th><th>操作</th></tr></thead><tbody></tbody></table></div>
    <button id="pfs-prev" class="button">上一頁</button> <span id="pfs-page"></span> <button id="pfs-next" class="button">下一頁</button>
    </section>
    <?php endif; echo '</div>';
}

add_action('wp_ajax_wcpsr_list',static function(){
    check_ajax_referer('wcpsr_list','nonce');
    if (!wcpsr_manage() || !current_user_can('edit_products')) wp_send_json_error('沒有管理權限。',403);
    $input=array_filter(wp_unslash($_POST),'is_string');
    $method=$input['method']??'';
    if (!isset(wcpsr_active()[$method])) wp_send_json_error('白名單未啟用，請重新整理。',400);
    $op=$input['op']??'list';
    if (in_array($op,['yes','no'],true)) {
        $ids=array_unique(array_filter(array_map('absint',explode(',',$input['ids']??''))));
        if (!$ids || count($ids)>50) wp_send_json_error('每次請選取 1 至 50 筆。');
        $products=[];
        foreach ($ids as $id) {
            $p=wc_get_product($id);
            if (!$p || !current_user_can('edit_post',$id) || !in_array(get_post_type($id),['product','product_variation'],true)
               ) wp_send_json_error('有商品無法編輯，請重新整理。');
            $products[]=$p;
        }
        foreach ($products as $p) wcpsr_grant($p->get_id(),$method,$op==='yes');
        wp_send_json_success(count($products));
    }

    global $wpdb;
    $page=max(1,min(1000000,absint($input['page']??1)));
    $key=wcpsr_key($method);
    $from=" FROM {$wpdb->posts} p LEFT JOIN {$wpdb->posts} parent ON parent.ID=p.post_parent
        LEFT JOIN {$wpdb->postmeta} flag ON flag.post_id=p.ID AND flag.meta_key='$key'
        WHERE p.post_type IN ('product','product_variation') AND p.post_status IN ('publish','private','draft','pending','future')";
    if (!current_user_can('edit_others_products')) $from.=$wpdb->prepare(' AND p.post_author=%d',get_current_user_id());
    $count=(int)$wpdb->get_var("SELECT COUNT(DISTINCT p.ID) $from AND flag.meta_value='yes'");
    // Count each product or variation once, including inherited grants.
    $cats=implode(',',array_map('absint',wcpsr_rules()[$method]['cats']))?:'0';
    $eligible=" AND (flag.meta_value='yes' OR
        (p.post_type='product_variation' AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} pm
        WHERE pm.post_id=parent.ID AND pm.meta_key='$key' AND pm.meta_value='yes')) OR
        EXISTS (SELECT 1 FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt
        ON tr.term_taxonomy_id=tt.term_taxonomy_id WHERE tt.taxonomy='product_cat'
        AND tt.term_id IN ($cats) AND tr.object_id=IF(p.post_type='product_variation',p.post_parent,p.ID)))";
    $total=(int)$wpdb->get_var("SELECT COUNT(DISTINCT p.ID) $from $eligible");
    $scope=$input['scope']??'enabled';
    if ($scope==='eligible') $from.=$eligible;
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

        $raw=$p->get_meta($key);
        $rows[]=[
            'id'=>(int)$id,'name'=>get_the_title($parent),'sku'=>$p->get_sku(),
            'variation'=>$var?wc_get_formatted_variation($p,true,true,true):'',
            'category'=>wp_strip_all_tags(wc_get_product_category_list($parent,', ')),
            'price'=>html_entity_decode(wp_strip_all_tags($p->get_price_html()),ENT_QUOTES,'UTF-8'),
            'stock'=>wc_get_product_stock_status_options()[$p->get_stock_status()]??'—',
            'image'=>wp_get_attachment_image_url($p->get_image_id(),'thumbnail')?:wc_placeholder_img_src('thumbnail'),
            'url'=>get_edit_post_link($parent,'raw'),
            'state'=>wcpsr_status($id,$method),'enabled'=>$raw==='yes',
        ];
    }
    wp_send_json_success(['rows'=>$rows,'more'=>count($ids)>15,'count'=>$count,'total'=>$total]);
});
