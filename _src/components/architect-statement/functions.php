<?php

namespace Granola\Components\ArchitectStatement;

function filter_args(array $args): ?array
{
    $args = array_merge([
        'heading' => null,
        'subheading' => null,
        'body' => null,
        'classes' => [],
    ], $args);

    if (empty($args['heading'])) {
        return null;
    }

    $args['classes'] = array_merge(['architect-statement', 'arch', 'wp-block'], $args['classes']);

    return $args;
}
