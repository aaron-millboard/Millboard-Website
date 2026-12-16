<?php
/**
 * Step two of a sample order: who it is for, and where it goes.
 *
 * From Theme\WooCommerce\SampleOrderCheckout::render_details():
 *   $lines array<int,int> product/variation id => quantity, already validated
 *   $units int            total units
 *
 * THIS IS THE CHECKOUT'S FORM, NOT A NEW ONE.
 *
 * Every row is WooCommerce's own markup -- `p.form-row` carrying form-row-wide,
 * form-row-first or form-row-last, a label, and the control inside
 * `span.woocommerce-input-wrapper` -- because the account page is wrapped in
 * `.woocommerce` and wc-checkout's main.scss styles `.woocommerce .form-row`
 * from the global bundle. Emitting what checkout emits means the boxed field,
 * the label and the required marker all arrive already styled, with no second
 * opinion about what a Millboard form looks like.
 *
 * Widths follow checkout's rule exactly: a field is half the row only as one of
 * a first/last pair, otherwise it is full width. Checkout runs town, county and
 * postcode full width one under another, so this does too.
 *
 * The address rows keep WooCommerce's `<key>_field` ids and `billing_*` input
 * names: the Addressy/Loqate script positions its postcode lookup against those
 * ids and binds its autocomplete to the inputs by name. The country select has
 * to be present for the same reason, because the Addressy init reads it to
 * drive the search.
 *
 * @package Millboard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Theme\WooCommerce\SampleOrderCheckout as Checkout;
use Theme\WooCommerce\ConsentFields;

$mb_persona   = Checkout::checkout_options( 'website_persona' );
$mb_size      = Checkout::checkout_options( 'project-size' );
$mb_start     = Checkout::checkout_options( 'project-start-time' );
$mb_staff     = Checkout::staff_options();
$mb_countries = function_exists( 'WC' ) ? WC()->countries->get_allowed_countries() : array( 'GB' => 'United Kingdom' );

/**
 * One row, in WooCommerce's shape.
 *
 * @param string $key      Field key: the id, the name, and `<key>_field` on the wrapper.
 * @param string $label    Visible label.
 * @param string $width    'wide', 'first' or 'last'.
 * @param string $control  Control markup, already escaped by its builder.
 * @param bool   $required Adds the marker, the validate class and the attribute.
 * @param string $note     Optional hint under the control.
 */
$mb_row = static function ( string $key, string $label, string $width, string $control, bool $required = false, string $note = '' ): void {
	printf(
		'<p class="form-row form-row-%1$s%2$s" id="%3$s_field">%4$s<span class="woocommerce-input-wrapper">%5$s</span>%6$s</p>',
		esc_attr( $width ),
		$required ? ' validate-required' : '',
		esc_attr( $key ),
		sprintf(
			'<label for="%1$s"%2$s>%3$s%4$s</label>',
			esc_attr( $key ),
			$required ? ' class="required_field"' : '',
			esc_html( $label ),
			$required ? '&nbsp;<span class="required" aria-hidden="true">*</span>' : ''
		),
		$control, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the builders below.
		'' !== $note ? '<span class="mb-sof-details__note">' . esc_html( $note ) . '</span>' : ''
	);
};

/**
 * @param array<string,string> $attrs Extra attributes, e.g. pattern and title.
 */
$mb_input = static function ( string $key, bool $required = false, string $placeholder = '', string $type = 'text', array $attrs = array() ): string {
	$extra = '';

	foreach ( $attrs as $mb_attr => $mb_value ) {
		$extra .= sprintf( ' %s="%s"', esc_attr( $mb_attr ), esc_attr( $mb_value ) );
	}

	return sprintf(
		'<input type="%1$s" class="input-text" name="%2$s" id="%2$s" value=""%3$s%4$s%5$s>',
		esc_attr( $type ),
		esc_attr( $key ),
		$required ? ' required aria-required="true"' : '',
		'' !== $placeholder ? ' placeholder="' . esc_attr( $placeholder ) . '"' : '',
		$extra
	);
};

