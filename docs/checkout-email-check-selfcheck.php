<?php

/**
 * Self-check for the UK checkout email-ending check. No WordPress needed:
 *
 *   php docs/checkout-email-check-selfcheck.php [path to the post-smtp plugin folder]
 *
 * Exits non-zero and says which case failed. docs/ is in .deployignore.
 *
 * THE INVARIANT: on a site the check is switched on for, a billing email is refused
 * if, and only if, its ending is not in IANA's root zone list, and a site that is not
 * switched on is never touched. The cases below are that, from each side: every real
 * ending is let through (a wrong refusal costs a sale), the typos that really stopped
 * emails are refused, and any repair offered is itself an address the check accepts.
 *
 * Which site is which comes from the home URL path (en-gb), as RegionalPricing reads it,
 * and not from get_locale(): en-ie, en-au and the commercial subsites all speak en_GB.
 * RegionalPricing is the real class, loaded here.
 *
 * The typos are the real ones, UK-35475 on 6 Dec 2026 (outlook.comv) and UK-35511 on
 * 7 Dec (hotmail.conuk): right-shaped, wrongly ended. WordPress's is_email() accepts
 * them and Post SMTP's validator does not. Names and local parts are made up.
 *
 * Cases are run the way WooCommerce runs them. Each one calls init() as functions.php
 * does on that site, then fires woocommerce_after_checkout_validation last, with the
 * posted data and a WP_Error, as WC_Checkout::validate_checkout() does.
 * MB_NO_CHECK=1 leaves the check unregistered: the same cases against checkout as it
 * was. That run has to fail, or the cases prove nothing.
 *
 * Without an argument, is_email() below is a copy of WordPress's (wp-includes/
 * formatting.php, without its filter hooks). Give it the post-smtp plugin folder and
 * every typo is also put to Post SMTP's own validator (the Zend one in Postman/
 * Postman-Mail/Zend-1.12.10), and the run prints how Post SMTP's list differs from
 * IANA's. On 8 Dec 2026, against the Local copy (Post SMTP 4.0.2):
 *
 *   php docs/checkout-email-check-selfcheck.php "<site>/wp-content/plugins/post-smtp"
 */

use Theme\WooCommerce\CheckoutEmailCheck as Check;
use Theme\WooCommerce\EmailReplyTo as ReplyToGuard;

$hooks = [];
$filters = [];
$home = 'https://www.millboard.com/en-gb';
$language = null; // null is the language the site really has, see language_of()

// The UK site. The others are written out where they are used.
const UK = 'https://www.millboard.com/en-gb';

// Just enough of WordPress for the classes to run the way WooCommerce runs them.
function get_option(string $name)
{
    global $home;

    return 'home' === $name ? $home : false;
}

function wp_parse_url(string $url, int $component = -1)
{
    return parse_url($url, $component);
}

/**
 * The language a site has. The English sites all keep en_GB (WPLANG, 5 Oct 2026): Ireland,
 * Australia and the commercial subsites as well as the UK.
 */
function language_of(string $url): string
{
    $first = explode('/', trim((string) parse_url($url, PHP_URL_PATH), '/'))[0];

    return ['en-us' => 'en_US', 'de-de' => 'de_DE', 'fr-fr' => 'fr_FR'][$first] ?? 'en_GB';
}

function get_locale(): string
{
    global $home, $language;

    return $language ?? language_of($home);
}

function add_action(string $hook, callable $callback, int $priority = 10, int $accepted = 1): bool
{
    global $hooks;
    $hooks[$hook][$priority][] = [$callback, $accepted];

    return true;
}

function do_action(string $hook, ...$args): void
{
    global $hooks;
    $by_priority = $hooks[$hook] ?? [];
    ksort($by_priority);

    foreach ($by_priority as $registered) {
        foreach ($registered as [$callback, $accepted]) {
            $callback(...array_slice($args, 0, $accepted));
        }
    }
}

function add_filter(string $hook, callable $callback): void
{
    global $filters;
    $filters[$hook][] = $callback;
}

function apply_filters(string $hook, $value)
{
    global $filters;

    foreach ($filters[$hook] ?? [] as $callback) {
        $value = $callback($value);
    }

    return $value;
}

function __(string $text, string $domain = ''): string
{
    return $text;
}

