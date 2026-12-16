<?php

namespace Granola\Components\ArchitectMediaSplit;

function filter_args(array $args): ?array
{
    $args = array_merge([
        'image' => null,
        'eyebrow' => null,
        'heading' => null,
        'body' => null,
        'link' => [],
        'classes' => [],
    ], $args);

    if (empty($args['image'])) {
        return null;
    }

    $args['classes'] = array_merge(['architect-media-split', 'arch', 'wp-block'], $args['classes']);

    $args['image']['size'] = 'large';
    $args['image']['sizes'] = '(max-width: 1099px) 100vw, 50vw';
    $args['image']['classes'] = ['architect-media-split__image'];

    return $args;
}
