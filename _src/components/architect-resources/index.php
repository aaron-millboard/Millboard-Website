<?php

/**
 * Architect resources: specification links, then the free samples panel.
 *
 * The samples panel carries id="samples" so a button anywhere on the page can
 * jump to it, which means one of these blocks per page.
 */

$arrow = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" focusable="false"><path d="M7 17L17 7M9 7h8v8"/></svg>';

?>
<section <?= \Granola\Helpers::build_attributes($args['attributes']); ?>>
    <div class="arch__wrap">
        <div class="architect-resources__head mbh-reveal">
            <?php if (!empty($args['eyebrow'])) { ?>
                <p class="arch-eyebrow"><?= esc_html($args['eyebrow']); ?></p>
            <?php } ?>

            <?php if (!empty($args['heading'])) { ?>
                <h2 class="arch-heading"><?= esc_html($args['heading']); ?></h2>
            <?php } ?>

            <?php if (!empty($args['intro'])) { ?>
                <p class="architect-resources__intro arch-text"><?= esc_html($args['intro']); ?></p>
            <?php } ?>
        </div>

        <?php if (!empty($args['links'])) { ?>
            <ul class="architect-resources__links mbh-reveal" role="list">
                <?php foreach ($args['links'] as $row) { ?>
                    <li>
                        <a class="architect-resources__link" href="<?= esc_url($row['link']['url']); ?>"<?= !empty($row['link']['target']) ? ' target="_blank" rel="noopener"' : ''; ?>>
                            <span>
                                <span class="architect-resources__label"><?= esc_html($row['label']); ?></span>
                                <?php if (!empty($row['description'])) { ?>
                                    <span class="architect-resources__description"><?= esc_html($row['description']); ?></span>
                                <?php } ?>
                            </span>
                            <?= $arrow; ?>
                        </a>
                    </li>
                <?php } ?>
            </ul>
        <?php } ?>

        <?php if (!empty($args['samples_heading'])) { ?>
            <div class="architect-resources__samples mbh-reveal" id="samples">
                <div class="architect-resources__samples-copy">
                    <?php if (!empty($args['samples_eyebrow'])) { ?>
                        <p class="architect-resources__samples-eyebrow"><?= esc_html($args['samples_eyebrow']); ?></p>
                    <?php } ?>
                    <p class="architect-resources__samples-heading"><?= esc_html($args['samples_heading']); ?></p>
                    <?php if (!empty($args['samples_body'])) { ?>
                        <p class="architect-resources__samples-body"><?= esc_html($args['samples_body']); ?></p>
                    <?php } ?>
                </div>

                <?php if (!empty($args['samples_link']['url'])) { ?>
                    <a class="arch-btn arch-btn--dark" href="<?= esc_url($args['samples_link']['url']); ?>"<?= !empty($args['samples_link']['target']) ? ' target="_blank" rel="noopener"' : ''; ?>><?= esc_html($args['samples_link']['title']); ?></a>
                <?php } ?>
            </div>
        <?php } ?>
    </div>
</section>
