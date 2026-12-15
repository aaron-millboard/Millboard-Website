<?php

/**
 * Self-check for the `online_order` dataLayer event. No WordPress needed:
 *
 *   php docs/online-order-event-selfcheck.php
 *
 * Exits non-zero and says which case failed. docs/ is in .deployignore.
 *
 * THE INVARIANT: the event fires once per paid order, and its value is the ex-VAT,
 * after-discount total of the NON-SAMPLE product lines only. A basket of samples with a paid
 * delivery charge has an order total above zero and must produce nothing, and delivery, fees
 * and VAT must never reach the value. Everything else is a case of that, or of "never break the
 * thank-you page".
 *
 * It loads the REAL Theme\WooCommerce\Utils (the theme's own sample test, which needs PHP 8.4
 * for array_find) and the REAL class under test. Only WooCommerce itself is faked. The product
 * fixtures are shaped to the theme's rule, "a sample is a variation that is not the default
 * variant, and a simple product is never one"; they are not rows copied from the catalogue, so
 * the first staging test order is the check that real boards land on the right side of it.
 *
 * MB_NAIVE=1 runs the same cases against the rule the browser tags apply today (any order with
 * a total above zero counts, at the order total). That run has to fail, or the cases prove
 * nothing. MB_CLASS=<path> loads a copy of the class instead, which is how the mutation runs
 * put each guard to the test.
 */

namespace {
    $failed = 0;
    $total = 0;
    $hooks = [];
    $orders = [];
    $products = [];

    // WooCommerce's own class names, which the theme's type hints need exactly.
    // phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses,Squiz.Classes.ValidClassName.NotCamelCaps
    class WC_Product
    {
        public function __construct(
            private int $id,
            private string $type,
            private int $parent_id = 0,
            private array $attributes = [],
            private array $defaults = [],
            private array $variations = []
        ) {
        }

        public function get_id()
        {
            return $this->id;
        }

        public function get_type()
        {
            return $this->type;
        }

        public function is_type($type)
        {
            return $this->type === $type;
        }

        public function get_parent_id()
        {
            return $this->parent_id;
        }

        public function get_attributes()
        {
            return $this->attributes;
        }

        public function get_default_attributes()
        {
            return $this->defaults;
        }

        public function get_available_variations($format = 'array')
        {
            return $this->variations;
        }
    }

    class WC_Order_Item_Product
    {
        public function __construct(private $product, private float $subtotal, private float $total)
        {
        }

        public function get_product()
        {
            return $this->product;
        }

        // WooCommerce hands these back as strings.
        public function get_subtotal()
        {
            return (string) $this->subtotal;
        }

        public function get_total()
        {
            return (string) $this->total;
        }
    }

    class WC_Order
    {
        public array $meta = [];

        public function __construct(
            private int $id,
            private string $number,
            private bool $paid,
            private float $total,
            private string $currency,
            private array $items
        ) {
        }

        public function is_paid()
        {
            return $this->paid;
        }

        public function get_total()
        {
            return (string) $this->total;
        }

        public function get_items()
        {
            return $this->items;
        }

        public function get_order_number()
        {
            return $this->number;
        }

        public function get_currency()
        {
            return $this->currency;
        }

        public function get_id()
        {
            return $this->id;
        }

        public function get_meta($key)
        {
            return $this->meta[$key] ?? '';
        }

        public function update_meta_data($key, $value)
        {
            $this->meta[$key] = $value;
        }

        public function save_meta_data()
        {
        }
    }

    // phpcs:enable PSR1.Classes.ClassDeclaration.MultipleClasses,Squiz.Classes.ValidClassName.NotCamelCaps

    function add_action(string $hook, $callback, int $priority = 10, int $args = 1): bool
    {
        global $hooks;
        $hooks[] = [$hook, $priority, $args];

        return true;
    }

    function wc_get_order($id)
    {
        global $orders;

        if (999 === $id) {
            throw new RuntimeException('database has gone away');
        }

        return $orders[$id] ?? false;
    }

    function wc_get_product($id)
    {
        global $products;

        return $products[$id] ?? false;
    }

    function wp_json_encode($data, $options = 0)
    {
        return json_encode($data, $options);
    }

