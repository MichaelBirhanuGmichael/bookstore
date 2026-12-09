<?php
/**
 * Payment check: reads the bank's or Telebirr's own public receipt and compares it with the order.
 * An order is confirmed only when receiver account, receiver name, amount, date and an unused transaction number all
 * agree. Anything else stays "Awaiting payment" for the author. Receipt hosts are fixed here: whatever a customer
 * pastes, only a transaction number is taken from it.
 *
 * Receipt formats learnt from the MIT projects alemayehutseganew/cheki and Vixen878/verifier-api. They are public
 * pages, not official APIs, so a bank can change them; the order then simply waits for the author.
 *
 * Optional, in wp-config.php, if the server is outside Ethiopia (Telebirr only answers Ethiopian addresses):
 *   define( 'BOOKSTORE_VERIFY_PROXY', 'http://username:password@host:port' );
 *   define( 'BOOKSTORE_VERIFY_PROXY_CA', '/path/to/proxy-ca.crt' ); // only if the proxy gives you one
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function bookstore_verify_auto() { return 'no' !== get_option( 'bs_verify_auto', 'yes' ); }

/* ---------- What did the customer paste? ---------- */

/* Returns array( source, transaction number ). Source '' means we cannot look it up ourselves. */
function bookstore_verify_read( $raw, $m ) {
	$raw  = trim( (string) $raw );
	$bank = 'bank' === ( $m['type'] ?? '' ) ? $m['bank'] : '';
	if ( preg_match( '~mbreciept\.cbe\.com\.et/((?:v\d{1,2}-)?[A-Za-z0-9_-]{10,64})~i', $raw, $x ) ) { return array( 'cbe', $x[1] ); }
	if ( preg_match( '~transactioninfo\.ethiotelecom\.et/receipt/([A-Za-z0-9]{8,14})~i', $raw, $x ) ) { return array( 'telebirr', strtoupper( $x[1] ) ); }
	if ( preg_match( '~apps\.cbe\.com\.et\S*?(?:id=|BranchReceipt/)(FT[A-Z0-9]{10})~i', $raw, $x ) ) { return array( 'cbe_ft', strtoupper( $x[1] ) ); }
	if ( preg_match( '~bankofabyssinia\.com\S*?trx=(FT[A-Z0-9]{10}(?:\d{5})?)~i', $raw, $x ) ) { return array( 'boa', strtoupper( $x[1] ) ); }
	if ( preg_match( '~transaction\s+number\s*(?:is\s*)?:?\s*([A-Z0-9]{10})\b~i', $raw, $x ) ) { return array( 'telebirr', strtoupper( $x[1] ) ); }
	if ( preg_match( '~\b(FT[A-Z0-9]{10})~i', $raw, $x ) ) {
		return array( 'cbe' === $bank ? 'cbe_ft' : ( 'boa' === $bank ? 'boa' : '' ), strtoupper( $x[1] ) );
	}
	$one = preg_replace( '/\s+/', '', $raw );
	if ( preg_match( '/^(?=.*[A-Za-z])(?=.*\d)[A-Za-z0-9]{10}$/', $one ) ) { return array( 'telebirr', strtoupper( $one ) ); }
	if ( preg_match( '/^(?:v\d{1,2}-)?[A-Za-z0-9]{16,64}$/', $one ) ) { return array( 'cbe', $one ); }
	return array( '', substr( strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $raw ) ), 0, 40 ) );
}

/* ---------- Fetching ---------- */

add_action( 'http_api_curl', function ( $handle, $args ) {
	if ( empty( $args['bs_verify'] ) ) { return; }
	// CBE hangs up mid-answer on "HTTP/1.0" or "Connection: close", which WordPress sends by default.
	curl_setopt( $handle, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1 );
	$headers = array( 'Connection: keep-alive' );
	foreach ( (array) $args['headers'] as $name => $value ) { $headers[] = $name . ': ' . $value; }
	curl_setopt( $handle, CURLOPT_HTTPHEADER, $headers );
	if ( ! defined( 'BOOKSTORE_VERIFY_PROXY' ) || ! BOOKSTORE_VERIFY_PROXY ) { return; }
	curl_setopt( $handle, CURLOPT_PROXY, BOOKSTORE_VERIFY_PROXY );
	if ( defined( 'BOOKSTORE_VERIFY_PROXY_CA' ) ) { curl_setopt( $handle, CURLOPT_CAINFO, BOOKSTORE_VERIFY_PROXY_CA ); }
}, 10, 2 );

