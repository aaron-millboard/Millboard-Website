<?php

/**
 * Architect fire: heading beside the guidance, then each classification as a
 * large figure with its product and report, then the tested build-ups.
 */

$arrow = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" focusable="false"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';

?>
<section <?= \Granola\Helpers::build_attributes($args['attributes']); ?>>
    <div class="arch__wrap">
        <div class="architect-fire__head mbh-reveal">
            <div>
                <?php if (!empty($args['eyebrow'])) { ?>
                    <p class="arch-eyebrow"><?= esc_html($args['eyebrow']); ?></p>
                <?php } ?>

                <?php if (!empty($args['heading'])) { ?>
                    <h2 class="arch-heading"><?= esc_html($args['heading']); ?></h2>
                <?php } ?>
            </div>

            <?php if (!empty($args['body'])) { ?>
                <div class="architect-fire__body"><?= wp_kses_post($args['body']); ?></div>
            <?php } ?>
        </div>

        <ul class="architect-fire__grid mbh-reveal" role="list">
            <?php foreach ($args['classifications'] as $row) { ?>
                <li class="architect-fire__item">
                    <p class="architect-fire__class"><?= esc_html($row['classification']); ?></p>
                    <p class="architect-fire__product"><?= esc_html($row['product']); ?></p>
                    <?php if (!empty($row['report'])) { ?>
                        <p class="architect-fire__report"><?= wp_kses($row['report'], ['br' => []]); ?></p>
                    <?php } ?>
                </li>
            <?php } ?>
        </ul>

        <?php if (!empty($args['note']) || !empty($args['link']['url'])) { ?>
            <div class="architect-fire__foot mbh-reveal">
                <?php if (!empty($args['note'])) { ?>
                    <p class="architect-fire__note"><?= esc_html($args['note']); ?></p>
                <?php } ?>

                <?php if (!empty($args['link']['url'])) { ?>
                    <a class="arch-btn arch-btn--outline-light" href="<?= esc_url($args['link']['url']); ?>"<?= !empty($args['link']['target']) ? ' target="_blank" rel="noopener"' : ''; ?>><?= esc_html($args['link']['title']); ?><?= $arrow; ?></a>
                <?php } ?>
            </div>
        <?php } ?>
    </div>
</section>