    function get_current_blog_id()
    {
        return 7;
    }

    function check(string $label, $actual, $expected): void
    {
        global $failed, $total;
        ++$total;

        if ($actual !== $expected) {
            ++$failed;
            printf("FAIL  %-46s\n        expected %s\n        got      %s\n", $label, var_export($expected, true), var_export($actual, true));
        }
    }

    /** A variable product: its default variation is the board, the others are sample sizes. */
    function variable(int $id, array $defaults, array $variants): array
    {
        global $products;
        $made = [];

        foreach ($variants as $variant_id => $attributes) {
            $made[$variant_id] = $products[$variant_id] = new WC_Product($variant_id, 'variation', $id, $attributes);
        }

        $products[$id] = new WC_Product($id, 'variable', 0, [], $defaults, array_values($made));

        return $made;
    }

    function line($product, float $total, ?float $subtotal = null): WC_Order_Item_Product
    {
        return new WC_Order_Item_Product($product, $subtotal ?? $total, $total);
    }

    function order(int $id, string $number, bool $paid, float $total, array $items, string $currency = 'EUR'): WC_Order
    {
        global $orders;

        return $orders[$id] = new WC_Order($id, $number, $paid, $total, $currency, $items);
    }

    /** What the browser tags do today: any order above zero counts, at the order total. */
    function naive_payload(WC_Order $order): ?array
    {
        if ((float) $order->get_total() <= 0) {
            return null;
        }

        return [
            'event'          => 'online_order',
            'transaction_id' => $order->get_order_number(),
            'value'          => (float) $order->get_total(),
            'currency'       => $order->get_currency(),
            'event_id'       => '7-' . $order->get_id(),
        ];
    }

    function payload_of(WC_Order $order): ?array
    {
        if (getenv('MB_NAIVE')) {
            return naive_payload($order);
        }

        return \Theme\WooCommerce\OnlineOrderEvent::payload($order);
    }

    /** Runs the thank-you hook for an order and returns what it printed. */
    function render(int $id): string
    {
        ob_start();
        \Theme\WooCommerce\OnlineOrderEvent::render($id);

        return (string) ob_get_clean();
    }

    /** The pushed object, read back out of the printed script, or null when nothing was printed. */
    function pushed(string $html): ?array
    {
        if (! preg_match('/dataLayer\.push\((.*)\);<\/script>$/s', $html, $m)) {
            return null;
        }

        return json_decode($m[1], true);
    }

    require __DIR__ . '/../Theme/WooCommerce/Utils.php';
    require getenv('MB_CLASS') ?: __DIR__ . '/../Theme/WooCommerce/OnlineOrderEvent.php';

    // ---- fixtures -------------------------------------------------------------------------
    [$board, $small, $large] = array_values(variable(100, ['pa_pack' => 'board'], [
        101 => ['pa_pack' => 'board'],
        102 => ['pa_pack' => 'small-sample'],
        103 => ['pa_pack' => 'large-sample'],
    ]));
    $pedestal = new WC_Product(200, 'simple');

    // A variation whose parent shows no available variations, so its default cannot be found.
    $orphan = variable(110, ['pa_pack' => 'board'], [111 => ['pa_pack' => 'board']])[111];
    $products[110] = new WC_Product(110, 'variable', 0, [], ['pa_pack' => 'board'], []);

