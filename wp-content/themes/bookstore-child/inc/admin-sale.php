<?php
/**
 * Run a sale: take a percentage off several books at once, and end it again. Normal prices are never changed.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/* Whole birr, so customers never see odd cents. Same rounding as the on-screen preview. */
function bookstore_discounted( $price, $percent ) { return (string) round( (float) $price * ( 100 - $percent ) / 100 ); }

function bookstore_set_sale( $book, $sale ) {
	$book->set_sale_price( $sale );
	$book->set_date_on_sale_from( '' ); // starts now and runs until ended
	$book->set_date_on_sale_to( '' );
	$book->save();
}

function bookstore_sale_page() {
	$books = wc_get_products( array( 'limit' => -1, 'status' => 'publish', 'type' => 'simple', 'orderby' => 'title', 'order' => 'ASC' ) );
	$books = array_filter( $books, function ( $b ) { return '' !== $b->get_regular_price(); } );
	?>
	<div class="wrap bs-page bs-form-page">
		<?php bookstore_crumbs( array( array( __( 'Books', 'bookstore' ), bookstore_books_url() ), array( __( 'Run a sale', 'bookstore' ), '' ) ) ); ?>
		<header class="bs-head"><div><p class="bs-date"><?php esc_html_e( 'Several books at once', 'bookstore' ); ?></p><h1><?php esc_html_e( 'Run a sale', 'bookstore' ); ?></h1></div></header>
		<hr class="wp-header-end">
		<?php if ( isset( $_GET['done'] ) ) : $n = (int) $_GET['done']; ?>
			<div class="notice notice-success" role="status"><p><?php echo esc_html( 'end' === ( $_GET['did'] ?? '' ) ? sprintf( /* translators: %d: books */ _n( 'Sale ended on %d book.', 'Sale ended on %d books.', $n, 'bookstore' ), $n ) : sprintf( /* translators: %d: books */ _n( '%d book is now on sale.', '%d books are now on sale.', $n, 'bookstore' ), $n ) ); ?></p></div>
		<?php endif; ?>
		<?php if ( isset( $_GET['none'] ) ) : ?><div class="notice notice-error" role="alert"><p><?php esc_html_e( 'Tick at least one book and choose a discount from 1% to 90%.', 'bookstore' ); ?></p></div><?php endif; ?>

		<?php if ( ! $books ) : ?>
			<section class="bs-card"><p class="bs-empty"><?php esc_html_e( 'Put a book with a price in the shop first.', 'bookstore' ); ?></p></section>
		<?php else : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bs_sale">
			<?php wp_nonce_field( 'bs_sale' ); ?>
			<section class="bs-card">
				<div class="bs-card-head"><h2><?php esc_html_e( 'How much off?', 'bookstore' ); ?></h2></div>
				<div class="bs-chips">
					<?php foreach ( array( 10, 20, 30, 50 ) as $p ) : ?><button type="button" class="bs-chip" data-percent="<?php echo (int) $p; ?>" aria-pressed="<?php echo 10 === $p ? 'true' : 'false'; ?>"><?php echo (int) $p; ?>%</button><?php endforeach; ?>
					<label class="bs-percent" for="bs-percent"><input type="number" id="bs-percent" name="percent" min="1" max="90" step="1" value="10" inputmode="numeric"><span><?php esc_html_e( '% off', 'bookstore' ); ?></span></label>
				</div>
			</section>
			<section class="bs-card">
				<div class="bs-card-head"><h2><?php esc_html_e( 'Which books?', 'bookstore' ); ?></h2><label class="bs-all"><input type="checkbox" id="bs-all" checked> <?php esc_html_e( 'All', 'bookstore' ); ?></label></div>
				<ul class="bs-pick">
					<?php foreach ( $books as $b ) : ?>
						<li><label>
							<input type="checkbox" name="books[]" value="<?php echo (int) $b->get_id(); ?>" checked>
							<span class="bs-main"><strong><?php echo esc_html( $b->get_name() ); ?></strong>
								<small><?php echo esc_html( $b->is_on_sale() ? sprintf( /* translators: 1: sale price 2: normal price */ __( 'On sale now: %1$s instead of %2$s', 'bookstore' ), bookstore_money( (float) $b->get_sale_price() ), bookstore_money( (float) $b->get_regular_price() ) ) : sprintf( /* translators: %s: price */ __( 'Price %s', 'bookstore' ), bookstore_money( (float) $b->get_regular_price() ) ) ); ?></small></span>
							<span class="bs-new" data-price="<?php echo esc_attr( $b->get_regular_price() ); ?>"></span>
						</label></li>
					<?php endforeach; ?>
				</ul>
			</section>
			<div class="bs-actions bs-sale-actions">
				<button class="bs-btn is-primary" name="do" value="start"><?php esc_html_e( 'Start sale', 'bookstore' ); ?></button>
				<button class="bs-btn" name="do" value="end" formnovalidate><?php esc_html_e( 'End sale', 'bookstore' ); ?></button>
			</div>
		</form>
		<script>
		(function () {
			var percent = document.getElementById('bs-percent'), all = document.getElementById('bs-all');
			var boxes = document.querySelectorAll('.bs-pick input'), chips = document.querySelectorAll('.bs-chip');
			function paint() {
				var p = Number(percent.value);
				document.querySelectorAll('.bs-new').forEach(function (el) {
					var on = el.closest('li').querySelector('input').checked && p >= 1 && p <= 90;
					el.textContent = on ? 'Br ' + Math.round(Number(el.dataset.price) * (100 - p) / 100).toLocaleString() : '';
				});
				chips.forEach(function (c) { c.setAttribute('aria-pressed', Number(c.dataset.percent) === p); });
			}
			chips.forEach(function (c) { c.addEventListener('click', function () { percent.value = c.dataset.percent; paint(); }); });
			percent.addEventListener('input', paint);
			all.addEventListener('change', function () { boxes.forEach(function (b) { b.checked = all.checked; }); paint(); });
			boxes.forEach(function (b) { b.addEventListener('change', function () { all.checked = Array.prototype.every.call(boxes, function (x) { return x.checked; }); paint(); }); });
			paint();
		})();
		</script>
		<?php endif; ?>
	</div>
	<?php
}

