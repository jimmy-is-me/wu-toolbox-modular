<?php
defined('ABSPATH') || define('ABSPATH', __DIR__);
function add_action(...$args) {}
function add_filter(...$args) {}
function sanitize_text_field($input) { return is_scalar($input)?trim(strip_tags((string)$input)):''; }
function sanitize_hex_color($input) { return preg_match('/^#[a-f0-9]{3}(?:[a-f0-9]{3})?$/iD',$input)?$input:''; }
function sanitize_key($input) { return preg_replace('/[^a-z0-9_-]/','',strtolower($input)); }
require dirname(__DIR__).'/modules/commerce-experience/settings.php';
require dirname(__DIR__).'/modules/commerce-experience/services.php';
function wce_check($condition,string $message): void { if (!$condition) throw new RuntimeException($message); }
$defaults=wutm_commerce_sanitize_options([]);
foreach (wutm_commerce_flags() as $flag=>$_) wce_check($defaults[$flag]===false,'Default off: '.$flag);
$s=wutm_commerce_sanitize_options(['cart'=>'1','accent'=>'#abc','border'=>'bad','gap'=>600,'radius'=>-1,'order'=>'Orders,orders,wce-favorites']);
wce_check($s['cart'] && !$s['checkout'] && $s['accent']==='#abc' && $s['border']==='' && $s['gap']===40 && $s['radius']===0,'Independent opt-in, safe styling ranges');
wce_check($s['order']==='orders,wce-favorites','Menu order is normalized and deduplicated');
$preferences=wutm_commerce_validate_invoice(['einvoice_type'=>'personal','einvoice_carrier_type'=>'mobile','einvoice_mobile_carrier'=>'/abcd123','einvoice_tax_id'=>'12345678']);
wce_check($preferences===['einvoice_type'=>'personal','einvoice_carrier_type'=>'mobile','einvoice_mobile_carrier'=>'/ABCD123'],'Only active invoice fields are saved');
wce_check(wutm_commerce_validate_invoice(['einvoice_type'=>'personal','einvoice_carrier_type'=>'paper','einvoice_mobile_carrier'=>'/ABCD123'])===['einvoice_type'=>'personal','einvoice_carrier_type'=>'paper'],'Paper does not preserve carrier');
wce_check(wutm_commerce_validate_invoice(['einvoice_type'=>'company','einvoice_tax_id'=>'12345678','einvoice_company_name'=>'測試公司'])['einvoice_company_name']==='測試公司','Company preferences preserve label');
wce_check(wutm_commerce_validate_invoice(['einvoice_type'=>'donate','einvoice_donate_code'=>'0100'])['einvoice_donate_code']==='0100','Donation preserves leading zero');
wce_check(wutm_commerce_validate_invoice(['einvoice_type'=>'donate','einvoice_donate_code'=>['123']])===null,'Invalid field shape is refused');
echo "Commerce experience passed: independent settings, colors, limits, and invoice preference variants.\n";
