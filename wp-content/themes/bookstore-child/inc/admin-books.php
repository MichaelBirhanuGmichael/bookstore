<?php
/**
 * Books: a list like the Orders page, and a one-screen form to add or edit a book.
 * Everything is saved through WooCommerce, and the full WooCommerce editor stays one click away.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function bookstore_books_url( $args = array() ) { return add_query_arg( $args, admin_url( 'admin.php?page=bookstore-books' ) ); }

add_action( 'admin_menu', function () {
	add_menu_page( __( 'Books', 'bookstore' ), __( 'Books', 'bookstore' ), 'edit_products', 'bookstore-books', 'bookstore_page_books', 'dashicons-book-alt', 3 );
}, 20 );

/* ---------- WooCommerce's own product screens lead here ---------- */
add_action( 'load-edit.php', function () {
	if ( ! bookstore_simple_admin() || 'product' !== ( $_GET['post_type'] ?? '' ) ) { return; }
	if ( ! empty( $_GET['action'] ) && '-1' !== $_GET['action'] ) { return; } // bulk actions still run
	$args = array();
	foreach ( array( 'trashed', 'untrashed' ) as $key ) {
		if ( ! empty( $_GET[ $key ] ) ) { $args[ $key ] = (int) $_GET[ $key ]; }
	}
	if ( ! empty( $_GET['ids'] ) ) { $args['ids'] = (int) $_GET['ids']; }
	wp_safe_redirect( bookstore_books_url( $args ) );
	exit;
} );
add_action( 'load-post-new.php', function () {
	if ( bookstore_simple_admin() && 'product' === ( $_GET['post_type'] ?? '' ) ) { wp_safe_redirect( bookstore_books_url( array( 'book' => 'new' ) ) ); exit; }
} );
add_action( 'load-post.php', function () {
	if ( ! bookstore_simple_admin() || 'GET' !== $_SERVER['REQUEST_METHOD'] || 'edit' !== ( $_GET['action'] ?? '' ) || isset( $_GET['bs_full'] ) || isset( $_GET['message'] ) ) { return; }
	$product = wc_get_product( (int) ( $_GET['post'] ?? 0 ) );
	if ( $product && $product->is_type( 'simple' ) ) { wp_safe_redirect( bookstore_books_url( array( 'book' => $product->get_id() ) ) ); exit; }
} );

function bookstore_page_books() {
	if ( isset( $_GET['sale'] ) ) { bookstore_sale_page(); return; }
	if ( isset( $_GET['cats'] ) ) { bookstore_categories_page(); return; }
	if ( isset( $_GET['book'] ) ) { bookstore_book_form( sanitize_text_field( wp_unslash( $_GET['book'] ) ) ); } else { bookstore_book_list(); }
}

