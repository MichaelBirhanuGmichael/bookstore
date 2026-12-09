<?php
/**
 * Bookstore child theme (Storefront parent). Custom header/footer, no login UI, typographic cover fallback.
 */
add_action( 'wp_enqueue_scripts', function () {
	wp_enqueue_style( 'storefront-parent', get_template_directory_uri() . '/style.css' );
	wp_enqueue_style( 'bookstore-child', get_stylesheet_uri(), [ 'storefront-parent' ], filemtime( get_stylesheet_directory() . '/style.css' ) );
}, 20 );
add_action( 'after_setup_theme', function () { load_child_theme_textdomain( 'bookstore', get_stylesheet_directory() . '/languages' ); } );

function bookstore_logo() {
	$id = (int) get_theme_mod( 'custom_logo' );
	if ( $id ) { echo wp_get_attachment_image( $id, 'thumbnail', false, array( 'class' => 'bs-logo', 'alt' => '', 'loading' => 'eager' ) ); }
}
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
add_filter( 'woocommerce_product_tabs', function ( $t ) {
	unset( $t['additional_information'] );
	if ( isset( $t['description'] ) ) { $t['description']['title'] = __( 'About this book', 'bookstore' ); }
	if ( isset( $t['reviews'] ) ) { $t['reviews']['title'] = __( 'Reviews', 'bookstore' ); }
	return $t;
}, 98 );

