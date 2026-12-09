<?php
/**
 * Online payment by Telebirr or bank transfer.
 * The author adds accounts under Payments. At checkout the customer scans a QR or copies the number, pays in their
 * own app and pastes the transaction number or receipt link. inc/verify.php checks the receipt; anything it cannot
 * confirm waits ("Awaiting payment") until the author presses "Payment received".
 *
 * QR formats ported from the author's mesobpay project (mesobpay/telebirr_cpv.py and mesobpay/ethqr.py).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/* ---------- Accounts ---------- */

function bookstore_banks() {
	// id => array( name, BIC used inside a bank QR )
	return array(
		'cbe'     => array( 'Commercial Bank of Ethiopia', 'CBETETAA' ), 'dashen'  => array( 'Dashen Bank', 'DASHETAA' ),
		'awash'   => array( 'Awash Bank', 'AWINETAA' ),                  'boa'     => array( 'Bank of Abyssinia', 'ABYSETAA' ),
		'wegagen' => array( 'Wegagen Bank', 'WEGAETAA' ),                'hibret'  => array( 'Hibret Bank', 'HBETETAA' ),
		'nib'     => array( 'Nib International Bank', 'NIBIETAA' ),      'bunna'   => array( 'Bunna Bank', 'BUNAETAA' ),
		'berhan'  => array( 'Berhan Bank', 'BERHETAA' ),                 'abay'    => array( 'Abay Bank', 'ABAYETAA' ),
		'zemen'   => array( 'Zemen Bank', 'ZEMEETAA' ),                  'coop'    => array( 'Cooperative Bank of Oromia', 'COOPETAA' ),
		'oromia'  => array( 'Oromia Bank', 'ORIRETAA' ),                 'amhara'  => array( 'Amhara Bank', 'AMARETAA' ),
		'enat'    => array( 'Enat Bank', 'ENATETAA' ),                   'ahadu'   => array( 'Ahadu Bank', 'AHIBETAA' ),
		'hijra'   => array( 'Hijra Bank', 'HIJRETAA' ),                  'zamzam'  => array( 'ZamZam Bank', 'ZAMZETAA' ),
		'siinqee' => array( 'Siinqee Bank', 'SIINETAA' ),                'tsedey'  => array( 'Tsedey Bank', 'TSEDETAA' ),
	);
}

function bookstore_pay_methods( $only_on = false ) {
	$all = array_filter( (array) get_option( 'bs_pay_methods', array() ), 'is_array' );
	return $only_on ? array_filter( $all, function ( $m ) { return ! empty( $m['on'] ); } ) : $all;
}

function bookstore_pay_name( $m ) {
	return 'telebirr' === $m['type'] ? 'Telebirr' : ( bookstore_banks()[ $m['bank'] ][0] ?? __( 'Bank', 'bookstore' ) );
}

/* 0911 234 567 / +251911234567 / 911234567 -> 251911234567, or '' if it is not an Ethiopian mobile. */
function bookstore_pay_phone( $raw ) {
	$d = preg_replace( '/\D/', '', (string) $raw );
	if ( 10 === strlen( $d ) && '0' === $d[0] ) { $d = '251' . substr( $d, 1 ); }
	if ( 9 === strlen( $d ) ) { $d = '251' . $d; }
	return preg_match( '/^251[79]\d{8}$/', $d ) ? $d : '';
}

/* ---------- QR contents ---------- */

/* Telebirr "receive money" code. It carries the phone only: the payer types the amount. */
function bookstore_telebirr_payload( $phone251 ) {
	$track = $phone251 . 'D' . '2912' . '101' . '50';
	$packed = strlen( $track ) % 2 ? $track . 'F' : $track;
	$inner = "\x4F\x02\xF0" . "\x57" . chr( strlen( $track ) ) . hex2bin( $packed );
	return base64_encode( "\x85\x05CPV01" . "\x61" . chr( strlen( $inner ) * 2 ) . $inner );
}

function bookstore_tlv( $tag, $value ) { return $tag . sprintf( '%02d', strlen( $value ) ) . $value; }

function bookstore_crc16( $data ) {
	$crc = 0xFFFF;
	for ( $i = 0, $n = strlen( $data ); $i < $n; $i++ ) {
		$crc ^= ord( $data[ $i ] ) << 8;
		for ( $bit = 0; $bit < 8; $bit++ ) { $crc = ( $crc & 0x8000 ) ? ( ( $crc << 1 ) ^ 0x1021 ) & 0xFFFF : ( $crc << 1 ) & 0xFFFF; }
	}
	return sprintf( '%04X', $crc );
}

/*
 * One EthSwitch scheme ID for every bank account. This is the default from mesobpay/config.py, a placeholder whose
 * codes scanned in bank apps. Once a bank or EthSwitch issues a real one, set BOOKSTORE_ETHQR_GUID in wp-config.php.
 */
function bookstore_ethqr_guid() { return defined( 'BOOKSTORE_ETHQR_GUID' ) ? BOOKSTORE_ETHQR_GUID : '581b314e257f41bfbbdc6384daa31d16'; }

/* Interbank ETHQR. The amount travels inside the code. */
function bookstore_ethqr_payload( $guid, $bic, $account, $holder, $amount ) {
	$account = preg_replace( '/\s/', '', $account );
	$holder  = substr( $holder, 0, 25 );
	if ( ! preg_match( '/^[A-Za-z0-9]{32}$/', $guid ) || ! $bic || strlen( $account ) > 24 || preg_match( '/[^\x20-\x7E]/', $holder . $account ) ) { return ''; }
	$body = bookstore_tlv( '00', '01' ) . bookstore_tlv( '01', null === $amount ? '11' : '12' )
		. bookstore_tlv( '28', bookstore_tlv( '00', $guid ) . bookstore_tlv( '01', $bic ) . bookstore_tlv( '02', $account ) )
		. bookstore_tlv( '52', '5942' ) . bookstore_tlv( '53', '230' )
		. ( null === $amount ? '' : bookstore_tlv( '54', number_format( (float) $amount, 2, '.', '' ) ) )
		. bookstore_tlv( '58', 'ET' ) . bookstore_tlv( '59', $holder ) . bookstore_tlv( '60', 'Addis Ababa' );
	return $body . bookstore_tlv( '63', bookstore_crc16( $body . '6304' ) );
}