/* Certificate checks stay on: a forged receipt would mean free books. */
function bookstore_verify_get( $url, $headers = array() ) {
	// A plain browser name: CBE cuts off WordPress's own, which would also send the shop's address.
	$args = array( 'timeout' => 10, 'redirection' => 0, 'limit_response_size' => 3 * MB_IN_BYTES, 'headers' => $headers, 'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)', 'bs_verify' => true );
	$r    = wp_remote_get( $url, $args );
	// These sites sometimes miss one request; ask a second time before giving up.
	if ( is_wp_error( $r ) || in_array( (int) wp_remote_retrieve_response_code( $r ), array( 502, 503, 504 ), true ) ) { $r = wp_remote_get( $url, $args ); }
	if ( is_wp_error( $r ) ) { return array( 0, '' ); }
	return array( (int) wp_remote_retrieve_response_code( $r ), (string) wp_remote_retrieve_body( $r ) );
}

/* ---------- Reading each receipt. Each returns a receipt array, 'missing' or 'down'. ---------- */

function bookstore_receipt_telebirr( $id ) {
	list( $code, $body ) = bookstore_verify_get( 'https://transactioninfo.ethiotelecom.et/receipt/' . rawurlencode( $id ) );
	if ( false !== stripos( $body, 'This request is not correct' ) || 404 === $code ) { return 'missing'; }
	if ( 200 !== $code || false === stripos( $body, 'telebirr' ) ) { return 'down'; }
	$text  = html_entity_decode( preg_replace( '/<[^>]*>/', "\n", preg_replace( '~<(script|style)\b.*?</\1>~is', '', $body ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$lines = array_values( array_filter( array_map( function ( $l ) { return trim( str_replace( "\xC2\xA0", ' ', $l ) ); }, explode( "\n", $text ) ), 'strlen' ) );
	$after = function ( $label ) use ( $lines ) {
		foreach ( $lines as $i => $line ) {
			$at = stripos( $line, $label );
			if ( false === $at ) { continue; }
			$rest = trim( substr( $line, $at + strlen( $label ) ), " \t.:-" );
			if ( '' !== $rest ) { return $rest; }
			for ( $j = $i + 1; $j < min( $i + 4, count( $lines ) ); $j++ ) {
				if ( ! preg_match( '/\p{Ethiopic}.*\//u', $lines[ $j ] ) ) { return $lines[ $j ]; }
			}
		}
		return '';
	};
	$r = array( 'reference' => '', 'amount' => null, 'date' => '', 'receiver' => $after( 'Credited Party name' ), 'account' => $after( 'Credited party account no' ), 'payer' => $after( 'Payer Name' ), 'status' => $after( 'transaction status' ) );
	// The invoice table is one row of values: number, date, amount.
	foreach ( $lines as $i => $line ) {
		if ( ! preg_match( '/^\d{2}-\d{2}-\d{4}\s+\d{2}:\d{2}:\d{2}$/', $line ) ) { continue; }
		$r['date']      = $line;
		$r['reference'] = $lines[ $i - 1 ] ?? '';
		if ( preg_match( '/([\d,]+(?:\.\d+)?)\s*Birr/i', $lines[ $i + 1 ] ?? '', $x ) ) { $r['amount'] = (float) str_replace( ',', '', $x[1] ); }
		break;
	}
	// Money sent from Telebirr to a bank: the real account and name are in one cell.
	if ( preg_match( '/^(\d{8,})\s*(.*)$/u', $after( 'Bank account number' ), $x ) ) { $r['bank_account'] = $x[1]; $r['bank_name'] = trim( $x[2] ); }
	return $r;
}

function bookstore_receipt_cbe( $id ) {
	list( $code, $body ) = bookstore_verify_get( 'https://mb.cbe.com.et/api/v1/transactions/public/transaction-detail/' . rawurlencode( $id ), array(
		'X-App-ID' => 'd1292e42-7400-49de-a2d3-9731caa4c819', 'X-App-Version' => '0a01980b-9859-1369-8198-59f403820000',
		'Origin' => 'https://mbreciept.cbe.com.et', 'Referer' => 'https://mbreciept.cbe.com.et/', 'Accept' => 'application/json',
	) );
	if ( 404 === $code || false !== stripos( $body, 'tampered' ) ) { return 'missing'; }
	$j = json_decode( $body, true );
	if ( 200 !== $code || empty( $j['id'] ) ) { return 'down'; }
	$money = $j['amountCredited'] ?? $j['amountDebited'] ?? null;
	return array( 'reference' => (string) $j['id'], 'amount' => null === $money ? null : (float) str_replace( array( ',', 'ETB', ' ' ), '', (string) $money ),
		'date' => (string) ( $j['dateTimes'][0] ?? '' ), 'receiver' => (string) ( $j['creditAccountHolder'] ?? '' ), 'account' => (string) ( $j['creditAccountNo'] ?? '' ), 'payer' => (string) ( $j['debitAccountHolder'] ?? '' ) );
}

/* The words inside a simple PDF, one piece per line. */
function bookstore_pdf_text( $pdf ) {
	preg_match_all( '/stream\r?\n(.*?)\r?\n?endstream/s', $pdf, $streams );
	$out = array();
	foreach ( $streams[1] as $stream ) {
		$plain = @gzuncompress( $stream ); // phpcs:ignore -- not every stream is compressed
		$plain = false === $plain ? $stream : $plain;
		preg_match_all( '/\[((?:\((?:\\\\.|[^\\\\)])*\)|[^\]()])*)\]\s*TJ|\(((?:\\\\.|[^\\\\)])*)\)\s*Tj/s', $plain, $shown, PREG_SET_ORDER );
		foreach ( $shown as $s ) {
			if ( isset( $s[2] ) ) { $piece = $s[2]; } else { preg_match_all( '/\(((?:\\\\.|[^\\\\)])*)\)/s', $s[1], $parts ); $piece = implode( '', $parts[1] ); }
			$out[] = stripslashes( $piece );
		}
	}
	return implode( "\n", $out );
}

/* CBE's older receipt: the number plus the last 8 digits of the receiving account gives a PDF. */
function bookstore_receipt_cbe_ft( $id, $m ) {
	list( $code, $body ) = bookstore_verify_get( 'https://apps.cbe.com.et:100/?id=' . rawurlencode( $id ) . substr( preg_replace( '/\D/', '', $m['number'] ), -8 ) );
	if ( 404 === $code ) { return 'missing'; }
	if ( 200 !== $code || 0 !== strpos( $body, '%PDF' ) ) { return 'down'; }
	$text = bookstore_pdf_text( $body );
	$grab = function ( $pattern ) use ( $text ) { return preg_match( $pattern, $text, $x ) ? trim( $x[1] ) : ''; };
	preg_match_all( '/Account\s*([0-9]\*+[0-9]+|\d{8,})/', $text, $accounts );
	$amount = $grab( '/Transferred Amount\s*([\d,]+\.\d{2})\s*ETB/' );
	return array( 'reference' => $grab( '/Reference No\.?\s*\(VAT Invoice No\)\s*(\S+)/' ), 'amount' => '' === $amount ? null : (float) str_replace( ',', '', $amount ),
		'date' => $grab( '~Payment Date & Time\s*(\d{1,2}/\d{1,2}/\d{4},?\s*\d{1,2}:\d{2}:\d{2}(?:\s*[AP]M)?)~' ),
		'receiver' => $grab( '/Receiver\s*\n?\s*([^\n]+)/' ), 'account' => $accounts[1][1] ?? '', 'payer' => $grab( '/Payer\s*\n?\s*([^\n]+)/' ) );
}

/* Abyssinia wants the number plus 5 account digits, usually the sender's, which a receipt link carries. Without
   them we try ours. The digits only pick the receipt: who got the money is compared afterwards. */
function bookstore_receipt_boa( $id, $m ) {
	$query = strlen( $id ) > 12 ? $id : $id . substr( preg_replace( '/\D/', '', $m['number'] ), -5 );
	list( $code, $body ) = bookstore_verify_get( 'https://cs.bankofabyssinia.com/api/onlineSlip/getDetails/?id=' . rawurlencode( $query ), array( 'Accept' => 'application/json' ) );
	$j   = json_decode( $body, true );
	$row = $j['body'][0] ?? null;
	if ( 200 !== $code || 'success' !== ( $j['header']['status'] ?? '' ) || ! is_array( $row ) ) { return 'down'; }
	if ( 'Invalid reference number' === ( $row["Payer's Name"] ?? '' ) ) { return 'missing'; }
	$money = $row['Transferred Amount'] ?? null;
	return array( 'reference' => (string) ( $row['Transaction Reference'] ?? '' ), 'amount' => null === $money ? null : (float) preg_replace( '/[^\d.]/', '', (string) $money ),
		'date' => (string) ( $row['Transaction Date'] ?? '' ), 'receiver' => (string) ( $row["Receiver's Name"] ?? '' ), 'account' => (string) ( $row["Receiver's Account"] ?? '' ),
		'payer' => (string) ( $row['Source Account Name'] ?? $row["Payer's Name"] ?? '' ), 'sent_to' => (string) ( $row['Payment Reference'] ?? '' ) );
}

/* ---------- Comparing ---------- */

/* The receipt may hide the middle of a number (1****4321, 2519****5678): the visible end must be ours. */
function bookstore_same_account( $shown, $ours, $least = 4 ) {
	$parts = explode( '*', preg_replace( '/[^\d*]/', '', (string) $shown ) );
	$tail  = end( $parts );
	$head  = count( $parts ) > 1 ? $parts[0] : '';
	return strlen( $tail ) >= $least && substr( $ours, -strlen( $tail ) ) === $tail && ( '' === $head || 0 === strpos( $ours, $head ) );
}

function bookstore_name_words( $s ) {
	$s = preg_replace( '~\b(w/ro|w/t|w/rt)\b~iu', ' ', mb_strtolower( (string) $s ) );
	return array_unique( array_diff( preg_split( '/[^\p{L}\p{M}]+/u', $s, -1, PREG_SPLIT_NO_EMPTY ), array( 'mr', 'mrs', 'ms', 'miss', 'dr', 'ato', 'wro' ) ) );
}

/* Two words of the name must match (or the only word), ignoring titles and order of letters' case. */
function bookstore_same_name( $shown, $ours ) {
	$mine = bookstore_name_words( $ours );
	return $mine && count( array_intersect( $mine, bookstore_name_words( $shown ) ) ) >= min( 2, count( $mine ) );
}

/* Receipt date to a timestamp (Ethiopian time), or 0 if we cannot read it. */
function bookstore_receipt_time( $raw, $source ) {
	$raw = trim( (string) $raw );
	$tz  = new DateTimeZone( 'Africa/Addis_Ababa' );
	if ( preg_match( '/^\d{10}(\d{3})?$/', $raw ) ) { return (int) substr( $raw, 0, 10 ); }
	$slash   = 'cbe_ft' === $source ? array( 'n/j/Y, g:i:s A', 'n/j/Y g:i:s A', 'n/j/Y, H:i:s' ) : array( 'd/m/y H:i', 'd/m/Y H:i', 'd/m/y H:i:s', 'd/m/Y H:i:s' );
	foreach ( array_merge( array( 'd-m-Y H:i:s' ), $slash ) as $format ) {
		$d = DateTime::createFromFormat( '!' . $format, $raw, $tz );
		$bad = DateTime::getLastErrors();
		if ( $d && ( ! $bad || ! $bad['warning_count'] ) && (int) $d->format( 'Y' ) > 2000 ) { return $d->getTimestamp(); }
	}
	if ( preg_match( '/^\d{4}-\d{2}-\d{2}/', $raw ) ) {
		try { return ( new DateTime( $raw, $tz ) )->getTimestamp(); } catch ( Exception $e ) { return 0; }
	}
	return 0;
}

/* Has another order already used this transaction? */
function bookstore_ref_used( $order_id, $ref ) {
	global $wpdb;
	$owner = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'bs_ref_' . md5( strtoupper( $ref ) ) ) );
	if ( $owner && $owner !== $order_id ) { return $owner; }
	foreach ( array( '_bs_pay_ref', '_bs_pay_bankref' ) as $key ) {
		$found = wc_get_orders( array( 'type' => 'shop_order', 'limit' => 1, 'return' => 'ids', 'exclude' => array( $order_id ), 'status' => array( 'processing', 'packed', 'sent', 'completed' ), 'meta_query' => array( array( 'key' => $key, 'value' => $ref ) ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		if ( $found ) { return (int) $found[0]; }
	}
	return 0;
}

/* Reserves the transaction for one order; two orders arriving together cannot both get it. */
function bookstore_ref_claim( $order, $ref ) {
	global $wpdb;
	$name = 'bs_ref_' . md5( strtoupper( $ref ) );
	$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, $order->get_id() ) );
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ) === $order->get_id();
}

/* Any accepted order, by hand or automatic, uses its receipt up for good: cancelling or refunding does not free it. */
add_action( 'woocommerce_order_status_changed', function ( $order_id, $from, $to, $order ) {
	if ( 'bs_transfer' !== $order->get_payment_method() || ! in_array( $to, array( 'processing', 'packed', 'sent', 'completed' ), true ) ) { return; }
	foreach ( array( '_bs_pay_ref', '_bs_pay_bankref' ) as $key ) {
		$ref = (string) $order->get_meta( $key );
		if ( '' !== $ref ) { bookstore_ref_claim( $order, $ref ); }
	}
}, 10, 4 );

/* ---------- Limit on tries ---------- */

/* Adds to this hour's count and returns it. The database does the adding, so quick repeated requests all count. */
function bookstore_try_add( $who, $by = 1 ) {
	global $wpdb;
	$hour = (int) floor( time() / HOUR_IN_SECONDS );
	$name = 'bs_try_' . $hour . '_' . md5( $who );
	$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '1', 'no') ON DUPLICATE KEY UPDATE option_value = GREATEST(0, CAST(option_value AS SIGNED) + %d)", $name, $by ) );
	if ( 1 === wp_rand( 1, 30 ) ) { // tidy old hours now and then
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name NOT LIKE %s", $wpdb->esc_like( 'bs_try_' ) . '%', $wpdb->esc_like( 'bs_try_' . $hour . '_' ) . '%' ) );
	}
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
}

