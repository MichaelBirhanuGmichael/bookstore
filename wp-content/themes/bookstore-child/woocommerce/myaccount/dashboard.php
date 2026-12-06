<?php
/**
 * My account dashboard: greeting and three shortcuts.
 *
 * @package bookstore-child
 */
defined( 'ABSPATH' ) || exit;

$user   = wp_get_current_user();
$name   = $user->first_name ? $user->first_name : $user->display_name;
$orders = wc_get_customer_order_count( $user->ID );
$cards  = array(
	array( 'orders', __( 'Orders', 'bookstore' ), $orders ? sprintf( _n( '%d order', '%d orders', $orders, 'bookstore' ), $orders ) : __( 'No orders yet', 'bookstore' ), __( 'Follow your deliveries and see past purchases.', 'bookstore' ) ),
	array( 'edit-address', __( 'Addresses', 'bookstore' ), __( 'Delivery and billing', 'bookstore' ), __( 'Save where your books should arrive.', 'bookstore' ) ),
	array( 'edit-account', __( 'Account details', 'bookstore' ), __( 'Name, email, password', 'bookstore' ), __( 'Keep your sign-in details up to date.', 'bookstore' ) ),
);
?>
<div class="bs-dash">
	<h2 class="bs-dash-hello"><?php echo esc_html( sprintf( __( 'Hello, %s', 'bookstore' ), $name ) ); ?></h2>
	<p class="bs-dash-lede"><?php esc_html_e( 'Your orders, delivery details and account, all in one place.', 'bookstore' ); ?></p>
	<div class="bs-dash-cards">
		<?php foreach ( $cards as $c ) : ?>
			<a class="bs-dash-card" href="<?php echo esc_url( wc_get_endpoint_url( $c[0], '', wc_get_page_permalink( 'myaccount' ) ) ); ?>">
				<span class="bs-dash-title"><?php echo esc_html( $c[1] ); ?></span>
				<strong><?php echo esc_html( $c[2] ); ?></strong>
				<span class="bs-dash-text"><?php echo esc_html( $c[3] ); ?></span>
				<span class="bs-dash-go" aria-hidden="true">›</span>
			</a>
		<?php endforeach; ?>
	</div>
	<p class="bs-dash-browse"><a class="button" href="<?php echo esc_url( home_url( '/#books' ) ); ?>"><?php esc_html_e( 'Browse books', 'bookstore' ); ?></a></p>
</div>
