<?php
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH', __DIR__);
define('WUTM_URL', '/');
define('WUTM_VERSION', 'fixture');
function add_shortcode($name, $callback) { $GLOBALS['render'] = $callback; }
function is_admin() { return false; }
function get_option($key, $default) { return $GLOBALS['groups']; }
function shortcode_atts($defaults, $atts) { return array_merge($defaults, $atts); }
function absint($value) { return abs((int) $value); }
function wp_enqueue_style(...$args) {}
function wp_enqueue_script(...$args) {}
function wp_unique_id($prefix) { static $id = 0; return $prefix . ++$id . '-'; }
function esc_attr($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function esc_html($value) { return esc_attr($value); }
function sanitize_key($value) { return preg_replace('/[^a-z0-9_-]/', '', strtolower($value)); }
function sanitize_text_field($value) { return trim(strip_tags($value)); }
function sanitize_textarea_field($value) { return sanitize_text_field($value); }

require dirname(__DIR__) . '/modules/timeline/module.php';
$groups = [1 => wutm_timeline_clean([
    'title' => '產品開發歷程',
    'style' => 'roadmap',
    'items' => [
        ['title' => '首次發布', 'date' => '2024', 'status' => 'shipped', 'initials' => 'WU'],
        ['title' => '新增功能', 'date' => '2025', 'status' => 'active', 'body' => '第一行' . "\n" . '第二行'],
        ['title' => '未來計畫', 'date' => '2026', 'status' => 'planned'],
        ['title' => '<b></b>', 'status' => 'invalid'],
    ],
])];
if (count($groups[1]['items']) !== 3 || $render(['id' => 999]) !== '') throw new RuntimeException('Invalid rows or unknown ID');
echo '<!doctype html><html lang="zh-Hant"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><main>';
echo $render(['id' => 1, 'style' => 'vertical']);
echo $render(['id' => 1]);
echo $render(['id' => 1, 'style' => 'ticks']);
echo $render(['id' => 1, 'style' => 'ticks']);
echo '</main></html>';
