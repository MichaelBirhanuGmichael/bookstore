<?php
/**
 * Empty cart.
 *
 * @package bookstore-child
 * @version 7.0.1
 */
defined( 'ABSPATH' ) || exit;
?>
<div class="bs-empty">
	<span class="bs-empty-icon" aria-hidden="true"><span class="bs-cart-icon"></span></span>
	<h2><?php esc_html_e( 'Your cart is empty', 'bookstore' ); ?></h2>
	<p><?php esc_html_e( 'Pick a book and it will wait for you here.', 'bookstore' ); ?></p>
	<a class="button" href="<?php echo esc_url( home_url( '/#books' ) ); ?>"><?php esc_html_e( 'Browse books', 'bookstore' ); ?></a>
</div>
