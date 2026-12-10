<?php

namespace Theme\Hubspot;

/**
 * Sends each Australian checkout order to the form Concept Materials built in its own HubSpot.
 *
 * Concept is the exclusive Australian distributor and runs a separate HubSpot. Its agency
 * (Myscale) asked on 9 Dec 2026 for the AU checkout to post every order to a form there, so the
 * customer and the answers they gave arrive as a contact without anyone re-keying them. It is a
 * second copy, not a replacement: the "New order" email and Millboard's own CRM Perks feeds (AU
 * Live Contact, AU Live Order) carry on unchanged.
 *
 * ⚠️ This discloses a customer's name, email, phone, address, answers and free-text comment to a
 * third party. That is a data-sharing arrangement, so Compliance has to be content before it is
 * live on production.
 *
 * AU RESIDENTIAL ONLY. The gate is the home URL path being exactly `/en-au`. Not get_locale(),
 * which reads en_GB on en-ie and en-au alike, and not RegionalPricing::current_locale(), which
 * also reads `en-au` on `/en-au/commercial/`.
 *
 * QUEUED, NEVER INLINE, for the reason ConversionEmitter gives: a slow call to somebody else's API
 * must not sit in front of the customer. It runs on Action Scheduler and retries a failure the way
 * ConversionEmitter does. Action Scheduler being absent is the one case that sends inline, so the
 * order is not dropped.
 *
 * ONCE PER ORDER. A sent flag on the order means a status that flips back and forth, or two jobs
 * that overlap, cannot post twice.
 *
 * NEW ORDERS ONLY. Nothing completes an order on these sites, so they sit in processing for good,
 * and the day something starts completing or re-processing the backlog, every old AU order would
 * go to Concept. An order more than a day old is history and is skipped.
 *
 * STAGING CANNOT REACH CONCEPT. WriteGuard blocks every POST to api.hsforms.com off production and
 * logs the body (WC log source `millboard-crm-write-guard`), so a staging order shows exactly what
 * would have gone out and sends nothing.
 *
 * POSTED IS NOT DELIVERED. On 10 Dec 2026 the form endpoint answered 200 "Thanks for submitting the
 * form." to an invalid email, on api.hsforms.com and api-ap1.hsforms.com alike, so a 2xx shows only
 * that HubSpot received the request. The order note and the log therefore say "posted", and keep what
 * HubSpot answered: the status, its x-hubspot-correlation-id and the start of its reply. Whether a
 * contact exists is for Concept's portal to say.
 *
 * Only what Concept asked for is sent. Their properties differ from ours in two places, Who am I
 * and Project size, so those two are converted. An unrecognised project size is left out and
 * logged rather than sent, because HubSpot can reject a whole submission over one dropdown value
 * that is not among the property's options.
 */
class ConceptAuOrders
{
    public const ACTION = 'mb_concept_au_send_order';

    private const ENDPOINT = 'https://api.hsforms.com/submissions/v3/integration/submit/443088213/2028b8f7-0e34-4779-957d-98f9ee02b3d7';

    private const SENT = '_mb_concept_au_sent';

    private const GROUP = 'millboard-concept';

    private const LOG_SOURCE = 'millboard-concept-au';

    /**
     * Seconds before each retry. Short and finite: a lead that is hours late is worth little, and
     * an endless retry against a payload Concept rejects only fills the queue.
     */
    private const BACKOFF = [120, 600, 3600];

    /**
     * Who am I, from what the checkout stores to Concept's option. Every other answer is already
     * the same on both sides (Homeowner, Installer / Contractor, Architect / Designer).
     */
    private const WHO = [
        'distributor/reseller' => 'Dealer / Reseller',
        'commercialclient'     => 'Commercial',
    ];

    /**
     * Project size, from what the checkout stores to Concept's option.
     */
    private const SIZE = [
        'lessthan20m2' => '0-20m2',
        '21-100m2'     => '21-100m2',
        '100+m2'       => '100+m2',
    ];

    public static function init(): void
    {
        // Same two statuses as ConversionEmitter: the order is real once it is processing, whether
        // or not the browser ever reached the confirmation page.
        \add_action('woocommerce_order_status_processing', [__CLASS__, 'schedule'], 20, 1);
        \add_action('woocommerce_order_status_completed', [__CLASS__, 'schedule'], 20, 1);

        \add_action(self::ACTION, [__CLASS__, 'dispatch'], 10, 2);
    }

