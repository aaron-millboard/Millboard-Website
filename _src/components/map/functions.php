<?php

namespace Granola\Components\Map;

/**
 * Parses the "Appointed market territory" field into ISO country codes.
 *
 * Editors type these by hand, e.g. "NL, BE, LU", so the input is split on anything that
 * is not a letter. That accepts commas, semicolons, slashes and newlines equally, and
 * anything that is not a two-letter code is discarded rather than silently creating a
 * territory that can never match a search.
 *
 * @return array<int, string> Uppercase two-letter codes, de-duplicated.
 */
function parse_market_territory($raw): array
{
    if (!is_string($raw) || trim($raw) === '') {
        return [];
    }

    $codes = [];

    foreach (preg_split('~[^A-Za-z]+~', $raw) as $part) {
        $code = strtoupper(trim($part));

        if (strlen($code) === 2) {
            $codes[] = $code;
        }
    }

    return array_values(array_unique($codes));
}

/**
 * Parses an installer's "Postcode areas" field into UK postcode areas, e.g. "PO, SO, SP".
 *
 * Same hand-typed shape as the market territory above, so anything that is not a letter
 * separates ("N/NW/W" works). An area is one or two letters (S, SP), so anything longer,
 * such as an outward code typed in full, is discarded rather than never matching.
 *
 * @return array<int, string> Uppercase areas, de-duplicated.
 */
function parse_postcode_areas($raw): array
{
    if (!is_string($raw) || trim($raw) === '') {
        return [];
    }

    $areas = array_filter(
        array_map('strtoupper', preg_split('~[^A-Za-z]+~', $raw)),
        static fn(string $area): bool => in_array(strlen($area), [1, 2], true)
    );

    return array_values(array_unique($areas));
}

/**
 * Country names for display, e.g. ["BE","NL","LU"] to "Belgium, Netherlands, Luxembourg".
 *
 * Falls back to the code itself where the name cannot be resolved, so a typo shows as the
 * code rather than disappearing.
 *
 * @param array<int, string> $codes
 * @return array<int, string>
 */
function territory_country_names(array $codes): array
{
    $names = [];

    foreach ($codes as $code) {
        $name = '';

        if (class_exists('\Locale')) {
            $name = (string) \Locale::getDisplayRegion('-' . $code, \get_locale());
        }

        $names[] = ($name !== '' && $name !== $code) ? $name : $code;
    }

    return $names;
}

function get_selected_post_types(array $args): array
{
    $post_types = [];

    if (!empty($args['sources'])) {
        if (is_array($args['sources'])) {
            $post_types = $args['sources'];
        } elseif (is_string($args['sources'])) {
            $post_types = array_map('trim', explode(',', $args['sources']));
        }
    }

    if (empty($post_types) && !empty($args['content_type']) && $args['content_type'] !== 'custom' && $args['content_type'] !== 'multiple') {
        if (is_array($args['content_type'])) {
            $post_types = $args['content_type'];
        } elseif (is_string($args['content_type'])) {
            $post_types = [$args['content_type']];
        }
    }

    return array_values(array_unique(array_filter(array_map('sanitize_key', $post_types))));
}

function filter_args(array $args): ?array
{
    // ---------------------------------------
    // Default arguments.
    // ---------------------------------------
    $args = array_merge([
        'classes' => [],
        'buttons' => [],
        'table_rows' => [],
        'content_type' => 'installer',
        'items' => [],
        'sidebar_heading' => [],
        'subtitle' => '',
    ], $args);

    // ---------------------------------------
    // Required classes.
    // ---------------------------------------
    $args['classes'] = array_merge([
        'map',
        'wp-block',
    ], $args['classes']);

    if ($args['content_type'] !== 'custom' && empty($args['items'])) {
        $args['items'] = get_item_data($args);

        // This used to name the content types, which on the distributor finder
        // now reads "Find Distributors, Experience Centres and Showrooms near
        // me" and dwarfs the controls beside it. The button sits inside the
        // directory it applies to, so a short fixed label is clearer.
        $args['search_geolocate_text'] = \__('Search near me', 'granola');
    }

    $results_count = count($args['items']);

    $args['sidebar_heading'] = [
        // H2: this is the finder's top-level section under the page H1, and the
        // result cards below it are H3. An H3 here skipped a level (H1 -> H3),
        // which Semrush flags as poor heading hierarchy.
        'el' => 'h2',
        'content' => sprintf(
            \_n(
                // translators: the number of map results.
                'Displaying: %1$s result',
                'Displaying: %1$s results',
                $results_count,
                'granola'
            ),
            number_format_i18n($results_count)
        ),
        'classes' => [
            'map__sidebar__heading',
        ],
    ];

    // Generate filters if multiple post types are present
    $args['filters'] = generate_filters($args);
    $args['installer_filters'] = generate_installer_type_filters($args);

    // The installer filter bar leads with the bare count, "138 results".
    if (!empty($args['installer_filters'])) {
        $args['sidebar_heading']['content'] = sprintf(
            // translators: the number of map results.
            \_n('%1$s result', '%1$s results', $results_count, 'granola'),
            number_format_i18n($results_count)
        );
    }

    // Linked from the appointed market distributor note. Resolved per locale so each site
    // links to its own copy of the page.
    if (empty($args['global_distributors_url'])) {
        $global_page = \get_page_by_path('approved-global-distributors');
        $args['global_distributors_url'] = $global_page ? \get_permalink($global_page) : '';
    }

    $args['search_submit'] = [
        'type' => 'submit',
        'content' => \__('Search', 'granola'),
        'classes' => [
            'g-button',
            'g-button--icon',
            'map__search__submit',
        ],
    ];

    // Selectable distance dropdown options. The numbers are what the visitor reads, in the
    // site's unit. Map.js filters in miles, so in kilometres the option value is the miles
    // equivalent while the label stays the round kilometre figure.
    $km = 'km' === distance_unit();
    $args['distances'] = [];

    foreach ([10, 15, 25, 50, 100, 150, 250, 500] as $amount) {
        $args['distances'][] = [
            'value' => $km ? round($amount / 1.609344, 4) : $amount,
            'label' => $km
                // translators: Distance amount in kilometres.
                ? sprintf(\_x('%d km', 'Map distance selector option text', 'granola'), $amount)
                // translators: Distance amount in miles.
                : sprintf(\_x('%d miles', 'Map distance selector option text', 'granola'), $amount),
        ];
    }

    // -------------------------------------------------------------------------
    // Return the filtered args.
    // -------------------------------------------------------------------------
    return $args;
}

