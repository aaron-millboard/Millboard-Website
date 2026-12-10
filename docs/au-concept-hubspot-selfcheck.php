<?php

/**
 * Self-check for Theme\Hubspot\ConceptAuOrders (AU orders to Concept Materials' HubSpot form).
 * No WordPress needed:
 *
 *   php docs/au-concept-hubspot-selfcheck.php
 *   MB_NO_AS=1 php docs/au-concept-hubspot-selfcheck.php      (Action Scheduler absent)
 *
 * Exits non-zero and says which case failed. docs/ is in .deployignore.
 *
 * THE INVARIANTS
 *  1. Only an AU residential order is ever posted: the home path is exactly /en-au. The en-ie and
 *     en-au sites both read en_GB from get_locale(), and /en-au/commercial/ reads en-au through
 *     RegionalPricing::current_locale(), so neither is a safe gate.
 *  2. Nothing is posted that Concept did not list, an order is posted once, and only a new order (a
 *     day old at most) is posted: nothing completes orders on these sites today, so a bulk
 *     completion one day must not send the whole backlog.
 *  3. A failure never loses the order silently, and never writes customer data to a note or a log.
 *  4. A 2xx is "posted", never "sent": HubSpot's form endpoint answers 200 to an invalid email as
 *     readily as to a real order (measured 10 Dec 2026), so the note and the log keep what HubSpot
 *     said (status, its reference, the start of its reply) without customer data. Product names go
 *     as plain text, not HTML-escaped.
 *
 * MB_CLASS=<file> runs the same cases against another copy of the class. That is how the baseline
 * runs: a copy mutated back to get_locale() (or with a case removed) has to FAIL, or the cases
 * prove nothing. Names and addresses below are made up.
 */

$mb = ['hooks' => [], 'home' => '', 'orders' => [], 'posts' => [], 'responses' => [], 'jobs' => [], 'logs' => []];

define('DAY_IN_SECONDS', 86400); // WordPress's own constant

function add_action(string $hook, callable $cb, int $priority = 10, int $args = 1): bool
{
    global $mb;
    $mb['hooks'][$hook][$priority][] = $cb;

    return true;
}

function do_action(string $hook, ...$args): void
{
    global $mb;
    $by_priority = $mb['hooks'][$hook] ?? [];
    ksort($by_priority);

    foreach ($by_priority as $callbacks) {
        foreach ($callbacks as $callback) {
            $callback(...$args);
        }
    }
}

function get_option(string $name, $default = false)
{
    global $mb;

    return 'home' === $name ? $mb['home'] : $default;
}

function get_locale(): string
{
    return 'en_GB'; // what en-gb, en-ie and en-au all say
}

function wp_parse_url($url, $component = -1)
{
    return parse_url($url, $component);
}

function wc_get_order($id)
{
    global $mb;

    return $mb['orders'][$id] ?? false;
}

function wc_get_checkout_url(): string
{
    return 'https://www.millboard.com/en-au/checkout/';
}

function wp_json_encode($value)
{
    return json_encode($value);
}

class WP_Error
{
    public function __construct(public $code = '', public $message = '')
    {
    }

    public function get_error_code()
    {
        return $this->code;
    }

    public function get_error_message()
    {
        return $this->message;
    }
}

function is_wp_error($value): bool
{
    return $value instanceof WP_Error;
}

function wp_remote_post(string $url, array $args)
{
    global $mb;
    $mb['posts'][] = ['url' => $url, 'args' => $args];

    return array_shift($mb['responses']) ?? ['response' => ['code' => 200], 'body' => '{"inlineMessage":"ok"}'];
}

function wp_remote_retrieve_response_code($response)
{
    return $response['response']['code'] ?? '';
}

function wp_remote_retrieve_body($response)
{
    return $response['body'] ?? '';
}

function wp_remote_retrieve_header($response, string $header)
{
    return is_array($response) ? ($response['headers'][strtolower($header)] ?? '') : '';
}

function wc_get_logger()
{
    return new class {
        public function log($level, $message, $context = [])
        {
            global $mb;
            $mb['logs'][] = $level . ': ' . $message;
        }
    };
}

