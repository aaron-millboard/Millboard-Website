<?php

namespace Granola\Components\TaxonomyFilters;

function filter_args(array $args): ?array
{
    // ---------------------------------------
    // Default arguments.
    // ---------------------------------------
    $args = array_merge([
        'classes' => [],
        'current_item_id' => 0,
        'label' => \__('Filter by', 'granola'),
        'show_images' => false,
        'preserve_url' => false,
        'post_type' => null,
    ], $args);

    // ---------------------------------------
    // Bail early - return null for no output.
    // ---------------------------------------
    if (\is_search()) {
        return null;
    }

    // ---------------------------------------
    // Required classes.
    // ---------------------------------------
    $args['classes'] = array_merge([
        'taxonomy-filters',
        'wp-block',
        'alignfull',
    ], $args['classes']);

    // Add taxonomy-specific class if taxonomy is set
    if (!empty($args['taxonomy'])) {
        $args['classes'][] = 'taxonomy-filters--' . $args['taxonomy'];
    }

    $args['items'] = get_taxonomy_items($args);

    // ---------------------------------------
    // Bail early - return null for no output.
    // ---------------------------------------
    if (empty($args['items'])) {
        return null;
    }

    // -------------------------------------------------------------------------
    // Return the filtered args.
    // -------------------------------------------------------------------------
    return $args;
}

function get_taxonomy_items($args): array
{
    $items = [];

    if (!empty($args['object'])) {
        if ($args['object'] instanceof \WP_Term) {
            $args['taxonomy'] = $args['object']->taxonomy;
            $args['current_item_id'] = $args['object']->term_id;
        } elseif ($args['object'] instanceof \WP_Post_Type) {
            // Assume the taxonomy is 'category' by default.
            $args['taxonomy'] = 'category';
        }
    }

    if (empty($args['taxonomy'])) {
        return $items;
    }

    $post_type = !empty($args['post_type']) ? $args['post_type'] : get_post_type();

    // Get post IDs for the current post type to filter terms
    $post_ids = [];
    if (!empty($post_type)) {
        $post_query = new \WP_Query([
            'post_type' => $post_type,
            'posts_per_page' => 1000, // arbitrary large number.
            'fields' => 'ids',
            'post_status' => 'publish',

            // Query optimisation.
            'no_found_rows' => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ]);

        $post_ids = $post_query->posts;
    }

    $term_args = [
        'taxonomy' => $args['taxonomy'],
        'parent' => 0,
        'hide_empty' => true,
    ];

    /*
     * Never offer a product category whose products are all hidden.
     *
     * `hide_empty` does not drop these: "Marketing and POS" and "Sample
     * ordering" hold 284 and 84 products, every one of them carrying
     * exclude-from-catalog. They were listed as filter buttons on customer
     * facing shop pages, naming internal stock.
     *
     * Restricting the lookup to catalog-visible products removes them and
     * keeps doing so as products change, which naming the two slugs would
     * not. Cached, because it is one query per page otherwise.
     */
    if ('product_cat' === $args['taxonomy']) {
        $visible = \get_transient('millboard_visible_product_ids');

        if (!\is_array($visible)) {
            $visible = \get_posts([
                'post_type' => 'product',
                'post_status' => 'publish',
                'numberposts' => -1,
                'fields' => 'ids',
                'tax_query' => [[
                    'taxonomy' => 'product_visibility',
                    'field' => 'name',
                    'terms' => ['exclude-from-catalog'],
                    'operator' => 'NOT IN',
                ]],
            ]);

            \set_transient('millboard_visible_product_ids', $visible, 12 * HOUR_IN_SECONDS);
        }

        $post_ids = empty($post_ids) ? $visible : \array_intersect($post_ids, $visible);

        // Nothing visible at all: fall through to no filters rather than all.
        if (empty($post_ids)) {
            return $items;
        }
    }

    // Filter by post type if we have post IDs
    if (!empty($post_ids)) {
        $term_args['object_ids'] = \array_values($post_ids);
    }

    $terms = \get_terms($term_args);

    if (empty($terms)) {
        return $items;
    }

    // Initialize button classes.
    $button_classes = [
        'g-button',
        'taxonomy-filters__item',
    ];

    // Active term from the query string, single-select, exact match.
    $current_term_slug = '';
    if (!empty($args['preserve_url']) && isset($_GET[$args['taxonomy']]) && is_string($_GET[$args['taxonomy']])) {
        $current_term_slug = \sanitize_title(\wp_unslash($_GET[$args['taxonomy']]));
    }

    foreach ($terms as $key => $item) {
        $items[$key] = [
            'title' => $item->name,
            'classes' => $button_classes,
            'li_classes' => ['taxonomy-filters__item-wrap'],
        ];

        /*
         * Query-string filters render as buttons with no href, and the script
         * swaps the results in place without touching the address bar.
         * Links made every ?<taxonomy>=<slug> page a crawl target, and neither
         * nofollow, noindex nor robots.txt stopped bots following them
         * (crawl budget, Dec 2026). The server still answers the parameter;
         * only the script asks for it now.
         */
        if (!empty($args['preserve_url'])) {
            $items[$key]['term'] = $item->slug;
            $items[$key]['taxonomy'] = $args['taxonomy'];
        } else {
            $items[$key]['url'] = \get_term_link($item->slug, $item->taxonomy);
        }

        // Add image if show_images is enabled and term has an image
        if ($args['show_images']) {
            $term_image = \get_field('image', $item);
            if ($term_image && !empty($term_image['sizes']['thumbnail'])) {
                $items[$key]['image'] = $term_image['sizes']['thumbnail'];
                $items[$key]['image_alt'] = $term_image['alt'] ?? $item->name;
            }
        }

        // Check if current. Pressing the current filter again clears it.
        if ($args['current_item_id'] === $item->term_id || $current_term_slug === $item->slug) {
            $items[$key]['classes'][] = 'taxonomy-filters__item--current';
            $items[$key]['li_classes'][] = 'taxonomy-filters__item-wrap--current';
            $items[$key]['current'] = true;

            if (!empty($args['preserve_url'])) {
                $items[$key]['term'] = '';
            }
        }
    }

    // Add reset link that shows "All" posts.
    $reset_item = get_reset_item($args);
    if (!empty($reset_item)) {
        array_unshift($items, $reset_item);
    }

    return $items;
}

