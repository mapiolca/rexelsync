(function ($) {
	'use strict';

	const markers = '.rexelsync-stock-preview';
	const states = new WeakMap();
	const selector = 'form#addproduct [name="qty"], form#addproduct [name="idprodfournprice"], form#addproduct [name="prod_entry_mode"], form#addproduct [name="fournprice"]';
	const formatter = new Intl.NumberFormat(document.documentElement.lang || undefined, { maximumFractionDigits: 8 });

	function quantity(value) {
		const normalized = value.trim().replace(/[\s\u00a0\u202f']/g, '');
		const decimal = Math.max(normalized.lastIndexOf(','), normalized.lastIndexOf('.'));
		const numeric = decimal < 0 ? normalized : normalized.slice(0, decimal).replace(/[,.]/g, '') + '.' + normalized.slice(decimal + 1);
		return /^[+]?\d+(?:\.\d+)?$/.test(numeric) ? Number(numeric) : NaN;
	}

	function redraw(marker, state) {
		const qty = quantity(state.form.querySelector('[name="qty"]')?.value || '');
		const stock = state.stock;
		let message = '';
		if (!state.loading && state.selection && Number.isFinite(qty) && qty > 0) {
			if (stock?.total == null) {
				message = marker.dataset.unknown;
			} else if (qty > stock.total) {
				message = marker.dataset.shortage
					.replace('{qty}', formatter.format(qty))
					.replace('{total}', formatter.format(stock.total))
					.replace('{delta}', formatter.format(qty - stock.total));
			}
			if (message && stock?.date) {
				message += ' ' + stock.date;
			}
		}
		if (marker.textContent !== message) {
			marker.textContent = message;
		}
		marker.title = stock?.detail || '';
		marker.hidden = !message;
		const row = marker.closest('.rexelsync-stock-preview-row');
		if (row) row.hidden = !message;
	}

	function update(marker) {
		const form = marker.closest('form#addproduct');
		if (!form) return;
		let state = states.get(marker);
		if (!state) {
			state = { form, initial: JSON.parse(marker.dataset.initial) };
			states.set(marker, state);
		}

		const isEdit = marker.dataset.edit === '1';
		const free = form.querySelector('[name="prod_entry_mode"]:checked')?.value === 'free';
		const field = form.querySelector(isEdit ? '[name="fournprice"]' : '[name="idprodfournprice"]');
		let selection = isEdit ? (field?.value || 'saved') : (free ? '' : (field?.value || ''));
		if (selection === '-1' || selection === '0') selection = isEdit ? 'saved' : '';
		if (state.selection === selection) {
			redraw(marker, state);
			return;
		}

		state.request?.abort();
		state.selection = selection;
		state.stock = selection === 'saved' ? state.initial : null;
		state.loading = /^\d+$/.test(selection);
		redraw(marker, state);
		if (!state.loading) return;

		const request = new AbortController();
		state.request = request;
		// The native hidden input named "action" can shadow HTMLFormElement.action.
		const url = new URL(form.getAttribute('action') || window.location.href, window.location.href);
		url.hash = '';
		url.searchParams.set('rexelsync_stock_preview', selection);
		fetch(url, { signal: request.signal, credentials: 'same-origin' })
			.then(response => response.ok ? response.json() : null)
			.catch(() => null)
			.then(stock => {
				if (state.request === request && state.selection === selection && marker.isConnected) {
					state.stock = stock;
					state.loading = false;
					redraw(marker, state);
				}
			});
	}

	$(function () {
		$(document).off('.rexelsyncStock', selector).on('input.rexelsyncStock change.rexelsyncStock', selector, function () {
			this.form?.querySelectorAll(markers).forEach(update);
		});
		document.querySelectorAll(markers).forEach(update);
		new MutationObserver(records => records.forEach(record => record.addedNodes.forEach(node => {
			if (node.nodeType !== Node.ELEMENT_NODE) return;
			if (node.matches(markers)) update(node);
			node.querySelectorAll(markers).forEach(update);
		}))).observe(document.body, { childList: true, subtree: true });
	});
})(jQuery);
