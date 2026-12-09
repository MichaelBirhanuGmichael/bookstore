<?php
/**
 * Bulk orders: a price request, not a checkout. The form fills the "Bulk orders" page; requests are stored as a
 * private post type, emailed to the author, and handled under Orders > Bulk requests.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

const BOOKSTORE_BULK_MIN = 10;

add_action( 'init', function () {
	register_post_type( 'bs_bulk', array( 'public' => false, 'show_ui' => false, 'show_in_rest' => false, 'exclude_from_search' => true, 'supports' => array( 'title' ) ) );
} );

function bookstore_bulk_states() {
	return array( 'new' => __( 'New', 'bookstore' ), 'quoted' => __( 'Quoted', 'bookstore' ), 'closed' => __( 'Closed', 'bookstore' ) );
}
function bookstore_bulk_region( $code ) { return WC()->countries->get_states( 'ET' )[ $code ] ?? $code; }
function bookstore_bulk_books() { return wc_get_products( array( 'limit' => -1, 'status' => 'publish', 'orderby' => 'title', 'order' => 'ASC' ) ); }

/* ---------- The shop page ---------- */

add_filter( 'the_content', function ( $content ) {
	if ( ! is_page( 'bulk-orders' ) || ! in_the_loop() || ! is_main_query() ) { return $content; }
	ob_start();
	bookstore_bulk_form();
	return ob_get_clean();
}, 20 );