/* ---------- Accounts: browse freely, log in to order / review ---------- */
function bookstore_apply_options() {
	$o = [
		'woocommerce_enable_guest_checkout'                 => 'no',
		'woocommerce_enable_checkout_login_reminder'        => 'yes',
		'woocommerce_enable_myaccount_registration'         => 'yes',
		'woocommerce_enable_signup_and_login_from_checkout' => 'yes',
		'woocommerce_registration_generate_password'        => 'no',
		'woocommerce_enable_reviews'                        => 'yes',
		'woocommerce_enable_review_rating'                  => 'yes',
		'woocommerce_review_rating_required'                => 'yes',
		'woocommerce_review_rating_verification_label'      => 'yes',
		'woocommerce_review_rating_verification_required'   => 'no',
		'comment_registration'                              => '1', // must be logged in to comment/rate
		'comment_moderation'                                => '0',
		'users_can_register'                                => '0', // WordPress-level signup stays off; WooCommerce handles customers
	];
	foreach ( $o as $k => $v ) { update_option( $k, $v ); }
}
// Classic (shortcode) cart and checkout: easier custom fields and gateway plugins than the block checkout.
function bookstore_use_classic_checkout() {
	foreach ( [ 'cart' => '[woocommerce_cart]', 'checkout' => '[woocommerce_checkout]' ] as $page => $code ) {
		$id = wc_get_page_id( $page );
		if ( $id > 0 ) { wp_update_post( [ 'ID' => $id, 'post_content' => $code ] ); }
	}
}
add_action( 'init', function () {
	if ( get_option( 'bookstore_options_v' ) !== '3' && class_exists( 'WooCommerce' ) ) {
		bookstore_apply_options(); bookstore_use_classic_checkout(); update_option( 'bookstore_options_v', '3' );
	}
}, 50 );
// Reviews on product pages follow product settings; make sure the product itself allows them.
add_filter( 'woocommerce_product_get_reviews_allowed', '__return_true' );
add_filter( 'comments_open', function ( $open, $post_id ) { return 'product' === get_post_type( $post_id ) ? true : $open; }, 10, 2 );
// Sign-in lands customers back where they were; after signup they go to their account.
add_filter( 'woocommerce_login_redirect', function ( $r ) { return wp_get_referer() && false === strpos( wp_get_referer(), 'my-account' ) ? wp_get_referer() : $r; } );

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
	echo '<div class="bs-announce">' . esc_html__( 'Printed books, delivered in Addis Ababa and other parts of Ethiopia.', 'bookstore' ) . '</div>';
} );
add_action( 'storefront_header', function () {
	?>
	<div class="col-full bs-header">
		<a class="bs-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php bookstore_logo(); bloginfo( 'name' ); ?></a>
		<nav class="bs-nav" aria-label="<?php esc_attr_e( 'Main', 'bookstore' ); ?>">
			<?php foreach ( bookstore_nav_links() as $label => $url ) : ?><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a><?php endforeach; ?>
		</nav>
		<div class="bs-find">
		<form class="bs-search" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
			<svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
			<label class="screen-reader-text" for="bs-s"><?php esc_html_e( 'Search books', 'bookstore' ); ?></label>
			<input id="bs-s" type="search" name="s" placeholder="<?php esc_attr_e( 'Search books', 'bookstore' ); ?>" value="<?php echo esc_attr( get_search_query() ); ?>">
			<input type="hidden" name="post_type" value="product">
		</form>
		<?php echo bookstore_lang_switch(); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts ?>
		</div>
		<?php $me = wp_get_current_user(); ?>
		<?php if ( $me->exists() ) : // signed in: the name opens a small menu ?>
		<details class="bs-me">
			<summary class="bs-account">
				<svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="12" cy="8" r="4"/><path d="M4 21c1-4 4.5-6 8-6s7 2 8 6"/></svg>
				<span><?php echo esc_html( $me->first_name ?: $me->display_name ); ?></span>
				<svg class="bs-me-chevron" aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
				<em class="screen-reader-text"><?php esc_html_e( 'Account menu', 'bookstore' ); ?></em>
			</summary>
			<div class="bs-me-menu">
				<a href="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) ); ?>"><?php esc_html_e( 'My account', 'bookstore' ); ?></a>
				<a href="<?php echo esc_url( wc_get_account_endpoint_url( 'orders' ) ); ?>"><?php esc_html_e( 'My orders', 'bookstore' ); ?></a>
				<a href="<?php echo esc_url( wc_logout_url() ); ?>"><?php esc_html_e( 'Log out', 'bookstore' ); ?></a>
			</div>
		</details>
		<?php else : ?>
		<a class="bs-account" href="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) ); ?>">
			<svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="12" cy="8" r="4"/><path d="M4 21c1-4 4.5-6 8-6s7 2 8 6"/></svg>
			<span><?php esc_html_e( 'Sign in', 'bookstore' ); ?></span>
		</a>
		<?php endif; ?>
		<a class="bs-cart" href="<?php echo esc_url( wc_get_cart_url() ); ?>" aria-label="<?php esc_attr_e( 'Cart', 'bookstore' ); ?>">
			<span class="bs-cart-icon" aria-hidden="true"></span>
			<span class="bs-cart-count" data-n="<?php echo (int) WC()->cart->get_cart_contents_count(); ?>"><?php echo (int) WC()->cart->get_cart_contents_count(); ?></span>
		</a>
		<button type="button" class="bs-burger" aria-label="<?php esc_attr_e( 'Menu', 'bookstore' ); ?>" aria-expanded="false" aria-controls="bs-drawer">
			<svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
		</button>
	</div>
	<?php
}, 20 );
add_filter( 'woocommerce_add_to_cart_fragments', function ( $f ) {
	$f['.bs-cart-count'] = '<span class="bs-cart-count" data-n="' . (int) WC()->cart->get_cart_contents_count() . '">' . (int) WC()->cart->get_cart_contents_count() . '</span>';
	return $f;
} );

