<?php
/**
 * WooCommerce's own screens, trimmed for one author, and the one-click next step for an order.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/* The button that moves an order forward: current status => array( new status, words ). */
function bookstore_next_button( $order ) {
	$map = array(
		'pending'    => array( 'processing', __( 'Confirm order', 'bookstore' ) ),
		'on-hold'    => array( 'processing', __( 'Payment received', 'bookstore' ) ),
		'processing' => array( 'packed', __( 'Mark packed', 'bookstore' ) ),
		'packed'     => array( 'sent', __( 'Mark sent', 'bookstore' ) ),
		'sent'       => array( 'completed', __( 'Mark delivered', 'bookstore' ) ),
	);
	$step = $map[ $order->get_status() ] ?? null;
	if ( ! $step || ! current_user_can( 'edit_shop_orders' ) ) { return ''; }
	$url = wp_nonce_url( admin_url( 'admin-ajax.php?action=woocommerce_mark_order_status&status=' . $step[0] . '&order_id=' . $order->get_id() ), 'woocommerce-mark-order-status' );
	return '<a class="button bs-next" href="' . esc_url( $url ) . '">' . esc_html( $step[1] ) . '</a>';
}

// Same button on the single order screen.
add_action( 'woocommerce_admin_order_data_after_order_details', function ( $order ) {
	$button = bookstore_next_button( $order );
	if ( $button ) { echo '<p class="form-field form-field-wide bs-order-step">' . wp_kses_post( $button ) . '</p>'; }
} );

/* ---------- WooCommerce's full editor ("More options"): without the extras ---------- */
add_action( 'add_meta_boxes_product', function () {
	if ( ! bookstore_simple_admin() ) { return; }
	foreach ( array( 'postcustom', 'slugdiv', 'commentsdiv', 'commentstatusdiv', 'tagsdiv-product_tag', 'product_branddiv' ) as $box ) {
		foreach ( array( 'normal', 'side', 'advanced' ) as $where ) { remove_meta_box( $box, 'product', $where ); }
	}
}, 99 );
add_filter( 'woocommerce_product_data_tabs', function ( $tabs ) {
	if ( bookstore_simple_admin() ) { unset( $tabs['linked_product'], $tabs['attribute'], $tabs['advanced'], $tabs['marketing'] ); }
	return $tabs;
}, 99 );
add_filter( 'woocommerce_allow_marketplace_suggestions', function ( $v ) { return bookstore_simple_admin() ? false : $v; } );

/* ---------- Pages and Categories: click anywhere on a row to edit it ---------- */
add_action( 'admin_footer', function () {
	$screen = get_current_screen();
	if ( ! bookstore_simple_admin() || ! $screen || ! in_array( $screen->id, array( 'edit-page', 'edit-product_cat' ), true ) ) { return; }
	?>
	<script>
	(function () {
		var list = document.getElementById('the-list');
		if (!list) { return; }
		list.addEventListener('click', function (e) {
			if (e.target.closest('a, button, input, select, textarea, label, .check-column, .inline-edit-row')) { return; }
			var link = e.target.closest('tr') && e.target.closest('tr').querySelector('a.row-title');
			if (!link || String(window.getSelection())) { return; }
			if (e.ctrlKey || e.metaKey) { window.open(link.href, '_blank'); } else { window.location.href = link.href; }
		});
	})();
	</script>
	<?php
} );