function bookstore_bulk_form() {
	if ( isset( $_GET['sent'] ) ) {
		?>
		<div class="bs-bulkform"><div class="bs-pf-card" role="status">
			<h2><?php esc_html_e( 'Thank you, we have your request', 'bookstore' ); ?></h2>
			<p><?php esc_html_e( 'We will call you with a price and delivery time.', 'bookstore' ); ?></p>
			<p class="bs-bulk-send"><a class="button" href="<?php echo esc_url( home_url( '/#books' ) ); ?>"><?php esc_html_e( 'Browse books', 'bookstore' ); ?></a></p>
		</div></div>
		<?php
		return;
	}
	$key  = sanitize_key( $_GET['fix'] ?? '' );
	$back = $key ? get_transient( 'bs_bulk_' . $key ) : false;
	$v    = $back['values'] ?? array();
	if ( ! $back && is_user_logged_in() ) {
		$known = bookstore_known_details( get_current_user_id() );
		$v     = array( 'name' => trim( $known['first'] . ' ' . $known['last'] ), 'phone' => $known['phone'], 'email' => wp_get_current_user()->user_email, 'region' => $known['region'], 'organisation' => $known['organisation'] );
	}
	$v += array( 'name' => '', 'phone' => '', 'email' => '', 'organisation' => '', 'region' => '', 'note' => '', 'qty' => array() );
	?>
	<form class="bs-bulkform" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<p class="bs-bulk-lede"><?php echo esc_html( sprintf( /* translators: %d: copies */ __( 'For schools, shops and groups ordering %d copies or more. Choose your books and we will call you with a price.', 'bookstore' ), BOOKSTORE_BULK_MIN ) ); ?></p>
		<ol class="bs-bulk-steps">
			<li><?php esc_html_e( 'Send your request. You pay nothing now.', 'bookstore' ); ?></li>
			<li><?php esc_html_e( 'We call you with a price and delivery time.', 'bookstore' ); ?></li>
			<li><?php esc_html_e( 'You agree, and we deliver your books.', 'bookstore' ); ?></li>
		</ol>
		<?php if ( $back ) : ?><div class="bs-bulk-error" role="alert"><?php echo esc_html( implode( ' ', $back['errors'] ) ); ?></div><?php endif; ?>
		<input type="hidden" name="action" value="bs_bulk">
		<?php wp_nonce_field( 'bs_bulk_send' ); ?>
		<p class="bs-trap" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>

		<div class="bs-bulk-layout">
			<div class="bs-bulk-col">
				<section class="bs-bulk-card">
					<h2><?php esc_html_e( 'Your books', 'bookstore' ); ?></h2>
					<ul class="bs-bulk-books">
						<?php foreach ( bookstore_bulk_books() as $b ) : $id = $b->get_id(); $name = $b->get_name(); ?>
							<li data-name="<?php echo esc_attr( $name ); ?>">
								<span class="bs-bulk-cover" aria-hidden="true"><?php echo $b->get_image( 'woocommerce_thumbnail' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
								<span class="bs-bulk-title">
									<label for="bs-qty-<?php echo (int) $id; ?>"><?php echo esc_html( $name ); ?></label>
									<small><?php echo wp_kses_post( sprintf( /* translators: %s: price */ __( '%s each in the shop', 'bookstore' ), wc_price( $b->get_price(), array( 'decimals' => 0 ) ) ) ); ?></small>
								</span>
								<span class="bs-step">
									<button type="button" data-step="-1" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: book */ __( 'One less of %s', 'bookstore' ), $name ) ); ?>">&minus;</button>
									<input type="number" id="bs-qty-<?php echo (int) $id; ?>" name="qty[<?php echo (int) $id; ?>]" min="0" max="100000" step="1" inputmode="numeric" placeholder="0" value="<?php echo esc_attr( $v['qty'][ $id ] ?? '' ); ?>">
									<button type="button" data-step="1" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: book */ __( 'One more of %s', 'bookstore' ), $name ) ); ?>">+</button>
									<button type="button" class="bs-ten" data-step="10" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: book */ __( 'Ten more of %s', 'bookstore' ), $name ) ); ?>">+10</button>
								</span>
							</li>
						<?php endforeach; ?>
					</ul>
					<div class="bs-bulk-foot">
						<p class="bs-bulk-total"><strong id="bs-total">0</strong> <span><?php esc_html_e( 'copies', 'bookstore' ); ?></span></p>
						<p class="bs-bulk-need" id="bs-need" role="status"><?php echo esc_html( sprintf( /* translators: %d: copies */ __( 'Choose at least %d copies.', 'bookstore' ), BOOKSTORE_BULK_MIN ) ); ?></p>
						<div class="bs-bulk-bar" aria-hidden="true"><i id="bs-bar"></i></div>
					</div>
				</section>
			</div>

			<div class="bs-bulk-col">
				<section class="bs-bulk-card">
					<h2><?php esc_html_e( 'Your details', 'bookstore' ); ?></h2>
					<div class="bs-bulk-fields">
						<p><label for="bs-name"><?php esc_html_e( 'Your name', 'bookstore' ); ?></label><input type="text" id="bs-name" name="name" autocomplete="name" required value="<?php echo esc_attr( $v['name'] ); ?>"></p>
						<p><label for="bs-phone"><?php esc_html_e( 'Phone', 'bookstore' ); ?></label><input type="tel" id="bs-phone" name="phone" autocomplete="tel" required placeholder="09…" value="<?php echo esc_attr( $v['phone'] ); ?>"></p>
						<p><label for="bs-org"><?php esc_html_e( 'School, shop or group', 'bookstore' ); ?> <em><?php esc_html_e( 'Optional', 'bookstore' ); ?></em></label><input type="text" id="bs-org" name="organisation" autocomplete="organization" value="<?php echo esc_attr( $v['organisation'] ); ?>"></p>
						<p><label for="bs-email"><?php esc_html_e( 'Email', 'bookstore' ); ?> <em><?php esc_html_e( 'Optional', 'bookstore' ); ?></em></label><input type="email" id="bs-email" name="email" autocomplete="email" value="<?php echo esc_attr( $v['email'] ); ?>"></p>
						<p><label for="bs-region"><?php esc_html_e( 'Delivery region', 'bookstore' ); ?></label>
							<select id="bs-region" name="region" required>
								<option value=""><?php esc_html_e( 'Choose a region', 'bookstore' ); ?></option>
								<?php foreach ( (array) WC()->countries->get_states( 'ET' ) as $code => $label ) : ?><option value="<?php echo esc_attr( $code ); ?>"<?php selected( $v['region'], $code ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
							</select></p>
						<p><label for="bs-note"><?php esc_html_e( 'Anything else?', 'bookstore' ); ?> <em><?php esc_html_e( 'Optional', 'bookstore' ); ?></em></label><input type="text" id="bs-note" name="note" value="<?php echo esc_attr( $v['note'] ); ?>"></p>
					</div>
					<div class="bs-bulk-submit"><button type="submit" class="button"><?php esc_html_e( 'Ask for a price', 'bookstore' ); ?></button></div>
				</section>
			</div>

		</div>
	</form>
	<script>
	(function () {
		var form = document.querySelector('form.bs-bulkform'), min = <?php echo (int) BOOKSTORE_BULK_MIN; ?>;
		var words = <?php echo wp_json_encode( array( 'more' => __( 'Add %d more to reach the minimum.', 'bookstore' ), 'ready' => __( 'Ready to send.', 'bookstore' ) ) ); ?>;
		function paint() {
			var total = 0;
			form.querySelectorAll('.bs-bulk-books li').forEach(function (li) {
				var n = Math.max(0, parseInt(li.querySelector('input').value, 10) || 0);
				li.classList.toggle('is-picked', n > 0);
				total += n;
			});
			document.getElementById('bs-total').textContent = total.toLocaleString();
			document.getElementById('bs-bar').style.transform = 'scaleX(' + Math.min(1, total / min) + ')';
			form.classList.toggle('is-ready', total >= min);
			document.getElementById('bs-need').textContent = total >= min ? words.ready : words.more.replace('%d', min - total);
		}
		form.addEventListener('click', function (e) {
			var b = e.target.closest('button[data-step]');
			if (!b) { return; }
			var input = b.parentNode.querySelector('input'), n = (parseInt(input.value, 10) || 0) + Number(b.dataset.step);
			input.value = n > 0 ? Math.min(n, 100000) : '';
			paint();
		});
		form.addEventListener('input', paint);
		paint();
	})();
	</script>
	<?php
}

