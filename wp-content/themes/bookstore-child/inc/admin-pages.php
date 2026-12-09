<?php
/**
 * The two pages WooCommerce does not give in a simple form: Overview (sales, orders to act on, stock) and Customers.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

const BOOKSTORE_SOLD = array( 'processing', 'packed', 'sent', 'completed' ); // statuses that count as a sale

add_action( 'admin_menu', function () {
	add_menu_page( __( 'Overview', 'bookstore' ), __( 'Overview', 'bookstore' ), 'manage_woocommerce', 'bookstore-home', 'bookstore_page_overview', 'dashicons-chart-bar', 1 );
	add_menu_page( __( 'Customers', 'bookstore' ), __( 'Customers', 'bookstore' ), 'manage_woocommerce', 'bookstore-customers', 'bookstore_page_customers', 'dashicons-groups', 57 );
}, 20 );
// Overview replaces the WordPress dashboard.
add_action( 'load-index.php', function () {
	if ( bookstore_simple_admin() && current_user_can( 'manage_woocommerce' ) && empty( $_GET['page'] ) ) {
		wp_safe_redirect( admin_url( 'admin.php?page=bookstore-home' ) );
		exit;
	}
} );

/* ---------- Helpers ---------- */
function bookstore_money( $n ) {
	return wp_strip_all_tags( html_entity_decode( wc_price( $n, array( 'decimals' => ( floor( $n ) == $n ) ? 0 : 2 ) ), ENT_QUOTES, 'UTF-8' ) );
}
function bookstore_region( $order ) {
	$code = $order->get_shipping_state();
	if ( ! $code ) { return $order->get_shipping_city(); }
	$states = WC()->countries->get_states( 'ET' );
	return $states[ $code ] ?? $code;
}
/* Phones are saved as +251...; let the author type 0911 234 567 the local way. */
function bookstore_search_term( $q ) {
	$q = ltrim( trim( $q ), '#' );
	if ( preg_match( '/^0[0-9 -]{6,}$/', $q ) ) { return substr( preg_replace( '/\D/', '', $q ), 1 ); }
	return $q;
}
function bookstore_items_text( $order ) {
	$out = array();
	foreach ( $order->get_items() as $item ) { $out[] = $item->get_name() . ' × ' . $item->get_quantity(); }
	return implode( ', ', $out );
}
function bookstore_pill( $order ) {
	return '<span class="bs-pill s-' . esc_attr( $order->get_status() ) . '">' . esc_html( wc_get_order_status_name( $order->get_status() ) ) . '</span>';
}

/* Sales for the last $days days, with the same length of time before it for comparison. */
function bookstore_stats( $days ) {
	$tz    = wp_timezone();
	$start = ( new DateTimeImmutable( 'today', $tz ) )->modify( '-' . ( $days - 1 ) . ' days' );
	$prev  = $start->modify( '-' . $days . ' days' );
	$zero  = array( 'sales' => 0.0, 'orders' => 0, 'books' => 0 );
	$out   = array( 'now' => $zero, 'before' => $zero, 'daily' => array(), 'top' => array(), 'regions' => array() );
	for ( $i = 0; $i < $days; $i++ ) { $out['daily'][ $start->modify( "+$i days" )->format( 'Y-m-d' ) ] = 0.0; }

	$orders = wc_get_orders( array( 'type' => 'shop_order', 'limit' => -1, 'status' => BOOKSTORE_SOLD, 'date_created' => '>=' . $prev->getTimestamp() ) );
	foreach ( $orders as $o ) {
		$made = $o->get_date_created();
		if ( ! $made ) { continue; }
		$current = $made->getTimestamp() >= $start->getTimestamp();
		$bucket  = $current ? 'now' : 'before';
		$total   = (float) $o->get_total() - (float) $o->get_total_refunded();
		$out[ $bucket ]['sales'] += $total;
		$out[ $bucket ]['orders']++;
		foreach ( $o->get_items() as $item ) {
			$out[ $bucket ]['books'] += $item->get_quantity();
			if ( $current ) {
				$name = $item->get_name();
				if ( ! isset( $out['top'][ $name ] ) ) { $out['top'][ $name ] = array( 'qty' => 0, 'sales' => 0.0 ); }
				$out['top'][ $name ]['qty']   += $item->get_quantity();
				$out['top'][ $name ]['sales'] += (float) $item->get_total();
			}
		}
		if ( $current ) {
			$day = ( new DateTimeImmutable( '@' . $made->getTimestamp() ) )->setTimezone( $tz )->format( 'Y-m-d' );
			if ( isset( $out['daily'][ $day ] ) ) { $out['daily'][ $day ] += $total; }
			$region = bookstore_region( $o ) ?: __( 'Not given', 'bookstore' );
			$out['regions'][ $region ] = ( $out['regions'][ $region ] ?? 0 ) + 1;
		}
	}
	uasort( $out['top'], function ( $a, $b ) { return $b['qty'] <=> $a['qty']; } );
	arsort( $out['regions'] );
	return $out;
}

