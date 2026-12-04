<?php

/**
 * Sample ordering -- fitting the mb-sof widget to this site.
 */

namespace Granola\Components\WC_Account_Sample_Ordering;

/**
 * Does the widget have a catalogue to show?
 *
 * Used so the panel can explain an empty catalogue in the account's own voice
 * rather than leaving the widget's bare paragraph. The call is cheap: the
 * result is held in the widget's own 12-hour transient.
 */
function has_catalogue(): bool
{
    if (!\function_exists('mb_sof_get_catalogue')) {
        return false;
    }

    return (bool) \mb_sof_get_catalogue();
}

/**
 * ─────────────────────────────────────────────────────────────────────────────
 * WHY THIS TAB IS EMPTY ON MILLBOARD.COM, AND WHAT WOULD FILL IT
 *
 * The widget decides what belongs in the catalogue by looking for the word
 * "sample" in a product's name, which is how the HubSpot catalogue was
 * written. Nothing on this site matches: 0 of the 65 products in the
 * decking-samples and cladding-samples categories have "sample" in the name.
 *
 * `mb_sof_in_scope` exists to widen that, and taking membership from the
 * product category instead does let all 65 through -- the classifier sorts
 * every one of them correctly into four of the 22 categories. That was built
 * and then taken out again, because what comes through is not samples:
 *
 *   - 45 of the 65 are board PARENTS. Their variations are `full` (the board
 *     itself) plus `small` and `large`, and it is small/large that carry the
 *     real sample SKUs -- AME105A, AME305A and the other 70 AM* variations.
 *     The widget queries parents only, so it cannot see them. WooCommerce
 *     refuses add_to_cart() on a variable parent, which is the only reason a
 *     rep gets an error rather than a full board in the basket.
 *
 *   - the other 20 are Modello Contour and Linear boards, which are simple
 *     products and so DO add to the basket: 3600mm boards, 13kg, £141-£148
 *     each. They sit in decking-samples because Modello has no sample SKU yet,
 *     which the widget's own category list already notes. Offering those as
 *     free samples is the one outcome worse than an empty tab.
 *
 * So the category is not "products that are samples", it is "products that
 * have samples". Sourcing this catalogue needs the widget to query the sample
 * VARIATIONS (the AM* SKUs) rather than parent products, and to pass a
 * variation id to add_to_cart(). That is a change to mb_sof_query_products()
 * and mb_sof_catalogue_by_id() in the package, not something that can be
 * filtered from out here -- there is no hook on the query.
 *
 * Until then the widget's own scoping stands, the tab shows the empty state
 * below, and nothing can be ordered by mistake.
 * ─────────────────────────────────────────────────────────────────────────────
 */

/**
 * Is this request the sample tool posting an order?
 *
 * The widget posts back to its own URL with `mb_sof_action=add` and handles it
 * on template_redirect. Everything below keys off that, so none of it can
 * touch a basket a customer filled from the shop.
 */
function is_tool_submit(): bool
{
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the widget verifies its own nonce before adding anything; this only decides whose basket rules apply.
    return isset($_POST['mb_sof_action']) && 'add' === $_POST['mb_sof_action'];
}

const CART_FLAG = 'millboard_sample_order';

/**
 * Mark every line the tool puts in the basket.
 *
 * Also keeps them as their own cart line: WooCommerce hashes this data into
 * the line key, so a free staff sample never merges with the same variation a
 * customer added at its real price.
 */
\add_filter('woocommerce_add_cart_item_data', function (array $data): array {
    if (is_tool_submit()) {
        $data[CART_FLAG] = true;
    }

    return $data;
}, 10, 1);

/**
 * Samples go out free. POS does not.
 *
 * The 100mm samples are already £0 and the 300mm ones carry a real shop price,
 * and Aaron's call is that both go out free when a rep sends them, so the price
 * is zeroed on the tool's own lines. The same variation bought from the shop is
 * untouched.
 *
 * POS is the exception. Those lines come out of a distributor's marketing
 * budget, so whatever WooCommerce holds for them has to survive to the basket.
 * Zeroing every line the tool added, which is what this did first, would mean
 * the costs could be loaded and every order would still total nothing, with the
 * obvious conclusion being that the prices had not saved.
 *
 * They are all £0 today because nobody has supplied the costs yet (Dan to Amy
 * to Micaela, outstanding), so this changes no total now. It means the costs
 * land as a price update and nothing else.
 */
\add_action('woocommerce_before_calculate_totals', function ($cart): void {
    if (!$cart instanceof \WC_Cart) {
        return;
    }

    $pos = get_pos_ids();

    foreach ($cart->get_cart() as $item) {
        if (empty($item[CART_FLAG]) || empty($item['data']) || !$item['data'] instanceof \WC_Product) {
            continue;
        }

        // A POS line keeps its price. Checked against all three ids a cart
        // item can carry, because get_pos_ids() holds parents and variations
        // and a variable line is identified by its child.
        $ids = [
            (int) $item['data']->get_id(),
            (int) ($item['product_id'] ?? 0),
            (int) ($item['variation_id'] ?? 0),
        ];

        foreach ($ids as $id) {
            if ($id && isset($pos[$id])) {
                continue 2;
            }
        }

        $item['data']->set_price(0);
    }
}, 20);


/**
 * Say so on the order, so fulfilment and the office can tell these apart.
 */