    // Every total below is a real shape: delivery and 20% VAT sit in the order total, never in a line.
    order(1, 'FR-1001', true, 168.00, [line($board, 120.00)]);                              // 120 + 20 delivery + 28 VAT
    order(2, 'FR-1002', true, 7.20, [line($small, 0.00), line($large, 0.00)]);              // free samples, 6 delivery + 1.20 VAT
    order(3, 'FR-1003', true, 127.20, [line($board, 100.00), line($small, 0.00), line($large, 0.00)]);
    order(4, 'FR-1004', true, 42.60, [line($pedestal, 35.50)]);                             // a simple product is a product
    order(5, 'FR-1005', true, 180.00, [line($board, 150.00, 200.00)]);                      // 200 less a 50 coupon
    order(6, 'FR-1006', false, 168.00, [line($board, 120.00)]);                             // on hold, not paid
    order(7, 'FR-1007', true, 0.00, [line($board, 0.00, 120.00)]);                          // 100% coupon, nothing paid
    order(8, 'FR-1008', true, 168.00, [line(false, 80.00), line($board, 120.00)]);          // a deleted product on a line
    order(9, 'FR-1009', true, 144.36, [line($board, 40.10), line($board, 80.20)]);          // 40.10 + 80.20 is 120.30000000000001 in floats
    order(10, 'FR-1010', true, 25.00, [line($orphan, 20.00)]);                              // KNOWN EDGE, see the class
    order(11, 'FR-1011', true, 168.00, [line($board, 120.00)], 'eur');
    order(12, 'FR-1012</script><script>alert(1)&', true, 168.00, [line($board, 120.00)]);
    order(13, 'FR-1013', true, 60.00, [line($small, 0.00), line($pedestal, 35.50), line($board, 10.25)]);
    order(14, 'FR-1014', true, 0.00, [line($board, 120.00)]);                               // paid in full by a voucher, taken off as a negative fee

    // ---- the value: product lines only, samples never -----------------------------------------
    $value = fn (int $id) => ($p = payload_of($GLOBALS['orders'][$id])) ? $p['value'] : null;

    check('board only: the line, not the order total', $value(1), 120.0);
    check('samples only, delivery paid: nothing', $value(2), null);
    check('board plus samples: the board only', $value(3), 100.0);
    check('simple product counts', $value(4), 35.5);
    check('after discount, not the pre-discount subtotal', $value(5), 150.0);
    check('not paid: nothing', $value(6), null);
    check('paid but nothing taken: nothing', $value(7), null);
    check('a deleted product line is skipped', $value(8), 120.0);
    check('lines add up, rounded to cents', $value(9), 120.3);
    check('order total zero, lines not: nothing (as the purchase event)', $value(14), null);
    check('KNOWN EDGE: default variant not found counts as a sample', $value(10), null);
    check('sample, simple and board together', $value(13), 45.75);

    // ---- the payload ----------------------------------------------------------------------------
    check('payload is exactly the five agreed fields', payload_of($orders[1]), [
        'event'          => 'online_order',
        'transaction_id' => 'FR-1001',
        'value'          => 120.0,
        'currency'       => 'EUR',
        'event_id'       => '7-1',
    ]);
    check('currency is upper case', payload_of($orders[11])['currency'] ?? null, 'EUR');

    // ---- the page: once per order, safe to print, never breaks ----------------------------------
    $first = render(1);
    // JSON drops the ".0" (120.0 goes out as 120), so compare what the browser receives.
    $wire = json_decode(json_encode(payload_of($orders[1])), true);
    check('first render prints the event', pushed($first), $wire);
    check('first render sets the sent flag', '' !== $orders[1]->get_meta('_mb_online_order_sent'), true);
    check('second render prints nothing', render(1), '');
    check('a reload after that still prints nothing', render(1), '');

    check('samples only: nothing printed', render(2), '');
    check('samples only: no flag, so a later payment can still fire', $orders[2]->get_meta('_mb_online_order_sent'), '');

    $hostile = render(12);
    check('order number cannot close the script', substr_count($hostile, '</script>'), 1);
    check('order number cannot open another tag', strpos($hostile, '<script>alert'), false);
    check('order number survives the round trip', pushed($hostile)['transaction_id'] ?? null, 'FR-1012</script><script>alert(1)&');

    $thrown = null;
    try {
        $out = render(999);
    } catch (\Throwable $e) {
        $thrown = $e->getMessage();
    }
    check('a failure inside never reaches the page', [$thrown, $out ?? null], [null, '']);
    check('an order that does not exist prints nothing', render(404), '');

    // ---- wiring ------------------------------------------------------------------------------
    \Theme\WooCommerce\OnlineOrderEvent::init();
    check('hooked on woocommerce_thankyou at priority 20, one argument', $hooks, [['woocommerce_thankyou', 20, 1]]);

    printf("\n%d checks, %d failed\n", $total, $failed);

    exit($failed > 0 ? 1 : 0);
}
