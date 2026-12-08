<?php

/**
 * Self-check for the Reply-To guard on WooCommerce emails. No WordPress needed:
 *
 *   php docs/order-email-reply-to-selfcheck.php [path to the post-smtp plugin folder]
 *
 * Exits non-zero and says which case failed. docs/ is in .deployignore.
 *
 * THE INVARIANT: no Reply-To left in a header may be an address Post SMTP would
 * refuse, because Post SMTP refuses the WHOLE message, not just the header.
 * Everything else is a case of that, or of "leave a good header byte for byte
 * alone".
 *
 * The two typos are the real ones that stopped the ops "New order" email,
 * UK-35475 on 6 Dec 2026 (outlook.comv) and UK-35511 on 7 Dec (hotmail.conuk).
 * Both are the right shape and the wrong ending: PHP's filter_var and
 * WordPress's is_email() accept them, Post SMTP's validator does not. Names
 * and local parts below are made up.
 *
 * Without an argument this checks the guard against this file's own cases.
 * Give it the post-smtp plugin folder and it also asks Post SMTP's own
 * validator (the Zend one in Postman/Postman-Mail/Zend-1.12.10) about every
 * address, so a kept address that Post SMTP refuses fails the run. That is the
 * run that means something. On 8 Dec 2026, against the Local copy (Post SMTP
 * 4.0.2):
 *
 *   php docs/order-email-reply-to-selfcheck.php "<site>/wp-content/plugins/post-smtp"
 */

$hooks = [];

// Just enough of WordPress's filter API to run the guard the way init() wires it.
function add_filter(string $hook, callable $callback, int $priority = 10): bool
{
    global $hooks;
    $hooks[$hook][$priority][] = $callback;

    return true;
}

function apply_filters(string $hook, $value)
{
    global $hooks;
    $by_priority = $hooks[$hook] ?? [];
    ksort($by_priority);

    foreach ($by_priority as $callbacks) {
        foreach ($callbacks as $callback) {
            $value = $callback($value);
        }
    }

    return $value;
}

require __DIR__ . '/../Theme/WooCommerce/EmailReplyTo.php';

// MB_NO_GUARD=1 leaves it unregistered: the same cases against WooCommerce's
// header as it was. That run has to fail, or the cases prove nothing.
if (!getenv('MB_NO_GUARD')) {
    \Theme\WooCommerce\EmailReplyTo::init();
}

$failed = 0;
$total = 0;

function check(string $label, $actual, $expected): void
{
    global $failed, $total;
    ++$total;

    if ($actual !== $expected) {
        ++$failed;
        printf("FAIL  %-44s\n        expected %s\n        got      %s\n", $label, var_export($expected, true), var_export($actual, true));
    }
}

function run($header)
{
    return apply_filters('woocommerce_email_headers', $header);
}

const CT = "Content-Type: text/html; charset=UTF-8\r\n";

/** The line WC_Email::get_headers() writes for new_order, cancelled_order and failed_order. */
function wc(string $reply_to): string
{
    return CT . 'Reply-to: ' . $reply_to . "\r\n";
}

/*
 * Addresses. $typos are right-shaped and wrongly ended. $bad_shapes are wrong
 * in other ways. $good are real endings and must come through untouched.
 */
$typos = ['jo@hotmail.conuk', 'jo@outlook.comv'];
$bad_shapes = ['jo@hotmail', 'jo @gmail.com', 'jo@@gmail.com', 'jo@gmail..com', 'jo.gmail.com', '', 'jürgen@example.de'];
$good = [
    'jo@gmail.com', 'jo@hotmail.co.uk', 'jo@outlook.com', 'jo+decking@gmail.com', 'Jo@Hotmail.CO.UK',
    'jo@firma.de', 'jo@societe.fr', 'jo@company.ie', 'jo@example.com.au', 'jo@btinternet.com',
    "jo.o'brien@btinternet.com",
];

foreach (array_merge($typos, $bad_shapes) as $address) {
    check("dropped, with a name:  <$address>", run(wc("Jo Bloggs <$address>")), CT);
    check("dropped, bare:         $address", run(CT . "Reply-To: $address\r\n"), CT);
}

