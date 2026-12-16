<?php

/**
 * Architect applications: heading and intro over a row of linked photo tiles.
 */

$arrow = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" focusable="false"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';

?>
<section <?= \Granola\Helpers::build_attributes($args['attributes']); ?>>
    <div class="arch__wrap">
        <?php if (!empty($args['heading']) || !empty($args['intro'])) { ?>
            <div class="architect-applications__head mbh-reveal">
                <div class="architect-applications__titles">
                    <?php if (!empty($args['eyebrow'])) { ?>
                        <p class="arch-eyebrow"><?= esc_html($args['eyebrow']); ?></p>
                    <?php } ?>

                    <?php if (!empty($args['heading'])) { ?>
                        <h2 class="arch-heading"><?= esc_html($args['heading']); ?></h2>
                    <?php } ?>
                </div>

                <?php if (!empty($args['intro'])) { ?>
                    <p class="architect-applications__intro arch-text"><?= esc_html($args['intro']); ?></p>
                <?php } ?>
            </div>
        <?php } ?>

        <ul class="architect-applications__tiles" role="list">
            <?php foreach ($args['tiles'] as $tile) { ?>
                <li class="mbh-reveal">
                    <a class="architect-applications__tile" href="<?= esc_url($tile['link']['url']); ?>"<?= !empty($tile['link']['target']) ? ' target="_blank" rel="noopener"' : ''; ?><?= $tile['gallery_category'] instanceof \WP_Term ? ' data-filter-preselect="image_category:' . esc_attr($tile['gallery_category']->slug) . '"' : ''; ?>>
                        <?= \Granola\Component::get('image', $tile['image']); ?>
                        <span class="architect-applications__label"><?= esc_html($tile['label']); ?><?= $arrow; ?></span>
                    </a>
                </li>
            <?php } ?>
        </ul>
    </div>
</section>
