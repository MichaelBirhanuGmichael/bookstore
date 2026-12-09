<?php
/**
 * Categories: add one by name, click one to rename it and tick its books. Replaces WooCommerce's category screen.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/* The default "Uncategorized" is not a category the author made, so it is never listed. */
function bookstore_categories() {
	$terms = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'exclude' => array( (int) get_option( 'default_product_cat' ) ) ) );
	return is_wp_error( $terms ) ? array() : $terms;
}

function bookstore_cat_books() {
	return wc_get_products( array( 'limit' => -1, 'status' => array( 'publish', 'draft', 'pending', 'private' ), 'orderby' => 'title', 'order' => 'ASC' ) );
}

function bookstore_cats_url( $args = array() ) { return bookstore_books_url( array( 'cats' => 1 ) + $args ); }

function bookstore_cat_notice() {
	$messages = array(
		'added'   => __( 'Category added.', 'bookstore' ),
		'saved'   => __( 'Category saved.', 'bookstore' ),
		'deleted' => __( 'Category deleted. Its books are still in the shop.', 'bookstore' ),
		'empty'   => __( 'Type a name for the category.', 'bookstore' ),
		'exists'  => __( 'You already have a category with that name.', 'bookstore' ),
	);
	$key = sanitize_key( $_GET['said'] ?? '' );
	if ( ! isset( $messages[ $key ] ) ) { return; }
	$bad = 'empty' === $key || 'exists' === $key;
	printf( '<div class="notice notice-%s" role="%s"><p>%s</p></div>', $bad ? 'error' : 'success', $bad ? 'alert' : 'status', esc_html( $messages[ $key ] ) );
}

function bookstore_categories_page() {
	$id   = (int) ( $_GET['cat'] ?? 0 );
	$term = $id && (int) get_option( 'default_product_cat' ) !== $id ? get_term( $id, 'product_cat' ) : null;
	if ( $term && ! is_wp_error( $term ) ) { bookstore_category_form( $term ); return; }
	$cats = bookstore_categories();
	?>
	<div class="wrap bs-page bs-form-page">
		<?php bookstore_crumbs( array( array( __( 'Books', 'bookstore' ), bookstore_books_url() ), array( __( 'Categories', 'bookstore' ), '' ) ) ); ?>
		<header class="bs-head"><div><p class="bs-date"><?php esc_html_e( 'Group your books so readers can find them', 'bookstore' ); ?></p><h1><?php esc_html_e( 'Categories', 'bookstore' ); ?></h1></div></header>
		<hr class="wp-header-end">
		<?php bookstore_cat_notice(); ?>

		<section class="bs-card">
			<form class="bs-addrow" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="bs_category">
				<?php wp_nonce_field( 'bs_category' ); ?>
				<label class="screen-reader-text" for="bs-name"><?php esc_html_e( 'New category name', 'bookstore' ); ?></label>
				<input type="text" id="bs-name" name="name" required placeholder="<?php esc_attr_e( 'New category, for example Poetry', 'bookstore' ); ?>">
				<button class="bs-btn is-primary" name="do" value="add"><?php esc_html_e( 'Add category', 'bookstore' ); ?></button>
			</form>
		</section>

		<section class="bs-card">
			<?php if ( ! $cats ) : ?>
				<p class="bs-empty"><?php esc_html_e( 'No categories yet. Add your first one above.', 'bookstore' ); ?></p>
			<?php else : ?>
				<ul class="bs-cats">
					<?php foreach ( $cats as $c ) : ?>
						<li><a href="<?php echo esc_url( bookstore_cats_url( array( 'cat' => $c->term_id ) ) ); ?>">
							<strong><?php echo esc_html( $c->name ); ?></strong>
							<span><?php echo esc_html( sprintf( /* translators: %d: books */ _n( '%d book', '%d books', $c->count, 'bookstore' ), $c->count ) ); ?></span>
							<i aria-hidden="true">&rsaquo;</i>
						</a></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
	</div>
	<?php
}