\add_filter('woocommerce_get_item_data', function (array $item_data, array $cart_item): array {
    if (!empty($cart_item[CART_FLAG])) {
        // `display` as well as `value`: the theme's cart-item-data template
        // renders $data['display'], so value alone prints an empty row.
        $item_data[] = [
            'key' => \__('Sample order', 'granola'),
            'value' => \__('Sent by the Millboard team', 'granola'),
            'display' => \__('Sent by the Millboard team', 'granola'),
        ];
    }

    return $item_data;
}, 10, 2);

\add_action('woocommerce_checkout_create_order_line_item', function ($item, $key, $values): void {
    if (!empty($values[CART_FLAG]) && \is_object($item) && \method_exists($item, 'add_meta_data')) {
        // English literals, translated on display. See the constants'
        // docblock in SampleOrderCheckout for why this is not __() here.
        $item->add_meta_data(
            \Theme\WooCommerce\SampleOrderCheckout::SAMPLE_MARKER_KEY,
            \Theme\WooCommerce\SampleOrderCheckout::SAMPLE_MARKER_VALUE
        );
    }
}, 10, 3);

/**
 * Record what the tool put on an order, so the ordering can be watched.
 *
 * Aaron's ask, 2 Oct 2026: with no cost and no budget behind these, the only
 * guard left is being able to see who is ordering what. Dan's per-SKU caps
 * stand, but a cap does not stop someone placing the same capped order every
 * day.
 *
 * Why this is not read back off the existing line-item label: that label is
 * translated, so its value differs per locale and it is a display string, not
 * a key. Counting on it would quietly undercount the German and French stores.
 * These keys are stable and underscore-prefixed, so WooCommerce hides them
 * from the order screen.
 *
 * The role and company are copied onto the order rather than looked up later,
 * so a report of what happened in June still reads correctly after somebody
 * changes role or leaves.
 *
 * Works on HPOS and legacy storage alike, because it goes through the order
 * object rather than post meta.
 */
\add_action('woocommerce_checkout_create_order', function ($order, $data = null): void {
    if (!$order instanceof \WC_Order || !\WC()->cart) {
        return;
    }

    $lines = 0;
    $units = 0;

    foreach (\WC()->cart->get_cart() as $item) {
        if (empty($item[CART_FLAG])) {
            continue;
        }

        $lines++;
        $units += (int) ($item['quantity'] ?? 0);
    }

    if (!$lines) {
        return;
    }

    $order->update_meta_data('_millboard_sample_order', 'yes');
    $order->update_meta_data('_millboard_sample_lines', (string) $lines);
    $order->update_meta_data('_millboard_sample_units', (string) $units);

    $user_id = (int) $order->get_customer_id();

    if ($user_id) {
        $user = \get_userdata($user_id);

        if ($user instanceof \WP_User) {
            // First role only: these accounts carry exactly one.
            $order->update_meta_data('_millboard_sample_role', (string) (\reset($user->roles) ?: ''));
            $order->update_meta_data(
                '_millboard_sample_staff',
                \Theme\Accounts\Roles::is_staff($user_id) ? 'yes' : 'no'
            );

            $company = (string) \get_user_meta($user_id, 'millboard_company', true);

            if ('' === $company) {
                $company = (string) $order->get_billing_company();
            }

            if ('' !== $company) {
                $order->update_meta_data('_millboard_sample_company', $company);
            }
        }
    }
}, 10, 2);

/**
 * A stable key on the line itself, beside the human label above.
 *
 * The label is what fulfilment reads; this is what a report reads. Keeping
 * both means per-SKU analysis does not depend on a translated string, and the
 * order screen is unchanged because an underscore-prefixed key is hidden.
 */
\add_action('woocommerce_checkout_create_order_line_item', function ($item, $key, $values): void {
    if (!empty($values[CART_FLAG]) && \is_object($item) && \method_exists($item, 'add_meta_data')) {
        $item->add_meta_data('_millboard_sample_order', 'yes', true);
    }
}, 11, 3);

/**
 * The three-free-sample cap does not apply to the team.
 *
 * `MAX_SAMPLES = 3` in the product-samples component is a commercial rule for
 * customers, enforced on woocommerce_add_to_cart_validation. A rep sending a
 * customer a spread of colours is the case it was never about, so this runs
 * after it (priority 99) and lets the tool's own lines through.
 *
 * It is deliberately NOT a change to MAX_SAMPLES: that constant still governs
 * every ordinary add-to-cart on every locale, which is what it is for.
 */
\add_filter('woocommerce_add_to_cart_validation', function ($passed) {
    return is_tool_submit() ? true : $passed;
}, 99);

/**
 * The two limit tiers, and who gets which.
 *
 * Dan Hernandez signed off the per-SKU maximums on 30 Sep 2026 with an
 * explicit scope: "these limits are set for external requests from
 * distributors / external customers via the partner portal only, and not for
 * requests from our internal teams. A separate, different maximum will need to
 * be set for internal requests."
 *
 * So one number per SKU is not enough. `sample-limits.json` carries both:
 *
 *   limits    Dan's approved EXTERNAL numbers. The default, deliberately —
 *             if the override below never runs, a partner still gets the
 *             tighter figure rather than the looser one.
 *   internal  HOLDING values, carried over unchanged from the portal export
 *             so nothing changes for Millboard staff today. Dan has not set
 *             the internal maximums yet.
 *
 * Staff are identified by role, not by email domain, so this agrees with the
 * capability gate on the rest of the account area.
 *
 * @return array<string, int> Upper-case SKU => max quantity
 */
