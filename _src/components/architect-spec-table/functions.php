<?php

namespace Granola\Components\ArchitectSpecTable;

function filter_args(array $args): ?array
{
    $args = array_merge([
        'eyebrow' => null,
        'heading' => null,
        'intro' => null,
        'link' => [],
        'columns' => [],
        'rows' => [],
        'note' => null,
        'classes' => [],
        'uid' => \wp_unique_id('architect-spec-'),
    ], $args);

    $args['columns'] = array_values(array_filter(array_map(fn($c) => trim((string) ($c['label'] ?? '')), (array) $args['columns'])));
    $count = count($args['columns']);

    $rows = [];
    foreach ((array) $args['rows'] as $row) {
        $label = trim((string) ($row['label'] ?? ''));
        $cells = array_map('trim', preg_split('/\r\n|\r|\n/', (string) ($row['cells'] ?? '')) ?: []);
        if ($label === '') {
            continue;
        }
        // Pad or trim to the column count, so a short row never shifts the grid.
        $rows[] = ['label' => $label, 'cells' => array_slice(array_pad($cells, $count, ''), 0, $count)];
    }
    $args['rows'] = $rows;

    if (!$count || empty($rows)) {
        return null;
    }

    $args['classes'] = array_merge(['architect-spec-table', 'arch', 'wp-block'], $args['classes']);

    return $args;
}
