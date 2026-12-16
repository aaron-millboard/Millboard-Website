<?php

/**
 * Newsletter sign-up: a photograph beside the mailing list form.
 *
 * The form is Gravity Forms, rendered by its own shortcode, for the same reason
 * as home-newsletter: the submission and consent handling belong to the form.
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

                <?php if (!empty($args['gravity_form_id'])) { ?>
                    <div class="newsletter-signup__form">
                        <?= do_shortcode('[gravityform id="' . absint($args['gravity_form_id']) . '" title="false" description="false" ajax="true"]'); ?>
                    </div>
                <?php } ?>

                <?php if (!empty($args['legal'])) { ?>
                    <div class="newsletter-signup__legal"><?= wp_kses_post($args['legal']); ?></div>
                <?php } ?>
            </div>
        </div>
    </div>
</section>