function get_internal_limits(): array
{
    static $limits = null;

    if (\is_array($limits)) {
        return $limits;
    }

    $limits = [];
    $file = \get_theme_file_path('sample-ordering/data/sample-limits.json');

    if (\is_readable($file)) {
        $json = \json_decode((string) \file_get_contents($file), true);

        if (isset($json['internal']) && \is_array($json['internal'])) {
            foreach ($json['internal'] as $sku => $max) {
                $limits[\strtoupper(\trim((string) $sku))] = (int) $max;
            }
        }
    }

    return $limits;
}

/**
 * Raise the ceiling for Millboard staff.
 *
 * Runs on the widget's own filter, so the package stays as IT shipped it.
 */
\add_filter('mb_sof_sku_limits', function (array $limits): array {
    if (!\Theme\Accounts\Roles::is_staff()) {
        return $limits;
    }

    $internal = get_internal_limits();

    // Merge rather than replace: a SKU the internal block does not name keeps
    // its external figure instead of silently falling back to the numeric
    // ceiling below.
    return $internal ? \array_merge($limits, $internal) : $limits;
});

/**
 * The fallback ceiling, for a SKU neither tier names.
 *
 * Only reachable for something added to WooCommerce that the portal export did
 * not list. 5 for a partner is the most common approved figure in Dan's sheet
 * (204 of 373 lines); 10 for staff preserves the previous behaviour.
 */
\add_filter('mb_sof_max_qty', static fn(): int => \Theme\Accounts\Roles::is_staff() ? 10 : 5);

/**
 * Let the imported catalogue into the sample tool.
 *
 * The widget decides membership by looking for "sample" in a product name.
 * That is fine for "Millboard Sample Piece 100mm ..." and useless for
 * "Presenter Pack K", "Envello Teaser Board" or "Name Plate Large" — all of
 * which are orderable lines from the portal.
 *
 * Anything Theme\WooCommerce\SampleCatalogueImport created IS a
 * sample-ordering line by definition, so the marker it writes is the test.
 * Nothing else is widened: a product that merely happens to sit in a
 * category, or happens to be named "sample", is still judged on its own.
 *
 * @return array<string, true> Upper-case SKU => true
 */
function get_imported_skus(): array
{
    static $skus = null;

    if (\is_array($skus)) {
        return $skus;
    }

    $cached = \get_transient('millboard_account_imported_skus');

    if (\is_array($cached)) {
        $skus = $cached;
        return $skus;
    }

    global $wpdb;

    $rows = $wpdb->get_col($wpdb->prepare(
        "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> ''",
        \Theme\WooCommerce\SampleCatalogueImport::META_PORTAL_SKU
    ));

    $skus = [];

    foreach ((array) $rows as $sku) {
        $skus[\strtoupper(\trim((string) $sku))] = true;
    }

    \set_transient('millboard_account_imported_skus', $skus, 12 * HOUR_IN_SECONDS);

    return $skus;
}

\add_action('save_post_product', fn() => \delete_transient('millboard_account_imported_skus'));
\add_action('deleted_post', fn() => \delete_transient('millboard_account_imported_skus'));

\add_filter('mb_sof_in_scope', function ($in_scope, $name, $sku) {
    if ($in_scope) {
        return $in_scope;
    }

    $sku = \strtoupper(\trim((string) $sku));

    if (isset(get_imported_skus()[$sku])) {
        return true;
    }

    /*
     * ⚠️ ADMISSION MUST NOT DEPEND ON THE TITLE BEING ENGLISH.
     *
     * The package admits a product whose name contains the word "sample".
     * That is the ONLY thing holding 90 of the 146 French lines on the page,
     * so translating "— 100mm sample" into French silently removes them from
     * French sample ordering. The same trap took the German content batch on
     * 27 Nov 2026, and the French catalogue once went 350 lines to 0 a
     * related way.
     *
     * Dan's audit assigned a category to each of the 374 SKUs, so "is in that
     * map" is the honest answer to "is this a sample-catalogue product", and
     * it is an answer in SKUs rather than in English.
     *
     * Measured on production before shipping: this admits nothing new on
     * en-gb, en-us, de-de, fr-fr, en-ie or en-au. It is a no-op until a title
     * stops saying "sample", which is exactly when it is needed.
     * `millboard-ops/fr-sample-ordering/check-widen.php` re-runs that check.
     */
    static $approved = null;

    if (null === $approved) {
        $approved = [];

        foreach (\array_keys(get_approved_categories()['map'] ?? []) as $key) {
            $approved[\strtoupper(\trim((string) $key))] = true;
        }
    }

    return isset($approved[$sku]);
}, 10, 3);

/**
 * The approved category structure, replacing the widget's name classifier.
 *
 * The package decides a line's accordion by pattern-matching its NAME against
 * its own 22-entry list, which is what the HubSpot source allowed. Dan
 * Hernandez audited the whole catalogue instead and assigned a category to each
 * of the 373 SKUs, so this is a decision per SKU, not a guess from a string.
 *
 * Held as data rather than code: re-running the audit means replacing one JSON
 * file.
 *
 * @return array{order: string[], map: array<string, string>}
 */
function get_approved_categories(): array
{
    static $data = null;

    if (\is_array($data)) {
        return $data;
    }

    $data = ['order' => [], 'map' => []];
    $file = \get_theme_file_path('sample-ordering/data/approved-categories.json');

    if (\is_readable($file)) {
        $json = \json_decode((string) \file_get_contents($file), true);

        if (isset($json['order']) && \is_array($json['order'])) {
            $data['order'] = \array_values(\array_map('strval', $json['order']));
        }

        // `local` holds SKUs that exist in WooCommerce but were not in the
        // portal export, so Dan never saw them. Provisional, and second so a
        // signed-off assignment always wins.
        foreach (['local', 'approved'] as $block) {
            if (isset($json[$block]) && \is_array($json[$block])) {
                foreach ($json[$block] as $sku => $cat) {
                    $data['map'][\strtoupper(\trim((string) $sku))] = (string) $cat;
                }
            }
        }
    }

    return $data;
}

