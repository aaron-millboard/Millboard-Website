<?php

/**
 * My Account dashboard.
 *
 * Overridden from WooCommerce to match the 2026 account design: a greeting,
 * three quick actions, a tracker for whatever order is still moving, the last
 * three orders, and the two summary columns.
 *
 * @see https://woocommerce.com/document/template-structure/
 * @package WooCommerce\Templates
 * @version 4.4.0
 */

defined('ABSPATH') || exit;

use function Granola\Components\WC_Account\account_image;
use function Granola\Components\WC_Account\can_order_samples;
use function Granola\Components\WC_Account\can_view_brand_assets;
use function Granola\Components\WC_Account\get_order_steps;
use function Granola\Components\WC_Account\get_order_summary;
use function Granola\Components\WC_Account\get_trackable_order;
use function Granola\Components\WC_Account\is_international_partner;
use function Granola\Components\WC_Account\shows_order_tracking;
use const Granola\Components\WC_Account\DECKPLANNER_URL;
use const Granola\Components\WC_Account\ENDPOINT_BRAND_ASSETS;
use const Granola\Components\WC_Account\VISUALISER_URL;
use function Granola\Components\WC_Account\get_visible_statuses;
use function Granola\Components\WC_Account\is_closed;
use function Granola\Components\WC_Account\order_shade_chips;

$user_id = get_current_user_id();
$customer = new WC_Customer($user_id);

$orders_url = wc_get_endpoint_url('orders', '', wc_get_page_permalink('myaccount'));
$addresses_url = wc_get_endpoint_url('edit-address', '', wc_get_page_permalink('myaccount'));
$details_url = wc_get_endpoint_url('edit-account', '', wc_get_page_permalink('myaccount'));

/*
 * The 2027 launch shelf, for the people who can actually open it.
 *
 * Aaron, 10 Dec 2026: point the dashboard at the launch assets in Resources.
 *
 * ⚠️ The copy names Ribbed, Lapboard and Autumn Oak, which are embargoed until
 * 7 January 2027, and this dashboard is the one EVERY logged-in customer sees,
 * homeowners included. So it is shown to exactly whoever can already reach the
 * folder it points at, using the same gate as the Resources tab itself. A
 * customer who cannot open the link is never told the ranges exist, and is
 * never shown a button that would only bounce them.
 */
$mb_launch_assets = can_view_brand_assets()
    ? add_query_arg(
        [
            'mbca' => 'JFHNL',
            'mbcs' => 'folder',
            'mbcn' => '2027 New Product Launch',
        ],
        wc_get_endpoint_url(ENDPOINT_BRAND_ASSETS, '', wc_get_page_permalink('myaccount'))
    )
    : '';

/*
 * Which photograph the hero shows.
 *
 * Aaron, 10 Dec 2026: the launch picture must follow the same rule as the
 * launch copy.
 *
 * ⚠️ The copy is gated, but the photograph was not: it is one slot shown to
 * EVERY logged-in customer. A shot of an unreleased range sitting on a
 * homeowner's dashboard leaks the launch just as surely as naming it, and
 * leaks it to people who cannot even open the folder it advertises. So the
 * launch image is its own slot, used only by whoever already passes the gate.
 *
 * Falls back to the everyday hero when the launch slot is unset, rather than
 * rendering account_image()'s dashed placeholder at somebody who has done
 * nothing wrong. That matters on the sites where only staff hold the
 * capability and nobody has set a launch image.
 */
$mb_account_images = (array) get_option('millboard_account_images', []);

$mb_hero_slot = ($mb_launch_assets && !empty($mb_account_images['dash-hero-launch']))
    ? 'dash-hero-launch'
    : 'dash-hero';

$mb_hero = account_image($mb_hero_slot, 'Lifestyle photograph: a finished Millboard deck in warm evening light');

