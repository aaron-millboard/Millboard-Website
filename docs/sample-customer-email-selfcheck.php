<?php

/**
 * Self-check for the sample-order customer email guard. No WordPress needed:
 *
 *   php docs/sample-customer-email-selfcheck.php
 *   MB_OPTION_OFF=1 php docs/sample-customer-email-selfcheck.php   (kill switch thrown)
 *
 * Exits non-zero and says which case failed. docs/ is in .deployignore.
 *
 * THE INVARIANTS
 *  1. A partner's OWN address is refused always, whatever their provider and whatever
 *     the kill switch says. That is the case that actually happened: a distributor on
 *     25 Nov 2026 and an installer on 4 Dec 2026, both entering their own address,
 *     each overwriting their own HubSpot contact because feed #8165 matches on it.
 *  2. A COLLEAGUE's address is refused on a company domain and ALLOWED on a free one.
 *     97 of 1056 partner accounts are on a free provider, 45 of them gmail.com, and so
 *     are most UK homeowners: blocking gmail.com wholesale would reject the majority of
 *     a gmail-based partner's genuine customers. Both halves are the same invariant and
 *     getting either one wrong is a bug.
 *  3. A synthetic address is UNIQUE PER ORDER. One shared value would merge every
 *     no-email order onto a single HubSpot contact, which is the original bug wearing a
 *     different hat -- a@a.com on four live orders is it already happening.
 *  4. A synthetic address is never mailed to. It is on millboard.com, so mailing it
 *     sends a customer's "your samples are on the way" to us rather than bouncing.
 *     The rep still gets their copy.
 *  5. The kill switch relaxes the DOMAIN rule only. It can be thrown over a holiday to
 *     stop a wrong refusal costing an order; it must not re-open invariant 1.
 *
 * NOT COVERED HERE, and it cannot be: the order number plugin assigns the display
 * number on the first save(), and until then get_order_number() returns a well
 * formed WRONG value built from the row id. apply_address() saves before building
 * the address for that reason. Proving it needs a real order, so it is checked on
 * staging rather than pretended at here.
 *
 * MB_OPTION_OFF=1 runs every case with millboard_sample_block_own_domain at 0. The
 * colleague cases flip to allowed by design; the own-address cases must NOT.
 */

namespace {
    // Made up: a partner on a company domain, and one on a free provider.
    define('MB_PARTNER', 'will@greenbee-landscapes.co.uk');
    define('MB_FREEMAIL', 'someinstaller@gmail.com');

    $GLOBALS['mb_user'] = MB_PARTNER;
    $GLOBALS['mb_block'] = !getenv('MB_OPTION_OFF');

    /*
     * The class calls WordPress with a leading backslash, so every stub below
     * has to be GLOBAL. Putting them in Theme\WooCommerce instead is silently
     * wrong: the file parses, and then nothing is stubbed at all.
     */
    function get_option(string $name, $default = false)
    {
        return 'millboard_sample_block_own_domain' === $name ? $GLOBALS['mb_block'] : $default;
    }

    function get_userdata($id)
    {
        return $GLOBALS['mb_user']
            ? (object) ['ID' => 1, 'user_email' => $GLOBALS['mb_user']]
            : false;
    }

    function get_current_user_id(): int
    {
        return 1;
    }

    function apply_filters(string $hook, $value, ...$rest)
    {
        return $value;
    }

    function __(string $text, string $domain = ''): string
    {
        return $text;
    }

    function is_email($email)
    {
        return (bool) filter_var((string) $email, FILTER_VALIDATE_EMAIL);
    }

    function sanitize_email($email): string
    {
        return (string) $email;
    }

    function wp_unslash($value)
    {
        return $value;
    }

    function sanitize_text_field($str): string
    {
        return trim((string) $str);
    }

    function sanitize_textarea_field($str): string
    {
        return trim((string) $str);
    }

    /** Just enough of WooCommerce's order for the cases below. */
    class WC_Order
    {
        /** @var array<string,string> */
        public array $meta = [];

        public function __construct(private string $number = '', private int $id = 0)
        {
        }

        public function get_order_number(): string
        {
            return '' !== $this->number ? $this->number : (string) $this->id;
        }

        public function get_id(): int
        {
            return $this->id;
        }

        public function get_meta(string $key)
        {
            return $this->meta[$key] ?? '';
        }
    }
}

