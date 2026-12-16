<?php

namespace Granola\Components\ArchitectHero;

function filter_args(array $args): ?array
{
    $args = array_merge([
        'image' => null,
        'eyebrow' => null,
        'heading' => null,
        'strapline' => null,
        'primary_link' => [],
        'secondary_link' => [],
        'film_label' => null,
        'film' => null,
        'classes' => [],
    ], $args);

    if (empty($args['image']) || empty($args['heading'])) {
        return null;
    }

    $args['classes'] = array_merge(['architect-hero', 'arch', 'arch--dark', 'wp-block'], $args['classes']);

    // The photograph is the first paint, so it is fetched at once and first.
    // The film only downloads when someone asks for it (see scripts/main.js).
    $args['image']['size'] = 'full';
    $args['image']['sizes'] = '100vw';
    $args['image']['loading'] = 'eager';
    $args['image']['attributes'] = ['fetchpriority' => 'high'];
    $args['image']['classes'] = ['architect-hero__image', 'skip-lazy'];

    $args['film_url'] = !empty($args['film']['url']) ? $args['film']['url'] : '';
    $args['film_label'] = $args['film_label'] ?: __('Watch the film', 'granola');
    $args['poster_url'] = \wp_get_attachment_image_url((int) $args['image']['attachment_id'], 'large') ?: '';

    return $args;
}
