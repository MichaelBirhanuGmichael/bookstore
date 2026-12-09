<?php
/**
 * Admin: "Verify payment". Paste any receipt and see whether the money reached one of the shop's accounts.
 * Only reads: no order is created or changed and the transaction stays unused.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

add_action( 'admin_menu', function () {
	add_menu_page( __( 'Verify payment', 'bookstore' ), __( 'Verify payment', 'bookstore' ), 'manage_woocommerce', 'bookstore-verify', 'bookstore_page_verify', 'dashicons-yes-alt', 57 );
} );

/* Try the receipt against every saved account and keep the closest answer. */
function bookstore_verify_any( $raw, $expect ) {
	$seen  = array();
	$best  = null;
	$asked = array();
	foreach ( bookstore_pay_methods() as $m ) {
		list( $source, $id ) = bookstore_verify_read( $raw, $m );
		$c           = bookstore_check_receipt( $m, $source, $id, $expect, null, 0, $seen );
		$c['source'] = $source;
		$c['method'] = $m;
		if ( 'ok' === $c['state'] ) { return $c; }
		$asked[ $source ] = true;
		// Otherwise keep the most useful answer: our account matched, then a receipt that was found and names who was paid.
		$score = ( $c['mine'] ? 4 : 0 ) + ( $c['found'] ? 2 : 0 ) + ( empty( $c['found']['receiver'] ) ? 0 : 1 );
		if ( ! $best || $score > $best['score'] ) { $best = $c + array( 'score' => $score ); }
	}
	// An FT number can be CBE's or Abyssinia's; say so when neither has it.
	if ( $best && ! $best['found'] && isset( $asked['cbe_ft'], $asked['boa'] ) ) {
		$best['state'] = 'manual';
		$best['why']   = __( 'Neither Abyssinia nor CBE showed a receipt for this FT number. Check the number, or paste the receipt link.', 'bookstore' );
	}
	return $best;
}

function bookstore_page_verify() {
	$raw    = '';
	$amount = '';
	$result = null;
	if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST['bs_receipt'] ) && current_user_can( 'manage_woocommerce' ) ) {
		check_admin_referer( 'bs_check_receipt' );
		$raw    = substr( trim( sanitize_textarea_field( wp_unslash( $_POST['bs_receipt'] ) ) ), 0, 600 );
		$amount = sanitize_text_field( wp_unslash( $_POST['bs_amount'] ?? '' ) );
		if ( '' !== $raw ) {
			$result = bookstore_verify_any( $raw, is_numeric( $amount ) ? (float) $amount : null );
			if ( $result ) { bookstore_log_check( $result, 'author', $result['method'], bookstore_verify_read( $raw, $result['method'] )[1] ); }
		}
	}
	?>
	<div class="wrap bs-page bs-form-page">
		<header class="bs-head"><div><p class="bs-date"><?php esc_html_e( 'See whether money really reached you', 'bookstore' ); ?></p><h1><?php esc_html_e( 'Verify payment', 'bookstore' ); ?></h1></div></header>
		<hr class="wp-header-end">

		<?php if ( ! bookstore_pay_methods() ) : ?>
			<section class="bs-card"><p class="bs-empty"><?php esc_html_e( 'Add your Telebirr or bank account first.', 'bookstore' ); ?> <a href="<?php echo esc_url( bookstore_pay_url( array( 'method' => 'new' ) ) ); ?>"><?php esc_html_e( 'Add account', 'bookstore' ); ?></a></p></section>
		<?php else : ?>
			<form method="post" id="bs-verify-form">
				<?php wp_nonce_field( 'bs_check_receipt' ); ?>
				<section class="bs-card">
					<label class="bs-field" for="bs-receipt"><span><?php esc_html_e( 'Receipt link, payment SMS or transaction number', 'bookstore' ); ?></span>
						<textarea id="bs-receipt" name="bs_receipt" rows="3" required maxlength="600" placeholder="https://mbreciept.cbe.com.et/..."><?php echo esc_textarea( $raw ); ?></textarea></label>
					<label class="bs-field bs-short" for="bs-amount"><span><?php esc_html_e( 'Amount you expect, Br (optional)', 'bookstore' ); ?></span>
						<input type="number" id="bs-amount" name="bs_amount" min="0" step="0.01" value="<?php echo esc_attr( $amount ); ?>"></label>
					<div class="bs-actions bs-sale-actions"><button class="bs-btn is-primary" data-busy="<?php esc_attr_e( 'Checking...', 'bookstore' ); ?>"><?php esc_html_e( 'Check payment', 'bookstore' ); ?></button></div>
				</section>
			</form>
			<script>
			document.getElementById('bs-verify-form').addEventListener('submit', function () {
				var b = this.querySelector('[data-busy]'); b.textContent = b.getAttribute('data-busy'); b.disabled = true;
			});
			</script>
		<?php endif; ?>

		<?php if ( $result ) : bookstore_verify_result( $result ); endif; ?>
		<?php bookstore_verify_history(); ?>
	</div>
	<?php
}

