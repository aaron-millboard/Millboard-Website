<?php

namespace Granola\Components\ArchitectStats;

function filter_args(array $args): ?array
{
    $args = array_merge([
        'eyebrow' => null,
        'background_image' => null,
        'stats' => [],
        'classes' => [],
    ], $args);

    $args['stats'] = array_values(array_filter((array) $args['stats'], fn($stat) => isset($stat['value']) && $stat['value'] !== ''));

    if (empty($args['stats'])) {
        return null;
    }

    $args['classes'] = array_merge(['architect-stats', 'arch', 'arch--dark', 'wp-block'], $args['classes']);

    foreach ($args['stats'] as &$stat) {
        $stat['value'] = (int) $stat['value'];
        $stat['plain'] = !empty($stat['plain']);
        $stat['display'] = $stat['plain'] ? (string) $stat['value'] : \number_format_i18n($stat['value']);
        $suffix = trim((string) ($stat['suffix'] ?? ''));
        // A word suffix (YR) sits a space away from the figure; a sign (+) does not.
        $stat['suffix'] = preg_match('/^\p{L}/u', $suffix) ? ' ' . $suffix : $suffix;
    }
    unset($stat);

    $count = count($args['stats']);
    $style = '--architect-stats--count: ' . min($count, 4) . '; --architect-stats--count-compact: ' . min($count, 2) . ';';

    if (!empty($args['background_image']['attachment_id'])) {
        $texture = \wp_get_attachment_image_url((int) $args['background_image']['attachment_id'], 'full');

        if ($texture) {
            $style .= ' --architect-stats--texture: url("' . \esc_url_raw($texture) . '");';
        }
    }

    $args['attributes']['style'] = $style;

    return $args;
}