function bookstore_pay_payload( $m, $amount = null ) {
	if ( 'telebirr' === $m['type'] ) {
		$phone = bookstore_pay_phone( $m['number'] );
		return $phone ? bookstore_telebirr_payload( $phone ) : '';
	}
	return bookstore_ethqr_payload( bookstore_ethqr_guid(), bookstore_banks()[ $m['bank'] ][1] ?? '', $m['number'], $m['holder'], $amount );
}

/* ---------- One account as the customer sees it: QR + copyable number ---------- */

function bookstore_copy_row( $label, $shown, $copy ) {
	return '<div class="bs-pay-row"><span><small>' . esc_html( $label ) . '</small><strong>' . esc_html( $shown ) . '</strong></span>'
		. '<button type="button" class="bs-copy" data-copy="' . esc_attr( $copy ) . '" data-done="' . esc_attr__( 'Copied', 'bookstore' ) . '">' . esc_html__( 'Copy', 'bookstore' ) . '</button></div>';
}

function bookstore_pay_card( $m, $amount = null ) {
	$payload = bookstore_pay_payload( $m, $amount );
	$out     = '<div class="bs-pay-card">';
	if ( $payload ) {
		$out .= '<div class="bs-qr" data-qr="' . esc_attr( $payload ) . '" role="img" aria-label="' . esc_attr( sprintf( /* translators: %s: bank or Telebirr */ __( 'QR code to pay with %s', 'bookstore' ), bookstore_am( bookstore_pay_name( $m ) ) ) ) . '"></div>';
	}
	$out .= '<p class="bs-pay-name">' . esc_html( $m['holder'] ) . '<small>' . esc_html( bookstore_am( bookstore_pay_name( $m ) ) ) . '</small></p>';
	$out .= '<div class="bs-pay-info">';
	$out .= bookstore_copy_row( 'telebirr' === $m['type'] ? __( 'Telebirr number', 'bookstore' ) : __( 'Account number', 'bookstore' ), $m['number'], preg_replace( '/\s/', '', $m['number'] ) );
	if ( null !== $amount ) {
		$plain = number_format( (float) $amount, floor( $amount ) == $amount ? 0 : 2, '.', '' );
		$out  .= bookstore_copy_row( __( 'Amount', 'bookstore' ), 'Br ' . number_format( (float) $amount, floor( $amount ) == $amount ? 0 : 2 ), $plain );
	}
	$out .= '<p class="bs-pay-holder">' . esc_html__( 'Check that your app shows this name before you send.', 'bookstore' ) . '</p>';
	return $out . '</div></div>';
}

function bookstore_pay_assets() {
	$dir = get_stylesheet_directory();
	$uri = get_stylesheet_directory_uri();
	wp_enqueue_script( 'bs-qrcode', $uri . '/assets/qrcode.js', array(), '1.4.4', true );
	wp_enqueue_script( 'bs-pay', $uri . '/assets/pay.js', array( 'jquery', 'bs-qrcode' ), filemtime( $dir . '/assets/pay.js' ), true );
}
add_action( 'wp_enqueue_scripts', function () { if ( function_exists( 'is_checkout' ) && is_checkout() ) { bookstore_pay_assets(); } } );

/* ---------- Checkout ---------- */

add_filter( 'woocommerce_payment_gateways', function ( $gateways ) {
	if ( ! class_exists( 'Bookstore_Transfer_Gateway' ) ) {
		class Bookstore_Transfer_Gateway extends WC_Payment_Gateway {
			public function __construct() {
				$this->id           = 'bs_transfer';
				$this->title        = __( 'Pay online: Telebirr or bank', 'bookstore' );
				$this->method_title = __( 'Telebirr or bank transfer', 'bookstore' );
				$this->has_fields   = true;
				$this->enabled      = 'yes';
				$this->order_button_text = __( 'Continue to payment', 'bookstore' );
			}

			public function is_available() { return (bool) bookstore_pay_methods( true ); }

			public function payment_fields() {
				echo '<p>' . esc_html__( 'On the next page you choose Telebirr or a bank and see where to send the money.', 'bookstore' ) . '</p>';
			}

			// The order waits as "not paid yet" and the cart is kept until a receipt is sent.
			public function process_payment( $order_id ) {
				return array( 'result' => 'success', 'redirect' => wc_get_order( $order_id )->get_checkout_payment_url( true ) );
			}
		}
	}
	$gateways[] = 'Bookstore_Transfer_Gateway';
	return $gateways;
} );

/* ---------- The payment page: choose Telebirr or a bank, send, paste the receipt ---------- */

function bookstore_pay_page_waiting( $order ) {
	return $order && 'bs_transfer' === $order->get_payment_method() && $order->has_status( array( 'pending', 'failed' ) )
		&& (int) $order->get_customer_id() === get_current_user_id();
}

/* Why a receipt was refused, in words for the customer. */
function bookstore_refusal( $order ) {
	$check = (array) $order->get_meta( '_bs_check' );
	if ( 'no' !== ( $check['state'] ?? '' ) ) { return ''; }
	$found = (array) ( $check['found'] ?? array() );
	$paid  = empty( $found['date'] ) ? 0 : bookstore_receipt_time( $found['date'], (string) $order->get_meta( '_bs_pay_source' ) );
	switch ( $check['code'] ?? '' ) {
		case 'missing':
			return __( 'We could not find a receipt with this number. Check that you copied all of it.', 'bookstore' );
		case 'unfinished':
			return __( 'Telebirr does not show this payment as completed.', 'bookstore' );
		case 'account':
			return __( 'This receipt is for money sent to a different account.', 'bookstore' );
		case 'name':
			return __( 'The name on this receipt is not the name on our account.', 'bookstore' );
		case 'short':
			return sprintf( /* translators: 1: paid 2: needed */ __( 'This receipt is for Br %1$s, but your order is Br %2$s.', 'bookstore' ), number_format( (float) ( $found['amount'] ?? 0 ), 2 ), number_format( (float) $order->get_total(), 2 ) );
		case 'old':
			return $paid
				? sprintf( /* translators: %s: date */ __( 'This receipt is from another payment, made on %s. Paste the receipt for this order.', 'bookstore' ), wp_date( 'j/n/Y', $paid ) )
				: __( 'This receipt is from another payment. Paste the receipt for this order.', 'bookstore' );
		case 'used':
			return __( 'This receipt was already used for another order.', 'bookstore' );
	}
	return __( 'This receipt does not match your order.', 'bookstore' );
}

