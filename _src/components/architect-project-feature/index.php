<?php

/**
 * Architect project feature: a full-bleed project photograph and its case study.
 */

?>
<section <?= \Granola\Helpers::build_attributes($args['attributes']); ?>>
    <?= \Granola\Component::get('image', $args['image']); ?>
    <div class="architect-project-feature__scrim" aria-hidden="true"></div>

    <div class="architect-project-feature__content arch__wrap mbh-reveal">
        <?php if (!empty($args['heading'])) { ?>
            <h2 class="arch-heading architect-project-feature__heading"><?= esc_html($args['heading']); ?></h2>
        <?php } ?>

        <div class="architect-project-feature__meta">
            <?php if (!empty($args['label'])) { ?>
                <p class="architect-project-feature__label"><?= esc_html($args['label']); ?></p>
            <?php } ?>

            <?php if (!empty($args['project_name'])) { ?>
                <p class="architect-project-feature__name"><?= esc_html($args['project_name']); ?></p>
            <?php } ?>

            <?php if (!empty($args['link']['url'])) { ?>
                <a class="arch-btn arch-btn--outline-light" href="<?= esc_url($args['link']['url']); ?>"<?= !empty($args['link']['target']) ? ' target="_blank" rel="noopener"' : ''; ?>><?= esc_html($args['link']['title']); ?></a>
            <?php } ?>
        </div>
    </div>
</section>
