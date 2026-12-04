<?php

namespace Theme\WooCommerce;

/**
 * Keeps catalogue-hidden products out of site search and the public Store API.
 *
 * ## The problem this exists to solve
 *
 * WooCommerce applies `exclude-from-search` and `exclude-from-catalog` to its
 * OWN loops: the shop, a product category archive, a product-only search. It
 * does nothing to a query somebody else builds, and this site has two of them
 * that reach the public.
 *
 * **Site search.** `/?s=lapboard` is a `post_type => 'any'` query across the
 * whole site, built in `post-summaries`, plus three more `WP_Query` calls for
 * the result counts and the post-type chips. None of them is a WooCommerce
 * product query, so hidden products were listed with their titles, images and
 * links. On 4 Dec 2026 a logged-out search for "ribbed" returned 10 embargoed
 * 2027 cladding products on en-gb and en-ie, the same products that had just
 * been taken off the category page.
 *
 * **The Store API.** `/wp-json/wc/store/v1/products` filters by visibility
 * only when the request asks it to (`ProductQuery::prepare_objects_query()`
 * reads a `catalog_visibility` parameter and otherwise adds no clause). An
 * unauthenticated GET therefore returned every hidden product with its name,
 * price and photographs: the embargoed ranges on en-gb and en-ie, and the
 * staff-only sample and marketing-POS ordering lines on every locale.
 *
 * `SampleCatalogueImport` already states the intent this restores: those
 * imported lines "must not appear in shop listings, site search or the
 * sitemap".
 *
 * ## Why one hook covers both
 *
 * The Store API runs a plain `WP_Query` (`ProductQuery::get_results()`), so
 * `pre_get_posts` fires for it exactly as it does for the search page. One
 * filter, every caller, present and future.
 *
 * ## The rule
 *
 * The same one WooCommerce uses, no wider: a search drops `exclude-from-search`
 * and a listing drops `exclude-from-catalog`. Measured 4 Dec 2026 across all
 * six locales, every hidden product carries BOTH terms and none carries only
 * one, so the two branches cannot disagree about any product that exists.
 *
 * ## What is deliberately NOT touched
 *
 * - **wp-admin**, so a hidden product is still findable where it is managed.
 * - **Logged-in REST**, so nothing staff-facing can be starved of data by this.
 *   The sample ordering tool reads the catalogue with its own `$wpdb` query
 *   (`sample-ordering/inc/mb-sof-catalogue.php`) and never goes through
 *   `WP_Query`, so it is untouched either way.
 * - **A product's own URL**, which still resolves. Hidden means not listed, not
 *   unreachable, and the 2027 embargo depends on that: the pages exist, carry
 *   noindex and are shared internally before 7 January.
 */
class HiddenProductVisibility
{
    public static function init(): void
    {
        \add_action('pre_get_posts', [__CLASS__, 'exclude_hidden_products']);
    }

    /**
     * Drop hidden products from any public query that can return them.
     *
     * @param \WP_Query $query The query about to run.
     */
    public static function exclude_hidden_products($query): void
    {
        if (!$query instanceof \WP_Query) {
            return;
        }

        // The helper only exists once WooCommerce has loaded, and wp-admin is
        // deliberately left alone.
        if (\is_admin() || !\function_exists('wc_get_product_visibility_term_ids')) {
            return;
        }

        // A main search query carries NO post type at all, and `(array) ''` is
        // `['']`, not `[]`. Filtering first is what makes the empty case read as
        // "every post type", which is what WordPress does with it. Without this
        // the guard reached the secondary queries beside the search results and
        // skipped the one that renders them, so the page counted 0 results and
        // then listed them anyway.
        $post_types = \array_filter((array) $query->get('post_type'));
        $covers_products = empty($post_types)
            || \in_array('product', $post_types, true)
            || \in_array('any', $post_types, true);

        if (!$covers_products) {
            return;
        }

        if ($query->is_search()) {
            // Covers /?s=, the counts and chips beside it, and a search through
            // the Store API, which passes the term as `s` like any other query.
            $exclude = 'exclude-from-search';
        } elseif (\defined('REST_REQUEST') && REST_REQUEST && !\is_user_logged_in()) {
            // An unauthenticated listing request. Signed-in staff are left with
            // the full picture.
            $exclude = 'exclude-from-catalog';
        } else {
            return;
        }

        $term_id = wc_get_product_visibility_term_ids()[$exclude] ?? 0;

        if (!$term_id) {
            return;
        }

        // Same trap: an unset tax_query is '', and `(array) ''` would leave an
        // empty string sitting in the clause list for WP_Query to parse.
        $tax_query = \array_filter((array) $query->get('tax_query'));

        // NOT IN only subtracts objects that carry the term, so a page, a post
        // or an advice article in the same `any` search is unaffected.
        $tax_query[] = [
            'taxonomy' => 'product_visibility',
            'field' => 'term_taxonomy_id',
            'terms' => [$term_id],
            'operator' => 'NOT IN',
        ];

        $query->set('tax_query', $tax_query);
    }
}
