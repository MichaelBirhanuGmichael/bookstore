<?php
/**
 * After ordering: what happened, what comes next, what was ordered and where it goes.
 *
 * @package bookstore (overrides woocommerce/templates/checkout/thankyou.php)
 * @version 8.1.0
 */
defined( 'ABSPATH' ) || exit;

echo '<div class="woocommerce-order bs-done">';
if ( ! $order ) {
	echo '<p>' . esc_html__( 'Thank you. Your order has been received.', 'bookstore' ) . '</p></div>';
	return;
}
do_action( 'woocommerce_before_thankyou', $order->get_id() );

$online = 'bs_transfer' === $order->get_payment_method();
$status = $order->get_status();
// How far the order is: 0 = nothing confirmed yet, 1 = confirmed, 2 = packed, 3 = sent, 4 = delivered.
$at = array( 'processing' => 1, 'packed' => 2, 'sent' => 3, 'completed' => 4 )[ $status ] ?? 0;

if ( in_array( $status, array( 'failed', 'cancelled', 'refunded' ), true ) ) {
	$tone  = 'bad';
	$title = __( 'This order was not completed', 'bookstore' );
	$text  = __( 'Please order again, or contact us if you have already paid.', 'bookstore' );
} elseif ( $online && $order->has_status( 'pending' ) ) {
	$tone  = 'wait';
	$title = __( 'This order is not paid yet', 'bookstore' );
	$text  = __( 'Finish the payment and your books are on the way.', 'bookstore' );
} elseif ( $online && ! $at ) {
	$tone  = 'wait';
	$title = __( 'We are checking your payment', 'bookstore' );
	$text  = __( 'We will confirm your order once we see the money. You do not need to pay again.', 'bookstore' );
} else {
	$tone  = 'ok';
	$title = $online ? __( 'Payment confirmed', 'bookstore' ) : __( 'Order received', 'bookstore' );
	$text  = $online ? __( 'Thank you. We are preparing your books.', 'bookstore' ) : __( 'Thank you. Have the cash ready when your books arrive.', 'bookstore' );
}
$icons = array( 'ok' => '<path d="m5 12.5 4.5 4.5L19 7.5"/>', 'wait' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>', 'bad' => '<path d="M7 7l10 10M17 7 7 17"/>' );
?>
<section class="bs-done-hero is-<?php echo esc_attr( $tone ); ?>" role="status">
	<span class="bs-done-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="34" height="34" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><?php echo $icons[ $tone ]; // phpcs:ignore -- static markup ?></svg></span>
	<h1><?php echo esc_html( $title ); ?></h1>
	<p><?php echo esc_html( $text ); ?></p>
	<p class="bs-done-meta"><?php echo esc_html( sprintf( /* translators: %s: order number */ __( 'Order #%s', 'bookstore' ), $order->get_order_number() ) . ' · ' . wc_format_datetime( $order->get_date_created() ) ); ?></p>
	<?php if ( $online && $order->has_status( 'pending' ) ) : ?>
		<a class="button" href="<?php echo esc_url( $order->get_checkout_payment_url( true ) ); ?>"><?php esc_html_e( 'Continue to payment', 'bookstore' ); ?></a>
	<?php endif; ?>
</section>

<?php if ( 'bad' !== $tone ) : ?>
<ol class="bs-done-steps">
	<?php foreach ( array( $online ? __( 'Payment', 'bookstore' ) : __( 'Ordered', 'bookstore' ), __( 'Packed', 'bookstore' ), __( 'Sent', 'bookstore' ), __( 'Delivered', 'bookstore' ) ) as $i => $label ) : ?>
		<li class="<?php echo $i < $at ? 'is-done' : ( $i === $at ? 'is-now' : '' ); ?>"><i aria-hidden="true"></i><?php echo esc_html( $label ); ?></li>
	<?php endforeach; ?>
</ol>
<?php endif; ?>

<section class="bs-done-card">
	<h2><?php esc_html_e( 'Your books', 'bookstore' ); ?></h2>
	<ul class="bs-done-items">
		<?php foreach ( $order->get_items() as $item ) : $book = $item->get_product(); ?>
			<li>
				<?php echo $book ? wp_kses_post( $book->get_image( 'woocommerce_thumbnail', array( 'alt' => '' ) ) ) : ''; ?>
				<span><?php echo esc_html( $item->get_name() ); ?><small>&times; <?php echo (int) $item->get_quantity(); ?></small></span>
				<strong><?php echo wp_kses_post( $order->get_formatted_line_subtotal( $item ) ); ?></strong>
			</li>
		<?php endforeach; ?>
	</ul>
	<dl class="bs-done-sums">
		<dt><?php esc_html_e( 'Delivery', 'bookstore' ); ?></dt><dd><?php echo wp_kses_post( wc_price( $order->get_shipping_total(), array( 'currency' => $order->get_currency() ) ) ); ?></dd>
		<dt class="is-total"><?php esc_html_e( 'Total', 'bookstore' ); ?></dt><dd class="is-total"><?php echo wp_kses_post( $order->get_formatted_order_total() ); ?></dd>
	</dl>
</section>

<section class="bs-done-card">
	<h2><?php esc_html_e( 'Delivering to', 'bookstore' ); ?></h2>
	<?php
	$region = WC()->countries->get_states( 'ET' )[ $order->get_shipping_state() ] ?? '';
	$place  = implode( ', ', array_unique( array_filter( array( $order->get_shipping_address_1(), bookstore_am( $order->get_shipping_city() ), $region ) ) ) );
	?>
	<p><strong><?php echo esc_html( $order->get_formatted_billing_full_name() ); ?></strong><br><?php echo esc_html( $place ); ?><br><?php echo esc_html( $order->get_billing_phone() ); ?></p>
	<?php if ( $online && $order->get_meta( '_bs_pay_ref' ) ) : ?>
		<p class="bs-done-ref"><?php echo esc_html__( 'Transaction number', 'bookstore' ) . ': ' . esc_html( $order->get_meta( '_bs_pay_bankref' ) ?: $order->get_meta( '_bs_pay_ref' ) ); ?></p>
	<?php endif; ?>
</section>

<p class="bs-done-links">
	<a class="button" href="<?php echo esc_url( wc_get_account_endpoint_url( 'orders' ) ); ?>"><?php esc_html_e( 'My orders', 'bookstore' ); ?></a>
	<a class="bs-done-more" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Continue shopping', 'bookstore' ); ?></a>
</p>
<?php
// The books and address are shown above, so WooCommerce's own table is not repeated.
remove_action( 'woocommerce_thankyou', 'woocommerce_order_details_table', 10 );
do_action( 'woocommerce_thankyou_' . $order->get_payment_method(), $order->get_id() );
do_action( 'woocommerce_thankyou', $order->get_id() );
echo '</div>';
