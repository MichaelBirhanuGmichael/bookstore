<?php
/**
 * Sidebar: sub-pages that unfold under Orders and Books, and a button that folds the whole sidebar down to icons.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

const BOOKSTORE_CATS = 'admin.php?page=bookstore-books&cats=1';

add_action( 'admin_menu', function () {
	if ( ! bookstore_simple_admin() ) { return; }
	$subs = array(
		'bookstore-orders' => array(
			array( __( 'All orders', 'bookstore' ), 'edit_shop_orders', 'bookstore-orders' ),
			array( __( 'To pack', 'bookstore' ), 'edit_shop_orders', 'admin.php?page=bookstore-orders&status=processing' ),
			array( __( 'Add order', 'bookstore' ), 'edit_shop_orders', 'admin.php?page=wc-orders&action=new' ),
			array( __( 'Bulk requests', 'bookstore' ), 'edit_shop_orders', 'admin.php?page=bookstore-orders&bulk=1' ),
		),
		'bookstore-books'  => array(
			array( __( 'All books', 'bookstore' ), 'edit_products', 'bookstore-books' ),
			array( __( 'Add a book', 'bookstore' ), 'edit_products', 'admin.php?page=bookstore-books&book=new' ),
			array( __( 'Run a sale', 'bookstore' ), 'publish_products', 'admin.php?page=bookstore-books&sale=1' ),
			array( __( 'Categories', 'bookstore' ), 'manage_product_terms', BOOKSTORE_CATS ),
		),
	);
	foreach ( $subs as $parent => $items ) {
		foreach ( $items as $s ) { add_submenu_page( $parent, $s[0], $s[0], $s[1], $s[2] ); }
	}
}, 30 );

// Mark the sub-page being looked at.
add_filter( 'submenu_file', function ( $file ) {
	if ( ! bookstore_simple_admin() ) { return $file; }
	$page = sanitize_key( $_GET['page'] ?? '' );
	if ( 'bookstore-orders' === $page && ! empty( $_GET['bulk'] ) ) { return 'admin.php?page=bookstore-orders&bulk=1'; }
	if ( 'bookstore-orders' === $page ) { return 'processing' === ( $_GET['status'] ?? '' ) ? 'admin.php?page=bookstore-orders&status=processing' : 'bookstore-orders'; }
	if ( 'wc-orders' === $page && 'new' === ( $_GET['action'] ?? '' ) ) { return 'admin.php?page=wc-orders&action=new'; }
	if ( 'bookstore-books' === $page && isset( $_GET['cats'] ) ) { return BOOKSTORE_CATS; }
	if ( 'bookstore-books' === $page && isset( $_GET['sale'] ) ) { return 'admin.php?page=bookstore-books&sale=1'; }
	if ( 'bookstore-books' === $page ) { return 'new' === ( $_GET['book'] ?? '' ) ? 'admin.php?page=bookstore-books&book=new' : 'bookstore-books'; }
	return $file;
}, 99 );

// Before the page paints, so a folded sidebar does not flash open.
add_action( 'admin_head', function () {
	if ( ! bookstore_simple_admin() ) { return; }
	echo "<script>try { if (localStorage.getItem('bsRail') === '1') { document.documentElement.classList.add('bs-rail'); } } catch (e) {}</script>\n";
} );

add_action( 'admin_footer', function () {
	if ( ! bookstore_simple_admin() ) { return; }
	$text = array( 'fold' => __( 'Collapse sidebar', 'bookstore' ), 'unfold' => __( 'Expand sidebar', 'bookstore' ), 'more' => __( 'Show pages in', 'bookstore' ) );
	?>
	<script>
	(function () {
		var menu = document.getElementById('adminmenu'), root = document.documentElement, words = <?php echo wp_json_encode( $text ); ?>;
		if (!menu) { return; }
		var svg = function (d) { return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + d + '</svg>'; };

		// Sub-pages unfold under their section.
		menu.querySelectorAll('li.bs-nav').forEach(function (li) {
			var link = li.querySelector('a.menu-top'), name = li.querySelector('.wp-menu-name');
			var label = name ? name.childNodes[0].textContent.trim() : '';
			link.setAttribute('data-label', label);
			if (!li.querySelector('.wp-submenu')) { return; }
			var open = li.classList.contains('wp-has-current-submenu') || li.classList.contains('current');
			var button = document.createElement('button');
			button.type = 'button';
			button.className = 'bs-twist';
			button.innerHTML = svg('<path d="m9 6 6 6-6 6"/>');
			button.setAttribute('aria-label', words.more + ' ' + label);
			var set = function (on) { li.classList.toggle('bs-open', on); button.setAttribute('aria-expanded', on); };
			set(open);
			button.addEventListener('click', function () { set(!li.classList.contains('bs-open')); });
			li.insertBefore(button, link.nextSibling);
		});

		// Fold the whole sidebar.
		var fold = document.createElement('button');
		fold.type = 'button';
		fold.className = 'bs-fold';
		fold.innerHTML = svg('<rect x="3" y="4" width="18" height="16" rx="3"/><path d="M9 4v16"/>');
		var paint = function () {
			var rail = root.classList.contains('bs-rail');
			fold.setAttribute('aria-label', rail ? words.unfold : words.fold);
			fold.setAttribute('aria-pressed', rail);
			fold.title = rail ? words.unfold : words.fold;
			menu.querySelectorAll('a[data-label]').forEach(function (a) { if (rail) { a.title = a.getAttribute('data-label'); } else { a.removeAttribute('title'); } });
		};
		fold.addEventListener('click', function () {
			root.classList.add('bs-moving');
			var rail = root.classList.toggle('bs-rail');
			try { localStorage.setItem('bsRail', rail ? '1' : '0'); } catch (e) {}
			paint();
			setTimeout(function () { window.dispatchEvent(new Event('resize')); }, 340);
		});
		menu.parentNode.insertBefore(fold, menu);
		paint();
		requestAnimationFrame(function () { root.classList.add('bs-moving'); }); // animate only after the first paint
	})();
	</script>
	<?php
} );