/* ---------- Footer ---------- */
add_action( 'storefront_footer', function () {
	$acct = wc_get_page_permalink( 'myaccount' );
	?>
	<div class="col-full bs-footer">
		<div class="bs-footer-brand">
			<strong class="bs-foot-brand"><?php bookstore_logo(); bloginfo( 'name' ); ?></strong>
			<p><?php echo esc_html( sprintf( __( 'Printed books by %s.', 'bookstore' ), bookstore_author() ) ); ?></p>
		</div>
		<nav class="bs-footer-col" aria-label="<?php esc_attr_e( 'Shop', 'bookstore' ); ?>">
			<h2><?php esc_html_e( 'Shop', 'bookstore' ); ?></h2>
			<?php foreach ( bookstore_nav_links() as $label => $url ) : ?><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a><?php endforeach; ?>
		</nav>
		<nav class="bs-footer-col" aria-label="<?php esc_attr_e( 'Your account', 'bookstore' ); ?>">
			<h2><?php esc_html_e( 'Your account', 'bookstore' ); ?></h2>
			<a href="<?php echo esc_url( $acct ); ?>"><?php esc_html_e( 'My account', 'bookstore' ); ?></a>
			<a href="<?php echo esc_url( wc_get_endpoint_url( 'orders', '', $acct ) ); ?>"><?php esc_html_e( 'My orders', 'bookstore' ); ?></a>
			<a href="<?php echo esc_url( wc_get_cart_url() ); ?>"><?php esc_html_e( 'Cart', 'bookstore' ); ?></a>
		</nav>
		<div class="bs-footer-bar">
			<span>&copy; <?php echo esc_html( gmdate( 'Y' ) . ' ' . get_bloginfo( 'name' ) ); ?></span>
		</div>
	</div>
	<?php
}, 20 );

/* ---------- Covers: real image if uploaded, otherwise a typographic cover ---------- */
function bookstore_is_placeholder_image( $id ) {
	if ( ! $id ) { return true; }
	$f = get_attached_file( $id );
	return $f && 0 === strpos( basename( $f ), 'cover-' ) && ' cover' === substr( get_the_title( $id ), -6 ); // generated by setup.php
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
	echo '<ul class="bs-notes"><li>' . esc_html__( 'Printed copy, delivered to your door', 'bookstore' ) . '</li><li>' . esc_html__( 'Delivery in Addis Ababa and other parts of Ethiopia, with updates on your order', 'bookstore' ) . '</li>';
	if ( $bulk ) { echo '<li><a href="' . esc_url( get_permalink( $bulk ) ) . '">' . esc_html__( 'Need 10 or more copies? Ask for a bulk price', 'bookstore' ) . '</a></li>'; }
	echo '</ul>';
}, 45 );

/* Password confirmation on the create-account form. */
add_filter( 'woocommerce_process_registration_errors', function ( $errors ) {
	// phpcs:ignore WordPress.Security.NonceVerification -- WooCommerce verifies its register nonce before this filter runs.
	if ( isset( $_POST['password_confirm'] ) && ( $_POST['password'] ?? '' ) !== $_POST['password_confirm'] ) {
		$errors->add( 'password_mismatch', __( 'The two passwords do not match.', 'bookstore' ) );
	}
	return $errors;
} );

/* ---------- Speed and feel ---------- */
add_action( 'wp_enqueue_scripts', function () {
	wp_enqueue_script( 'bookstore-nav', get_stylesheet_directory_uri() . '/assets/nav.js', [], filemtime( get_stylesheet_directory() . '/assets/nav.js' ), [ 'in_footer' => true, 'strategy' => 'defer' ] );
	wp_localize_script( 'bookstore-nav', 'bsPhone', [
		'bad'    => __( 'Enter 10 digits starting with 09 (Ethio telecom) or 07 (Safaricom).', 'bookstore' ),
	] );
}, 30 );
// Theme assets use versioned URLs, so browsers can keep them for a year.
add_action( 'send_headers', function () {
	$bs_uri = $_SERVER['REQUEST_URI'] ?? '';
	if ( preg_match( '#/wp-content/themes/bookstore-child/[^?]+\.(?:css|js|woff2|png|jpe?g|webp|svg)(?:\?|$)#i', $bs_uri ) && isset( $_GET['ver'] ) ) {
		header( 'Cache-Control: public, max-age=31536000, immutable' );
	}
} );
// Chrome prerenders a page when the visitor hovers a link, so the click is near-instant. Skip pages that depend on cart/login state.
add_action( 'wp_head', function () {
	$rules = [ 'prerender' => [ [ 'where' => [ 'and' => [
		[ 'href_matches' => '/*' ],
		[ 'not' => [ 'href_matches' => [ '/wp-admin/*', '/wp-login.php', '/cart/*', '/checkout/*', '/my-account/*', '/*\?*add-to-cart=*', '/*\?*remove_item=*', '/*logout*' ] ] ],
		[ 'not' => [ 'selector_matches' => '[rel~=nofollow]' ] ],
	] ], 'eagerness' => 'moderate' ] ] ];
	echo '<script type="speculationrules">' . wp_json_encode( $rules ) . '</script>' . "\n";
} );

