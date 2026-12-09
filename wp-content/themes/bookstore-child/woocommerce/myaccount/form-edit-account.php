<?php
/**
 * One section at a time: "Delivery details" (default) or "Name and password" (?section=account).
 *
 * @package bookstore-child
 * @version 11.0.0
 */
defined( 'ABSPATH' ) || exit;

$uid     = $user->ID;
$regions = WC()->countries->get_states( 'ET' );
$val     = function ( $post_key, $meta_key ) use ( $uid ) {
	// phpcs:ignore WordPress.Security.NonceVerification
	return isset( $_POST[ $post_key ] ) ? wp_unslash( $_POST[ $post_key ] ) : get_user_meta( $uid, $meta_key, true );
};
$phone  = $val( 'bs_phone', 'billing_phone' );
$region = $val( 'bs_region', 'shipping_state' );
$city   = $val( 'bs_city', 'shipping_city' );
$street = $val( 'bs_street', 'shipping_address_1' );
$note   = $val( 'bs_note', 'bs_delivery_note' );
$section = bookstore_account_section();

do_action( 'woocommerce_before_edit_account_form' );
?>
<form class="woocommerce-EditAccountForm edit-account bs-profile" action="" method="post" <?php do_action( 'woocommerce_edit_account_form_tag' ); ?> >
	<?php do_action( 'woocommerce_edit_account_form_start' ); ?>
	<input type="hidden" name="bs_section" value="<?php echo esc_attr( $section ); ?>" />
	<input type="hidden" name="account_display_name" value="<?php echo esc_attr( $user->display_name ); ?>" />

<?php if ( 'delivery' === $section ) : ?>
	<?php // WooCommerce saves these on every submit, so send them back unchanged. ?>
	<input type="hidden" name="account_first_name" value="<?php echo esc_attr( $user->first_name ); ?>" />
	<input type="hidden" name="account_last_name" value="<?php echo esc_attr( $user->last_name ); ?>" />
	<input type="hidden" name="account_email" value="<?php echo esc_attr( $user->user_email ); ?>" />

	<section class="bs-pf-card">
		<p class="bs-pf-intro"><?php esc_html_e( 'Where we send your books. We fill this in for you at checkout.', 'bookstore' ); ?></p>
		<div class="bs-pf-grid">
			<p class="form-row">
				<label for="bs_region"><?php esc_html_e( 'Region', 'bookstore' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span></label>
				<select name="bs_region" id="bs_region" aria-required="true">
					<option value=""><?php esc_html_e( 'Choose a region', 'bookstore' ); ?></option>
					<?php foreach ( $regions as $code => $label ) : ?>
						<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $region, $code ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<p class="form-row">
				<label for="bs_city"><?php esc_html_e( 'City or town', 'bookstore' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span></label>
				<input type="text" class="input-text" name="bs_city" id="bs_city" autocomplete="address-level2" value="<?php echo esc_attr( $city ); ?>" aria-required="true" />
			</p>
			<p class="form-row bs-pf-wide">
				<label for="bs_street"><?php esc_html_e( 'Area, street or landmark', 'bookstore' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span></label>
				<input type="text" class="input-text" name="bs_street" id="bs_street" autocomplete="street-address" placeholder="<?php esc_attr_e( 'For example: Bole, near Edna Mall, house 123', 'bookstore' ); ?>" value="<?php echo esc_attr( $street ); ?>" aria-required="true" />
			</p>
			<p class="form-row">
				<label for="bs_phone"><?php esc_html_e( 'Phone number', 'bookstore' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span></label>
				<input type="tel" class="input-text" name="bs_phone" id="bs_phone" autocomplete="tel" inputmode="tel" placeholder="0911 234 567" value="<?php echo esc_attr( $phone ); ?>" aria-required="true" />
			</p>
			<p class="form-row">
				<label for="bs_note"><?php esc_html_e( 'Note for the courier (optional)', 'bookstore' ); ?></label>
				<input type="text" class="input-text" name="bs_note" id="bs_note" placeholder="<?php esc_attr_e( 'For example: call me when you are at the gate', 'bookstore' ); ?>" value="<?php echo esc_attr( $note ); ?>" />
			</p>
		</div>
	</section>

<?php else : ?>
	<section class="bs-pf-card">
		<h2><?php esc_html_e( 'Name and email', 'bookstore' ); ?></h2>
		<div class="bs-pf-grid">
			<p class="form-row">
				<label for="account_first_name"><?php esc_html_e( 'First name', 'bookstore' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span></label>
				<input type="text" class="input-text" name="account_first_name" id="account_first_name" autocomplete="given-name" value="<?php echo esc_attr( $user->first_name ); ?>" aria-required="true" />
			</p>
			<p class="form-row">
				<label for="account_last_name"><?php esc_html_e( 'Last name', 'bookstore' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span></label>
				<input type="text" class="input-text" name="account_last_name" id="account_last_name" autocomplete="family-name" value="<?php echo esc_attr( $user->last_name ); ?>" aria-required="true" />
			</p>
			<p class="form-row bs-pf-wide">
				<label for="account_email"><?php esc_html_e( 'Email address', 'bookstore' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span></label>
				<input type="email" class="input-text" name="account_email" id="account_email" autocomplete="email" value="<?php echo esc_attr( $user->user_email ); ?>" aria-required="true" />
			</p>
		</div>
		<p class="bs-pf-hint"><?php esc_html_e( 'You sign in with this email, and order updates go to it.', 'bookstore' ); ?></p>
	</section>

	<section class="bs-pf-card">
		<h2><?php esc_html_e( 'Change password', 'bookstore' ); ?></h2>
		<p class="bs-pf-intro"><?php esc_html_e( 'Leave these empty to keep your current password.', 'bookstore' ); ?></p>
		<div class="bs-pf-grid">
			<p class="form-row bs-pf-wide">
				<label for="password_current"><?php esc_html_e( 'Current password', 'bookstore' ); ?></label>
				<input type="password" class="input-text" name="password_current" id="password_current" autocomplete="current-password" />
			</p>
			<p class="form-row">
				<label for="password_1"><?php esc_html_e( 'New password', 'bookstore' ); ?></label>
				<input type="password" class="input-text" name="password_1" id="password_1" autocomplete="new-password" />
			</p>
			<p class="form-row">
				<label for="password_2"><?php esc_html_e( 'Type the new password again', 'bookstore' ); ?></label>
				<input type="password" class="input-text" name="password_2" id="password_2" autocomplete="new-password" />
			</p>
		</div>
	</section>
<?php endif; ?>

	<?php do_action( 'woocommerce_edit_account_form' ); ?>

	<p class="bs-pf-save">
		<?php wp_nonce_field( 'save_account_details', 'save-account-details-nonce' ); ?>
		<button type="submit" class="woocommerce-Button button" name="save_account_details" value="<?php esc_attr_e( 'Save changes', 'bookstore' ); ?>"><?php esc_html_e( 'Save changes', 'bookstore' ); ?></button>
		<input type="hidden" name="action" value="save_account_details" />
	</p>

	<?php do_action( 'woocommerce_edit_account_form_end' ); ?>
</form>
<?php do_action( 'woocommerce_after_edit_account_form' ); ?>
