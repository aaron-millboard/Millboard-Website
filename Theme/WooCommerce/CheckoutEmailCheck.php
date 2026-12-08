<?php

namespace Theme\WooCommerce;

/**
 * Refuses a billing email whose ending is not a real top-level domain, on the UK
 * checkout, while the customer is still on the page to fix it.
 *
 * Why. WooCommerce checks the billing email with is_email(), which checks the shape
 * and never the ending, so name@hotmail.conuk and name@outlook.comv go through. Post
 * SMTP checks the ending against a list of real top-level domains and refuses the
 * message. The customer's own "We've received your order" email is addressed to the
 * typo, so it is never sent and they wait for a confirmation that does not come.
 * EmailReplyTo stops the same typo silencing the internal New order email; nothing on
 * the sending side can deliver the customer's copy. Seen on order 37721 (17 Nov 2026),
 * UK-35475 (6 Dec) and UK-35511 (7 Dec).
 *
 * The rule. The text after the last dot has to be in IANA's root zone list. Nobody has
 * a mailbox at .conuk, so there is no "use it anyway", and while the list is complete a
 * genuine customer cannot be refused. A wrong refusal costs a sale, so the list leans
 * complete: it is IANA's whole list, not the short one in EmailReplyTo (where a wrong
 * drop costs a Reply-To and a wrong keep costs the whole email, so that one leans short).
 *
 * The list. ENDINGS is data.iana.org/TLD/tlds-alpha-by-domain.txt, version 2026120800
 * (last updated 8 Dec 2026 07:07 UTC, 1,435 endings), lower-cased and wrapped. To
 * refresh it: save that file, lower-case it, drop the "#" line, re-wrap it into ENDINGS
 * and change LIST_VERSION. An ending that is missing today can be added without editing
 * this file with the `millboard/checkout_email_extra_endings` filter.
 *
 * UK first. `millboard/checkout_email_check_locales` holds the sites the check is
 * switched on for, keyed by the locale segment of the site's home URL as
 * RegionalPricing::current_locale() reads it: en-gb only. Not by get_locale(): en-ie,
 * en-au and the commercial subsites keep the en_GB language (WPLANG, 5 Oct 2026), so
 * get_locale() answers en_GB on all of them and would have switched this on in Ireland
 * and Australia. A site that is not listed is untouched. Ireland is one more key (en-ie).
 * The UK commercial subsite, /en-gb/commercial/, has the en-gb segment too and follows
 * the UK site.
 *
 * The message names the ending the customer typed and, when exactly one real ending is
 * a single edit away, offers the repaired address. That covers a missing dot before a UK
 * second-level ending (couk is co.uk), one mistyped character there (conuk is co.uk) and
 * one stray letter on a real ending (comv is com). If more than one fits, or none, the
 * plain message is shown: .con is one edit from com, co and cn, so no guess is made.
 *
 * What it is not. No DNS or MX lookup, no email-verification service (a new supplier
 * handling customers' addresses needs a DPIA Part 1 first), and no check of the name
 * before the ending, so gmial.com passes. An ending that is real but not the one
 * meant (.cm for .com) passes too. This only catches what cannot exist.
 *
 * Not on the rep's sample form. SampleOrderCheckout::is_customer_email() runs the same
 * kind of test, but the form also carries an HTML `pattern` built from the same
 * constants so that a refusal happens in the browser: a refusal on the server sends the
 * rep back to step one with the basket and the typed fields gone. A rule only the server
 * knew would do exactly that, so the rep form needs a matching browser rule first.
 * is_real_ending() is public for when that is built.
 *
 * Post SMTP 4.0.2's own list is older than IANA's. It lacks about 160 current endings
 * (.music, .inc, .spa, .sport and most internationalised ones), so a customer on one of
 * those passes here and Post SMTP still refuses their confirmation. They must not be
 * refused for that, so they are not.
 *
 * Proved by docs/checkout-email-check-selfcheck.php.
 */
class CheckoutEmailCheck
{
    /**
     * Version of the IANA list in ENDINGS, as IANA stamps it (YYYYMMDDNN).
     */
    public const LIST_VERSION = '2026120800';

