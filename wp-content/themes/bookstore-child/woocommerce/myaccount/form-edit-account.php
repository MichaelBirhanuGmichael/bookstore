<?php
/**
 * Profile: details, delivery address and password on one page.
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
$pw_open = ! empty( $_POST['password_1'] ) || ! empty( $_POST['password_current'] ); // phpcs:ignore WordPress.Security.NonceVerification

do_action( 'woocommerce_before_edit_account_form' );
?>
<form class="woocommerce-EditAccountForm edit-account bs-profile" action="" method="post" <?php do_action( 'woocommerce_edit_account_form_tag' ); ?> >
	<?php do_action( 'woocommerce_edit_account_form_start' ); ?>

	<section class="bs-pf-card">
		<h2><?php esc_html_e( 'Your details', 'bookstore' ); ?></h2>
		<div class="bs-pf-grid">
			<p class="form-row">
				<label for="account_first_name"><?php esc_html_e( 'First name', 'bookstore' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span></label>
				<input type="text" class="input-text" name="account_first_name" id="account_first_name" autocomplete="given-name" value="<?php echo esc_attr( $user->first_name ); ?>" aria-required="true" />
			</p>
			<p class="form-row">
				<label for="account_last_name"><?php esc_html_e( 'Last name', 'bookstore' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span></label>
				<input type="text" class="input-text" name="account_last_name" id="account_last_name" autocomplete="family-name" value="<?php echo esc_attr( $user->last_name ); ?>" aria-required="true" />
			</p>
			<p class="form-row">
				<label for="account_email"><?php esc_html_e( 'Email address', 'bookstore' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span></label>
				<input type="email" class="input-text" name="account_email" id="account_email" autocomplete="email" value="<?php echo esc_attr( $user->user_email ); ?>" aria-required="true" />
			</p>
			<p class="form-row">
				<label for="bs_phone"><?php esc_html_e( 'Phone number', 'bookstore' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span></label>
				<input type="tel" class="input-text" name="bs_phone" id="bs_phone" autocomplete="tel" inputmode="tel" placeholder="0911 234 567" value="<?php echo esc_attr( $phone ); ?>" aria-required="true" />
			</p>
		</div>
		<input type="hidden" name="account_display_name" value="<?php echo esc_attr( $user->display_name ); ?>" />
	</section>

	<section class="bs-pf-card">
		<h2><?php esc_html_e( 'Delivery address', 'bookstore' ); ?></h2>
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
			<p class="form-row bs-pf-wide">
				<label for="bs_note"><?php esc_html_e( 'Note for the courier (optional)', 'bookstore' ); ?></label>
				<input type="text" class="input-text" name="bs_note" id="bs_note" value="<?php echo esc_attr( $note ); ?>" />
			</p>
		</div>
	</section>

	<section class="bs-pf-card">
		<details class="bs-pf-pw" <?php echo $pw_open ? 'open' : ''; ?>>
			<summary><span><?php esc_html_e( 'Change password', 'bookstore' ); ?></span><span class="bs-pf-sub"><?php esc_html_e( 'Leave blank to keep your current one', 'bookstore' ); ?></span></summary>
			<div class="bs-pf-grid bs-pf-grid-3">
				<p class="form-row">
					<label for="password_current"><?php esc_html_e( 'Current password', 'bookstore' ); ?></label>
					<input type="password" class="input-text" name="password_current" id="password_current" autocomplete="current-password" />
				</p>
				<p class="form-row">
					<label for="password_1"><?php esc_html_e( 'New password', 'bookstore' ); ?></label>
					<input type="password" class="input-text" name="password_1" id="password_1" autocomplete="new-password" />
				</p>
				<p class="form-row">
					<label for="password_2"><?php esc_html_e( 'Confirm new password', 'bookstore' ); ?></label>
					<input type="password" class="input-text" name="password_2" id="password_2" autocomplete="new-password" />
				</p>
			</div>
		</details>
	</section>

	<?php do_action( 'woocommerce_edit_account_form' ); ?>

	<p class="bs-pf-save">
		<?php wp_nonce_field( 'save_account_details', 'save-account-details-nonce' ); ?>
		<button type="submit" class="woocommerce-Button button" name="save_account_details" value="<?php esc_attr_e( 'Save changes', 'bookstore' ); ?>"><?php esc_html_e( 'Save changes', 'bookstore' ); ?></button>
		<input type="hidden" name="action" value="save_account_details" />
	</p>

	<?php do_action( 'woocommerce_edit_account_form_end' ); ?>
</form>
<?php do_action( 'woocommerce_after_edit_account_form' ); ?>
