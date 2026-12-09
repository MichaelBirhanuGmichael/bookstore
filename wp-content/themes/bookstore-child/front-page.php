<?php
/** Home: one wide tile per book (words on the left, cover on the right); a featured book comes first. */
get_header();
$books = wc_get_products( [ 'status' => 'publish', 'limit' => 12, 'orderby' => 'date', 'order' => 'DESC' ] );
$feat = null; $rest = [];
foreach ( $books as $b ) { if ( ! $feat && $b->is_featured() ) { $feat = $b; } else { $rest[] = $b; } }
if ( ! $feat && $rest ) { $feat = array_shift( $rest ); }
$bulk = get_page_by_path( 'bulk-orders' );
function bs_tile( $b, $class ) { ?>
	<article class="bs-tile <?php echo esc_attr( $class ); ?>">
		<div class="bs-tile-text">
			<h2><a href="<?php echo esc_url( $b->get_permalink() ); ?>"><?php echo esc_html( $b->get_name() ); ?></a></h2>
			<?php if ( $b->get_short_description() ) : ?><p class="bs-tile-meta"><?php echo nl2br( esc_html( wp_strip_all_tags( $b->get_short_description() ) ) ); ?></p><?php endif; ?>
			<?php if ( $b->get_description() ) : ?><p class="bs-tile-sub"><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $b->get_description() ), 45 ) ); ?></p><?php endif; ?>
			<p class="bs-tile-price"><?php echo wp_kses_post( $b->get_price_html() ); ?></p>
			<div class="bs-tile-actions">
				<a class="button" href="<?php echo esc_url( $b->get_permalink() ); ?>"><?php esc_html_e( 'Buy', 'bookstore' ); ?></a>
				<a class="bs-link" href="<?php echo esc_url( $b->get_permalink() ); ?>"><?php esc_html_e( 'Learn more', 'bookstore' ); ?> &rsaquo;</a>
			</div>
		</div>
		<a class="bs-tile-cover" href="<?php echo esc_url( $b->get_permalink() ); ?>" tabindex="-1" aria-hidden="true"><?php echo $b->get_image( 'large' ); // phpcs:ignore ?></a>
	</article>
<?php } ?>
<main id="main" class="site-main bs-home">
	<div class="col-full" id="books">
		<?php foreach ( array_filter( array_merge( [ $feat ], $rest ) ) as $b ) { bs_tile( $b, 'is-hero' ); } ?>

		<section class="bs-author" id="author">
			<h2><?php echo esc_html( sprintf( __( 'About %s', 'bookstore' ), bookstore_author() ) ); ?></h2>
			<p><?php esc_html_e( 'A few lines about the author go here: who they are, why they write, and what readers can expect from these books. The author can replace this text in the page editor.', 'bookstore' ); ?></p>
		</section>

		<ul class="bs-assure">
			<li><strong><?php esc_html_e( 'Printed books', 'bookstore' ); ?></strong><?php esc_html_e( 'Real paper copies, packed and sent by the author.', 'bookstore' ); ?></li>
			<li><strong><?php esc_html_e( 'Delivered to you', 'bookstore' ); ?></strong><?php esc_html_e( 'We deliver in Addis Ababa and to other parts of Ethiopia.', 'bookstore' ); ?></li>
			<li><strong><?php esc_html_e( 'Track your order', 'bookstore' ); ?></strong><?php esc_html_e( 'Sign in to see your orders, delivery updates and saved addresses.', 'bookstore' ); ?></li>
		</ul>

		<?php if ( $bulk ) : ?>
		<section class="bs-bulk">
			<div><h2><?php esc_html_e( 'Need many copies?', 'bookstore' ); ?></h2>
			<p><?php esc_html_e( 'Schools, churches, companies and book clubs: tell us how many you need and we will send a price.', 'bookstore' ); ?></p></div>
			<a class="button" href="<?php echo esc_url( get_permalink( $bulk ) ); ?>"><?php esc_html_e( 'Request a bulk quote', 'bookstore' ); ?></a>
		</section>
		<?php endif; ?>
	</div>
</main>
<?php get_footer();
