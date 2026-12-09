<?php
/**
 * Cart page: honest delivery price, clear wording, whole book covers and the other books underneath.
 */
defined( 'ABSPATH' ) || exit;

function bookstore_delivery_region() {
	return WC()->customer ? WC()->customer->get_shipping_state() : '';
}

// Until we know the region, the cart does not guess a delivery price.
add_filter( 'woocommerce_cart_ready_to_calc_shipping', function ( $ready ) {
	return is_cart() && ! bookstore_delivery_region() ? false : $ready;
}, 20 );

// "Delivery  Br 100" instead of "Shipment  Addis Ababa delivery: Br 100" (cart and checkout).
add_filter( 'woocommerce_shipping_package_name', function () { return __( 'Delivery', 'bookstore' ); } );
add_filter( 'woocommerce_cart_shipping_method_full_label', function ( $label, $method ) {
	return $method->cost > 0 ? wc_price( $method->cost ) : esc_html__( 'Free', 'bookstore' );
}, 10, 2 );

add_filter( 'gettext', function ( $text, $original, $domain ) {
	if ( 'woocommerce' !== $domain ) { return $text; }
	if ( 'Cart totals' === $original ) { return __( 'Summary', 'bookstore' ); }
	if ( 'Proceed to checkout' === $original ) { return __( 'Checkout', 'bookstore' ); }
	return $text;
}, 10, 3 );

function bookstore_address_url() {
	return wc_get_endpoint_url( 'edit-account', '', wc_get_page_permalink( 'myaccount' ) );
}

// Region known: say where it is going.
add_action( 'woocommerce_cart_totals_after_shipping', function () {
	$states = WC()->countries->get_states( 'ET' );
	$place  = implode( ', ', array_unique( array_filter( array( bookstore_am( WC()->customer->get_shipping_city() ), $states[ bookstore_delivery_region() ] ?? '' ) ) ) );
	if ( ! $place ) { return; }
	echo '<tr class="bs-deliver-to"><th>' . esc_html__( 'Deliver to', 'bookstore' ) . '</th><td>' . esc_html( $place ) . ' <a href="' . esc_url( bookstore_address_url() ) . '">' . esc_html__( 'Change', 'bookstore' ) . '</a></td></tr>';
} );

// Region unknown: show the price range and ask for the address.
add_action( 'woocommerce_cart_totals_before_order_total', function () {
	if ( ! WC()->cart->needs_shipping() || bookstore_delivery_region() ) { return; }
	$fees = array();
	foreach ( bookstore_delivery_methods() as $method ) {
		if ( $method ) { $fees[] = (float) $method->get_option( 'cost' ); }
	}
	$range = $fees ? 'Br ' . implode( ' ' . __( 'to', 'bookstore' ) . ' ', array_unique( array( min( $fees ), max( $fees ) ) ) ) : '';
	echo '<tr class="bs-delivery-ask"><th>' . esc_html__( 'Delivery', 'bookstore' ) . '</th><td>' . esc_html( $range )
		. '<a href="' . esc_url( bookstore_address_url() ) . '">' . esc_html__( 'Add your address to see yours', 'bookstore' ) . '</a></td></tr>';
} );
add_filter( 'gettext', function ( $text, $original, $domain ) {
	if ( 'woocommerce' === $domain && 'Total' === $original && function_exists( 'is_cart' ) && did_action( 'woocommerce_before_cart_totals' ) && is_cart() && ! bookstore_delivery_region() ) {
		return __( 'Total before delivery', 'bookstore' );
	}
	return $text;
}, 20, 3 );

// Whole cover, not the square crop.
add_filter( 'woocommerce_cart_item_thumbnail', function ( $html, $item ) {
	return $item['data']->get_image( 'medium' );
}, 10, 2 );

// Under the cart: the other books, then back to the shop.
add_action( 'woocommerce_after_cart_table', function () {
	$in_cart = array_map( 'intval', wp_list_pluck( WC()->cart->get_cart(), 'product_id' ) );
	$books   = wc_get_products( array( 'status' => 'publish', 'limit' => 3, 'exclude' => $in_cart, 'stock_status' => 'instock' ) );
	if ( $books ) {
		echo '<section class="bs-more"><h2>' . esc_html__( 'More from the author', 'bookstore' ) . '</h2><ul>';
		foreach ( $books as $book ) {
			if ( ! $book->is_purchasable() ) { continue; }
			echo '<li><a class="bs-more-book" href="' . esc_url( $book->get_permalink() ) . '">' . wp_kses_post( $book->get_image( 'medium' ) )
				. '<span><strong>' . esc_html( $book->get_name() ) . '</strong><small>' . wp_kses_post( $book->get_price_html() ) . '</small></span></a>'
				. '<a class="bs-more-add" rel="nofollow" href="' . esc_url( add_query_arg( 'add-to-cart', $book->get_id(), wc_get_cart_url() ) ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: book */ __( 'Add %s to cart', 'bookstore' ), $book->get_name() ) ) . '">' . esc_html__( 'Add', 'bookstore' ) . '</a></li>';
		}
		echo '</ul></section>';
	}
	echo '<p class="bs-continue"><a class="bs-back" href="' . esc_url( home_url( '/#books' ) ) . '"><span aria-hidden="true">&lsaquo;</span> ' . esc_html__( 'Continue shopping', 'bookstore' ) . '</a></p>';
} );

// The address comes from the account page, so no empty "Shipping" calculator row in the cart.
add_filter( 'pre_option_woocommerce_enable_shipping_calc', function () { return 'no'; } );
