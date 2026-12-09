<?php
/**
 * The author's admin: a short menu, plain-language order statuses, and an order alert hook.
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
// key => menu slug. The order here is the order in the sidebar.
function bookstore_nav() {
	return array(
		'home'      => 'bookstore-home',
		'orders'    => 'bookstore-orders',
		'books'     => 'bookstore-books',
		'customers' => 'bookstore-customers',
		'verify'    => 'bookstore-verify',
		'payments'  => 'bookstore-payments',
		'pages'     => 'edit.php?post_type=page',
	);
}
add_action( 'admin_menu', function () {
	if ( ! bookstore_simple_admin() ) { return; }

	foreach ( array( 'index.php', 'edit.php', 'edit-comments.php', 'tools.php', 'themes.php', 'plugins.php', 'upload.php', 'woocommerce-marketing', 'wc-admin&path=/analytics/overview', 'edit.php?post_type=shop_order' ) as $slug ) { remove_menu_page( $slug ); }
	global $menu;
	foreach ( (array) $menu as $item ) {
		if ( isset( $item[2] ) && false !== strpos( $item[2], 'PAYMENTS_MENU_ITEM' ) ) { remove_menu_page( $item[2] ); }
	}
	foreach ( array( 'edit-tags.php?taxonomy=product_tag&amp;post_type=product', 'edit-tags.php?taxonomy=product_brand&amp;post_type=product', 'product_attributes', 'product-reviews' ) as $sub ) {
		remove_submenu_page( 'edit.php?post_type=product', $sub );
	}
}, 9999 );
// WooCommerce's settings are for the developer: a wrong currency or country there breaks checkout.
// What the author changes (accounts, delivery) is under Payments & delivery.
add_action( 'admin_init', function () {
	if ( bookstore_simple_admin() && ! wp_doing_ajax() && 'wc-settings' === ( $_GET['page'] ?? '' ) ) {
		wp_safe_redirect( admin_url( 'admin.php?page=bookstore-payments' ) );
		exit;
	}
} );
// Stable class names for the sidebar icons, and plain words.
add_action( 'admin_menu', function () {
	global $menu;
	if ( ! bookstore_simple_admin() ) { return; }
	foreach ( (array) $menu as $k => $item ) {
		$key = array_search( $item[2] ?? '', bookstore_nav(), true );
		if ( false === $key ) { continue; }
		$menu[ $k ][4] = trim( ( $item[4] ?? 'menu-top' ) . ' bs-nav bs-nav-' . $key );
	}
}, 10000 );
add_filter( 'custom_menu_order', 'bookstore_simple_admin' );
add_filter( 'menu_order', function ( $order ) {
	if ( ! bookstore_simple_admin() ) { return $order; }
	$mine = array_values( bookstore_nav() );
	return array_merge( $mine, array_diff( $order, $mine ) );
}, 99 );
// Highlight the right item on screens that live under WooCommerce's own menu.
add_filter( 'parent_file', function ( $parent ) {
	if ( ! bookstore_simple_admin() ) { return $parent; }
	$page = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : '';
	if ( 'wc-orders' === $page )   { return 'bookstore-orders'; }
	if ( 'product' === ( $_GET['post_type'] ?? '' ) || 'product' === get_post_type( (int) ( $_GET['post'] ?? 0 ) ) ) { return 'bookstore-books'; }
	return $parent;
}, 99 );
add_filter( 'gettext', function ( $t, $text, $domain ) {
	if ( ! is_admin() || ! in_array( $domain, array( 'woocommerce', 'default' ), true ) ) { return $t; }
	static $map = array( 'Products' => 'Books', 'Product' => 'Book', 'Add New Product' => 'Add a new book', 'Add new product' => 'Add a new book', 'Add new' => 'Add new', 'Add Product' => 'Add a book', 'All Products' => 'All books', 'Product name' => 'Book title', 'Product data' => 'Book details', 'Product description' => 'Book description', 'Product image' => 'Cover image', 'Product gallery' => 'More images', 'Search products' => 'Search books', 'Search for products' => 'Search books' );
	return $map[ $text ] ?? $t;
}, 20, 3 );
add_action( 'admin_bar_menu', function ( $bar ) {
	if ( ! bookstore_simple_admin() ) { return; }
	foreach ( array( 'comments', 'customize', 'new-content', 'search', 'wp-logo', 'updates', 'woocommerce-site-visibility-badge' ) as $id ) { $bar->remove_node( $id ); }
	// One plain link to the shop, no menu under it (the shop's name is already at the top of the sidebar).
	foreach ( array( 'view-site', 'view-store', 'dashboard', 'appearance', 'themes', 'widgets', 'menus', 'plugins', 'archive', 'view' ) as $id ) { $bar->remove_node( $id ); }
	if ( is_admin() ) { $bar->remove_node( 'site-name' ); } // the Overview page and the account menu already link to the shop
	$account = $bar->get_node( 'my-account' );
	if ( $account ) { $bar->add_node( array( 'id' => 'my-account', 'title' => preg_replace( '/Howdy,\s*/', '', $account->title ) ) ); }
}, 9999 );
add_filter( 'admin_footer_text', '__return_empty_string' );
add_filter( 'update_footer', '__return_empty_string', 99 );

