<?php

namespace Granola\Components\NewsletterSignup;

function filter_args(array $args): ?array
{
    $args = array_merge([
        'image' => null,
        'eyebrow' => null,
        'heading' => null,
        'body' => null,
        'hubspot_form_id' => null,
        'submit_label' => null,
        'classes' => [],
    ], $args);

    // A HubSpot form id is a GUID; anything else would be written into the script.
    if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', (string) $args['hubspot_form_id'])) {
        $args['hubspot_form_id'] = null;
    }

    if (empty($args['hubspot_form_id']) && empty($args['heading'])) {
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