    /**
     * The UK second-level endings a one-edit repair can land on: couk and conuk become
     * co.uk, orguk becomes org.uk, and so on.
     */
    private const UK_SECOND_LEVEL = ['co', 'org', 'ac', 'gov'];

    /**
     * Every ending in IANA's root zone, lower case, space separated.
     */
    private const ENDINGS = ''
        . 'aaa aarp abb abbott abbvie abc able abogado abudhabi ac academy accenture accountant accountants '
        . 'aco actor ad ads adult ae aeg aero aetna af afl africa ag agakhan agency ai aig airbus airforce '
        . 'airtel akdn al alibaba alipay allfinanz allstate ally alsace alstom am amazon americanexpress '
        . 'americanfamily amex amfam amica amsterdam analytics android anquan anz ao aol apartments app apple '
        . 'aq aquarelle ar arab aramco archi army arpa art arte as asda asia associates at athleta attorney au '
        . 'auction audi audible audio auspost author auto autos aw aws ax axa az azure ba baby baidu banamex '
        . 'band bank bar barcelona barclaycard barclays barefoot bargains baseball basketball bauhaus bayern '
        . 'bb bbc bbt bbva bcg bcn bd be beats beauty beer berlin best bestbuy bet bf bg bh bharti bi bible '
        . 'bid bike bing bingo bio biz bj black blackfriday blockbuster blog bloomberg blue bm bms bmw bn '
        . 'bnpparibas bo boats boehringer bofa bom bond boo book booking bosch bostik boston bot boutique box '
        . 'br bradesco bridgestone broadway broker brother brussels bs bt build builders business buy buzz bv '
        . 'bw by bz bzh ca cab cafe cal call calvinklein cam camera camp canon capetown capital capitalone car '
        . 'caravan cards care career careers cars casa case cash casino cat catering catholic cba cbn cbre cc '
        . 'cd center ceo cern cf cfa cfd cg ch chanel channel charity chase chat cheap chintai christmas '
        . 'chrome church ci cipriani circle cisco citadel citi citic city ck cl claims cleaning click clinic '
        . 'clinique clothing cloud club clubmed cm cn co coach codes coffee college cologne com commbank '
        . 'community company compare computer comsec condos construction consulting contact contractors '
        . 'cooking cool coop corsica country coupon coupons courses cpa cr credit creditcard creditunion '
        . 'cricket crown crs cruise cruises cu cuisinella cv cw cx cy cymru cyou cz dad dance data date dating '
        . 'datsun day dclk dds de deal dealer deals degree delivery dell deloitte delta democrat dental '
        . 'dentist desi design dev dhl diamonds diet digital direct directory discount discover dish diy dj dk '
        . 'dm dnp do docs doctor dog domains dot download drive dtv dubai dupont durban dvag dvr dz earth eat '
        . 'ec eco edeka edu education ee eg email emerck energy engineer engineering enterprises epson '
        . 'equipment er ericsson erni es esq estate et eu eurovision eus events exchange expert exposed '
        . 'express extraspace fage fail fairwinds faith family fan fans farm farmers fashion fast fedex '
        . 'feedback ferrari ferrero fi fidelity fido film final finance financial fire firestone firmdale fish '
        . 'fishing fit fitness fj fk flickr flights flir florist flowers fly fm fo foo food football ford '
        . 'forex forsale forum foundation fox fr free fresenius frl frogans frontier ftr fujitsu fun fund '
        . 'furniture futbol fyi ga gal gallery gallo gallup game games gap garden gay gb gbiz gd gdn ge gea '
        . 'gent genting george gf gg ggee gh gi gift gifts gives giving gl glass gle global globo gm gmail '
        . 'gmbh gmo gmx gn godaddy gold goldpoint golf goodyear goog google gop got gov gp gq gr grainger '
        . 'graphics gratis green gripe grocery group gs gt gu gucci guge guide guitars guru gw gy hair hamburg '
        . 'hangout haus hbo hdfc hdfcbank health healthcare help here hermes hiphop hisamitsu hitachi hiv hk '
        . 'hkt hm hn hockey holdings holiday homedepot homegoods homes homesense honda horse hospital host '
        . 'hosting hot hotels hotmail house how hr hsbc ht hu hughes hyatt hyundai ibm icbc ice icu id ie ieee '
        . 'ifm ikano il im imamat imdb immo immobilien in inc industries infiniti info ing ink institute '
        . 'insurance insure int international intuit investments io ipiranga iq ir irish is ismaili ist '
        . 'istanbul it itau itv jaguar java jcb je jeep jetzt jewelry jio jll jm jmp jnj jo jobs joburg jot '
        . 'joy jp jpmorgan jprs juegos kaufen kddi ke kerryhotels kerryproperties kfh kg kh ki kia kids kim '
        . 'kindle kitchen kiwi km kn koeln komatsu kosher kp kpmg kpn kr krd kred kuokgroup kw ky kyoto kz la '
        . 'lacaixa lamborghini lamer land landrover lanxess lasalle lat latino latrobe law lawyer lb lc lds '
        . 'lease leclerc lefrak legal lego lexus lgbt li lidl life lifeinsurance lifestyle lighting like lilly '
        . 'limited limo lincoln link live living lk llc llp loan loans locker locus lol london lotte lotto '
        . 'love lpl lplfinancial lr ls lt ltd ltda lu lundbeck luxe luxury lv ly ma madrid maif maison makeup '
        . 'man management mango map market marketing markets marriott marshalls mattel mba mc mckinsey md me '
        . 'med media meet melbourne meme memorial men menu merck merckmsd mg mh miami microsoft mil mini mint '
        . 'mit mitsubishi mk ml mlb mls mm mma mn mo mobi mobile moda moe moi mom monash money monster mormon '
        . 'mortgage moscow moto motorcycles mov movie mp mq mr ms msd mt mtn mtr mu museum music mv mw mx my '
        . 'mz na nab nagoya name navy nba nc ne nec net netbank netflix network neustar new news next '
        . 'nextdirect nexus nf nfl ng ngo nhk ni nico nike nikon ninja nissan nissay nl no nokia norton now '
        . 'nowruz nowtv np nr nra nrw ntt nu nyc nz obi observer office okinawa olayan olayangroup ollo om '
        . 'omega one ong onl online ooo open oracle orange org organic origins osaka otsuka ott ovh pa page '
        . 'panasonic paris pars partners parts party pay pccw pe pet pf pfizer pg ph pharmacy phd philips '
        . 'phone photo photography photos physio pics pictet pictures pid pin ping pink pioneer pizza pk pl '
        . 'place play playstation plumbing plus pm pn pnc pohl poker politie porn post pr praxi press prime '
        . 'pro prod productions prof progressive promo properties property protection pru prudential ps pt pub '
        . 'pw pwc py qa qpon quebec quest racing radio re read realestate realtor realty recipes red '
        . 'redumbrella rehab reise reisen reit reliance ren rent rentals repair report republican rest '
        . 'restaurant review reviews rexroth rich richardli ricoh ril rio rip ro rocks rodeo rogers room rs '
        . 'rsvp ru rugby ruhr run rw rwe ryukyu sa saarland safe safety sakura sale salon samsclub samsung '
        . 'sandvik sandvikcoromant sanofi sap sarl sas save saxo sb sbi sbs sc scb schaeffler schmidt '
        . 'scholarships school schule schwarz science scot sd se search seat secure security seek select sener '
        . 'services seven sew sex sexy sfr sg sh shangrila sharp shell shia shiksha shoes shop shopping shouji '
        . 'show si silk sina singles site sj sk ski skin sky skype sl sling sm smart smile sn sncf so soccer '
        . 'social softbank software sohu solar solutions song sony soy spa space sport spot sr srl ss st stada '
        . 'staples star statebank statefarm stc stcgroup stockholm storage store stream studio study style su '
        . 'sucks supplies supply support surf surgery suzuki sv swatch swiss sx sy sydney systems sz tab '
        . 'taipei talk taobao target tatamotors tatar tattoo tax taxi tc tci td tdk team tech technology tel '
        . 'temasek tennis teva tf tg th thd theater theatre tiaa tickets tienda tips tires tirol tj tjmaxx tjx '
        . 'tk tkmaxx tl tm tmall tn to today tokyo tools top toray toshiba total tours town toyota toys tr '
        . 'trade trading training travel travelers travelersinsurance trust trv tt tube tui tunes tushu tv tvs '
        . 'tw tz ua ubank ubs ug uk unicom university uno uol ups us uy uz va vacations vana vanguard vc ve '
        . 'vegas ventures verisign versicherung vet vg vi viajes video vig viking villas vin vip virgin visa '
        . 'vision viva vivo vlaanderen vn vodka volvo vote voting voto voyage vu wales walmart walter wang '
        . 'wanggou watch watches weather weatherchannel web webcam weber website wed wedding weibo weir wf '
        . 'whoswho wien wiki williamhill win windows wine winners wme woodside work works world wow ws wtc wtf '
        . 'xbox xerox xin xn--11b4c3d xn--1ck2e1b xn--1qqw23a xn--2scrj9c xn--30rr7y xn--3bst00m xn--3ds443g '
        . 'xn--3e0b707e xn--3hcrj9c xn--3pxu8k xn--42c2d9a xn--45br5cyl xn--45brj9c xn--45q11c xn--4dbrk0ce '
        . 'xn--4gbrim xn--54b7fta0cc xn--55qw42g xn--55qx5d xn--5su34j936bgsg xn--5tzm5g xn--6frz82g '
        . 'xn--6qq986b3xl xn--80adxhks xn--80ao21a xn--80aqecdr1a xn--80asehdb xn--80aswg xn--8y0a063a '
        . 'xn--90a3ac xn--90ae xn--90ais xn--9dbq2a xn--9et52u xn--9krt00a xn--b4w605ferd xn--bck1b9a5dre4c '
        . 'xn--c1avg xn--c2br7g xn--cck2b3b xn--cckwcxetd xn--cg4bki xn--clchc0ea0b2g2a9gcd xn--czr694b '
        . 'xn--czrs0t xn--czru2d xn--d1acj3b xn--d1alf xn--e1a4c xn--eckvdtc9d xn--efvy88h xn--fct429k '
        . 'xn--fhbei xn--fiq228c5hs xn--fiq64b xn--fiqs8s xn--fiqz9s xn--fjq720a xn--flw351e xn--fpcrj9c3d '
        . 'xn--fzc2c9e2c xn--fzys8d69uvgm xn--g2xx48c xn--gckr3f0f xn--gecrj9c xn--gk3at1e xn--h2breg3eve '
        . 'xn--h2brj9c xn--h2brj9c8c xn--hxt814e xn--i1b6b1a6a2e xn--imr513n xn--io0a7i xn--j1aef xn--j1amh '
        . 'xn--j6w193g xn--jlq480n2rg xn--jvr189m xn--kcrx77d1x4a xn--kprw13d xn--kpry57d xn--kput3i xn--l1acc '
        . 'xn--lgbbat1ad8j xn--mgb9awbf xn--mgba3a3ejt xn--mgba3a4f16a xn--mgba7c0bbn0a xn--mgbaam7a8h '
        . 'xn--mgbab2bd xn--mgbah1a3hjkrd xn--mgbai9azgqp6j xn--mgbayh7gpa xn--mgbbh1a xn--mgbbh1a71e '
        . 'xn--mgbc0a9azcg xn--mgbca7dzdo xn--mgbcpq6gpa1a xn--mgberp4a5d4ar xn--mgbgu82a xn--mgbi4ecexp '
        . 'xn--mgbpl2fh xn--mgbt3dhd xn--mgbtx2b xn--mgbx4cd0ab xn--mix891f xn--mk1bu44c xn--mxtq1m '
        . 'xn--ngbc5azd xn--ngbe9e0a xn--ngbrx xn--node xn--nqv7f xn--nqv7fs00ema xn--nyqy26a xn--o3cw4h '
        . 'xn--ogbpf8fl xn--otu796d xn--p1acf xn--p1ai xn--pgbs0dh xn--pssy2u xn--q7ce6a xn--q9jyb4c '
        . 'xn--qcka1pmc xn--qxa6a xn--qxam xn--rhqv96g xn--rovu88b xn--rvc1e0am3e xn--s9brj9c xn--ses554g '
        . 'xn--t60b56a xn--tckwe xn--tiq49xqyj xn--unup4y xn--vermgensberater-ctb xn--vermgensberatung-pwb '
        . 'xn--vhquv xn--vuq861b xn--w4r85el8fhu5dnra xn--w4rs40l xn--wgbh1c xn--wgbl6a xn--xhq521b '
        . 'xn--xkc2al3hye2a xn--xkc2dl3a5ee0h xn--y9a3aq xn--yfro4i67o xn--ygbi2ammx xn--zfr164b xxx xyz '
        . 'yachts yahoo yamaxun yandex ye yodobashi yoga yokohama you youtube yt yun za zappos zara zero zip '
        . 'zm zone zuerich zw ';

