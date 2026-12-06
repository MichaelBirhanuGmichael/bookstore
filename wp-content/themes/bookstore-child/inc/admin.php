<?php
/**
 * The author's admin: a clear dashboard, a short menu, plain-language order statuses, and an order alert hook.
 * To see the full WordPress admin (developer / site owner), add this line to wp-config.php:
 *     define( 'BOOKSTORE_FULL_ADMIN', true );
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function bookstore_simple_admin() { return ! ( defined( 'BOOKSTORE_FULL_ADMIN' ) && BOOKSTORE_FULL_ADMIN ); }

/* ---------- Order statuses: New → Packed → Sent → Delivered (and Cancelled) ---------- */
add_action( 'init', function () {
	foreach ( array( 'wc-packed' => __( 'Packed', 'bookstore' ), 'wc-sent' => __( 'Sent', 'bookstore' ) ) as $key => $label ) {
		register_post_status( $key, array(
			'label' => $label, 'public' => false, 'exclude_from_search' => false, 'show_in_admin_all_list' => true, 'show_in_admin_status_list' => true,
			/* translators: %s: number of orders */
			'label_count' => _n_noop( $label . ' <span class="count">(%s)</span>', $label . ' <span class="count">(%s)</span>', 'bookstore' ),
		) );
	}
} );
add_filter( 'wc_order_statuses', function ( $statuses ) {
	$out = array();
	foreach ( $statuses as $key => $label ) {
		if ( 'wc-processing' === $key ) { $label = __( 'New', 'bookstore' ); }
		if ( 'wc-completed' === $key )  { $label = __( 'Delivered', 'bookstore' ); }
		$out[ $key ] = $label;
		if ( 'wc-processing' === $key ) {
			$out['wc-packed'] = __( 'Packed', 'bookstore' );
			$out['wc-sent']   = __( 'Sent', 'bookstore' );
		}
	}
	return $out;
} );
// Packed and Sent orders are paid orders: they count in sales numbers and keep their stock reserved.
add_filter( 'woocommerce_order_is_paid_statuses', function ( $s ) { return array_merge( $s, array( 'packed', 'sent' ) ); } );
add_filter( 'woocommerce_reports_order_statuses', function ( $s ) { return is_array( $s ) ? array_merge( $s, array( 'packed', 'sent' ) ) : $s; } );
// Tell the customer when their books are on the way.
add_action( 'woocommerce_order_status_sent', function ( $order_id, $order ) {
	if ( ! $order || ! $order->get_billing_email() ) { return; }
	$name = $order->get_billing_first_name() ?: __( 'there', 'bookstore' );
	/* translators: %s: customer name */
	$body = sprintf( __( "Hello %s,\n\nYour books are on their way. Order #%s will reach you soon.\n\nThank you for your order.\n%s", 'bookstore' ), $name, $order->get_order_number(), get_bloginfo( 'name' ) );
	/* translators: 1: site name 2: order number */
	wp_mail( $order->get_billing_email(), sprintf( __( '[%1$s] Your order #%2$s is on its way', 'bookstore' ), get_bloginfo( 'name' ), $order->get_order_number() ), $body );
}, 10, 2 );

/* ---------- New order alert: one hook, so Telegram can be added later without touching anything else ---------- */
add_action( 'woocommerce_checkout_order_processed', function ( $order_id ) {
	$order = wc_get_order( $order_id );
	if ( $order ) {
		/**
		 * Fires once for every order placed at checkout.
		 * TELEGRAM (later): hook here, e.g. add_action( 'bookstore_order_placed', 'my_send_telegram' ); the order has name, phone, address, items.
		 */
		do_action( 'bookstore_order_placed', $order );
	}
}, 20 );

