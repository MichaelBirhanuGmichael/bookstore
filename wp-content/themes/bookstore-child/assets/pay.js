/* QR codes, copy buttons and the account switcher for online payment (checkout and admin). */
(function () {
	function draw() {
		document.querySelectorAll('[data-qr]:not([data-drawn])').forEach(function (el) {
			var qr = qrcode(0, 'M');
			qr.addData(el.getAttribute('data-qr'));
			qr.make();
			el.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 16, scalable: true });
			el.setAttribute('data-drawn', '1');
		});
	}

	// navigator.clipboard only exists on https, so keep the old way as a fallback.
	function copy(text, done) {
		function old() {
			var area = document.createElement('textarea');
			area.value = text;
			area.setAttribute('readonly', '');
			area.style.position = 'fixed';
			area.style.opacity = '0';
			// Everything outside an open pop-up is inert, so the helper box has to sit inside it.
			(document.querySelector('dialog[open]') || document.body).appendChild(area);
			area.select();
			var ok = document.execCommand('copy');
			area.remove();
			if (ok) { done(); }
		}
		if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(done, old); } else { old(); }
	}

	document.addEventListener('click', function (e) {
		var button = e.target.closest('.bs-copy');
		if (!button) { return; }
		e.preventDefault();
		var label = button.getAttribute('data-label') || button.textContent;
		button.setAttribute('data-label', label);
		copy(button.getAttribute('data-copy'), function () {
			button.textContent = button.getAttribute('data-done');
			button.classList.add('is-done');
			setTimeout(function () { button.textContent = label; button.classList.remove('is-done'); }, 1600);
		});
	});

	/* Payment page: Telebirr or bank, then which one, then its details and the receipt box. */
	var page = document.querySelector('.bs-paypage');
	function show() {
		var type = page.querySelector('input[name="bs_pay_type"]:checked');
		var picked = null;
		page.querySelectorAll('.bs-accounts').forEach(function (group) {
			var on = !!type && group.getAttribute('data-type') === type.value;
			var radios = group.querySelectorAll('input');
			var one = group.getAttribute('data-count') === '1';
			group.hidden = !on || one; // nothing to choose between
			radios.forEach(function (r) {
				if (!on) { r.checked = false; } else if (one) { r.checked = true; }
				if (r.checked) { picked = r.value; }
			});
		});
		page.querySelectorAll('.bs-pay-panel').forEach(function (p) { p.hidden = p.getAttribute('data-for') !== picked; });
		page.querySelectorAll('.bs-after').forEach(function (s) { s.hidden = !picked; });
	}

	draw();
	if (!page) { return; }

	// Phones may reload the page after a visit to the bank app, so remember the choice and what was typed.
	var key = 'bs-pay-' + page.getAttribute('data-order');
	var ref = page.querySelector('#bs_pay_ref');
	var saved = {};
	try { saved = JSON.parse(sessionStorage.getItem(key)) || {}; } catch (e) {}
	['type', 'method'].forEach(function (k) {
		var radio = saved[k] && page.querySelector('input[name="bs_pay_' + k + '"][value="' + saved[k] + '"]');
		if (radio) { radio.checked = true; }
	});
	if (saved.ref && ref && !page.querySelector('.bs-refused')) { ref.value = saved.ref; }
	function keep() {
		var type = page.querySelector('input[name="bs_pay_type"]:checked');
		var method = page.querySelector('input[name="bs_pay_method"]:checked');
		try { sessionStorage.setItem(key, JSON.stringify({ type: type && type.value, method: method && method.value, ref: ref && ref.value })); } catch (e) {}
	}
	page.addEventListener('change', function (e) {
		if (e.target.name === 'bs_pay_type' || e.target.name === 'bs_pay_method') { show(); keep(); }
	});
	page.addEventListener('input', keep);
	show();

	/* Send in the background and show the answer: checking, then confirmed, refused or waiting. */
	var form = page.querySelector('.bs-payform');
	var box = page.querySelector('.bs-result');
	if (!form || !box || !box.showModal || !window.fetch) { return; }
	function result(state, title, text, url) {
		box.setAttribute('data-state', state);
		box.querySelector('h2').textContent = title;
		box.querySelector('p').textContent = text;
		var go = box.querySelector('.bs-result-go');
		if (url) { go.href = url; }
		if (!box.open) { box.showModal(); }
		box.focus();
	}
	function send(data) {
		data.append('bs_ajax', '1');
		result('busy', box.getAttribute('data-busy-title'), box.getAttribute('data-busy-text'));
		fetch(window.location.href, { method: 'POST', body: data, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (a) {
				if (a.go) { window.location.href = a.go; return; }
				result(a.state, a.title, a.text, a.url);
			})
			.catch(function () {
				result('lost', box.getAttribute('data-lost-title'), box.getAttribute('data-lost-text'), box.getAttribute('data-orders'));
			});
	}
	form.addEventListener('submit', function (e) {
		e.preventDefault();
		send(new FormData(form));
	});
	box.addEventListener('cancel', function (e) { if (box.getAttribute('data-state') !== 'bad') { e.preventDefault(); } });
	box.querySelector('.bs-result-retry').addEventListener('click', function () {
		box.close();
		ref.value = '';
		keep();
		ref.focus();
	});
	box.querySelector('.bs-result-ask').addEventListener('click', function () {
		var data = new FormData();
		['bs_pay_order', 'bs_pay_nonce'].forEach(function (n) { data.append(n, form.querySelector('[name="' + n + '"]').value); });
		data.append('bs_pay_ask', '1');
		send(data);
	});
})();