function bookstore_bulk_submit() {
	$page = get_page_by_path( 'bulk-orders' );
	$url  = $page ? get_permalink( $page ) : home_url( '/' );
	if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['_wpnonce'] ), 'bs_bulk_send' ) ) { wp_safe_redirect( $url ); exit; }
	if ( ! empty( $_POST['website'] ) ) { wp_safe_redirect( add_query_arg( 'sent', 1, $url ) ); exit; } // a bot filled the hidden field

	$in = wp_unslash( $_POST );
	$v  = array();
	foreach ( array( 'name', 'phone', 'organisation', 'region', 'note' ) as $f ) { $v[ $f ] = mb_substr( sanitize_text_field( (string) ( $in[ $f ] ?? '' ) ), 0, 300 ); }
	$v['email'] = sanitize_email( (string) ( $in['email'] ?? '' ) );
	$v['qty']   = array();
	$items      = array();
	foreach ( bookstore_bulk_books() as $b ) {
		$n = min( 100000, max( 0, (int) ( $in['qty'][ $b->get_id() ] ?? 0 ) ) );
		if ( $n ) { $v['qty'][ $b->get_id() ] = $n; $items[] = array( 'title' => $b->get_name(), 'qty' => $n ); }
	}
	$total  = array_sum( $v['qty'] );
	$errors = array();
	$ip     = 'bs_bulk_ip_' . md5( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) );
	if ( $total < BOOKSTORE_BULK_MIN ) { $errors[] = sprintf( /* translators: 1: minimum 2: chosen */ __( 'Bulk orders start at %1$d copies. You have chosen %2$d.', 'bookstore' ), BOOKSTORE_BULK_MIN, $total ); }
	if ( '' === $v['name'] ) { $errors[] = __( 'Enter your name.', 'bookstore' ); }
	$phone = bookstore_normalize_phone( $v['phone'] );
	if ( '' === $phone ) { $errors[] = __( 'Enter 10 digits starting with 09 (Ethio telecom) or 07 (Safaricom).', 'bookstore' ); } else { $v['phone'] = $phone; }
	if ( ! isset( WC()->countries->get_states( 'ET' )[ $v['region'] ] ) ) { $errors[] = __( 'Choose a delivery region.', 'bookstore' ); }
	if ( (int) get_transient( $ip ) >= 5 ) { $errors[] = __( 'Too many requests. Please try again in an hour.', 'bookstore' ); }

	if ( $errors ) {
		$key = strtolower( wp_generate_password( 16, false ) );
		set_transient( 'bs_bulk_' . $key, array( 'errors' => $errors, 'values' => $v ), 15 * MINUTE_IN_SECONDS );
		wp_safe_redirect( add_query_arg( 'fix', $key, $url ) );
		exit;
	}

	$id = wp_insert_post( array( 'post_type' => 'bs_bulk', 'post_status' => 'private', 'post_title' => wp_slash( $v['name'] ) ) );
	if ( $id ) {
		unset( $v['qty'] );
		update_post_meta( $id, '_bs_bulk', wp_slash( $v + array( 'items' => $items, 'total' => $total ) ) );
		update_post_meta( $id, '_bs_bulk_state', 'new' );
		if ( is_user_logged_in() ) {
			$parts = preg_split( '/\s+/', trim( $v['name'] ), 2 );
			bookstore_remember_details( get_current_user_id(), array( 'first' => $parts[0], 'last' => $parts[1] ?? '', 'phone' => $v['phone'], 'region' => $v['region'], 'organisation' => $v['organisation'] ) );
		}
		set_transient( $ip, (int) get_transient( $ip ) + 1, HOUR_IN_SECONDS );
		$lines = implode( "\n", array_map( function ( $i ) { return $i['qty'] . ' x ' . $i['title']; }, $items ) );
		bookstore_lang_pause( true ); // this email is for the author
		wp_mail(
			get_option( 'admin_email' ),
			sprintf( /* translators: 1: copies 2: name */ __( 'Bulk request: %1$d copies from %2$s', 'bookstore' ), $total, $v['name'] ),
			$v['name'] . "\n" . $v['organisation'] . "\n" . $v['phone'] . "\n" . bookstore_bulk_region( $v['region'] ) . "\n\n" . $lines . "\n\n" . $v['note'] . "\n\n" . admin_url( 'admin.php?page=bookstore-orders&bulk=' . $id )
		);
	}
	wp_safe_redirect( add_query_arg( 'sent', 1, $url ) );
	exit;
}
add_action( 'admin_post_bs_bulk', 'bookstore_bulk_submit' );
add_action( 'admin_post_nopriv_bs_bulk', 'bookstore_bulk_submit' );

