<?php
/**
 * Checkout: one "contact" section and one "delivery" section, no billing address.
 * Everything is pre-filled from the customer's Profile (see functions.php).
 *
 * @package bookstore-child
 */
defined( 'ABSPATH' ) || exit;

// --- Fields -----------------------------------------------------------------
add_filter( 'woocommerce_checkout_fields', function ( $f ) {
	// Contact (billing block): name, phone, email only. No billing address at all.
	foreach ( array( 'billing_company', 'billing_address_1', 'billing_address_2', 'billing_city', 'billing_postcode', 'billing_state' ) as $k ) {
		unset( $f['billing'][ $k ] );
	}
	$f['billing']['billing_country']       = array( 'type' => 'hidden', 'default' => 'ET', 'required' => false, 'priority' => 5 );
	$f['billing']['billing_first_name']['class'] = array( 'form-row-first' );
	$f['billing']['billing_last_name']['class']  = array( 'form-row-last' );
	$f['billing']['billing_phone']['label']       = __( 'Phone number', 'bookstore' );
	$f['billing']['billing_phone']['placeholder'] = '0911 234 567';
	$f['billing']['billing_phone']['required']    = true;
	$f['billing']['billing_phone']['class']       = array( 'form-row-first' );
	$f['billing']['billing_phone']['priority']    = 30;
	$f['billing']['billing_email']['class']       = array( 'form-row-last' );
	$f['billing']['billing_email']['priority']    = 40;

	// Delivery (shipping block).
	foreach ( array( 'shipping_company', 'shipping_address_2', 'shipping_postcode', 'shipping_phone' ) as $k ) {
		unset( $f['shipping'][ $k ] );
	}
	$f['shipping']['shipping_country'] = array( 'type' => 'hidden', 'default' => 'ET', 'required' => false, 'priority' => 5 );
	// The recipient is the person in "Your details": no second name block.
	unset( $f['shipping']['shipping_first_name'], $f['shipping']['shipping_last_name'] );
	// Region and city side by side, then the street or landmark.
	$f['shipping']['shipping_state']['priority']     = 10;
	$f['shipping']['shipping_state']['class']        = array( 'form-row-first' );
	$f['shipping']['shipping_city']['priority']      = 20;
	$f['shipping']['shipping_city']['class']         = array( 'form-row-last' );
	$f['shipping']['shipping_address_1']['priority'] = 30;
	$f['shipping']['shipping_address_1']['class']    = array( 'form-row-wide' );

	// Courier note replaces WooCommerce's generic "Order notes".
	$f['order']['order_comments']['label']       = __( 'Note for the courier (optional)', 'bookstore' );
	$f['order']['order_comments']['placeholder'] = __( 'For example: call me when you are at the gate', 'bookstore' );
	$f['order']['order_comments']['type']        = 'text';
	return $f;
}, 20 );

// Ethiopia: wording, and no postcode / second address line.
add_filter( 'woocommerce_get_country_locale', function ( $l ) {
	$l['ET'] = array(
		'state'     => array( 'label' => __( 'Region', 'bookstore' ), 'required' => true ),
		'city'      => array( 'label' => __( 'City or town', 'bookstore' ), 'required' => true ),
		'address_1' => array( 'label' => __( 'Area, street or landmark', 'bookstore' ), 'placeholder' => __( 'For example: Bole, near Edna Mall, house 123', 'bookstore' ), 'required' => true ),
		'address_2' => array( 'hidden' => true, 'required' => false ),
		'postcode'  => array( 'hidden' => true, 'required' => false ),
	);
	return $l;
} );

// The customer always ships to the delivery section; no "ship to a different address" choice.
add_filter( 'woocommerce_ship_to_different_address_checked', '__return_true' );

// Pre-fill the courier note and the country.
add_filter( 'woocommerce_checkout_get_value', function ( $value, $input ) {
	if ( 'billing_country' === $input || 'shipping_country' === $input ) { return 'ET'; }
	if ( 'order_comments' === $input && is_user_logged_in() && null === $value ) {
		return get_user_meta( get_current_user_id(), 'bs_delivery_note', true );
	}
	return $value;
}, 10, 2 );

// --- Validation -------------------------------------------------------------
add_filter( 'woocommerce_checkout_posted_data', function ( $data ) {
	$data['shipping_first_name'] = $data['billing_first_name'] ?? '';
	$data['shipping_last_name']  = $data['billing_last_name'] ?? '';
	if ( ! empty( $data['billing_phone'] ) ) {
		$n = bookstore_normalize_phone( $data['billing_phone'] );
		if ( $n ) { $data['billing_phone'] = $n; }
	}
	return $data;
} );
add_action( 'woocommerce_after_checkout_validation', function ( $data, $errors ) {
	if ( ! empty( $data['billing_phone'] ) && '' === bookstore_normalize_phone( $data['billing_phone'] ) ) {
		$errors->add( 'bs_phone', __( 'Please enter a valid Ethiopian mobile number, for example 0911 234 567 or +251 911 234 567.', 'bookstore' ), array( 'id' => 'billing_phone' ) );
	}
}, 10, 2 );

// Save what the customer typed back to their Profile so the next order is one tap.
add_action( 'woocommerce_checkout_update_user_meta', function ( $user_id, $data ) {
	if ( ! empty( $data['order_comments'] ) ) { update_user_meta( $user_id, 'bs_delivery_note', sanitize_text_field( $data['order_comments'] ) ); }
	if ( ! empty( $data['billing_phone'] ) )   { update_user_meta( $user_id, 'billing_phone', $data['billing_phone'] ); update_user_meta( $user_id, 'shipping_phone', $data['billing_phone'] ); }
}, 10, 2 );

// --- Wording ----------------------------------------------------------------
add_filter( 'gettext', function ( $text, $original, $domain ) {
	if ( 'woocommerce' !== $domain || ! function_exists( 'is_checkout' ) || ! is_checkout() ) { return $text; }
	$map = array(
		'Billing details'        => __( 'Your details', 'bookstore' ),
		'Billing &amp; Shipping' => __( 'Your details', 'bookstore' ),
		'Shipping details'       => __( 'Delivery address', 'bookstore' ),
		'Additional information' => '',
		'Your order'             => __( 'Order summary', 'bookstore' ),
		'Place order'            => __( 'Place order', 'bookstore' ),
	);
	return $map[ $original ] ?? $text;
}, 10, 3 );
