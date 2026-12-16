<?php

namespace Granola\Components\ArchitectFire;

function filter_args(array $args): ?array
{
    $args = array_merge([
        'eyebrow' => null,
        'heading' => null,
        'body' => null,
        'classifications' => [],
        'note' => null,
        'link' => [],
        'classes' => [],
    ], $args);

    $args['classifications'] = array_values(array_filter((array) $args['classifications'], fn($row) => !empty($row['classification'])));

    if (empty($args['classifications'])) {
        return null;
    }

    $args['classes'] = array_merge(['architect-fire', 'arch', 'arch--dark', 'wp-block'], $args['classes']);

    return $args;
}