function bookstore_verify_result( $c ) {
	$f     = $c['found'];
	$m     = $c['method'];
	$state = 'ok' === $c['state'] ? 'ok' : ( 'no' === $c['state'] ? 'no' : 'wait' );
	$title = array( 'ok' => __( 'This money reached you', 'bookstore' ), 'no' => __( 'Do not accept this payment', 'bookstore' ), 'wait' => __( 'Could not check this one', 'bookstore' ) );
	$why   = 'later' === $c['state'] ? __( 'The receipt site did not answer. Press Check payment again.', 'bookstore' ) : $c['why'];
	$names = array( 'telebirr' => 'Telebirr', 'cbe' => 'Commercial Bank of Ethiopia', 'cbe_ft' => 'Commercial Bank of Ethiopia', 'boa' => 'Bank of Abyssinia' );
	$paid  = isset( $f['date'] ) ? bookstore_receipt_time( $f['date'], $c['source'] ) : 0;
	$rows  = array();
	if ( $f ) {
		$rows[ __( 'Receipt from', 'bookstore' ) ] = $names[ $c['source'] ] ?? '';
		$rows[ __( 'Amount', 'bookstore' ) ]       = null === $f['amount'] ? '' : bookstore_money( (float) $f['amount'] );
		$rows[ __( 'Paid by', 'bookstore' ) ]      = $f['payer'];
		$rows[ __( 'Paid to', 'bookstore' ) ]      = trim( $f['receiver'] . ( $f['account'] ? ' · ' . $f['account'] : '' ), ' ·' );
		$rows[ __( 'Sent to', 'bookstore' ) ]      = $f['sent_to'] ?? '';
		$rows[ __( 'When', 'bookstore' ) ]         = $paid ? wp_date( 'j M Y, H:i', $paid, new DateTimeZone( 'Africa/Addis_Ababa' ) ) . ' (' . sprintf( /* translators: %s: time */ __( '%s ago', 'bookstore' ), human_time_diff( $paid ) ) . ')' : $f['date'];
		$rows[ __( 'Transaction number', 'bookstore' ) ] = $f['reference'];
		if ( $c['mine'] ) { $rows[ __( 'Your account', 'bookstore' ) ] = bookstore_pay_name( $m ) . ' · ' . $m['number']; }
	}
	?>
	<section class="bs-card bs-result is-<?php echo esc_attr( $state ); ?>" role="status">
		<div class="bs-verdict"><i aria-hidden="true"><?php echo 'ok' === $state ? '&#10003;' : ( 'no' === $state ? '&#10005;' : '!' ); ?></i>
			<div><h2><?php echo esc_html( $title[ $state ] ); ?></h2><p><?php echo esc_html( $why ); ?></p></div></div>
		<?php if ( array_filter( $rows ) ) : ?>
			<dl class="bs-totals">
				<?php foreach ( array_filter( $rows ) as $label => $value ) : ?><div><dt><?php echo esc_html( $label ); ?></dt><dd><?php echo esc_html( $value ); ?></dd></div><?php endforeach; ?>
			</dl>
		<?php endif; ?>
		<p class="bs-paynote"><?php esc_html_e( 'This is only a check. No order changes.', 'bookstore' ); ?></p>
	</section>
	<?php
}

/* The last checks, newest first. A row opens its order. */
function bookstore_verify_history() {
	global $wpdb;
	$rows = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}bs_checks ORDER BY id DESC LIMIT 25" );
	if ( ! $rows ) { return; }
	// Customers with three or more refused receipts this week.
	$bad = array();
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT user_id, COUNT(DISTINCT order_id) AS n FROM {$wpdb->prefix}bs_checks WHERE state = 'no' AND user_id > 0 AND at > %d GROUP BY user_id HAVING n >= 3", time() - WEEK_IN_SECONDS ) ) as $b ) { $bad[ $b->user_id ] = (int) $b->n; }
	$words = array( 'ok' => __( 'Matched', 'bookstore' ), 'no' => __( 'Refused', 'bookstore' ), 'manual' => __( 'Needs you', 'bookstore' ), 'later' => __( 'No answer', 'bookstore' ) );
	?>
	<section class="bs-card bs-history">
		<div class="bs-card-head"><h2><?php esc_html_e( 'Recent checks', 'bookstore' ); ?></h2></div>
		<ul>
			<?php foreach ( $rows as $r ) :
				$user  = $r->user_id ? get_userdata( $r->user_id ) : null;
				$name  = $r->order_id ? ( $user ? ( trim( $user->first_name . ' ' . $user->last_name ) ?: $user->display_name ) : __( 'Customer', 'bookstore' ) ) : __( 'Your own check', 'bookstore' );
				$order = $r->order_id ? wc_get_order( $r->order_id ) : null;
				$bits  = array_filter( array( $r->order_id ? '#' . $r->order_id : '', null === $r->amount ? '' : bookstore_money( (float) $r->amount ), $r->account, $r->ref ) );
				?>
				<li><<?php echo $order ? 'a href="' . esc_url( admin_url( 'admin.php?page=bookstore-orders&order=' . (int) $r->order_id ) ) . '"' : 'div'; // phpcs:ignore WordPress.Security.EscapeOutput ?> class="bs-check">
					<em class="is-<?php echo esc_attr( $r->state ); ?>"><?php echo esc_html( $words[ $r->state ] ?? $r->state ); ?></em>
					<span><strong><?php echo esc_html( $name ); ?><?php if ( isset( $bad[ $r->user_id ] ) ) : ?> <b><?php echo esc_html( sprintf( /* translators: %d: count */ __( '%d refused this week', 'bookstore' ), $bad[ $r->user_id ] ) ); ?></b><?php endif; ?></strong>
						<small><?php echo esc_html( $r->why ); ?></small><small><?php echo esc_html( implode( ' · ', $bits ) ); ?></small></span>
					<time><?php echo esc_html( sprintf( /* translators: %s: time */ __( '%s ago', 'bookstore' ), human_time_diff( (int) $r->at ) ) ); ?></time>
					<i aria-hidden="true"><?php echo $order ? '&rsaquo;' : ''; ?></i>
				</<?php echo $order ? 'a' : 'div'; ?>></li>
			<?php endforeach; ?>
		</ul>
	</section>
	<?php
}

