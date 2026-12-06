<?php
/**
 * Idempotent store setup. Safe to run on every start.
 * Reads setup/config.json (written by scripts/start.mjs from .env).
 */
$cfg = json_decode( file_get_contents( getenv( 'BOOKSTORE_CONFIG' ) ?: '/setup/config.json' ), true );
function say( $m ) { error_log( '[setup] ' . $m ); }

if ( ! class_exists( 'WooCommerce' ) ) { say( 'WooCommerce not active yet - aborting' ); return; }

// --- Site basics -----------------------------------------------------------
update_option( 'blogname', $cfg['store_name'] );
update_option( 'timezone_string', 'Africa/Addis_Ababa' );
update_option( 'date_format', 'j F Y' );
update_option( 'blog_public', 0 ); // keep search engines out until launch
if ( '/%postname%/' !== get_option( 'permalink_structure' ) ) { update_option( 'permalink_structure', '/%postname%/' ); flush_rewrite_rules(); }

// --- Admin user (the author) ----------------------------------------------
$user = get_user_by( 'login', $cfg['admin_user'] );
if ( ! $user ) {
	$id = wp_insert_user( [ 'user_login' => $cfg['admin_user'], 'user_pass' => $cfg['admin_password'],
		'user_email' => $cfg['admin_email'], 'role' => 'administrator', 'display_name' => $cfg['author_name'] ] );
	say( is_wp_error( $id ) ? 'admin create failed: ' . $id->get_error_message() : 'admin user created' );
	$created = true;
} else {
	// An existing admin keeps their own password and email; setup never overwrites them.
	$created = false;
}
if ( $created ) { update_option( 'admin_email', $cfg['admin_email'] ); }
// Remove Playground's default "admin" account if it is not the configured one.
$default = get_user_by( 'login', 'admin' );
$mine    = get_user_by( 'login', $cfg['admin_user'] );
if ( $default && $mine && $default->ID !== $mine->ID ) { require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( $default->ID, $mine->ID ); }

// --- Store location, currency, price format -------------------------------
update_option( 'woocommerce_default_country', 'ET' );
update_option( 'woocommerce_allowed_countries', 'specific' );
update_option( 'woocommerce_specific_allowed_countries', [ 'ET' ] );
update_option( 'woocommerce_ship_to_countries', '' );
update_option( 'woocommerce_currency', 'ETB' );
update_option( 'woocommerce_currency_pos', 'left_space' ); // "Br 250"
update_option( 'woocommerce_price_thousand_sep', ',' );
update_option( 'woocommerce_price_decimal_sep', '.' );
update_option( 'woocommerce_price_num_decimals', 2 );
update_option( 'woocommerce_calc_taxes', 'no' );
update_option( 'woocommerce_enable_coupons', 'no' );
update_option( 'woocommerce_manage_stock', 'yes' );
update_option( 'woocommerce_onboarding_profile', [ 'skipped' => true ] );
update_option( 'woocommerce_task_list_hidden', 'yes' );
update_option( 'woocommerce_coming_soon', 'no' );
update_option( 'woocommerce_store_address', 'Addis Ababa' );
update_option( 'woocommerce_store_city', 'Addis Ababa' );

// --- Cash on delivery ------------------------------------------------------
update_option( 'woocommerce_cod_settings', [
	'enabled' => 'yes', 'title' => __( 'Cash on delivery', 'bookstore' ),
	'description' => __( 'Pay in cash when your books arrive. Available in Addis Ababa.', 'bookstore' ),
	'instructions' => __( 'Please have the exact amount ready when the courier arrives.', 'bookstore' ),
	'enable_for_methods' => [], 'enable_for_virtual' => 'no',
] );
update_option( 'woocommerce_new_order_settings', array_merge( (array) get_option( 'woocommerce_new_order_settings', [] ), [
	'enabled' => 'yes', 'subject' => '[{site_title}] New order #{order_number} from {order_billing_full_name}',
	'heading' => 'New order #{order_number}' ] ) );
