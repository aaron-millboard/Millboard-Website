<?php

namespace Granola\Components\ArchitectResources;

function filter_args(array $args): ?array
{
    $args = array_merge([
        'eyebrow' => null,
        'heading' => null,
        'intro' => null,
        'links' => [],
        'samples_eyebrow' => null,
        'samples_heading' => null,
        'samples_body' => null,
        'samples_link' => [],
        'classes' => [],
    ], $args);

    $args['links'] = array_values(array_filter((array) $args['links'], fn($row) => !empty($row['link']['url'])));

    if (empty($args['links']) && empty($args['samples_heading'])) {
        return null;
    }

    $args['classes'] = array_merge(['architect-resources', 'arch', 'wp-block'], $args['classes']);

    return $args;
}
