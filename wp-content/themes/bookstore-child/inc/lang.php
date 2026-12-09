<?php
/**
 * The customer chooses English or አማርኛ. The choice is kept in a cookie. Only the shop is translated: the admin
 * pages, and emails, stay as they are. The wording is in inc/lang-am.php.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function bookstore_lang() { return 'am' === ( $_COOKIE['bs_lang'] ?? '' ) ? 'am' : 'en'; }

// ?bs_lang=am or =en: remember it, then show the same page without the extra part of the address.
add_action( 'init', function () {
	if ( is_admin() || ! isset( $_GET['bs_lang'] ) ) { return; }
	$lang = 'am' === $_GET['bs_lang'] ? 'am' : 'en';
	setcookie( 'bs_lang', $lang, array( 'expires' => time() + YEAR_IN_SECONDS, 'path' => '/', 'secure' => is_ssl(), 'samesite' => 'Lax' ) );
	nocache_headers();
	wp_safe_redirect( remove_query_arg( 'bs_lang' ) );
	exit;
}, 1 );

/* Emails are written while this is on, so they are not half translated. */
function bookstore_lang_pause( $set = null ) {
	static $paused = false;
	if ( null !== $set ) { $paused = $set; }
	return $paused;
}
add_action( 'woocommerce_email', function ( $mailer ) {
	foreach ( $mailer->get_emails() as $email ) {
		add_filter( 'woocommerce_email_enabled_' . $email->id, function ( $enabled ) { if ( $enabled ) { bookstore_lang_pause( true ); } return $enabled; }, 999 );
	}
} );
add_action( 'woocommerce_email_sent', function () { bookstore_lang_pause( false ); } );

function bookstore_am( $shown, $original = '' ) {
	static $words = null;
	// The bulk form is sent through an admin address, but the customer reads the answer.
	$admin = is_admin() && 'bs_bulk' !== ( $_POST['action'] ?? '' );
	if ( 'am' !== bookstore_lang() || $admin || bookstore_lang_pause() ) { return $shown; }
	if ( null === $words ) { $words = require __DIR__ . '/lang-am.php'; }
	// What would be shown comes first: parts of the theme already rename some WooCommerce sentences.
	return $words[ $shown ] ?? ( $words[ $original ] ?? $shown );
}
add_filter( 'gettext', function ( $t, $text ) { return bookstore_am( $t, $text ); }, 50, 2 );
add_filter( 'gettext_with_context', function ( $t, $text ) { return bookstore_am( $t, $text ); }, 50, 2 );
add_filter( 'ngettext', function ( $t, $single, $plural, $n ) { return bookstore_am( $t, 1 === (int) $n ? $single : $plural ); }, 50, 4 );
add_filter( 'ngettext_with_context', function ( $t, $single, $plural, $n ) { return bookstore_am( $t, 1 === (int) $n ? $single : $plural ); }, 50, 4 );

// Page names saved in the database (Cart, My account...). Books keep their own titles.
add_filter( 'the_title', function ( $title, $id = 0 ) { return $id && 'page' === get_post_type( $id ) ? bookstore_am( $title ) : $title; }, 20, 2 );
add_filter( 'document_title_parts', function ( $parts ) { $parts['title'] = bookstore_am( $parts['title'] ?? '' ); return $parts; } );
add_filter( 'language_attributes', function ( $out ) { return 'am' === bookstore_lang() && ! is_admin() ? 'lang="am"' : $out; } );
add_filter( 'body_class', function ( $classes ) { $classes[] = 'bs-lang-' . bookstore_lang(); return $classes; } );

// Sentences kept in WooCommerce's settings rather than in code.
// An order saves the payment name in English for the author; it is translated only when the customer reads it.
add_filter( 'woocommerce_gateway_title', function ( $title ) { return did_action( 'woocommerce_checkout_process' ) ? $title : bookstore_am( $title ); }, 20 );
add_filter( 'woocommerce_order_get_payment_method_title', function ( $title ) { return bookstore_am( $title ); } );
add_filter( 'woocommerce_get_privacy_policy_text', function ( $text ) {
	return 'am' === bookstore_lang() && ! is_admin() ? 'ትዕዛዝዎን ለማስተናገድ የግል መረጃዎን እንጠቀማለን፤ ዝርዝሩ በ[privacy_policy] ላይ ይገኛል።' : $text;
} );

/* The button shows the language being read; opening it offers both, each named in its own language. */
function bookstore_lang_switch() {
	$now   = bookstore_lang();
	$names = array( 'en' => 'English', 'am' => 'አማርኛ' );
	$items = '';
	foreach ( $names as $code => $name ) {
		$items .= '<a rel="nofollow" hreflang="' . $code . '" lang="' . $code . '" href="' . esc_url( add_query_arg( 'bs_lang', $code ) ) . '"' . ( $code === $now ? ' aria-current="true"' : '' ) . '>' . $name . '</a>';
	}
	return '<details class="bs-me bs-langs"><summary class="bs-lang" lang="' . $now . '">' . $names[ $now ]
		. '<svg class="bs-me-chevron" aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg></summary>'
		. '<div class="bs-me-menu">' . $items . '</div></details>';
}