add_action( 'woocommerce_receipt_bs_transfer', function ( $order_id ) {
	$order = wc_get_order( $order_id );
	if ( ! bookstore_pay_page_waiting( $order ) ) {
		echo '<p class="bs-paypage-done">' . esc_html__( 'There is nothing to pay for this order.', 'bookstore' ) . ' <a href="' . esc_url( wc_get_account_endpoint_url( 'orders' ) ) . '">' . esc_html__( 'My orders', 'bookstore' ) . '</a></p>';
		return;
	}
	$amount = (float) $order->get_total();
	$types  = array();
	foreach ( bookstore_pay_methods( true ) as $id => $m ) { $types[ 'telebirr' === $m['type'] ? 'telebirr' : 'bank' ][ $id ] = $m; }
	ksort( $types ); // bank, telebirr
	$types  = array_reverse( $types, true ); // Telebirr first
	$names  = array( 'telebirr' => __( 'Telebirr', 'bookstore' ), 'bank' => __( 'Bank', 'bookstore' ) );
	$error  = sanitize_key( $_GET['bs_err'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification -- only picks a message
	$step   = 0;
	$head   = function ( $text ) use ( &$step ) { return '<h2><b aria-hidden="true">' . ( ++$step ) . '</b>' . esc_html( $text ) . '</h2>'; };

	echo '<div class="bs-paypage" data-order="' . (int) $order_id . '">';
	echo '<div class="bs-paypage-total"><span>' . esc_html( sprintf( /* translators: %s: order number */ __( 'Order #%s', 'bookstore' ), $order->get_order_number() ) ) . '</span><strong>'
		. esc_html( sprintf( /* translators: %s: amount */ __( 'Send Br %s', 'bookstore' ), number_format( $amount, floor( $amount ) == $amount ? 0 : 2 ) ) ) . '</strong></div>';
	$refused = bookstore_refusal( $order );
	$last    = (array) $order->get_meta( '_bs_pay' );
	if ( $refused && ! $error ) {
		echo '<div class="bs-refused" role="alert"><span aria-hidden="true">&times;</span><div><strong>' . esc_html__( 'Receipt not accepted', 'bookstore' ) . '</strong><p>' . esc_html( $refused ) . '</p>'
			. '<small>' . esc_html( $order->get_meta( '_bs_pay_ref' ) ) . '</small>'
			. '<form method="post">' . wp_nonce_field( 'bs_pay_' . $order_id, 'bs_pay_nonce', true, false ) . '<input type="hidden" name="bs_pay_order" value="' . (int) $order_id . '">'
			. '<button type="submit" name="bs_pay_ask" value="1">' . esc_html__( 'My receipt is right, ask the support team to check it', 'bookstore' ) . '</button></form></div></div>';
	}
	if ( $error ) { echo '<p class="bs-paypage-alert\" role="alert">' . esc_html( 'ref' === $error ? __( 'Paste your receipt link or transaction number.', 'bookstore' ) : __( 'Choose where you paid.', 'bookstore' ) ) . '</p>'; }
	echo '<form method="post" class="bs-payform">';
	wp_nonce_field( 'bs_pay_' . $order_id, 'bs_pay_nonce' );
	echo '<input type="hidden" name="bs_pay_order" value="' . (int) $order_id . '">';

	echo '<section>' . $head( __( 'How are you paying?', 'bookstore' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts
	echo '<div class="bs-types" role="radiogroup">';
	foreach ( $types as $type => $list ) {
		echo '<label class="bs-opt"><input type="radio" name="bs_pay_type" value="' . esc_attr( $type ) . '"' . checked( true, 1 === count( $types ) || ( ! empty( $last['type'] ) && ( 'telebirr' === $last['type'] ) === ( 'telebirr' === $type ) ), false ) . '><span><i></i>' . esc_html( $names[ $type ] ) . '</span></label>';
	}
	echo '</div>';
	foreach ( $types as $type => $list ) {
		echo '<fieldset class="bs-accounts" data-type="' . esc_attr( $type ) . '" data-count="' . count( $list ) . '" hidden><legend>' . esc_html( 'bank' === $type ? __( 'Which bank?', 'bookstore' ) : __( 'Which number?', 'bookstore' ) ) . '</legend>';
		foreach ( $list as $id => $m ) {
			echo '<label class="bs-opt"><input type="radio" name="bs_pay_method" value="' . esc_attr( $id ) . '"' . checked( $m['number'], $last['number'] ?? '', false ) . '><span><i></i>' . esc_html( 'bank' === $type ? bookstore_am( bookstore_pay_name( $m ) ) : $m['number'] ) . '</span></label>';
		}
		echo '</fieldset>';
	}
	echo '</section>';

	echo '<section class="bs-after" hidden>' . $head( __( 'Send the money', 'bookstore' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
	foreach ( $types as $list ) {
		foreach ( $list as $id => $m ) {
			echo '<div class="bs-pay-panel" data-for="' . esc_attr( $id ) . '" hidden>' . bookstore_pay_card( $m, $amount ) // phpcs:ignore WordPress.Security.EscapeOutput
				. ( 'bank' === $m['type'] ? '<p class="bs-pay-tip">' . esc_html( in_array( $m['bank'], array( 'cbe', 'boa' ), true )
					? __( 'After paying, copy the receipt link from your bank app. Paid from Telebirr? Paste the Telebirr transaction number.', 'bookstore' )
					: __( 'Paid from Telebirr? Paste the Telebirr transaction number and your order confirms faster.', 'bookstore' ) ) . '</p>' : '' )
				. '</div>';
		}
	}
	echo '</section>';

	echo '<section class="bs-after" hidden>' . $head( __( 'Paste your receipt', 'bookstore' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
	echo '<p class="bs-pay-ref"><label for="bs_pay_ref">' . esc_html__( 'Receipt link or transaction number', 'bookstore' ) . '</label>'
		. '<input type="text" id="bs_pay_ref" name="bs_pay_ref" autocomplete="off" maxlength="600" required>'
		. '<small>' . esc_html__( 'You can paste the whole payment message. We find the number in it.', 'bookstore' ) . '</small></p>';
	echo '<button type="submit" class="button bs-pay-send">' . esc_html__( 'I have paid, place order', 'bookstore' ) . '</button></section>';
	echo '</form>';
	$icon = function ( $name, $d ) { return '<svg class="is-' . $name . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round">' . $d . '</svg>'; };
	echo '<dialog class="bs-result" tabindex="-1" aria-labelledby="bs-result-title" aria-live="polite"'
		. ' data-busy-title="' . esc_attr__( 'Checking your payment…', 'bookstore' ) . '" data-busy-text="' . esc_attr__( 'Please keep this page open.', 'bookstore' ) . '"'
		. ' data-lost-title="' . esc_attr__( 'No answer from the shop', 'bookstore' ) . '" data-lost-text="' . esc_attr__( 'Look in My orders before paying or sending again.', 'bookstore' ) . '"'
		. ' data-orders="' . esc_url( wc_get_account_endpoint_url( 'orders' ) ) . '">'
		. '<span class="bs-result-icon" aria-hidden="true">' . $icon( 'ok', '<path d="m5 12.5 4.5 4.5L19 7.5"/>' ) . $icon( 'bad', '<path d="M7 7l10 10M17 7 7 17"/>' ) . $icon( 'wait', '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>' ) . '</span>' // phpcs:ignore -- static markup
		. '<h2 id="bs-result-title"></h2><p></p>'
		. '<a class="button bs-result-go">' . esc_html__( 'See my order', 'bookstore' ) . '</a>'
		. '<button type="button" class="button bs-result-retry">' . esc_html__( 'Try again', 'bookstore' ) . '</button>'
		. '<button type="button" class="bs-result-ask">' . esc_html__( 'My receipt is right, ask the support team to check it', 'bookstore' ) . '</button>'
		. '</dialog></div>';
} );

/* The receipt is sent from the page, which shows the answer in a pop-up. Without scripts it is a normal form. */
add_action( 'template_redirect', function () {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['bs_pay_order'] ) ) { return; }
	$order_id = absint( $_POST['bs_pay_order'] );
	$order    = wc_get_order( $order_id );
	$popup    = ! empty( $_POST['bs_ajax'] );
	$leave    = function ( $url ) use ( $popup ) {
		if ( $popup ) { wp_send_json( array( 'go' => $url ) ); }
		wp_safe_redirect( $url );
		exit;
	};
	if ( ! wp_verify_nonce( sanitize_key( $_POST['bs_pay_nonce'] ?? '' ), 'bs_pay_' . $order_id ) || ! bookstore_pay_page_waiting( $order ) ) {
		$leave( wc_get_account_endpoint_url( 'orders' ) );
	}
	// Show how it ended: refused (still "not paid yet"), waiting for the author, or confirmed.
	$answer = function () use ( $order, $popup, $leave ) {
		$refused = $order->has_status( 'pending' );
		if ( ! $refused && WC()->cart ) { WC()->cart->empty_cart(); }
		if ( ! $popup ) { $leave( $refused ? $order->get_checkout_payment_url( true ) : $order->get_checkout_order_received_url() ); }
		bookstore_lang_pause( false ); // back to the customer's language
		if ( $refused ) {
			wp_send_json( array( 'state' => 'bad', 'title' => __( 'Receipt not accepted', 'bookstore' ), 'text' => bookstore_refusal( $order ) ) );
		}
		$waiting = $order->has_status( 'on-hold' );
		wp_send_json( array(
			'state' => $waiting ? 'wait' : 'ok',
			'title' => $waiting ? __( 'We are checking your payment', 'bookstore' ) : __( 'Payment confirmed', 'bookstore' ),
			'text'  => $waiting ? __( 'We will confirm your order once we see the money. You do not need to pay again.', 'bookstore' ) : __( 'Thank you. We are preparing your books.', 'bookstore' ),
			'url'   => $order->get_checkout_order_received_url(),
		) );
	};

	if ( ! empty( $_POST['bs_pay_ask'] ) ) {
		if ( ! bookstore_refusal( $order ) ) { $leave( $order->get_checkout_payment_url( true ) ); }
		bookstore_lang_pause( true );
		$order->update_status( 'on-hold', __( 'The customer says this receipt is right and asks you to check it.', 'bookstore' ) );
		$answer();
	}
	$m = bookstore_pay_methods( true )[ sanitize_key( wp_unslash( $_POST['bs_pay_method'] ?? '' ) ) ] ?? null;
	list( $source, $ref ) = bookstore_verify_read( substr( sanitize_textarea_field( wp_unslash( $_POST['bs_pay_ref'] ?? '' ) ), 0, 600 ), (array) $m );
	if ( ! $m || strlen( $ref ) < 6 ) { $leave( add_query_arg( 'bs_err', $m ? 'ref' : 'method', $order->get_checkout_payment_url( true ) ) ); }
	bookstore_lang_pause( true ); // notes and emails are written now
	// Keep the account as it was, even if the author changes it later.
	$order->update_meta_data( '_bs_pay', array( 'type' => $m['type'], 'bank' => $m['bank'], 'holder' => $m['holder'], 'number' => $m['number'] ) );
	$order->update_meta_data( '_bs_pay_ref', $ref );
	$order->update_meta_data( '_bs_pay_source', $source );
	$order->add_order_note( sprintf( /* translators: 1: Telebirr or bank 2: reference */ __( 'Customer says they paid by %1$s, transaction %2$s.', 'bookstore' ), bookstore_pay_name( $m ), $ref ) );
	$order->save();
	bookstore_verify_order( $order, 'customer' );
	$answer();
} );

// "Pay" in My account comes back to the same page.
add_filter( 'woocommerce_get_checkout_payment_url', function ( $url, $order ) {
	return 'bs_transfer' === $order->get_payment_method() ? remove_query_arg( 'pay_for_order', $url ) : $url;
}, 10, 2 );
add_filter( 'woocommerce_endpoint_order-pay_title', function () { return __( 'Payment', 'bookstore' ); } );
// Someone may have paid and not pasted the receipt yet: give them a day before an unpaid order is cancelled.
add_filter( 'woocommerce_cancel_unpaid_order', function ( $cancel, $order ) {
	$made = $order->get_date_created();
	return 'bs_transfer' === $order->get_payment_method() && $made && $made->getTimestamp() > time() - DAY_IN_SECONDS ? false : $cancel;
}, 10, 2 );
add_filter( 'wc_order_statuses', function ( $statuses ) {
	if ( isset( $statuses['wc-pending'] ) ) { $statuses['wc-pending'] = __( 'Not paid yet', 'bookstore' ); }
	return $statuses;
}, 20 );

/* ---------- Order page in the admin ---------- */

function bookstore_pay_order_card( $order ) {
	if ( 'bs_transfer' !== $order->get_payment_method() ) { return; }
	$m   = (array) $order->get_meta( '_bs_pay' );
	$ref = (string) $order->get_meta( '_bs_pay_ref' );
	if ( empty( $m['type'] ) ) { return; }
	$same = $ref ? wc_get_orders( array( 'type' => 'shop_order', 'limit' => 5, 'exclude' => array( $order->get_id() ), 'meta_query' => array( array( 'key' => '_bs_pay_ref', 'value' => $ref ) ) ) ) : array(); // phpcs:ignore WordPress.DB.SlowDBQuery
	$used  = 0;
	foreach ( array( $ref, (string) $order->get_meta( '_bs_pay_bankref' ) ) as $number ) { if ( ! $used && '' !== $number ) { $used = bookstore_ref_used( $order->get_id(), $number ); } }
	$wait  = $order->has_status( 'on-hold' );
	$check = (array) $order->get_meta( '_bs_check' );
	$found = (array) ( $check['found'] ?? array() );
	?>
	<section class="bs-card bs-paycheck">
		<div class="bs-card-head"><h2><?php echo esc_html( $wait ? __( 'Check this payment', 'bookstore' ) : __( 'Online payment', 'bookstore' ) ); ?></h2></div>
		<?php if ( ! empty( $check['why'] ) ) : ?><p class="bs-paynote <?php echo 'ok' === $check['state'] ? 'is-ok' : ( 'no' === $check['state'] ? 'is-warn' : '' ); ?>"><?php echo esc_html( $check['why'] ); ?></p><?php endif; ?>
		<dl class="bs-totals">
			<?php foreach ( array( 'payer' => __( 'Paid by', 'bookstore' ), 'receiver' => __( 'Name on receipt', 'bookstore' ), 'account' => __( 'Account on receipt', 'bookstore' ), 'amount' => __( 'Amount on receipt', 'bookstore' ), 'date' => __( 'Date on receipt', 'bookstore' ) ) as $key => $label ) : if ( ! isset( $found[ $key ] ) || '' === $found[ $key ] ) { continue; } ?>
				<div><dt><?php echo esc_html( $label ); ?></dt><dd><?php echo esc_html( 'amount' === $key ? bookstore_money( (float) $found[ $key ] ) : $found[ $key ] ); ?></dd></div>
			<?php endforeach; ?>
			<div><dt><?php esc_html_e( 'Paid to', 'bookstore' ); ?></dt><dd><?php echo esc_html( bookstore_pay_name( $m ) . ' · ' . $m['number'] ); ?></dd></div>
			<div><dt><?php esc_html_e( 'Transaction number', 'bookstore' ); ?></dt><dd><?php echo esc_html( $ref ); ?></dd></div>
			<div class="is-total"><dt><?php esc_html_e( 'Should be', 'bookstore' ); ?></dt><dd><?php echo esc_html( bookstore_money( (float) $order->get_total() ) ); ?></dd></div>
		</dl>
		<?php foreach ( $same as $other ) : ?><p class="bs-paynote is-warn"><?php echo esc_html( sprintf( /* translators: %s: order number */ __( 'Careful: order #%s has the same transaction number.', 'bookstore' ), $other->get_order_number() ) ); ?></p><?php endforeach; ?>
		<?php if ( $used && ! $same ) : ?><p class="bs-paynote is-warn"><?php echo esc_html( sprintf( /* translators: %d: order number */ __( 'Careful: this payment was already used for order #%d.', 'bookstore' ), $used ) ); ?></p><?php endif; ?>
		<?php if ( $wait ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bs-recheck">
				<input type="hidden" name="action" value="bs_verify"><input type="hidden" name="order_id" value="<?php echo (int) $order->get_id(); ?>">
				<?php wp_nonce_field( 'bs_verify_' . $order->get_id() ); ?>
				<label class="screen-reader-text" for="bs-receipt"><?php esc_html_e( 'Another receipt link or number', 'bookstore' ); ?></label>
				<input type="text" id="bs-receipt" name="receipt" autocomplete="off" placeholder="<?php esc_attr_e( 'Another receipt link or number (optional)', 'bookstore' ); ?>">
				<button class="bs-btn"><?php esc_html_e( 'Check again', 'bookstore' ); ?></button>
			</form>
			<p class="bs-paynote"><?php esc_html_e( 'If you confirm by hand, find the money in your own app or SMS first. A screenshot from the customer is not proof.', 'bookstore' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bs-actions bs-sale-actions">
				<input type="hidden" name="action" value="bs_order"><input type="hidden" name="order_id" value="<?php echo (int) $order->get_id(); ?>">
				<?php wp_nonce_field( 'bs_order_' . $order->get_id() ); ?>
				<button class="bs-btn is-primary" name="status" value="processing"><?php esc_html_e( 'Payment received', 'bookstore' ); ?></button>
			</form>
		<?php endif; ?>
	</section>
	<?php
}

/* ---------- Admin: Payments ---------- */

add_action( 'admin_menu', function () {
	add_menu_page( __( 'Payments & delivery', 'bookstore' ), __( 'Payments & delivery', 'bookstore' ), 'manage_woocommerce', 'bookstore-payments', 'bookstore_page_payments', 'dashicons-money-alt', 58 );
} );
add_action( 'admin_enqueue_scripts', function ( $hook ) { if ( 'toplevel_page_bookstore-payments' === $hook ) { bookstore_pay_assets(); } } );

function bookstore_pay_url( $args = array() ) { return add_query_arg( $args, admin_url( 'admin.php?page=bookstore-payments' ) ); }

function bookstore_page_payments() {
	$methods = bookstore_pay_methods();
	$edit    = sanitize_key( $_GET['method'] ?? '' );
	$said    = array( 'saved' => __( 'Saved.', 'bookstore' ), 'deleted' => __( 'Payment account removed.', 'bookstore' ), 'delivery' => __( 'Delivery saved.', 'bookstore' ), 'nopay' => __( 'Not saved: add an online account first, or customers would have no way to pay.', 'bookstore' ), 'badfee' => __( 'Not saved: enter each delivery fee as a number, for example 100.', 'bookstore' ) );
	$errors  = get_transient( 'bs_pay_errors_' . get_current_user_id() );
	delete_transient( 'bs_pay_errors_' . get_current_user_id() );
	if ( $edit ) { bookstore_pay_form( $methods[ $edit ] ?? null, isset( $methods[ $edit ] ) ? $edit : '', $errors ); return; }
	?>
	<div class="wrap bs-page bs-form-page">
		<header class="bs-head"><div><p class="bs-date"><?php esc_html_e( 'How customers pay and what delivery costs', 'bookstore' ); ?></p><h1><?php esc_html_e( 'Payments & delivery', 'bookstore' ); ?></h1></div>
			<div class="bs-actions"><a class="bs-btn is-primary" href="<?php echo esc_url( bookstore_pay_url( array( 'method' => 'new' ) ) ); ?>"><?php esc_html_e( 'Add account', 'bookstore' ); ?></a></div></header>
		<hr class="wp-header-end">
		<?php if ( isset( $said[ $_GET['said'] ?? '' ] ) ) : ?><div class="notice <?php echo in_array( $_GET['said'], array( 'nopay', 'badfee' ), true ) ? 'notice-error' : 'notice-success'; ?>" role="status"><p><?php echo esc_html( $said[ sanitize_key( $_GET['said'] ) ] ); ?></p></div><?php endif; ?>
		<section class="bs-card">
			<?php if ( ! $methods ) : ?>
				<p class="bs-empty"><?php esc_html_e( 'No accounts yet. Until you add one, customers can only pay cash on delivery.', 'bookstore' ); ?></p>
			<?php else : ?>
				<ul class="bs-cats">
					<?php foreach ( $methods as $id => $m ) : ?>
						<li><a href="<?php echo esc_url( bookstore_pay_url( array( 'method' => $id ) ) ); ?>">
							<strong><?php echo esc_html( bookstore_pay_name( $m ) ); ?></strong>
							<span><?php echo esc_html( $m['number'] . ' · ' . $m['holder'] ); ?><?php if ( count( bookstore_name_words( $m['holder'] ) ) < 2 ) : ?> <em class="bs-needname"><?php esc_html_e( 'Add full name', 'bookstore' ); ?></em><?php endif; ?></span>
							<span class="bs-pill <?php echo ! empty( $m['on'] ) ? 'k-ok' : ''; ?>"><?php echo esc_html( ! empty( $m['on'] ) ? __( 'At checkout', 'bookstore' ) : __( 'Off', 'bookstore' ) ); ?></span>
							<i aria-hidden="true">&rsaquo;</i>
						</a></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bs_verify_auto">
			<?php wp_nonce_field( 'bs_verify_auto' ); ?>
			<section class="bs-card">
				<div class="bs-card-head"><h2><?php esc_html_e( 'Checking payments', 'bookstore' ); ?></h2></div>
				<label class="bs-switch"><input type="checkbox" name="auto" value="1"<?php checked( bookstore_verify_auto() ); ?> onchange="this.form.submit()"><i aria-hidden="true"></i><span><?php esc_html_e( 'Confirm orders automatically when the receipt matches', 'bookstore' ); ?></span></label>
				<p class="bs-paynote"><?php esc_html_e( 'Works with Telebirr, CBE and Bank of Abyssinia receipts. Other payments wait for you.', 'bookstore' ); ?></p>
				<noscript><div class="bs-actions bs-sale-actions"><button class="bs-btn is-primary"><?php esc_html_e( 'Save', 'bookstore' ); ?></button></div></noscript>
			</section>
		</form>
		<?php bookstore_delivery_card(); ?>
	</div>
	<?php
}

function bookstore_pay_form( $m, $id, $errors ) {
	$v = ( $errors['values'] ?? array() ) + (array) $m + array( 'type' => 'telebirr', 'bank' => 'cbe', 'holder' => '', 'number' => '', 'on' => 1 );
	$title = $m ? bookstore_pay_name( $m ) : __( 'Add account', 'bookstore' );
	?>
	<div class="wrap bs-page bs-form-page">
		<?php bookstore_crumbs( array( array( __( 'Payments', 'bookstore' ), bookstore_pay_url() ), array( $title, '' ) ) ); ?>
		<header class="bs-head"><div><p class="bs-date"><?php esc_html_e( 'Payment account', 'bookstore' ); ?></p><h1><?php echo esc_html( $title ); ?></h1></div></header>
		<hr class="wp-header-end">
		<?php if ( ! empty( $errors['errors'] ) ) : ?><div class="notice notice-error" role="alert"><p><?php echo esc_html( implode( ' ', $errors['errors'] ) ); ?></p></div><?php endif; ?>
		<?php if ( isset( $_GET['said'] ) ) : ?><div class="notice notice-success" role="status"><p><?php esc_html_e( 'Saved. Scan the code below with your own phone and check the name.', 'bookstore' ); ?></p></div><?php endif; ?>

		<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="bs-payform">
			<input type="hidden" name="action" value="bs_pay_save">
			<input type="hidden" name="method" value="<?php echo esc_attr( $id ); ?>">
			<?php wp_nonce_field( 'bs_pay_save' ); ?>
			<section class="bs-card">
				<label class="bs-field" for="bs-type"><span><?php esc_html_e( 'Kind', 'bookstore' ); ?></span>
					<select id="bs-type" name="type"><option value="telebirr"<?php selected( $v['type'], 'telebirr' ); ?>>Telebirr</option><option value="bank"<?php selected( $v['type'], 'bank' ); ?>><?php esc_html_e( 'Bank account', 'bookstore' ); ?></option></select></label>
				<label class="bs-field" for="bs-bank" data-bank><span><?php esc_html_e( 'Bank', 'bookstore' ); ?></span>
					<select id="bs-bank" name="bank"><?php foreach ( bookstore_banks() as $key => $b ) : ?><option value="<?php echo esc_attr( $key ); ?>"<?php selected( $v['bank'], $key ); ?>><?php echo esc_html( $b[0] ); ?></option><?php endforeach; ?></select></label>
				<label class="bs-field" for="bs-number"><span><?php esc_html_e( 'Phone number or account number', 'bookstore' ); ?></span>
					<input type="text" id="bs-number" name="number" required inputmode="numeric" autocomplete="off" value="<?php echo esc_attr( $v['number'] ); ?>"></label>
				<label class="bs-field" for="bs-holder"><span><?php esc_html_e( 'Name on the account', 'bookstore' ); ?></span>
					<input type="text" id="bs-holder" name="holder" required value="<?php echo esc_attr( $v['holder'] ); ?>">
					<small><?php esc_html_e( 'Exactly as the bank or Telebirr shows it, so customers can check.', 'bookstore' ); ?></small></label>
				<label class="bs-switch"><input type="checkbox" name="on" value="1"<?php checked( ! empty( $v['on'] ) ); ?>><i aria-hidden="true"></i><span><?php esc_html_e( 'Show at checkout', 'bookstore' ); ?></span></label>
			</section>

			<?php if ( $m ) : ?>
				<section class="bs-card">
					<div class="bs-card-head"><h2><?php esc_html_e( 'What customers see', 'bookstore' ); ?></h2></div>
					<?php echo bookstore_pay_card( $m ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts ?>
				</section>
			<?php endif; ?>

			<div class="bs-actions bs-sale-actions bs-spread">
				<button class="bs-btn is-primary" name="do" value="save"><?php esc_html_e( 'Save', 'bookstore' ); ?></button>
				<?php if ( $m ) : ?><button class="bs-link-danger" name="do" value="delete" formnovalidate onclick="return confirm('<?php echo esc_js( __( 'Remove this account?', 'bookstore' ) ); ?>');"><?php esc_html_e( 'Remove account', 'bookstore' ); ?></button><?php endif; ?>
			</div>
		</form>
		<script>
		(function () {
			var type = document.getElementById('bs-type');
			function paint() { document.querySelectorAll('[data-bank]').forEach(function (el) { el.hidden = type.value !== 'bank'; }); }
			type.addEventListener('change', paint);
			paint();
		})();
		</script>
	</div>
	<?php
}

add_action( 'admin_post_bs_pay_save', function () {
	check_admin_referer( 'bs_pay_save' );
	if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( esc_html__( 'You cannot change payment accounts.', 'bookstore' ) ); }
	$methods = bookstore_pay_methods();
	$id      = sanitize_key( $_POST['method'] ?? '' );
	$is_new  = ! isset( $methods[ $id ] );
	if ( 'delete' === ( $_POST['do'] ?? '' ) ) {
		unset( $methods[ $id ] );
		update_option( 'bs_pay_methods', $methods, false );
		wp_safe_redirect( bookstore_pay_url( array( 'said' => 'deleted' ) ) );
		exit;
	}
	$in = wp_unslash( $_POST );
	$v  = array(
		'type'   => 'bank' === ( $in['type'] ?? '' ) ? 'bank' : 'telebirr',
		'bank'   => isset( bookstore_banks()[ $in['bank'] ?? '' ] ) ? $in['bank'] : 'cbe',
		'number' => sanitize_text_field( (string) ( $in['number'] ?? '' ) ),
		'holder' => sanitize_text_field( (string) ( $in['holder'] ?? '' ) ),
		'on'     => empty( $in['on'] ) ? 0 : 1,
	);
	$errors = array();
	if ( 'telebirr' === $v['type'] ) {
		if ( ! bookstore_pay_phone( $v['number'] ) ) { $errors[] = __( 'Enter a Telebirr phone number, for example 0911 234 567.', 'bookstore' ); }
	} elseif ( ! preg_match( '/^\d{6,24}$/', preg_replace( '/\s/', '', $v['number'] ) ) ) {
		$errors[] = __( 'Enter the account number using digits only.', 'bookstore' );
	}
	if ( count( bookstore_name_words( $v['holder'] ) ) < 2 ) {
		$errors[] = __( 'Enter the full name on the account, at least your name and your father\'s name.', 'bookstore' );
	} elseif ( 'bank' === $v['type'] && preg_match( '/[^\x20-\x7E]/', $v['holder'] ) ) {
		$errors[] = __( 'For a bank account, write the name in English letters, as your bank shows it. A bank QR cannot hold other letters.', 'bookstore' );
	}
	if ( $errors ) {
		set_transient( 'bs_pay_errors_' . get_current_user_id(), array( 'errors' => $errors, 'values' => $v ), 60 );
		wp_safe_redirect( bookstore_pay_url( array( 'method' => $is_new ? 'new' : $id ) ) );
		exit;
	}
	if ( $is_new ) { $id = 'm' . strtolower( wp_generate_password( 8, false ) ); }
	$methods[ $id ] = $v;
	update_option( 'bs_pay_methods', $methods, false );
	wp_safe_redirect( bookstore_pay_url( array( 'method' => $id, 'said' => 'saved' ) ) );
	exit;
} );

add_action( 'admin_post_bs_verify_auto', function () {
	check_admin_referer( 'bs_verify_auto' );
	if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( esc_html__( 'You cannot change payment settings.', 'bookstore' ) ); }
	update_option( 'bs_verify_auto', empty( $_POST['auto'] ) ? 'no' : 'yes' );
	wp_safe_redirect( bookstore_pay_url( array( 'said' => 'saved' ) ) );
	exit;
} );

/* ---------- Delivery fees and cash on delivery (the author decides) ---------- */

function bookstore_cod_where() {
	$v = get_option( 'bs_cod_where', 'addis' );
	return in_array( $v, array( 'addis', 'all', 'off' ), true ) ? $v : 'addis';
}

/* The flat-rate method of the Addis Ababa zone and of the rest-of-Ethiopia zone. */
function bookstore_delivery_methods() {
	$out = array( 'addis' => null, 'other' => null );
	foreach ( WC_Shipping_Zones::get_zones() as $zone ) {
		$key = '';
		foreach ( $zone['zone_locations'] as $place ) {
			if ( 'state' === $place->type && 'ET:AA' === $place->code ) { $key = 'addis'; }
			if ( 'country' === $place->type && 'ET' === $place->code ) { $key = 'other'; }
		}
		foreach ( $key ? $zone['shipping_methods'] : array() as $method ) {
			if ( 'flat_rate' === $method->id ) { $out[ $key ] = $method; break; }
		}
	}
	return $out;
}

function bookstore_delivery_card() {
	$labels = array( 'addis' => __( 'Delivery in Addis Ababa (Br)', 'bookstore' ), 'other' => __( 'Delivery to other regions (Br)', 'bookstore' ) );
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="bs_delivery">
		<?php wp_nonce_field( 'bs_delivery' ); ?>
		<section class="bs-card">
			<div class="bs-card-head"><h2><?php esc_html_e( 'Delivery', 'bookstore' ); ?></h2></div>
			<?php foreach ( bookstore_delivery_methods() as $key => $method ) : if ( ! $method ) { continue; } ?>
				<label class="bs-field" for="bs-fee-<?php echo esc_attr( $key ); ?>"><span><?php echo esc_html( $labels[ $key ] ); ?></span>
					<input type="number" id="bs-fee-<?php echo esc_attr( $key ); ?>" name="fee[<?php echo esc_attr( $key ); ?>]" min="0" step="1" required value="<?php echo esc_attr( $method->get_option( 'cost' ) ); ?>"></label>
			<?php endforeach; ?>
			<label class="bs-field" for="bs-cod"><span><?php esc_html_e( 'Cash on delivery', 'bookstore' ); ?></span>
				<select id="bs-cod" name="cod">
					<option value="addis"<?php selected( bookstore_cod_where(), 'addis' ); ?>><?php esc_html_e( 'In Addis Ababa only', 'bookstore' ); ?></option>
					<option value="all"<?php selected( bookstore_cod_where(), 'all' ); ?>><?php esc_html_e( 'Everywhere in Ethiopia', 'bookstore' ); ?></option>
					<option value="off"<?php selected( bookstore_cod_where(), 'off' ); ?>><?php esc_html_e( 'Not offered', 'bookstore' ); ?></option>
				</select></label>
			<div class="bs-actions bs-sale-actions"><button class="bs-btn is-primary"><?php esc_html_e( 'Save delivery', 'bookstore' ); ?></button></div>
		</section>
	</form>
	<?php
}

add_action( 'admin_post_bs_delivery', function () {
	check_admin_referer( 'bs_delivery' );
	if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( esc_html__( 'You cannot change delivery settings.', 'bookstore' ) ); }
	$cod  = sanitize_key( $_POST['cod'] ?? '' );
	$cod  = in_array( $cod, array( 'addis', 'all', 'off' ), true ) ? $cod : 'addis';
	$fees = array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['fee'] ?? array() ) );
	// Outside the cash area an online account is the only way to pay.
	$said = 'all' !== $cod && ! bookstore_pay_methods( true ) ? 'nopay' : 'delivery';
	foreach ( $fees as $fee ) { if ( ! is_numeric( $fee ) || $fee < 0 ) { $said = 'badfee'; } }
	if ( 'delivery' === $said ) {
		foreach ( bookstore_delivery_methods() as $key => $method ) {
			if ( ! $method || ! isset( $fees[ $key ] ) ) { continue; }
			$option = $method->get_instance_option_key();
			update_option( $option, array_merge( (array) get_option( $option, array() ), array( 'cost' => $fees[ $key ] ) ) );
		}
		update_option( 'bs_cod_where', $cod );
		WC_Cache_Helper::get_transient_version( 'shipping', true ); // forget old delivery prices in open carts
		if ( function_exists( 'bookstore_purge_cache' ) ) { bookstore_purge_cache(); }
	}
	wp_safe_redirect( bookstore_pay_url( array( 'said' => $said ) ) );
	exit;
} );

add_filter( 'woocommerce_available_payment_gateways', function ( $gateways ) {
	if ( is_admin() && ! wp_doing_ajax() ) { return $gateways; }
	$where  = bookstore_cod_where();
	$region = WC()->customer ? WC()->customer->get_shipping_state() : '';
	// With no region chosen yet, cash stays visible; choosing one redraws this list.
	if ( 'off' === $where || ( 'addis' === $where && $region && 'AA' !== $region && bookstore_pay_methods( true ) ) ) { unset( $gateways['cod'] ); }
	return $gateways;
} );

add_filter( 'woocommerce_gateway_description', function ( $text, $id ) {
	if ( 'cod' !== $id ) { return $text; }
	return 'addis' === bookstore_cod_where() ? __( 'Pay in cash when your books arrive. Available in Addis Ababa.', 'bookstore' ) : __( 'Pay in cash when your books arrive.', 'bookstore' );
}, 10, 2 );
