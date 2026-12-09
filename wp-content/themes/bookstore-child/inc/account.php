<?php
/**
 * My account without a side menu, and the "email me about new books" choice.
 * The choice is the user meta bs_marketing: the time they ticked the box. No meta means no emails.
 */
defined( 'ABSPATH' ) || exit;

// One page of cards instead of a side menu; inner pages get a back link.
add_action( 'init', function () { remove_action( 'woocommerce_account_navigation', 'woocommerce_account_navigation' ); } );
add_action( 'woocommerce_account_content', function () {
	if ( ! is_wc_endpoint_url() ) { return; }
	echo '<a class="bs-back" href="' . esc_url( wc_get_page_permalink( 'myaccount' ) ) . '"><span aria-hidden="true">&lsaquo;</span> ' . esc_html__( 'My account', 'bookstore' ) . '</a>';
}, 5 );

function bookstore_marketing_label() {
	return __( 'Email me about new books and offers.', 'bookstore' );
}

function bookstore_set_marketing( $user_id, $yes ) {
	if ( ! $yes ) { delete_user_meta( $user_id, 'bs_marketing' ); return; }
	if ( ! get_user_meta( $user_id, 'bs_marketing', true ) ) { update_user_meta( $user_id, 'bs_marketing', time() ); }
}

/* ---------- Signup: unticked unless the customer ticks it ---------- */

add_action( 'woocommerce_register_form', function () {
	$on = ! empty( $_POST['bs_marketing'] ); // phpcs:ignore WordPress.Security.NonceVerification -- keeps the tick after a failed signup
	echo '<p class="form-row bs-optin"><label><input type="checkbox" name="bs_marketing" value="1"' . checked( $on, true, false ) . '> <span>' . esc_html( bookstore_marketing_label() ) . '</span></label></p>';
}, 5 );
add_action( 'woocommerce_created_customer', function ( $user_id ) {
	// phpcs:ignore WordPress.Security.NonceVerification -- WooCommerce has verified its register nonce
	bookstore_set_marketing( $user_id, ! empty( $_POST['bs_marketing'] ) );
} );

/* ---------- My account: change the choice any time ---------- */

add_action( 'admin_post_bs_marketing', function () {
	check_admin_referer( 'bs_marketing' );
	bookstore_set_marketing( get_current_user_id(), ! empty( $_POST['bs_marketing'] ) );
	if ( ! empty( $_POST['ajax'] ) ) { wp_send_json_success(); }
	wp_safe_redirect( wc_get_page_permalink( 'myaccount' ) );
	exit;
} );

/* ---------- For the author: who said yes ---------- */

function bookstore_marketing_emails() {
	return wp_list_pluck( get_users( array( 'meta_key' => 'bs_marketing', 'fields' => array( 'user_email' ) ) ), 'user_email' ); // phpcs:ignore WordPress.DB.SlowDBQuery
}

function bookstore_marketing_card() {
	$emails = bookstore_marketing_emails();
	?>
	<section class="bs-card bs-optins">
		<div>
			<h2><?php esc_html_e( 'Email list', 'bookstore' ); ?></h2>
			<p><?php echo esc_html( $emails ? sprintf( /* translators: %d: people */ _n( '%d person asked for news by email. Paste the address into the Bcc box.', '%d people asked for news by email. Paste the addresses into the Bcc box, so they do not see each other.', count( $emails ), 'bookstore' ), count( $emails ) ) : __( 'Nobody has asked for news by email yet.', 'bookstore' ) ); ?></p>
		</div>
		<?php if ( $emails ) : ?>
			<button type="button" class="bs-copy" data-copy="<?php echo esc_attr( implode( ', ', $emails ) ); ?>" data-done="<?php esc_attr_e( 'Copied', 'bookstore' ); ?>"><?php esc_html_e( 'Copy emails', 'bookstore' ); ?></button>
		<?php endif; ?>
	</section>
	<?php
}
add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( 'toplevel_page_bookstore-customers' === $hook ) { bookstore_pay_assets(); } // same copy button as the payment screens
} );