/**
 * Split the two big accordions by product range.
 *
 * Aaron, 7 Oct 2026: "can you group modello in the sample list better please,
 * at the moment its scattered."
 *
 * Modello was never in the wrong accordion. All 34 lines sit in "Decking board
 * samples" along with 70 others, sorted by name, and Modello's products are
 * named "Millboard Sample 100mm x 196mm Modello Contour Antique Oak" while the
 * rest are named "Enhanced Grain 126mm Antique Oak - 100mm sample". Range
 * first for everything else, prefix first for Modello, so it sorts under M and
 * splits again where "Sample" and "Sample Piece" diverge.
 *
 * Re-sorting would tidy Modello and leave 104 lines in one list, so the fix is
 * to group by range. Decking 104 and Cladding 64 hold 168 of the 289 lines
 * between them; every other accordion is 33 or fewer and is left alone.
 *
 * KEYED ON THE SKU, NOT THE NAME. The names are inconsistent, which is the
 * whole problem; the SKU prefix is not. A prefix that is not listed here keeps
 * its parent category untouched, so a new range appears in the old place
 * rather than vanishing.
 *
 * DAN'S ASSIGNMENT STILL DECIDES THE PARENT. This runs after the approved map
 * and only refines within it, so a SKU he put in Decking stays in Decking. It
 * never moves a line between board types, and approved-categories.json is not
 * touched. See [[millboard-sample-order-limits]] for whose list that is.
 *
 * @var array<string, array<string, string>> parent category => SKU prefix => range
 */
const RANGE_SUBGROUPS = [
    'Decking board samples' => [
        'AMN' => 'Enhanced Grain 126mm',
        'AME' => 'Enhanced Grain 176mm',
        'AMW' => 'Weathered Oak',
        'AML' => 'Lasta-Grip',
        'AMBB' => 'Bullnosed Board',
        'AMMC' => 'Modello Contour',
        'AMML' => 'Modello Linear',
    ],
    'Cladding board samples' => [
        'AMCL' => 'Shadow Line+',
        'AMCBF' => 'Board & Batten+',
        'AMDC' => 'Envello Decor Curve',
        'AMDS' => 'Envello Decor Shutter',

        /*
         * The 2027 ranges, samples live from 4 Dec 2026 although the ranges
         * themselves do not launch until 7 Jan. Without these three the 46
         * new board samples all pile into one "Cladding board samples"
         * accordion while every other range has its own, which is how they
         * first landed.
         *
         * ⚠️ AMCRB is a longer prefix than the AMCR family that already
         * exists (Envello Reveal), so it has to stay longer than any AMCR
         * entry anybody adds later. range_subgroup() picks the LONGEST
         * match, so this is safe as written and would still be safe with
         * AMCR added, but not if someone shortened this one.
         *
         * The 10 Mitered Corner SKUs (AMCPM...) deliberately have no entry:
         * Dan's sheet files them under board samples, so they stay in the
         * parent accordion rather than being given a range of their own.
         */
        'AMCRB' => 'Envello Ribbed',
        'AMCC' => 'Lapboard Classic',
        'AMCH' => 'Lapboard Heritage',
    ],
];

/**
 * The sub-category a SKU belongs to, or '' to leave it where it is.
 */
function range_subgroup(string $parent, string $sku): string
{
    $map = RANGE_SUBGROUPS[$parent] ?? [];

    if (!$map) {
        return '';
    }

    $sku = \strtoupper(\trim($sku));
    $best = '';

    // Longest prefix wins: AMBB and AMCBF must beat AM and AMC.
    foreach ($map as $prefix => $range) {
        if (0 === \strpos($sku, $prefix) && \strlen($prefix) > \strlen($best)) {
            $best = $prefix;
        }
    }

    if ('' === $best) {
        return '';
    }

    $type = 0 === \stripos($parent, 'cladding') ? \__('Cladding', 'granola') : \__('Decking', 'granola');

    return $type . ': ' . $map[$best];
}

/**
 * Replace the accordion order with the approved one, expanding the two split
 * categories into their ranges in place so the rest of Dan's order is kept.
 */
\add_filter('mb_sof_category_order', function (array $order): array {
    $approved = get_approved_categories()['order'] ?: $order;
    $expanded = [];

    foreach ($approved as $cat) {
        if (!isset(RANGE_SUBGROUPS[$cat])) {
            $expanded[] = $cat;
            continue;
        }

        // The parent itself stays in the list: anything whose SKU prefix is
        // unknown still lands there, and an empty accordion is dropped later
        // by the package's own visible-categories pass.
        $expanded[] = $cat;

        foreach (RANGE_SUBGROUPS[$cat] as $range) {
            $type = 0 === \stripos($cat, 'cladding') ? \__('Cladding', 'granola') : \__('Decking', 'granola');
            $expanded[] = $type . ': ' . $range;
        }
    }

    return $expanded;
});

/**
 * Refine the approved category into a range sub-group. Priority 20 so it runs
 * after the approved map at 10 and reads its answer.
 */
\add_filter('mb_sof_category', function ($classified, $sku, $name) {
    $sub = range_subgroup((string) $classified, (string) $sku);

    return '' !== $sub ? $sub : $classified;
}, 20, 3);

