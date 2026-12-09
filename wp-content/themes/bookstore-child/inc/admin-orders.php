<?php
/**
 * Orders: status tabs, one search box, one row per order with its next step.
 * A single order still opens in WooCommerce's own screen.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

add_action( 'admin_menu', function () {
	$new   = function_exists( 'wc_orders_count' ) ? (int) wc_orders_count( 'processing' ) : 0;
	$badge = $new ? ' <span class="awaiting-mod">' . number_format_i18n( $new ) . '</span>' : '';
	add_menu_page( __( 'Orders', 'bookstore' ), __( 'Orders', 'bookstore' ) . $badge, 'edit_shop_orders', 'bookstore-orders', 'bookstore_page_orders', 'dashicons-cart', 2 );
}, 20 );

// WooCommerce's own list leads here. Opening, creating and bulk-editing orders are left alone.
add_action( 'load-woocommerce_page_wc-orders', function () {
	if ( ! bookstore_simple_admin() || ! empty( $_GET['action'] ) || ! empty( $_GET['_wpnonce'] ) ) { return; }
	$args = array( 'page' => 'bookstore-orders' );
	foreach ( array( 'status', 's' ) as $key ) {
		if ( ! empty( $_GET[ $key ] ) ) { $args[ $key ] = rawurlencode( sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) ); }
	}
	wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
	exit;
} );

function bookstore_page_orders() {
	if ( ! empty( $_GET['order'] ) ) { bookstore_order_view( (int) $_GET['order'] ); return; }
	if ( ! empty( $_GET['bulk'] ) ) { bookstore_bulk_admin( (int) $_GET['bulk'] ); return; }
	$tabs = array(
		''           => __( 'All', 'bookstore' ),
		'processing' => __( 'New', 'bookstore' ),
		'on-hold'    => __( 'Awaiting payment', 'bookstore' ),
		'packed'     => __( 'Packed', 'bookstore' ),
		'sent'       => __( 'Sent', 'bookstore' ),
		'completed'  => __( 'Delivered', 'bookstore' ),
		'cancelled'  => __( 'Cancelled', 'bookstore' ),
	);
	$status = isset( $_GET['status'] ) ? preg_replace( '/^wc-/', '', sanitize_key( $_GET['status'] ) ) : '';
	if ( ! isset( $tabs[ $status ] ) ) { $status = ''; }
	$q     = isset( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : '';
	$paged = max( 1, isset( $_GET['paged'] ) ? (int) $_GET['paged'] : 1 );

	$all  = array_keys( wc_get_order_statuses() ); // leaves out trashed and half-made orders
	$args = array( 'type' => 'shop_order', 'status' => $status ? $status : $all, 'limit' => 20, 'paged' => $paged, 'paginate' => true, 'orderby' => 'date', 'order' => 'DESC' );
	if ( '' !== $q ) { $args['s'] = bookstore_search_term( $q ); }
	$result = wc_get_orders( $args );
	$base   = admin_url( 'admin.php?page=bookstore-orders' );

	$total_all = 0;
	foreach ( $all as $key ) { $total_all += (int) wc_orders_count( substr( $key, 3 ) ); }
	?>
	<div class="wrap bs-page">
		<?php
		$who = isset( $_GET['who'] ) ? sanitize_text_field( wp_unslash( $_GET['who'] ) ) : '';
		if ( '' !== $who ) {
			bookstore_crumbs( array( array( __( 'Customers', 'bookstore' ), admin_url( 'admin.php?page=bookstore-customers' ) ), array( sprintf( /* translators: %s: customer name */ __( 'Orders from %s', 'bookstore' ), $who ), '' ) ) );
		}
		?>
		<header class="bs-head">
			<div>
				<p class="bs-date"><?php echo esc_html( sprintf( /* translators: %d: orders */ _n( '%d order', '%d orders', $result->total, 'bookstore' ), $result->total ) ); ?></p>
				<h1><?php esc_html_e( 'Orders', 'bookstore' ); ?></h1>
			</div>
			<div class="bs-actions">
				<form class="bs-search" method="get" role="search">
					<input type="hidden" name="page" value="bookstore-orders">
					<?php if ( $status ) : ?><input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>"><?php endif; ?>
					<label class="screen-reader-text" for="bs-q"><?php esc_html_e( 'Search orders', 'bookstore' ); ?></label>
					<input type="search" id="bs-q" name="s" value="<?php echo esc_attr( $q ); ?>" placeholder="<?php esc_attr_e( 'Name, phone or order number', 'bookstore' ); ?>">
					<button class="bs-btn"><?php esc_html_e( 'Search', 'bookstore' ); ?></button>
				</form>
				<a class="bs-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=bookstore-orders&bulk=1' ) ); ?>"><?php esc_html_e( 'Bulk requests', 'bookstore' ); ?><?php if ( $new = bookstore_bulk_new_count() ) { echo ' (' . (int) $new . ')'; } ?></a>
				<a class="bs-btn is-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=wc-orders&action=new' ) ); ?>"><?php esc_html_e( 'Add order', 'bookstore' ); ?></a>
			</div>
		</header>
		<hr class="wp-header-end">

		<nav class="bs-segment bs-tabs" aria-label="<?php esc_attr_e( 'Order status', 'bookstore' ); ?>">
			<?php foreach ( $tabs as $key => $label ) : $n = $key ? (int) wc_orders_count( $key ) : $total_all; ?>
				<a href="<?php echo esc_url( $key ? add_query_arg( 'status', $key, $base ) : $base ); ?>"<?php echo $key === $status ? ' class="is-on" aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?><span><?php echo esc_html( number_format_i18n( $n ) ); ?></span></a>
			<?php endforeach; ?>
		</nav>

		<section class="bs-card bs-orders">
			<?php if ( ! $result->orders ) : ?>
				<div class="bs-blank">
					<strong><?php echo esc_html( '' !== $q ? __( 'No order matches that search', 'bookstore' ) : __( 'Nothing here', 'bookstore' ) ); ?></strong>
					<p><?php echo esc_html( '' !== $q ? __( 'Try a name, a phone number or an order number.', 'bookstore' ) : __( 'Orders with this status will appear here.', 'bookstore' ) ); ?></p>
					<?php if ( '' !== $q || $status ) : ?><a class="bs-btn" href="<?php echo esc_url( $base ); ?>"><?php esc_html_e( 'Show all orders', 'bookstore' ); ?></a><?php endif; ?>
				</div>
			<?php else : ?>
				<div class="bs-order bs-order-head" aria-hidden="true">
					<span><?php esc_html_e( 'Customer', 'bookstore' ); ?></span><span><?php esc_html_e( 'Books', 'bookstore' ); ?></span><span><?php esc_html_e( 'Deliver to', 'bookstore' ); ?></span>
					<span class="num"><?php esc_html_e( 'Total', 'bookstore' ); ?></span><span><?php esc_html_e( 'Status', 'bookstore' ); ?></span><span></span>
				</div>
				<ul>
					<?php foreach ( $result->orders as $o ) :
						$made  = $o->get_date_created();
						$phone = $o->get_billing_phone();
						?>
						<li class="bs-order">
							<div>
								<a class="bs-order-name" href="<?php echo esc_url( $o->get_edit_order_url() ); ?>"><?php echo esc_html( trim( $o->get_formatted_billing_full_name() ) ?: __( 'Customer', 'bookstore' ) ); ?></a>
								<small><?php echo esc_html( '#' . $o->get_order_number() . ( $made ? ' · ' . $made->date_i18n( 'j M, H:i' ) : '' ) ); ?></small>
							</div>
							<div><?php echo esc_html( bookstore_items_text( $o ) ); ?></div>
							<div>
								<span><?php echo esc_html( implode( ', ', array_unique( array_filter( array( $o->get_shipping_address_1(), $o->get_shipping_city(), bookstore_region( $o ) ) ) ) ) ); ?></span>
								<?php if ( $phone ) : ?><small><a href="<?php echo esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $phone ) ); ?>"><?php echo esc_html( $phone ); ?></a></small><?php endif; ?>
							</div>
							<div class="num"><strong><?php echo esc_html( bookstore_money( (float) $o->get_total() ) ); ?></strong><small><?php echo esc_html( $o->get_payment_method_title() ); ?></small></div>
							<div><?php echo wp_kses_post( bookstore_pill( $o ) ); ?></div>
							<div class="bs-order-act"><?php echo wp_kses_post( bookstore_next_button( $o ) ); ?></div>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>

		<?php if ( $result->max_num_pages > 1 ) : ?>
			<nav class="bs-pages" aria-label="<?php esc_attr_e( 'Pages', 'bookstore' ); ?>">
				<?php echo wp_kses_post( paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $paged, 'total' => $result->max_num_pages, 'prev_text' => __( 'Previous', 'bookstore' ), 'next_text' => __( 'Next', 'bookstore' ) ) ) ); ?>
			</nav>
		<?php endif; ?>
	</div>
	<?php
}