/* "Up 12% on the 30 days before": arrow and words, never colour alone. */
function bookstore_change( $now, $before, $days ) {
	if ( $before <= 0 ) { return '<span class="bs-change">' . esc_html__( 'Nothing earlier to compare', 'bookstore' ) . '</span>'; }
	$pct = (int) round( ( $now - $before ) / $before * 100 );
	if ( 0 === $pct ) { return '<span class="bs-change">' . esc_html__( 'Same as before', 'bookstore' ) . '</span>'; }
	/* translators: 1: percent 2: number of days */
	$text = sprintf( $pct > 0 ? __( '▲ %1$d%% on the %2$d days before', 'bookstore' ) : __( '▼ %1$d%% on the %2$d days before', 'bookstore' ), abs( $pct ), $days );
	return '<span class="bs-change ' . ( $pct > 0 ? 'is-up' : 'is-down' ) . '">' . esc_html( $text ) . '</span>';
}

/* ---------- Overview ---------- */
function bookstore_page_overview() {
	$days = isset( $_GET['range'] ) ? (int) $_GET['range'] : 30;
	if ( ! in_array( $days, array( 7, 30, 90 ), true ) ) { $days = 30; }
	$s          = bookstore_stats( $days );
	$orders_url = admin_url( 'admin.php?page=bookstore-orders' );
	$me         = wp_get_current_user();
	$hour       = (int) wp_date( 'G' );
	$greet      = $hour < 12 ? __( 'Good morning', 'bookstore' ) : ( $hour < 18 ? __( 'Good afternoon', 'bookstore' ) : __( 'Good evening', 'bookstore' ) );

	// Money still to be collected on delivery.
	$cash = 0.0;
	foreach ( wc_get_orders( array( 'type' => 'shop_order', 'limit' => -1, 'status' => array( 'processing', 'packed', 'sent' ), 'payment_method' => 'cod' ) ) as $o ) { $cash += (float) $o->get_total(); }

	$low   = (int) get_option( 'woocommerce_notify_low_stock_amount', 2 );
	$books = wc_get_products( array( 'limit' => -1, 'status' => 'publish' ) );
	usort( $books, function ( $a, $b ) { return ( $a->get_stock_quantity() ?? PHP_INT_MAX ) <=> ( $b->get_stock_quantity() ?? PHP_INT_MAX ); } );

	$avg_now    = $s['now']['orders'] ? $s['now']['sales'] / $s['now']['orders'] : 0;
	$avg_before = $s['before']['orders'] ? $s['before']['sales'] / $s['before']['orders'] : 0;
	$metrics    = array(
		array( __( 'Sales', 'bookstore' ), bookstore_money( $s['now']['sales'] ), bookstore_change( $s['now']['sales'], $s['before']['sales'], $days ) ),
		array( __( 'Orders', 'bookstore' ), number_format_i18n( $s['now']['orders'] ), bookstore_change( $s['now']['orders'], $s['before']['orders'], $days ) ),
		array( __( 'Books sold', 'bookstore' ), number_format_i18n( $s['now']['books'] ), bookstore_change( $s['now']['books'], $s['before']['books'], $days ) ),
		array( __( 'Average order', 'bookstore' ), bookstore_money( round( $avg_now ) ), bookstore_change( $avg_now, $avg_before, $days ) ),
	);
	$steps = array(
		'on-hold'    => array( __( 'Awaiting payment', 'bookstore' ), __( 'Check the payment', 'bookstore' ) ),
		'processing' => array( __( 'New', 'bookstore' ), __( 'Pack these', 'bookstore' ) ),
		'packed'     => array( __( 'Packed', 'bookstore' ), __( 'Send these', 'bookstore' ) ),
		'sent'       => array( __( 'Sent', 'bookstore' ), __( 'On the way', 'bookstore' ) ),
		'completed'  => array( __( 'Delivered', 'bookstore' ), __( 'All time', 'bookstore' ) ),
	);
	$best = max( $s['daily'] );
	?>
	<div class="wrap bs-page">
		<header class="bs-head">
			<div>
				<p class="bs-date"><?php echo esc_html( wp_date( 'l, j F' ) ); ?></p>
				<h1><?php echo esc_html( $greet . ', ' . ( $me->first_name ?: $me->display_name ) ); ?></h1>
			</div>
			<div class="bs-actions">
				<a class="bs-btn" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View shop', 'bookstore' ); ?></a>
				<a class="bs-btn is-primary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=product' ) ); ?>"><?php esc_html_e( 'Add a book', 'bookstore' ); ?></a>
			</div>
		</header>
		<hr class="wp-header-end">

		<section class="bs-card" aria-labelledby="bs-h-steps">
			<div class="bs-card-head"><h2 id="bs-h-steps"><?php esc_html_e( 'Orders to handle', 'bookstore' ); ?></h2>
				<?php if ( $cash > 0 ) : ?><span class="bs-note"><?php echo esc_html( sprintf( /* translators: %s: amount */ __( 'Cash to collect on delivery: %s', 'bookstore' ), bookstore_money( $cash ) ) ); ?></span><?php endif; ?>
			</div>
			<div class="bs-steps">
				<?php foreach ( $steps as $status => $label ) : $n = (int) wc_orders_count( $status ); ?>
					<a class="bs-step<?php echo ( $n && in_array( $status, array( 'on-hold', 'processing', 'packed' ), true ) ) ? ' is-todo' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'status', $status, $orders_url ) ); ?>">
						<span class="bs-step-name"><?php echo esc_html( $label[0] ); ?></span><b><?php echo esc_html( number_format_i18n( $n ) ); ?></b><span class="bs-step-hint"><?php echo esc_html( $label[1] ); ?></span>
					</a>
				<?php endforeach; ?>
			</div>
		</section>

		<div class="bs-section-head">
			<h2><?php esc_html_e( 'Sales', 'bookstore' ); ?></h2>
			<nav class="bs-segment" aria-label="<?php esc_attr_e( 'Time range', 'bookstore' ); ?>">
				<?php foreach ( array( 7, 30, 90 ) as $r ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=bookstore-home&range=' . $r ) ); ?>"<?php echo $r === $days ? ' class="is-on" aria-current="true"' : ''; ?>><?php echo esc_html( sprintf( /* translators: %d: days */ __( '%d days', 'bookstore' ), $r ) ); ?></a>
				<?php endforeach; ?>
			</nav>
		</div>

		<div class="bs-metrics">
			<?php foreach ( $metrics as $m ) : ?>
				<div class="bs-card bs-metric"><span class="bs-label"><?php echo esc_html( $m[0] ); ?></span><b><?php echo esc_html( $m[1] ); ?></b><?php echo wp_kses_post( $m[2] ); ?></div>
			<?php endforeach; ?>
		</div>

		<section class="bs-card" aria-labelledby="bs-h-chart">
			<div class="bs-card-head"><h2 id="bs-h-chart"><?php esc_html_e( 'Sales by day', 'bookstore' ); ?></h2>
				<?php if ( $best > 0 ) : ?><span class="bs-note"><?php echo esc_html( sprintf( /* translators: %s: amount */ __( 'Best day: %s', 'bookstore' ), bookstore_money( $best ) ) ); ?></span><?php endif; ?>
			</div>
			<?php if ( $best <= 0 ) : ?>
				<p class="bs-empty"><?php esc_html_e( 'No sales in this period yet.', 'bookstore' ); ?></p>
			<?php else : ?>
				<div class="bs-chart" role="img" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: days 2: amount */ __( 'Sales over the last %1$d days, %2$s in total', 'bookstore' ), $days, bookstore_money( $s['now']['sales'] ) ) ); ?>">
					<?php foreach ( $s['daily'] as $day => $value ) : ?>
						<span class="bs-bar" data-tip="<?php echo esc_attr( wp_date( 'j M', strtotime( $day . ' 12:00' ) ) . ' · ' . bookstore_money( $value ) ); ?>"><i style="height:<?php echo esc_attr( $value > 0 ? max( 3, round( $value / $best * 100, 1 ) ) : 0 ); ?>%"></i></span>
					<?php endforeach; ?>
				</div>
				<div class="bs-axis"><span><?php echo esc_html( wp_date( 'j M', strtotime( array_key_first( $s['daily'] ) . ' 12:00' ) ) ); ?></span><span><?php esc_html_e( 'Today', 'bookstore' ); ?></span></div>
			<?php endif; ?>
		</section>

		<section class="bs-card" aria-labelledby="bs-h-recent">
				<div class="bs-card-head"><h2 id="bs-h-recent"><?php esc_html_e( 'Latest orders', 'bookstore' ); ?></h2><a href="<?php echo esc_url( $orders_url ); ?>"><?php esc_html_e( 'See all', 'bookstore' ); ?></a></div>
				<?php $recent = wc_get_orders( array( 'type' => 'shop_order', 'limit' => 7, 'orderby' => 'date', 'order' => 'DESC' ) ); ?>
				<?php if ( ! $recent ) : ?>
					<p class="bs-empty"><?php esc_html_e( 'No orders yet. They appear here as soon as someone buys a book.', 'bookstore' ); ?></p>
				<?php else : ?>
					<ul class="bs-list">
						<?php foreach ( $recent as $o ) : ?>
							<li><a href="<?php echo esc_url( $o->get_edit_order_url() ); ?>">
								<span class="bs-main"><strong><?php echo esc_html( trim( $o->get_formatted_billing_full_name() ) ?: __( 'Customer', 'bookstore' ) ); ?></strong>
									<small><?php echo esc_html( '#' . $o->get_order_number() . ' · ' . bookstore_items_text( $o ) ); ?></small>
									<small><?php echo esc_html( implode( ' · ', array_filter( array( bookstore_region( $o ), $o->get_billing_phone(), $o->get_date_created() ? $o->get_date_created()->date_i18n( 'j M, H:i' ) : '' ) ) ) ); ?></small></span>
								<span class="bs-end"><strong><?php echo esc_html( bookstore_money( (float) $o->get_total() ) ); ?></strong><?php echo wp_kses_post( bookstore_pill( $o ) ); ?></span>
							</a></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</section>

		<div class="bs-trio">
				<section class="bs-card" aria-labelledby="bs-h-stock">
					<div class="bs-card-head"><h2 id="bs-h-stock"><?php esc_html_e( 'Stock', 'bookstore' ); ?></h2><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=product' ) ); ?>"><?php esc_html_e( 'All books', 'bookstore' ); ?></a></div>
					<?php if ( ! $books ) : ?><p class="bs-empty"><?php esc_html_e( 'No books yet.', 'bookstore' ); ?></p><?php endif; ?>
					<ul class="bs-list">
						<?php foreach ( array_slice( $books, 0, 6 ) as $book ) :
							$qty = $book->get_stock_quantity();
							if ( ! $book->is_in_stock() ) {
								$tag = array( 'out', __( 'Sold out', 'bookstore' ) );
							} elseif ( null !== $qty && $qty <= $low ) {
								$tag = array( 'low', sprintf( /* translators: %d: copies */ __( 'Low: %d left', 'bookstore' ), $qty ) );
							} else {
								$tag = array( 'ok', null === $qty ? __( 'In stock', 'bookstore' ) : sprintf( /* translators: %d: copies */ __( '%d left', 'bookstore' ), $qty ) );
							}
							?>
							<li><a href="<?php echo esc_url( get_edit_post_link( $book->get_id() ) ); ?>">
								<span class="bs-thumb" aria-hidden="true"><?php echo $book->get_image( 'woocommerce_thumbnail', array( 'class' => 'bs-cover', 'alt' => '' ) ); // phpcs:ignore -- WooCommerce and the theme escape this ?></span>
								<span class="bs-main"><strong><?php echo esc_html( $book->get_name() ); ?></strong><small><?php echo esc_html( bookstore_money( (float) $book->get_price() ) ); ?></small></span>
								<span class="bs-pill k-<?php echo esc_attr( $tag[0] ); ?>"><?php echo esc_html( $tag[1] ); ?></span>
							</a></li>
						<?php endforeach; ?>
					</ul>
				</section>

				<section class="bs-card" aria-labelledby="bs-h-top">
					<div class="bs-card-head"><h2 id="bs-h-top"><?php esc_html_e( 'Best sellers', 'bookstore' ); ?></h2></div>
					<?php
					$top = array();
					foreach ( array_slice( $s['top'], 0, 5, true ) as $name => $t ) {
						/* translators: %d: copies */
						$top[ $name ] = array( $t['qty'], sprintf( _n( '%d copy', '%d copies', $t['qty'], 'bookstore' ), $t['qty'] ) . ' · ' . bookstore_money( $t['sales'] ) );
					}
					bookstore_meters( $top );
					?>
				</section>

				<section class="bs-card" aria-labelledby="bs-h-where">
					<div class="bs-card-head"><h2 id="bs-h-where"><?php esc_html_e( 'Where orders go', 'bookstore' ); ?></h2></div>
					<?php
					$where = array();
					foreach ( array_slice( $s['regions'], 0, 5, true ) as $name => $n ) {
						/* translators: %d: orders */
						$where[ $name ] = array( $n, sprintf( _n( '%d order', '%d orders', $n, 'bookstore' ), $n ) );
					}
					bookstore_meters( $where );
					?>
				</section>
		</div>
	</div>
	<?php
}