/* ---------- Menu: only what the author uses ---------- */
add_action( 'admin_menu', function () {
	global $menu;
	if ( bookstore_simple_admin() ) {
		foreach ( array( 'edit.php', 'edit-comments.php', 'tools.php', 'themes.php', 'plugins.php', 'woocommerce-marketing', 'wc-admin&path=/analytics/overview', 'upload.php' ) as $slug ) { remove_menu_page( $slug ); }
		foreach ( (array) $menu as $item ) {
			if ( isset( $item[2] ) && false !== strpos( $item[2], 'PAYMENTS_MENU_ITEM' ) ) { remove_menu_page( $item[2] ); }
		}
		remove_menu_page( 'edit.php?post_type=shop_order' ); // duplicate of Shop → Orders
		remove_submenu_page( 'woocommerce', 'wc-admin' );
		remove_submenu_page( 'woocommerce', 'wc-admin&path=/customers' );
		remove_submenu_page( 'woocommerce', 'wc-addons' );
		remove_submenu_page( 'woocommerce', 'wc-admin&path=/extensions' );
		remove_submenu_page( 'woocommerce', 'wc-status' );
	}
	// Plain words in the menu.
	foreach ( (array) $menu as $k => $item ) {
		if ( isset( $item[2] ) && 'woocommerce' === $item[2] ) { $menu[ $k ][0] = __( 'Shop', 'bookstore' ); $menu[ $k ][6] = 'dashicons-cart'; }
		if ( isset( $item[2] ) && 'edit.php?post_type=product' === $item[2] ) { $menu[ $k ][0] = __( 'Books', 'bookstore' ); $menu[ $k ][6] = 'dashicons-book-alt'; }
	}
}, 9999 );
add_filter( 'gettext', function ( $t, $text, $domain ) {
	if ( ! is_admin() || ! in_array( $domain, array( 'woocommerce', 'default' ), true ) ) { return $t; }
	static $map = array( 'Products' => 'Books', 'Product' => 'Book', 'Add New Product' => 'Add a new book', 'Add new product' => 'Add a new book', 'Add new' => 'Add new', 'Add Product' => 'Add a book', 'All Products' => 'All books', 'Product name' => 'Book title', 'Product data' => 'Book details', 'Product description' => 'Book description', 'Product image' => 'Cover image', 'Product gallery' => 'More images' );
	return $map[ $text ] ?? $t;
}, 20, 3 );
add_action( 'admin_bar_menu', function ( $bar ) {
	if ( ! bookstore_simple_admin() ) { return; }
	foreach ( array( 'comments', 'customize', 'new-content', 'search', 'wp-logo', 'updates' ) as $id ) { $bar->remove_node( $id ); }
}, 999 );
add_filter( 'admin_footer_text', '__return_empty_string' );
add_filter( 'update_footer', '__return_empty_string', 99 );

/* ---------- Dashboard: a few clear cards instead of WordPress news and setup panels ---------- */
add_action( 'wp_dashboard_setup', function () {
	if ( ! bookstore_simple_admin() ) { return; }
	global $wp_meta_boxes;
	$wp_meta_boxes['dashboard'] = array();
	remove_action( 'welcome_panel', 'wp_welcome_panel' );
	wp_add_dashboard_widget( 'bookstore_overview', __( 'Your shop today', 'bookstore' ), 'bookstore_dashboard_render' );
}, 9999 );
add_action( 'admin_init', function () { remove_action( 'welcome_panel', 'wp_welcome_panel' ); } );
add_filter( 'get_user_option_screen_layout_dashboard', function ( $v ) { return bookstore_simple_admin() ? 1 : $v; } );
add_filter( 'screen_options_show_screen', function ( $show ) { return ( bookstore_simple_admin() && 'dashboard' === ( get_current_screen()->id ?? '' ) ) ? false : $show; } );

