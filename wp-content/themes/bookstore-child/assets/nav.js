/* Instant feedback on navigation: progress bar + page skeleton the moment a link or form is used,
   so the visitor never stares at a frozen button or the old page. */
(function () {
	var body = document.body;
	var bar = document.createElement('div');
	bar.className = 'bs-progress';
	bar.setAttribute('aria-hidden', 'true');
	body.appendChild(bar);
	var sk = document.createElement('div');
	sk.className = 'bs-skeleton';
	sk.setAttribute('aria-hidden', 'true');
	sk.innerHTML = '<div class="bs-sk-wrap"><i class="bs-sk bs-sk-title"></i><i class="bs-sk bs-sk-line"></i><i class="bs-sk bs-sk-line short"></i><div class="bs-sk-row"><i class="bs-sk bs-sk-card"></i><i class="bs-sk bs-sk-card"></i></div></div>';
	body.appendChild(sk);

	function start(el) {
		var h = document.querySelector('.site-header');
		body.style.setProperty('--bs-header-bottom', (h ? Math.max(0, Math.round(h.getBoundingClientRect().bottom)) : 0) + 'px');
		body.classList.add('is-navigating');
		// Keep the clicked control readable and tappable. The page-level progress
		// indicator and skeleton communicate loading without trapping the button.
	}
	// Leaving the page can be cancelled (download, mailto, back button cache): always reset.
	window.addEventListener('pageshow', function () {
		body.classList.remove('is-navigating');
		document.querySelectorAll('.is-busy').forEach(function (n) { n.classList.remove('is-busy'); });
		document.querySelectorAll('[aria-disabled="true"][data-bs-nav-disabled]').forEach(function (n) { n.removeAttribute('aria-disabled'); n.removeAttribute('data-bs-nav-disabled'); });
	});

	document.addEventListener('click', function (e) {
		if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) { return; }
		var a = e.target.closest && e.target.closest('a[href]');
		if (!a || a.target === '_blank' || a.hasAttribute('download')) { return; }
		var u;
		try { u = new URL(a.href, location.href); } catch (_) { return; }
		if (u.origin !== location.origin) { return; }
		if (u.pathname === location.pathname && u.search === location.search) { return; } // same-page anchor
		if (a.classList.contains('ajax_add_to_cart') || a.classList.contains('add_to_cart_button')) { return; }
		if (/\/wp-admin|\/wp-login|wp-json/.test(u.pathname)) { return; }
		if (a.closest('.woocommerce-cart-form') || a.closest('.cart_totals .shipping')) { return; } // WooCommerce updates the cart in place
		start(a);
	}, true);

	document.addEventListener('submit', function (e) {
		if (e.defaultPrevented) { return; }
		var f = e.target;
		if (f.matches && (f.matches('.woocommerce-cart-form') || f.matches('.single-product form.cart:not(.variations_form)') || f.matches('form.checkout') || f.matches('.bs-payform'))) { return; } // these submit in the background (checkout and payment answer in place)
		var btn = e.submitter || f.querySelector('button[type=submit], input[type=submit]');
		start(btn);
		// Preserve native submission and button behavior; don't lock a button if
		// browser validation, a plugin handler, or the network delays navigation.
	}, true);
})();

/* Keep --bs-header-bottom current (toasts and the loading placeholder start under the header) and tidy notices into dismissible toasts. */
(function () {
	var hdr = document.querySelector('.site-header');
	var root = document.documentElement;
	function setH() { if (hdr) { root.style.setProperty('--bs-header-bottom', Math.max(0, Math.round(hdr.getBoundingClientRect().bottom)) + 'px'); } }
	setH();
	addEventListener('scroll', function () { requestAnimationFrame(setH); }, { passive: true });
	addEventListener('resize', setH);

	// Turn every notice into a dismissible toast, including ones WooCommerce adds later (cart updates, remove/undo).
	function toasts() {
		document.querySelectorAll('.woocommerce-notices-wrapper > *:not(.bs-toast)').forEach(function (n) {
			n.classList.add('bs-toast');
			n.setAttribute('role', n.classList.contains('woocommerce-error') ? 'alert' : 'status');
			var x = document.createElement('button');
			x.type = 'button'; x.className = 'bs-toast-x'; x.setAttribute('aria-label', 'Dismiss');
			x.innerHTML = '&times;';
			x.addEventListener('click', function () { n.classList.add('is-gone'); setTimeout(function () { n.remove(); }, 320); });
			n.appendChild(x);
			if (!n.classList.contains('woocommerce-error')) { setTimeout(function () { n.classList.add('is-gone'); setTimeout(function () { n.remove(); }, 320); }, 7000); }
		});
	}
	toasts();
	new MutationObserver(toasts).observe(document.body, { childList: true, subtree: true });
})();

