<?php
defined('ABSPATH') || exit;

// No sourceMode default in serialized blocks: old mapId-only blocks must remain managed.
function wutm_google_map_attributes() {
    $schema = [
        'mapId' => ['type'=>'integer', 'default'=>0],
        'sourceMode' => ['type'=>'string', 'enum'=>['direct','managed']],
    ];
    foreach (['address','placeName','embedUrl','title','description','displayAddress','maxWidth','align','directionsLabel'] as $key) {
        $schema[$key] = ['type'=>'string'];
    }
    foreach (['latitude','longitude'] as $key) {
        $schema[$key] = ['type'=>['string','number']];
    }
    foreach (['height'=>360,'mobileHeight'=>280,'borderRadius'=>16] as $key=>$value) {
        $schema[$key] = ['type'=>'integer','default'=>$value];
    }
    foreach (['showInfo','showDirections','lazyLoad'] as $key) {
        $schema[$key] = ['type'=>'boolean','default'=>true];
    }
    return $schema;
}

// Return only a validated embed and/or a query. Never resolve redirects on the server.
function wutm_google_map_location($input) {
    $input = trim($input);
    if ($input === '' || strpbrk($input, '<>\\') !== false) return null;
    if (preg_match('~^(?:[a-z][a-z0-9+.-]*:|//)~i', $input)) {
        if (!preg_match('~^https://(?:www\.|maps\.)?google\.(?:com|com\.tw|co\.jp|co\.uk|com\.hk|com\.au|de|fr)/maps(?:[/?]|$)~i', $input)
            || preg_match('/[\x00-\x20\x7f]/', $input)) return null;
        $parts = parse_url($input);
        if (!$parts || isset($parts['fragment'])) return null;
        $path = rtrim($parts['path'], '/');
        parse_str($parts['query'] ?? '', $params);
        if ($path === '/maps/embed' || $path === '/maps/d/embed') {
            $key = $path === '/maps/embed' ? 'pb' : 'mid';
            if (!is_string($params[$key] ?? null) || !$params[$key]) return null;
            return [esc_url_raw($input), ''];
        }
        if ($path === '/maps' || $path === '/maps/search' || $path === '/maps/dir') {
            $input = $params['q'] ?? $params['query'] ?? $params['destination'] ?? '';
        } elseif (preg_match('~^/maps/(?:place|search)/([^/]+)(?:/.*)?$~', $path, $match)) {
            $input = urldecode($match[1]);
        } elseif (preg_match('~^/maps/@([+-]?[\d.]+,[+-]?[\d.]+)(?:,.*)?$~', $path, $match)) {
            $input = $match[1];
        } else {
            return null;
        }
        if (!is_string($input)) return null;
    }
    if (strpbrk($input, '<>') !== false) return null;
    $query = sanitize_text_field($input);
    if ($query === '' || preg_match('~^(?:[a-z][a-z0-9+.-]*:|//)~i', $query)) return null;
    if (preg_match('/^([+-]?\d+(?:\.\d+)?)\s*,\s*([+-]?\d+(?:\.\d+)?)$/D', $query, $pair)) {
        if (abs((float)$pair[1]) > 90 || abs((float)$pair[2]) > 180) return null;
        $query = $pair[1].','.$pair[2];
    }
    return ['', $query];
}

function wutm_google_map_direct($a) {
    foreach ($a as $value) {
        if (!is_scalar($value) && $value !== null) return '';
    }
    $lat = trim((string)($a['latitude'] ?? ''));
    $lng = trim((string)($a['longitude'] ?? ''));
    $url = trim($a['embedUrl'] ?? '');
    $input = trim($a['address'] ?? '') ?: trim($a['placeName'] ?? '');
    if ($lat !== '' || $lng !== '') {
        if (!preg_match('/^[+-]?\d+(?:\.\d+)?$/D', $lat) || !preg_match('/^[+-]?\d+(?:\.\d+)?$/D', $lng)) return '';
        $input = $lat.','.$lng;
    }
    if ($url !== '' && !preg_match('~^https://~i', $url)) return '';
    $location = wutm_google_map_location($url ?: $input);
    if (!$location) return '';
    [$embed, $query] = $location;
    if ($embed && $url && $input !== '') {
        $fallback = wutm_google_map_location($input);
        if (!$fallback) return '';
        $query = $fallback[1];
    }
    $text = static fn($key) => sanitize_text_field($a[$key] ?? '');
    $title = $text('title') ?: ($text('placeName') ?: ($query ?: 'Google Maps'));
    $address = $text('displayAddress') ?: $query;
    $info = $a['showInfo'] ?? true;
    $directions = ($a['showDirections'] ?? true) && $query !== '';
    $max = $text('maxWidth');
    $data = [
        '_wm_address'=>$query, '_wm_embed_url'=>$embed,
        '_wm_height'=>$a['height'] ?? 360, '_wm_mobile_height'=>$a['mobileHeight'] ?? 280,
        '_wm_alignment'=>$text('align') ?: 'center', '_wm_radius'=>$a['borderRadius'] ?? 16,
        '_wm_max_width'=>ctype_digit($max) ? $max.'px' : ($max ?: '100%'),
        '_wm_loading'=>($a['lazyLoad'] ?? true) ? 'lazy' : 'eager',
        '_wm_show_info'=>($info || $directions) ? '1' : '0', '_wm_info_label'=>'',
        '_wm_info_title'=>$info ? $title : '',
        '_wm_info_address'=>$info ? trim(($address === $title ? '' : $address)."\n".$text('description')) : '',
        '_wm_button_text'=>$directions ? ($text('directionsLabel') ?: 'Google Maps 導航') : '',
    ];
    return wutm_google_map_output($data, $title, [], true);
}

function wutm_google_map_direct_shortcode($atts) {
    $args = [];
    $aliases = ['latitude'=>'lat','longitude'=>'lng','show_info'=>'info'];
    foreach (wutm_google_map_attributes() as $name=>$schema) {
        $key = strtolower(preg_replace('/[A-Z]/', '_$0', $name));
        $alias = $aliases[$key] ?? $key;
        $value = $atts[$alias] ?? $atts[$key] ?? $atts[strtolower($name)] ?? null;
        if ($value === null || !is_scalar($value)) continue;
        $args[$name] = $schema['type'] === 'boolean' ? filter_var($value, FILTER_VALIDATE_BOOLEAN) : $value;
    }
    return wutm_google_map_direct($args);
}
