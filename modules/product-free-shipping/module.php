<?php
defined('ABSPATH') || exit;
if (!class_exists('WooCommerce')) return;

const WUTM_PFS_META = '_wutm_product_free_shipping';
const WUTM_PFS_OPTION = 'wutm_product_free_shipping';
const WUTM_PFS_PAGE = 'wu-product-free-shipping';

function wutm_pfs_defaults(): array {
    return [
        'mode'=>'items', 'include'=>false, 'single'=>true, 'loop'=>true, 'cart'=>true, 'checkout'=>true,
        'label'=>'免運商品', 'bg'=>'#16803C', 'fg'=>'#FFFFFF', 'radius'=>4,
        'free'=>'本次訂購商品享有免運優惠。',
        'mixed'=>'購物車內含免運商品，其餘商品依原配送規則計算運費。',
    ];
}

function wutm_pfs_settings(): array {
    return (array)get_option(WUTM_PFS_OPTION,[]) + wutm_pfs_defaults();
}

function wutm_pfs_product($value) {
    if ($value instanceof WC_Product) return $value;
    return is_numeric($value) && (int)$value>0 ? wc_get_product((int)$value) : false;
}

/** A variable parent reports true only if every active variation qualifies. */
function wutm_is_free_shipping_product($product): bool {
    return wutm_pfs_state($product)==='yes';
}

function wutm_pfs_state($value): string {
    $p=wutm_pfs_product($value);
    if (!$p) return 'no';
    $raw=$p->get_meta(WUTM_PFS_META,true,'edit');
    if ($p->is_type('variation') && !in_array($raw,['yes','no'],true)) {
        $parent=wc_get_product($p->get_parent_id());
        $raw=$parent?$parent->get_meta(WUTM_PFS_META,true,'edit'):'';
    }
    $base=$raw==='yes'?'yes':'no';
    if (!$p->is_type('variable')) return $base;
    $seen=[];
    $ids=$p->get_children();
    if ($ids) update_meta_cache('post',$ids);
    foreach ($ids as $id) {
        if (get_post_status($id)!=='publish') continue;
        $v=get_post_meta($id,WUTM_PFS_META,true);
        $seen[in_array($v,['yes','no'],true)?$v:$base]=true;
        if (count($seen)>1) return 'partial';
    }
    return $seen?key($seen):$base;
}

function wutm_product_free_shipping_badge($product): string {
    $state=wutm_pfs_state($product);
    if ($state==='no') return '';
    $s=wutm_pfs_settings();
    $style='display:inline-block;padding:3px 9px;font-size:13px;line-height:1.5;font-weight:600;background:'.$s['bg'].';color:'.$s['fg'].';border-radius:'.(int)$s['radius'].'px';
    return '<span class="wutm-pfs-badge" style="'.esc_attr($style).'">'.esc_html($state==='partial'?'部分規格免運':$s['label']).'</span>';
}

require_once __DIR__.'/rates.php';
require_once __DIR__.'/display.php';
if (is_admin()) require_once __DIR__.'/admin.php';
