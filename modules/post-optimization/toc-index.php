<?php
defined('ABSPATH') || exit;

/** Keep byte offsets so block markup and unrelated attributes survive unchanged. */
function wu_toc_index(string $html, array $levels): array {
    $tags = $stack = $reserved = [];
    $ordinal = $pos = $skip = 0;
    $token = '~<!--.*?-->|<(/?)([a-z][\w:-]*)\b(?:[^>"\']++|"[^"]*"|\'[^\']*\')*>~is';
    while (preg_match($token, $html, $match, PREG_OFFSET_CAPTURE, $pos)) {
        [$raw,$start] = $match[0];
        $pos = $start + strlen($raw);
        if (!isset($match[2])) continue;
        $tag = strtolower($match[2][0]);
        if ($match[1][0] === '/') {
            if (!isset($stack[$tag]) || !$stack[$tag]) continue;
            $frame = array_pop($stack[$tag]);
            if ($frame['skip']) --$skip;
            if (isset($frame['item'])) $tags[$frame['item']]['end'] = $start;
            continue;
        }
        $attrs = [];
        preg_match_all('~\s+([^\s"\'=<>/]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+)))?~', $raw, $parts, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);
        foreach ($parts as $part) {
            $key = strtolower($part[1][0]);
            if (isset($attrs[$key])) continue;
            $attrs[$key] = html_entity_decode($part[2][0] ?? $part[3][0] ?? $part[4][0] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($key === 'id') $idSpan = [$start + $part[0][1], strlen($part[0][0])];
        }
        $id = $attrs['id'] ?? '';
        if ($id !== '') $reserved[$id] ??= $start;
        if (in_array($tag, ['script','style','textarea','title','iframe','xmp','noscript'], true)) {
            if (!preg_match('~</'.$tag.'\s*>~i', $html, $close, PREG_OFFSET_CAPTURE, $pos)) break;
            $pos = $close[0][1] + strlen($close[0][0]);
            continue;
        }
        if (in_array($tag, ['area','base','br','col','embed','hr','img','input','link','meta','param','source','track','wbr'], true)) continue;
        $excluded = isset($attrs['data-toc-ignore']) || isset($attrs['hidden']) || ($attrs['aria-hidden'] ?? '') === 'true'
            || in_array($tag, ['aside','nav','header','footer','template','svg','pre','code'], true)
            || preg_match('/(?:^|\s)(?:comments(?:-area)?|sidebar|related(?:-posts|-products)?|wp-block-query|wp-block-comments|ct-related-posts|wu-views)(?:\s|$)/i', ($attrs['class'] ?? '').' '.$id);
        $frame = ['skip'=>$excluded];
        if ($excluded) ++$skip;
        $heading = preg_match('/^h([2-6])$/', $tag, $h);
        if ($heading) ++$ordinal;
        if (!$skip && (($heading && in_array($h[1],$levels,true)) || isset($attrs['data-toc']))) {
            $depth = $attrs['data-toc-depth'] ?? '';
            $frame['item'] = count($tags);
            $tags[] = [
                'start'=>$start, 'inner'=>$pos, 'id'=>$id,
                'span'=>isset($attrs['id']) ? $idSpan : [$pos-1,0],
                'base'=>$heading ? 'wu-heading-'.$ordinal : 'wu-toc-item-'.count($tags),
                'level'=>preg_match('/^[2-6]$/D',$depth) ? (int)$depth : (int)($h[1] ?? 2),
                'label'=>$attrs['data-toc-title'] ?? '',
            ];
        }
        $stack[$tag][] = $frame;
    }

    $items = $path = $counts = [];
    foreach ($tags as $t) {
        if (!isset($t['end'])) continue;
        $label = trim($t['label']) ?: html_entity_decode(wp_strip_all_tags(substr($html,$t['inner'],$t['end']-$t['inner'])), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim(preg_replace('/\s+/u',' ', $label));
        if ($text === '') continue;
        $id = $t['id'];
        if ($id === '' || preg_match('/[\x00-\x20\x7f]/',$id) || $reserved[$id] !== $t['start']) {
            $id = $t['base'];
            for ($i=2; isset($reserved[$id]); ++$i) $id = $t['base'].'-'.$i;
            $reserved[$id] = $t['start'];
            $t['edit'] = $t['span'];
        }
        $level = $t['level'];
        while ($path && end($path) >= $level) array_pop($path);
        $depth = count($path);
        $counts = array_slice($counts,0,$depth+1);
        $counts[$depth] = ($counts[$depth] ?? 0)+1;
        $path[] = $level;
        $items[] = ['text'=>$text,'id'=>$id,'number'=>implode('.',$counts),'level'=>$level,'start'=>$t['start'],'edit'=>$t['edit'] ?? null];
    }
    return $items;
}
