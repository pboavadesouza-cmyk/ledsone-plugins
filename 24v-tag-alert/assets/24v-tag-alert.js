/* Desenvolvido por Paulo Sergio */
(function () {
	'use strict';

	var pattern = /(^|[^0-9a-z])24\s*v(olts?|dc)?(?![0-9a-z])/i;
	var settings = window.lo24vSettings || {};

	function buildBadge(context) {
		var badge = document.createElement('span');
		var icon = document.createElement('span');

		badge.className = 'lo24v-badge lo24v-badge--' + context;
		badge.setAttribute('role', 'note');
		badge.setAttribute('title', settings.label || '');
		badge.setAttribute('aria-label', settings.label || '');

		icon.className = 'lo24v-badge__icon';
		icon.setAttribute('aria-hidden', 'true');
		icon.textContent = '⚡';

		badge.appendChild(icon);
		badge.appendChild(document.createTextNode(settings.text || '24 VOLTS'));

		return badge;
	}

	function hasSaleFlash(gallery) {
		if (gallery.querySelector('.onsale')) {
			return true;
		}

		var sibling = gallery.parentNode ? gallery.parentNode.firstElementChild : null;

		while (sibling) {
			if (sibling.classList && sibling.classList.contains('onsale')) {
				return true;
			}
			sibling = sibling.nextElementSibling;
		}

		return false;
	}

	function watchVariations(holder) {
		var ids = holder.getAttribute('data-lo24v-variations');

		if (!ids) {
			return;
		}

		var list = ids.split(',');

		holder.classList.add('is-waiting');

		if (!window.jQuery) {
			return;
		}

		var $form = window.jQuery('form.variations_form');

		function update(variationId) {
			holder.classList.toggle('is-waiting', list.indexOf(String(variationId)) === -1);
		}

		$form.on('found_variation', function (event, variation) {
			update(variation && variation.variation_id);
		});

		$form.on('reset_data hide_variation', function () {
			holder.classList.add('is-waiting');
		});

		var current = $form.find('input.variation_id').val();

		if (current) {
			update(current);
		}
	}

	function placeSingle() {
		var holder = document.querySelector('[data-lo24v-single]');

		if (!holder) {
			return;
		}

		var gallery = document.querySelector('div.product .woocommerce-product-gallery, .woocommerce-product-gallery, div.product div.images');

		if (gallery) {
			gallery.classList.add('lo24v-has-badge');

			if (hasSaleFlash(gallery)) {
				gallery.classList.add('lo24v-has-sale');
			}

			gallery.appendChild(holder);
		} else {
			var summary = document.querySelector('div.product .summary, div.product .entry-summary');

			if (!summary) {
				return;
			}

			holder.classList.add('lo24v-single-holder--inline');
			summary.insertBefore(holder, summary.firstChild);
		}

		holder.classList.add('is-ready');
		watchVariations(holder);
	}

	function decorateBlockItems() {
		var names = document.querySelectorAll('.wc-block-components-product-name');

		for (var i = 0; i < names.length; i++) {
			var name = names[i];

			if (name.querySelector('.lo24v-badge')) {
				continue;
			}

			var row = name.closest('.wc-block-cart-items__row, .wc-block-components-order-summary-item') || name;

			if (row.querySelector('.lo24v-badge') || !pattern.test(row.textContent || '')) {
				continue;
			}

			name.appendChild(buildBadge('cart'));
		}
	}

	function observeBlocks() {
		if (!document.querySelector('.wp-block-woocommerce-cart, .wp-block-woocommerce-checkout, .wc-block-cart, .wc-block-checkout, .wc-block-components-product-name')) {
			return;
		}

		var scheduled = false;

		function run() {
			scheduled = false;
			decorateBlockItems();
		}

		decorateBlockItems();

		new MutationObserver(function () {
			if (!scheduled) {
				scheduled = true;
				window.requestAnimationFrame(run);
			}
		}).observe(document.body, { childList: true, subtree: true });
	}

	function init() {
		placeSingle();
		observeBlocks();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