/**
 * Place each line in its approved category.
 *
 * A SKU the audit does not name keeps whatever the classifier made of it, and
 * the package then drops it because that answer is not in the approved order.
 * That would lose a real orderable line silently, so an unknown SKU is bridged
 * into the nearest approved category instead. It is a safety net, not a
 * classifier: anything landing here should be sent to Dan and moved into the
 * `local` block of the JSON with his answer.
 */
\add_filter('mb_sof_category', function ($classified, $sku, $name) {
    $data = get_approved_categories();

    if (!$data['order']) {
        return $classified;
    }

    $key = \strtoupper(\trim((string) $sku));

    if (isset($data['map'][$key])) {
        return $data['map'][$key];
    }

    // Already an approved name (nothing else sets one today, but do not
    // clobber it if something ever does).
    if (\in_array($classified, $data['order'], true)) {
        return $classified;
    }

    $haystack = \strtolower((string) $name);
    $cladding = (false !== \strpos($haystack, 'cladding')) || (false !== \strpos($haystack, 'envello'));
    $bridge = $cladding ? 'Cladding board samples' : 'Decking board samples';

    return \in_array($bridge, $data['order'], true) ? $bridge : $classified;
}, 10, 3);

/**
 * Lines that must not be orderable at all, on this site.
 *
 * TWO lists, and the difference matters:
 *
 *   `retired`          every market. Column K of the audit, 1 Oct 2026: 23
 *                      marketing/POS lines and one presenter pack. Dan's
 *                      reason was "not knowing our position on the stands for
 *                      next year", so expect it to be revisited rather than
 *                      treated as permanent.
 *
 *   `retired_by_site`  one market. Pierre's French list, 149 lines, relayed
 *                      by Maelle 17 and 19 Nov 2026. France sells a narrower
 *                      set than the UK, and most of these SKUs are the SAME
 *                      PRODUCTS the UK still sells.
 *
 * Held as code rather than unpublishing the products, for two reasons: it
 * travels with the deploy instead of needing the same manual step repeating in
 * every environment, and it leaves the products intact so putting a line back
 * is a one-word change rather than a re-import.
 *
 * @return array<string, true> Upper-case SKU => true
 */
function get_retired_skus(): array
{
    /*
     * ⚠️ KEYED BY BLOG, because the answer now differs per site. A single
     * static would hand whichever site asked first its list to every other
     * site in the same process -- harmless in a web request, which only ever
     * touches one, but wrong in any WP-CLI loop over the network, which is
     * exactly how this data gets checked.
     */
    static $cache = [];

    $blog = \get_current_blog_id();

    if (isset($cache[$blog])) {
        return $cache[$blog];
    }

    $skus = [];
    $file = \get_theme_file_path('sample-ordering/data/sample-limits.json');

    if (\is_readable($file)) {
        $json = \json_decode((string) \file_get_contents($file), true);

        $lists = [];

        // Retired everywhere: Dan's POS lines.
        if (isset($json['retired']) && \is_array($json['retired'])) {
            $lists[] = $json['retired'];
        }

        /*
         * Retired in ONE MARKET only.
         *
         * ⚠️ THE LISTS CANNOT BE MERGED INTO ONE. France and the UK share
         * most of these SKUs, so Pierre's 149 French removals would take the
         * same products away from en-gb, en-ie and en-us if they went in the
         * network-wide list. Keyed on the site path for the same reason the
         * stock screen is: it survives a blog being re-created, which an id
         * does not.
         */
        $site = \get_blog_details($blog);
        $path = $site ? \trailingslashit((string) $site->path) : '/';

        if (isset($json['retired_by_site'][$path]) && \is_array($json['retired_by_site'][$path])) {
            $lists[] = $json['retired_by_site'][$path];
        }

        foreach ($lists as $list) {
            foreach ($list as $sku) {
                $sku = \strtoupper(\trim((string) $sku));

                if ('' !== $sku) {
                    $skus[$sku] = true;
                }
            }
        }
    }

    $cache[$blog] = $skus;

    return $skus;
}

/**
 * Drop a retired line however it got in.
 *
 * NOT on `mb_sof_in_scope`, which was the first attempt and silently covered
 * only 3 of the 24: that function returns true early for any name containing
 * "sample" and never reaches its own filter, so most of Dan's retirements are
 * admitted before a filter can see them.
 *
 * `mb_sof_catalogue` sees every row whatever admitted it, and the package
 * applies it on both the cache-hit and cache-miss paths. It is also the
 * catalogue mb_sof_catalogue_by_id() hands the basket, so a retired SKU cannot
 * be ordered by posting it either.
 */
\add_filter('mb_sof_catalogue', function (array $items): array {
    $retired = get_retired_skus();

    if (!$retired) {
        return $items;
    }

    return \array_values(\array_filter(
        $items,
        static fn(array $item): bool => !isset($retired[\strtoupper(\trim((string) ($item['sku'] ?? '')))])
    ));
});


/**
 * Sample variations the package's own query cannot see.
 *
 * en-gb registered sample size as a GLOBAL attribute, so its variations carry
 * `attribute_pa_sample-size` holding a term slug. fr-fr registered it PER
 * PRODUCT, so 132 of its 135 carry `attribute_sample-size` holding a label
 * instead, and the remaining 3 use the global attribute with a French
 * vocabulary (`enchantillon-std`, `enchantillon-xl`). The package matches the
 * global attribute with the slugs `small` and `large` only, so France matched
 * NONE of its 135 and a French rep could order literature but not a board
 * sample.
 *
 * Aaron hit the identical split on 25 Sep 2026 for the From prices
 * (a4fec9c3): the fix there was `sample_size_of()`, reading either shape and
 * testing "a size that is not the full board". This is that rule applied to
 * the ordering catalogue.
 *
 * Deliberately NOT keyed on the locale. It appends whatever the package
 * missed, wherever it runs, so en-gb is unchanged BY CONSTRUCTION rather than
 * by an `if`: every en-gb variation is already returned, so there is nothing
 * left for this to add. That is what makes the regression test meaningful.
 */