/* ---------- List ---------- */
function bookstore_book_list() {
	$tabs = array( '' => __( 'All', 'bookstore' ), 'publish' => __( 'In the shop', 'bookstore' ), 'draft' => __( 'Drafts', 'bookstore' ), 'trash' => __( 'Trash', 'bookstore' ) );
	$status = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : '';
	if ( ! isset( $tabs[ $status ] ) ) { $status = ''; }
	$q      = isset( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : '';
	$paged  = max( 1, isset( $_GET['paged'] ) ? (int) $_GET['paged'] : 1 );
	$query  = new WP_Query( array( 'post_type' => 'product', 'post_status' => $status ? $status : array( 'publish', 'draft', 'pending', 'private', 'future' ), 's' => $q, 'posts_per_page' => 20, 'paged' => $paged, 'orderby' => 'date', 'order' => 'DESC', 'fields' => 'ids' ) );
	$counts = (array) wp_count_posts( 'product' );
	$all    = 0;
	foreach ( array( 'publish', 'draft', 'pending', 'private', 'future' ) as $key ) { $all += (int) ( $counts[ $key ] ?? 0 ); }
	$low    = (int) get_option( 'woocommerce_notify_low_stock_amount', 2 );
	?>
	<div class="wrap bs-page">
		<header class="bs-head">
			<div>
				<p class="bs-date"><?php echo esc_html( sprintf( /* translators: %d: books */ _n( '%d book', '%d books', $query->found_posts, 'bookstore' ), $query->found_posts ) ); ?></p>
				<h1><?php esc_html_e( 'Books', 'bookstore' ); ?></h1>
			</div>
			<div class="bs-actions">
				<form class="bs-search" method="get" role="search">
					<input type="hidden" name="page" value="bookstore-books">
					<?php if ( $status ) : ?><input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>"><?php endif; ?>
					<label class="screen-reader-text" for="bs-q"><?php esc_html_e( 'Search books', 'bookstore' ); ?></label>
					<input type="search" id="bs-q" name="s" value="<?php echo esc_attr( $q ); ?>" placeholder="<?php esc_attr_e( 'Book title', 'bookstore' ); ?>">
					<button class="bs-btn"><?php esc_html_e( 'Search', 'bookstore' ); ?></button>
				</form>
				<a class="bs-btn" href="<?php echo esc_url( bookstore_cats_url() ); ?>"><?php esc_html_e( 'Categories', 'bookstore' ); ?></a>
				<a class="bs-btn" href="<?php echo esc_url( bookstore_books_url( array( 'sale' => 1 ) ) ); ?>"><?php esc_html_e( 'Run a sale', 'bookstore' ); ?></a>
				<a class="bs-btn is-primary" href="<?php echo esc_url( bookstore_books_url( array( 'book' => 'new' ) ) ); ?>"><?php esc_html_e( 'Add a book', 'bookstore' ); ?></a>
			</div>
		</header>
		<hr class="wp-header-end">
		<?php if ( ! empty( $_GET['trashed'] ) && ! empty( $_GET['ids'] ) ) : $id = (int) $_GET['ids']; ?>
			<div class="notice notice-success"><p><?php esc_html_e( 'Book moved to the trash.', 'bookstore' ); ?> <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'post.php?action=untrash&post=' . $id ), 'untrash-post_' . $id ) ); ?>"><?php esc_html_e( 'Undo', 'bookstore' ); ?></a></p></div>
		<?php endif; ?>

		<nav class="bs-segment bs-tabs" aria-label="<?php esc_attr_e( 'Show', 'bookstore' ); ?>">
			<?php foreach ( $tabs as $key => $label ) : $n = $key ? (int) ( $counts[ $key ] ?? 0 ) : $all; ?>
				<a href="<?php echo esc_url( bookstore_books_url( $key ? array( 'status' => $key ) : array() ) ); ?>"<?php echo $key === $status ? ' class="is-on" aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?><span><?php echo esc_html( number_format_i18n( $n ) ); ?></span></a>
			<?php endforeach; ?>
		</nav>

		<section class="bs-card bs-orders">
			<?php if ( ! $query->posts ) : ?>
				<div class="bs-blank">
					<strong><?php echo esc_html( '' !== $q ? __( 'No book matches that search', 'bookstore' ) : __( 'No books here', 'bookstore' ) ); ?></strong>
					<a class="bs-btn" href="<?php echo esc_url( bookstore_books_url( '' !== $q || $status ? array() : array( 'book' => 'new' ) ) ); ?>"><?php echo esc_html( '' !== $q || $status ? __( 'Show all books', 'bookstore' ) : __( 'Add your first book', 'bookstore' ) ); ?></a>
				</div>
			<?php else : ?>
				<div class="bs-order bs-book bs-order-head" aria-hidden="true">
					<span></span><span><?php esc_html_e( 'Book', 'bookstore' ); ?></span><span class="num"><?php esc_html_e( 'Price', 'bookstore' ); ?></span>
					<span><?php esc_html_e( 'Stock', 'bookstore' ); ?></span><span class="num"><?php esc_html_e( 'Sold', 'bookstore' ); ?></span><span></span>
				</div>
				<ul>
					<?php foreach ( $query->posts as $id ) :
						$book = wc_get_product( $id );
						if ( ! $book ) { continue; }
						$trashed = 'trash' === $book->get_status();
						$edit    = $book->is_type( 'simple' ) ? bookstore_books_url( array( 'book' => $id ) ) : admin_url( 'post.php?action=edit&bs_full=1&post=' . $id );
						$title   = $book->get_name() ?: __( 'Untitled book', 'bookstore' );
						$qty     = $book->get_manage_stock() ? $book->get_stock_quantity() : null;
						if ( ! $book->is_in_stock() ) { $tag = array( 'out', __( 'Sold out', 'bookstore' ) ); }
						elseif ( null !== $qty && $qty <= $low ) { $tag = array( 'low', sprintf( /* translators: %d: copies */ __( 'Low: %d left', 'bookstore' ), $qty ) ); }
						else { $tag = array( 'ok', null === $qty ? __( 'In stock', 'bookstore' ) : sprintf( /* translators: %d: copies */ __( '%d left', 'bookstore' ), $qty ) ); }
						$cats = wp_get_post_terms( $id, 'product_cat', array( 'fields' => 'names' ) );
						?>
						<li class="bs-order bs-book">
							<div class="bs-thumb" aria-hidden="true"><?php echo $book->get_image( 'woocommerce_thumbnail', array( 'class' => 'bs-cover', 'alt' => '' ) ); // phpcs:ignore -- escaped by WooCommerce and the theme ?></div>
							<div>
								<?php if ( $trashed ) : ?><strong class="bs-order-name"><?php echo esc_html( $title ); ?></strong>
								<?php else : ?><a class="bs-order-name" href="<?php echo esc_url( $edit ); ?>"><?php echo esc_html( $title ); ?></a><?php endif; ?>
								<small><?php echo esc_html( implode( ' · ', array_filter( array( 'draft' === $book->get_status() ? __( 'Draft, not in the shop', 'bookstore' ) : '', is_wp_error( $cats ) ? '' : implode( ', ', array_diff( $cats, array( 'Uncategorized' ) ) ) ) ) ) ); ?></small>
							</div>
							<div class="num">
								<strong><?php echo '' === $book->get_price() ? '&ndash;' : esc_html( bookstore_money( (float) $book->get_price() ) ); ?></strong>
								<?php if ( $book->is_on_sale() ) : ?><small><del><?php echo esc_html( bookstore_money( (float) $book->get_regular_price() ) ); ?></del></small><?php endif; ?>
							</div>
							<div><span class="bs-pill k-<?php echo esc_attr( $tag[0] ); ?>"><?php echo esc_html( $tag[1] ); ?></span></div>
							<div class="num"><?php echo (int) $book->get_total_sales(); ?></div>
							<div class="bs-row-acts">
								<?php if ( $trashed ) : ?>
									<a class="bs-btn" href="<?php echo esc_url( wp_nonce_url( admin_url( 'post.php?action=untrash&post=' . $id ), 'untrash-post_' . $id ) ); ?>"><?php esc_html_e( 'Restore', 'bookstore' ); ?></a>
								<?php else : ?>
									<span class="bs-chevron" aria-hidden="true">&rsaquo;</span>
								<?php endif; ?>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
		<?php if ( $query->max_num_pages > 1 ) : ?>
			<nav class="bs-pages"><?php echo wp_kses_post( paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $paged, 'total' => $query->max_num_pages ) ) ); ?></nav>
		<?php endif; ?>
	</div>
	<?php
}

