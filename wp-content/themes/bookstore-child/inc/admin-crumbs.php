<?php
/**
 * "Where am I, and where does Back go": a large back button and the path, on every page below a main section.
 * A trail is a list of array( label, url ). The last entry is the page being looked at.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function bookstore_crumbs( $trail ) {
	if ( count( $trail ) < 2 ) { return; }
	$parent = $trail[ count( $trail ) - 2 ];
	?>
	<div class="bs-crumbs">
		<?php $label = sprintf( /* translators: %s: page name */ __( 'Back to %s', 'bookstore' ), $parent[0] ); ?>
		<a class="bs-back-btn" href="<?php echo esc_url( $parent[1] ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" title="<?php echo esc_attr( $label ); ?>">
			<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14.5 5.5 8 12l6.5 6.5"/></svg>
		</a>
		<nav aria-label="<?php esc_attr_e( 'You are here', 'bookstore' ); ?>">
			<ol>
				<?php foreach ( $trail as $i => $step ) : ?>
					<li><?php if ( $i === count( $trail ) - 1 ) : ?><span aria-current="page"><?php echo esc_html( $step[0] ); ?></span><?php else : ?><a href="<?php echo esc_url( $step[1] ); ?>"><?php echo esc_html( $step[0] ); ?></a><?php endif; ?></li>
				<?php endforeach; ?>
			</ol>
		</nav>
	</div>
	<?php
}

/* The list the author came from, with its tab, search and page number, so Back returns to the same place. */
function bookstore_list_url( $page ) {
	$from = wp_get_referer();
	if ( $from ) {
		parse_str( (string) wp_parse_url( $from, PHP_URL_QUERY ), $q );
		if ( ( $q['page'] ?? '' ) === $page && empty( $q['order'] ) && empty( $q['book'] ) ) { return $from; }
	}
	return admin_url( 'admin.php?page=' . $page );
}

/* Screens that WordPress and WooCommerce draw themselves. */
add_action( 'all_admin_notices', function () {
	$screen = get_current_screen();
	if ( ! bookstore_simple_admin() || ! $screen ) { return; }
	$home   = array( __( 'Overview', 'bookstore' ), admin_url( 'admin.php?page=bookstore-home' ) );
	$orders = array( __( 'Orders', 'bookstore' ), admin_url( 'admin.php?page=bookstore-orders' ) );
	$books  = array( __( 'Books', 'bookstore' ), admin_url( 'admin.php?page=bookstore-books' ) );
	$trail  = array();

	if ( 'woocommerce_page_wc-orders' === $screen->id ) {
		if ( 'new' === ( $_GET['action'] ?? '' ) ) {
			$trail = array( $orders, array( __( 'Add order', 'bookstore' ), '' ) );
		} elseif ( ! empty( $_GET['id'] ) && ( $order = wc_get_order( (int) $_GET['id'] ) ) ) {
			$trail = array( $orders, array( sprintf( /* translators: %s: order number */ __( 'Order #%s', 'bookstore' ), $order->get_order_number() ), admin_url( 'admin.php?page=bookstore-orders&order=' . $order->get_id() ) ), array( __( 'Edit or refund', 'bookstore' ), '' ) );
		}
	} elseif ( 'product' === $screen->id && ! empty( $_GET['post'] ) ) {
		$id    = (int) $_GET['post'];
		$trail = array( $books, array( get_the_title( $id ) ?: __( 'Untitled book', 'bookstore' ), admin_url( 'admin.php?page=bookstore-books&book=' . $id ) ), array( __( 'More options', 'bookstore' ), '' ) );
	} elseif ( 'woocommerce_page_wc-settings' === $screen->id ) {
		$trail = array( $home, array( __( 'Settings', 'bookstore' ), '' ) );
	} elseif ( 'profile' === $screen->id ) {
		$trail = array( $home, array( __( 'Profile', 'bookstore' ), '' ) );
	}
	if ( $trail ) {
		echo '<div class="bs-crumbs-wp">';
		bookstore_crumbs( $trail );
		echo '</div>';
	}
}, 1 );