/* Who is trying: the customer (5 an hour) and the connection (30, as many phones share one address in Ethiopia). */
function bookstore_try_keys( $order ) {
	$keys = array( 'user:' . ( $order->get_customer_id() ?: $order->get_billing_email() ) => 5 );
	$ip   = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
	if ( $ip ) { $keys[ 'ip:' . $ip ] = 30; }
	return $keys;
}

/* ---------- History ---------- */

add_action( 'init', function () {
	if ( '1' === get_option( 'bs_checks_db' ) ) { return; }
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( "CREATE TABLE {$wpdb->prefix}bs_checks (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		at int(10) unsigned NOT NULL,
		user_id bigint(20) unsigned NOT NULL DEFAULT 0,
		order_id bigint(20) unsigned NOT NULL DEFAULT 0,
		who varchar(10) NOT NULL DEFAULT '',
		state varchar(10) NOT NULL DEFAULT '',
		why varchar(255) NOT NULL DEFAULT '',
		ref varchar(80) NOT NULL DEFAULT '',
		amount decimal(12,2) DEFAULT NULL,
		account varchar(80) NOT NULL DEFAULT '',
		PRIMARY KEY  (id),
		KEY user_id (user_id)
	) {$wpdb->get_charset_collate()};" );
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'bs_checks' ) ) ) ) { update_option( 'bs_checks_db', '1' ); }
} );