/* ---------- Ask once, then fill it in everywhere (every field stays editable) ---------- */

/* What we already know about a customer, from whichever place saved it first. */
function bookstore_known_details( $uid ) {
	$get = function ( ...$keys ) use ( $uid ) {
		foreach ( $keys as $key ) {
			$v = trim( (string) get_user_meta( $uid, $key, true ) );
			if ( '' !== $v ) { return $v; }
		}
		return '';
	};
	return array(
		'first'        => $get( 'billing_first_name', 'first_name', 'shipping_first_name' ),
		'last'         => $get( 'billing_last_name', 'last_name', 'shipping_last_name' ),
		'phone'        => $get( 'billing_phone', 'shipping_phone' ),
		'region'       => $get( 'shipping_state', 'billing_state' ),
		'organisation' => $get( 'billing_company' ),
	);
}

/* Fill only what is still empty: nothing the customer saved before is replaced. */
function bookstore_remember_details( $uid, $d ) {
	$map = array(
		'first'        => array( 'first_name', 'billing_first_name', 'shipping_first_name' ),
		'last'         => array( 'last_name', 'billing_last_name', 'shipping_last_name' ),
		'phone'        => array( 'billing_phone', 'shipping_phone' ),
		'region'       => array( 'shipping_state' ),
		'organisation' => array( 'billing_company' ),
	);
	foreach ( $map as $from => $keys ) {
		foreach ( $keys as $key ) {
			if ( ! empty( $d[ $from ] ) && '' === (string) get_user_meta( $uid, $key, true ) ) { update_user_meta( $uid, $key, $d[ $from ] ); }
		}
	}
}

// Sign-up asks for the name.
add_action( 'woocommerce_register_form_start', function () {
	foreach ( array( 'bs_first' => array( __( 'First name', 'bookstore' ), 'given-name' ), 'bs_last' => array( __( 'Last name', 'bookstore' ), 'family-name' ) ) as $key => $f ) {
		$value = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- only redisplayed
		echo '<p class="woocommerce-form-row form-row"><label for="' . esc_attr( $key ) . '">' . esc_html( $f[0] ) . '</label><input type="text" class="input-text" name="' . esc_attr( $key ) . '" id="' . esc_attr( $key ) . '" autocomplete="' . esc_attr( $f[1] ) . '" value="' . esc_attr( $value ) . '" required></p>';
	}
} );
add_filter( 'woocommerce_registration_errors', function ( $errors ) {
	// Only our sign-up form: accounts made elsewhere do not send these fields.
	if ( isset( $_POST['register'] ) && ( '' === trim( (string) ( $_POST['bs_first'] ?? '' ) ) || '' === trim( (string) ( $_POST['bs_last'] ?? '' ) ) ) ) { // phpcs:ignore
		$errors->add( 'bs_name', __( 'Enter your first and last name.', 'bookstore' ) );
	}
	return $errors;
} );
add_action( 'woocommerce_created_customer', function ( $uid ) {
	$first = sanitize_text_field( wp_unslash( $_POST['bs_first'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification -- WooCommerce checks the sign-up nonce
	$last  = sanitize_text_field( wp_unslash( $_POST['bs_last'] ?? '' ) ); // phpcs:ignore
	if ( '' === $first ) { return; }
	bookstore_remember_details( $uid, array( 'first' => $first, 'last' => $last ) );
	wp_update_user( array( 'ID' => $uid, 'display_name' => trim( $first . ' ' . $last ) ) );
} );

// Checkout: fill name and phone from the account when the order fields were never saved.
add_filter( 'woocommerce_checkout_get_value', function ( $value, $input ) {
	$want = array( 'billing_first_name' => 'first', 'billing_last_name' => 'last', 'billing_phone' => 'phone' );
	if ( null !== $value || ! isset( $want[ $input ] ) || ! is_user_logged_in() ) { return $value; }
	return bookstore_known_details( get_current_user_id() )[ $want[ $input ] ] ?: null;
}, 20, 2 );