/* ---------- Add / edit ---------- */
function bookstore_book_form( $which ) {
	$book = 'new' === $which ? new WC_Product_Simple() : wc_get_product( (int) $which );
	if ( ! $book || ! $book->is_type( 'simple' ) || ( $book->get_id() && ! current_user_can( 'edit_post', $book->get_id() ) ) ) {
		echo '<div class="wrap bs-page"><p>' . esc_html__( 'That book cannot be edited here.', 'bookstore' ) . ' <a href="' . esc_url( bookstore_books_url() ) . '">' . esc_html__( 'Back to books', 'bookstore' ) . '</a></p></div>';
		return;
	}
	$id   = $book->get_id();
	$live = 'publish' === $book->get_status() && $id;
	$v    = array(
		'title'   => $book->get_name( 'edit' ),
		'summary' => $book->get_short_description( 'edit' ),
		'story'   => $book->get_description( 'edit' ),
		'price'   => $book->get_regular_price( 'edit' ),
		'sale'    => $book->get_sale_price( 'edit' ),
		'stock'   => $id ? ( $book->get_manage_stock( 'edit' ) ? $book->get_stock_quantity( 'edit' ) : '' ) : '',
		'image'   => (int) $book->get_image_id( 'edit' ),
		'cats'    => $book->get_category_ids( 'edit' ),
	);
	foreach ( array( 'summary', 'story' ) as $k ) { // the old editor can leave empty tags behind
		if ( '' === trim( wp_strip_all_tags( $v[ $k ] ) ) && false === stripos( $v[ $k ], '<img' ) ) { $v[ $k ] = ''; }
	}
	$key  = 'bs_book_' . get_current_user_id();
	$back = get_transient( $key ); // what the author typed, if saving failed
	$errors = array();
	if ( $back && isset( $_GET['failed'] ) ) { $v = array_merge( $v, $back['values'] ); $errors = $back['errors']; delete_transient( $key ); }
	$image = $v['image'] ? wp_get_attachment_image_url( $v['image'], 'medium' ) : '';
	$cats  = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
	?>
	<div class="wrap bs-page bs-form-page">
		<?php bookstore_crumbs( array( array( __( 'Books', 'bookstore' ), bookstore_list_url( 'bookstore-books' ) ), array( $id ? ( $book->get_name() ?: __( 'Untitled book', 'bookstore' ) ) : __( 'Add a book', 'bookstore' ), '' ) ) ); ?>
		<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bs_save_book">
			<input type="hidden" name="book_id" value="<?php echo (int) $id; ?>">
			<?php wp_nonce_field( 'bs_save_book_' . $id ); ?>
			<header class="bs-head">
				<div>
					<p class="bs-date"><?php echo esc_html( ! $id ? __( 'New', 'bookstore' ) : ( $live ? __( 'In the shop', 'bookstore' ) : __( 'Draft, not in the shop', 'bookstore' ) ) ); ?></p>
					<h1><?php echo esc_html( $id ? ( $book->get_name() ?: __( 'Untitled book', 'bookstore' ) ) : __( 'Add a book', 'bookstore' ) ); ?></h1>
				</div>
				<div class="bs-actions">
					<?php if ( $live ) : ?>
						<a class="bs-btn" href="<?php echo esc_url( get_permalink( $id ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View', 'bookstore' ); ?></a>
						<button class="bs-btn" name="save" value="draft"><?php esc_html_e( 'Hide from shop', 'bookstore' ); ?></button>
						<button class="bs-btn is-primary" name="save" value="publish"><?php esc_html_e( 'Save changes', 'bookstore' ); ?></button>
					<?php else : ?>
						<button class="bs-btn" name="save" value="draft"><?php esc_html_e( 'Save draft', 'bookstore' ); ?></button>
						<button class="bs-btn is-primary" name="save" value="publish"><?php esc_html_e( 'Put in shop', 'bookstore' ); ?></button>
					<?php endif; ?>
				</div>
			</header>
			<hr class="wp-header-end">
			<?php if ( isset( $_GET['saved'] ) ) : ?><div class="notice notice-success" role="status"><p><?php esc_html_e( 'Saved.', 'bookstore' ); ?></p></div><?php endif; ?>
			<?php if ( $errors ) : ?><div class="notice notice-error" role="alert"><p><?php echo esc_html( implode( ' ', $errors ) ); ?></p></div><?php endif; ?>

			<div class="bs-form">
				<div>
					<section class="bs-card">
						<label class="bs-field" for="bs-title"><span><?php esc_html_e( 'Title', 'bookstore' ); ?></span>
							<input type="text" id="bs-title" name="title" value="<?php echo esc_attr( $v['title'] ); ?>" required></label>
						<label class="bs-field" for="bs-summary"><span><?php esc_html_e( 'Short summary', 'bookstore' ); ?></span>
							<textarea id="bs-summary" name="summary" rows="3"><?php echo esc_textarea( $v['summary'] ); ?></textarea>
							<small><?php esc_html_e( 'One or two lines, shown next to the price.', 'bookstore' ); ?></small></label>
						<label class="bs-field" for="bs-story"><span><?php esc_html_e( 'About the book', 'bookstore' ); ?></span>
							<textarea id="bs-story" name="story" rows="10"><?php echo esc_textarea( $v['story'] ); ?></textarea></label>
					</section>
					<section class="bs-card">
						<div class="bs-card-head"><h2><?php esc_html_e( 'Price and stock', 'bookstore' ); ?></h2></div>
						<div class="bs-fields">
							<label class="bs-field" for="bs-price"><span><?php esc_html_e( 'Price (Br)', 'bookstore' ); ?></span>
								<input type="number" id="bs-price" name="price" min="0" step="0.01" inputmode="decimal" value="<?php echo esc_attr( $v['price'] ); ?>"></label>
							<label class="bs-field" for="bs-stock"><span><?php esc_html_e( 'Copies in stock', 'bookstore' ); ?></span>
								<input type="number" id="bs-stock" name="stock" min="0" step="1" inputmode="numeric" value="<?php echo esc_attr( $v['stock'] ); ?>">
								<small><?php esc_html_e( 'Leave empty to stop counting.', 'bookstore' ); ?></small></label>
						</div>
						<?php $on = '' !== (string) $v['sale']; ?>
						<label class="bs-switch"><input type="checkbox" id="bs-onsale" name="on_sale" value="1"<?php checked( $on ); ?>><i aria-hidden="true"></i><span><?php esc_html_e( 'On sale', 'bookstore' ); ?></span></label>
						<div id="bs-salebox"<?php echo $on ? '' : ' hidden'; ?>>
							<div class="bs-chips">
								<?php foreach ( array( 10, 20, 30 ) as $p ) : ?><button type="button" class="bs-chip" data-percent="<?php echo (int) $p; ?>" aria-pressed="false"><?php echo esc_html( sprintf( /* translators: %d: percent */ __( '%d%% off', 'bookstore' ), $p ) ); ?></button><?php endforeach; ?>
								<label class="bs-percent" for="bs-sale"><span><?php esc_html_e( 'or sell for Br', 'bookstore' ); ?></span><input type="number" id="bs-sale" name="sale" min="0" step="0.01" inputmode="decimal" value="<?php echo esc_attr( $v['sale'] ); ?>"></label>
							</div>
							<p class="bs-paynote" id="bs-result" role="status"></p>
						</div>
					</section>
				</div>
				<div>
					<section class="bs-card">
						<div class="bs-card-head"><h2><?php esc_html_e( 'Cover', 'bookstore' ); ?></h2></div>
						<input type="hidden" id="bs-image" name="image" value="<?php echo (int) $v['image']; ?>">
						<input type="file" class="screen-reader-text" id="bs-file" name="cover_file" accept="image/jpeg,image/png,image/webp">
						<label class="bs-drop" id="bs-drop" for="bs-file">
							<img id="bs-preview" src="<?php echo esc_url( (string) $image ); ?>" alt="<?php esc_attr_e( 'Cover', 'bookstore' ); ?>"<?php echo $image ? '' : ' hidden'; ?>>
							<span id="bs-hint"<?php echo $image ? ' hidden' : ''; ?>><strong><?php esc_html_e( 'Add a cover', 'bookstore' ); ?></strong><small><?php esc_html_e( 'Click, or drop a picture here', 'bookstore' ); ?></small></span>
						</label>
						<div class="bs-contact">
							<label class="bs-btn" for="bs-file" id="bs-change"<?php echo $image ? '' : ' hidden'; ?>><?php esc_html_e( 'Change', 'bookstore' ); ?></label>
							<button type="button" class="bs-btn" id="bs-remove"<?php echo $image ? '' : ' hidden'; ?>><?php esc_html_e( 'Remove', 'bookstore' ); ?></button>
						</div>
						<small class="bs-note"><?php esc_html_e( 'JPG, PNG or WebP. A tall picture fits best.', 'bookstore' ); ?></small>
					</section>
					<section class="bs-card">
						<div class="bs-card-head"><h2><?php esc_html_e( 'Category', 'bookstore' ); ?></h2></div>
						<div class="bs-checks">
							<?php foreach ( is_wp_error( $cats ) ? array() : $cats as $cat ) : if ( 'uncategorized' === $cat->slug ) { continue; } ?>
								<label><input type="checkbox" name="cats[]" value="<?php echo (int) $cat->term_id; ?>"<?php checked( in_array( $cat->term_id, $v['cats'], true ) ); ?>> <?php echo esc_html( $cat->name ); ?></label>
							<?php endforeach; ?>
						</div>
						<label class="bs-field" for="bs-newcat"><span><?php esc_html_e( 'New category', 'bookstore' ); ?></span>
							<input type="text" id="bs-newcat" name="newcat"></label>
					</section>
					<?php if ( $id ) : ?>
						<p class="bs-more">
							<a href="<?php echo esc_url( admin_url( 'post.php?action=edit&bs_full=1&post=' . $id ) ); ?>"><?php esc_html_e( 'More options', 'bookstore' ); ?></a>
							<a class="is-danger" href="<?php echo esc_url( get_delete_post_link( $id ) ); ?>"><?php esc_html_e( 'Move to trash', 'bookstore' ); ?></a>
						</p>
					<?php endif; ?>
				</div>
			</div>
		</form>
	</div>
	<script>
	(function () {
		var $ = function (id) { return document.getElementById(id); }, file = $('bs-file'), drop = $('bs-drop');
		function show(url) { $('bs-preview').src = url; $('bs-preview').hidden = !url; $('bs-hint').hidden = !!url; $('bs-change').hidden = !url; $('bs-remove').hidden = !url; }
		file.addEventListener('change', function () { if (file.files[0]) { show(URL.createObjectURL(file.files[0])); } });
		['dragenter', 'dragover'].forEach(function (n) { drop.addEventListener(n, function (e) { e.preventDefault(); drop.classList.add('is-over'); }); });
		['dragleave', 'drop'].forEach(function (n) { drop.addEventListener(n, function (e) { e.preventDefault(); drop.classList.remove('is-over'); }); });
		drop.addEventListener('drop', function (e) {
			var f = e.dataTransfer.files[0];
			if (f && /^image\/(jpeg|png|webp)$/.test(f.type)) { file.files = e.dataTransfer.files; show(URL.createObjectURL(f)); }
		});
		$('bs-remove').addEventListener('click', function () { file.value = ''; $('bs-image').value = 0; show(''); });

		var price = $('bs-price'), sale = $('bs-sale'), onsale = $('bs-onsale'), chips = document.querySelectorAll('.bs-chip');
		var money = function (n) { return 'Br ' + n.toLocaleString(); };
		function tell() {
			var p = Number(price.value), s = Number(sale.value), ok = p > 0 && sale.value !== '' && s < p;
			$('bs-salebox').hidden = !onsale.checked;
			$('bs-result').textContent = !p ? 'Enter the price first.' : sale.value === '' ? 'Choose a discount.' : ok ? 'Customers pay ' + money(s) + ' instead of ' + money(p) + '.' : 'This must be lower than ' + money(p) + '.';
			chips.forEach(function (c) { c.setAttribute('aria-pressed', ok && s === Math.round(p * (100 - c.dataset.percent) / 100)); });
		}
		chips.forEach(function (c) { c.addEventListener('click', function () { if (Number(price.value) > 0) { sale.value = Math.round(Number(price.value) * (100 - c.dataset.percent) / 100); tell(); } else { price.focus(); } }); });
		[price, sale].forEach(function (el) { el.addEventListener('input', tell); });
		onsale.addEventListener('change', tell);
		tell();
	})();
	</script>
	<?php
}

