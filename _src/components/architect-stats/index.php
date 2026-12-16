<?php

/**
 * Architect stats: large figures on a dark band.
 *
 * Each figure is written out in full. The count-up in scripts/main.js runs on
 * a copy hidden from screen readers, which only ever hear the real number.
 */

?>
<section <?= \Granola\Helpers::build_attributes($args['attributes']); ?>>
    <div class="arch__wrap">
        <?php if (!empty($args['eyebrow'])) { ?>
            <p class="arch-eyebrow"><?= esc_html($args['eyebrow']); ?></p>
        <?php } ?>

        <div class="architect-stats__grid">
            <?php foreach ($args['stats'] as $stat) { ?>
                <div class="architect-stats__item mbh-reveal">
                    <p class="architect-stats__figure">
                        <span class="visually-hidden"><?= esc_html($stat['display'] . $stat['suffix']); ?></span>
                        <span aria-hidden="true"><span class="architect-stats__num" <?= $stat['plain'] ? '' : 'data-count-to="' . esc_attr($stat['value']) . '"'; ?>><?= esc_html($stat['display']); ?></span><?= $stat['suffix'] !== '' ? '<span class="architect-stats__suffix">' . esc_html($stat['suffix']) . '</span>' : ''; ?></span>
                    </p>

                    <?php if (!empty($stat['label'])) { ?>
                        <p class="architect-stats__label"><?= esc_html($stat['label']); ?></p>
                    <?php } ?>

                    <?php if (!empty($stat['description']) || !empty($stat['link']['url'])) { ?>
                        <p class="architect-stats__description">
                            <?= esc_html($stat['description'] ?? ''); ?>
                            <?php if (!empty($stat['link']['url'])) { ?>
                                <a href="<?= esc_url($stat['link']['url']); ?>"<?= !empty($stat['link']['target']) ? ' target="_blank" rel="noopener"' : ''; ?>><?= esc_html($stat['link']['title']); ?></a>
                            <?php } ?>
                        </p>
                    <?php } ?>
                </div>
            <?php } ?>
        </div>
    </div>
</section>