/* ---------- Page cache: install the drop-in, and clear it when content changes ---------- */
function bookstore_purge_cache() {
	$bs_cache_dir = bookstore_cache_dir();
	if ( ! $bs_cache_dir ) { return; }
	foreach ( glob( $bs_cache_dir . '/*.html' ) ?: [] as $f ) { @unlink( $f ); }
}

/** Keep generated cache files outside mounted WordPress/theme directories. */
function bookstore_cache_dir() {
	return defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR . '/cache/bs' : '';
}
add_action( 'init', function () {
	$src = get_stylesheet_directory() . '/inc/advanced-cache.php';
	$dst = WP_CONTENT_DIR . '/advanced-cache.php';
	if ( is_readable( $src ) && ( ! file_exists( $dst ) || md5_file( $dst ) !== md5_file( $src ) ) ) { @copy( $src, $dst ); bookstore_purge_cache(); }
}, 5 );
foreach ( [ 'save_post', 'deleted_post', 'trashed_post', 'woocommerce_update_product', 'woocommerce_product_set_stock', 'woocommerce_variation_set_stock',
	'comment_post', 'edit_comment', 'wp_set_comment_status', 'deleted_comment', 'switch_theme', 'wp_update_nav_menu', 'woocommerce_settings_saved', 'update_option_blogname',
	'update_option_woocommerce_currency', 'update_option_bookstore_author_name', 'edited_term', 'created_term', 'delete_term' ] as $bs_hook ) {
	add_action( $bs_hook, 'bookstore_purge_cache' );
}

/* ---------- Ethiopia: WooCommerce ships Ethiopia with no regions, so add them (drives the Region dropdown and the Addis Ababa shipping zone) ---------- */
add_filter( 'woocommerce_states', function ( $states ) {
	$states['ET'] = [
		'AA' => __( 'Addis Ababa', 'bookstore' ), 'DD' => __( 'Dire Dawa', 'bookstore' ), 'AF' => __( 'Afar', 'bookstore' ), 'AM' => __( 'Amhara', 'bookstore' ),
		'BG' => __( 'Benishangul-Gumuz', 'bookstore' ), 'CE' => __( 'Central Ethiopia', 'bookstore' ), 'GA' => __( 'Gambela', 'bookstore' ), 'HA' => __( 'Harari', 'bookstore' ),
		'OR' => __( 'Oromia', 'bookstore' ), 'SI' => __( 'Sidama', 'bookstore' ), 'SO' => __( 'Somali', 'bookstore' ), 'SE' => __( 'South Ethiopia', 'bookstore' ),
		'SW' => __( 'South West Ethiopia', 'bookstore' ), 'TI' => __( 'Tigray', 'bookstore' ),
	];
	return $states;
} );

/* ---------- Ordering needs an account: browsing does not ---------- */
// Server-side: a logged-out add-to-cart request (even a hand-typed URL) is sent to sign-in, then back to the book.
add_action( 'wp_loaded', function () {
	if ( is_user_logged_in() || ! isset( $_REQUEST['add-to-cart'] ) ) { return; } // phpcs:ignore WordPress.Security.NonceVerification
	$back = wp_get_referer() ?: home_url( '/' );
	wp_safe_redirect( add_query_arg( 'redirect_to', rawurlencode( $back ), wc_get_page_permalink( 'myaccount' ) ) );
	exit;
}, 5 );
add_filter( 'woocommerce_add_to_cart_validation', fn( $ok ) => is_user_logged_in() ? $ok : false );
function bookstore_signin_url( $register = false ) {
	$args = [ 'redirect_to' => rawurlencode( get_permalink() ) ];
	if ( $register ) { $args['action'] = 'register'; }
	return add_query_arg( $args, wc_get_page_permalink( 'myaccount' ) );
}
add_action( 'wp', function () {
	if ( is_user_logged_in() || ! is_product() ) { return; }
	remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_add_to_cart', 30 );
	add_action( 'woocommerce_single_product_summary', function () {
		echo '<div class="bs-signin-order"><a class="button" href="' . esc_url( bookstore_signin_url() ) . '">' . esc_html__( 'Sign in to order', 'bookstore' ) . '</a>';
		echo '<p>' . esc_html__( 'New here?', 'bookstore' ) . ' <a href="' . esc_url( bookstore_signin_url( true ) ) . '">' . esc_html__( 'Create an account', 'bookstore' ) . '</a></p></div>';
	}, 30 );
} );
add_filter( 'woocommerce_loop_add_to_cart_link', function ( $html, $product ) {
	if ( is_user_logged_in() ) { return $html; }
	return '<a class="button" href="' . esc_url( $product->get_permalink() ) . '">' . esc_html__( 'View book', 'bookstore' ) . '</a>';
}, 10, 2 );


