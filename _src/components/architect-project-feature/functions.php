<?php

namespace Granola\Components\ArchitectProjectFeature;

function filter_args(array $args): ?array
{
    $args = array_merge([
        'image' => null,
        'heading' => null,
        'label' => null,
        'project_name' => null,
        'link' => [],
        'classes' => [],
    ], $args);

    if (empty($args['image'])) {
        return null;
    }

    $args['classes'] = array_merge(['architect-project-feature', 'arch', 'arch--dark', 'wp-block'], $args['classes']);

    $args['image']['size'] = 'full';
    $args['image']['sizes'] = '100vw';
    $args['image']['classes'] = ['architect-project-feature__image'];

    return $args;
}