/**
 * The unit the finder shows distances in: 'mi' or 'km'.
 *
 * Map.js holds every distance in miles (the sort and the radius filter both work in
 * miles), so this only changes what is printed and which radius options are offered.
 * The German site shows kilometres by default. Any site can be set without a deploy:
 *
 *     wp option update mb_map_distance_unit km --url=<site>
 */
function distance_unit(): string
{
    $unit = \get_option('mb_map_distance_unit');

    if ('km' === $unit || 'mi' === $unit) {
        return $unit;
    }

    return 0 === strpos(\determine_locale(), 'de') ? 'km' : 'mi';
}

/**
 * Words Map.js writes into the page itself, printed as JSON in data-map-i18n so they go
 * through Loco like every other string.
 *
 * @return array<string, string>
 */
function i18n_labels(): array
{
    $km = 'km' === distance_unit();

    return [
        'unit' => $km ? 'km' : 'mi',
        // translators: %s is a distance by road, e.g. "12.5".
        'roadDistance' => $km ? \__('%s km by road', 'granola') : \__('%s miles by road', 'granola'),
        // translators: %s is a straight-line distance, e.g. "12.5".
        'distanceAway' => $km ? \__('%s km away', 'granola') : \__('%s miles away', 'granola'),
        // translators: 1: hours, 2: minutes. A drive time, e.g. "1 hr 5 min".
        'hoursMinutes' => \__('%1$s hr %2$s min', 'granola'),
        // translators: %s is a number of hours.
        'hours' => \__('%s hr', 'granola'),
        // translators: %s is a number of minutes.
        'minutes' => \__('%s min', 'granola'),
        'countOne' => \_n('Displaying: %1$s result', 'Displaying: %1$s results', 1, 'granola'),
        'countOther' => \_n('Displaying: %1$s result', 'Displaying: %1$s results', 2, 'granola'),
        // translators: %s is the number of results hidden behind the button.
        'showMore' => \__('Show %s more', 'granola'),
        'showFewer' => \__('Show fewer results', 'granola'),
        'directions' => \_x('Directions', 'Map listing directions link', 'granola'),
        // "Get " before "Directions" on narrow screens. Other languages word it without one.
        'directionsPrefix' => 0 === strpos(\determine_locale(), 'en') ? 'Get ' : '',
        'moreInfo' => \_x('More info', 'Map listing detail link', 'granola'),
    ];
}

/**
 * Sends a partner record's own page to the page `directory_link` names.
 *
 * Without this the reclassified Experience Centres would each have two public pages: the
 * fuller one under /experience-centres/ that the finder now links to, and this record's own
 * profile saying much the same thing. One canonical page per centre instead.
 *
 * Deliberately narrow: it only fires on a single view of a partner record that actually has
 * the field filled in, and never in the admin or on a preview, so an editor can still see
 * what the record itself renders.
 */
function redirect_to_directory_link(): void
{
    if (\is_admin() || \is_preview() || !\is_singular(['distributor', 'showroom', 'experience_centre'])) {
        return;
    }

    $post = \get_queried_object();

    if (!$post instanceof \WP_Post) {
        return;
    }

    $target = listing_url($post);
    $own = (string) \get_permalink($post);

    // listing_url() falls back to the permalink, so an empty field is a no-op.
    if ($target === '' || \untrailingslashit($target) === \untrailingslashit($own)) {
        return;
    }

    \wp_safe_redirect($target, 301);
    exit;
}

/**
 * Where a listing's "More info" should go.
 *
 * Normally the record's own page. Experience Centres are the exception: each one already
 * has a fuller, already-indexed page under /experience-centres/ with video and photography,
 * so the record carries a `directory_link` pointing at it and the finder sends people there
 * instead. Publishing a near-identical profile alongside it would put two pages per centre
 * on our own domain competing with each other, for the sake of three records.
 *
 * Falls back to the permalink whenever the field is empty or points at something unpublished,
 * so a half-filled record still links somewhere real.
 */
function listing_url(\WP_Post $wp_post): string
{
    $link = \get_field('directory_link', $wp_post->ID);

    // page_link returns a URL string, but is set to return an ID on some installs.
    if (is_numeric($link)) {
        $link = \get_post_status((int) $link) === 'publish' ? \get_permalink((int) $link) : '';
    }

    $link = is_string($link) ? trim($link) : '';

    return $link !== '' ? $link : (string) \get_permalink($wp_post);
}

/**
 * Returns a human-readable "location type" label for a map listing, used for
 * the listing tag / popup badge. Distributors and installers use their taxonomy
 * term (with a sensible default); Experience Centres and Showrooms use a fixed
 * label so customers can tell location types apart at a glance.
 */
