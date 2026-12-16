<?php

/**
 * Architect contact: a named contact beside a HubSpot form.
 *
 * The form is HubSpot's own embed, never hand-built inputs: its fields, consent
 * text, opt-out and follow-up all belong to the form in HubSpot, so a copy here
 * would look right and send nothing.
 */

$outbound = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" focusable="false"><path d="M7 17L17 7M9 7h8v8"/></svg>';

?>
<section <?= \Granola\Helpers::build_attributes($args['attributes']); ?>>
    <?php if (!empty($args['image'])) { ?>
        <div class="architect-contact__banner">
            <?= \Granola\Component::get('image', $args['image']); ?>
            <div class="architect-contact__shade" aria-hidden="true"></div>

            <div class="arch__wrap">
                <div class="architect-contact__intro mbh-reveal">
                    <?php if (!empty($args['eyebrow'])) { ?>
                        <p class="arch-eyebrow"><?= esc_html($args['eyebrow']); ?></p>
                    <?php } ?>

                    <?php if (!empty($args['heading'])) { ?>
                        <h2 class="arch-heading"><?= esc_html($args['heading']); ?></h2>
                    <?php } ?>

                    <?php if (!empty($args['name'])) { ?>
                        <p class="architect-contact__name"><?= esc_html($args['name']); ?></p>
                    <?php } ?>

                    <?php if (!empty($args['role'])) { ?>
                        <p class="architect-contact__role"><?= esc_html($args['role']); ?></p>
                    <?php } ?>
                </div>
            </div>
        </div>
    <?php } ?>

    <div class="architect-contact__body arch__wrap">
        <div class="architect-contact__details mbh-reveal">
            <?php if (!empty($args['intro'])) { ?>
                <p class="architect-contact__lead"><?= esc_html($args['intro']); ?></p>
            <?php } ?>

            <dl class="architect-contact__list">
                <?php if (!empty($args['phone'])) { ?>
                    <div class="architect-contact__row">
                        <dt><?= esc_html__('Phone', 'granola'); ?></dt>
                        <dd><a href="<?= esc_attr($args['phone_href']); ?>"><?= esc_html($args['phone']); ?></a></dd>
                    </div>
                <?php } ?>

                <?php if (!empty($args['email'])) { ?>
                    <div class="architect-contact__row">
                        <dt><?= esc_html__('Email', 'granola'); ?></dt>
                        <dd><a href="mailto:<?= esc_attr(antispambot($args['email'])); ?>"><?= esc_html(antispambot($args['email'])); ?></a></dd>
                    </div>
                <?php } ?>

                <?php if (!empty($args['linkedin'])) { ?>
                    <div class="architect-contact__row">
                        <dt><?= esc_html__('LinkedIn', 'granola'); ?></dt>
                        <dd><a class="architect-contact__outbound" href="<?= esc_url($args['linkedin']); ?>" target="_blank" rel="noopener"><?= esc_html($args['linkedin_label']); ?><?= $outbound; ?></a></dd>
                    </div>
                <?php } ?>

                <?php if (!empty($args['address'])) { ?>
                    <div class="architect-contact__row">
                        <dt><?= esc_html__('Office', 'granola'); ?></dt>
                        <dd><address><?= wp_kses($args['address'], ['br' => []]); ?></address></dd>
                    </div>
                <?php } ?>
            </dl>
        </div>

        <?php if ($args['hubspot_form_id']) { ?>
            <div class="architect-contact__form mbh-reveal">
                <?php if (!empty($args['form_heading'])) { ?>
                    <p class="architect-contact__form-heading"><?= esc_html($args['form_heading']); ?></p>
                <?php } ?>

                <div id="architect-contact-form-<?= esc_attr($args['hubspot_form_id']); ?>"></div>
                <script charset="utf-8" src="https://js-eu1.hsforms.net/forms/embed/v2.js"></script>
                <script>
                    hbspt.forms.create({
                        region: 'eu1',
                        portalId: '26853518',
                        formId: '<?= esc_js($args['hubspot_form_id']); ?>',
                        target: '#architect-contact-form-<?= esc_js($args['hubspot_form_id']); ?>',
                        css: ''
                    });
                </script>
            </div>
        <?php } ?>
    </div>
</section>