    /**
     * @param mixed $order_id
     */
    public static function schedule($order_id): void
    {
        try {
            if (!self::is_au_site()) {
                return;
            }

            $order = \wc_get_order($order_id);

            if (!$order instanceof \WC_Order || $order->get_meta(self::SENT) || !self::is_new($order)) {
                return;
            }

            if (!\function_exists('as_enqueue_async_action')) {
                self::dispatch($order->get_id());

                return;
            }

            if (!\as_has_scheduled_action(self::ACTION, [$order->get_id(), 0])) {
                \as_enqueue_async_action(self::ACTION, [$order->get_id(), 0], self::GROUP);
            }
        } catch (\Throwable $e) {
            self::log('error', sprintf('schedule failed for order %s: %s', is_scalar($order_id) ? $order_id : '?', $e->getMessage()));
        }
    }

    /**
     * Post one order. Runs from Action Scheduler.
     *
     * @param mixed $order_id
     * @param mixed $attempt  0 for the first try, then 1 to 3 for the retries.
     */
    public static function dispatch($order_id, $attempt = 0): void
    {
        try {
            $order = \wc_get_order($order_id);

            if (!$order instanceof \WC_Order || $order->get_meta(self::SENT)) {
                return;
            }

            $body = self::payload($order);

            if (null === $body) {
                return;
            }

            $response = \wp_remote_post(self::ENDPOINT, [
                'headers' => ['Content-Type' => 'application/json'],
                'body'    => \wp_json_encode($body),
                'timeout' => 10,
            ]);

            $code = \is_wp_error($response) ? 0 : (int) \wp_remote_retrieve_response_code($response);
            $attempt = (int) $attempt;
            // HubSpot's own reference for the request: what to quote to HubSpot support.
            $ref = self::reference($response);

            if ($code >= 200 && $code < 300) {
                $order->update_meta_data(self::SENT, gmdate('c'));
                $order->save();
                $order->add_order_note(sprintf("Posted to Concept Materials' HubSpot form (HTTP %d%s).", $code, $ref));
                self::log('info', sprintf('order %d posted (attempt %d): HTTP %d%s, reply %s', $order->get_id(), $attempt + 1, $code, $ref, self::reply($response)));

                return;
            }

            // None of these carries customer data: a transport message, or an HTTP code with
            // HubSpot's error types, and HubSpot's reference.
            $why = \is_wp_error($response) ? $response->get_error_message() : self::reason($response);
            $blocked = \is_wp_error($response) && 'millboard_crm_write_blocked' === $response->get_error_code();
            $transient = 0 === $code || 429 === $code || $code >= 500;

            if (!$blocked && $transient && isset(self::BACKOFF[$attempt]) && \function_exists('as_schedule_single_action')) {
                \as_schedule_single_action(time() + self::BACKOFF[$attempt], self::ACTION, [$order->get_id(), $attempt + 1], self::GROUP);
                self::log('warning', sprintf('order %d not posted (%s%s), retry %d queued', $order->get_id(), $why, $ref, $attempt + 1));

                return;
            }

            $order->add_order_note(sprintf("Not posted to Concept Materials' HubSpot form: %s%s.", $why, $ref));
            self::log('error', sprintf('order %d not posted: %s%s', $order->get_id(), $why, $ref));
        } catch (\Throwable $e) {
            self::log('error', sprintf('dispatch failed for order %s: %s', is_scalar($order_id) ? $order_id : '?', $e->getMessage()));
        }
    }

