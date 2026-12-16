<?php

namespace Granola\Components\ArchitectApplications;

function filter_args(array $args): ?array
{
    $args = array_merge([
        'eyebrow' => null,
        'heading' => null,
        'intro' => null,
        'tiles' => [],
        'classes' => [],
    ], $args);

    $args['tiles'] = array_values(array_filter((array) $args['tiles'], fn($tile) => !empty($tile['image']) && !empty($tile['link']['url'])));

    if (empty($args['tiles'])) {
        return null;
    }

    $args['classes'] = array_merge(['architect-applications', 'arch', 'wp-block'], $args['classes']);

    foreach ($args['tiles'] as &$tile) {
        $tile['gallery_category'] ??= null;
        $tile['image']['size'] = 'large';
        $tile['image']['sizes'] = '(max-width: 1099px) 50vw, 25vw';
        $tile['image']['classes'] = ['architect-applications__image'];
        // The label below names the link, so the photograph stays silent.
        $tile['image']['alt'] = '';
    }
    unset($tile);

    return $args;
}