    /**
     * The sites the check is switched on for, by the locale segment of their home URL
     * ("en-gb"). A site that is not listed is untouched.
     *
     * @return array<string, bool>
     */
    private static function locales(): array
    {
        return (array) \apply_filters('millboard/checkout_email_check_locales', ['en-gb' => true]);
    }

    private static function enabled(): bool
    {
        $locales = self::locales();

        return !empty($locales[RegionalPricing::current_locale()]);
    }

    public static function init(): void
    {
        if (!self::enabled()) {
            return;
        }

        \add_action('woocommerce_after_checkout_validation', [__CLASS__, 'validate'], 10, 2);
    }

    /**
     * WooCommerce has already run is_email() on the billing email and said so if it is
     * not shaped like an address, and fires this hook last whatever else went wrong. So
     * only an address that is shaped right gets here to be looked at.
     *
     * @param array<string, mixed> $data
     * @param \WP_Error $errors
     */
    public static function validate($data, $errors): void
    {
        if (!is_array($data) || !$errors instanceof \WP_Error || !self::enabled()) {
            return;
        }

        $email = trim((string) ($data['billing_email'] ?? ''));

        if ('' === $email || !\is_email($email)) {
            return;
        }

        // is_email() needs a dot after the @, so there is always an ending here.
        $ending = strtolower(substr((string) strrchr($email, '.'), 1));

        if (self::is_real_ending($ending)) {
            return;
        }

        $errors->add('billing_email_ending', self::message($email, $ending), ['id' => 'billing_email']);
    }