/* who: customer (at checkout), retry (by itself), author (in the admin). */
function bookstore_log_check( $check, $who, $m, $ref, $order = null ) {
	global $wpdb;
	$found = (array) ( $check['found'] ?? array() );
	$wpdb->insert( $wpdb->prefix . 'bs_checks', array(
		'at' => time(), 'user_id' => $order ? $order->get_customer_id() : 0, 'order_id' => $order ? $order->get_id() : 0, 'who' => $who,
		'state' => $check['state'], 'why' => mb_substr( $check['why'], 0, 255 ), 'ref' => mb_substr( (string) ( $found['reference'] ?? $ref ), 0, 80 ),
		'amount' => $found['amount'] ?? null, 'account' => empty( $m['type'] ) || empty( $check['mine'] ) ? '' : bookstore_pay_name( $m ),
	) );
	if ( 1 === wp_rand( 1, 100 ) ) { $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}bs_checks WHERE at < %d", time() - 365 * DAY_IN_SECONDS ) ); }
}

/* state: ok = the receipt agrees; no = it disagrees; later = site not answering; manual = we cannot look this up. */
function bookstore_check_payment( $order ) {
	$ordered = $order->get_date_created() ? $order->get_date_created()->getTimestamp() : time();
	return bookstore_check_receipt( (array) $order->get_meta( '_bs_pay' ), (string) $order->get_meta( '_bs_pay_source' ), (string) $order->get_meta( '_bs_pay_ref' ), (float) $order->get_total(), $ordered, $order->get_id() );
}

