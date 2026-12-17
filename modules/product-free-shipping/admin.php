<?php
defined('ABSPATH') || exit;

function wutm_pfs_manage(): bool {
    return current_user_can('manage_woocommerce') && (wutm_toolbox_can_manage() ||
        (current_user_can('manage_options') && wutm_module_is_shared('product-free-shipping')));
}

function wutm_pfs_set($p,string $value): bool {
    if (!$p || !current_user_can('edit_post',$p->get_id()) || !in_array($value,['yes','no','inherit'],true)) return false;
    if ($value==='inherit' || ($value==='no' && !$p->is_type('variation'))) $p->delete_meta_data(WUTM_PFS_META);
    else $p->update_meta_data(WUTM_PFS_META,$value);
    $p->save_meta_data();
    wc_delete_product_transients($p->get_parent_id()?:$p->get_id());
    return true;
}

function wutm_pfs_valid(string $key): bool {
    return wutm_pfs_manage() && isset($_REQUEST[$key]) && is_string($_REQUEST[$key])
        && wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST[$key])),'wutm_pfs_edit');
}

add_action('woocommerce_product_options_shipping',static function(){
    if (!wutm_pfs_manage()) return;
    woocommerce_wp_checkbox(['id'=>WUTM_PFS_META,'label'=>'此商品享有免運',
        'description'=>'勾選後，顧客單獨購買此商品即可免運，不限消費金額。搭配其他商品時，依指定商品免運模組設定計算。']);
    wp_nonce_field('wutm_pfs_edit','wutm_pfs_product_nonce',false);
});
add_action('woocommerce_process_product_meta',static function($id){
    if (wutm_pfs_valid('wutm_pfs_product_nonce')) wutm_pfs_set(wc_get_product($id),($_POST[WUTM_PFS_META]??'')==='yes'?'yes':'no');
},30);
add_action('woocommerce_variation_options_dimensions',static function($i,$data,$variation){
    if (!wutm_pfs_manage()) return;
    $id=(int)$variation->ID;
    woocommerce_wp_select(['id'=>'wutm_pfs_var_'.$id,'name'=>'wutm_pfs_var['.$id.']','label'=>'指定商品免運',
        'value'=>get_post_meta($id,WUTM_PFS_META,true)?:'inherit','wrapper_class'=>'form-row form-row-full',
        'options'=>['inherit'=>'繼承主商品設定','yes'=>'強制免運','no'=>'不適用免運']]);
    wp_nonce_field('wutm_pfs_edit','wutm_pfs_nonce_'.$id,false);
},10,3);
add_action('woocommerce_save_product_variation',static function($id){
    $value=$_POST['wutm_pfs_var'][$id]??null;
    if (is_string($value) && wutm_pfs_valid('wutm_pfs_nonce_'.$id)) wutm_pfs_set(wc_get_product($id),$value);
});

foreach (['quick','bulk'] as $type) {
    add_action('woocommerce_product_'.$type.'_edit_end',static function()use($type){
        if (!wutm_pfs_manage()) return;
        echo '<div class="inline-edit-group"><label><span class="title">指定免運</span>';
        if ($type==='quick') echo '<input name="wutm_pfs_quick" type="checkbox" value="yes"> 此商品享有免運';
        else echo '<select name="wutm_pfs_bulk"><option value="">不變更</option><option value="yes">啟用免運</option><option value="no">取消免運</option></select>';
        echo '</label>';
        wp_nonce_field('wutm_pfs_edit','wutm_pfs_'.$type.'_nonce',false);
        echo '</div>';
    });
    add_action('woocommerce_product_'.$type.'_edit_save',static function($p)use($type){
        if (!wutm_pfs_valid('wutm_pfs_'.$type.'_nonce')) return;
        $value=$_REQUEST['wutm_pfs_'.$type]??($type==='quick'?'no':'');
        if (in_array($value,['yes','no'],true)) wutm_pfs_set($p,$value);
    });
}

