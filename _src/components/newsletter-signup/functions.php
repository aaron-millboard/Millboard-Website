<?php

namespace Granola\Components\NewsletterSignup;

function filter_args(array $args): ?array
{
    $args = array_merge([
        'image' => null,
        'eyebrow' => null,
        'heading' => null,
        'body' => null,
        'gravity_form_id' => null,
        'legal' => null,
        'classes' => [],
    ], $args);

    // Same fallback as home-newsletter and email-subscription, so the site has
    // one answer to "which form is the newsletter".
    if (empty($args['gravity_form_id'])) {
        $args['gravity_form_id'] = \get_field('gravity_form_id', 'options') ?: null;
    }

    if (empty($args['gravity_form_id']) && empty($args['heading'])) {
        return null;
    }

    $args['classes'] = array_merge(['newsletter-signup', 'arch', 'wp-block'], $args['classes']);
    $args['heading_id'] = \wp_unique_id('newsletter-signup-heading-');

    if (!empty($args['image'])) {
        $args['image']['size'] = 'large';
        $args['image']['sizes'] = '(max-width: 1099px) 100vw, 45vw';
        $args['image']['classes'] = ['newsletter-signup__image'];
    }

    return $args;
}