/*
 * Where "Order samples" goes depends on who is looking.
 *
 * Aaron, 7 Oct 2026: "can the Order samples button go to the sample ordering
 * not the front end of the site, staff are getting confused."
 *
 * Anyone who can order samples internally has the Sample ordering panel in
 * this very menu, so sending them out to the public samples page is a dead
 * end: they land on the consumer journey, which caps at a handful of samples
 * and knows nothing about ordering on a customer's behalf. Everyone else has
 * no such panel, so the public page is right for them.
 *
 * The copy changes with it. "Feel the grain before you commit" is written for
 * a homeowner choosing a deck, not for a rep sending samples to one.
 */
$samples_is_internal = function_exists('Granola\Components\WC_Account\can_order_samples') && can_order_samples();

if ($samples_is_internal) {
    $samples_url = wc_get_endpoint_url(
        Granola\Components\WC_Account\get_sample_endpoint(),
        '',
        wc_get_page_permalink('myaccount')
    );
} else {
    // Reuse the header's own samples link so the two never drift apart.
    $samples_link = get_field('header_call_to_action_1', 'option');
    $samples_url = is_array($samples_link) && !empty($samples_link['url'])
        ? $samples_link['url']
        : wc_get_page_permalink('shop');
}

$recent_orders = wc_get_orders([
    'customer_id' => $user_id,
    'limit' => 3,
    'orderby' => 'date',
    'order' => 'DESC',
    'status' => get_visible_statuses(),
]);

$tracked = get_trackable_order($user_id);

/*
 * An international partner gets a different three.
 *
 * Aaron, 2 Nov 2026: Visualiser, Deckplanner and Resources, instead of Order
 * samples, Track an order and Account details. All three of those lead
 * somewhere their account no longer goes, so the boxes now point at the only
 * three things it does.
 *
 * Returned early rather than unpicked below, because the two sets share
 * nothing: a filter over the default three would be three removals and three
 * additions dressed up as one list.
 */
$mb_international = is_international_partner();

if ($mb_international) {
    $quick_actions = [
        [
            'label' => __('Visualiser', 'granola'),
            'note' => __('See a Millboard finish on your own photo.', 'granola'),
            'url' => VISUALISER_URL,
        ],
        [
            'label' => __('Deckplanner', 'granola'),
            'note' => __('Plan a deck, board by board.', 'granola'),
            'url' => DECKPLANNER_URL,
        ],
        [
            'label' => __('Resources', 'granola'),
            'note' => __('Images, brochures and artwork.', 'granola'),
            'url' => wc_get_endpoint_url(ENDPOINT_BRAND_ASSETS, '', wc_get_page_permalink('myaccount')),
        ],
    ];
} else {
    $quick_actions = [
        [
            'label' => __('Order samples', 'granola'),
            'note' => $samples_is_internal
                ? __('Send samples to a customer.', 'granola')
                : __('Feel the grain before you commit.', 'granola'),
            'url' => $samples_url,
        ],
    ];
}

/*
 * Track an order, for everyone it is true for.
 *
 * An international partner buys through export rather than through this store,
 * so the Orders tab is hidden from them and this tile would be the last way
 * in: a promise of tracking on an account that has never had an order to
 * track. Added rather than filtered out, so the array only ever holds tiles
 * that are really shown. The grid is auto-fit, so two of them fill the row.
 */
if (!$mb_international) {
    /*
     * The tile goes with the tracker it advertises. Aaron, 9 Nov 2026: hide
     * order tracking for all customer types until it works in every market.
     * Leaving the tile would be a box labelled "See where your boards are
     * today" pointing at a page that no longer says.
     */
    if (shows_order_tracking()) {
        $quick_actions[] = [
            'label' => __('Track an order', 'granola'),
            'note' => __('See where your boards are today.', 'granola'),
            'url' => $orders_url,
        ];
    }

    $quick_actions[] = [
        'label' => __('Account details', 'granola'),
        'note' => __('Name, email and password.', 'granola'),
        'url' => $details_url,
    ];
}

?>