add_action( 'admin_post_bs_save_book', function () {
	$id = (int) ( $_POST['book_id'] ?? 0 );
	check_admin_referer( 'bs_save_book_' . $id );
	if ( ! current_user_can( 'edit_products' ) || ( $id && ! current_user_can( 'edit_post', $id ) ) ) { wp_die( esc_html__( 'You cannot edit this book.', 'bookstore' ) ); }
	$book = $id ? wc_get_product( $id ) : new WC_Product_Simple();
	if ( ! $book || ! $book->is_type( 'simple' ) ) { wp_die( esc_html__( 'That book cannot be edited here.', 'bookstore' ) ); }

	$in     = wp_unslash( $_POST );
	$values = array(
		'title'   => sanitize_text_field( $in['title'] ?? '' ),
		'summary' => wp_kses_post( $in['summary'] ?? '' ),
		'story'   => wp_kses_post( $in['story'] ?? '' ),
		'price'   => trim( (string) ( $in['price'] ?? '' ) ),
		'sale'    => empty( $in['on_sale'] ) ? '' : trim( (string) ( $in['sale'] ?? '' ) ),
		'stock'   => trim( (string) ( $in['stock'] ?? '' ) ),
		'image'   => (int) ( $in['image'] ?? 0 ),
		'cats'    => array_map( 'intval', (array) ( $in['cats'] ?? array() ) ),
	);
	$publish = 'publish' === ( $in['save'] ?? '' ) && current_user_can( 'publish_products' );

	$errors = array();
	if ( '' === $values['title'] ) { $errors[] = __( 'Give the book a title.', 'bookstore' ); }
	foreach ( array( 'price', 'sale', 'stock' ) as $k ) {
		if ( '' !== $values[ $k ] && ( ! is_numeric( $values[ $k ] ) || $values[ $k ] < 0 ) ) { $errors[] = __( 'Price and stock must be numbers, zero or more.', 'bookstore' ); break; }
	}
	if ( $publish && '' === $values['price'] ) { $errors[] = __( 'Add a price before putting the book in the shop.', 'bookstore' ); }
	if ( ! empty( $in['on_sale'] ) && '' === $values['sale'] ) { $errors[] = __( 'Choose a discount, or switch "On sale" off.', 'bookstore' ); }
	if ( '' !== $values['sale'] && (float) $values['sale'] >= (float) $values['price'] ) { $errors[] = __( 'The sale price must be lower than the price.', 'bookstore' ); }
	$upload = ! empty( $_FILES['cover_file']['name'] );
	if ( ! $errors && $upload ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		$new = current_user_can( 'upload_files' )
			? media_handle_upload( 'cover_file', 0, array(), array( 'test_form' => false, 'mimes' => array( 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' ) ) )
			: new WP_Error( 'denied', __( 'You cannot upload pictures.', 'bookstore' ) );
		if ( is_wp_error( $new ) ) { $errors[] = __( 'The cover was not uploaded:', 'bookstore' ) . ' ' . $new->get_error_message(); }
		else { $values['image'] = (int) $new; }
	} elseif ( $errors && $upload ) {
		$errors[] = __( 'Then choose the cover again.', 'bookstore' );
	}
	if ( $errors ) {
		set_transient( 'bs_book_' . get_current_user_id(), array( 'values' => $values, 'errors' => $errors ), 10 * MINUTE_IN_SECONDS );
		wp_safe_redirect( bookstore_books_url( array( 'book' => $id ? $id : 'new', 'failed' => 1 ) ) );
		exit;
	}

	$newcat = sanitize_text_field( $in['newcat'] ?? '' );
	if ( '' !== $newcat && current_user_can( 'manage_product_terms' ) ) {
		$term = term_exists( $newcat, 'product_cat' ) ?: wp_insert_term( $newcat, 'product_cat' );
		if ( ! is_wp_error( $term ) ) { $values['cats'][] = (int) $term['term_id']; }
	}

	$book->set_name( $values['title'] );
	$book->set_short_description( $values['summary'] );
	$book->set_description( $values['story'] );
	$book->set_regular_price( $values['price'] );
	if ( (string) $book->get_sale_price( 'edit' ) !== $values['sale'] ) {
		$book->set_date_on_sale_from( '' ); // a new sale starts now and runs until switched off
		$book->set_date_on_sale_to( '' );
	}
	$book->set_sale_price( $values['sale'] );
	$book->set_manage_stock( '' !== $values['stock'] );
	if ( '' !== $values['stock'] ) {
		$book->set_stock_quantity( (int) $values['stock'] );
		$book->set_stock_status( (int) $values['stock'] > 0 ? 'instock' : 'outofstock' );
	}
	$book->set_image_id( $values['image'] && wp_attachment_is_image( $values['image'] ) ? $values['image'] : 0 );
	$book->set_category_ids( array_unique( $values['cats'] ) );
	$book->set_status( $publish ? 'publish' : 'draft' );
	wp_safe_redirect( bookstore_books_url( array( 'book' => $book->save(), 'saved' => 1 ) ) );
	exit;
} );