function get_type_label(\WP_Post $wp_post, bool $advanced_decking = false, bool $advanced_cladding = false): string
{
    switch ($wp_post->post_type) {
        case 'distributor':
            $terms = \get_the_terms($wp_post->ID, 'distributor_type');
            if (!empty($terms) && !\is_wp_error($terms)) {
                return $terms[0]->name;
            }
            return \_x('Dealer', 'Map listing type label', 'granola');

        case 'installer':
            $terms = \get_the_terms($wp_post->ID, 'installer_type');
            $label = (!empty($terms) && !\is_wp_error($terms)) ? $terms[0]->name : '';

            // The installer_type taxonomy only describes the specialism, and
            // every term is worded "Approved ...", so an advanced installer would
            // otherwise be badged "Approved" on the card and in the map popup.
            //
            // Advanced is a tier per specialism, each with its own toggle, so an
            // installer can be Advanced for decking and Approved for cladding. Only
            // the specialisms they are listed for count: a toggle for work they do
            // not do changes nothing, and "Advanced" is only claimed where it is true.
            $advanced = ['decking' => $advanced_decking, 'cladding' => $advanced_cladding];
            $tiers = [];

            foreach (get_installer_specialisms($wp_post) as $specialism) {
                $tiers[$specialism] = $advanced[$specialism];
            }

            if (!in_array(true, $tiers, true)) {
                return $label;
            }

            if ($label === '') {
                return \_x('Advanced Installer', 'Map listing type label', 'granola');
            }

            // Advanced at everything they do. Promote the tier, keep the specialism:
            // "Approved Decking Installer" -> "Advanced Decking Installer".
            if (!in_array(false, $tiers, true)) {
                return preg_replace('/^Approved\b/i', \_x('Advanced', 'Installer tier', 'granola'), $label, 1);
            }

            // Advanced at one and Approved at the other:
            // "Advanced Decking and Approved Cladding Installer".
            return sprintf(
                /* translators: 1: Advanced or Approved, for decking. 2: Advanced or Approved, for cladding. */
                \_x('%1$s Decking and %2$s Cladding Installer', 'Installer with a different tier for each specialism', 'granola'),
                $tiers['decking'] ? \_x('Advanced', 'Installer tier', 'granola') : \_x('Approved', 'Installer tier', 'granola'),
                $tiers['cladding'] ? \_x('Advanced', 'Installer tier', 'granola') : \_x('Approved', 'Installer tier', 'granola')
            );

        case 'experience_centre':
            return \_x('Experience Centre', 'Map listing type label', 'granola');

        case 'showroom':
            return \_x('Showspace', 'Map listing type label', 'granola');
    }

    return '';
}

/**
 * The kinds of work an installer is approved for: 'decking', 'cladding' or both.
 *
 * Read from the installer_type term, whose slugs name the specialism
 * (approved-decking-installer, approved-cladding-installer,
 * approved-decking-and-cladding-installer), so a term carrying both words means both.
 *
 * An installer with no term counts as decking. The approved programme was decking only
 * until the cladding installers were added in Sep 2026, so an untagged record is a decking
 * installer that nobody tagged, and dropping it whenever a visitor switches on the Decking
 * toggle would hide a real partner.
 */
function get_installer_specialisms(\WP_Post $wp_post): array
{
    $terms = \get_the_terms($wp_post->ID, 'installer_type');
    $specialisms = [];

    if (!empty($terms) && !\is_wp_error($terms)) {
        foreach ($terms as $term) {
            foreach (['decking', 'cladding'] as $specialism) {
                if (str_contains($term->slug, $specialism)) {
                    $specialisms[] = $specialism;
                }
            }
        }
    }

    return $specialisms ? array_values(array_unique($specialisms)) : ['decking'];
}


/**
 * The site whose partner records the finder should read.
 *
 * A /commercial/ subsite holds no distributors of its own, so its finder reads the
 * residential site it sits under (/en-gb/commercial/ reads /en-gb/). Returns 0 on any
 * other site, meaning "use this site". Filterable for the odd exception.
 */
function get_directory_source_blog(): int
{
    $home = rtrim((string) \wp_parse_url(\home_url(), PHP_URL_PATH), '/');
    $source = 0;

    if (str_ends_with($home, '/commercial')) {
        $source = (int) \get_blog_id_from_url(
            (string) \wp_parse_url(\home_url(), PHP_URL_HOST),
            substr($home, 0, -strlen('/commercial')) . '/'
        );
    }

    $source = (int) \apply_filters('granola/map/directory_source_blog', $source);

    return $source !== \get_current_blog_id() ? $source : 0;
}

/**
 * Sends a listing to the commercial copy of its profile. Anything that lands on the source
 * site (the record's own permalink, or an editor's directory link to one of its pages, as
 * the Experience Centres have) becomes the commercial URL of the record. A link to anywhere
 * else is left exactly as the editor set it.
 */
function rewrite_profile_url(string $url, \WP_Post $wp_post, array $rewrite): string
{
    $own = (string) \get_permalink($wp_post);

    if (!str_starts_with($url, $rewrite[0]) || !str_starts_with($own, $rewrite[0])) {
        return $url;
    }

    return $rewrite[1] . substr($own, strlen($rewrite[0]));
}

/**
 * Reads the finder's records from the directory source site (see above), restoring the
 * current site afterwards. Every value a listing needs is resolved inside the switch, so
 * nothing downstream has to know which site the records came from.
 */
function get_item_data($args): array|null
{
    $source = get_directory_source_blog();

    if (!$source) {
        return query_item_data($args);
    }

    // Listings link to the commercial copy of each profile (Theme\Commercial\PartnerProfiles),
    // so a specifier stays inside the commercial header and footer.
    $rewrite = [\trailingslashit(\get_home_url($source)), \trailingslashit(\home_url())];

    \switch_to_blog($source);

    try {
        return query_item_data($args, $rewrite);
    } finally {
        \restore_current_blog();
    }
}