    /**
     * Is this the text after the last dot of a real top-level domain?
     */
    public static function is_real_ending(string $ending): bool
    {
        return isset(self::endings()[strtolower(ltrim(trim($ending), '.'))]);
    }

    /**
     * @return array<string, true> Ending => true, lower case.
     */
    private static function endings(): array
    {
        static $base = null;

        $base ??= array_fill_keys((array) preg_split('/\s+/', trim(self::ENDINGS), -1, PREG_SPLIT_NO_EMPTY), true);

        $extra = array_map(
            static fn ($ending): string => strtolower(ltrim(trim((string) $ending), '.')),
            (array) \apply_filters('millboard/checkout_email_extra_endings', [])
        );

        return $base + array_fill_keys(array_filter($extra), true);
    }

    /**
     * The one real ending a single edit away from the typed one, or null if there is none
     * or more than one. The second-level UK endings are candidates too, because couk and
     * conuk are not one edit from any single top-level domain but are one from co.uk.
     */
    private static function repair(string $ending): ?string
    {
        $candidates = array_map('strval', array_keys(self::endings()));

        foreach (self::UK_SECOND_LEVEL as $level) {
            $candidates[] = $level . '.uk';
        }

        $fixes = array_filter(
            $candidates,
            static fn (string $candidate): bool => 1 === levenshtein($ending, $candidate)
        );

        return 1 === count($fixes) ? (string) reset($fixes) : null;
    }

    private static function message(string $email, string $ending): string
    {
        $message = sprintf(
            /* translators: %s: the ending the customer typed, without the dot, for example conuk. */
            \__('That email address ends in “.%s”, which is not an ending we recognise. Please check it and try again.', 'granola'),
            \esc_html($ending)
        );

        $fix = self::repair($ending);

        if (null !== $fix) {
            $message .= ' ' . sprintf(
                /* translators: %s: the customer's address with its ending corrected. */
                \__('Did you mean %s?', 'granola'),
                \esc_html(substr($email, 0, -strlen($ending)) . $fix)
            );
        }

        return $message;
    }
}