add_filter('manage_edit-product_columns',static function($cols){
    if (wutm_pfs_manage()) $cols['wutm_pfs']='免運';
    return $cols;
},21);
add_action('manage_product_posts_custom_column',static function($column,$id){
    if ($column!=='wutm_pfs' || !wutm_pfs_manage()) return;
    $state=wutm_pfs_state($id);
    $color=$state==='no'?'#71717a':'#16803C';
    echo '<span data-pfs-base="'.esc_attr(get_post_meta($id,WUTM_PFS_META,true)).'" style="display:inline-block;border-radius:4px;background:'.esc_attr($color).';color:white;padding:3px 8px">'.esc_html(['yes'=>'免運','partial'=>'部分規格免運','no'=>'—'][$state]).'</span>';
},10,2);
add_action('restrict_manage_posts',static function($type){
    if ($type!=='product' || !wutm_pfs_manage()) return;
    echo '<select name="wutm_pfs_filter" aria-label="免運狀態">';
    foreach ([''=>'全部免運狀態','yes'=>'免運','partial'=>'部分規格免運','no'=>'未免運'] as $key=>$label)
        echo '<option value="'.esc_attr($key).'" '.selected($_GET['wutm_pfs_filter']??'',$key,false).'>'.esc_html($label).'</option>';
    echo '</select>';
});

// Match effective child overrides without loading the complete catalog into PHP.
add_filter('posts_where',static function($where,$query){
    $filter=$_GET['wutm_pfs_filter']??'';
    if (!in_array($filter,['yes','partial','no'],true) || !$query->is_main_query() || $query->get('post_type')!=='product' || !wutm_pfs_manage()) return $where;
    global $wpdb;
    $base="EXISTS(SELECT 1 FROM {$wpdb->postmeta} b WHERE b.post_id={$wpdb->posts}.ID AND b.meta_key='_wutm_product_free_shipping' AND b.meta_value='yes')";
    $children="SELECT 1 FROM {$wpdb->posts} c LEFT JOIN {$wpdb->postmeta} v ON v.post_id=c.ID AND v.meta_key='_wutm_product_free_shipping' WHERE c.post_parent={$wpdb->posts}.ID AND c.post_type='product_variation' AND c.post_status='publish'";
    $match="(v.meta_value='yes' OR (v.meta_value IS NULL AND $base))";
    $eligible="(EXISTS($children AND $match) OR (NOT EXISTS($children) AND $base))";
    $excluded="EXISTS($children AND COALESCE($match,0)=0)";
    return $where.' AND '.['yes'=>"($eligible AND NOT $excluded)",'partial'=>"($eligible AND $excluded)",'no'=>"NOT $eligible"][$filter];
},10,2);

add_action('admin_menu',static function(){
    if (wutm_pfs_manage()) add_submenu_page('wu-toolbox-modular','指定商品免運','指定商品免運','manage_woocommerce',WUTM_PFS_PAGE,'wutm_pfs_page');
});
add_action('admin_enqueue_scripts',static function(){
    if (!wutm_pfs_manage()) return;
    $screen=get_current_screen();
    if ($screen && $screen->id==='edit-product') {
        wp_add_inline_script('inline-edit-post',"(function($){const edit=inlineEditPost.edit;inlineEditPost.edit=function(id){edit.apply(this,arguments);const n=parseInt(typeof id==='object'?this.getId(id):id,10);$('#edit-'+n+' [name=wutm_pfs_quick]').prop('checked',$('#post-'+n+' [data-pfs-base]').attr('data-pfs-base')==='yes');};})(jQuery);");
    }
    if (($_GET['page']??'')!==WUTM_PFS_PAGE) return;
    wp_enqueue_style('wutm-pfs',plugins_url('admin.css',__FILE__),[],WUTM_VERSION);
    wp_enqueue_script('wutm-pfs',plugins_url('admin.js',__FILE__),[],WUTM_VERSION,true);
    wp_localize_script('wutm-pfs','wutmPfs',['nonce'=>wp_create_nonce('wutm_pfs'),'defaults'=>wutm_pfs_defaults()]);
});

require_once __DIR__.'/management.php';