function query_item_data($args, ?array $rewrite = null): array|null
{
    $items = [];

    // Determine which post types to query
    $post_types = get_selected_post_types($args);
    if (empty($post_types)) {
        return $items;
    }

    $post_query = new \WP_Query([
        'post_type' => $post_types,
        'posts_per_page' => 500, //arbitrary large number.
        'status' => 'publish',
        'perm' => 'readable',

        // Query optimisation.
        'no_found_rows' => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    ]);

    foreach ($post_query->posts as $wp_post) {
        $wp_post_id = $wp_post->ID;
        $post_type = $wp_post->post_type;
        $address = \get_field('address', $wp_post_id);
        $lat = \get_field('address_lat', $wp_post_id);
        $lng = \get_field('address_lng', $wp_post_id);
        // The Advanced DECKING flag. The field kept its original name when the admin label
        // became "Advanced Decking Installer", so stored data and every reader still work.
        // The pin, the sort and the Decking accreditation tiles all key on this one.
        $advanced_installer = !empty(\get_field('advanced_installer', $wp_post_id));
        $advanced_cladding_installer = !empty(\get_field('advanced_cladding_installer', $wp_post_id));

        // Experience Centres and Showrooms are display venues by nature, so they
        // always hold a display regardless of the (distributor-only) flag.
        $has_display = !empty(\get_field('has_display', $wp_post_id))
            || in_array($post_type, ['experience_centre', 'showroom'], true);

        $preferred = !empty(\get_field('preferred_stockist', $wp_post_id));
        $holds_stock = !empty(\get_field('holds_stock', $wp_post_id));
        // The week, not a verdict about it. Whether this branch is open right now is
        // decided in the browser (see OpeningStatus.js), because the finder page is
        // served from the full page cache: a verdict rendered here is frozen at
        // whatever the clock said when the cache entry was written, which is how all
        // 187 cards came to read "Closed today" on a Monday.
        $opening_week = \Granola\Components\DistributorOpeningHours\week_payload(
            \get_field('opening_hours', $wp_post_id)
        );

        // Appointed market territory. Non-empty means a search anywhere in these
        // countries shows this distributor on its own and ignores the distance filter, so
        // neighbouring branches are not listed even where they are closer by road.
        $territory = parse_market_territory(\get_field('market_territory', $wp_post_id));

        // The priority band the listing sort uses (see getListingRank in Map.js).
        //
        // Each partner type carries its tier in a different field: preferred_stockist
        // on distributors, advanced_installer on installers. The sort only ever read
        // the distributor one, so an Advanced installer could never outrank an
        // Approved one in the finder no matter how it was flagged. This carries
        // whichever applies, and stays separate from `preferred` so that keeps its
        // distributor-only meaning for anything else reading it.
        $prioritised = $preferred || $advanced_installer;

        $specialisms = $post_type === 'installer' ? get_installer_specialisms($wp_post) : [];

        // The UK postcode areas an (Advanced) installer is listed first for. Keyed on
        // this field rather than the Advanced flag, so whoever holds areas gets the slot.
        $postcode_areas = $post_type === 'installer' ? parse_postcode_areas(\get_field('postcode_areas', $wp_post_id)) : [];

        $items[] = [
            'id' => $wp_post_id,
            'title' => $wp_post->post_title,
            'address' => $address,
            'advanced_installer' => $advanced_installer,
            'specialisms' => $specialisms,
            'phone' => \get_field('phone', $wp_post_id),
            'email' => \get_field('email', $wp_post_id),
            'website' => \get_field('website', $wp_post_id),
            'url' => $rewrite ? rewrite_profile_url(listing_url($wp_post), $wp_post, $rewrite) : listing_url($wp_post),
            'post' => $wp_post,
            'post_type' => $post_type,
            'type_label' => get_type_label($wp_post, $advanced_installer, $advanced_cladding_installer),
            // One key drives the map pin, the key swatch and the card badge icon
            // so all three always agree.
            'marker' => ($post_type === 'installer' && $advanced_installer) ? 'installer-advanced' : $post_type,
            'territory' => $territory,
            'territory_names' => territory_country_names($territory),
            'preferred' => $preferred,
            'has_display' => $has_display,
            'holds_stock' => $holds_stock,
            'display_collections' => \get_field('display_collections', $wp_post_id),
            'display_photo' => \get_field('display_photo', $wp_post_id),
            'opening_week' => $opening_week,
            'attributes' => [
                'class' => 'map__listing',
                'data-map-item-lat' => $lat,
                'data-map-item-lng' => $lng,
                'data-map-item-post-type' => $post_type,
                // Names the listing for the one-off pins in Map.js (LISTING_PINS). The
                // slug and not the post ID, because IDs are per-subsite (Norman Piette is
                // 6718 on en-gb and 9629 on en-ie) while the slug is the same on both.
                'data-map-item-slug' => $wp_post->post_name,
                'data-map-item-preferred' => $preferred ? '1' : null,
                'data-map-item-priority' => $prioritised ? '1' : null,
                'data-map-item-territory' => $territory ? implode(',', $territory) : null,
                'data-map-item-territory-names' => $territory ? implode(', ', territory_country_names($territory)) : null,
                'data-map-item-has-display' => $has_display ? '1' : null,
                // Read by the installer type tiles on the installer map.
                'data-map-item-specialisms' => $specialisms ? implode(' ', $specialisms) : null,
                // Read by findPostcodeAreaOwnerSlug() in Map.js.
                'data-map-item-postcode-areas' => $postcode_areas ? implode(' ', $postcode_areas) : null,
            ],
        ];
    }

    if ($args['content_type'] === 'installer') {
    // Sort everything alphabetically first.
        usort($items, static function (array $left, array $right): int {
            return strcasecmp($left['title'] ?? '', $right['title'] ?? '');
        });

    // Only the single (alphabetically first) advanced installer gets
    // pinned to the top of the list. Any other advanced installers stay
    // in their normal alphabetical position among the rest.
        $first_advanced_installer_index = null;

        foreach ($items as $index => $item) {
            if (!empty($item['advanced_installer'])) {
                $first_advanced_installer_index = $index;
                break;
            }
        }

        if ($first_advanced_installer_index !== null && $first_advanced_installer_index !== 0) {
            $first_advanced_installer = $items[$first_advanced_installer_index];
            unset($items[$first_advanced_installer_index]);
            array_unshift($items, $first_advanced_installer);
            $items = array_values($items);
        }
    }
    return $items;
}

