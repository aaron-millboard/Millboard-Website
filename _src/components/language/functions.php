<?php

namespace Granola\Components\Language;

/**
 * Language tag each site declares in its page code, keyed by multisite path.
 *
 * The WordPress locale of /en-ie/ and /en-au/ is en_GB on purpose: changing it
 * would move date formats and every plugin translation, so it stays. But core
 * (<html lang>), Yoast og:locale and Yoast schema inLanguage all read that
 * locale, so both sites declared en-GB and HubSpot's crawler filed their pages
 * as UK content. The filters below change what the markup declares, never the
 * locale itself.
 */
const DECLARED = [
    'en-ie' => 'en-IE',
    'en-au' => 'en-AU',
];

/** The tag this site declares, or null to leave the WordPress default alone. */
function declared_tag(): ?string
{
    return DECLARED[trim((string) \get_site()?->path, '/')] ?? null;
}

/**
 * <html lang> and xml:lang, from language_attributes().
 * Filter callbacks are left untyped so a plugin passing something odd can never
 * turn a head filter into a fatal error.
 */
function html_lang($output)
{
    $tag = declared_tag();

    return $tag === null ? $output : preg_replace('/\blang="[^"]*"/', 'lang="' . $tag . '"', $output);
}

/** Yoast og:locale, which uses an underscore (en_IE). */
function og_locale($locale)
{
    $tag = declared_tag();

    return $tag === null ? $locale : str_replace('-', '_', $tag);
}

/** Yoast schema inLanguage. */
function schema_language($language)
{
    return declared_tag() ?? $language;
}
