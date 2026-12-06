<?php
/**
 * Bookstore child theme (Storefront parent). Custom header/footer, no login UI, typographic cover fallback.
 */
add_action( 'wp_enqueue_scripts', function () {
	wp_enqueue_style( 'storefront-parent', get_template_directory_uri() . '/style.css' );
	wp_enqueue_style( 'bookstore-child', get_stylesheet_uri(), [ 'storefront-parent' ], filemtime( get_stylesheet_directory() . '/style.css' ) );
}, 20 );
add_action( 'after_setup_theme', function () { load_child_theme_textdomain( 'bookstore', get_stylesheet_directory() . '/languages' ); } );

function bookstore_author() { return get_option( 'bookstore_author_name' ) ?: __( 'the author', 'bookstore' ); }

/* Create the Bulk orders page once (Phase 4 fills in the form). */
add_action( 'init', function () {
	if ( get_option( 'bookstore_pages_v1' ) || ! post_type_exists( 'page' ) ) { return; }
	if ( ! get_page_by_path( 'bulk-orders' ) ) {
		wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Bulk orders', 'post_name' => 'bulk-orders', 'post_content' => 'The bulk order form is coming soon.' ] );
	}
	update_option( 'bookstore_pages_v1', 1 );
}, 40 );

/* ---------- Layout trimming ---------- */
add_action( 'init', function () {
	foreach ( [ [ 'storefront_header', 'storefront_skip_links', 0 ], [ 'storefront_header', 'storefront_site_branding', 20 ], [ 'storefront_header', 'storefront_secondary_navigation', 30 ],
		[ 'storefront_header', 'storefront_product_search', 40 ], [ 'storefront_header', 'storefront_primary_navigation_wrapper', 42 ], [ 'storefront_header', 'storefront_primary_navigation', 50 ],
		[ 'storefront_header', 'storefront_header_cart', 60 ], [ 'storefront_header', 'storefront_primary_navigation_wrapper_close', 68 ],
		[ 'storefront_footer', 'storefront_footer_widgets', 10 ], [ 'storefront_footer', 'storefront_credit', 20 ],
		[ 'storefront_sidebar', 'storefront_get_sidebar', 10 ], [ 'storefront_before_content', 'woocommerce_breadcrumb', 10 ] ] as $r ) {
		remove_action( $r[0], $r[1], $r[2] );
	}
	remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_output_related_products', 20 );
	remove_action( 'woocommerce_after_single_product_summary', 'storefront_upsell_display', 15 );
	remove_action( 'storefront_content_top', 'storefront_shop_messages', 15 );
}, 20 );
add_filter( 'body_class', fn( $c ) => array_merge( array_diff( $c, [ 'right-sidebar', 'left-sidebar' ] ), [ 'storefront-full-width-content' ] ) );
add_filter( 'woocommerce_product_tabs', function ( $t ) { unset( $t['reviews'], $t['additional_information'] ); if ( isset( $t['description'] ) ) { $t['description']['title'] = __( 'About this book', 'bookstore' ); } return $t; }, 98 );

/* ---------- Header ---------- */
function bookstore_nav_links() {
	$bulk = get_page_by_path( 'bulk-orders' );
	return array_filter( [
		__( 'Books', 'bookstore' )        => home_url( '/#books' ),
		__( 'Bulk orders', 'bookstore' )  => $bulk ? get_permalink( $bulk ) : '',
		__( 'About', 'bookstore' )        => home_url( '/#author' ),
	] );
}
add_action( 'storefront_before_header', function () {
	echo '<div class="bs-announce">' . esc_html__( 'Printed books, delivered across Ethiopia. Cash on delivery in Addis Ababa.', 'bookstore' ) . '</div>';
} );
add_action( 'storefront_header', function () {
	?>
	<div class="col-full bs-header">
		<a class="bs-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php bloginfo( 'name' ); ?></a>
		<form class="bs-search" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
			<svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
			<label class="screen-reader-text" for="bs-s"><?php esc_html_e( 'Search books', 'bookstore' ); ?></label>
			<input id="bs-s" type="search" name="s" placeholder="<?php esc_attr_e( 'Search books', 'bookstore' ); ?>" value="<?php echo esc_attr( get_search_query() ); ?>">
			<input type="hidden" name="post_type" value="product">
		</form>
		<a class="bs-cart" href="<?php echo esc_url( wc_get_cart_url() ); ?>" aria-label="<?php esc_attr_e( 'Cart', 'bookstore' ); ?>">
			<svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8h12l-1 12H7L6 8Z"/><path d="M9 8a3 3 0 0 1 6 0"/></svg>
			<span class="bs-cart-count"><?php echo (int) WC()->cart->get_cart_contents_count(); ?></span>
		</a>
	</div>
	<nav class="bs-nav" aria-label="<?php esc_attr_e( 'Main', 'bookstore' ); ?>"><div class="col-full">
		<?php foreach ( bookstore_nav_links() as $label => $url ) : ?><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a><?php endforeach; ?>
	</div></nav>
	<?php
}, 20 );
add_filter( 'woocommerce_add_to_cart_fragments', function ( $f ) {
	$f['.bs-cart-count'] = '<span class="bs-cart-count">' . (int) WC()->cart->get_cart_contents_count() . '</span>';
	return $f;
} );