/* ---------- Phone menu drawer (outside the header: the header's blur would otherwise trap a fixed child) ---------- */
add_action( 'wp_footer', function () {
	$me = wp_get_current_user();
	?>
	<div class="bs-drawer" id="bs-drawer" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Menu', 'bookstore' ); ?>" hidden>
		<div class="bs-drawer-top">
			<a class="bs-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php bookstore_logo(); bloginfo( 'name' ); ?></a>
			<button type="button" class="bs-drawer-close" aria-label="<?php esc_attr_e( 'Close menu', 'bookstore' ); ?>">
				<svg aria-hidden="true" width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M5 5l14 14M19 5L5 19"/></svg>
			</button>
		</div>
		<nav class="bs-drawer-links" aria-label="<?php esc_attr_e( 'Main', 'bookstore' ); ?>">
			<?php foreach ( bookstore_nav_links() as $label => $url ) : // the logo goes home, the cart is in the top bar, orders are in My account ?><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a><?php endforeach; ?>
		</nav>
		<div class="bs-drawer-foot">
			<?php if ( $me->exists() ) : ?>
				<p><?php echo esc_html( sprintf( __( 'Signed in as %s', 'bookstore' ), $me->first_name ?: $me->display_name ) ); ?></p>
				<a class="button" href="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) ); ?>"><?php esc_html_e( 'My account', 'bookstore' ); ?></a>
				<a class="bs-drawer-small" href="<?php echo esc_url( wc_logout_url() ); ?>"><?php esc_html_e( 'Sign out', 'bookstore' ); ?></a>
			<?php else : ?>
				<p><?php esc_html_e( 'Sign in to order books and follow your delivery.', 'bookstore' ); ?></p>
				<a class="button" href="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) ); ?>"><?php esc_html_e( 'Sign in', 'bookstore' ); ?></a>
				<a class="bs-drawer-small" href="<?php echo esc_url( add_query_arg( 'action', 'register', wc_get_page_permalink( 'myaccount' ) ) ); ?>"><?php esc_html_e( 'Create an account', 'bookstore' ); ?></a>
			<?php endif; ?>
		</div>
	</div>
	<?php
} );

// My account: books are physical, so there is no Downloads tab.
add_filter( 'woocommerce_account_menu_items', function ( $items ) {
	unset( $items['downloads'] );
	return $items;
} );

/* ---------------------------------------------------------------------
 * Account: one delivery address (no billing card) and a phone number.
 * The phone lives in the billing_phone field so checkout can reuse it.
 * ------------------------------------------------------------------ */

// Normalise an Ethiopian mobile number to +2519XXXXXXXX / +2517XXXXXXXX, or return '' if invalid.
function bookstore_normalize_phone( $raw ) {
	$d = preg_replace( '/[\s\-\(\)\.]/', '', (string) $raw );
	// Ethio telecom numbers start 09, Safaricom 07. The leading 0 or +251 may be left out.
	if ( preg_match( '/^(?:\+?251|0)?([79]\d{8})$/', $d, $m ) ) {
		return '+251' . $m[1];
	}
	return '';
}

add_filter( 'woocommerce_my_account_get_addresses', function ( $addresses ) {
	unset( $addresses['billing'] );
	return $addresses;
} );

add_action( 'template_redirect', function () {
	if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'edit-address' ) ) {
		wp_safe_redirect( wc_get_endpoint_url( 'edit-account', '', wc_get_page_permalink( 'myaccount' ) ) );
		exit;
	}
} );