function get_reset_item($args): array
{
    $post_type = !empty($args['post_type']) ? $args['post_type'] : get_post_type();

    if (!empty($args['object'])) {
        if ($args['object'] instanceof \WP_Term || $args['object'] instanceof \WP_Post_Type) {
            $url = \get_post_type_archive_link($post_type);

            if ($args['object'] instanceof \WP_Post_Type) {
                $classes[] = 'taxonomy-filters__item--current';
            }
        }
    }

    $title = \_x('All', 'Category filter clear button text', 'granola');
    $url = strtok(\network_home_url($_SERVER['REQUEST_URI']), '?');
    $classes = [
        'g-button',
        'taxonomy-filters__item',
        'taxonomy-filters__item--all',
    ];

    // Check for active term from query parameter or location.
    $is_filtered_page = isset($_GET[$args['taxonomy']]) || \Granola\Helpers::is_taxonomy();

    // Mark "All" as current if no filter is active
    if (empty($is_filtered_page)) {
        $title = \_x('Displaying all', 'Category filter clear button text', 'granola');
        $classes[] = 'taxonomy-filters__item--current';
    }

    // A button, like the terms, so no ?<taxonomy>= URL reaches the markup.
    if (!empty($args['preserve_url'])) {
        return [
            'title' => $title,
            'term' => '',
            'taxonomy' => $args['taxonomy'],
            'current' => empty($is_filtered_page),
            'classes' => $classes,
            'li_classes' => [
                'taxonomy-filters__item-wrap',
                'taxonomy-filters__item-wrap--all',
            ],
        ];
    }

    return [
        'title' => $title,
        'url' => $url,
        'classes' => $classes,
        'li_classes' => [
            'taxonomy-filters__item-wrap',
            'taxonomy-filters__item-wrap--all',
        ],
    ];
}

/*
 * The visible-product cache has to drop when a product is published, hidden
 * or deleted, or a new product stays out of the filters for up to 12 hours.
 * Mirrors the POS id cache in wc-account-sample-ordering.
 */
\add_action('save_post_product', __NAMESPACE__ . '\\flush_visible_products');
\add_action('deleted_post', __NAMESPACE__ . '\\flush_visible_products');
\add_action('woocommerce_update_product', __NAMESPACE__ . '\\flush_visible_products');

function flush_visible_products(): void
{
    \delete_transient('millboard_visible_product_ids');
}
