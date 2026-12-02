<?php
defined('ABSPATH') || exit;

function wutm_timeline_styles(): array {
    return ['vertical' => '垂直時間軸', 'roadmap' => '里程碑 Roadmap', 'ticks' => '互動刻度'];
}

function wutm_timeline_statuses(): array {
    return ['' => '不顯示', 'shipped' => '已完成', 'active' => '進行中', 'planned' => '規劃中'];
}

function wutm_timeline_groups(): array {
    return (array) get_option('wutm_timeline_groups', []);
}

function wutm_timeline_clean(array $data): array {
    $styles = wutm_timeline_styles();
    $statuses = wutm_timeline_statuses();
    $style = sanitize_key($data['style'] ?? '');
    $items = [];
    foreach (array_slice((array) ($data['items'] ?? []), 0, 100) as $row) {
        if (!is_array($row)) continue;
        $title = sanitize_text_field($row['title'] ?? '');
        if ($title === '') continue;
        $status = sanitize_key($row['status'] ?? '');
        $items[] = [
            'date' => sanitize_text_field($row['date'] ?? ''),
            'title' => $title,
            'body' => sanitize_textarea_field($row['body'] ?? ''),
            'status' => isset($statuses[$status]) ? $status : '',
            'initials' => sanitize_text_field($row['initials'] ?? ''),
        ];
    }
    return [
        'title' => sanitize_text_field($data['title'] ?? ''),
        'style' => isset($styles[$style]) ? $style : 'vertical',
        'items' => $items,
    ];
}

add_shortcode('wu_timeline', function ($atts) {
    $atts = shortcode_atts(['id' => '', 'style' => ''], $atts, 'wu_timeline');
    $group = wutm_timeline_groups()[absint($atts['id'])] ?? null;
    return is_array($group) ? wutm_timeline_render($group, sanitize_key($atts['style'])) : '';
});

function wutm_timeline_render(array $group, string $override = ''): string {
    if (empty($group['items'])) return '';
    $style = isset(wutm_timeline_styles()[$override]) ? $override : $group['style'];
    $base = WUTM_URL . 'modules/timeline/';
    wp_enqueue_style('wutm-timeline', $base . 'timeline.css', [], WUTM_VERSION);
    wp_enqueue_script('wutm-timeline', $base . 'timeline.js', [], WUTM_VERSION, true);

    $id = wp_unique_id('wutm-timeline-');
    $statuses = wutm_timeline_statuses();
    // The first in-progress item marks the current milestone. Otherwise use the last shipped item.
    $current = array_search('active', array_column($group['items'], 'status'), true);
    if ($current === false) {
        $completed = array_keys(array_column($group['items'], 'status'), 'shipped', true);
        $current = $completed ? end($completed) : -1;
    }
    ob_start();
    ?>
    <section class="wutm-timeline" data-style="<?php echo esc_attr($style); ?>" data-current="<?php echo esc_attr($current); ?>" aria-label="<?php echo esc_attr($group['title'] ?: '時間軸'); ?>">
        <?php if ($group['title'] !== '') : ?><h2><?php echo esc_html($group['title']); ?></h2><?php endif; ?>
        <?php if ($style === 'ticks') : ?>
        <div class="wutm-timeline-ticks" role="group" aria-label="選擇時間軸項目" hidden>
            <?php foreach ($group['items'] as $index => $item) : ?>
                <button type="button" aria-label="<?php echo esc_attr(trim($item['date'] . ' ' . $item['title'])); ?>" aria-controls="<?php echo esc_attr($id . $index); ?>" aria-pressed="false"><span></span></button>
            <?php endforeach; ?>
        </div>
        <progress class="wutm-timeline-progress" aria-label="目前預覽項目" max="<?php echo count($group['items']); ?>" value="1" hidden></progress>
        <?php endif; ?>
        <ol class="wutm-timeline-items">
            <?php foreach ($group['items'] as $index => $item) : ?>
                <li id="<?php echo esc_attr($id . $index); ?>"<?php if ($style === 'roadmap' && $index === $current) echo ' aria-current="step"'; ?>>
                    <div class="wutm-timeline-card">
                        <div class="wutm-timeline-meta">
                            <?php if ($item['date'] !== '') : ?><span><?php echo esc_html($item['date']); ?></span><?php endif; ?>
                            <?php if ($item['status'] !== '') : ?><span class="wutm-timeline-status" data-status="<?php echo esc_attr($item['status']); ?>"><?php echo esc_html($statuses[$item['status']]); ?></span><?php endif; ?>
                            <?php if ($item['initials'] !== '') : ?><span class="wutm-timeline-avatar"><?php echo esc_html($item['initials']); ?></span><?php endif; ?>
                        </div>
                        <h3><?php echo esc_html($item['title']); ?></h3>
                        <?php if ($item['body'] !== '') : ?><p><?php echo nl2br(esc_html($item['body'])); ?></p><?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ol>
    </section>
    <?php
    return ob_get_clean();
}

if (is_admin()) require_once __DIR__ . '/admin.php';
