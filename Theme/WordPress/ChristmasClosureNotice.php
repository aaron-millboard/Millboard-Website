<?php

namespace Theme\WordPress;

use Theme\WooCommerce\RegionalPricing;

/**
 * Christmas closure 2026 banner, above the header on every site.
 *
 * Shows until 00:00 UK time on 5 Jan 2027, then prints nothing.
 * Temporary: delete this class and its init() line after that date.
 *
 * Styles are inline on purpose: nothing to build, and nothing for
 * Perfmatters Remove Unused CSS to strip.
 */
class ChristmasClosureNotice
{
    public static function init(): void
    {
        \add_action('wp_body_open', [self::class, 'render']);
    }

    /**
     * @param int|null $now    Unix time, for testing. Defaults to now.
     * @param string|null $locale Site path locale, for testing.
     * @return string The banner text, or '' once the closure is over.
     */
    public static function message(?int $now = null, ?string $locale = null): string
    {
        $ends = (new \DateTimeImmutable('2027-01-05 00:00:00', new \DateTimeZone('Europe/London')))->getTimestamp();
        if (($now ?? \time()) >= $ends) {
            return '';
        }

        // Site path, not get_locale(): en-ie, en-au and commercial keep WPLANG en_GB.
        switch ($locale ?? RegionalPricing::current_locale()) {
            case 'fr-fr':
                return 'Fermeture de Noël : nous sommes fermés du 24 décembre 2026 au 4 janvier 2027. Les commandes d\'échantillons et de produits passées sur le site pendant cette période seront retardées. Les livraisons reprendront à partir du 5 janvier 2027.';
            case 'de-de':
                return 'Weihnachtspause: Wir haben vom 24. Dezember 2026 bis zum 4. Januar 2027 geschlossen. Muster- und Produktbestellungen, die in dieser Zeit über die Website eingehen, werden verzögert bearbeitet. Die Auslieferung beginnt wieder ab dem 5. Januar 2027.';
            case 'en-us':
                return 'Christmas closure: we are closed from December 24, 2026 until January 4, 2027. Sample and product orders placed on the website during this time will be delayed. Deliveries resume from January 5, 2027.';
            default:
                return 'Christmas closure: we are closed from 24 December 2026 until 4 January 2027. Sample and product orders placed on the website during this time will be delayed. Deliveries resume from 5 January 2027.';
        }
    }

    public static function render(): void
    {
        $message = self::message();
        if ($message === '') {
            return;
        }

        $close = ['fr-fr' => 'Fermer', 'de-de' => 'Schließen'][RegionalPricing::current_locale()] ?? 'Close';

        // Closing is remembered for the browser session only (sessionStorage),
        // client-side because the page HTML is cached. The script after the
        // banner removes it again on later pages before it paints.
        echo '<div class="christmas-closure-notice" role="note" style="position:relative;background:#625249;color:#f8f4f0;padding:10px 48px 10px 16px;text-align:center;font-size:14px;line-height:1.4;">'
            . \esc_html($message)
            . '<button type="button" aria-label="' . \esc_attr($close) . '"'
            . ' onclick="try{sessionStorage.setItem(\'mbXmasClosed\',\'1\')}catch(e){}this.parentNode.remove()"'
            . ' style="position:absolute;top:0;right:0;width:44px;height:44px;min-width:0;padding:0;border:0;background:none;color:inherit;font-size:24px;line-height:1;cursor:pointer;">&times;</button>'
            . '</div>'
            . '<script>try{if(sessionStorage.getItem("mbXmasClosed"))document.currentScript.previousElementSibling.remove()}catch(e){}</script>';
    }
}
