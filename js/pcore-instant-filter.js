/**
 * PSM Core — Instant client-side search filter for WP Admin.
 *
 * Replaces the slow AJAX search on Installed Plugins (plugins.php) with
 * immediate DOM filtering. On standard list tables (Posts, Pages, Users,
 * Terms, Comments), it also filters live while typing when all items are
 * already on the current page (no pagination), without breaking Enter
 * server-side search on paginated tables.
 */
(function () {
	'use strict';

	function normalize(str) {
		return (str || '').toLowerCase().trim();
	}

	function setCountText(countEl, visible, total, singular, plural) {
		if (!countEl) {
			return;
		}
		if (!countEl.dataset.pcoreOriginalCount) {
			countEl.dataset.pcoreOriginalCount = countEl.textContent;
		}
		if (visible === total) {
			countEl.textContent = countEl.dataset.pcoreOriginalCount;
			return;
		}
		var label = visible === 1 ? singular : plural;
		countEl.textContent = visible + ' ' + label;
	}

	function initPluginsFilter() {
		var input = document.getElementById('plugin-search-input');
		var tbody = document.getElementById('the-list');
		if (!input || !tbody) {
			return;
		}

		// Prevent WordPress updates.js AJAX search from firing on keystrokes.
		var form = input.closest('form');
		var countEls = document.querySelectorAll('.displaying-num');

		// Remove the WP AJAX search class/data hooks so updates.js leaves it alone.
		input.classList.remove('wp-filter-search');

		var rows = Array.prototype.slice.call(tbody.querySelectorAll(':scope > tr'));
		var pluginRows = [];
		var updateRowsByPlugin = Object.create(null);

		rows.forEach(function (tr) {
			if (tr.classList.contains('plugin-update-tr')) {
				var key = tr.getAttribute('data-plugin') || '';
				if (key) {
					if (!updateRowsByPlugin[key]) {
						updateRowsByPlugin[key] = [];
					}
					updateRowsByPlugin[key].push(tr);
				}
				return;
			}
			if (tr.classList.contains('no-items')) {
				return;
			}
			var titleEl = tr.querySelector('.plugin-title strong, .plugin-title');
			var descEl = tr.querySelector('.plugin-description, .column-description');
			var haystack = normalize(
				(titleEl ? titleEl.textContent : '') + ' ' +
				(descEl ? descEl.textContent : '') + ' ' +
				(tr.getAttribute('data-plugin') || '') + ' ' +
				(tr.getAttribute('data-slug') || '')
			);
			pluginRows.push({
				tr: tr,
				key: tr.getAttribute('data-plugin') || '',
				haystack: haystack
			});
		});

		if (pluginRows.length === 0) {
			return;
		}

		var emptyRow = document.createElement('tr');
		emptyRow.className = 'no-items pcore-no-results';
		emptyRow.style.display = 'none';
		var colCount = tbody.closest('table')
			? tbody.closest('table').querySelectorAll('thead th, thead td').length || 4
			: 4;
		emptyRow.innerHTML = '<td class="colspanchange" colspan="' + colCount + '">No plugins found matching your filter.</td>';
		tbody.appendChild(emptyRow);

		function applyFilter() {
			var query = normalize(input.value);
			var tokens = query ? query.split(/\s+/) : [];
			var visible = 0;

			pluginRows.forEach(function (item) {
				var matched = tokens.length === 0 || tokens.every(function (t) {
					return item.haystack.indexOf(t) !== -1;
				});
				item.tr.style.display = matched ? '' : 'none';
				if (matched) {
					visible++;
				}
				var updates = updateRowsByPlugin[item.key];
				if (updates) {
					updates.forEach(function (u) {
						u.style.display = matched ? '' : 'none';
					});
				}
			});

			emptyRow.style.display = visible === 0 ? '' : 'none';
			countEls.forEach(function (el) {
				setCountText(el, visible, pluginRows.length, 'item', 'items');
			});
		}

		function interceptEvent(e) {
			e.stopImmediatePropagation();
			applyFilter();
		}

		input.addEventListener('input', interceptEvent, true);
		input.addEventListener('keyup', function (e) {
			if (e.key === 'Escape') {
				input.value = '';
			}
			e.stopImmediatePropagation();
			applyFilter();
		}, true);
		input.addEventListener('search', interceptEvent, true);

		if (form) {
			form.addEventListener('submit', function (e) {
				e.preventDefault();
				e.stopImmediatePropagation();
				applyFilter();
			}, true);
		}

		if (input.value) {
			applyFilter();
		}
	}

	function initUnpaginatedListTableFilter() {
		var tbody = document.getElementById('the-list');
		if (!tbody) {
			return;
		}
		var input = document.querySelector('.search-box input[type="search"]');
		if (!input) {
			return;
		}

		// Only hijack live filtering when all rows are already on this page.
		var pagination = document.querySelector('.tablenav-pages');
		if (pagination && !pagination.classList.contains('one-page') && !pagination.classList.contains('no-pages')) {
			return;
		}

		var rows = Array.prototype.slice.call(tbody.querySelectorAll(':scope > tr')).filter(function (tr) {
			return !tr.classList.contains('no-items');
		});
		if (rows.length === 0) {
			return;
		}

		var items = rows.map(function (tr) {
			return {
				tr: tr,
				haystack: normalize(tr.textContent)
			};
		});

		var countEls = document.querySelectorAll('.displaying-num');

		function applyFilter() {
			var query = normalize(input.value);
			var tokens = query ? query.split(/\s+/) : [];
			var visible = 0;

			items.forEach(function (item) {
				var matched = tokens.length === 0 || tokens.every(function (t) {
					return item.haystack.indexOf(t) !== -1;
				});
				item.tr.style.display = matched ? '' : 'none';
				if (matched) {
					visible++;
				}
			});

			countEls.forEach(function (el) {
				setCountText(el, visible, items.length, 'item', 'items');
			});
		}

		input.addEventListener('input', applyFilter);
		input.addEventListener('search', applyFilter);
		input.addEventListener('keyup', function (e) {
			if (e.key === 'Escape') {
				input.value = '';
				applyFilter();
			}
		});
	}

	function boot() {
		if (document.body.classList.contains('plugins-php')) {
			initPluginsFilter();
		} else if (!document.body.classList.contains('themes-php')) {
			// Themes (themes.php) already uses WP's built-in client-side Backbone filter.
			initUnpaginatedListTableFilter();
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