/* Labelled horizontal bars. $rows: label => array( number, text ). */
function bookstore_meters( $rows ) {
	if ( ! $rows ) { echo '<p class="bs-empty">' . esc_html__( 'Nothing to show for this period.', 'bookstore' ) . '</p>'; return; }
	$max = max( 1, max( array_column( $rows, 0 ) ) );
	echo '<ul class="bs-meters">';
	foreach ( $rows as $label => $row ) {
		printf( '<li><div><span>%s</span><small>%s</small></div><span class="bs-meter" aria-hidden="true"><i style="width:%s%%"></i></span></li>', esc_html( $label ), esc_html( $row[1] ), esc_attr( round( $row[0] / $max * 100, 1 ) ) );
	}
	echo '</ul>';
}

/* ---------- Customers: one row per buyer, built from their orders (guests included) ---------- */
function bookstore_customers() {
	$people = array();
	$orders = wc_get_orders( array( 'type' => 'shop_order', 'limit' => 2000, 'orderby' => 'date', 'order' => 'DESC', 'status' => array_merge( BOOKSTORE_SOLD, array( 'on-hold', 'pending' ) ) ) );
	foreach ( $orders as $o ) {
		$key = strtolower( $o->get_billing_email() ?: $o->get_billing_phone() );
		if ( ! $key ) { continue; }
		if ( ! isset( $people[ $key ] ) ) { // newest order comes first, so these are the latest details
			$people[ $key ] = array(
				'name'   => trim( $o->get_formatted_billing_full_name() ) ?: __( 'Customer', 'bookstore' ),
				'phone'  => $o->get_billing_phone(),
				'email'  => $o->get_billing_email(),
				'place'  => implode( ', ', array_unique( array_filter( array( $o->get_shipping_city(), bookstore_region( $o ) ) ) ) ),
				'orders' => 0,
				'spent'  => 0.0,
				'last'   => $o->get_date_created() ? $o->get_date_created()->date_i18n( 'j M Y' ) : '',
				'url'    => admin_url( 'admin.php?page=bookstore-orders&s=' . rawurlencode( $o->get_billing_phone() ?: $o->get_billing_email() ) . '&who=' . rawurlencode( trim( $o->get_formatted_billing_full_name() ) ) ),
			);
		}
		$people[ $key ]['orders']++;
		if ( in_array( $o->get_status(), BOOKSTORE_SOLD, true ) ) { $people[ $key ]['spent'] += (float) $o->get_total() - (float) $o->get_total_refunded(); }
	}
	return array_values( $people );
}
function bookstore_page_customers() {
	$q      = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
	$people = bookstore_customers();
	if ( '' !== $q ) {
		$people = array_filter( $people, function ( $p ) use ( $q ) { return false !== mb_stripos( implode( ' ', array( $p['name'], $p['phone'], $p['email'], $p['place'] ) ), bookstore_search_term( $q ) ); } );
	}
	?>
	<div class="wrap bs-page">
		<header class="bs-head">
			<div>
				<p class="bs-date"><?php echo esc_html( sprintf( /* translators: %d: people */ _n( '%d person', '%d people', count( $people ), 'bookstore' ), count( $people ) ) ); ?></p>
				<h1><?php esc_html_e( 'Customers', 'bookstore' ); ?></h1>
			</div>
			<form class="bs-search" method="get" role="search">
				<input type="hidden" name="page" value="bookstore-customers">
				<label class="screen-reader-text" for="bs-q"><?php esc_html_e( 'Search customers', 'bookstore' ); ?></label>
				<input type="search" id="bs-q" name="s" value="<?php echo esc_attr( $q ); ?>" placeholder="<?php esc_attr_e( 'Name, phone or city', 'bookstore' ); ?>">
				<button class="bs-btn"><?php esc_html_e( 'Search', 'bookstore' ); ?></button>
			</form>
		</header>
		<hr class="wp-header-end">
		<?php bookstore_marketing_card(); ?>
		<section class="bs-card">
			<?php if ( ! $people ) : ?>
				<p class="bs-empty"><?php echo esc_html( '' !== $q ? __( 'Nobody matches that search.', 'bookstore' ) : __( 'Your first customer will appear here.', 'bookstore' ) ); ?></p>
			<?php else : ?>
				<div class="bs-table-wrap"><table class="bs-table">
					<thead><tr>
						<th scope="col"><?php esc_html_e( 'Name', 'bookstore' ); ?></th><th scope="col"><?php esc_html_e( 'Phone', 'bookstore' ); ?></th><th scope="col"><?php esc_html_e( 'Place', 'bookstore' ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'Orders', 'bookstore' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Spent', 'bookstore' ); ?></th><th scope="col"><?php esc_html_e( 'Last order', 'bookstore' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $people as $p ) : ?>
						<tr>
							<td><a class="bs-row-link" href="<?php echo esc_url( $p['url'] ); ?>"><?php echo esc_html( $p['name'] ); ?></a><br><small><?php echo esc_html( $p['email'] ); ?></small></td>
							<td><?php if ( $p['phone'] ) : ?><a href="<?php echo esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $p['phone'] ) ); ?>"><?php echo esc_html( $p['phone'] ); ?></a><?php endif; ?></td>
							<td><?php echo esc_html( $p['place'] ); ?></td>
							<td class="num"><?php echo (int) $p['orders']; ?></td>
							<td class="num"><?php echo esc_html( bookstore_money( $p['spent'] ) ); ?></td>
							<td><?php echo esc_html( $p['last'] ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table></div>
			<?php endif; ?>
		</section>
	</div>
	<?php
}
