<?php

/**
 * Architect hero.
 *
 * A full-bleed photograph carrying the page's h1. The film is optional and
 * plays in a native <dialog>, so focus, Escape and the backdrop come from the
 * browser rather than from script.
 */

?>
<section <?= \Granola\Helpers::build_attributes($args['attributes']); ?>>
    <?= \Granola\Component::get('image', $args['image']); ?>
    <div class="architect-hero__scrim" aria-hidden="true"></div>

    <div class="architect-hero__content arch__wrap">
        <?php if (!empty($args['eyebrow'])) { ?>
            <p class="arch-eyebrow"><?= esc_html($args['eyebrow']); ?></p>
        <?php } ?>

        <h1 class="architect-hero__heading"><?= esc_html($args['heading']); ?></h1>

        <div class="architect-hero__row">
            <?php if (!empty($args['strapline'])) { ?>
                <p class="architect-hero__strapline"><?= esc_html($args['strapline']); ?></p>
            <?php } ?>

            <div class="architect-hero__actions">
                <?php if (!empty($args['primary_link']['url'])) { ?>
                    <a class="arch-btn arch-btn--light" href="<?= esc_url($args['primary_link']['url']); ?>"<?= !empty($args['primary_link']['target']) ? ' target="_blank" rel="noopener"' : ''; ?>><?= esc_html($args['primary_link']['title']); ?></a>
                <?php } ?>

                <?php if (!empty($args['secondary_link']['url'])) { ?>
                    <a class="arch-btn arch-btn--outline-light" href="<?= esc_url($args['secondary_link']['url']); ?>"<?= !empty($args['secondary_link']['target']) ? ' target="_blank" rel="noopener"' : ''; ?>><?= esc_html($args['secondary_link']['title']); ?></a>
                <?php } ?>

                <?php if ($args['film_url']) { ?>
                    <button type="button" class="arch-btn arch-btn--ghost" data-architect-film-open>
                        <svg width="28" height="28" viewBox="0 0 28 28" fill="none" aria-hidden="true" focusable="false"><circle cx="14" cy="14" r="13" stroke="currentColor"/><path d="M11.5 9.5l7 4.5-7 4.5z" fill="currentColor"/></svg>
                        <?= esc_html($args['film_label']); ?>
                    </button>
                <?php } ?>
            </div>
        </div>
    </div>

    <?php if ($args['film_url']) { ?>
        <dialog class="architect-hero__dialog" aria-label="<?= esc_attr($args['film_label']); ?>">
            <button type="button" class="architect-hero__close" data-architect-film-close aria-label="<?= esc_attr__('Close video', 'granola'); ?>">
                <svg width="18" height="18" viewBox="0 0 18 18" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" focusable="false"><path d="M3 3l12 12M15 3L3 15"/></svg>
            </button>
            <video class="architect-hero__video" data-src="<?= esc_url($args['film_url']); ?>" poster="<?= esc_url($args['poster_url']); ?>" controls playsinline preload="none"></video>
        </dialog>
    <?php } ?>
</section>
