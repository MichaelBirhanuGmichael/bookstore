<?php
/**
 * Empty cart: friendly message and book suggestions.
 *
 * @package bookstore-child
 * @version 7.0.1
 */
defined( 'ABSPATH' ) || exit;

$books = wc_get_products( array( 'status' => 'publish', 'limit' => 8, 'orderby' => 'date', 'order' => 'DESC' ) );
?>
<div class="bs-empty-cart">
	<div class="bs-empty-intro">
		<span class="bs-empty-icon" aria-hidden="true"><span class="bs-cart-icon"></span></span>
		<div>
			<h2><?php esc_html_e( 'Your cart is empty', 'bookstore' ); ?></h2>
			<p><?php esc_html_e( 'Pick a book and it will wait for you here. Printed copies, delivered to your door across Ethiopia.', 'bookstore' ); ?></p>
		</div>
	</div>

	<?php if ( $books ) : ?>
		<section class="bs-suggest" aria-labelledby="bs-suggest-h">
			<h3 id="bs-suggest-h"><?php esc_html_e( 'Books to start with', 'bookstore' ); ?></h3>
			<div class="bs-suggest-row">
				<?php foreach ( $books as $b ) : ?>
					<a class="bs-suggest-card" href="<?php echo esc_url( get_permalink( $b->get_id() ) ); ?>">
						<span class="bs-suggest-cover"><?php echo $b->get_image( 'woocommerce_thumbnail' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<span class="bs-suggest-title"><?php echo esc_html( $b->get_name() ); ?></span>
						<span class="bs-suggest-price"><?php echo wp_kses_post( $b->get_price_html() ); ?></span>
					</a>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endif; ?>
</div>
