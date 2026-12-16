<?php

/**
 * Architect spec table: a real table (one header row, row headers), styled as
 * ruled lines. Wide on desktop; on phones it scrolls inside its own region.
 */

?>
<section <?= \Granola\Helpers::build_attributes($args['attributes']); ?>>
    <div class="arch__wrap architect-spec-table__layout">
        <div class="architect-spec-table__head mbh-reveal">
            <?php if (!empty($args['eyebrow'])) { ?>
                <p class="arch-eyebrow"><?= esc_html($args['eyebrow']); ?></p>
            <?php } ?>

            <?php if (!empty($args['heading'])) { ?>
                <h2 class="arch-heading" id="<?= esc_attr($args['uid']); ?>-heading"><?= esc_html($args['heading']); ?></h2>
            <?php } ?>

            <?php if (!empty($args['intro'])) { ?>
                <p class="architect-spec-table__intro arch-text"><?= esc_html($args['intro']); ?></p>
            <?php } ?>

            <?php if (!empty($args['link']['url'])) { ?>
                <a class="architect-spec-table__link" href="<?= esc_url($args['link']['url']); ?>"<?= !empty($args['link']['target']) ? ' target="_blank" rel="noopener"' : ''; ?>><?= esc_html($args['link']['title']); ?></a>
            <?php } ?>
        </div>

        <div class="mbh-reveal">
            <div class="architect-spec-table__scroll" role="region" tabindex="0" aria-labelledby="<?= esc_attr($args['uid']); ?>-heading">
                <table class="architect-spec-table__table">
                    <thead>
                        <tr>
                            <td></td>
                            <?php foreach ($args['columns'] as $column) { ?>
                                <th scope="col"><?= esc_html($column); ?></th>
                            <?php } ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($args['rows'] as $row) { ?>
                            <tr>
                                <th scope="row"><?= esc_html($row['label']); ?></th>
                                <?php foreach ($row['cells'] as $cell) { ?>
                                    <td><?= esc_html($cell); ?></td>
                                <?php } ?>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>

            <?php if (!empty($args['note'])) { ?>
                <p class="architect-spec-table__note"><?= esc_html($args['note']); ?></p>
            <?php } ?>
        </div>
    </div>
</section>
