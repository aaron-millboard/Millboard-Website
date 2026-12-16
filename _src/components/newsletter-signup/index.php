<?php

/**
 * Newsletter sign-up: a photograph beside the mailing list form.
 *
 * The form is embedded from HubSpot with its styles off (css: ''), so its fields,
 * consent wording and submissions stay in HubSpot and the page styles it.
 */

?>
<section <?= \Granola\Helpers::build_attributes($args['attributes']); ?><?= !empty($args['heading']) ? ' aria-labelledby="' . esc_attr($args['heading_id']) . '"' : ''; ?>>
    <div class="arch__wrap">
        <div class="newsletter-signup__panel mbh-reveal">
            <?php if (!empty($args['image'])) { ?>
                <?= \Granola\Component::get('image', $args['image']); ?>
            <?php } ?>

            <div class="newsletter-signup__body">
                <?php if (!empty($args['eyebrow'])) { ?>
                    <p class="arch-eyebrow"><?= esc_html($args['eyebrow']); ?></p>
                <?php } ?>

                <?php if (!empty($args['heading'])) { ?>
                    <h2 class="arch-heading" id="<?= esc_attr($args['heading_id']); ?>"><?= esc_html($args['heading']); ?></h2>
                <?php } ?>

                <?php if (!empty($args['body'])) { ?>
                    <p class="newsletter-signup__text arch-text"><?= esc_html($args['body']); ?></p>
                <?php } ?>

                <?php if (!empty($args['hubspot_form_id'])) { ?>
                    <div class="newsletter-signup__form arch-hsform" id="newsletter-signup-form-<?= esc_attr($args['hubspot_form_id']); ?>"></div>
                    <script charset="utf-8" src="https://js-eu1.hsforms.net/forms/embed/v2.js"></script>
                    <script>
                        hbspt.forms.create({
                            region: 'eu1',
                            portalId: '26853518',
                            formId: '<?= esc_js($args['hubspot_form_id']); ?>',
                            target: '#newsletter-signup-form-<?= esc_js($args['hubspot_form_id']); ?>',
                            <?php if (!empty($args['submit_label'])) { ?>
                                submitText: '<?= esc_js($args['submit_label']); ?>',
                            <?php } ?>
                            css: ''
                        });
                    </script>
                <?php } ?>
            </div>
        </div>
    </div>
</section>