/* Hamburger drawer */
(function () {
	var burger = document.querySelector('.bs-burger');
	var drawer = document.getElementById('bs-drawer');
	if (!burger || !drawer) { return; }
	var closeBtn = drawer.querySelector('.bs-drawer-close');
	function open(e) {
		drawer.hidden = false;
		requestAnimationFrame(function () { drawer.classList.add('is-open'); });
		burger.setAttribute('aria-expanded', 'true');
		document.documentElement.classList.add('bs-lock');
		if (e && e.detail === 0) { closeBtn.focus(); } // keyboard users only: avoids a focus ring after a tap
	}
	function close() {
		drawer.classList.remove('is-open');
		burger.setAttribute('aria-expanded', 'false');
		document.documentElement.classList.remove('bs-lock');
		setTimeout(function () { if (!drawer.classList.contains('is-open')) { drawer.hidden = true; } }, 260);
	}
	burger.addEventListener('click', open);
	closeBtn.addEventListener('click', close);
	document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !drawer.hidden) { close(); } });
	// A link tapped inside the drawer: keep the drawer up (the loading placeholder shows beneath) so there is no flash of the old page.
	window.addEventListener('pageshow', function () { drawer.hidden = true; drawer.classList.remove('is-open'); document.documentElement.classList.remove('bs-lock'); });
	// Resize to desktop: make sure nothing is left locked.
	matchMedia('(min-width: 901px)').addEventListener('change', function (m) { if (m.matches) { drawer.hidden = true; drawer.classList.remove('is-open'); document.documentElement.classList.remove('bs-lock'); } });
})();

// Cart: quantity changes update the cart by themselves (no "Update cart" button to hunt for).
(function () {
	document.documentElement.classList.add('bs-js');
	var timer;
	document.addEventListener('change', function (e) {
		var q = e.target;
		if (!q.matches || !q.matches('.woocommerce-cart-form input.qty')) { return; }
		bsInstantTotals();
		clearTimeout(timer);
		timer = setTimeout(function () {
			document.documentElement.classList.add('bs-qty-sync');
			setTimeout(function () { document.documentElement.classList.remove('bs-qty-sync'); }, 20000);
			var btn = document.querySelector('.woocommerce-cart-form [name="update_cart"]');
			if (!btn) { return; }
			btn.disabled = false;
			btn.removeAttribute('aria-disabled');
			btn.click();
		}, 500);
	});
})();

// Cart: − / + quantity buttons around the number field.
(function () {
	function wrap() {
		document.querySelectorAll('.woocommerce-cart-form .quantity:not(.bs-stepper)').forEach(function (box) {
			var input = box.querySelector('input.qty');
			if (!input) { return; }
			box.classList.add('bs-stepper');
			var minus = document.createElement('button');
			var plus = document.createElement('button');
			minus.type = plus.type = 'button';
			minus.textContent = '−'; plus.textContent = '+';
			minus.setAttribute('aria-label', 'Fewer'); plus.setAttribute('aria-label', 'More');
			function bump(d) {
				var min = Math.max(1, input.min === '' ? 1 : parseInt(input.min, 10));
				var max = input.max === '' ? Infinity : parseInt(input.max, 10);
				var v = Math.min(max, Math.max(min, (parseInt(input.value, 10) || 0) + d));
				if (v === (parseInt(input.value, 10) || 0)) { return; }
				input.value = v;
				input.dispatchEvent(new Event('change', { bubbles: true }));
			}
			minus.addEventListener('click', function () { bump(-1); });
			plus.addEventListener('click', function () { bump(1); });
			box.insertBefore(minus, input);
			box.appendChild(plus);
		});
	}
	wrap();
	// WooCommerce replaces the cart markup after an update; wrap again.
	document.body.addEventListener('updated_cart_totals', wrap);
	new MutationObserver(wrap).observe(document.body, { childList: true, subtree: true });
})();

// Cart: the removed book fades out the instant it is clicked; WooCommerce then refreshes the totals.
document.addEventListener('click', function (e) {
	var a = e.target.closest && e.target.closest('.woocommerce-cart-form a.remove');
	if (!a) { return; }
	var row = a.closest('tr.cart_item');
	if (row) { row.classList.add('is-removing'); }
}, true);