function generate_filters($args): array
{
    $filters = [];

    // Only generate filters if there are multiple post types
    $post_types = get_selected_post_types($args);

    // A single-post-type installer map has no post types to split on, but the
    // two installer tiers are the equivalent categories, so it gets the same
    // filter bar and key as the distributor map (same markup, styles and JS —
    // the values just describe a tier instead of a post type).
    if (is_array($post_types) && $post_types === ['installer']) {
        return generate_installer_tier_filters($args);
    }

    // Check if we have multiple post types
    if (!is_array($post_types) || count($post_types) <= 1) {
        return $filters;
    }

    // Count items by post type
    $counts = [];
    if (!empty($args['items'])) {
        foreach ($args['items'] as $item) {
            $post_type = $item['post_type'] ?? ($item['post']->post_type ?? '');
            if (empty($post_type)) {
                continue;
            }
            if (!isset($counts[$post_type])) {
                $counts[$post_type] = 0;
            }
            $counts[$post_type]++;
        }
    }

    // Create "All" filter button
    $filters[] = [
        'label' => \esc_html__('All', 'granola'),
        'value' => '',
        'count' => count($args['items']),
        'active' => true,
    ];

    // Create filter button for each post type
    foreach ($post_types as $post_type) {
        $post_type_object = \get_post_type_object($post_type);
        if (!empty($post_type_object)) {
            $count = isset($counts[$post_type]) ? $counts[$post_type] : 0;
            $filters[] = [
                'label' => $post_type_object->label,
                'value' => $post_type,
                'count' => $count,
                'active' => false,
            ];
        }
    }

    return $filters;
}

/**
 * URL for a location-type icon.
 *
 * $variant 'marker' is the full map pin (used on the map and for the key
 * swatch); 'badge' is the small white glyph used inside the card's type badge.
 * Types with SVG artwork use it; anything else falls back to the legacy PNG pin.
 */
function marker_icon_url(string $marker, string $variant = 'marker'): string
{
    if ($marker === '') {
        return '';
    }

    // The two installer pins are the accreditation badges and ship as PNG; the three
    // location pins are flat shields and ship as SVG. Keep this in step with
    // SVG_PIN_TYPES in Map.js, which makes the same decision for the fallback path.
    $has_svg = in_array($marker, ['distributor', 'experience_centre', 'showroom', 'installer', 'installer-advanced'], true);
    $extension = $has_svg ? 'svg' : 'png';
    $file = $marker . '-marker.' . $extension;
    $url = \get_template_directory_uri() . '/assets/images/icons/' . $file;

    // Image assets aren't content-hashed like the CSS/JS bundles are, so a
    // recoloured pin would otherwise stay cached in browsers and at the edge.
    // Version by file mtime so new artwork actually shows up.
    $path = \get_template_directory() . '/assets/images/icons/' . $file;

    if (file_exists($path)) {
        $url = \add_query_arg('v', (string) filemtime($path), $url);
    }

    return $url;
}

/**
 * Inline partner mark for a location type (brand guide p.27: 24x24, line-based,
 * borderless). Drawn with currentColor so it takes the colour of whatever it
 * sits in — the card's type badge flips between light and dark fills, and the
 * glyph follows automatically rather than needing light/dark copies.
 */
function marker_icon_svg(string $marker, string $class = ''): string
{
    // Dan's redesigned marks, taken from his icons/inline export so the card badges,
    // the key and the map pins are all drawn from the same set. Solid fills rather than
    // the previous strokes, which is what the new pin artwork uses.
    //
    // NOTE: distributor and experience_centre are the SAME glyph in his export. That is
    // how it was supplied, so it is reproduced faithfully here rather than invented
    // around, but the two location types are indistinguishable in the card badge as a
    // result and it is worth checking whether that was intended.
    $glyphs = [
        'installer' => '<path d="M3 4.6L12 9.1L21 4.6L21 9.2L12 13.7L3 9.2Z" fill="currentColor"/><path d="M3 11.6L12 16.1L21 11.6L21 16.2L12 20.7L3 16.2Z" fill="currentColor"/>',
        'installer-advanced' => '<path d="M3 3.4L12 7.9L21 3.4L21 6.8L12 11.3L3 6.8Z" fill="currentColor"/><path d="M3 8.4L12 12.9L21 8.4L21 11.8L12 16.3L3 11.8Z" fill="currentColor"/><path d="M3 13.4L12 17.9L21 13.4L21 16.8L12 21.3L3 16.8Z" fill="currentColor"/>',
        'distributor' => '<path d="M4.9 5.4H19.1A1.2 1.2 0 0 1 20.2 6.15L21.6 9.4H2.4L3.8 6.15A1.2 1.2 0 0 1 4.9 5.4Z" fill="currentColor"/><path fill-rule="evenodd" d="M5.2 10.9H18.8A1.7 1.7 0 0 1 20.5 12.6V20.2H3.5V12.6A1.7 1.7 0 0 1 5.2 10.9ZM10.2 14.4H13.8A1.3 1.3 0 0 1 15.1 15.7V20.2H8.9V15.7A1.3 1.3 0 0 1 10.2 14.4Z" fill="currentColor"/>',
        'experience_centre' => '<path d="M4.9 5.4H19.1A1.2 1.2 0 0 1 20.2 6.15L21.6 9.4H2.4L3.8 6.15A1.2 1.2 0 0 1 4.9 5.4Z" fill="currentColor"/><path fill-rule="evenodd" d="M5.2 10.9H18.8A1.7 1.7 0 0 1 20.5 12.6V20.2H3.5V12.6A1.7 1.7 0 0 1 5.2 10.9ZM10.2 14.4H13.8A1.3 1.3 0 0 1 15.1 15.7V20.2H8.9V15.7A1.3 1.3 0 0 1 10.2 14.4Z" fill="currentColor"/>',
        'showroom' => '<rect x="3.7" y="4.4" width="16.6" height="11.6" rx="2.2" fill="currentColor"/><path d="M9.4 16.4L7.6 20.6M14.6 16.4L16.4 20.6" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/>',
    ];

    if (empty($glyphs[$marker])) {
        return '';
    }

    return sprintf(
        '<svg class="%s" width="12" height="12" viewBox="0 0 24 24" aria-hidden="true" focusable="false">%s</svg>',
        \esc_attr($class),
        $glyphs[$marker]
    );
}