add_filter( 'gettext', function ( $text, $original, $domain ) {
	if ( 'woocommerce' === $domain && function_exists( 'is_account_page' ) && is_account_page() ) {
		if ( 'Shipping address' === $original ) { return __( 'Delivery address', 'bookstore' ); }
		if ( 'The following addresses will be used on the checkout page by default.' === $original ) { return __( 'This address is used for your deliveries.', 'bookstore' ); }
	}
	return $text;
}, 10, 3 );

// Which part of the details page is open or being saved: "delivery" or "account".
function bookstore_account_section() {
	// phpcs:ignore WordPress.Security.NonceVerification
	return 'account' === ( $_POST['bs_section'] ?? $_GET['section'] ?? '' ) ? 'account' : 'delivery';
}
// An address can be saved before the customer has typed a name.
add_filter( 'woocommerce_save_account_details_required_fields', function ( $fields ) {
	if ( 'delivery' === bookstore_account_section() ) { unset( $fields['account_first_name'], $fields['account_last_name'] ); }
	return $fields;
} );

add_action( 'woocommerce_save_account_details_errors', function ( $errors ) {
	if ( 'delivery' !== bookstore_account_section() ) { return; }
	// phpcs:ignore WordPress.Security.NonceVerification
	$raw = isset( $_POST['bs_phone'] ) ? wp_unslash( $_POST['bs_phone'] ) : '';
	if ( '' === trim( $raw ) ) {
		$errors->add( 'bs_phone', __( 'Please enter your phone number.', 'bookstore' ) );
	} elseif ( '' === bookstore_normalize_phone( $raw ) ) {
		$errors->add( 'bs_phone', __( 'Please enter a valid Ethiopian mobile number, for example 0911 234 567 or +251 911 234 567.', 'bookstore' ) );
	}
} );

add_action( 'woocommerce_save_account_details', function ( $user_id ) {
	// phpcs:ignore WordPress.Security.NonceVerification
	$phone = isset( $_POST['bs_phone'] ) ? bookstore_normalize_phone( wp_unslash( $_POST['bs_phone'] ) ) : '';
	if ( $phone ) { update_user_meta( $user_id, 'billing_phone', $phone ); }
} );

// Profile page: menu, title, delivery address validation and saving.
add_filter( 'woocommerce_account_menu_items', function ( $items ) {
	unset( $items['edit-address'] );
	if ( isset( $items['edit-account'] ) ) { $items['edit-account'] = __( 'Profile', 'bookstore' ); }
	return $items;
}, 20 );
add_filter( 'woocommerce_endpoint_edit-account_title', function () {
	return 'account' === bookstore_account_section() ? __( 'Name and password', 'bookstore' ) : __( 'Delivery details', 'bookstore' );
} );

add_action( 'woocommerce_save_account_details_errors', function ( $errors ) {
	// phpcs:disable WordPress.Security.NonceVerification
	if ( 'delivery' !== bookstore_account_section() ) { return; }
	$regions = WC()->countries->get_states( 'ET' );
	$region  = isset( $_POST['bs_region'] ) ? wc_clean( wp_unslash( $_POST['bs_region'] ) ) : '';
	if ( '' === $region || ! isset( $regions[ $region ] ) ) { $errors->add( 'bs_region', __( 'Please choose your region.', 'bookstore' ) ); }
	$city = trim( (string) wp_unslash( $_POST['bs_city'] ?? '' ) );
	if ( 'AA' === $region ) {
		if ( ! isset( bookstore_subcities()[ $city ] ) ) { $errors->add( 'bs_city', __( 'Choose your sub-city', 'bookstore' ) ); }
	} elseif ( '' === $city ) { $errors->add( 'bs_city', __( 'Please enter your city or town.', 'bookstore' ) ); }
	if ( '' === trim( (string) ( $_POST['bs_street'] ?? '' ) ) ) { $errors->add( 'bs_street', __( 'Please enter your area, street or landmark.', 'bookstore' ) ); }
	// phpcs:enable
} );