namespace Theme\WooCommerce {
    /** These two are only reached for their constants. */
    class SampleOrderReport
    {
        public const META_FLAG = '_millboard_sample_order';
    }

    class ConsentFields
    {
        public const CONSENT_FIELD = 'contact-consent-channels';
        public const AUDIENCE_FIELD = 'who-am-i';
    }

// ------------------------------------------------------------------ stubs

// WC_Order is global, not namespaced.
require_once __DIR__ . '/../Theme/WooCommerce/SampleOrderCheckout.php';

// ------------------------------------------------------------------ runner

$failures = 0;
$checks = 0;

function check(string $what, $got, $want): void
{
    global $failures, $checks;
    ++$checks;

    if ($got === $want) {
        return;
    }

    ++$failures;
    echo 'FAIL  ' . $what . "\n"
        . '      got  ' . var_export($got, true) . "\n"
        . '      want ' . var_export($want, true) . "\n";
}

$off = !$GLOBALS['mb_block'];
echo 'own-domain rule: ' . ($off ? 'OFF (kill switch)' : 'ON') . "\n\n";

// -- 1. The partner's own address, both provider kinds ---------------------
$GLOBALS['mb_user'] = MB_PARTNER;
check('own address on a company domain is refused', SampleOrderCheckout::is_own_address(MB_PARTNER), true);
check('own address, different case, is refused', SampleOrderCheckout::is_own_address(strtoupper(MB_PARTNER)), true);

$GLOBALS['mb_user'] = MB_FREEMAIL;
check('own address on a FREE provider is refused', SampleOrderCheckout::is_own_address(MB_FREEMAIL), true);

// -- 2. A colleague, by provider kind --------------------------------------
$GLOBALS['mb_user'] = MB_PARTNER;
check(
    'colleague on the same company domain is refused',
    SampleOrderCheckout::is_own_address('david@greenbee-landscapes.co.uk'),
    !$off
);

$GLOBALS['mb_user'] = MB_FREEMAIL;
check(
    'a DIFFERENT gmail address is allowed (most customers are on one)',
    SampleOrderCheckout::is_own_address('thecustomer@gmail.com'),
    false
);
check('gmail.com is never blocked wholesale', SampleOrderCheckout::own_blocked_domain(), '');

// -- A real customer, from either partner ----------------------------------
foreach ([MB_PARTNER, MB_FREEMAIL] as $who) {
    $GLOBALS['mb_user'] = $who;
    check('a genuine customer address is allowed', SampleOrderCheckout::is_own_address('someone@example.com'), false);
}

// -- Millboard's own domains stay with the internal rule -------------------
$GLOBALS['mb_user'] = 'rep@millboard.com';
check('our own domain is left to the internal list', SampleOrderCheckout::own_blocked_domain(), '');
check('a logged-out order has no own-domain rule', (function () {
    $GLOBALS['mb_user'] = '';

    return SampleOrderCheckout::own_blocked_domain();
})(), '');

// -- 3. Synthetic addresses are unique -------------------------------------
$a = SampleOrderCheckout::synthetic_email(new \WC_Order('UK-35511', 38119));
$b = SampleOrderCheckout::synthetic_email(new \WC_Order('UK-35512', 38120));

check('synthetic address is built from the display number', $a, 'dhl-samples-noreply+uk-35511@millboard.com');
check('two orders never share a synthetic address', $a === $b, false);
check('it is a valid address', (bool) filter_var($a, FILTER_VALIDATE_EMAIL), true);
check(
    'no order number falls back to the row id',
    SampleOrderCheckout::synthetic_email(new \WC_Order('', 38121)),
    'dhl-samples-noreply+38121@millboard.com'
);

// -- It is recognisable afterwards, including IT's bare form ---------------
check('our own address is recognised', SampleOrderCheckout::is_synthetic_email($a), true);
check("IT's un-suffixed address is recognised", SampleOrderCheckout::is_synthetic_email('dhl-samples-noreply@millboard.com'), true);
check('a real customer address is not', SampleOrderCheckout::is_synthetic_email('someone@example.com'), false);
check('nor another millboard.com address', SampleOrderCheckout::is_synthetic_email('rep@millboard.com'), false);

// -- 4. A synthetic address is never mailed --------------------------------
$order = new \WC_Order('UK-35511', 38119);
$order->meta = ['_millboard_sample_order' => 'yes', '_millboard_sample_placed_by_email' => MB_PARTNER];

check(
    'the synthetic address is dropped and the rep is mailed instead',
    SampleOrderCheckout::mail_customer_and_rep($a, $order),
    MB_PARTNER
);
check(
    'a real customer is still mailed, with the rep added',
    SampleOrderCheckout::mail_customer_and_rep('someone@example.com', $order),
    'someone@example.com,' . MB_PARTNER
);

$plain = new \WC_Order('UK-1', 1);
$plain->meta = [];
check('a normal shop order is untouched', SampleOrderCheckout::mail_customer_and_rep($a, $plain), $a);

// -- 5. knows_email reads the answer, and only "Yes" ------------------------
check('Yes reveals the box', SampleOrderCheckout::knows_email(['know_email' => 'Yes']), true);
check('No does not', SampleOrderCheckout::knows_email(['know_email' => 'No']), false);
check('a missing answer does not', SampleOrderCheckout::knows_email([]), false);
check('and neither does anything else', SampleOrderCheckout::knows_email(['know_email' => 'yes please']), false);

/*
 * -- 6. The server backstop, which is what a scripted post meets -----------
 *
 * checkout_field() returns [] with no WooCommerce loaded, so the consent and
 * persona rules below it stay out of the way and these cases see the email
 * rule on its own.
 */
$GLOBALS['mb_user'] = MB_PARTNER;

$base = [
    'follow_up' => 'No',
    'customer_first_name' => 'Pat',
    'customer_last_name' => 'Morgan',
    'billing_address_1' => '1 Example Street',
    'billing_postcode' => 'CV3 4GA',
    'billing_phone' => '02476 439943',
];

$missing = static fn (array $extra): array => SampleOrderCheckout::missing_required($extra + $base);

check('answering No needs no email at all', $missing(['know_email' => 'No']), []);
check(
    'answering Yes and leaving it blank is refused',
    \in_array('Customer email address', $missing(['know_email' => 'Yes']), true),
    true
);
check(
    'answering Yes with a real address is accepted',
    $missing(['know_email' => 'Yes', 'customer_email' => 'someone@example.com']),
    []
);
check('no answer at all is refused', \count($missing([])) > 0, true);

/*
 * ⚠️ The case the whole change exists for. A scripted post can send
 * customer_email whatever the form showed, so the server has to refuse the
 * partner's own address rather than trusting the toggle in the template.
 */
check(
    'their own address is refused even when they answered Yes',
    \count($missing(['know_email' => 'Yes', 'customer_email' => MB_PARTNER])) > 0,
    true
);
check(
    'and a value left in the box is IGNORED when they answered No',
    $missing(['know_email' => 'No', 'customer_email' => MB_PARTNER]),
    []
);

/*
 * THE ONE THAT MATTERED.
 *
 * posted() is a WHITELIST. Every other case here builds its array by hand and
 * so never goes through it, which is exactly how a required field that posted()
 * drops reached production: the form refused every submission with "Whether you
 * know the customer's email address is required", whatever the user picked, and
 * emptied the basket doing it.
 *
 * So round-trip a COMPLETE, VALID form through the real $_POST and assert that
 * nothing is missing afterwards. No list of field names to keep in step: if
 * posted() silently drops anything missing_required() insists on, this fails.
 */
$_POST = [
    'follow_up'           => 'No',
    'know_email'          => 'Yes',
    'customer_email'      => 'pat.morgan@example.com',
    'customer_first_name' => 'Pat',
    'customer_last_name'  => 'Morgan',
    'billing_address_1'   => '1 Example Street',
    'billing_postcode'    => 'CV3 4GA',
    'billing_phone'       => '02476 439943',
];

check(
    'a complete form survives the real POST path',
    SampleOrderCheckout::missing_required(SampleOrderCheckout::posted()),
    []
);

// ... and the answer itself arrives, rather than defaulting to "No" by accident.
check(
    'the know_email answer survives posted()',
    SampleOrderCheckout::posted()['know_email'] ?? '(DROPPED by posted())',
    'Yes'
);

$_POST = [];

echo "\n" . $checks . ' checks, ' . $failures . " failed\n";

    exit($failures > 0 ? 1 : 0);
}