/**
 * Filter bar + key for the installer map, split by tier rather than post type.
 *
 * Mirrors generate_filters() exactly so the shared markup, styles and filtering
 * script need no special-casing: each entry still has label / value / count /
 * active, plus a 'marker' for the key swatch (both tiers share the installer
 * pin, with the advanced one tinted via its own class).
 */
function generate_installer_tier_filters($args): array
{
    if (empty($args['items'])) {
        return [];
    }

    $advanced = 0;

    foreach ($args['items'] as $item) {
        if (!empty($item['advanced_installer'])) {
            $advanced++;
        }
    }

    $total = count($args['items']);
    $approved = $total - $advanced;

    // Nothing to split on if every installer sits in the same tier.
    if ($advanced === 0 || $approved === 0) {
        return [];
    }

    return [
        [
            'label' => \esc_html__('All', 'granola'),
            'value' => '',
            'count' => $total,
            'active' => true,
            'marker' => '',
        ],
        [
            'label' => \esc_html__('Approved Installer', 'granola'),
            'value' => 'installer-approved',
            'count' => $approved,
            'active' => false,
            'marker' => 'installer',
        ],
        [
            'label' => \esc_html__('Advanced Installer', 'granola'),
            'value' => 'installer-advanced',
            'count' => $advanced,
            'active' => false,
            'marker' => 'installer-advanced',
        ],
    ];
}

/**
 * Tile filters for the installer map, per Aaron's "Installer Filters" designs (24 Sep 2026,
 * v3 is current).
 *
 * Installer type is a pick-one set of four tiles. They overlap on purpose: Decking lists
 * every installer who does decking, including those who also do cladding, and "Cladding &
 * decking" lists only those who do both. The Approved / Advanced accreditation is a
 * decking accreditation, so its tiles only show once a decking type is chosen.
 *
 * Each option also carries the words the summary line under the result count uses, e.g.
 * "Cladding & decking installers · Advanced".
 *
 * Returns [] unless both specialisms are present, in which case the map falls back to the
 * plain tier chips: on a locale where every installer is still decking only, the type
 * tiles would all say the same thing.
 */
function generate_installer_type_filters($args): array
{
    if (empty($args['items']) || get_selected_post_types($args) !== ['installer']) {
        return [];
    }

    $counts = ['all' => count($args['items']), 'both' => 0, 'decking' => 0, 'cladding' => 0];
    $advanced = 0;

    foreach ($args['items'] as $item) {
        $specialisms = $item['specialisms'] ?? [];
        $does_decking = in_array('decking', $specialisms, true);
        $does_cladding = in_array('cladding', $specialisms, true);

        $counts['decking'] += $does_decking ? 1 : 0;
        $counts['cladding'] += $does_cladding ? 1 : 0;
        $counts['both'] += ($does_decking && $does_cladding) ? 1 : 0;
        $advanced += !empty($item['advanced_installer']) ? 1 : 0;
    }

    if ($counts['decking'] === 0 || $counts['cladding'] === 0) {
        return [];
    }

    $types = [
        'all' => [\__('All', 'granola'), \__('All installers', 'granola')],
        'both' => [\__('Cladding & decking', 'granola'), \__('Cladding & decking installers', 'granola')],
        'decking' => [\__('Decking', 'granola'), \__('Decking installers', 'granola')],
        'cladding' => [\__('Cladding', 'granola'), \__('Cladding installers', 'granola')],
    ];

    $filters = ['types' => [], 'tiers' => []];

    foreach ($types as $value => [$label, $summary]) {
        $filters['types'][] = [
            'value' => $value,
            'label' => $label,
            'summary' => $summary,
            'count' => $counts[$value],
        ];
    }

    // Only worth offering when installers sit in both tiers.
    if ($advanced > 0 && $advanced < $counts['all']) {
        $filters['tiers'] = [
            [
                'value' => 'installer-approved',
                'label' => \__('Approved', 'granola'),
                'count' => $counts['all'] - $advanced,
            ],
            [
                'value' => 'installer-advanced',
                'label' => \__('Advanced', 'granola'),
                'count' => $advanced,
            ],
        ];
    }

    return $filters;
}