update_option( 'woocommerce_bacs_settings', [ 'enabled' => 'no' ] );
update_option( 'woocommerce_cheque_settings', [ 'enabled' => 'no' ] );

// --- Shipping zones --------------------------------------------------------
function bs_zone( $name, $order, $locations, $fee ) {
	foreach ( WC_Shipping_Zones::get_zones() as $z ) {
		if ( $z['zone_name'] === $name ) { $zone = new WC_Shipping_Zone( $z['id'] ); break; }
	}
	if ( empty( $zone ) ) { $zone = new WC_Shipping_Zone(); $zone->set_zone_name( $name ); }
	$zone->set_zone_order( $order );
	$zone->clear_locations();
	foreach ( $locations as $l ) { $zone->add_location( $l[0], $l[1] ); }
	$zone->save();
	$has = false;
	foreach ( $zone->get_shipping_methods() as $m ) {
		if ( 'flat_rate' === $m->id ) {
			$has = true;
			update_option( $m->get_instance_option_key(), array_merge( $m->instance_settings ?: [], [ 'title' => $name . ' delivery', 'cost' => (string) $fee, 'tax_status' => 'none' ] ) );
		}
	}
	if ( ! $has ) {
		$iid = $zone->add_shipping_method( 'flat_rate' );
		update_option( 'woocommerce_flat_rate_' . $iid . '_settings', [ 'title' => $name . ' delivery', 'cost' => (string) $fee, 'tax_status' => 'none' ] );
	}
	say( "zone '$name' fee $fee" );
}
bs_zone( 'Addis Ababa', 0, [ [ 'ET:AA', 'state' ] ], $cfg['fee_addis'] );
bs_zone( 'Other regions', 1, [ [ 'ET', 'country' ] ], $cfg['fee_other'] );
WC_Cache_Helper::get_transient_version( 'shipping', true );

// --- Theme -----------------------------------------------------------------
if ( wp_get_theme( 'bookstore-child' )->exists() ) { switch_theme( 'bookstore-child' ); }
elseif ( wp_get_theme( 'storefront' )->exists() ) { switch_theme( 'storefront' ); }

update_option( 'bookstore_author_name', $cfg['author_name'] );
// Storefront's customizer colours would otherwise override the child theme.
foreach ( [ 'storefront_header_background_color' => '#f7f1e5', 'storefront_header_link_color' => '#1e1912', 'storefront_header_text_color' => '#1e1912',
	'storefront_footer_background_color' => '#1e1912', 'storefront_footer_link_color' => '#f7f1e5', 'storefront_footer_heading_color' => '#f7f1e5', 'storefront_footer_text_color' => '#cfc5b0',
	'storefront_text_color' => '#1e1912', 'storefront_heading_color' => '#1e1912', 'storefront_accent_color' => '#7b1f2c',
	'storefront_button_background_color' => '#7b1f2c', 'storefront_button_text_color' => '#f7f1e5',
	'storefront_button_alt_background_color' => '#7b1f2c', 'storefront_button_alt_text_color' => '#f7f1e5' ] as $k => $v ) { set_theme_mod( $k, $v ); }
set_theme_mod( 'background_color', 'f7f1e5' );

