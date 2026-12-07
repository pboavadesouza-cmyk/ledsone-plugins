(function () {
	'use strict';

	function copyText(text) {
		if (navigator.clipboard && window.isSecureContext) {
			return navigator.clipboard.writeText(text);
		}
		return new Promise(function (resolve, reject) {
			var t = document.createElement('textarea');
			t.value = text;
			t.setAttribute('readonly', '');
			t.style.position = 'fixed';
			t.style.opacity = '0';
			document.body.appendChild(t);
			t.select();
			var ok = false;
			try { ok = document.execCommand('copy'); } catch (e) {}
			document.body.removeChild(t);
			ok ? resolve() : reject();
		});
	}

	document.addEventListener('click', function (e) {
		var btn = e.target.closest('[data-lo-cp-copy]');
		if (!btn) return;
		var code = btn.getAttribute('data-lo-cp-copy');
		var label = btn.querySelector('span');
		var original = label ? label.textContent : '';
		copyText(code).then(function () {
			btn.classList.add('is-done');
			if (label) label.textContent = 'Copiado!';
			setTimeout(function () {
				btn.classList.remove('is-done');
				if (label) label.textContent = original;
			}, 2600);
		}, function () {
			if (label) label.textContent = code;
		});
	});
})();
