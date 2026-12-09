<?php
/**
 * My account: one column of cards (who you are, orders, delivery, email choice).
 *
 * @package bookstore-child
 */
defined( 'ABSPATH' ) || exit;

$user    = wp_get_current_user();
$uid     = $user->ID;
$name    = trim( $user->first_name . ' ' . $user->last_name ) ?: $user->display_name;
$orders  = wc_get_orders( array( 'customer_id' => $uid, 'limit' => 3, 'orderby' => 'date', 'order' => 'DESC' ) );
$states  = WC()->countries->get_states( 'ET' );
$region  = $states[ get_user_meta( $uid, 'shipping_state', true ) ] ?? '';
$city    = bookstore_am( (string) get_user_meta( $uid, 'shipping_city', true ) );
$street  = get_user_meta( $uid, 'shipping_address_1', true );
$place   = implode( ', ', array_unique( array_filter( array( $street, $city, $region ) ) ) );
$phone   = get_user_meta( $uid, 'billing_phone', true );
$profile = wc_get_endpoint_url( 'edit-account', '', wc_get_page_permalink( 'myaccount' ) );
?>
<?php
$icon = function ( $path ) {
	return '<b aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="' . esc_attr( $path ) . '"/></svg></b>';
};
$rows = array(
	array( 'M12 21s7-5.6 7-11a7 7 0 1 0-14 0c0 5.4 7 11 7 11zM12 12.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z', __( 'Delivery address', 'bookstore' ), $place ?: __( 'Add where we should send your books', 'bookstore' ), $profile ),
	array( 'M8 3h8a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1H8a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1zM11 18h2', __( 'Phone number', 'bookstore' ), $phone ?: __( 'Add a number for the courier', 'bookstore' ), $profile . '#bs_phone' ),
	array( 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21a8 8 0 0 1 16 0', __( 'Name and password', 'bookstore' ), $user->user_email, add_query_arg( 'section', 'account', $profile ) ),
);
?>
<div class="bs-acc">
	<header class="bs-acc-me">
		<span class="bs-acc-avatar" aria-hidden="true"><?php echo esc_html( mb_strtoupper( mb_substr( $name, 0, 1 ) ) ); ?></span>
		<h2><?php echo esc_html( $name ); ?></h2>
		<p><?php echo esc_html( $user->user_email ); ?></p>
	</header>

	<section class="bs-acc-card">
		<div class="bs-acc-head">
			<h3><?php esc_html_e( 'My orders', 'bookstore' ); ?></h3>
			<?php if ( $orders ) : ?><a href="<?php echo esc_url( wc_get_account_endpoint_url( 'orders' ) ); ?>"><?php esc_html_e( 'See all', 'bookstore' ); ?></a><?php endif; ?>
		</div>
		<?php if ( ! $orders ) : ?>
			<div class="bs-acc-none">
				<div class="bs-acc-covers" aria-hidden="true">
					<?php foreach ( wc_get_products( array( 'status' => 'publish', 'limit' => 3 ) ) as $book ) { echo wp_kses_post( $book->get_image( 'woocommerce_thumbnail', array( 'alt' => '' ) ) ); } ?>
				</div>
				<p><?php esc_html_e( 'No orders yet', 'bookstore' ); ?></p>
				<a class="bs-acc-browse" href="<?php echo esc_url( home_url( '/#books' ) ); ?>"><?php esc_html_e( 'Browse books', 'bookstore' ); ?></a>
			</div>
		<?php endif; ?>
		<?php foreach ( $orders as $order ) : ?>
			<a class="bs-acc-row" href="<?php echo esc_url( $order->get_view_order_url() ); ?>">
				<span>
					<strong><?php echo esc_html( sprintf( /* translators: %s: number */ __( 'Order #%s', 'bookstore' ), $order->get_order_number() ) ); ?></strong>
					<small><?php echo esc_html( wc_format_datetime( $order->get_date_created() ) ); ?> &middot; <?php echo wp_kses_post( $order->get_formatted_order_total() ); ?></small>
				</span>
				<em class="is-<?php echo esc_attr( $order->get_status() ); ?>"><?php echo esc_html( wc_get_order_status_name( $order->get_status() ) ); ?></em>
				<i aria-hidden="true">&rsaquo;</i>
			</a>
		<?php endforeach; ?>
	</section>

	<section class="bs-acc-card">
		<div class="bs-acc-head"><h3><?php esc_html_e( 'My details', 'bookstore' ); ?></h3></div>
		<?php foreach ( $rows as $row ) : ?>
			<a class="bs-acc-row" href="<?php echo esc_url( $row[3] ); ?>">
				<?php echo $icon( $row[0] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside ?>
				<span><strong><?php echo esc_html( $row[1] ); ?></strong><small><?php echo esc_html( $row[2] ); ?></small></span>
				<i aria-hidden="true">&rsaquo;</i>
			</a>
		<?php endforeach; ?>
	</section>

	<section class="bs-acc-card bs-acc-wide">
		<form class="bs-acc-mail" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bs_marketing">
			<?php wp_nonce_field( 'bs_marketing' ); ?>
			<label>
				<span><strong><?php esc_html_e( 'Email updates', 'bookstore' ); ?></strong><small><?php echo esc_html( bookstore_marketing_label() ); ?></small></span>
				<input type="checkbox" role="switch" name="bs_marketing" value="1" <?php checked( (bool) get_user_meta( $uid, 'bs_marketing', true ) ); ?>>
			</label>
			<p role="status" data-saved="<?php esc_attr_e( 'Saved', 'bookstore' ); ?>" data-failed="<?php esc_attr_e( 'Could not save. Please try again.', 'bookstore' ); ?>"></p>
			<noscript><button type="submit" class="button"><?php esc_html_e( 'Save', 'bookstore' ); ?></button></noscript>
		</form>
	</section>
</div>
<script>
(function () {
	var form = document.querySelector('.bs-acc-mail');
	var box = form.querySelector('input[type="checkbox"]');
	var status = form.querySelector('[role="status"]');
	box.addEventListener('change', function () {
		var data = new FormData(form);
		data.append('ajax', '1');
		status.textContent = '';
		fetch(form.getAttribute('action'), { method: 'POST', body: data, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (r) { if (!r.success) { throw new Error(); } status.textContent = status.getAttribute('data-saved'); })
			.catch(function () { box.checked = !box.checked; status.textContent = status.getAttribute('data-failed'); });
	});
})();
</script>