// --- Pages and menu --------------------------------------------------------
if ( ! get_page_by_path( 'bulk-orders' ) ) {
	wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Bulk orders', 'post_name' => 'bulk-orders',
		'post_content' => 'Need many copies? The bulk order form is coming soon. For now, please contact us by phone or email.' ] );
}
$menu = wp_get_nav_menu_object( 'Main' );
$menu_id = $menu ? $menu->term_id : wp_create_nav_menu( 'Main' );
if ( ! wp_get_nav_menu_items( $menu_id ) ) {
	wp_update_nav_menu_item( $menu_id, 0, [ 'menu-item-title' => 'Books', 'menu-item-url' => home_url( '/#books' ), 'menu-item-type' => 'custom', 'menu-item-status' => 'publish' ] );
	$bp = get_page_by_path( 'bulk-orders' );
	wp_update_nav_menu_item( $menu_id, 0, [ 'menu-item-title' => 'Bulk orders', 'menu-item-object' => 'page', 'menu-item-object-id' => $bp->ID, 'menu-item-type' => 'post_type', 'menu-item-status' => 'publish' ] );
}
set_theme_mod( 'nav_menu_locations', [ 'primary' => $menu_id, 'handheld' => $menu_id ] );
// --- Sample books (3) ------------------------------------------------------
$books = [
	[ 'sku' => 'BOOK-001', 'name' => 'The Highland Road',   'price' => 350, 'stock' => 40, 'color' => [ 31, 94, 74 ],
	  'desc' => 'A sample novel about a journey across the Ethiopian highlands. Replace this text with your own description.' ],
	[ 'sku' => 'BOOK-002', 'name' => 'Coffee and Memory',   'price' => 280, 'stock' => 25, 'color' => [ 122, 62, 36 ],
	  'desc' => 'A sample collection of essays on family, coffee and home. Replace this text with your own description.' ],
	[ 'sku' => 'BOOK-003', 'name' => 'Letters from Addis',  'price' => 420, 'stock' => 15, 'color' => [ 38, 70, 120 ],
	  'desc' => 'A sample book of letters and short stories. Replace this text with your own description.' ],
];
require_once ABSPATH . 'wp-admin/includes/image.php';
function bs_cover( $title, $rgb, $author ) {
	if ( ! function_exists( 'imagecreatetruecolor' ) ) { return 0; }
	$im = imagecreatetruecolor( 600, 900 );
	imagefill( $im, 0, 0, imagecolorallocate( $im, $rgb[0], $rgb[1], $rgb[2] ) );
	$w = imagecolorallocate( $im, 255, 255, 255 );
	imagefilledrectangle( $im, 40, 40, 560, 44, $w );
	imagefilledrectangle( $im, 40, 856, 560, 860, $w );
	$y = 330;
	foreach ( explode( "\n", wordwrap( strtoupper( $title ), 14, "\n" ) ) as $line ) {
		imagestring( $im, 5, 300 - ( strlen( $line ) * 4.5 ), $y, $line, $w ); $y += 30;
	}
	imagestring( $im, 4, 300 - ( strlen( $author ) * 4 ), 780, $author, $w );
	$up = wp_upload_dir(); $file = $up['path'] . '/cover-' . sanitize_title( $title ) . '.png';
	imagepng( $im, $file ); imagedestroy( $im );
	$att = wp_insert_attachment( [ 'post_mime_type' => 'image/png', 'post_title' => $title . ' cover', 'post_status' => 'inherit' ], $file );
	wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $file ) );
	return $att;
}
foreach ( $books as $b ) {
	if ( wc_get_product_id_by_sku( $b['sku'] ) ) { continue; }
	$p = new WC_Product_Simple();
	$p->set_name( $b['name'] ); $p->set_sku( $b['sku'] ); $p->set_regular_price( (string) $b['price'] );
	$p->set_description( $b['desc'] ); $p->set_short_description( 'By ' . $cfg['author_name'] );
	$p->set_manage_stock( true ); $p->set_stock_quantity( $b['stock'] ); $p->set_sold_individually( false );
	$p->set_weight( '0.4' ); $p->set_status( 'publish' );
	$cover = bs_cover( $b['name'], $b['color'], $cfg['author_name'] );
	if ( $cover ) { $p->set_image_id( $cover ); }
	$id = $p->save();
	say( "created book #$id {$b['name']}" . ( $cover ? '' : ' (no cover: GD missing)' ) );
}
flush_rewrite_rules();
say( 'setup complete' );
