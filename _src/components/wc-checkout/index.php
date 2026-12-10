<?php

$checkout = WC()->checkout();

// If checkout registration is disabled and not logged in, the user cannot checkout.
if (!$checkout->is_registration_enabled() && $checkout->is_registration_required() && ! is_user_logged_in()) {
    echo esc_html(apply_filters('woocommerce_checkout_must_be_logged_in_message', __('You must be logged in to checkout.', 'woocommerce')));
    return;
}

// Fire the hook: WooCommerce Stripe Gateway 11.3.0+ only loads the card field script
// when it has run (did_action check). WooCommerce's own output on it is unhooked,
// because this theme renders notices in page-header and the coupon form in review-order.
remove_action('woocommerce_before_checkout_form', 'woocommerce_output_all_notices', 10);
remove_action('woocommerce_before_checkout_form', 'woocommerce_checkout_login_form', 10);
remove_action('woocommerce_before_checkout_form', 'woocommerce_checkout_coupon_form', 10);
do_action('woocommerce_before_checkout_form', $checkout);
?>

<form
    name="checkout"
    method="post"
    class="checkout woocommerce-checkout"
    action="<?php echo esc_url(wc_get_checkout_url()); ?>"
    enctype="multipart/form-data"
    aria-label="<?php echo esc_attr__('Checkout', 'woocommerce'); ?>"
>

    <?php if ($checkout->get_checkout_fields()) : ?>
        <?php do_action('woocommerce_checkout_before_customer_details'); ?>

        <div class="checkout__fields" id="customer_details">
            <div id="checkout__notices"></div>

            <!-- Contact Information Section -->
            <div class="checkout__section">
                <div class="checkout__section-header">
                    <h2><?php esc_html_e('Contact information', 'granola'); ?></h2>
                    <div><?php esc_html_e("We'll use this email to send you details and updates about your order.", 'granola'); ?></div>
                </div>

                <div class="checkout__section-fields">
                    <?php
                    $email_field = $checkout->get_checkout_fields('billing')['billing_email'];
                    woocommerce_form_field('billing_email', $email_field, $checkout->get_value('billing_email'));
                    ?>
                </div>

                <div>
                    <?php if (!is_user_logged_in() && $checkout->is_registration_enabled()) : ?>
                        <div class="woocommerce-account-fields">
                            <?php if (! $checkout->is_registration_required()) : ?>
                                <p class="form-row form-row-wide create-account">
                                    <label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox">
                                        <input class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" id="createaccount" <?php checked(( true === $checkout->get_value('createaccount') || ( true === apply_filters('woocommerce_create_account_default_checked', false) ) ), true); ?> type="checkbox" name="createaccount" value="1" /> <span><?php esc_html_e('Create an account?', 'woocommerce'); ?></span>
                                    </label>
                                </p>
                            <?php endif; ?>

                            <?php if ($checkout->get_checkout_fields('account')) : ?>
                                <div class="create-account">
                                    <?php foreach ($checkout->get_checkout_fields('account') as $key => $field) : ?>
                                        <?php woocommerce_form_field($key, $field, $checkout->get_value($key)); ?>
                                    <?php endforeach; ?>
                                    <div class="clear"></div>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Billing Address Section -->
            <div class="checkout__section">
                <div class="checkout__section-header">
                    <h2><?php esc_html_e('Billing address', 'granola'); ?></h2>
                    <div><?php esc_html_e("Enter your billing address details.", 'granola'); ?></div>
                </div>

                <div class="checkout__section-fields">
                    <?php
                    $fields = $checkout->get_checkout_fields('billing');
                    foreach ($fields as $key => $field) {
                        if ($key === 'billing_email') {
                            continue; // Skip email field as it's already rendered above
                        }
                        woocommerce_form_field($key, $field, $checkout->get_value($key));
                    }
                    ?>

                    <?php if (true === WC()->cart->needs_shipping_address()) : ?>
                        <div id="ship-to-different-address">
                            <label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox">
                                <input id="ship-to-different-address-checkbox" class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" <?php checked(apply_filters('woocommerce_ship_to_different_address_checked', 'shipping' === get_option('woocommerce_ship_to_destination') ? 1 : 0), 1); ?> type="checkbox" name="ship_to_different_address" value="1" /> <span><?php esc_html_e('Ship to a different address?', 'woocommerce'); ?></span>
                            </label>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (true === WC()->cart->needs_shipping_address()) : ?>
                <div class="checkout__section shipping_address woocommerce-shipping-fields__field-wrapper">
                    <div class="checkout__section-header">
                        <h2><?php esc_html_e('Shipping address', 'granola'); ?></h2>
                        <div><?php esc_html_e("Enter the address where you want your order delivered.", 'granola'); ?></div>
                    </div>

                    <div class="checkout__section-fields">
                        <?php
                        $fields = $checkout->get_checkout_fields('shipping');

                        foreach ($fields as $key => $field) {
                            woocommerce_form_field($key, $field, $checkout->get_value($key));
                        }
                        ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php
            // The terms checkbox belongs with the form, not down in the payment
            // section: payment sits in the grid's second row, so on a short order it
            // was left on its own in the row gap.
            //
            // Rendered here rather than in checkout/payment.php because that markup
            // is the fragment WooCommerce replaces on every update_order_review call.
            // A copy left there would come back as a second checkbox, and the tick
            // would be lost, the moment anything triggered a totals refresh, which
            // this component's own script does 500ms after load.
            wc_get_template('checkout/terms.php');
            ?>

            <div class="checkout__section">
                <div class="checkout__section-header">
                    <h2><?php esc_html_e('Shipping method', 'granola'); ?></h2>
                </div>

                <?= \Granola\Component::get('wc-checkout/shipping'); ?>
            </div>
        </div>

        <?php // do_action('woocommerce_checkout_after_customer_details'); ?>
    <?php endif; ?>

    <div class="checkout__summary">
        <?php do_action('woocommerce_checkout_before_order_review_heading'); ?>

        <h2 class="woocommerce__section-header" id="order_review_heading">
            <?php esc_html_e('Order summary', 'granola'); ?>
        </h2>

        <?php do_action('woocommerce_checkout_before_order_review'); ?>

        <?php woocommerce_order_review(); ?>

        <?php do_action('woocommerce_checkout_after_order_review'); ?>
    </div>

    <div class="checkout__fields" id="payment_details">
        <?php woocommerce_checkout_payment(); ?>
    </div>
</form>

<?php do_action('woocommerce_after_checkout_form', $checkout); ?>