add_action( 'woocommerce_save_account_details', function ( $user_id ) {
	// phpcs:disable WordPress.Security.NonceVerification
	$first = isset( $_POST['account_first_name'] ) ? wc_clean( wp_unslash( $_POST['account_first_name'] ) ) : '';
	$last  = isset( $_POST['account_last_name'] ) ? wc_clean( wp_unslash( $_POST['account_last_name'] ) ) : '';
	$phone = bookstore_normalize_phone( wp_unslash( $_POST['bs_phone'] ?? '' ) );
	$meta  = array(
		'shipping_country'   => 'ET',
		'shipping_state'     => wc_clean( wp_unslash( $_POST['bs_region'] ?? '' ) ),
		'shipping_city'      => wc_clean( wp_unslash( $_POST['bs_city'] ?? '' ) ),
		'shipping_address_1' => wc_clean( wp_unslash( $_POST['bs_street'] ?? '' ) ),
		'bs_delivery_note'   => sanitize_text_field( wp_unslash( $_POST['bs_note'] ?? '' ) ),
		'shipping_first_name' => $first,
		'shipping_last_name'  => $last,
		'billing_first_name'  => $first,
		'billing_last_name'   => $last,
		'billing_country'     => 'ET',
		'billing_email'       => sanitize_email( wp_unslash( $_POST['account_email'] ?? '' ) ),
	);
	if ( $phone ) { $meta['shipping_phone'] = $phone; }
	// Saving "Name and password" must leave the saved address alone.
	if ( 'account' === bookstore_account_section() ) {
		unset( $meta['shipping_country'], $meta['shipping_state'], $meta['shipping_city'], $meta['shipping_address_1'], $meta['bs_delivery_note'] );
	}
	foreach ( $meta as $k => $v ) { update_user_meta( $user_id, $k, $v ); }
	// Display name: first name plus last initial, shown in reviews ("Test U.").
	if ( $first ) {
		$initial = $last ? ' ' . mb_strtoupper( mb_substr( $last, 0, 1 ) ) . '.' : '';
		wp_update_user( array( 'ID' => $user_id, 'display_name' => $first . $initial ) );
	}
	// phpcs:enable
}, 20 );

// Cart: our own empty state replaces WooCommerce's notice. The rest of the cart page is in inc/cart.php.
add_action( 'init', function () { remove_action( 'woocommerce_cart_is_empty', 'wc_empty_cart_message', 10 ); } );

// Cart and checkout always use the delivery address saved in the customer's Profile.
add_action( 'template_redirect', function () {
	if ( ! is_user_logged_in() || ! function_exists( 'is_cart' ) || ! ( is_cart() || is_checkout() ) || ! WC()->customer ) { return; }
	$uid   = get_current_user_id();
	$state = get_user_meta( $uid, 'shipping_state', true );
	$city  = get_user_meta( $uid, 'shipping_city', true );
	if ( ! $state ) { return; }
	$c = WC()->customer;
	if ( 'ET' !== $c->get_shipping_country() || $state !== $c->get_shipping_state() || $city !== $c->get_shipping_city() ) {
		$c->set_shipping_country( 'ET' );
		$c->set_shipping_state( $state );
		$c->set_shipping_city( $city );
		$c->set_shipping_postcode( '' );
		$c->save();
		WC()->cart->calculate_totals();
	}
}, 20 );

add_filter( 'gettext', function ( $text, $original, $domain ) {
	if ( 'woocommerce' === $domain && 'Shipment' === $original ) { return __( 'Delivery', 'bookstore' ); }
	return $text;
}, 10, 3 );

require_once get_stylesheet_directory() . '/inc/lang.php';
require_once get_stylesheet_directory() . '/inc/checkout.php';
require_once get_stylesheet_directory() . '/inc/admin.php';
require_once get_stylesheet_directory() . '/inc/bulk.php';
require_once get_stylesheet_directory() . '/inc/payments.php';
require_once get_stylesheet_directory() . '/inc/verify.php';
require_once get_stylesheet_directory() . '/inc/admin-verify.php';
require_once get_stylesheet_directory() . '/inc/account.php';
require_once get_stylesheet_directory() . '/inc/cart.php';
