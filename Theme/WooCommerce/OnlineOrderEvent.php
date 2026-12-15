<?php

namespace Theme\WooCommerce;

/**
 * Tells the browser, once, that a paid order with a real product has just been placed.
 *
 * WHY THIS EXISTS. The FR Shopping test (launch Tue 5 Jan 2027) is judged on one figure: what
 * people spent on products, ex VAT, after discount, without delivery. The browser tags cannot
 * produce it. They scrape the order total off the page, which includes VAT and delivery, and a
 * paid sample basket (a delivery charge on free samples) has a total above zero, so a "value
 * above zero" test counts samples as sales. Only the site knows which lines are samples.
 *
 * WHAT IT DOES. On the order-received page it pushes one extra dataLayer event, `online_order`
 * (transaction_id, value, currency, event_id). Google Tag Manager listens for it on the FR shop
 * only, for the Google Ads "Online order" conversion and the Meta OnlineOrder event. The GA4
 * `purchase` event, pushed by the mu-plugin `mb-ga4-purchase.php`, is deliberately left alone.
 * This runs on every locale's shop; a shop with no tag listening for it simply ignores it.
 *
 * WHAT COUNTS
 *   - the order is paid (WooCommerce's own is_paid) and its total is above zero;
 *   - sample lines never count. A line is a sample by the theme's own test, with the same guard
 *     OrderEssentials uses: a simple product is never a sample, because Utils::is_sample() reads
 *     "no default variant" as "sample", and a simple product has none;
 *   - the value is the non-sample lines only: ex VAT, after any discount, without delivery or
 *     fees, in the order's own currency;
 *   - an order whose non-sample lines total zero does not count.
 *
 * ONCE PER ORDER. The same idea as the purchase mu-plugin, with its own flag so the two cannot
 * interfere: the first time the page renders for an order the flag is written and the event is
 * printed, and any later render prints nothing. A reload or a restored tab cannot resend it
 * (and OrderReceivedCache stops the browser restoring the page at all).
 *
 * IT MUST NEVER BREAK THE PAGE. Everything runs inside try/catch. A failure means a missing
 * event, never a broken thank-you page.
 *
 * KNOWN EDGE, SHARED WITH THE REST OF THE THEME. Utils::is_sample() calls a variation a sample
 * when it cannot find the product's default variant among the available variations (for example
 * the default is out of stock and hidden). A line like that would not count. The self-check pins
 * this so it stays visible rather than surprising anyone.
 */
class OnlineOrderEvent
{
    public const EVENT = 'online_order';

    /**
     * Order meta flag, written the first time the event is printed for an order.
     */
    public const SENT_META = '_mb_online_order_sent';

    public static function init(): void
    {
        // Priority 20: after the default-priority thank-you handlers, so none of them depends on this.
        \add_action('woocommerce_thankyou', [__CLASS__, 'render'], 20, 1);
    }

    /**
     * Print the event for this order, once, if it qualifies.
     *
     * @param mixed $order_id
     */
    public static function render($order_id): void
    {
        try {
            $order = \wc_get_order($order_id);

            if (! $order instanceof \WC_Order || $order->get_meta(self::SENT_META)) {
                return;
            }

            $payload = self::payload($order);

            if (null === $payload) {
                return;
            }

            // Flag first, print second: if the flag cannot be written nothing is printed, so the
            // worst case is a missing event and never a second one.
            $order->update_meta_data(self::SENT_META, gmdate('c'));
            $order->save_meta_data();

            // HEX_TAG and HEX_AMP keep any odd character in an order number from closing the script.
            echo '<script>window.dataLayer=window.dataLayer||[];window.dataLayer.push('
                . \wp_json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP)
                . ');</script>';
        } catch (\Throwable $e) {
            // Analytics never gets to break the thank-you page.
            return;
        }
    }

    /**
     * The event for an order, or null when the order must not produce one.
     *
     * Pure apart from reading the order, so the self-check can run it against fabricated orders.
     *
     * @return array<string, mixed>|null
     */
    public static function payload(\WC_Order $order): ?array
    {
        if (! $order->is_paid() || (float) $order->get_total() <= 0) {
            return null;
        }

        $value = self::non_sample_value($order);

        if ($value <= 0) {
            return null;
        }

        return [
            'event'          => self::EVENT,
            'transaction_id' => (string) $order->get_order_number(),
            'value'          => $value,
            'currency'       => strtoupper((string) $order->get_currency()),
            // <blog id>-<order id>: the ID the Meta Purchase tag already sends as its event ID, and
            // the same one EventPayload::event_id() builds. Order IDs are only unique per locale.
            'event_id'       => \get_current_blog_id() . '-' . $order->get_id(),
        ];
    }

    /**
     * What the non-sample product lines add up to: ex VAT, after discount, no delivery, no fees.
     */
    private static function non_sample_value(\WC_Order $order): float
    {
        $value = 0.0;

        // get_items() is the product lines only. Shipping and fees are separate item types.
        foreach ($order->get_items() as $item) {
            if (! $item instanceof \WC_Order_Item_Product) {
                continue;
            }

            $product = $item->get_product();

            // A line whose product no longer exists cannot be classified, so it does not count.
            if (! $product instanceof \WC_Product || self::is_sample_line($product)) {
                continue;
            }

            // The line total: after discounts, before tax.
            $value += (float) $item->get_total();
        }

        return round($value, 2);
    }

    /**
     * Same test OrderEssentials::is_sample_product() applies.
     */
    private static function is_sample_line(\WC_Product $product): bool
    {
        if ($product->is_type('simple')) {
            return false;
        }

        return Utils::is_sample($product) === true;
    }
}
