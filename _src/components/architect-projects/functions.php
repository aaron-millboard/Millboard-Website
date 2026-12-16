<?php

namespace Granola\Components\ArchitectProjects;

function filter_args(array $args): ?array
{
    $args = array_merge([
        'eyebrow' => null,
        'heading' => null,
        'link' => [],
        'projects' => [],
        'classes' => [],
    ], $args);

    $args['projects'] = array_values(array_filter((array) $args['projects'], fn($p) => !empty($p['image']) && !empty($p['link']['url'])));

    if (empty($args['projects'])) {
        return null;
    }

    $args['classes'] = array_merge(['architect-projects', 'arch', 'wp-block'], $args['classes']);

    foreach ($args['projects'] as &$project) {
        $project['image']['size'] = 'large';
        $project['image']['sizes'] = '(max-width: 767px) 100vw, 33vw';
        $project['image']['classes'] = ['architect-projects__image'];
        // The project name below names the link, so the photograph stays silent.
        $project['image']['alt'] = '';
    }
    unset($project);

    return $args;
}