\add_filter('mb_sof_sample_variations', function (array $rows): array {
    global $wpdb;

    $already = [];

    foreach ($rows as $row) {
        $already[(int) ($row['id'] ?? 0)] = true;
    }

    $found = $wpdb->get_results(
        "SELECT v.ID AS id, v.post_parent AS parent_id, parent.post_title AS name,
                COALESCE(sku.meta_value, '') AS sku, size_meta.meta_value AS size_value
         FROM {$wpdb->posts} v
         INNER JOIN {$wpdb->posts} parent
            ON parent.ID = v.post_parent AND parent.post_status = 'publish'
         LEFT JOIN {$wpdb->postmeta} sku
            ON sku.post_id = v.ID AND sku.meta_key = '_sku'
         INNER JOIN {$wpdb->postmeta} size_meta
            ON size_meta.post_id = v.ID
           AND size_meta.meta_key IN ('attribute_pa_sample-size', 'attribute_sample-size')
         WHERE v.post_type = 'product_variation'
           AND v.post_status = 'publish'
           AND size_meta.meta_value <> ''
         GROUP BY v.ID",
        ARRAY_A
    );

    if (!\is_array($found)) {
        return $rows;
    }

    foreach ($found as $row) {
        $id = (int) $row['id'];

        if (isset($already[$id])) {
            continue;
        }

        $size = sample_size_mm((string) $row['size_value']);

        if (null === $size) {
            continue;
        }

        // post_title holds HTML entities, and the widget escapes again on
        // output, so an undecoded name renders as "&amp;" on screen.
        $name = \html_entity_decode((string) $row['name'], ENT_QUOTES, 'UTF-8');

        $rows[] = [
            'id' => $id,
            'parent_id' => (int) $row['parent_id'],
            'sku' => (string) $row['sku'],
            'name' => $name . ' — ' . $size . 'mm sample',
            'sample_size' => $size,
        ];

        $already[$id] = true;
    }

    return $rows;
});

/**
 * A sample-size attribute value in mm, or null when it is not a sample.
 *
 * Covers three vocabularies: en-gb slugs (`small`, `large`, `full`), the
 * French ones (`Small`, `Large`, `Full` on the per-product attribute,
 * `enchantillon-std` and `enchantillon-xl` on the global one) and the German
 * ones on de-de's global attribute (`handmuster` = the 105 SKUs, 100mm;
 * `grosse-muster` = the 305 SKUs, 300mm). `full` is the board itself and is
 * never a sample.
 */
function sample_size_mm(string $value): ?int
{
    $value = \strtolower(\trim($value));

    if ('' === $value || false !== \strpos($value, 'full')) {
        return null;
    }

    if (false !== \strpos($value, 'small') || false !== \strpos($value, 'std') || false !== \strpos($value, 'handmuster')) {
        return 100;
    }

    if (false !== \strpos($value, 'large') || false !== \strpos($value, 'xl') || false !== \strpos($value, 'grosse-muster')) {
        return 300;
    }

    return null;
}

/**
 * The accordion headings, translated.
 *
 * These are DATA, not strings: they arrive from approved-categories.json and
 * the sub-grouping, so gettext never sees them and the French form showed
 * "Decking: Enhanced Grain 126mm" in English. Listing them as literal __()
 * calls makes them extractable and keeps the map in one place.
 *
 * Per the FR translation guideline, range and collection names stay in
 * English (Enhanced Grain, Shadow Line+, Board & Batten+), so only the
 * prefix and the generic categories translate.
 *
 * A heading with no entry here returns unchanged, which is why en-gb is
 * untouched: every msgid is its own English on that locale anyway.
 *
 * @return array<string,string>
 */
function sample_category_labels(): array
{
    return [
        'Decking: Enhanced Grain 126mm' => \__('Decking: Enhanced Grain 126mm', 'granola'),
        'Decking: Enhanced Grain 176mm' => \__('Decking: Enhanced Grain 176mm', 'granola'),
        'Decking: Weathered Oak' => \__('Decking: Weathered Oak', 'granola'),
        'Decking: Lasta-Grip' => \__('Decking: Lasta-Grip', 'granola'),
        'Decking: Bullnosed Board' => \__('Decking: Bullnosed Board', 'granola'),
        'Decking: Modello Contour' => \__('Decking: Modello Contour', 'granola'),
        'Decking: Modello Linear' => \__('Decking: Modello Linear', 'granola'),
        'Cladding: Shadow Line+' => \__('Cladding: Shadow Line+', 'granola'),
        'Cladding: Board & Batten+' => \__('Cladding: Board & Batten+', 'granola'),
        'Cladding: Envello Decor Curve' => \__('Cladding: Envello Decor Curve', 'granola'),
        'Cladding: Envello Decor Shutter' => \__('Cladding: Envello Decor Shutter', 'granola'),
        'Cladding: Envello Ribbed' => \__('Cladding: Envello Ribbed', 'granola'),
        'Cladding: Lapboard Classic' => \__('Cladding: Lapboard Classic', 'granola'),
        'Cladding: Lapboard Heritage' => \__('Cladding: Lapboard Heritage', 'granola'),
        'Cladding trims & corners' => \__('Cladding trims & corners', 'granola'),
        'Fascias & step edges' => \__('Fascias & step edges', 'granola'),
        'Subframe samples' => \__('Subframe samples', 'granola'),
        'Sample boxes' => \__('Sample boxes', 'granola'),
        'Presenter packs' => \__('Presenter packs', 'granola'),
        'Full range sets' => \__('Full range sets', 'granola'),
        'Literature' => \__('Literature', 'granola'),
        'Display equipment' => \__('Display equipment', 'granola'),
        'Name plates' => \__('Name plates', 'granola'),
        'Branded merchandise' => \__('Branded merchandise', 'granola'),
    ];
}