/**
 * The installer filter panel that the Filter button opens ("Installer Filters v3").
 *
 * Rendered closed and inert, so none of its controls are in the tab order until Map.js
 * opens it. The accreditation group is hidden until a decking type is chosen. The tiles
 * carry their own data attributes rather than data-filter-value, so the pick-one chip
 * handling in Map.js never picks them up.
 */
function render_installer_filters(array $filters, int $results_count): string
{
    if (empty($filters['types'])) {
        return '';
    }

    ob_start();
    ?>
    <div class="map__installer-filters__panel" id="map-installer-filters-panel" data-installer-filters-panel inert>
        <div class="map__installer-filters__panel__inner">
            <div class="map__installer-filters__body">
                <p class="map__installer-filters__hint">
                    <?= \esc_html__('Click to filter the list and map.', 'granola'); ?>
                </p>

                <div class="map__installer-filters__group">
                    <p class="map__installer-filters__label" id="map-installer-type-label">
                        <?= \esc_html__('Installer type', 'granola'); ?>
                    </p>

                    <div class="map__installer-filters__grid" role="group" aria-labelledby="map-installer-type-label">
                        <?php foreach ($filters['types'] as $type) { ?>
                            <?php $is_all = $type['value'] === 'all'; ?>
                            <button
                                type="button"
                                class="map__tile<?= $is_all ? ' map__tile--active' : ''; ?>"
                                data-installer-type="<?= \esc_attr($type['value']); ?>"
                                data-summary="<?= \esc_attr($type['summary']); ?>"
                                aria-pressed="<?= $is_all ? 'true' : 'false'; ?>"
                            >
                                <span class="map__tile__label"><?= \esc_html($type['label']); ?></span>
                                <span class="map__tile__count" data-tile-count><?= \esc_html($type['count']); ?></span>
                            </button>
                        <?php } ?>
                    </div>
                </div>

                <?php if (!empty($filters['tiers'])) { ?>
                    <div class="map__installer-filters__group" data-installer-tiers hidden>
                        <div class="map__installer-filters__label-row">
                            <p class="map__installer-filters__label" id="map-installer-tier-label">
                                <?= \esc_html__('Decking accreditation', 'granola'); ?>
                            </p>
                            <span class="map__installer-filters__optional">
                                <?= \esc_html__('Optional', 'granola'); ?>
                            </span>
                        </div>

                        <div class="map__installer-filters__grid" role="group" aria-labelledby="map-installer-tier-label">
                            <?php foreach ($filters['tiers'] as $tier) { ?>
                                <button
                                    type="button"
                                    class="map__tile"
                                    data-installer-tier="<?= \esc_attr($tier['value']); ?>"
                                    data-summary="<?= \esc_attr($tier['label']); ?>"
                                    aria-pressed="false"
                                >
                                    <span class="map__tile__label"><?= \esc_html($tier['label']); ?></span>
                                    <span class="map__tile__count" data-tile-count><?= \esc_html($tier['count']); ?></span>
                                </button>
                            <?php } ?>
                        </div>
                    </div>
                <?php } ?>

                <?php /* translators: %s: the number of installers the filters leave. */ ?>
                <button
                    type="button"
                    class="map__installer-filters__show"
                    data-installer-filters-toggle
                    data-template-one="<?= \esc_attr__('Show %s result', 'granola'); ?>"
                    data-template-other="<?= \esc_attr__('Show %s results', 'granola'); ?>"
                >
                    <?= \esc_html(sprintf(
                        \_n('Show %s result', 'Show %s results', $results_count, 'granola'),
                        number_format_i18n($results_count)
                    )); ?>
                </button>
            </div>
        </div>
    </div>
    <?php

    return (string) ob_get_clean();
}

/**
 * Adds the Google API Key to an AJAX object's properties in granola-scripts via localization.
 *
 * @link https://developer.wordpress.org/reference/functions/wp_localize_script/
 *
 * @param array $localizations An array of 'localizations' for granola-scripts.
 * @return array The filtered array of localizations for granola-scripts, with AJAX values conditionally added.
 */
function add_google_api_key_localization($localizations): array
{
    $api_key = \get_field('google_api_key', 'option');

    // Add Google API Key, if set.
    if (!empty($api_key)) {
        $localizations['google_api_key'] = $api_key;
    }

    $localizations['road_distances_endpoint'] = \rest_url('millboard/v1/road-distances');

    return $localizations;
}

/**
 * Registers the road-distances REST endpoint used by the map to re-rank
 * listings by driving distance instead of straight-line distance.
 */
function register_road_distances_endpoint(): void
{
    \register_rest_route('millboard/v1', '/road-distances', [
        'methods' => 'POST',
        'callback' => __NAMESPACE__ . '\\handle_road_distances_request',
        'permission_callback' => '__return_true',
    ]);
}

/**
 * Handles a road-distances request: returns the driving distance and duration
 * from one origin to up to 25 destinations, in the order they were sent.
 *
 * Proxies the Google Routes API server-side (browser calls to it are blocked
 * by Google, and this keeps the key out of the page). Each origin-destination
 * pair is cached for 30 days, so radius/filter changes and repeat searches of
 * the same location cost no billable API elements.
 *
 * @param \WP_REST_Request $request The REST request.
 * @return \WP_REST_Response|\WP_Error The distances response, or an error.
 */