add_action( 'admin_post_bs_sale', function () {
	check_admin_referer( 'bs_sale' );
	if ( ! current_user_can( 'edit_products' ) || ! current_user_can( 'publish_products' ) ) { wp_die( esc_html__( 'You cannot change prices.', 'bookstore' ) ); }
	$end     = 'end' === ( $_POST['do'] ?? '' );
	$percent = (int) ( $_POST['percent'] ?? 0 );
	$ids     = array_map( 'intval', (array) ( $_POST['books'] ?? array() ) );
	if ( ! $ids || ( ! $end && ( $percent < 1 || $percent > 90 ) ) ) {
		wp_safe_redirect( bookstore_books_url( array( 'sale' => 1, 'none' => 1 ) ) );
		exit;
	}
	$done = 0;
	foreach ( $ids as $id ) {
		$book = wc_get_product( $id );
		if ( ! $book || ! $book->is_type( 'simple' ) || ! current_user_can( 'edit_post', $id ) || '' === $book->get_regular_price() ) { continue; }
		if ( $end ) {
			if ( '' === $book->get_sale_price( 'edit' ) ) { continue; }
			bookstore_set_sale( $book, '' );
		} else {
			$sale = bookstore_discounted( $book->get_regular_price(), $percent );
			if ( (float) $sale >= (float) $book->get_regular_price() ) { continue; }
			bookstore_set_sale( $book, $sale );
		}
		$done++;
	}
	wp_safe_redirect( bookstore_books_url( array( 'sale' => 1, 'done' => $done, 'did' => $end ? 'end' : 'start' ) ) );
	exit;
} );