/**
 * @param array<string,string> $options value => label
 */
$mb_select = static function ( string $key, array $options, bool $required = false, string $placeholder = '', string $class = '' ): string {
	$out = sprintf(
		'<select name="%1$s" id="%1$s" class="select %2$s"%3$s>',
		esc_attr( $key ),
		esc_attr( $class ),
		$required ? ' required aria-required="true"' : ''
	);

	if ( '' !== $placeholder ) {
		$out .= '<option value="">' . esc_html( $placeholder ) . '</option>';
	}

	foreach ( $options as $mb_value => $mb_text ) {
		$out .= sprintf(
			'<option value="%s"%s>%s</option>',
			esc_attr( $mb_value ),
			'GB' === $mb_value && 'billing_country' === $key ? ' selected' : '',
			esc_html( $mb_text )
		);
	}

	return $out . '</select>';
};
?>
<div class="mb-sof-details">

	<h2 class="mb-account-panel__title"><?php esc_html_e( 'Delivery details', 'granola' ); ?></h2>
	<p class="mb-account-panel__intro">
		<?php
		printf(
			/* translators: %1$s: number of product lines, %2$s: number of units. */
			esc_html__( '%1$s product lines, %2$s units. Tell us who the samples are for and where they go.', 'granola' ),
			'<strong>' . esc_html( number_format_i18n( count( $lines ) ) ) . '</strong>',
			'<strong>' . esc_html( number_format_i18n( $units ) ) . '</strong>'
		);
		?>

		<?php
		/*
		 * Sales order in large quantities, and a count is a number to trust
		 * rather than a list to check. The breakdown is rendered here rather
		 * than fetched, so it is in the page they are already reading and
		 * works with the dialog closed, with JavaScript off, and on paper.
		 */
		$mb_breakdown = mb_sof_basket_breakdown( $lines );
		?>
		<button type="button" class="mb-account-link mb-sof-basket__open" data-mb-basket-open>
			<?php esc_html_e( 'View full basket', 'granola' ); ?>
		</button>
	</p>

	<?php
	// A native <dialog>: Escape, the backdrop and focus handling come with it,
	// and it degrades to a plain block if the browser is old enough to lack it.
	?>
	<dialog class="mb-sof-basket" data-mb-basket aria-labelledby="mb-sof-basket-title">
		<div class="mb-sof-basket__head">
			<h3 id="mb-sof-basket-title" class="mb-sof-basket__title"><?php esc_html_e( 'Your sample selection', 'granola' ); ?></h3>
			<button type="button" class="mb-sof-basket__close" data-mb-basket-close aria-label="<?php esc_attr_e( 'Close', 'granola' ); ?>">&times;</button>
		</div>

		<table class="mb-sof-basket__table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Product', 'granola' ); ?></th>
					<th scope="col"><?php esc_html_e( 'SKU', 'granola' ); ?></th>
					<th scope="col" class="mb-sof-basket__qty"><?php esc_html_e( 'Qty', 'granola' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				/*
				 * ⚠️ $mb_basket_line, NOT $mb_row. This template builds its
				 * form rows with a CLOSURE called $mb_row, defined near the
				 * top, and a foreach here that binds $mb_row replaces it with
				 * an array. The next form row then fatals with "Array callback
				 * must have exactly two elements" and the page stops rendering
				 * part way down, taking the submit button with it.
				 */
				$mb_last_category = null;

				foreach ( $mb_breakdown['rows'] as $mb_basket_line ) :
					// A heading row each time the category changes, so a long
					// basket is scannable by range rather than one flat list.
					if ( '' !== $mb_basket_line['category'] && $mb_basket_line['category'] !== $mb_last_category ) :
						$mb_last_category = $mb_basket_line['category'];
						?>
						<tr class="mb-sof-basket__group">
							<th scope="colgroup" colspan="3"><?php echo esc_html( $mb_basket_line['category'] ); ?></th>
						</tr>
						<?php
					endif;
					?>
					<tr>
						<td><?php echo esc_html( $mb_basket_line['name'] ); ?></td>
						<td class="mb-sof-basket__sku"><?php echo esc_html( $mb_basket_line['sku'] ); ?></td>
						<td class="mb-sof-basket__qty"><?php echo esc_html( number_format_i18n( $mb_basket_line['qty'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
			<tfoot>
				<tr>
					<th scope="row" colspan="2">
						<?php
						printf(
							/* translators: %s: number of product lines. */
							esc_html__( 'Total across %s lines', 'granola' ),
							esc_html( number_format_i18n( $mb_breakdown['lines'] ) )
						);
						?>
					</th>
					<td class="mb-sof-basket__qty"><strong><?php echo esc_html( number_format_i18n( $mb_breakdown['units'] ) ); ?></strong></td>
				</tr>
			</tfoot>
		</table>

		<div class="mb-sof-basket__actions">
			<a class="mb-account-btn mb-account-btn--ghost" href="<?php echo esc_url( mb_sof_form_url() ); ?>">
				<?php esc_html_e( 'Change the selection', 'granola' ); ?>
			</a>
			<button type="button" class="mb-account-btn" data-mb-basket-close>
				<?php esc_html_e( 'Looks right', 'granola' ); ?>
			</button>
		</div>
	</dialog>

	<form id="mb-sof-details-form" class="mb-sof-details__form" method="post" action="<?php echo esc_url( mb_sof_form_url() ); ?>">
		<?php wp_nonce_field( Checkout::NONCE, 'mb_sof_nonce' ); ?>
		<input type="hidden" name="mb_sof_action" value="place">
		<?php // One use per rendering, so a repeat post is refused rather than placed twice: see SampleOrderCheckout::claim_submission(). ?>
		<input type="hidden" name="mb_sof_token" value="<?php echo esc_attr( wp_generate_uuid4() ); ?>">

		<?php foreach ( $lines as $mb_id => $mb_qty ) : ?>
			<input type="hidden" name="qty[<?php echo esc_attr( $mb_id ); ?>]" value="<?php echo esc_attr( $mb_qty ); ?>">
		<?php endforeach; ?>

		<div class="mb-sof-details__section">
			<div class="mb-sof-details__section-header">
				<h3><?php esc_html_e( 'Customer', 'granola' ); ?></h3>
				<p><?php esc_html_e( 'Who the samples are for.', 'granola' ); ?></p>
			</div>

			<div class="mb-sof-details__fields">
				<?php
				$mb_row( 'customer_first_name', __( 'First name', 'granola' ), 'first', $mb_input( 'customer_first_name', true ), true );
				$mb_row( 'customer_last_name', __( 'Last name', 'granola' ), 'last', $mb_input( 'customer_last_name', true ), true );

				/*
				 * Asked BEFORE the email box, and answered "No" by default.
				 *
				 * The default is the point. Entering your own address here
				 * overwrites your own HubSpot contact with the customer's
				 * name, because feed #8165 matches the contact on it. Making
				 * the box appear only on request breaks that habit without
				 * refusing anybody anything.
				 *
				 * Answer "No" and the order is given a synthetic address of
				 * its own, so the contact and the lead are still created.
				 */
				$mb_row(
					Checkout::KNOW_EMAIL_FIELD,
					__( 'Do you know the customer’s email address?', 'granola' ),
					'wide',
					$mb_select(
						Checkout::KNOW_EMAIL_FIELD,
						array(
							'No'  => __( 'No', 'granola' ),
							'Yes' => __( 'Yes', 'granola' ),
						),
						true
					),
					true,
					__( 'Answer No and we will still create their record. Never use your own address.', 'granola' )
				);

				// The customer's own address, not the rep's. This is the key
				// HubSpot matches the contact on, so without it the order is
				// filed against whoever happened to be logged in.
				$mb_row(
					'customer_email',
					__( 'Email address', 'granola' ),
					'first',
					$mb_input(
						'customer_email',
						true,
						'',
						'email',
						array(
							// Same rules the server applies, so a rejection
							// happens here rather than after the basket is gone.
							'pattern' => Checkout::email_pattern(),
							'title'   => __( 'Enter the customer’s own email address. A Millboard address is not accepted.', 'granola' ),
						)
					),
					true,
					__( 'The customer’s own address. This is what creates their record.', 'granola' )
				);

				$mb_row( 'billing_company', __( 'Company name', 'granola' ), 'last', $mb_input( 'billing_company' ) );

				// type="tel" validates nothing in any browser, it only changes
				// the on-screen keyboard, so the pattern is doing all the work.
				$mb_row(
					'billing_phone',
					__( 'Phone number', 'granola' ),
					'wide',
					$mb_input(
						'billing_phone',
						true,
						'',
						'tel',
						array(
							'pattern'   => Checkout::phone_pattern(),
							'title'     => __( 'Enter a real contact number. Digits, spaces and + ( ) - only.', 'granola' ),
							'inputmode' => 'tel',
						)
					),
					true,
					__( 'The customer’s own number, so a follow-up can reach them.', 'granola' )
				);

				$mb_row(
					'follow_up',
					__( 'Does this customer require a follow-up from Millboard?', 'granola' ),
					$mb_staff ? 'first' : 'wide',
					$mb_select(
						'follow_up',
						array(
							'Yes' => __( 'Yes', 'granola' ),
							'No'  => __( 'No', 'granola' ),
						),
						true,
						__( 'Please select', 'granola' )
					),
					true
				);

				/*
				 * Show the email box only on "Yes", and carry `required` with
				 * it: a hidden required control blocks submission in every
				 * browser and cannot be focused to say why.
				 *
				 * ⚠️ FAILS SAFE. With no JavaScript the box stays visible and
				 * required, which is exactly how the form behaved before this
				 * change. The server decides either way -- missing_required()
				 * ignores the box unless the answer is Yes.
				 */
				wp_print_inline_script_tag(
					'(function () {
	var ask = document.getElementById(' . wp_json_encode( Checkout::KNOW_EMAIL_FIELD ) . ');
	var row = document.getElementById("customer_email_field");
	var box = document.getElementById("customer_email");

	if (!ask || !row || !box) {
		return;
	}

	function sync() {
		var knows = "Yes" === ask.value;

		row.style.display = knows ? "" : "none";
		box.required = knows;
		box.setAttribute("aria-required", knows ? "true" : "false");

		if (!knows) {
			box.value = "";
			box.setCustomValidity("");
		}
	}

	ask.addEventListener("change", sync);
	sync();
}());'
				);

				if ( $mb_staff ) {
					$mb_row(
						'on_behalf_of',
						__( 'Order on behalf of', 'granola' ),
						'last',
						$mb_select( 'on_behalf_of', array_combine( $mb_staff, $mb_staff ), false, __( 'Myself', 'granola' ) )
					);
				}
				?>

				<?php
				/*
				 * The consumer consent question, on locales whose checkout
				 * asks it. France does: its law needs a positive, informed
				 * opt-in recorded with a date before Millboard may telephone
				 * a consumer, and a soft opt-in from a sample request no
				 * longer counts.
				 *
				 * Rendered through woocommerce_form_field() with the field
				 * definition read off the real checkout, so ConsentFields'
				 * own renderer draws it: the same legend, the same hint, the
				 * same options and the same 12-month withdrawal terms. There
				 * is no second copy of the wording to drift.
				 *
				 * The rep is RECORDING a consent the customer gave on the
				 * call, not giving it for them, so the instruction above it
				 * is the gate: ask in these words or answer no.
				 */
				$mb_audience_field = Checkout::checkout_field( ConsentFields::AUDIENCE_FIELD );
				$mb_consent_field  = Checkout::checkout_field( ConsentFields::CONSENT_FIELD );
				?>
				<?php if ( $mb_consent_field ) : ?>
					<div class="mb-sof-details__consent">
						<p class="mb-sof-details__consent-instruction">
							<strong><?php esc_html_e( 'Read the wording below to the customer before you answer.', 'granola' ); ?></strong><br>
							<?php esc_html_e( 'Only record “yes” if you have read it to them on this call and they agreed. If you did not ask, or they declined, record “no”. Their answer, today’s date and the exact wording version are stored against this order as the proof of consent.', 'granola' ); ?>
						</p>
						<?php
						/*
						 * ADD to the class array, never replace it. ConsentFields
						 * puts `mb-consent--consumer` and `mb-consent--business` on
						 * these rows and the audience script keys off exactly those,
						 * so overwriting the array leaves both questions on screen
						 * at once -- which is worse here than at checkout, because
						 * the rep is being told to read one of them aloud.
						 */
						$mb_widen = static function ( array $field ): array {
							$field['class'] = array_merge(
								(array) ( $field['class'] ?? array() ),
								array( 'form-row-wide' )
							);

							return $field;
						};

						if ( $mb_audience_field ) {
							$mb_audience_field['required'] = true;
							woocommerce_form_field( ConsentFields::AUDIENCE_FIELD, $mb_widen( $mb_audience_field ), '' );
						}

						woocommerce_form_field( ConsentFields::CONSENT_FIELD, $mb_widen( $mb_consent_field ), '' );
						?>
					</div>
				<?php endif; ?>

				<?php
				// Marketing opt-OUT, not opt-in: ticking it means do not market.
				// The wording is Legal's and is read live from the shop
				// checkout, so the two cannot drift into saying different
				// things about the same consent. The name is the checkout's
				// misnomer, kept because it is the key HubSpot is mapped to.
				$mb_consent = Checkout::checkout_label( Checkout::MARKETING_OPT_OUT );
				?>
				<?php if ( '' !== $mb_consent ) : ?>
					<?php
					/*
					 * On a locale with the consumer question, this row is the
					 * BUSINESS branch of the same decision, so it carries the
					 * classes the audience script hides it by. Without them a
					 * consumer sees the legitimate-interest notice as well as the
					 * opt-in, and the rep has two sets of wording to read from.
					 *
					 * Added here rather than by rendering this row through
					 * woocommerce_form_field(), because that would change the
					 * markup on en-gb too, where there is no branch to make.
					 */
					$mb_business_class = $mb_consent_field
						? 'form-row form-row-wide mb-consent mb-consent--business'
						: 'form-row form-row-wide';
					?>
					<p class="<?php echo esc_attr( $mb_business_class ); ?>" id="<?php echo esc_attr( Checkout::MARKETING_OPT_OUT ); ?>_field">
						<span class="woocommerce-input-wrapper">
							<label class="checkbox">
								<input type="checkbox" class="input-checkbox" name="<?php echo esc_attr( Checkout::MARKETING_OPT_OUT ); ?>" id="<?php echo esc_attr( Checkout::MARKETING_OPT_OUT ); ?>" value="1">
								<?php echo wp_kses_post( $mb_consent ); ?>
							</label>
						</span>
					</p>
				<?php endif; ?>
			</div>
		</div>

		<div class="mb-sof-details__section">
			<div class="mb-sof-details__section-header">
				<h3><?php esc_html_e( 'The project', 'granola' ); ?></h3>
				<p><?php esc_html_e( 'What the samples are being considered for.', 'granola' ); ?></p>
			</div>

			<div class="mb-sof-details__fields">
				<?php
				/*
				 * Only where THIS site's checkout has it. en-us has no
				 * website_persona field, so this rendered as an empty
				 * required select that could never be satisfied and no US
				 * sample order could be placed at all. Same rule the
				 * marketing and consent rows already follow: render what the
				 * checkout renders, read live.
				 */
				if ( $mb_persona ) {
					$mb_row( 'website_persona', __( 'This project is to be installed at', 'granola' ), 'wide', $mb_select( 'website_persona', $mb_persona, true ), true );
				}
				$mb_row( 'project-size', __( 'Project size', 'granola' ), 'first', $mb_select( 'project-size', $mb_size ) );
				$mb_row( 'project-start-time', __( 'When will they start the project?', 'granola' ), 'last', $mb_select( 'project-start-time', $mb_start ) );
				?>
			</div>
		</div>

		<div class="mb-sof-details__section">
			<div class="mb-sof-details__section-header">
				<h3><?php esc_html_e( 'Delivery address', 'granola' ); ?></h3>
				<p><?php esc_html_e( 'Where the samples are sent.', 'granola' ); ?></p>
			</div>

			<div class="mb-sof-details__fields">
				<?php
				$mb_row( 'billing_country', __( 'Country/Region', 'granola' ), 'wide', $mb_select( 'billing_country', $mb_countries, false, '', 'country_to_state country_select' ) );
				$mb_row( 'billing_address_1', __( 'Street address', 'granola' ), 'wide', $mb_input( 'billing_address_1', true, __( 'Start typing the customer address…', 'granola' ) ), true );
				$mb_row( 'billing_address_2', __( 'Apartment, suite, unit, etc.', 'granola' ), 'wide', $mb_input( 'billing_address_2' ) );
				$mb_row( 'billing_city', __( 'Town/City', 'granola' ), 'wide', $mb_input( 'billing_city' ) );
				$mb_row( 'billing_state', __( 'County', 'granola' ), 'wide', $mb_input( 'billing_state' ) );
				$mb_row( 'billing_postcode', __( 'Postcode', 'granola' ), 'wide', $mb_input( 'billing_postcode', true ), true );
				?>
			</div>
		</div>

		<div class="mb-sof-details__section">
			<div class="mb-sof-details__section-header">
				<h3><?php esc_html_e( 'Internal', 'granola' ); ?></h3>
				<p><?php esc_html_e( 'Sales use only. This is not seen by logistics.', 'granola' ); ?></p>
			</div>

			<div class="mb-sof-details__fields">
				<p class="form-row form-row-wide" id="sales_comments_field">
					<label for="sales_comments"><?php esc_html_e( 'Comments', 'granola' ); ?></label>
					<span class="woocommerce-input-wrapper">
						<textarea name="sales_comments" id="sales_comments" class="input-text" rows="4"></textarea>
					</span>
				</p>
			</div>
		</div>

		<div class="mb-sof-details__actions">
			<button type="submit" class="mb-account-btn" data-busy-label="<?php esc_attr_e( 'Placing order…', 'granola' ); ?>"><?php esc_html_e( 'Place sample order', 'granola' ); ?></button>
			<a class="mb-account-btn mb-account-btn--ghost" href="<?php echo esc_url( mb_sof_form_url() ); ?>"><?php esc_html_e( 'Back to the catalogue', 'granola' ); ?></a>
			<?php
			// The same control again beside the submit button. This is the
			// last moment before a large order is placed, and it is the point
			// at which someone actually wants to check it.
			?>
			<button type="button" class="mb-account-link mb-sof-basket__open" data-mb-basket-open>
				<?php esc_html_e( 'View full basket', 'granola' ); ?>
			</button>

			<span class="mb-sof-details__count">
				<?php
				printf(
					/* translators: %1$s: number of product lines, %2$s: number of units. */
					esc_html__( '%1$s lines, %2$s units', 'granola' ),
					esc_html( number_format_i18n( count( $lines ) ) ),
					esc_html( number_format_i18n( $units ) )
				);
				?>
			</span>
		</div>
	</form>
</div>