/* ---------- Footer ---------- */
add_action( 'storefront_footer', function () {
	?>
	<div class="col-full bs-footer">
		<div><strong><?php bloginfo( 'name' ); ?></strong><p><?php echo esc_html( sprintf( __( 'Books by %s. Sold directly, with no middlemen.', 'bookstore' ), bookstore_author() ) ); ?></p></div>
		<div class="bs-footer-links"><?php foreach ( bookstore_nav_links() as $label => $url ) : ?><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a><?php endforeach; ?><a href="<?php echo esc_url( wc_get_cart_url() ); ?>"><?php esc_html_e( 'Cart', 'bookstore' ); ?></a></div>
		<p class="bs-copy">&copy; <?php echo esc_html( gmdate( 'Y' ) . ' ' . get_bloginfo( 'name' ) ); ?></p>
	</div>
	<?php
}, 20 );

/* ---------- Covers: real image if uploaded, otherwise a typographic cover ---------- */
function bookstore_is_placeholder_image( $id ) {
	if ( ! $id ) { return true; }
	$f = get_attached_file( $id );
	return $f && 0 === strpos( basename( $f ), 'cover-' ); // generated by setup.php
}
function bookstore_cover_html( $product ) {
	$palette = [ [ '#1f4d3f', '#e8d9a8' ], [ '#7b1f2c', '#f3e3c3' ], [ '#22385c', '#ecd9a6' ], [ '#3b2a20', '#e9c98a' ], [ '#4a3b66', '#efe0c2' ] ];
	$c = $palette[ $product->get_id() % count( $palette ) ];
	return sprintf( '<span class="bs-cp" style="--bg:%s;--fg:%s"><span class="bs-cp-title">%s</span><span class="bs-cp-author">%s</span></span>',
		esc_attr( $c[0] ), esc_attr( $c[1] ), esc_html( $product->get_name() ), esc_html( bookstore_author() ) );
}
add_filter( 'woocommerce_product_get_image', function ( $html, $product ) {
	return bookstore_is_placeholder_image( $product->get_image_id() ) ? bookstore_cover_html( $product ) : $html;
}, 10, 2 );
add_action( 'init', function () {
	remove_action( 'woocommerce_before_single_product_summary', 'woocommerce_show_product_images', 20 );
	add_action( 'woocommerce_before_single_product_summary', function () {
		global $product;
		if ( bookstore_is_placeholder_image( $product->get_image_id() ) ) { echo '<div class="woocommerce-product-gallery bs-single-cover">' . bookstore_cover_html( $product ) . '</div>'; }
		else { woocommerce_show_product_images(); }
	}, 20 );
}, 30 );

/* ---------- Single book: delivery notes under the button ---------- */
add_action( 'woocommerce_single_product_summary', function () {
	$bulk = get_page_by_path( 'bulk-orders' );
	echo '<ul class="bs-notes"><li>' . esc_html__( 'Printed copy, delivered to your door', 'bookstore' ) . '</li><li>' . esc_html__( 'Cash on delivery in Addis Ababa', 'bookstore' ) . '</li>';
	if ( $bulk ) { echo '<li><a href="' . esc_url( get_permalink( $bulk ) ) . '">' . esc_html__( 'Need 10 or more copies? Ask for a bulk price', 'bookstore' ) . '</a></li>'; }
	echo '</ul>';
}, 45 );
