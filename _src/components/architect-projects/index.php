<?php

/**
 * Architect projects: heading and an "all case studies" link over three tall
 * photographs, each linking to its case study.
 */

$arrow = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" focusable="false"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';

?>
<section <?= \Granola\Helpers::build_attributes($args['attributes']); ?>>
    <div class="arch__wrap">
        <div class="architect-projects__head mbh-reveal">
            <div>
                <?php if (!empty($args['eyebrow'])) { ?>
                    <p class="arch-eyebrow"><?= esc_html($args['eyebrow']); ?></p>
                <?php } ?>

                <?php if (!empty($args['heading'])) { ?>
                    <h2 class="arch-heading"><?= esc_html($args['heading']); ?></h2>
                <?php } ?>
            </div>

            <?php if (!empty($args['link']['url'])) { ?>
                <a class="architect-projects__all" href="<?= esc_url($args['link']['url']); ?>"<?= !empty($args['link']['target']) ? ' target="_blank" rel="noopener"' : ''; ?>><?= esc_html($args['link']['title']); ?></a>
            <?php } ?>
        </div>

        <ul class="architect-projects__list" role="list">
            <?php foreach ($args['projects'] as $project) { ?>
                <li class="mbh-reveal">
                    <a class="architect-projects__card" href="<?= esc_url($project['link']['url']); ?>"<?= !empty($project['link']['target']) ? ' target="_blank" rel="noopener"' : ''; ?>>
                        <?= \Granola\Component::get('image', $project['image']); ?>
                        <span class="architect-projects__title"><?= esc_html($project['title']); ?><?= $arrow; ?></span>
                        <?php if (!empty($project['products'])) { ?>
                            <span class="architect-projects__products"><?= esc_html($project['products']); ?></span>
                        <?php } ?>
                    </a>
                </li>
            <?php } ?>
        </ul>
    </div>
</section>
