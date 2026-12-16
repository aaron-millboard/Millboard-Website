<?php

namespace Granola\Components\ArchitectHero;

\add_filter('granola/component/architect-hero', __NAMESPACE__ . '\\filter_args');

// The hero carries the page's h1, so site-main must not add its default page header.
\add_filter('granola/components/site-main/header_blocks', fn(array $blocks): array => array_merge($blocks, ['acf/architect-hero']));