/* ---------- Admin: Orders > Bulk requests ---------- */

function bookstore_bulk_pill( $state ) {
	$class = array( 'new' => 's-processing', 'quoted' => 's-sent', 'closed' => 's-completed' );
	return '<span class="bs-pill ' . esc_attr( $class[ $state ] ?? '' ) . '">' . esc_html( bookstore_bulk_states()[ $state ] ?? $state ) . '</span>';
}

function bookstore_bulk_new_count() {
	return count( get_posts( array( 'post_type' => 'bs_bulk', 'post_status' => 'private', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => '_bs_bulk_state', 'meta_value' => 'new' ) ) );
}

function bookstore_bulk_admin( $id ) {
	$list = admin_url( 'admin.php?page=bookstore-orders&bulk=1' );
	$post = $id > 1 ? get_post( $id ) : null;
	if ( $post && 'bs_bulk' === $post->post_type ) { bookstore_bulk_view( $post, $list ); return; }
	$posts = get_posts( array( 'post_type' => 'bs_bulk', 'post_status' => 'private', 'numberposts' => 200 ) );
	?>
	<div class="wrap bs-page">
		<?php bookstore_crumbs( array( array( __( 'Orders', 'bookstore' ), admin_url( 'admin.php?page=bookstore-orders' ) ), array( __( 'Bulk requests', 'bookstore' ), '' ) ) ); ?>
		<header class="bs-head"><div><p class="bs-date"><?php esc_html_e( 'People asking for a price on many copies', 'bookstore' ); ?></p><h1><?php esc_html_e( 'Bulk requests', 'bookstore' ); ?></h1></div></header>
		<hr class="wp-header-end">
		<section class="bs-card">
			<?php if ( ! $posts ) : ?>
				<p class="bs-empty"><?php esc_html_e( 'No requests yet. They arrive from the Bulk orders page of your shop.', 'bookstore' ); ?></p>
			<?php else : ?>
				<ul class="bs-cats">
					<?php foreach ( $posts as $p ) : $d = (array) get_post_meta( $p->ID, '_bs_bulk', true ); ?>
						<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=bookstore-orders&bulk=' . $p->ID ) ); ?>">
							<strong><?php echo esc_html( $d['name'] ?? '' ); ?><?php echo ! empty( $d['organisation'] ) ? ', ' . esc_html( $d['organisation'] ) : ''; ?></strong>
							<span><?php echo esc_html( sprintf( /* translators: %d: copies */ __( '%d copies', 'bookstore' ), $d['total'] ?? 0 ) ); ?></span>
							<span><?php echo esc_html( get_the_date( 'j M', $p ) ); ?></span>
							<?php echo bookstore_bulk_pill( get_post_meta( $p->ID, '_bs_bulk_state', true ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
							<i aria-hidden="true">&rsaquo;</i>
						</a></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
	</div>
	<?php
}

function bookstore_bulk_view( $post, $list ) {
	$d     = (array) get_post_meta( $post->ID, '_bs_bulk', true );
	$state = get_post_meta( $post->ID, '_bs_bulk_state', true );
	?>
	<div class="wrap bs-page bs-form-page">
		<?php bookstore_crumbs( array( array( __( 'Orders', 'bookstore' ), admin_url( 'admin.php?page=bookstore-orders' ) ), array( __( 'Bulk requests', 'bookstore' ), $list ), array( $d['name'] ?? '', '' ) ) ); ?>
		<header class="bs-head"><div><p class="bs-date"><?php echo esc_html( get_the_date( 'l, j F Y · H:i', $post ) ); ?></p><h1><?php echo esc_html( $d['name'] ?? '' ); ?></h1></div></header>
		<hr class="wp-header-end">
		<?php if ( isset( $_GET['saved'] ) ) : ?><div class="notice notice-success" role="status"><p><?php esc_html_e( 'Saved.', 'bookstore' ); ?></p></div><?php endif; ?>

		<section class="bs-card">
			<div class="bs-card-head"><h2><?php echo esc_html( sprintf( /* translators: %d: copies */ __( '%d copies wanted', 'bookstore' ), $d['total'] ?? 0 ) ); ?></h2><?php echo bookstore_bulk_pill( $state ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
			<ul class="bs-cats">
				<?php foreach ( (array) ( $d['items'] ?? array() ) as $i ) : ?><li class="bs-bulk-line"><strong><?php echo esc_html( $i['title'] ); ?></strong><span>&times; <?php echo (int) $i['qty']; ?></span></li><?php endforeach; ?>
			</ul>
		</section>

		<section class="bs-card">
			<div class="bs-card-head"><h2><?php esc_html_e( 'Customer', 'bookstore' ); ?></h2></div>
			<p><?php echo esc_html( implode( ' · ', array_filter( array( $d['organisation'] ?? '', $d['phone'] ?? '', $d['email'] ?? '', bookstore_bulk_region( $d['region'] ?? '' ) ) ) ) ); ?></p>
			<?php if ( ! empty( $d['note'] ) ) : ?><p class="bs-paynote"><?php echo esc_html( $d['note'] ); ?></p><?php endif; ?>
			<div class="bs-contact">
				<a class="bs-btn is-primary" href="<?php echo esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $d['phone'] ?? '' ) ); ?>"><?php esc_html_e( 'Call', 'bookstore' ); ?></a>
				<?php if ( ! empty( $d['email'] ) ) : ?><a class="bs-btn" href="<?php echo esc_url( 'mailto:' . $d['email'] ); ?>"><?php esc_html_e( 'Email', 'bookstore' ); ?></a><?php endif; ?>
			</div>
		</section>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bs_bulk_update">
			<input type="hidden" name="request" value="<?php echo (int) $post->ID; ?>">
			<?php wp_nonce_field( 'bs_bulk_' . $post->ID ); ?>
			<section class="bs-card">
				<label class="bs-field" for="bs-state"><span><?php esc_html_e( 'Status', 'bookstore' ); ?></span>
					<select id="bs-state" name="state"><?php foreach ( bookstore_bulk_states() as $k => $label ) : ?><option value="<?php echo esc_attr( $k ); ?>"<?php selected( $state, $k ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></label>
				<label class="bs-field" for="bs-mine"><span><?php esc_html_e( 'Your notes (only you see this)', 'bookstore' ); ?></span>
					<textarea id="bs-mine" name="mine" rows="3" placeholder="<?php esc_attr_e( 'Price you offered, delivery date…', 'bookstore' ); ?>"><?php echo esc_textarea( (string) get_post_meta( $post->ID, '_bs_bulk_mine', true ) ); ?></textarea></label>
			</section>
			<div class="bs-actions bs-sale-actions bs-spread">
				<button class="bs-btn is-primary" name="do" value="save"><?php esc_html_e( 'Save', 'bookstore' ); ?></button>
				<button class="bs-link-danger" name="do" value="delete" onclick="return confirm('<?php echo esc_js( __( 'Move this request to the trash?', 'bookstore' ) ); ?>');"><?php esc_html_e( 'Delete request', 'bookstore' ); ?></button>
			</div>
		</form>
	</div>
	<?php
}

add_action( 'admin_post_bs_bulk_update', function () {
	$id = (int) ( $_POST['request'] ?? 0 );
	check_admin_referer( 'bs_bulk_' . $id );
	if ( ! current_user_can( 'edit_shop_orders' ) || 'bs_bulk' !== get_post_type( $id ) ) { wp_die( esc_html__( 'You cannot change this request.', 'bookstore' ) ); }
	if ( 'delete' === ( $_POST['do'] ?? '' ) ) {
		wp_trash_post( $id );
		wp_safe_redirect( admin_url( 'admin.php?page=bookstore-orders&bulk=1' ) );
		exit;
	}
	$state = sanitize_key( $_POST['state'] ?? '' );
	if ( isset( bookstore_bulk_states()[ $state ] ) ) { update_post_meta( $id, '_bs_bulk_state', $state ); }
	update_post_meta( $id, '_bs_bulk_mine', wp_slash( sanitize_textarea_field( wp_unslash( $_POST['mine'] ?? '' ) ) ) );
	wp_safe_redirect( admin_url( 'admin.php?page=bookstore-orders&saved=1&bulk=' . $id ) );
	exit;
} );