if (!getenv('MB_NO_AS')) {
    function as_has_scheduled_action(string $hook, $args = null, string $group = ''): bool
    {
        global $mb;

        foreach ($mb['jobs'] as $job) {
            if ($job['hook'] === $hook && $job['args'] === $args) {
                return true;
            }
        }

        return false;
    }

    function as_enqueue_async_action(string $hook, array $args = [], string $group = ''): int
    {
        global $mb;
        $mb['jobs'][] = ['hook' => $hook, 'args' => $args, 'in' => 0, 'group' => $group];

        return 1;
    }

    function as_schedule_single_action(int $timestamp, string $hook, array $args = [], string $group = ''): int
    {
        global $mb;
        $mb['jobs'][] = ['hook' => $hook, 'args' => $args, 'in' => $timestamp - time(), 'group' => $group];

        return 1;
    }
}

class FakeDate
{
    public function __construct(private string $ymd, private int $placed = 0)
    {
    }

    public function date(string $format): string
    {
        return $format === 'Y-m-d' ? $this->ymd : '?';
    }

    public function getTimestamp(): int
    {
        return $this->placed;
    }
}

class FakeItem
{
    public function __construct(private string $name, private int $qty)
    {
    }

    public function get_name()
    {
        return $this->name;
    }

    public function get_quantity()
    {
        return $this->qty;
    }
}

class WC_Order
{
    public array $meta = [];
    public array $notes = [];
    public int $saves = 0;

