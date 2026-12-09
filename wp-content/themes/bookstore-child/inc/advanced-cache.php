<?php
/**
 * Bookstore page cache (WordPress "advanced-cache.php" drop-in).
 * Serves saved HTML to logged-out visitors without loading WordPress. Cleared automatically when content changes
 * (see bookstore_purge_cache() in the theme). Never caches cart, checkout, account, admin, searches, or anyone
 * with a login / cart cookie. Requires WP_CACHE = true.
 */
if ( ! defined( 'ABSPATH' ) ) { return; }
if ( defined( 'WP_CLI' ) || ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'GET' ) { return; }

$bs_uri  = $_SERVER['REQUEST_URI'] ?? '/';
$bs_path = (string) parse_url( $bs_uri, PHP_URL_PATH );
// Ignore analytics parameters, but bypass any URL whose query can change the
// response or trigger an action (search, add-to-cart, previews, pagination...).
$bs_query = [];
parse_str( (string) parse_url( $bs_uri, PHP_URL_QUERY ), $bs_query );
if ( $bs_query && array_diff( array_keys( $bs_query ), [ 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid' ] ) ) { return; }
if ( preg_match( '#^/(wp-admin|wp-login|wp-json|wp-cron|xmlrpc|cart|checkout|my-account|feed)(/|\.|$)#', $bs_path ) || preg_match( '#/feed/?$#', $bs_path ) ) { return; }
foreach ( array_keys( $_COOKIE ) as $bs_c ) {
	if ( preg_match( '/^(wordpress_logged_in|wordpress_sec|wp-postpass|comment_author|woocommerce_items_in_cart|woocommerce_cart_hash|wp_woocommerce_session)/', $bs_c ) ) { return; }
}

$bs_dir  = WP_CONTENT_DIR . '/cache/bs';
if ( ! is_dir( $bs_dir ) && ! @mkdir( $bs_dir, 0775, true ) ) { return; }
$bs_file = $bs_dir . '/' . md5( ( $_SERVER['HTTP_HOST'] ?? '' ) . $bs_path . ( 'am' === ( $_COOKIE['bs_lang'] ?? '' ) ? '|am' : '' ) ) . '.html';
header( 'Vary: Cookie' );

// Theme files newer than the saved page? Then the saved page is out of date.
$bs_theme = WP_CONTENT_DIR . '/themes/bookstore-child/';
$bs_newest = 0;
foreach ( [ 'style.css', 'functions.php', 'front-page.php', 'assets/nav.js', 'inc/lang.php', 'inc/lang-am.php' ] as $bs_f ) { $bs_newest = max( $bs_newest, (int) @filemtime( $bs_theme . $bs_f ) ); }

if ( is_file( $bs_file ) ) {
	$bs_m = (int) filemtime( $bs_file );
	if ( $bs_m > $bs_newest && ( time() - $bs_m ) < 1800 ) { // 30 minutes at most, even if nothing was edited
		header( 'Content-Type: text/html; charset=UTF-8' );
		header( 'X-BS-Cache: HIT' );
		header( 'Cache-Control: public, max-age=60, stale-while-revalidate=300' );
		readfile( $bs_file );
		exit;
	}
}

ob_start( function ( $html ) use ( $bs_dir, $bs_file ) {
	if ( http_response_code() !== 200 || strlen( $html ) < 1000 || stripos( $html, '</html>' ) === false ) { return $html; }
	foreach ( headers_list() as $h ) { // anything that sets a cookie or says "don't cache" is personal
		if ( stripos( $h, 'Set-Cookie:' ) === 0 || preg_match( '/^Cache-Control:.*(no-store|private)/i', $h ) ) { return $html; }
	}
	$tmp = $bs_file . '.' . getmypid() . '.tmp';
	if ( @file_put_contents( $tmp, $html ) !== false ) { @rename( $tmp, $bs_file ); }
	header( 'Cache-Control: public, max-age=60, stale-while-revalidate=300' );
	return $html;
} );
