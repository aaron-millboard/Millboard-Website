<?php

/**
 * Architect media split: a square photograph beside headed copy.
 */

?>
<section <?= \Granola\Helpers::build_attributes($args['attributes']); ?>>
    <div class="architect-media-split__inner arch__wrap">
        <div class="architect-media-split__media mbh-reveal mbh-reveal--image">
            <?= \Granola\Component::get('image', $args['image']); ?>
        </div>

        <div class="architect-media-split__body mbh-reveal">
            <?php if (!empty($args['eyebrow'])) { ?>
                <p class="arch-eyebrow"><?= esc_html($args['eyebrow']); ?></p>
            <?php } ?>

            <?php if (!empty($args['heading'])) { ?>
                <h2 class="arch-heading"><?= esc_html($args['heading']); ?></h2>
            <?php } ?>

            <?php if (!empty($args['body'])) { ?>
                <div class="architect-media-split__text arch-text"><?= wp_kses_post($args['body']); ?></div>
            <?php } ?>

            <?php if (!empty($args['link']['url'])) { ?>
                <a class="arch-btn arch-btn--dark architect-media-split__link" href="<?= esc_url($args['link']['url']); ?>"<?= !empty($args['link']['target']) ? ' target="_blank" rel="noopener"' : ''; ?>><?= esc_html($args['link']['title']); ?></a>
            <?php } ?>
        </div>
    </div>
</section>