foreach ($good as $address) {
    check("kept, with a name:     <$address>", run(wc("Jo Bloggs <$address>")), wc("Jo Bloggs <$address>"));
    check("kept, bare:            $address", run(CT . "Reply-To: $address\r\n"), CT . "Reply-To: $address\r\n");
}

// A name that carries commas and brackets must not confuse where the address is.
check('dropped: name with a comma, typo', run(wc('Bloggs, Jo (Mr) <jo@hotmail.conuk>')), CT);
check('kept: name with a comma, good address', run(wc('Bloggs, Jo (Mr) <jo@gmail.com>')), wc('Bloggs, Jo (Mr) <jo@gmail.com>'));

// Structure. Only the offending line goes, and nothing else moves.
check('bad then good: only the bad one goes', run(CT . "Reply-to: A <a@hotmail.conuk>\r\nReply-to: B <b@gmail.com>\r\n"), CT . "Reply-to: B <b@gmail.com>\r\n");
check('good then bad: only the bad one goes', run(CT . "Reply-to: B <b@gmail.com>\r\nReply-to: A <a@hotmail.conuk>\r\n"), CT . "Reply-to: B <b@gmail.com>\r\n");
check('later headers survive', run(CT . "Reply-to: A <a@hotmail.conuk>\r\nCc: ops@millboard.com\r\n"), CT . "Cc: ops@millboard.com\r\n");
check('last line, no terminator', run(CT . 'Reply-to: A <a@hotmail.conuk>'), CT);
check('LF line endings', run("Content-Type: text/html\nReply-to: A <a@hotmail.conuk>\nCc: ops@millboard.com\n"), "Content-Type: text/html\nCc: ops@millboard.com\n");
check('no Reply-To at all', run(CT), CT);
check('empty header', run(''), '');

// Scope: only Reply-To is the guard's business. A Cc typo is left for whoever set it.
check('Cc and Bcc untouched', run(CT . "Cc: x@y.conuk\r\nBcc: x@y.comv\r\n"), CT . "Cc: x@y.conuk\r\nBcc: x@y.comv\r\n");

// WooCommerce always passes a string. Anything else goes back as it came.
check('array passed through', run(['Reply-to: A <a@hotmail.conuk>']), ['Reply-to: A <a@hotmail.conuk>']);

/*
 * Order. SampleOrderCheckout::reply_to_the_rep() runs at 10 and may replace the
 * Reply-To. The guard has to judge the header that is actually sent, so it must
 * come after.
 */
$priorities = array_keys($hooks['woocommerce_email_headers'] ?? []);
check('registered after reply_to_the_rep (10)', $priorities && min($priorities) > 10, true);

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
    $conservative = [];

    foreach (array_merge($typos, $bad_shapes, $good, ['jo@smith.london', 'jo@smith.shop', 'jo@example.co.nz', 'jo@example.us']) as $address) {
        // The header as WooCommerce builds it, through the filter, as it would be sent.
        $kept = false !== stripos(run(wc("Jo Bloggs <$address>")), 'Reply-to:');
        $postsmtp = $zend->isValid($address);

        // The invariant. A Reply-To Post SMTP refuses, left in the header, is the original fault.
        check("never sent when Post SMTP refuses: <$address>", $kept && !$postsmtp, false);

        if (!$kept && $postsmtp) {
            $conservative[] = $address;
        }
    }

    // The reason the ending is checked at all.
    foreach ($typos as $address) {
        printf(
            "premise  %-18s filter_var %-5s  Post SMTP %s\n",
            $address,
            false !== filter_var($address, FILTER_VALIDATE_EMAIL) ? 'ok' : 'NO',
            $zend->isValid($address) ? 'ok' : 'REFUSES'
        );
    }

    printf("dropped although Post SMTP accepts them (cost: no Reply-To): %s\n", $conservative ? implode(', ', $conservative) : 'none');
}

printf("\n%d checks, %d failed\n", $total, $failed);

exit($failed > 0 ? 1 : 0);
