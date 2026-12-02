<?php

namespace Granola\Components\Language;

\add_filter('language_attributes', __NAMESPACE__ . '\\html_lang');
\add_filter('wpseo_og_locale', __NAMESPACE__ . '\\og_locale');
\add_filter('wpseo_schema_piece_language', __NAMESPACE__ . '\\schema_language');
