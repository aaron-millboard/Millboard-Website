<?php

namespace Granola\Components\ArchitectContact;

function filter_args(array $args): ?array
{
    $args = array_merge([
        'image' => null,
        'eyebrow' => null,
        'heading' => null,
        'name' => null,
        'role' => null,
        'intro' => null,
        'phone' => null,
        'email' => null,
        'linkedin' => null,
        'linkedin_label' => null,
        'address' => null,
        'form_heading' => null,
        'hubspot_form_id' => null,
        'submit_label' => null,
        'classes' => [],
    ], $args);

    // Only a real form GUID reaches the embed script.
    $args['hubspot_form_id'] = preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', trim((string) $args['hubspot_form_id']))
        ? strtolower(trim($args['hubspot_form_id']))
        : '';

    if (empty($args['name']) && empty($args['hubspot_form_id'])) {
        return null;
    }

    $args['classes'] = array_merge(['architect-contact', 'arch', 'arch--dark', 'wp-block'], $args['classes']);

    if (!empty($args['image'])) {
        $args['image']['size'] = 'full';
        $args['image']['sizes'] = '100vw';
        $args['image']['classes'] = ['architect-contact__image'];
    }

    // "+44 (0)24 ..." dials as +4424..., so the trunk zero goes before the digits are kept.
    $args['phone_href'] = $args['phone'] ? 'tel:' . preg_replace('/[^0-9+]/', '', str_replace('(0)', '', $args['phone'])) : '';
    $args['linkedin_label'] = $args['linkedin_label'] ?: __('Connect on LinkedIn', 'granola');

    return $args;
}