function esc_html(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

function is_email($email)
{
    if (strlen($email) < 6 || false === strpos($email, '@', 1)) {
        return false;
    }

    [$local, $domain] = explode('@', $email, 2);

    if (
        !preg_match('/^[a-zA-Z0-9!#$%&\'*+\/=?^_`{|}~\.-]+$/', $local)
        || preg_match('/\.{2,}/', $domain)
        || trim($domain, " \t\n\r\0\x0B.") !== $domain
    ) {
        return false;
    }

    $subs = explode('.', $domain);

    if (2 > count($subs)) {
        return false;
    }

    foreach ($subs as $sub) {
        if (trim($sub, " \t\n\r\0\x0B-") !== $sub || !preg_match('/^[a-z0-9-]+$/i', $sub)) {
            return false;
        }
    }

    return $email;
}

// A stand-in for WordPress's WP_Error, which has to be called exactly that.
// phpcs:disable PSR1.Classes.ClassDeclaration.MissingNamespace,Squiz.Classes.ValidClassName.NotCamelCaps
class WP_Error
{
    public array $errors = [];
    public array $data = [];

    public function add($code, $message, $data = ''): void
    {
        $this->errors[$code][] = $message;

        if ('' !== $data) {
            $this->data[$code] = $data;
        }
    }

    public function get_error_codes(): array
    {
        return array_keys($this->errors);
    }

    public function get_error_message($code = ''): string
    {
        return $this->errors[$code][0] ?? '';
    }

    public function get_error_data($code = '')
    {
        return $this->data[$code] ?? null;
    }
}

// phpcs:enable PSR1.Classes.ClassDeclaration.MissingNamespace,Squiz.Classes.ValidClassName.NotCamelCaps

require __DIR__ . '/../Theme/WooCommerce/EmailReplyTo.php';
require __DIR__ . '/../Theme/WooCommerce/RegionalPricing.php';
require __DIR__ . '/../Theme/WooCommerce/CheckoutEmailCheck.php';

$failed = 0;
$total = 0;

function check(string $label, $actual, $expected): void
{
    global $failed, $total;
    ++$total;

    if ($actual !== $expected) {
        ++$failed;
        printf("FAIL  %-52s\n        expected %s\n        got      %s\n", $label, var_export($expected, true), var_export($actual, true));
    }
}

/**
 * Wire the check the way functions.php does on the site with this home URL, then post a
 * billing email at it. Returns what WooCommerce would be left holding.
 */
function run(string $email, string $on = UK): WP_Error
{
    global $hooks, $home;

    $hooks = [];
    $home = $on;

    if (!getenv('MB_NO_CHECK')) {
        Check::init();
    }

    $errors = new WP_Error();
    do_action('woocommerce_after_checkout_validation', ['billing_email' => $email], $errors);

    return $errors;
}

function refused(string $email, string $on = UK): bool
{
    return in_array('billing_email_ending', run($email, $on)->get_error_codes(), true);
}

/* Right-shaped, wrongly ended. The value is the repair the message should offer, or null for none. */
$typos = [
    'jo.smith@hotmail.conuk' => 'jo.smith@hotmail.co.uk', // UK-35511
    'jo@outlook.comv' => 'jo@outlook.com', // UK-35475
    'jo@btinternet.couk' => 'jo@btinternet.co.uk',
    'jo@charity.orguk' => 'jo@charity.org.uk',
    'jo@leeds.acuk' => 'jo@leeds.ac.uk',
    'jo@dept.govuk' => 'jo@dept.gov.uk',
    'jo@yahoo.co.ukk' => 'jo@yahoo.co.uk',
    'jo@gmail.comm' => 'jo@gmail.com',
    'jo&co@hotmail.conuk' => 'jo&co@hotmail.co.uk', // & is legal in a local part
    'jo@example.xyzq' => 'jo@example.xyz', // one stray letter on a real ending
    'jo@gmail.con' => null, // com, co and cn are all one edit away: no guess
    'jo@example.qqqq' => null, // nothing is near it
    'jo@example.1' => null,
];

/* Real endings, every one in Post SMTP's list as well, so a refusal here would be pure loss. */
$good = [
    'jo@gmail.com', 'jo@hotmail.co.uk', 'jo@outlook.com', 'jo+decking@gmail.com', 'Jo@Hotmail.CO.UK',
    'jo@sky.com', 'jo@btinternet.com', 'jo@nhs.net', 'jo@leeds.ac.uk', 'jo@dept.gov.uk',
    'jo@firma.de', 'jo@societe.fr', 'jo@company.ie', 'jo@example.com.au', "jo.o'brien@btinternet.com",
    'jo@smith.london', 'jo@smith.shop', 'jo@example.app', 'jo@example.dev',
];

/* Real endings newer than Post SMTP 4.0.2's list. Accepted here: they must not cost a sale. */
$newer = ['jo@example.music', 'jo@example.inc', 'jo@example.ss', 'jo@example.xn--p1ai'];

foreach ($typos as $address => $repair) {
    $errors = run($address);
    $message = $errors->get_error_message('billing_email_ending');
    $ending = substr(strrchr($address, '.'), 1);

    check("refused: $address", $errors->get_error_codes(), ['billing_email_ending']);
    check('  points at the email field', $errors->get_error_data('billing_email_ending'), ['id' => 'billing_email']);
    check('  names the ending that was typed', str_contains($message, "“.{$ending}”"), true);

    if (null === $repair) {
        check("  offers no repair: $address", str_contains($message, 'Did you mean'), false);
    } else {
        check("  offers $repair", str_contains($message, 'Did you mean ' . htmlspecialchars($repair, ENT_QUOTES) . '?'), true);
        check("  and that repair is itself accepted: $repair", refused($repair), false);
    }
}

foreach (array_merge($good, $newer) as $address) {
    check("accepted: $address", run($address)->get_error_codes(), []);
}

/*
 * Every ending in the list, through the whole flow. This is the one that matters most:
 * a wrong refusal here is a lost sale.
 */
$list = array_values(array_filter(preg_split('/\s+/', (new ReflectionClassConstant(Check::class, 'ENDINGS'))->getValue())));
check('the list is IANA\'s whole list, not a stub', count($list) > 1400, true);
check('every ending in the list is accepted', array_values(array_filter($list, fn (string $e): bool => refused("jo@example.$e"))), []);
check('...in upper case too', array_values(array_filter($list, fn (string $e): bool => refused('JO@EXAMPLE.' . strtoupper($e)))), []);

// The short list in EmailReplyTo has to sit inside this one, or the two would disagree about a real address.
$guard_list = array_values(array_filter(preg_split('/\s+/', (new ReflectionClassConstant(ReplyToGuard::class, 'TLDS'))->getValue())));
check('every ending EmailReplyTo keeps is accepted here', array_values(array_filter($guard_list, fn (string $e): bool => refused("jo@example.$e"))), []);

// A repair is only worth offering if the customer can then submit it. Put one stray letter on every real ending.
$offered = 0;
$bad_repairs = [];

foreach ($list as $ending) {
    $errors = run("jo@example.{$ending}x");

    if (preg_match('/Did you mean (.+)\?$/', $errors->get_error_message('billing_email_ending'), $found)) {
        ++$offered;
        $suggestion = html_entity_decode($found[1], ENT_QUOTES);

        if (refused($suggestion)) {
            $bad_repairs[] = $suggestion;
        }
    }
}

check('every repair offered is accepted (one stray letter on each ending)', $bad_repairs, []);
check('a repair is offered often enough to be worth having', $offered > 500, true);
printf("info  %d endings, version %s; a stray letter on each got a repair offered %d times\n", count($list), Check::LIST_VERSION, $offered);

// Only the UK site is switched on, and it is told by the home URL path. Everything else is left exactly as it was.
run('jo@gmail.com');
check('en-gb: registered on woocommerce_after_checkout_validation', count($hooks['woocommerce_after_checkout_validation'][10] ?? []), 1);
check('en-gb: takes both arguments', $hooks['woocommerce_after_checkout_validation'][10][0][1] ?? null, 2);

// The host is not part of it: staging and Local have other hosts, the same paths, and a slash makes no difference.
$on = [
    'en-gb, trailing slash' => 'https://www.millboard.com/en-gb/',
    'en-gb on staging' => 'https://staging.millboard.com/en-gb',
    'en-gb on Local' => 'http://millboard.local/en-gb',
    'en-gb commercial subsite' => 'https://www.millboard.com/en-gb/commercial',
];

foreach ($on as $label => $url) {
    check("$label: on", refused('jo@hotmail.conuk', $url), true);
}

// Ireland and Australia (and their commercial subsites) speak en_GB, so these are the cases a gate on get_locale() fails.
$off = [
    'en-ie' => 'https://www.millboard.com/en-ie',
    'en-au' => 'https://www.millboard.com/en-au',
    'en-ie commercial subsite' => 'https://www.millboard.com/en-ie/commercial',
    'en-au commercial subsite' => 'https://www.millboard.com/en-au/commercial',
    'en-us' => 'https://www.millboard.com/en-us',
    'de-de' => 'https://www.millboard.com/de-de',
    'fr-fr' => 'https://www.millboard.com/fr-fr',
    'a site with no path' => 'https://www.millboard.com',
];

foreach ($off as $label => $url) {
    $errors = run('jo@hotmail.conuk', $url);
    check("$label: not registered", $hooks['woocommerce_after_checkout_validation'] ?? [], []);
    check("$label: typo left alone", $errors->get_error_codes(), []);

    // And validate() will not act if something else did register it.
    $errors = new WP_Error();
    Check::validate(['billing_email' => 'jo@hotmail.conuk'], $errors);
    check("$label: validate() itself does nothing", $errors->get_error_codes(), []);
}

// The language does not decide it, either way.
$language = 'de_DE';
check('en-gb is on whatever language it is set to', refused('jo@hotmail.conuk'), true);
$language = 'en_GB';
check('en-ie is off although its language is en_GB', refused('jo@hotmail.conuk', 'https://www.millboard.com/en-ie'), false);
$language = null;

add_filter('millboard/checkout_email_check_locales', fn (array $locales): array => $locales + ['en-ie' => true]);
check('en-ie: switched on by the locales filter', refused('jo@hotmail.conuk', 'https://www.millboard.com/en-ie'), true);
check('en-gb: still on', refused('jo@hotmail.conuk'), true);
check('en-au: still off', refused('jo@hotmail.conuk', 'https://www.millboard.com/en-au'), false);
$filters = [];

check('jo@example.zzzz is refused', refused('jo@example.zzzz'), true);
add_filter('millboard/checkout_email_extra_endings', fn (array $endings): array => array_merge($endings, ['.ZZZZ ']));
check('an ending added by the filter is accepted (".ZZZZ " as typed)', refused('jo@example.zzzz'), false);
$filters = [];

// Not an address at all: WooCommerce has already said so, and a second complaint about the ending would be noise.
foreach (['', 'jo@hotmail', 'jo @gmail.com', 'jo@@gmail.com', 'jo@gmail..com', 'jo.gmail.com', 'not an email', 'jürgen@example.de'] as $shape) {
    check("left to WooCommerce: '$shape'", run($shape)->get_error_codes(), []);
}

// Odd input. Never a fatal, never an error that was not earned.
$home = UK;
$errors = new WP_Error();
Check::validate([], $errors);
Check::validate(['billing_email' => null], $errors);
Check::validate('not an array', $errors);
Check::validate(['billing_email' => 'jo@hotmail.conuk'], null);
check('no billing_email, null, data not an array, errors not a WP_Error', $errors->get_error_codes(), []);

$errors = new WP_Error();
$errors->add('billing_phone_validation', 'a phone message');
Check::validate(['billing_email' => 'jo@hotmail.conuk'], $errors);
check('errors already there are kept, one is added', $errors->get_error_codes(), ['billing_phone_validation', 'billing_email_ending']);

/* Post SMTP's own validator, when given the plugin folder. */
if (isset($argv[1])) {
    $zend_dir = rtrim(strtr($argv[1], '\\', '/'), '/') . '/Postman/Postman-Mail/Zend-1.12.10/';

    if (!is_file($zend_dir . 'Validate/EmailAddress.php')) {
        fwrite(STDERR, "No Post SMTP validator under $zend_dir\n");
        exit(2);
    }

    foreach (['Exception', 'Registry', 'Validate/Exception', 'Validate/Interface', 'Validate/Abstract', 'Validate/Ip', 'Validate/Hostname', 'Validate/EmailAddress'] as $file) {
        require_once $zend_dir . $file . '.php';
    }

    $zend = new Postman_Zend_Validate_EmailAddress();

    // What the check is for: every address it refuses is one Post SMTP would have refused, so none is turned away that could have been sent to.
    foreach (array_keys($typos) as $address) {
        check("Post SMTP refuses it too: $address", $zend->isValid($address), false);
    }

    foreach ($good as $address) {
        check("Post SMTP accepts it too: $address", $zend->isValid($address), true);
    }

    foreach (['jo.smith@hotmail.conuk', 'jo@outlook.comv'] as $address) {
        printf("premise  %-24s is_email %-4s  Post SMTP %s\n", $address, is_email($address) ? 'ok' : 'NO', $zend->isValid($address) ? 'ok' : 'REFUSES');
    }

    // How the two lists differ. Not failures: the first is the cost of using IANA's list, the second is the point of it.
    // Post SMTP also spells internationalised endings in Unicode, where IANA writes xn--, so compare the ASCII ones.
    $zend_all = (new ReflectionProperty('Postman_Zend_Validate_Hostname', '_validTlds'))->getValue(new Postman_Zend_Validate_Hostname());
    $zend_list = array_values(array_filter($zend_all, fn (string $e): bool => 1 === preg_match('/^[a-z0-9-]+$/', $e)));
    $retired = array_values(array_diff($zend_list, $list));
    $newer_than_post_smtp = array_values(array_diff($list, $zend_list));

    printf("IANA list %s: %d endings. Post SMTP's list: %d ASCII endings, and %d spelled in Unicode.\n", Check::LIST_VERSION, count($list), count($zend_list), count($zend_all) - count($zend_list));
    printf("Post SMTP accepts, refused here (retired from the root zone): %d, e.g. %s\n", count($retired), implode(' ', array_slice($retired, 0, 8)));
    printf("accepted here, Post SMTP refuses (newer than its list, so a customer on one is sent no confirmation): %d, e.g. %s\n", count($newer_than_post_smtp), implode(' ', array_slice(array_filter($newer_than_post_smtp, fn (string $e): bool => 0 !== strpos($e, 'xn--')), 0, 8)));
}

printf("\n%d checks, %d failed\n", $total, $failed);

exit($failed > 0 ? 1 : 0);
