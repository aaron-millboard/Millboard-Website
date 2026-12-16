<?php

/**
 * Architect statement: a centred line in large caps, then a paragraph.
 */

?>
<section <?= \Granola\Helpers::build_attributes($args['attributes']); ?>>
    <div class="arch__wrap">
        <h2 class="architect-statement__heading mbh-reveal">
            <?= esc_html($args['heading']); ?>
            <?php if (!empty($args['subheading'])) { ?>
                <span class="architect-statement__sub"><?= esc_html($args['subheading']); ?></span>
            <?php } ?>
        </h2>

        <?php if (!empty($args['body'])) { ?>
            <p class="architect-statement__body arch-text mbh-reveal"><?= esc_html($args['body']); ?></p>
        <?php } ?>
    </div>
</section>