function sample_category_label(string $name): string
{
    $map = sample_category_labels();

    return $map[$name] ?? $name;
}

/*
 * Applied LAST, to the order list and to the CLASSIFIER, so the two cannot
 * disagree.
 *
 * It has to be the classifier and not `mb_sof_catalogue`. The package builds
 * `$valid = array_flip(mb_sof_category_order())` and drops any row whose
 * category is not in it, and that check runs INSIDE the build, before
 * `mb_sof_catalogue` is applied. Translating the order list while the rows
 * were still English matched nothing and emptied the whole French catalogue:
 * 350 lines to 0. Caught by the snapshot test, not by reading.
 */
/**
 * Germany reads the ranges in a set order, the rest follows as it was.
 *
 * Aaron, 24 Nov 2026: Enhanced Grain, Board & Batten, Shadowline, Weathered
 * Oak, Lasta-Grip, "and then the other accordians". The same sequence the
 * Musterbestand screen uses, so somebody moving between counting stock and
 * ordering more finds the ranges in the same place on both.
 *
 * ⚠️ SCOPED TO de-de. `mb_sof_category_order` is network-wide and en-gb has
 * its own order, signed off by Dan and expanded from the approved category
 * list above. Reordering every market because one asked would be a visible
 * change nobody requested.
 *
 * ⚠️ PRIORITY 50, which has to sit between two things. The expansion that
 * turns a parent category into its ranges runs at 10, so running earlier
 * would sort a list that does not have the ranges in it yet. The translation
 * to German runs at 99, so running later would mean matching translated
 * names. Fifty is the window where the names are the English ones AND the
 * ranges exist.
 *
 * Matching is on a normalised name because the real ones carry a prefix, a
 * board width and a plus sign: "Decking: Enhanced Grain 176mm",
 * "Cladding: Board & Batten+".
 */