// Cart: show new line price, totals and badge the instant a quantity changes; the server syncs quietly afterwards.
function bsMoney(n) { return 'Br ' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
function bsNum(s) { var m = String(s || '').replace(/,/g, '').match(/[0-9]+(?:\.[0-9]+)?/); return m ? parseFloat(m[0]) : 0; }
function bsInstantTotals() {
	var sub = 0, count = 0;
	document.querySelectorAll('.woocommerce-cart-form tr.cart_item').forEach(function (row) {
		var q = row.querySelector('input.qty');
		var unit = bsNum((row.querySelector('.product-price') || {}).textContent);
		var qty = q ? (parseInt(q.value, 10) || 0) : 0;
		var cell = row.querySelector('.product-subtotal');
		if (cell && unit) { cell.textContent = bsMoney(unit * qty); }
		if (!row.classList.contains('is-removing')) { sub += unit * qty; count += qty; }
	});
	var subCell = document.querySelector('.cart_totals .cart-subtotal td');
	if (subCell) { subCell.textContent = bsMoney(sub); }
	var ship = bsNum((document.querySelector('.cart_totals tr.shipping .amount, .cart_totals tr.woocommerce-shipping-totals .amount') || {}).textContent);
	var tot = document.querySelector('.cart_totals .order-total td strong, .cart_totals .order-total td');
	if (tot) { tot.textContent = bsMoney(sub + ship); }
	var badge = document.querySelector('.bs-cart-count');
	if (badge) { badge.textContent = count; badge.setAttribute('data-n', count); }
}

/* Book page: "Add to cart" runs in the background; the page stays put and a toast confirms it. */
document.addEventListener('submit', function (e) {
	var f = e.target;
	if (e.defaultPrevented || !f.matches || !f.matches('.single-product form.cart:not(.variations_form)')) { return; }
	e.preventDefault();
	var btn = f.querySelector('button[name="add-to-cart"], [name="add-to-cart"]');
	var fd = new FormData(f);
	if (btn && btn.name && !fd.has(btn.name)) { fd.append(btn.name, btn.value); }
	if (btn) { btn.disabled = true; btn.classList.add('is-adding'); }
	fetch(f.getAttribute('action') || location.href, { method: 'POST', body: fd, credentials: 'same-origin' })
		.then(function (r) { return r.text(); })
		.then(function (html) {
			var d = new DOMParser().parseFromString(html, 'text/html');
			var n = d.querySelector('.woocommerce-notices-wrapper'), cur = document.querySelector('.woocommerce-notices-wrapper');
			if (n && cur) { cur.innerHTML = n.innerHTML; }
			var c = d.querySelector('.bs-cart-count'), cc = document.querySelector('.bs-cart-count');
			if (c && cc) { cc.textContent = c.textContent; cc.setAttribute('data-n', c.getAttribute('data-n') || c.textContent); }
		})
		.catch(function () { f.submit(); })
		.then(function () { if (btn) { btn.disabled = false; btn.classList.remove('is-adding'); } });
});

// Header account menu: close it on an outside click or Escape.
document.addEventListener('click', function (e) {
	document.querySelectorAll('.bs-me[open]').forEach(function (m) { if (!m.contains(e.target)) { m.removeAttribute('open'); } });
});
document.addEventListener('keydown', function (e) {
	if (e.key !== 'Escape') { return; }
	document.querySelectorAll('.bs-me[open]').forEach(function (m) { m.removeAttribute('open'); m.querySelector('summary').focus(); });
});

// Phone boxes: check the number while it is typed. Ethio telecom starts 09, Safaricom 07.
(function () {
	var text = window.bsPhone;
	var boxes = '#billing_phone, #bs_phone, #bs-phone';
	if (!text) { return; }

	// Keep digits, spaces and a leading +, and stop at the length of a full number.
	function clean(value) {
		var digits = value.replace(/\D/g, '');
		var max = digits.indexOf('251') === 0 ? 12 : digits.charAt(0) === '0' ? 10 : 9;
		var count = 0;
		var out = value.trim().charAt(0) === '+' ? '+' : '';
		value.split('').forEach(function (c) {
			if (/\d/.test(c)) { if (count < max) { out += c; count++; } } else if (c === ' ' && count && count < max) { out += c; }
		});
		return out;
	}

	function check(box, done) {
		var n = box.value.replace(/[\s\-().]/g, '');
		var full = /^(?:\+?251|0)?[79]\d{8}$/.exec(n);
		// Could it still become a real number?
		var start = /^(?:0|\+|\+2|\+25|2|25)?$|^(?:\+?251|0)?(?:[79]\d{0,8})?$/.test(n);
		var wrong = !!n && !full && (done || !start);
		var note = box.parentNode.querySelector('.bs-phone-note');
		if (!note) {
			note = document.createElement('small');
			note.className = 'bs-phone-note';
			note.setAttribute('aria-live', 'polite');
			box.parentNode.appendChild(note);
		}
		note.textContent = wrong ? text.bad : '';
		box.setAttribute('aria-invalid', wrong ? 'true' : 'false');
		box.setCustomValidity(n && !full ? text.bad : '');
		var row = box.closest('.form-row');
		if (row && (wrong || full)) {
			row.classList.toggle('woocommerce-invalid', wrong);
			row.classList.toggle('woocommerce-validated', !wrong);
		}
	}

	document.addEventListener('input', function (e) {
		if (!e.target.matches(boxes)) { return; }
		var value = clean(e.target.value);
		if (value !== e.target.value) { e.target.value = value; }
		check(e.target, false);
	});
	document.addEventListener('focusout', function (e) { if (e.target.matches(boxes)) { check(e.target, true); } });
	document.querySelectorAll(boxes).forEach(function (box) { if (box.value) { check(box, true); } });
})();

// Delivery address: in Addis Ababa the town box becomes a sub-city list.
(function () {
	var text = window.bsPlace;
	var pairs = [['shipping_state', 'shipping_city'], ['bs_region', 'bs_city']];
	if (!text) { return; }

	// Every list can be searched, by its Amharic or English name.
	function match(params, data) {
		var term = (params.term || '').trim().toLowerCase();
		if (!data.id) { return null; } // "Choose…" is a hint in the box, not a choice
		if (!term) { return data; }
		var both = data.text + ' ' + (data.id ? (text.english[data.id] || data.id) : '');
		return both.toLowerCase().indexOf(term) > -1 ? data : null;
	}
	function searchable() {
		var $ = window.jQuery;
		if (!$ || !$.fn.selectWoo) { return; }
		$('#shipping_state, #shipping_city, #bs_region, #bs_city, #bs-region').filter('select').each(function () {
			var list = $(this);
			if (list.data('bsSearch') && list.data('select2')) { return; }
			if (list.data('select2')) { list.selectWoo('destroy'); }
			list.selectWoo({ width: '100%', matcher: match, placeholder: list.find('option[value=""]').first().text(), language: { noResults: function () { return text.none; } } });
			list.data('bsSearch', true);
		});
	}

	function rename(id, name) {
		var label = document.querySelector('label[for="' + id + '"]');
		if (label && label.firstChild && label.firstChild.nodeType === 3) { label.firstChild.nodeValue = name + ' '; }
	}

	function apply(pair) {
		var region = document.getElementById(pair[0]);
		var field = document.getElementById(pair[1]);
		if (!region || !field) { return; }
		var addis = region.value === 'AA';
		if (addis && field.tagName === 'INPUT') {
			var list = document.createElement('select');
			list.id = field.id;
			list.name = field.name;
			list.className = 'bs-subcity';
			list.setAttribute('aria-required', 'true');
			list.add(new Option(text.choose, ''));
			var typed = field.value.trim().toLowerCase();
			Object.keys(text.list).forEach(function (key) {
				list.add(new Option(text.list[key], key, false, key.toLowerCase() === typed));
			});
			list.townBox = field;
			field.parentNode.replaceChild(list, field);
		} else if (!addis && field.townBox) {
			if (window.jQuery && window.jQuery(field).data('select2')) { window.jQuery(field).selectWoo('destroy'); }
			field.townBox.value = '';
			field.parentNode.replaceChild(field.townBox, field);
		}
		rename(pair[1], addis ? text.subcity : text.city);
	}
	function all() { pairs.forEach(apply); searchable(); }

	if (window.jQuery) {
		// The region box is a searchable list that only reports changes through jQuery.
		window.jQuery(document.body)
			.on('change', '#shipping_state, #bs_region', all)
			.on('country_to_state_changed updated_checkout', function () { setTimeout(all, 0); });
	} else {
		document.addEventListener('change', all);
	}
	all();
	if (window.jQuery) { window.jQuery(all); }
	window.addEventListener('load', all);
})();