    /**
     * The form submission for an order, or null when there is no email to create a contact from.
     * Public so a staging order can be read without sending anything.
     *
     * @return array<string, mixed>|null
     */
    public static function payload(\WC_Order $order): ?array
    {
        $email = trim((string) $order->get_billing_email());

        if ('' === $email) {
            return null;
        }

        $who = trim((string) $order->get_meta('who-am-i'));
        $date = $order->get_date_created();

        // In the order Concept listed them. Country and state go as the codes WooCommerce stores.
        $values = [
            'email'                     => $email,
            'firstname'                 => $order->get_billing_first_name(),
            'lastname'                  => $order->get_billing_last_name(),
            'country'                   => $order->get_billing_country(),
            'address'                   => $order->get_billing_address_1(),
            'address_street_2'          => $order->get_billing_address_2(),
            'city'                      => $order->get_billing_city(),
            'state'                     => $order->get_billing_state(),
            'zip'                       => $order->get_billing_postcode(),
            'phone'                     => $order->get_billing_phone(),
            'who_am_i'                  => self::WHO[self::key($who)] ?? $who,
            'project_start_time'        => $order->get_meta('project-start-time'),
            'project_size'              => self::size(trim((string) $order->get_meta('project-size'))),
            'how_did_you_hear_about_us' => $order->get_meta('how-did-you-hear-about-us'),
            'additional_comments'       => $order->get_meta('additional-comments'),
            'woo_order_number'          => $order->get_order_number(),
            'woo_order_date'            => $date ? $date->date('Y-m-d') : '',
            'woo_products'              => self::products($order),
        ];

        $fields = [];

        foreach ($values as $name => $value) {
            $value = trim((string) $value);

            if ('' !== $value) {
                $fields[] = ['objectTypeId' => '0-1', 'name' => $name, 'value' => $value];
            }
        }

        return [
            'fields'  => $fields,
            'context' => ['pageUri' => \wc_get_checkout_url(), 'pageName' => 'Millboard AU checkout'],
        ];
    }

    private static function is_au_site(): bool
    {
        $path = (string) \wp_parse_url((string) \get_option('home'), PHP_URL_PATH);

        return 'en-au' === strtolower(trim($path, '/'));
    }

    /**
     * Placed within the last day. A day is slack for an order that is paid after it is placed.
     */
    private static function is_new(\WC_Order $order): bool
    {
        $created = $order->get_date_created();

        return $created && time() - $created->getTimestamp() <= DAY_IN_SECONDS;
    }

    /**
     * Compare answers without caring about case, spaces (a non-breaking one included), the
     * superscript 2, or which dash was typed.
     */
    private static function key(string $value): string
    {
        $value = (string) preg_replace('/\s+/u', '', strtolower($value));

        return str_replace(['–', '—', '²'], ['-', '-', '2'], $value);
    }

    private static function size(string $value): string
    {
        if ('' === $value) {
            return '';
        }

        $mapped = self::SIZE[self::key($value)] ?? null;

        if (null === $mapped) {
            self::log('warning', sprintf('project size "%s" has no Concept option, left out', substr($value, 0, 60)));

            return '';
        }

        return $mapped;
    }

    /**
     * One line per item, "Name xQty", the way Concept's own reference file writes them.
     */
    private static function products(\WC_Order $order): string
    {
        $lines = [];

        foreach ($order->get_items() as $item) {
            // WooCommerce holds the name HTML-escaped ("Board &amp; Batten+"); this is a plain text field.
            $lines[] = html_entity_decode((string) $item->get_name(), ENT_QUOTES | ENT_HTML5, 'UTF-8') . ' x' . (int) $item->get_quantity();
        }

        return implode("\n", $lines);
    }

    /**
     * @param array<string, mixed> $response
     */
    private static function reason($response): string
    {
        $json = json_decode((string) \wp_remote_retrieve_body($response), true);
        $errors = is_array($json) && is_array($json['errors'] ?? null) ? $json['errors'] : [];
        $types = array_unique(array_filter(array_column($errors, 'errorType')));

        return trim(sprintf('HTTP %d %s', (int) \wp_remote_retrieve_response_code($response), implode(', ', $types)));
    }

    /**
     * HubSpot's reference for the request as a ", HubSpot ref ..." tail for a note or a log, or
     * nothing when it sent none.
     *
     * @param mixed $response
     */
    private static function reference($response): string
    {
        $ref = (string) preg_replace('/[^A-Za-z0-9-]/', '', substr((string) \wp_remote_retrieve_header($response, 'x-hubspot-correlation-id'), 0, 64));

        return '' === $ref ? '' : ', HubSpot ref ' . $ref;
    }

    /**
     * The start of HubSpot's reply, with anything that looks like an email address taken out, so a
     * log never holds customer data.
     *
     * @param mixed $response
     */
    private static function reply($response): string
    {
        $body = (string) preg_replace('/[^\s"\'<>@]+@[^\s"\'<>]+/', '[email]', trim((string) \wp_remote_retrieve_body($response)));

        return strlen($body) > 200 ? substr($body, 0, 200) . '...' : $body;
    }

    private static function log(string $level, string $message): void
    {
        if (\function_exists('wc_get_logger')) {
            \wc_get_logger()->log($level, $message, ['source' => self::LOG_SOURCE]);
        }
    }
}
