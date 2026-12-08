<?php

namespace Theme\WooCommerce;

/**
 * Stops one mistyped customer address from silencing the ops "New order" email.
 *
 * WooCommerce copies the customer's billing email into the Reply-To of the New
 * order, Cancelled order and Failed order emails, which go to ops
 * (WC_Email::get_headers(), first branch). It trusts the address: the only test
 * is that it is not empty. At checkout the address has only had to pass
 * WordPress's is_email(), which checks its shape and never its ending, so
 * `name@hotmail.conuk` and `name@outlook.comv` both go through.
 *
 * Post SMTP then refuses the WHOLE message with `Invalid "Reply-To" e-mail
 * address`, because the validator it bundles (Zend's) checks the ending against
 * a list of real top-level domains. Nothing reaches order.fulfilment.gb@, and
 * the only trace is a note on the order. Order 37721 (17 Nov 2026), UK-35475
 * (6 Dec) and UK-35511 (7 Dec) all went this way.
 *
 * This takes a Reply-To line out when its address would fail that test. It never
 * adds or rewrites one: SampleOrderCheckout::reply_to_the_rep() and PortalLaunch
 * decide where replies go when they must go somewhere other than the customer,
 * and two Reply-To lines on one message is a fault of its own (see the note in
 * PortalLaunch). Priority 99, so it judges the header that will actually be
 * sent, after reply_to_the_rep() at 10 has had its say.
 *
 * Not fixed here: the customer's own "We've received your order" email goes TO
 * the mistyped address, and no change to a header can deliver that. Only a check
 * at checkout can.
 *
 * Post SMTP's settings are left alone on purpose. prevent_sender_email_override
 * and the Office 365 login are deliberate, and switching its address validation
 * off would let every other malformed address through to the mail server.
 *
 * Proved by docs/order-email-reply-to-selfcheck.php.
 */
class EmailReplyTo
{
    /**
     * Endings the guard accepts, lower case, space separated.
     *
     * Every two-letter country code, plus the generic ones that have existed for
     * twenty years or more. Taken from the list in Post SMTP 4.0.2's bundled Zend
     * validator (Postman/Postman-Mail/Zend-1.12.10/Validate/Hostname.php,
     * $_validTlds) on 8 Dec 2026, so everything here is something Post SMTP
     * accepts and the guard cannot be more generous than the thing that refuses
     * the message.
     *
     * Deliberately much shorter than Post SMTP's 1,398 entries. A Reply-To
     * dropped by mistake costs ops a convenience, the address is still in the
     * order. One kept by mistake costs them the whole email. So the list leans
     * short, and a customer on a newer ending such as .london or .shop simply
     * gets no Reply-To. Add the ending here if that ever matters.
     */
    private const TLDS = 'ac ad ae af ag ai al am ao aq ar as at au aw ax az ba bb bd be bf bg bh bi bj bm bn bo br '
        . 'bs bt bv bw by bz ca cc cd cf cg ch ci ck cl cm cn co cr cu cv cw cx cy cz de dj dk dm do dz ec ee eg er '
        . 'es et eu fi fj fk fm fo fr ga gb gd ge gf gg gh gi gl gm gn gp gq gr gs gt gu gw gy hk hm hn hr ht hu id '
        . 'ie il im in io iq ir is it je jm jo jp ke kg kh ki km kn kp kr kw ky kz la lb lc li lk lr ls lt lu lv ly '
        . 'ma mc md me mg mh mk ml mm mn mo mp mq mr ms mt mu mv mw mx my mz na nc ne nf ng ni nl no np nr nu nz om '
        . 'pa pe pf pg ph pk pl pm pn pr ps pt pw py qa re ro rs ru rw sa sb sc sd se sg sh si sj sk sl sm sn so sr '
        . 'st su sv sx sy sz tc td tf tg th tj tk tl tm tn to tr tt tv tw tz ua ug uk us uy uz va vc ve vg vi vn vu '
        . 'wf ws ye yt za zm zw '
        . 'com net org edu gov mil int info biz name pro mobi travel aero coop museum asia cat jobs tel';

    public static function init(): void
    {
        \add_filter('woocommerce_email_headers', [__CLASS__, 'drop_undeliverable_reply_to'], 99);
    }

    /**
     * @param mixed $header The header block WooCommerce built, one header per line.
     * @return mixed
     */
    public static function drop_undeliverable_reply_to($header)
    {
        if (!\is_string($header)) {
            return $header;
        }

        $kept = \preg_replace_callback(
            '/^Reply-to:([^\r\n]*)(?:\r?\n|$)/mi',
            static function (array $line): string {
                // "Jane Smith <jane@example.com>", or a bare address.
                $address = \preg_match('/<([^<>]*)>\s*$/', $line[1], $found) ? $found[1] : $line[1];

                return self::is_deliverable(\trim($address)) ? $line[0] : '';
            },
            $header
        );

        // preg returns null when the engine gives up. An unchecked header is
        // better than no header: that would lose the Content-Type as well.
        return $kept ?? $header;
    }

    /**
     * Would Post SMTP accept this as a Reply-To?
     *
     * The shape test is PHP's. It lets `.conuk` and `.comv` through, as
     * WordPress's does, so the ending is checked against TLDS as well.
     */
    public static function is_deliverable(string $address): bool
    {
        if (false === \filter_var($address, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $tld = \strtolower(\substr((string) \strrchr($address, '.'), 1));

        return '' !== $tld && \str_contains(' ' . self::TLDS . ' ', ' ' . $tld . ' ');
    }
}