function handle_road_distances_request(\WP_REST_Request $request)
{
    $origin = parse_lat_lng($request['origin']);
    $raw_destinations = $request['destinations'];

    if (empty($origin) || !is_array($raw_destinations) || count($raw_destinations) < 1 || count($raw_destinations) > 25) {
        return new \WP_Error('invalid_params', 'Expected an origin and 1-25 destinations.', ['status' => 400]);
    }

    $destinations = [];
    foreach ($raw_destinations as $raw_destination) {
        $destination = parse_lat_lng($raw_destination);
        if (empty($destination)) {
            return new \WP_Error('invalid_params', 'Invalid destination coordinates.', ['status' => 400]);
        }
        $destinations[] = $destination;
    }

    $api_key = get_server_google_api_key();

    if (empty($api_key)) {
        return new \WP_Error('not_configured', 'No Google API key configured.', ['status' => 501]);
    }

    // Origins within ~100m share cache entries; that imprecision is
    // irrelevant to driving distances but lets nearby searches hit the cache.
    $origin_cache_key = round($origin['lat'], 3) . ',' . round($origin['lng'], 3);

    $results = [];
    $uncached = [];

    foreach ($destinations as $index => $destination) {
        $cache_key = 'mb_roaddist_' . md5($origin_cache_key . '|' . $destination['lat'] . ',' . $destination['lng']);
        $cached = \get_transient($cache_key);

        if (is_array($cached)) {
            $results[$index] = $cached;
        } else {
            $results[$index] = ['meters' => null, 'seconds' => null];
            $uncached[$index] = $destination;
        }
    }

    if (!empty($uncached)) {
        $matrix = fetch_google_route_matrix($origin, array_values($uncached), $api_key);

        if (is_array($matrix)) {
            foreach (array_keys($uncached) as $position => $index) {
                if (!isset($matrix[$position])) {
                    continue;
                }

                $results[$index] = $matrix[$position];

                $destination = $uncached[$index];
                $cache_key = 'mb_roaddist_' . md5($origin_cache_key . '|' . $destination['lat'] . ',' . $destination['lng']);
                \set_transient($cache_key, $matrix[$position], 30 * DAY_IN_SECONDS);
            }
        }
    }

    return \rest_ensure_response([
        'distances' => array_values($results),
    ]);
}

/**
 * Validates and normalises a lat/lng pair from request data.
 *
 * @param mixed $value The raw request value.
 * @return ?array ['lat' => float, 'lng' => float] or null if invalid.
 */
function parse_lat_lng($value): ?array
{
    if (!is_array($value) || !isset($value['lat']) || !isset($value['lng'])) {
        return null;
    }

    $lat = filter_var($value['lat'], FILTER_VALIDATE_FLOAT);
    $lng = filter_var($value['lng'], FILTER_VALIDATE_FLOAT);

    if ($lat === false || $lng === false || abs($lat) > 90 || abs($lng) > 180) {
        return null;
    }

    // 5 decimal places (~1m) is plenty and keeps cache keys stable.
    return ['lat' => round($lat, 5), 'lng' => round($lng, 5)];
}

/**
 * Returns the Google API key for server-side requests.
 *
 * The browser key (ACF option) is typically referrer-restricted, which Google
 * rejects for server calls, so a dedicated key can be provided via the
 * MILLBOARD_GOOGLE_SERVER_API_KEY constant (e.g. in wp-config.php).
 *
 * @return string The API key, or an empty string if none is configured.
 */
function get_server_google_api_key(): string
{
    if (defined('MILLBOARD_GOOGLE_SERVER_API_KEY') && MILLBOARD_GOOGLE_SERVER_API_KEY) {
        return (string) MILLBOARD_GOOGLE_SERVER_API_KEY;
    }

    return (string) \get_field('google_api_key', 'option');
}

/**
 * Fetches driving distances from the Google Routes API computeRouteMatrix
 * endpoint (basic routing, no traffic, so it bills at the Essentials rate).
 *
 * @link https://developers.google.com/maps/documentation/routes/compute_route_matrix
 *
 * @param array $origin ['lat' => float, 'lng' => float].
 * @param array $destinations Sequential array of ['lat' => float, 'lng' => float].
 * @param string $api_key The Google API key.
 * @return ?array Sequential array of ['meters' => ?int, 'seconds' => ?int]
 *                aligned with $destinations, or null on failure.
 */
function fetch_google_route_matrix(array $origin, array $destinations, string $api_key): ?array
{
    $to_waypoint = function (array $lat_lng): array {
        return [
            'waypoint' => [
                'location' => [
                    'latLng' => [
                        'latitude' => $lat_lng['lat'],
                        'longitude' => $lat_lng['lng'],
                    ],
                ],
            ],
        ];
    };

    $response = \wp_remote_post('https://routes.googleapis.com/distanceMatrix/v2:computeRouteMatrix', [
        'timeout' => 10,
        'headers' => [
            'Content-Type' => 'application/json',
            'X-Goog-Api-Key' => $api_key,
            'X-Goog-FieldMask' => 'originIndex,destinationIndex,distanceMeters,duration,condition',
        ],
        'body' => \wp_json_encode([
            'origins' => [$to_waypoint($origin)],
            'destinations' => array_map($to_waypoint, $destinations),
            'travelMode' => 'DRIVE',
        ]),
    ]);

    if (\is_wp_error($response) || \wp_remote_retrieve_response_code($response) !== 200) {
        return null;
    }

    $elements = json_decode(\wp_remote_retrieve_body($response), true);

    if (!is_array($elements)) {
        return null;
    }

    $results = array_fill(0, count($destinations), ['meters' => null, 'seconds' => null]);

    foreach ($elements as $element) {
        if (!isset($element['destinationIndex']) || !isset($results[$element['destinationIndex']])) {
            continue;
        }

        if (isset($element['condition']) && $element['condition'] !== 'ROUTE_EXISTS') {
            continue;
        }

        $results[$element['destinationIndex']] = [
            'meters' => isset($element['distanceMeters']) ? (int) $element['distanceMeters'] : null,
            // Durations come back as strings like "1795s".
            'seconds' => isset($element['duration']) ? (int) rtrim($element['duration'], 's') : null,
        ];
    }

    return $results;
}
