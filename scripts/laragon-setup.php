<?php
/**
 * One-off helper for a Laragon site, run in two steps (WooCommerce must be loaded for the second):
 *   php scripts/laragon-setup.php activate C:\laragon\www\bookstore
 *   php scripts/laragon-setup.php setup    C:\laragon\www\bookstore
 */
$mode = $argv[1] ?? '';
$wpdir   = rtrim( str_replace( '\\', '/', $argv[2] ?? 'C:/laragon/www/bookstore' ), '/' );
if ( ! in_array( $mode, array( 'activate', 'setup' ), true ) || ! file_exists( $wpdir . '/wp-load.php' ) ) {
	fwrite( STDERR, "usage: php laragon-setup.php activate|setup <wordpress dir>\n" );
	exit( 1 );
}

$_SERVER['HTTP_HOST']   = 'bookstore.test';
$_SERVER['REQUEST_SCHEME'] = 'http';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SERVER_NAME'] = 'bookstore.test';
define( 'WP_USE_THEMES', false );
require $wpdir . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

if ( 'activate' === $mode ) {
	$r = activate_plugin( 'woocommerce/woocommerce.php' );
	echo is_wp_error( $r ) ? 'woocommerce: ' . $r->get_error_message() . "\n" : "woocommerce: active\n";
	switch_theme( 'bookstore-child' );
	echo 'theme: ' . get_option( 'stylesheet' ) . "\n";
	// The theme's page cache only runs when WP_CACHE is on; Laragon's wp-config leaves it out.
	$cfgfile = $wpdir . '/wp-config.php';
	$cfgtxt  = file_get_contents( $cfgfile );
	if ( false === strpos( $cfgtxt, 'WP_CACHE' ) ) {
		file_put_contents( $cfgfile, preg_replace( "/^(define\( 'WP_DEBUG'.*)$/m", "$1\ndefine( 'WP_CACHE', true );", $cfgtxt, 1 ) );
		echo "WP_CACHE enabled\n";
	}
	exit( 0 );
}

if ( class_exists( 'WC_Install' ) && ! get_option( 'woocommerce_db_version' ) ) { WC_Install::install(); }
putenv( 'BOOKSTORE_CONFIG=' . dirname( __DIR__ ) . '/setup/config.json' );
require dirname( __DIR__ ) . '/setup/setup.php';
echo "setup finished\n";