function bookstore_category_form( $term ) {
	$books = bookstore_cat_books();
	?>
	<div class="wrap bs-page bs-form-page">
		<?php bookstore_crumbs( array( array( __( 'Books', 'bookstore' ), bookstore_books_url() ), array( __( 'Categories', 'bookstore' ), bookstore_cats_url() ), array( $term->name, '' ) ) ); ?>
		<header class="bs-head"><div><p class="bs-date"><?php esc_html_e( 'Category', 'bookstore' ); ?></p><h1><?php echo esc_html( $term->name ); ?></h1></div></header>
		<hr class="wp-header-end">
		<?php bookstore_cat_notice(); ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bs_category">
			<input type="hidden" name="cat" value="<?php echo (int) $term->term_id; ?>">
			<?php wp_nonce_field( 'bs_category' ); ?>
			<section class="bs-card">
				<label class="bs-field" for="bs-name"><span><?php esc_html_e( 'Name', 'bookstore' ); ?></span>
					<input type="text" id="bs-name" name="name" required value="<?php echo esc_attr( $term->name ); ?>"></label>
			</section>
			<section class="bs-card">
				<div class="bs-card-head"><h2><?php esc_html_e( 'Books in this category', 'bookstore' ); ?></h2></div>
				<?php if ( ! $books ) : ?>
					<p class="bs-empty"><?php esc_html_e( 'No books yet.', 'bookstore' ); ?></p>
				<?php else : ?>
					<ul class="bs-pick">
						<?php foreach ( $books as $b ) : ?>
							<li><label>
								<input type="checkbox" name="books[]" value="<?php echo (int) $b->get_id(); ?>"<?php checked( in_array( $term->term_id, $b->get_category_ids(), true ) ); ?>>
								<span class="bs-main"><strong><?php echo esc_html( $b->get_name() ?: __( 'Untitled book', 'bookstore' ) ); ?></strong>
									<?php if ( 'publish' !== $b->get_status() ) : ?><small><?php esc_html_e( 'Draft', 'bookstore' ); ?></small><?php endif; ?></span>
							</label></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</section>
			<div class="bs-actions bs-sale-actions bs-spread">
				<button class="bs-btn is-primary" name="do" value="save"><?php esc_html_e( 'Save changes', 'bookstore' ); ?></button>
				<button class="bs-link-danger" name="do" value="delete" formnovalidate onclick="return confirm('<?php echo esc_js( __( 'Delete this category? Your books are not deleted.', 'bookstore' ) ); ?>');"><?php esc_html_e( 'Delete category', 'bookstore' ); ?></button>
			</div>
		</form>
	</div>
	<?php
}

add_action( 'admin_post_bs_category', function () {
	check_admin_referer( 'bs_category' );
	if ( ! current_user_can( 'manage_product_terms' ) || ! current_user_can( 'edit_products' ) ) { wp_die( esc_html__( 'You cannot change categories.', 'bookstore' ) ); }
	$go      = function ( $args ) { wp_safe_redirect( bookstore_cats_url( $args ) ); exit; };
	$do      = sanitize_key( $_POST['do'] ?? '' );
	$name    = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
	$default = (int) get_option( 'default_product_cat' );

	if ( 'add' === $do ) {
		if ( '' === $name ) { $go( array( 'said' => 'empty' ) ); }
		$new = wp_insert_term( wp_slash( $name ), 'product_cat' );
		$go( array( 'said' => is_wp_error( $new ) ? 'exists' : 'added' ) );
	}

	$id   = (int) ( $_POST['cat'] ?? 0 );
	$term = get_term( $id, 'product_cat' );
	if ( ! $term || is_wp_error( $term ) || $id === $default ) { $go( array() ); }

	if ( 'delete' === $do ) {
		if ( ! current_user_can( 'delete_product_terms' ) ) { wp_die( esc_html__( 'You cannot delete categories.', 'bookstore' ) ); }
		wp_delete_term( $id, 'product_cat', array( 'default' => $default ) ); // books left without one go back to Uncategorized
		$go( array( 'said' => 'deleted' ) );
	}

	if ( '' === $name ) { $go( array( 'cat' => $id, 'said' => 'empty' ) ); }
	if ( is_wp_error( wp_update_term( $id, 'product_cat', array( 'name' => wp_slash( $name ) ) ) ) ) { $go( array( 'cat' => $id, 'said' => 'exists' ) ); }

	$ticked = array_map( 'intval', (array) ( $_POST['books'] ?? array() ) );
	foreach ( bookstore_cat_books() as $book ) {
		$cats = $book->get_category_ids();
		$want = in_array( $book->get_id(), $ticked, true );
		if ( in_array( $id, $cats, true ) === $want || ! current_user_can( 'edit_post', $book->get_id() ) ) { continue; }
		$cats = $want ? array_diff( array_merge( $cats, array( $id ) ), array( $default ) ) : array_diff( $cats, array( $id ) );
		$book->set_category_ids( $cats ?: array( $default ) );
		$book->save();
	}
	$go( array( 'cat' => $id, 'said' => 'saved' ) );
} );

/* WooCommerce's category screens lead here instead. */
add_action( 'load-edit-tags.php', 'bookstore_redirect_categories' );
add_action( 'load-term.php', 'bookstore_redirect_categories' );
function bookstore_redirect_categories() {
	if ( ! bookstore_simple_admin() || 'GET' !== $_SERVER['REQUEST_METHOD'] || 'product_cat' !== ( $_GET['taxonomy'] ?? '' ) || isset( $_GET['bs_full'] ) || isset( $_GET['action'] ) ) { return; }
	$id = (int) ( $_GET['tag_ID'] ?? 0 );
	wp_safe_redirect( bookstore_cats_url( $id ? array( 'cat' => $id ) : array() ) );
	exit;
}