function bookstore_dashboard_render() {
	global $wpdb;
	$orders_url = admin_url( 'admin.php?page=wc-orders' );
	$count      = function ( $status ) { return (int) wc_orders_count( $status ); };
	$low        = (int) get_option( 'woocommerce_notify_low_stock_amount', 2 );
	$low_books  = (int) $wpdb->get_var( $wpdb->prepare(
		"SELECT COUNT(*) FROM {$wpdb->prefix}wc_product_meta_lookup l JOIN {$wpdb->posts} p ON p.ID = l.product_id WHERE p.post_status = 'publish' AND p.post_type = 'product' AND l.stock_quantity IS NOT NULL AND l.stock_quantity <= %d", $low
	) );
	$bulk = post_type_exists( 'bulk_request' ) ? (int) ( wp_count_posts( 'bulk_request' )->publish ?? 0 ) : null;
	$cards = array(
		array( __( 'New orders', 'bookstore' ), $count( 'processing' ), add_query_arg( 'status', 'wc-processing', $orders_url ), __( 'Waiting to be packed', 'bookstore' ), $count( 'processing' ) > 0 ),
		array( __( 'Packed', 'bookstore' ), $count( 'packed' ), add_query_arg( 'status', 'wc-packed', $orders_url ), __( 'Ready to send', 'bookstore' ), false ),
		array( __( 'Sent', 'bookstore' ), $count( 'sent' ), add_query_arg( 'status', 'wc-sent', $orders_url ), __( 'On the way', 'bookstore' ), false ),
		array( __( 'Low on stock', 'bookstore' ), $low_books, admin_url( 'edit.php?post_type=product' ), __( 'Books to reprint', 'bookstore' ), $low_books > 0 ),
	);
	if ( null !== $bulk ) { $cards[] = array( __( 'Bulk requests', 'bookstore' ), $bulk, admin_url( 'edit.php?post_type=bulk_request' ), __( 'Waiting for a reply', 'bookstore' ), $bulk > 0 ); }
	?>
	<div class="bs-dash">
		<?php
		$hour  = (int) wp_date( 'G' );
		$greet = $hour < 12 ? __( 'Good morning', 'bookstore' ) : ( $hour < 18 ? __( 'Good afternoon', 'bookstore' ) : __( 'Good evening', 'bookstore' ) );
		$me    = wp_get_current_user();
		$first = $me->first_name ?: $me->display_name;
		?>
		<div class="bs-dash-head">
			<div><h2 class="bs-dash-hello"><?php echo esc_html( $greet . ', ' . $first ); ?></h2><p><?php esc_html_e( "Here is what is happening in your shop.", 'bookstore' ); ?></p></div>
		<div class="bs-dash-actions">
			<a class="button button-primary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=product' ) ); ?>"><?php esc_html_e( 'Add a book', 'bookstore' ); ?></a>
			<a class="button" href="<?php echo esc_url( $orders_url ); ?>"><?php esc_html_e( 'See all orders', 'bookstore' ); ?></a>
			<a class="button" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View the shop', 'bookstore' ); ?></a>
		</div></div>
		<div class="bs-dash-cards">
			<?php foreach ( $cards as $c ) : ?>
				<a class="bs-dash-card<?php echo $c[4] ? ' is-alert' : ''; ?>" href="<?php echo esc_url( $c[2] ); ?>">
					<b><?php echo (int) $c[1]; ?></b><strong><?php echo esc_html( $c[0] ); ?></strong><span><?php echo esc_html( $c[3] ); ?></span>
				</a>
			<?php endforeach; ?>
		</div>
		<div class="bs-dash-panel">
		<h3><?php esc_html_e( 'Latest orders', 'bookstore' ); ?></h3>
		<?php
		$recent = wc_get_orders( array( 'limit' => 6, 'orderby' => 'date', 'order' => 'DESC', 'type' => 'shop_order' ) );
		if ( ! $recent ) { echo '<p class="bs-dash-empty">' . esc_html__( 'No orders yet. They will appear here as soon as someone buys a book.', 'bookstore' ) . '</p>'; }
		else {
			echo '<table>';
			foreach ( $recent as $o ) {
				$items = array();
				foreach ( $o->get_items() as $it ) { $items[] = $it->get_name() . ' × ' . $it->get_quantity(); }
				printf(
					'<tr><td><a href="%s"><strong>#%s</strong></a></td><td>%s<br><span style="color:#6b655c">%s</span></td><td>%s</td><td><span class="bs-pill s-%s">%s</span></td><td style="text-align:right">%s</td></tr>',
					esc_url( $o->get_edit_order_url() ), esc_html( $o->get_order_number() ),
					esc_html( trim( $o->get_formatted_billing_full_name() ) ?: __( 'Customer', 'bookstore' ) ), esc_html( implode( ', ', $items ) ),
					esc_html( $o->get_shipping_state() ? ( WC()->countries->get_states( 'ET' )[ $o->get_shipping_state() ] ?? $o->get_shipping_state() ) : '' ),
					esc_attr( $o->get_status() ), esc_html( wc_get_order_status_name( $o->get_status() ) ), wp_kses_post( $o->get_formatted_order_total() )
				);
			}
			echo '</table>';
		}
		?>
		</div>
	</div>
	<?php
}

/* ---------- Look: match the shop (cream, burgundy, Newsreader + Hanken Grotesk) ---------- */
add_action( 'admin_enqueue_scripts', function () {
	wp_enqueue_style( 'bookstore-admin', get_stylesheet_directory_uri() . '/assets/admin.css', array(), filemtime( get_stylesheet_directory() . '/assets/admin.css' ) );
	$brand = preg_replace( '/[^\p{L}\p{N} \'&.-]/u', '', wp_strip_all_tags( get_bloginfo( 'name' ) ) ); // letters, numbers and a few marks only: safe inside CSS
	wp_add_inline_style( 'bookstore-admin', 'body.wp-admin{--bs-admin-brand:"' . $brand . '"}' );
} );
add_action( 'admin_menu', function () {
	if ( bookstore_simple_admin() ) { remove_submenu_page( 'index.php', 'update-core.php' ); }
}, 9998 );
add_filter( 'admin_body_class', function ( $c ) { return bookstore_simple_admin() ? $c . ' bs-simple-admin' : $c; } );