/* $total or $ordered null = do not check the amount or the date. $seen avoids fetching one receipt twice. */
function bookstore_check_receipt( $m, $source, $id, $total, $ordered, $order_id, &$seen = array() ) {
	$say  = function ( $state, $why, $found = array(), $mine = false, $code = '' ) { return array( 'state' => $state, 'why' => $why, 'found' => $found, 'mine' => $mine, 'code' => $code, 'at' => time() ); };
	$read   = array( 'telebirr' => 'bookstore_receipt_telebirr', 'cbe' => 'bookstore_receipt_cbe', 'cbe_ft' => 'bookstore_receipt_cbe_ft', 'boa' => 'bookstore_receipt_boa' );
	if ( empty( $m['type'] ) || ! isset( $read[ $source ] ) ) { return $say( 'manual', __( 'This receipt cannot be checked automatically. Please check it in your own app.', 'bookstore' ) ); }

	$key = $source . '|' . $id . '|' . ( in_array( $source, array( 'cbe_ft', 'boa' ), true ) ? $m['number'] : '' );
	if ( ! isset( $seen[ $key ] ) ) { $seen[ $key ] = call_user_func( $read[ $source ], $id, $m ); }
	$r = $seen[ $key ];
	if ( 'down' === $r ) { return $say( 'later', __( 'The receipt site did not answer. We will try again.', 'bookstore' ) ); }
	// CBE is moving to receipt links, so "not found" for an FT number proves nothing.
	if ( 'missing' === $r && 'cbe_ft' === $source ) { return $say( 'manual', __( 'CBE did not show a receipt for this FT number. Paste the receipt link from the CBE app, or check in your own app.', 'bookstore' ) ); }
	if ( 'missing' === $r ) { return $say( 'no', __( 'No receipt was found for this transaction number.', 'bookstore' ), array(), false, 'missing' ); }

	$to_bank = 'bank' === $m['type'] && 'telebirr' === $source;
	$account = $to_bank ? ( $r['bank_account'] ?? '' ) : $r['account'];
	$name    = $to_bank ? ( $r['bank_name'] ?? '' ) : $r['receiver'];
	$ours    = 'telebirr' === $m['type'] ? bookstore_pay_phone( $m['number'] ) : preg_replace( '/\D/', '', $m['number'] );
	$ref     = (string) $r['reference'];
	$found   = array( 'payer' => $r['payer'], 'receiver' => $name, 'account' => $account, 'amount' => $r['amount'], 'date' => $r['date'], 'reference' => $ref );

	if ( '' === $ref || null === $r['amount'] || ( 'cbe' !== $source && 0 !== strcasecmp( $ref, 'boa' === $source ? substr( $id, 0, 12 ) : $id ) ) ) { return $say( 'manual', __( 'The receipt could not be read. Please check it in your own app.', 'bookstore' ), $found ); }
	// Abyssinia to Telebirr or another bank: the receipt does not name who received the money.
	if ( 'boa' === $source && '' === $account && '' === $name ) {
		$found['sent_to'] = $r['sent_to'] ?? '';
		return $say( 'manual', __( 'This is a real Abyssinia transfer, but it went to Telebirr or another bank and does not show fully who received it. Check the receiving app.', 'bookstore' ), $found );
	}
	if ( 'telebirr' === $source && 0 !== strcasecmp( (string) ( $r['status'] ?? '' ), 'Completed' ) ) { return $say( 'no', __( 'Telebirr does not show this payment as completed.', 'bookstore' ), $found, false, 'unfinished' ); }
	if ( ! bookstore_same_account( $account, $ours, 'boa' === $source ? 2 : 4 ) ) { return $say( 'no', __( 'The money went to a different account.', 'bookstore' ), $found, false, 'account' ); }
	if ( ! bookstore_same_name( $name, $m['holder'] ) ) { return $say( 'no', __( 'The name on the receipt is not the name on your account.', 'bookstore' ), $found, true, 'name' ); }
	if ( 'boa' === $source && count( bookstore_name_words( $m['holder'] ) ) < 2 ) { return $say( 'manual', __( 'Abyssinia hides most of the account number, so the full name is needed. Add it under Payments & delivery.', 'bookstore' ), $found, true ); }
	if ( null !== $total && $r['amount'] + 0.001 < $total ) { return $say( 'no', null === $ordered ? __( 'The amount paid is less than you expected.', 'bookstore' ) : __( 'The amount paid is less than the order total.', 'bookstore' ), $found, true, 'short' ); }
	$paid = bookstore_receipt_time( $r['date'], $source );
	if ( ! $paid ) { return $say( 'manual', __( 'The payment date could not be read. Please check it in your own app.', 'bookstore' ), $found, true ); }
	if ( null !== $ordered && ( $paid < $ordered - 3 * HOUR_IN_SECONDS || $paid > time() + DAY_IN_SECONDS ) ) { return $say( 'no', __( 'This payment was not made around the time of the order.', 'bookstore' ), $found, true, 'old' ); }
	$other = bookstore_ref_used( $order_id, $ref ) ?: bookstore_ref_used( $order_id, $id );
	if ( $other ) { return $say( 'no', sprintf( /* translators: %d: order number */ __( 'This payment was already used for order #%d.', 'bookstore' ), $other ), $found, true, 'used' ); }
	// One first name could be anybody: the author decides until the full name is saved.
	if ( null !== $ordered && count( bookstore_name_words( $m['holder'] ) ) < 2 ) { return $say( 'manual', __( 'The receipt matches, but this account is saved with one name only. Add the full name under Payments & delivery so orders can confirm themselves.', 'bookstore' ), $found, true ); }
	return $say( 'ok', null === $ordered ? __( 'The receipt matches your account and has not been used for an order.', 'bookstore' ) : __( 'The receipt matches your account and the order total.', 'bookstore' ), $found, true );
}