<div class="mb-account-dash">

    <div class="mb-account-dash__welcome">

        <div class="mb-account-dash__welcome-text">
            <h2 class="mb-account-dash__greeting">
                <?php
                /* translators: %s: the customer's first name. */
                printf(esc_html__('Hello, %s', 'granola'), esc_html($customer->get_first_name() ?: $customer->get_display_name()));
                ?>
            </h2>

            <p class="mb-account-dash__intro">
                <?php
                if ($mb_launch_assets) {
                    esc_html_e('Everything you need for the upcoming Ribbed, Lapboard and Autumn Oak product launches can be found in the Resources folder.', 'granola');
                } else {
                    esc_html_e('Everything for your Millboard projects in one place: recent orders, the addresses we deliver to, and the details we hold for you.', 'granola');
                }
                ?>
            </p>

            <?php if ($mb_launch_assets) : ?>
                <p class="mb-account-dash__launch">
                    <a class="mb-account-btn" href="<?php echo esc_url($mb_launch_assets); ?>">
                        <?php esc_html_e('Product Launch Assets', 'granola'); ?>
                    </a>
                </p>
            <?php endif; ?>
        </div>

        <?php
        // 4:3, beside the greeting. Decorative, so it is hidden from assistive
        // technology entirely rather than described: the heading next to it
        // already says whose account this is.
        ?>
        <figure class="mb-account-figure mb-account-dash__hero" aria-hidden="true">
            <?php
            // The photograph carries the same destination as the button, because a
            // picture of the launch that is not clickable is the thing people try
            // to click first. `tabindex="-1"` because this whole figure is
            // aria-hidden: a focusable control inside hidden markup is a keyboard
            // trap that reads as nothing. The button below is the real route.
            if ($mb_launch_assets) :
                ?>
                <a class="mb-account-dash__hero-link" href="<?php echo esc_url($mb_launch_assets); ?>" tabindex="-1">
                    <?php
                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside account_image().
                    echo $mb_hero;
                    ?>
                </a>
                <?php
            else :
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside account_image().
                echo $mb_hero;
            endif;
            ?>
        </figure>

    </div>

    <div class="mb-account-dash__actions">
        <?php foreach ($quick_actions as $action) : ?>
            <a class="mb-account-dash__action" href="<?php echo esc_url($action['url']); ?>">
                <span class="mb-account-dash__action-head">
                    <span class="mb-account-dash__action-label"><?php echo esc_html($action['label']); ?></span>
                    <span class="mb-account-dash__action-arrow" aria-hidden="true">&rarr;</span>
                </span>
                <span class="mb-account-dash__action-note"><?php echo esc_html($action['note']); ?></span>
            </a>
        <?php endforeach; ?>
    </div>

    <?php
    // The tracker only appears when something is actually in progress. An
    // inert bar on a customer with nothing outstanding is furniture.
    if ($tracked instanceof WC_Order && shows_order_tracking()) :
        $steps = get_order_steps($tracked);
        ?>
        <section class="mb-account-dash__tracker">
            <div class="mb-account-dash__tracker-head">
                <h3 class="mb-account-dash__tracker-title">
                    <?php
                    /* translators: %s: order number. */
                    printf(esc_html__('%s in progress', 'granola'), '#' . esc_html($tracked->get_order_number()));
                    ?>
                </h3>
                <a class="mb-account-link" href="<?php echo esc_url($tracked->get_view_order_url()); ?>">
                    <?php esc_html_e('Order detail', 'granola'); ?>
                </a>
            </div>

            <p class="mb-account-dash__tracker-meta">
                <?php
                echo wp_kses_post(get_order_summary($tracked));
                echo ' &middot; ';
                /* translators: %s: the date the order was placed. */
                printf(esc_html__('placed %s', 'granola'), esc_html(wc_format_datetime($tracked->get_date_created(), 'j F Y')));
                ?>
            </p>

            <?php if ($steps) : ?>
                <div class="mb-account-steps">
                    <?php foreach ($steps as $step) : ?>
                        <div class="mb-account-steps__step<?php echo $step['reached'] ? ' is-reached' : ''; ?>">
                            <span class="mb-account-steps__dot" aria-hidden="true"></span>
                            <div class="mb-account-steps__label"><?php echo esc_html($step['label']); ?></div>
                            <div class="mb-account-steps__when"><?php echo esc_html($step['when']); ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php
    /*
     * Recent orders, and below it the two summary columns.
     *
     * Aaron, 2 Nov 2026: hide "recent orders", "delivering to" and "your
     * details" from international partners.
     *
     * $recent_orders is empty for them anyway, so this block would already
     * have stayed away. Saying so explicitly rather than leaning on that:
     * the day one of them does place an order, the intent should not quietly
     * reverse itself.
     */
    ?>
    <?php if ($recent_orders && !$mb_international) : ?>
        <div class="mb-account-panel__head">
            <h3 class="mb-account-dash__tracker-title"><?php esc_html_e('Recent orders', 'granola'); ?></h3>
            <a class="mb-account-link" href="<?php echo esc_url($orders_url); ?>">
                <?php esc_html_e('View all orders', 'granola'); ?>
            </a>
        </div>

        <div class="mb-account-orders">
            <div class="mb-account-orders__list">
                <?php foreach ($recent_orders as $order) : ?>
                    <a class="mb-account-orders__row" href="<?php echo esc_url($order->get_view_order_url()); ?>">
                        <?php echo wp_kses_post(order_shade_chips($order)); ?>
                        <span class="mb-account-orders__meta">
                            <span class="mb-account-orders__line">
                                <span class="mb-account-orders__id">#<?php echo esc_html($order->get_order_number()); ?></span>
                                <span class="mb-account-orders__date"><?php echo esc_html(wc_format_datetime($order->get_date_created(), 'j F Y')); ?></span>
                            </span>
                            <span class="mb-account-orders__summary"><?php echo wp_kses_post(get_order_summary($order)); ?></span>
                        </span>
                        <span class="mb-account-orders__status">
                            <span class="mb-account-pill<?php echo is_closed($order) ? ' mb-account-pill--closed' : ''; ?>">
                                <?php echo esc_html(wc_get_order_status_name($order->get_status())); ?>
                            </span>
                        </span>
                        <span class="mb-account-orders__total"><?php echo wp_kses_post($order->get_formatted_order_total()); ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php
    /*
     * Delivering to, and Your details.
     *
     * Both go for an international partner, and the wrapper goes with them
     * rather than being left to render an empty grid. Each is a summary of
     * something they can no longer open: the addresses and account details
     * tabs are gone, so a panel whose only purpose is to link to them is
     * furniture.
     */
    ?>
    <?php if (!$mb_international) : ?>
    <div class="mb-account-dash__columns">
        <div>
            <h3 class="mb-account-section"><?php esc_html_e('Delivering to', 'granola'); ?></h3>

            <?php $shipping = wc_get_account_formatted_address('shipping'); ?>

            <p class="mb-account-dash__summary">
                <?php
                echo $shipping
                    ? wp_kses_post($shipping)
                    : esc_html__('You have not added a delivery address yet.', 'granola');
                ?>
            </p>

            <a class="mb-account-link" href="<?php echo esc_url($addresses_url); ?>">
                <?php esc_html_e('Manage addresses', 'granola'); ?>
            </a>
        </div>

        <div>
            <h3 class="mb-account-section"><?php esc_html_e('Your details', 'granola'); ?></h3>

            <p class="mb-account-dash__summary">
                <?php echo esc_html(trim($customer->get_first_name() . ' ' . $customer->get_last_name())); ?><br>
                <?php echo esc_html($customer->get_email()); ?><br>
                <?php
                $registered = $customer->get_date_created();
                if ($registered) {
                    /* translators: %s: the month and year the customer registered. */
                    printf(esc_html__('Member since %s', 'granola'), esc_html(wc_format_datetime($registered, 'F Y')));
                }
                ?>
            </p>

            <a class="mb-account-link" href="<?php echo esc_url($details_url); ?>">
                <?php esc_html_e('Edit account details', 'granola'); ?>
            </a>
        </div>
    </div>
    <?php endif; ?>

</div>

<?php

/**
 * My Account dashboard.
 *
 * @since 2.6.0
 */
do_action('woocommerce_account_dashboard');