/* ---------- Look ---------- */
add_action( 'admin_enqueue_scripts', function () {
	if ( ! bookstore_simple_admin() ) { return; }
	wp_enqueue_style( 'bookstore-admin', get_stylesheet_directory_uri() . '/assets/admin.css', array(), filemtime( get_stylesheet_directory() . '/assets/admin.css' ) );
	$brand = preg_replace( '/[^\p{L}\p{N} \'&.-]/u', '', wp_strip_all_tags( get_bloginfo( 'name' ) ) ); // safe inside CSS
	wp_add_inline_style( 'bookstore-admin', 'body.wp-admin{--bs-admin-brand:"' . $brand . '"}' );
}, 99 );
add_filter( 'admin_body_class', function ( $c ) {
	if ( ! bookstore_simple_admin() ) { return $c; }
	return preg_replace( '/(^|\s)folded(?=\s|$)/', ' ', $c ) . ' bs-simple-admin'; // the sidebar always shows its labels
} );

require_once __DIR__ . '/admin-pages.php';
require_once __DIR__ . '/admin-screens.php';
require_once __DIR__ . '/admin-orders.php';
require_once __DIR__ . '/admin-books.php';
require_once __DIR__ . '/admin-order.php';
require_once __DIR__ . '/admin-sidebar.php';
require_once __DIR__ . '/admin-crumbs.php';
require_once __DIR__ . '/admin-sale.php';
require_once __DIR__ . '/admin-categories.php';

/* ---------- On the shop itself: no WordPress toolbar, just a quiet way back to the admin ---------- */
add_filter( 'show_admin_bar', function ( $show ) {
	return ( bookstore_simple_admin() && ! is_admin() ) ? false : $show;
} );
add_action( 'wp_footer', function () {
	if ( ! bookstore_simple_admin() || ! current_user_can( 'manage_woocommerce' ) ) { return; }
	?>
	<style>
		.bs-back { position: fixed; left: 16px; bottom: calc(16px + env(safe-area-inset-bottom)); z-index: 999; display: inline-flex; align-items: center; min-height: 44px; padding: 0 18px; border-radius: 22px; background: rgba(251,251,253,.94); box-shadow: 0 6px 20px rgba(0,0,0,.18), 0 0 0 1px rgba(0,0,0,.08); color: #1d1d1f !important; font: 600 14px/1 -apple-system, BlinkMacSystemFont, "Segoe UI", system-ui, sans-serif; text-decoration: none !important; transition: background-color .15s ease, transform .15s ease; }
		.bs-back:hover { background: #fff; }
		.bs-back:active { transform: scale(.97); }
		.bs-back:focus-visible { outline: 3px solid rgba(0,102,204,.45); outline-offset: 2px; }
		@media (prefers-reduced-motion: reduce) { .bs-back { transition: none; } }
		@media print { .bs-back { display: none; } }
	</style>
	<a class="bs-back" href="<?php echo esc_url( admin_url( 'admin.php?page=bookstore-home' ) ); ?>"><?php esc_html_e( 'Shop admin', 'bookstore' ); ?></a>
	<?php
} );

/* ---------- Account menu at the foot of the sidebar (takes the place of the top bar on desktop) ---------- */
add_action( 'admin_footer', function () {
	if ( ! bookstore_simple_admin() ) { return; }
	$me   = wp_get_current_user();
	$name = $me->display_name;
	$icon = function ( $d ) { return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>'; };
	$links = array(
		array( get_edit_profile_url(), __( 'Profile', 'bookstore' ), '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="10" r="3"/><path d="M6.5 18.5a6.5 6.5 0 0 1 11 0"/>' ),
		array( home_url( '/' ), __( 'View shop', 'bookstore' ), '<path d="M14 4h6v6M20 4l-9 9M19 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1h5"/>' ),
	);
	?>
	<details class="bs-account" id="bs-account">
		<summary><?php echo get_avatar( $me->ID, 32, '', '' ); ?><span><?php echo esc_html( $name ); ?></span><?php echo $icon( '<path d="m8 9 4-4 4 4M8 15l4 4 4-4"/>' ); // phpcs:ignore -- static markup ?></summary>
		<div class="bs-account-menu">
			<div class="bs-account-who"><strong><?php echo esc_html( $name ); ?></strong><small><?php echo esc_html( $me->user_email ); ?></small></div>
			<?php foreach ( $links as $l ) : ?>
				<a href="<?php echo esc_url( $l[0] ); ?>"><?php echo $icon( $l[2] ); // phpcs:ignore ?><?php echo esc_html( $l[1] ); ?></a>
			<?php endforeach; ?>
			<hr>
			<a href="<?php echo esc_url( wp_logout_url() ); ?>"><?php echo $icon( '<path d="M10 4H5a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1h5M15 8l4 4-4 4M19 12H9"/>' ); // phpcs:ignore ?><?php esc_html_e( 'Log out', 'bookstore' ); ?></a>
		</div>
	</details>
	<script>
	(function () {
		var box = document.getElementById('bs-account');
		document.addEventListener('click', function (e) { if (box.open && !box.contains(e.target)) { box.open = false; } });
		document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && box.open) { box.open = false; box.querySelector('summary').focus(); } });
	})();
	</script>
	<?php
} );