/* Check, remember the answer, and move the order along. */
function bookstore_verify_order( $order, $who = 'retry' ) {
	if ( ! $order->has_status( array( 'pending', 'on-hold', 'failed' ) ) ) { return; }
	$keys    = 'customer' === $who ? bookstore_try_keys( $order ) : array();
	$blocked = false;
	foreach ( $keys as $key => $limit ) { if ( bookstore_try_add( $key ) > $limit ) { $blocked = true; } }
	$check = $blocked
		? array( 'state' => 'manual', 'why' => __( 'Too many receipts were tried in one hour. Check this one in your own app.', 'bookstore' ), 'found' => array(), 'mine' => false, 'at' => time() )
		: bookstore_check_payment( $order );
	if ( ! empty( $check['found']['reference'] ) ) { $order->update_meta_data( '_bs_pay_bankref', $check['found']['reference'] ); }
	$confirm = 'ok' === $check['state'] && bookstore_verify_auto();
	if ( $confirm && ! bookstore_ref_claim( $order, $check['found']['reference'] ) ) {
		$confirm        = false;
		$check['state'] = 'no';
		$check['why']   = __( 'This payment was already used for another order.', 'bookstore' );
		$check['code']  = 'used';
	}
	$order->update_meta_data( '_bs_check', $check );
	bookstore_log_check( $check, $who, (array) $order->get_meta( '_bs_pay' ), (string) $order->get_meta( '_bs_pay_ref' ), $order );
	// A wrong receipt is refused while the customer is still there: the order stays "not paid yet".
	if ( 'no' === $check['state'] && 'customer' === $who && $order->has_status( 'pending' ) ) {
		$order->add_order_note( sprintf( /* translators: %s: reason */ __( 'Receipt refused: %s', 'bookstore' ), $check['why'] ) );
		$order->save();
		return;
	}
	if ( $confirm ) {
		foreach ( $keys as $key => $limit ) { bookstore_try_add( $key, -1 ); } // a good receipt is not a "try"
		$order->add_order_note( __( 'Payment checked automatically with the receipt.', 'bookstore' ) );
		$order->payment_complete( $check['found']['reference'] );
		return;
	}
	if ( ! $order->has_status( 'on-hold' ) ) { $order->update_status( 'on-hold', $check['why'] ); }
	$order->save();
	if ( 'later' === $check['state'] && function_exists( 'as_schedule_single_action' ) ) {
		$tries = (int) $order->get_meta( '_bs_check_tries' );
		$waits = array( 5, 30, 120, 720 );
		if ( isset( $waits[ $tries ] ) ) {
			$order->update_meta_data( '_bs_check_tries', $tries + 1 );
			$order->save();
			as_schedule_single_action( time() + $waits[ $tries ] * MINUTE_IN_SECONDS, 'bs_verify_retry', array( $order->get_id() ) );
		}
	}
}