\add_filter('mb_sof_category_order', static function (array $order): array {
    $site = \get_blog_details(\get_current_blog_id());
    $path = $site ? \trailingslashit((string) $site->path) : '/';

    if (!\in_array($path, \apply_filters('millboard_sample_range_order_sites', ['/de-de/']), true)) {
        return $order;
    }

    $wanted = \apply_filters('millboard_sample_range_order', [
        'enhancedgrain',
        'boardbatten',
        'shadowline',
        'weatheredoak',
        'lastagrip',
    ]);

    $rank = static function (string $name) use ($wanted): int {
        $key = (string) \preg_replace('/[^a-z0-9]+/', '', \strtolower(
            \html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8')
        ));

        foreach (\array_values($wanted) as $i => $needle) {
            if (false !== \strpos($key, $needle)) {
                return $i;
            }
        }

        return \count($wanted);
    };

    /*
     * Stable: everything keeps its existing position within its own block,
     * so the accordions after the five stay in the order they were in.
     */
    $decorated = [];

    foreach (\array_values($order) as $i => $name) {
        $decorated[] = [$rank((string) $name), $i, $name];
    }

    \usort($decorated, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

    return \array_column($decorated, 2);
}, 50);

\add_filter('mb_sof_category_order', static function (array $order): array {
    return \array_map(__NAMESPACE__ . '\\sample_category_label', $order);
}, 99);

\add_filter('mb_sof_category', static function ($classified, $sku, $name) {
    return \is_string($classified) ? sample_category_label($classified) : $classified;
}, 99, 3);

/**
 * The product categories that mark a line as POS / marketing stock.
 *
 * ⚠️ NOT YET POPULATED. The 84 POS lines in the portal export do not exist as
 * WooCommerce products, so nothing carries this category today and the filter
 * below removes nothing. The import that creates them has to set it, or
 * installers will see POS the moment those products appear.
 *
 * @return string[]
 */
function get_pos_category_slugs(): array
{
    return (array) \apply_filters('millboard/account/pos_category_slugs', ['marketing-pos']);
}

const POS_TRANSIENT = 'millboard_account_pos_ids';

/**
 * Product and variation ids that are POS, as a lookup map.
 *
 * @return array<int, true>
 */
function get_pos_ids(): array
{
    static $ids = null;

    if (\is_array($ids)) {
        return $ids;
    }

    $cached = \get_transient(POS_TRANSIENT);

    if (\is_array($cached)) {
        $ids = $cached;
        return $ids;
    }

    $slugs = get_pos_category_slugs();
    $ids = [];

    if ($slugs) {
        $posts = \get_posts([
            'post_type' => 'product',
            'post_status' => 'publish',
            'numberposts' => -1,
            'fields' => 'ids',
            'tax_query' => [[
                'taxonomy' => 'product_cat',
                'field' => 'slug',
                'terms' => $slugs,
            ]],
        ]);

        foreach ((array) $posts as $post_id) {
            $ids[(int) $post_id] = true;

            // A POS parent's variations are POS too.
            $product = \wc_get_product($post_id);

            if ($product instanceof \WC_Product_Variable) {
                foreach ($product->get_children() as $child) {
                    $ids[(int) $child] = true;
                }
            }
        }
    }

    \set_transient(POS_TRANSIENT, $ids, 12 * HOUR_IN_SECONDS);

    return $ids;
}

\add_action('save_post_product', __NAMESPACE__ . '\\flush_pos_ids');
\add_action('deleted_post', __NAMESPACE__ . '\\flush_pos_ids');
\add_action('woocommerce_update_product', __NAMESPACE__ . '\\flush_pos_ids');

function flush_pos_ids(): void
{
    \delete_transient(POS_TRANSIENT);
}

/**
 * Hide POS lines from anyone who may not order them.
 *
 * Installers have no point of sale to stock, so POS is distributors and staff
 * only. This runs on the way out of the catalogue, after its shared cache, so
 * one viewer's permissions can never be cached and served to another.
 */
\add_filter('mb_sof_catalogue', function (array $items): array {
    if (\Granola\Components\WC_Account\can_order_pos()) {
        return $items;
    }

    $pos = get_pos_ids();

    if (!$pos) {
        return $items;
    }

    return \array_values(\array_filter(
        $items,
        static fn(array $item): bool => !isset($pos[(int) ($item['id'] ?? 0)])
    ));
});

/**
 * France reads "échantillon 100 mm", not "— 100mm sample".
 *
 * ⚠️ THESE 90 LINES ARE VARIATIONS, AND THEIR NAME IS NOT A PRODUCT TITLE.
 *
 * `mb_sof_fetch_variations()` composes it as `<variation title> — 100mm
 * sample`, with that suffix hardcoded in English at
 * `sample-ordering/inc/mb-sof-catalogue.php:531`. So no amount of renaming
 * products reaches it: for most of the French page the English word was
 * never in the database at all. Maelle, 27 Nov 2026.
 *
 * ⚠️ HERE AND NOT EARLIER. `mb_sof_classify()` runs on the composed name
 * during the build, and the package drops any row whose category is not in
 * `mb_sof_category_order()`. Translating the name before that point is what
 * once took the French catalogue from 350 lines to 0. `mb_sof_catalogue` is
 * applied after the build and after the transient, on both the cache-hit and
 * the cache-miss path, and it is the same list `mb_sof_catalogue_by_id()`
 * hands the basket, so the two cannot disagree.
 *
 * Priority 99, so it runs after anything that still wants the English.
 *
 * Basalte is mine, not Maelle's. Anthracite and Vintage are the same word in
 * French and Jarrah is a timber species, so they are left alone.
 */
\add_filter('mb_sof_catalogue', function (array $items): array {
    $site = \get_blog_details(\get_current_blog_id());

    if ('/fr-fr/' !== \trailingslashit((string) ($site->path ?? '/'))) {
        return $items;
    }

    foreach ($items as &$item) {
        $name = (string) ($item['name'] ?? '');

        if ('' === $name) {
            continue;
        }

        $name = \str_replace(
            [' — 100mm sample', ' — 300mm sample'],
            [' — échantillon 100 mm', ' — échantillon 300 mm'],
            $name
        );

        $item['name'] = \preg_replace('/\bBasalt\b/u', 'Basalte', $name);
    }

    unset($item);

    return $items;
}, 99);

/**
 * Recompute every line's ceiling for THIS viewer.
 *
 * The package writes `max_qty` into each row BEFORE `set_transient`, and that
 * transient is one shared 12-hour cache for the whole site. Harmless while
 * every audience shared a limit. Not harmless now: whoever warmed the cache
 * would fix the ceiling for everyone after them, so one member of staff
 * opening the tool would hand every distributor and installer the internal
 * figure of 30 for the next 12 hours instead of Dan's approved 5.
 *
 * So the cached value is treated as a default and replaced here, on
 * `mb_sof_catalogue`, which the package applies on BOTH the cache-hit and the
 * cache-miss path. It is the same filtered catalogue that
 * mb_sof_catalogue_by_id() hands the basket, so this is also the number the
 * posted quantities are validated against, not only the number shown.
 */
\add_filter('mb_sof_catalogue', function (array $items): array {
    if (!\function_exists('mb_sof_limit_for_sku')) {
        return $items;
    }

    foreach ($items as &$item) {
        if (isset($item['sku'])) {
            $item['max_qty'] = \mb_sof_limit_for_sku((string) $item['sku']);
        }
    }

    unset($item);

    return $items;
});

/**
 * Stop the widget fetching Archivo and Hanken Grotesk from Google.
 *
 * Its stylesheet is registered with `mb-sof-fonts` as a dependency, so simply
 * dequeuing the fonts would not work: WordPress re-enqueues a dependency of an
 * enqueued handle. Re-registering the handle with no source keeps the
 * dependency satisfied and prints nothing -- the documented way to neutralise
 * a dependency rather than break it.
 *
 * The two font custom properties are re-pointed at F37 Ginger in this
 * component's stylesheet, which is what the handover suggests alongside
 * dropping the request.
 *
 * Priority 20, after the widget registers its assets at the default 10.
 */
\add_action('wp_enqueue_scripts', function (): void {
    if (!\wp_style_is('mb-sof-fonts', 'registered')) {
        return;
    }

    \wp_deregister_style('mb-sof-fonts');
    \wp_register_style('mb-sof-fonts', false, [], null);
}, 20);