    public function __construct(public int $id, public array $d, public array $items)
    {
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

    public function save()
    {
        ++$this->saves;

        return $this->id;
    }

    public function add_order_note($note)
    {
        $this->notes[] = $note;

        return 1;
    }

    public function get_order_number()
    {
        return $this->d['number'];
    }

    public function get_billing_email()
    {
        return $this->d['email'];
    }

    public function get_billing_first_name()
    {
        return $this->d['first'];
    }

    public function get_billing_last_name()
    {
        return $this->d['last'];
    }

    public function get_billing_country()
    {
        return $this->d['country'];
    }

    public function get_billing_address_1()
    {
        return $this->d['address1'];
    }

    public function get_billing_address_2()
    {
        return $this->d['address2'];
    }

    public function get_billing_city()
    {
        return $this->d['city'];
    }

    public function get_billing_state()
    {
        return $this->d['state'];
    }

    public function get_billing_postcode()
    {
        return $this->d['zip'];
    }

    public function get_billing_phone()
    {
        return $this->d['phone'];
    }

    public function get_date_created()
    {
        return $this->d['date'] ? new FakeDate($this->d['date'], time() - $this->d['age']) : null;
    }

    public function get_items()
    {
        return $this->items;
    }
}

require getenv('MB_CLASS') ?: __DIR__ . '/../Theme/Hubspot/ConceptAuOrders.php';

use Theme\Hubspot\ConceptAuOrders as C;

C::init();

$failed = 0;
$total = 0;

function check(string $label, $actual, $expected): void
{
    global $failed, $total;
    ++$total;

    if ($actual !== $expected) {
        ++$failed;
        printf("FAIL  %-60s\n        expected %s\n        got      %s\n", $label, var_export($expected, true), var_export($actual, true));
    }
}

/** An AU order the way WooCommerce holds it after the checkout. */
function order(int $id = 501, array $meta = [], array $d = [], ?array $items = null): WC_Order
{
    global $mb;

    $order = new WC_Order($id, $d + [
        'number'   => 'AU10051',
        'email'    => 'jane.citizen@example.com',
        'first'    => 'Jane',
        'last'     => 'Citizen',
        'country'  => 'AU',
        'address1' => '1 Example Street',
        'address2' => 'Unit 2',
        'city'     => 'Perth',
        'state'    => 'WA',
        'zip'      => '6000',
        'phone'    => '0400 000 000',
        'date'     => '2026-12-10',
        'age'      => 60, // seconds since it was placed
    ], $items ??[new FakeItem('Enhanced Grain - Antique Oak', 1)]);

    $order->meta = $meta + [
        'who-am-i'                  => 'Homeowner',
        'project-start-time'        => 'Within 3 months',
        'project-size'              => 'Less than 20 m²',
        'how-did-you-hear-about-us' => 'Google',
        'additional-comments'       => 'Hello',
    ];
    $mb['orders'][$id] = $order;

    return $order;
}

/** What WooCommerce does when an order reaches processing. */
function processing(int $id): void
{
    do_action('woocommerce_order_status_processing', $id);
}

/** What Action Scheduler does: run everything queued, in order, until nothing is left. */
function run_jobs(): void
{
    global $mb;

    while ($mb['jobs']) {
        $job = array_shift($mb['jobs']);
        do_action($job['hook'], ...$job['args']);
    }
}

function reset_world(string $home = 'https://www.millboard.com/en-au'): void
{
    global $mb;
    $mb['home'] = $home;
    $mb['orders'] = $mb['posts'] = $mb['responses'] = $mb['jobs'] = $mb['logs'] = [];
}

function names(array $body): array
{
    return array_column($body['fields'], 'name');
}

function sent_value(array $body, string $name)
{
    foreach ($body['fields'] as $field) {
        if ($name === $field['name']) {
            return $field['value'];
        }
    }

    return null;
}

if (getenv('MB_NO_AS')) {
    // Action Scheduler is WooCommerce's. If it is missing the order is sent there and then.
    reset_world();
    order(1);
    processing(1);
    check('no Action Scheduler: posted inline, once', count($mb['posts']), 1);
    check('no Action Scheduler: flagged as sent', (bool) $mb['orders'][1]->meta['_mb_concept_au_sent'], true);

    reset_world();
    order(2, [], ['age' => 3 * 86400]);
    processing(2);
    check('no Action Scheduler: an old order is not posted', count($mb['posts']), 0);

    echo $failed ? "\n$failed of $total checks FAILED\n" : "\nAll $total checks passed (MB_NO_AS)\n";
    exit($failed ? 1 : 0);
}

// --- Wiring ----------------------------------------------------------------------------------
check('hooked on processing at 20', isset($mb['hooks']['woocommerce_order_status_processing'][20]), true);
check('hooked on completed at 20', isset($mb['hooks']['woocommerce_order_status_completed'][20]), true);
check('the queued action is registered', isset($mb['hooks'][C::ACTION][10]), true);

// --- 1. Which sites. get_locale() says en_GB for en-ie and en-au, so it could not tell these apart.
$sites = [
    'https://www.millboard.com/en-au'                           => true,
    'https://www.millboard.com/en-au/'                          => true,
    'https://www.millboard.com/EN-AU'                           => true,
    'https://stg-mbwctest-staging.kinsta.cloud/en-au'           => true,
    'http://millboard.local/en-au'                              => true,
    'https://www.millboard.com/en-gb'                           => false,
    'https://www.millboard.com/en-ie'                           => false,
    'https://www.millboard.com/en-us'                           => false,
    'https://www.millboard.com/de-de'                           => false,
    'https://www.millboard.com/fr-fr'                           => false,
    'https://www.millboard.com/en-au/commercial'                => false,
    'https://www.millboard.com/en-gb/commercial'                => false,
    'https://www.millboard.com'                                 => false,
];

foreach ($sites as $home => $expected) {
    reset_world($home);
    order(2);
    processing(2);
    check("queued=" . var_export($expected, true) . "  $home", count($mb['jobs']) === 1, $expected);
}

reset_world();
order(3);
do_action('woocommerce_order_status_completed', 3);
check('completed queues it too', count($mb['jobs']), 1);

reset_world();
order(4);
processing(4);
processing(4);
check('two status changes before the job runs: one job', count($mb['jobs']), 1);
check('queued with the order id and attempt 0', $mb['jobs'][0]['args'] ?? null, [4, 0]);

reset_world();
processing(999);
check('an order that does not exist queues nothing', count($mb['jobs']), 0);

// --- 1b. New orders only. Nothing completes an order on these sites, so they sit in processing for
// good; the day something starts completing or re-processing the backlog, old orders must not go.
$ages = ['a minute old' => [60, 1], '23 hours old' => [23 * 3600, 1], '25 hours old' => [25 * 3600, 0], 'from October' => [60 * 86400, 0]];

foreach ($ages as $label => [$age, $expected]) {
    foreach (['woocommerce_order_status_processing', 'woocommerce_order_status_completed'] as $hook) {
        reset_world();
        order(30, [], ['age' => $age]);
        do_action($hook, 30);
        check("queued=$expected  $label, $hook", count($mb['jobs']), $expected);
    }
}

reset_world();
order(31, [], ['age' => 60 * 86400]);
processing(31);
run_jobs();
check('an old order is never posted, even when the queue runs', count($mb['posts']), 0);

// --- 2. What is sent -------------------------------------------------------------------------
reset_world();
$o = order(5);
processing(5);
run_jobs();
check('one POST', count($mb['posts']), 1);
check('to the form Concept gave us', $mb['posts'][0]['url'], 'https://api.hsforms.com/submissions/v3/integration/submit/443088213/2028b8f7-0e34-4779-957d-98f9ee02b3d7');
check('as JSON', $mb['posts'][0]['args']['headers'], ['Content-Type' => 'application/json']);
check('with a timeout', $mb['posts'][0]['args']['timeout'], 10);

$body = json_decode($mb['posts'][0]['args']['body'], true);

check('the fields, in Concept\'s order', names($body), [
    'email', 'firstname', 'lastname', 'country', 'address', 'address_street_2', 'city', 'state', 'zip', 'phone',
    'who_am_i', 'project_start_time', 'project_size', 'how_did_you_hear_about_us', 'additional_comments',
    'woo_order_number', 'woo_order_date', 'woo_products',
]);
check('every field is on the contact object', array_unique(array_column($body['fields'], 'objectTypeId')), ['0-1']);
check('country is the WooCommerce code', sent_value($body, 'country'), 'AU');
check('state is the WooCommerce code', sent_value($body, 'state'), 'WA');
check('order number is the order number, not the id', sent_value($body, 'woo_order_number'), 'AU10051');
check('order date is YYYY-MM-DD', sent_value($body, 'woo_order_date'), '2026-12-10');
check('products: "Name xQty", as Concept\'s own file writes it', sent_value($body, 'woo_products'), 'Enhanced Grain - Antique Oak x1');
check('the five answers come from the keys the AU checkout stores them under', [
    sent_value($body, 'who_am_i'), sent_value($body, 'project_start_time'), sent_value($body, 'project_size'),
    sent_value($body, 'how_did_you_hear_about_us'), sent_value($body, 'additional_comments'),
], ['Homeowner', 'Within 3 months', '0-20m2', 'Google', 'Hello']);
check('context names the checkout', $body['context'], ['pageUri' => 'https://www.millboard.com/en-au/checkout/', 'pageName' => 'Millboard AU checkout']);

// Concept's own example payload, field for field.
reset_world();
order(6, ['who-am-i' => 'Homeowner'], ['first' => 'Jane', 'state' => 'WA', 'number' => 'AU10051']);
check('a field in Concept\'s example is shaped like theirs', C::payload($mb['orders'][6])['fields'][1], ['objectTypeId' => '0-1', 'name' => 'firstname', 'value' => 'Jane']);

// Conversions Concept asked for.
$who = ['Homeowner' => 'Homeowner', 'Installer / Contractor' => 'Installer / Contractor', 'Architect / Designer' => 'Architect / Designer',
    'Distributor / Reseller' => 'Dealer / Reseller', 'Commercial Client' => 'Commercial', "Distributor\u{00A0}/\u{00A0}Reseller" => 'Dealer / Reseller'];

foreach ($who as $stored => $expected) {
    reset_world();
    order(7, ['who-am-i' => $stored]);
    check("Who am I  $stored", sent_value(C::payload($mb['orders'][7]), 'who_am_i'), $expected);
}

$size = ['Less than 20 m²' => '0-20m2', "Less than 20\u{00A0}m²" => '0-20m2', 'less than 20 m2' => '0-20m2', '21-100m²' => '21-100m2',
    '21 - 100 m²' => '21-100m2', "21\u{2013}100m²" => '21-100m2', '100+m²' => '100+m2', '100+ m²' => '100+m2', ' 100+m² ' => '100+m2'];

foreach ($size as $stored => $expected) {
    reset_world();
    order(8, ['project-size' => $stored]);
    check("Project size  $stored", sent_value(C::payload($mb['orders'][8]), 'project_size'), $expected);
}

reset_world();
order(9, ['project-size' => '50-70m²']);
$p = C::payload($mb['orders'][9]);
check('an unrecognised size is left out, not sent', sent_value($p, 'project_size'), null);
check('...and the rest of the order still goes', sent_value($p, 'email'), 'jane.citizen@example.com');
check('...and it is logged', (bool) array_filter($mb['logs'], fn ($l) => str_contains($l, '50-70m²')), true);

// Blanks and structure.
reset_world();
order(10, ['additional-comments' => '', 'project-start-time' => ''], ['phone' => '', 'address2' => '  ']);
$p = C::payload($mb['orders'][10]);
check('blank answers are not sent', array_intersect(names($p), ['additional_comments', 'project_start_time', 'phone', 'address_street_2']), []);

reset_world();
order(11, [], ['email' => '']);
check('no email, no contact: nothing is posted', C::payload($mb['orders'][11]), null);
processing(11);
run_jobs();
check('...and no POST is made', count($mb['posts']), 0);

reset_world();
order(12, [], ['date' => '']);
check('no order date does not break it', sent_value(C::payload($mb['orders'][12]), 'woo_order_date'), null);

reset_world();
order(13, [], [], [new FakeItem('Enhanced Grain - Antique Oak', 1), new FakeItem('Weathered Oak - Driftwood', 2)]);
check('several products: one per line, quantity on each', sent_value(C::payload($mb['orders'][13]), 'woo_products'), "Enhanced Grain - Antique Oak x1\nWeathered Oak - Driftwood x2");

// WooCommerce holds item names HTML-escaped; Concept's field is plain text.
reset_world();
order(16, [], [], [new FakeItem('Board &amp; Batten+ - Shadow Line', 1), new FakeItem('Millboard&#039;s Lasta-Grip &#8211; Grey', 2)]);
check('product names are plain text, not HTML-escaped', sent_value(C::payload($mb['orders'][16]), 'woo_products'), "Board & Batten+ - Shadow Line x1\nMillboard's Lasta-Grip \u{2013} Grey x2");

reset_world();
order(14, ['additional-comments' => "  Call after 5pm  "], ['first' => ' Jane ']);
$p = C::payload($mb['orders'][14]);
check('values are trimmed', [sent_value($p, 'additional_comments'), sent_value($p, 'firstname')], ['Call after 5pm', 'Jane']);

// Concept's list and nothing else, whatever else the order carries.
reset_world();
order(15, ['_billing_company' => 'Secret Pty Ltd', 'would-you-like-a-lookbook' => '1', 'marketing-opt-in' => 'yes', 'website_persona' => 'x', '_fbp' => 'fb.1.2.3']);
check('nothing outside the 18 fields leaves the building', array_diff(names(C::payload($mb['orders'][15])), [
    'email', 'firstname', 'lastname', 'country', 'address', 'address_street_2', 'city', 'state', 'zip', 'phone', 'who_am_i',
    'project_start_time', 'project_size', 'how_did_you_hear_about_us', 'additional_comments', 'woo_order_number', 'woo_order_date', 'woo_products',
]), []);

// --- 3. Once, and failures ---------------------------------------------------------------------
reset_world();
$o = order(20);
processing(20);
run_jobs();
check('success sets the sent flag', (bool) $o->meta['_mb_concept_au_sent'], true);
check('success leaves a note on the order', $o->notes, ["Posted to Concept Materials' HubSpot form (HTTP 200)."]);
processing(20);
check('a sent order is not queued again', count($mb['jobs']), 0);
C::dispatch(20, 0);
check('...and a stray job does not post it again', count($mb['posts']), 1);

reset_world();
$o = order(21);
$mb['responses'][] = ['response' => ['code' => 400], 'body' => json_encode(['status' => 'error', 'errors' => [['errorType' => 'INVALID_OPTION', 'message' => 'jane.citizen@example.com is not valid']]])];
processing(21);
run_jobs();
check('a 400 is not retried', count($mb['posts']), 1);
check('a 400 is not flagged as sent', isset($o->meta['_mb_concept_au_sent']), false);
check('a 400 leaves a note naming the error type', $o->notes, ["Not posted to Concept Materials' HubSpot form: HTTP 400 INVALID_OPTION."]);
check('no customer data in the note or the log', (bool) preg_grep('/jane|citizen|example\.com|Example Street|0400/i', array_merge($o->notes, $mb['logs'])), false);

// A 5xx or a transport failure retries on the schedule, then gives up with a note.
foreach (['500' => ['response' => ['code' => 503], 'body' => ''], 'transport' => new WP_Error('http_request_failed', 'cURL error 28: Operation timed out')] as $kind => $failure) {
    reset_world();
    $o = order(22);
    processing(22);
    $mb['responses'] = [$failure, $failure, $failure, $failure];
    $delays = [];
    $guard = 0;

    while ($mb['jobs'] && $guard++ < 10) {
        $job = array_shift($mb['jobs']);

        if ($job['args'][1] > 0) {
            $delays[] = [$job['args'][1], $job['in']];
        }

        do_action($job['hook'], ...$job['args']);
    }

    check("$kind: four tries in all", count($mb['posts']), 4);
    check("$kind: retries after 2 minutes, 10 minutes, an hour", array_map(fn ($d) => [$d[0], (int) (abs($d[1] - [1 => 120, 2 => 600, 3 => 3600][$d[0]]) <= 2)], $delays), [[1, 1], [2, 1], [3, 1]]);
    check("$kind: never flagged as sent", isset($o->meta['_mb_concept_au_sent']), false);
    check("$kind: ends with one note", count($o->notes), 1);
    check("$kind: the queue is empty at the end", count($mb['jobs']), 0);
}

reset_world();
$o = order(23);
$mb['responses'] = [['response' => ['code' => 503], 'body' => ''], ['response' => ['code' => 200], 'body' => '{}']];
processing(23);
run_jobs();
check('a retry that works sends it and flags it', [count($mb['posts']), (bool) ($o->meta['_mb_concept_au_sent'] ?? false)], [2, true]);

reset_world();
$o = order(24);
$mb['responses'] = [new WP_Error('millboard_crm_write_blocked', 'Blocked POST to api.hsforms.com: this is not production')];
processing(24);
run_jobs();
check('staging (WriteGuard) is not retried', count($mb['posts']), 1);
check('staging leaves a note saying why', (bool) preg_grep('/not production/', $o->notes), true);

reset_world();
order(25);
$mb['responses'] = [['response' => ['code' => 429], 'body' => '']];
processing(25);
run_jobs();
check('a 429 is retried', count($mb['posts']), 2);

// --- 4. What HubSpot said is kept, called "posted", and carries no customer data ----------------
$ref = '01a26010-e71d-71c3-a9f1-9e3737b7855c';
$thanks = '{"inlineMessage":"Thanks for submitting the form."}';

reset_world();
$o = order(26);
$mb['responses'] = [['response' => ['code' => 200], 'headers' => ['x-hubspot-correlation-id' => $ref], 'body' => $thanks]];
processing(26);
run_jobs();
check('the note carries the status and HubSpot\'s reference', $o->notes, ["Posted to Concept Materials' HubSpot form (HTTP 200, HubSpot ref $ref)."]);
check('the log keeps the status, the reference and the reply', $mb['logs'], ["info: order 26 posted (attempt 1): HTTP 200, HubSpot ref $ref, reply $thanks"]);

reset_world();
$o = order(27);
$mb['responses'] = [['response' => ['code' => 200], 'body' => '{"inlineMessage":"Thanks jane.citizen@example.com, ' . str_repeat('x', 400) . '"}']];
processing(27);
run_jobs();
check('a long reply is cut short in the log', strlen(implode("\n", $mb['logs'])) < 300, true);
check('an email address in the reply is taken out, not the reply', (bool) preg_grep('/reply \{"inlineMessage":"Thanks \[email\] x/', $mb['logs']), true);
check('no email address reaches a note or a log', (bool) preg_grep('/jane|citizen|example\.com/i', array_merge($o->notes, $mb['logs'])), false);

reset_world();
$o = order(28);
$mb['responses'] = [['response' => ['code' => 400], 'headers' => ['x-hubspot-correlation-id' => 'abc-123'], 'body' => '{"errors":[{"errorType":"INVALID_EMAIL"}]}']];
processing(28);
run_jobs();
check('a failure note carries HubSpot\'s reference too', $o->notes, ["Not posted to Concept Materials' HubSpot form: HTTP 400 INVALID_EMAIL, HubSpot ref abc-123."]);
check('...and so does the log', $mb['logs'], ['error: order 28 not posted: HTTP 400 INVALID_EMAIL, HubSpot ref abc-123']);

reset_world();
$o = order(29);
$mb['responses'] = [['response' => ['code' => 503], 'body' => ''], ['response' => ['code' => 200], 'body' => '{}']];
processing(29);
run_jobs();
check('a retry that works is logged as the second attempt', (bool) preg_grep('/^info: order 29 posted \(attempt 2\)/', $mb['logs']), true);

reset_world();
$o = order(32);
$mb['responses'] = [['response' => ['code' => 200], 'headers' => ['x-hubspot-correlation-id' => "ab-12\r\n<i>34"], 'body' => '{}']];
processing(32);
run_jobs();
check('HubSpot\'s reference is cut down to letters, digits and hyphens', $o->notes, ["Posted to Concept Materials' HubSpot form (HTTP 200, HubSpot ref ab-12i34)."]);

echo $failed ? "\n$failed of $total checks FAILED\n" : "\nAll $total checks passed\n";
exit($failed ? 1 : 0);