add_action( 'bs_verify_retry', function ( $order_id ) {
	$order = wc_get_order( $order_id );
	if ( $order && $order->has_status( 'on-hold' ) ) { bookstore_verify_order( $order ); }
} );

/* "Check again" on the order page; the author may paste the link from their own SMS. */
add_action( 'admin_post_bs_verify', function () {
	$id = absint( $_POST['order_id'] ?? 0 );
	check_admin_referer( 'bs_verify_' . $id );
	if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( esc_html__( 'You cannot check payments.', 'bookstore' ) ); }
	$order = wc_get_order( $id );
	if ( $order ) {
		$new = trim( sanitize_textarea_field( wp_unslash( $_POST['receipt'] ?? '' ) ) );
		if ( '' !== $new ) {
			list( $source, $ref ) = bookstore_verify_read( $new, (array) $order->get_meta( '_bs_pay' ) );
			$order->update_meta_data( '_bs_pay_source', $source );
			$order->update_meta_data( '_bs_pay_ref', $ref );
			$order->delete_meta_data( '_bs_pay_bankref' );
		}
		bookstore_verify_order( $order, 'author' );
	}
	wp_safe_redirect( wp_get_referer() ?: admin_url( 'admin.php?page=bookstore-orders' ) );
	exit;
} );
