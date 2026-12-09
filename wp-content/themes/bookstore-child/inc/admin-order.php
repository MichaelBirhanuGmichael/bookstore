<?php
/**
 * One order: where it is, what to pack, where to send it, and the next step.
 * Refunds and corrections stay in WooCommerce's editor, one link away.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

// Opening an order shows this page. Saving or "Edit or refund" stays in WooCommerce's editor.
add_action( 'load-woocommerce_page_wc-orders', function () {
	if ( ! bookstore_simple_admin() || 'GET' !== $_SERVER['REQUEST_METHOD'] || 'edit' !== ( $_GET['action'] ?? '' ) || isset( $_GET['bs_full'] ) || isset( $_GET['message'] ) || empty( $_GET['id'] ) ) { return; }
	wp_safe_redirect( admin_url( 'admin.php?page=bookstore-orders&order=' . (int) $_GET['id'] ) );
	exit;
}, 5 );

function bookstore_order_view( $id ) {
	$order = wc_get_order( $id );
	$list  = admin_url( 'admin.php?page=bookstore-orders' );
	if ( ! $order || 'shop_order' !== $order->get_type() ) {
		echo '<div class="wrap bs-page"><p>' . esc_html__( 'That order was not found.', 'bookstore' ) . ' <a href="' . esc_url( $list ) . '">' . esc_html__( 'Back to orders', 'bookstore' ) . '</a></p></div>';
		return;
	}
	$status = $order->get_status();
	$steps  = array( 'processing' => __( 'New', 'bookstore' ), 'packed' => __( 'Packed', 'bookstore' ), 'sent' => __( 'Sent', 'bookstore' ), 'completed' => __( 'Delivered', 'bookstore' ) );
	$at     = array_search( $status, array_keys( $steps ), true );
	$phone  = $order->get_billing_phone();
	$email  = $order->get_billing_email();
	$made   = $order->get_date_created();
	$cod    = 'cod' === $order->get_payment_method() && in_array( $status, array( 'processing', 'packed', 'sent' ), true );
	$notes  = wc_get_order_notes( array( 'order_id' => $order->get_id() ) );
	$place  = array_unique( array_filter( array( $order->get_shipping_address_1(), $order->get_shipping_city(), bookstore_region( $order ) ) ) );
	?>
	<div class="wrap bs-page bs-form-page">
		<?php bookstore_crumbs( array( array( __( 'Orders', 'bookstore' ), bookstore_list_url( 'bookstore-orders' ) ), array( sprintf( /* translators: %s: order number */ __( 'Order #%s', 'bookstore' ), $order->get_order_number() ), '' ) ) ); ?>
		<header class="bs-head">
			<div>
				<p class="bs-date"><?php echo esc_html( $made ? $made->date_i18n( 'l, j F Y · H:i' ) : '' ); ?></p>
				<h1><?php echo esc_html( sprintf( /* translators: %s: order number */ __( 'Order #%s', 'bookstore' ), $order->get_order_number() ) ); ?> <?php echo wp_kses_post( bookstore_pill( $order ) ); ?></h1>
			</div>
			<div class="bs-actions"><?php echo wp_kses_post( bookstore_next_button( $order ) ); ?></div>
		</header>
		<hr class="wp-header-end">
		<?php if ( isset( $_GET['saved'] ) ) : ?><div class="notice notice-success" role="status"><p><?php esc_html_e( 'Saved.', 'bookstore' ); ?></p></div><?php endif; ?>

		<?php if ( false !== $at ) : ?>
			<ol class="bs-card bs-progress" aria-label="<?php esc_attr_e( 'Progress', 'bookstore' ); ?>">
				<?php foreach ( array_values( $steps ) as $i => $label ) : ?>
					<li class="<?php echo $i < $at || 'completed' === $status ? 'is-done' : ( $i === $at ? 'is-now' : '' ); ?>"<?php echo $i === $at ? ' aria-current="step"' : ''; ?>><i aria-hidden="true"><?php echo ( $i < $at || 'completed' === $status ) ? '&#10003;' : (int) $i + 1; ?></i><span><?php echo esc_html( $label ); ?></span></li>
				<?php endforeach; ?>
			</ol>
		<?php endif; ?>

		<div class="bs-form">
			<div>
				<?php bookstore_pay_order_card( $order ); ?>
				<section class="bs-card">
					<div class="bs-card-head"><h2><?php esc_html_e( 'Books', 'bookstore' ); ?></h2></div>
					<ul class="bs-lines">
						<?php foreach ( $order->get_items() as $item ) : $book = $item->get_product(); $qty = max( 1, $item->get_quantity() ); ?>
							<li>
								<span class="bs-thumb" aria-hidden="true"><?php echo $book ? $book->get_image( 'woocommerce_thumbnail', array( 'class' => 'bs-cover', 'alt' => '' ) ) : ''; // phpcs:ignore -- escaped by WooCommerce and the theme ?></span>
								<span class="bs-main"><strong><?php echo esc_html( $item->get_name() ); ?></strong><small><?php echo esc_html( bookstore_money( (float) $item->get_total() / $qty ) . ' × ' . $item->get_quantity() ); ?></small></span>
								<strong><?php echo esc_html( bookstore_money( (float) $item->get_total() ) ); ?></strong>
							</li>
						<?php endforeach; ?>
					</ul>
					<dl class="bs-totals">
						<div><dt><?php esc_html_e( 'Books', 'bookstore' ); ?></dt><dd><?php echo esc_html( bookstore_money( (float) $order->get_subtotal() ) ); ?></dd></div>
						<?php if ( (float) $order->get_discount_total() > 0 ) : ?><div><dt><?php esc_html_e( 'Discount', 'bookstore' ); ?></dt><dd>&minus;<?php echo esc_html( bookstore_money( (float) $order->get_discount_total() ) ); ?></dd></div><?php endif; ?>
						<div><dt><?php echo esc_html( $order->get_shipping_method() ?: __( 'Delivery', 'bookstore' ) ); ?></dt><dd><?php echo esc_html( bookstore_money( (float) $order->get_shipping_total() ) ); ?></dd></div>
						<div class="is-total"><dt><?php esc_html_e( 'Total', 'bookstore' ); ?></dt><dd><?php echo esc_html( bookstore_money( (float) $order->get_total() ) ); ?></dd></div>
						<?php if ( (float) $order->get_total_refunded() > 0 ) : ?><div><dt><?php esc_html_e( 'Refunded', 'bookstore' ); ?></dt><dd><?php echo esc_html( bookstore_money( (float) $order->get_total_refunded() ) ); ?></dd></div><?php endif; ?>
					</dl>
					<p class="bs-paynote<?php echo $cod ? ' is-collect' : ''; ?>">
						<?php echo esc_html( $cod ? sprintf( /* translators: %s: amount */ __( 'Collect %s in cash on delivery.', 'bookstore' ), bookstore_money( (float) $order->get_total() ) ) : $order->get_payment_method_title() ); ?>
					</p>
				</section>

				<section class="bs-card">
					<div class="bs-card-head"><h2><?php esc_html_e( 'History', 'bookstore' ); ?></h2></div>
					<form class="bs-noteform" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="bs_order"><input type="hidden" name="order_id" value="<?php echo (int) $order->get_id(); ?>">
						<?php wp_nonce_field( 'bs_order_' . $order->get_id() ); ?>
						<label class="screen-reader-text" for="bs-note"><?php esc_html_e( 'Private note', 'bookstore' ); ?></label>
						<input type="text" id="bs-note" name="note" required placeholder="<?php esc_attr_e( 'Add a private note', 'bookstore' ); ?>">
						<button class="bs-btn"><?php esc_html_e( 'Add', 'bookstore' ); ?></button>
					</form>
					<?php
					$line = function ( $n ) {
						printf( '<li><span>%s</span><small>%s</small></li>', wp_kses_post( $n->content ), esc_html( $n->date_created->date_i18n( 'j M, H:i' ) ) );
					};
					?>
					<ul class="bs-timeline"><?php array_map( $line, array_slice( $notes, 0, 4 ) ); ?></ul>
					<?php if ( count( $notes ) > 4 ) : ?>
						<details class="bs-older"><summary><?php echo esc_html( sprintf( /* translators: %d: entries */ __( 'Show %d older', 'bookstore' ), count( $notes ) - 4 ) ); ?></summary>
							<ul class="bs-timeline"><?php array_map( $line, array_slice( $notes, 4 ) ); ?></ul></details>
					<?php endif; ?>
				</section>
			</div>

			<div>
				<section class="bs-card">
					<div class="bs-card-head"><h2><?php esc_html_e( 'Customer', 'bookstore' ); ?></h2></div>
					<p class="bs-who"><strong><?php echo esc_html( trim( $order->get_formatted_billing_full_name() ) ?: __( 'Customer', 'bookstore' ) ); ?></strong>
						<?php if ( $phone ) : ?><span><?php echo esc_html( $phone ); ?></span><?php endif; ?>
						<?php if ( $email ) : ?><span><?php echo esc_html( $email ); ?></span><?php endif; ?></p>
					<div class="bs-contact">
						<?php if ( $phone ) : ?><a class="bs-btn" href="<?php echo esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $phone ) ); ?>"><?php esc_html_e( 'Call', 'bookstore' ); ?></a><?php endif; ?>
						<?php if ( $email ) : ?><a class="bs-btn" href="<?php echo esc_url( 'mailto:' . $email ); ?>"><?php esc_html_e( 'Email', 'bookstore' ); ?></a><?php endif; ?>
					</div>
				</section>
				<section class="bs-card">
					<div class="bs-card-head"><h2><?php esc_html_e( 'Deliver to', 'bookstore' ); ?></h2></div>
					<p class="bs-who"><?php foreach ( $place as $part ) : ?><span><?php echo esc_html( $part ); ?></span><?php endforeach; ?></p>
					<?php if ( $order->get_customer_note() ) : ?><p class="bs-paynote"><?php echo esc_html( $order->get_customer_note() ); ?></p><?php endif; ?>
				</section>
				<section class="bs-card">
					<div class="bs-card-head"><h2><?php esc_html_e( 'Change status', 'bookstore' ); ?></h2></div>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bs-statusform">
						<input type="hidden" name="action" value="bs_order"><input type="hidden" name="order_id" value="<?php echo (int) $order->get_id(); ?>">
						<?php wp_nonce_field( 'bs_order_' . $order->get_id() ); ?>
						<label class="screen-reader-text" for="bs-status"><?php esc_html_e( 'Status', 'bookstore' ); ?></label>
						<select id="bs-status" name="status">
							<?php foreach ( wc_get_order_statuses() as $key => $label ) : ?><option value="<?php echo esc_attr( substr( $key, 3 ) ); ?>"<?php selected( substr( $key, 3 ), $status ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
						</select>
						<button class="bs-btn"><?php esc_html_e( 'Save', 'bookstore' ); ?></button>
					</form>
					<small class="bs-note"><?php esc_html_e( '"Sent" and "Delivered" email the customer.', 'bookstore' ); ?></small>
				</section>
				<p class="bs-more"><a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-orders&action=edit&bs_full=1&id=' . $order->get_id() ) ); ?>"><?php esc_html_e( 'Edit or refund', 'bookstore' ); ?></a></p>
			</div>
		</div>
	</div>
	<?php
}

add_action( 'admin_post_bs_order', function () {
	$id = (int) ( $_POST['order_id'] ?? 0 );
	check_admin_referer( 'bs_order_' . $id );
	$order = wc_get_order( $id );
	if ( ! $order || ! current_user_can( 'edit_shop_orders' ) ) { wp_die( esc_html__( 'You cannot change this order.', 'bookstore' ) ); }
	$note = trim( sanitize_text_field( wp_unslash( $_POST['note'] ?? '' ) ) );
	if ( '' !== $note ) { $order->add_order_note( $note, 0, true ); }
	$status = sanitize_key( $_POST['status'] ?? '' );
	if ( $status && $status !== $order->get_status() && array_key_exists( 'wc-' . $status, wc_get_order_statuses() ) ) { $order->update_status( $status, '', true ); }
	wp_safe_redirect( admin_url( 'admin.php?page=bookstore-orders&saved=1&order=' . $id ) );
	exit;
} );
