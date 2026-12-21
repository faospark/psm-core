/**
 * PSM Core — Detached Admin Notification Collector
 * Initializes PHP-captured notices inside #psm-notice-drawer, sweeps any late
 * or AJAX-injected notices out of #wpbody-content, updates the bell badge, and
 * shows brief non-blocking toasts for immediate action feedback.
 */
(function () {
	'use strict';

	var NOTICE_SELECTOR = '.notice:not(.inline):not(.hidden):not(.hide-if-js):not(.notice-alt), div.updated:not(.inline):not(.hidden):not(.hide-if-js), div.error:not(.inline):not(.hidden):not(.hide-if-js), #update-nag, .update-nag';

	function init() {
		var root = document.getElementById('wpbody-content');
		var drawerBody = document.getElementById('psm-notice-drawer-body');
		var emptyState = document.getElementById('psm-notice-empty');
		var countEl = document.getElementById('psm-notice-count');
		var toggleBtn = document.getElementById('psm-notice-toggle');
		var toastStack = document.getElementById('psm-toast-stack');

		if (!root || !drawerBody || !countEl) return;

		function updateCount() {
			var items = drawerBody.querySelectorAll('.psm-detached-notice');
			var n = items.length;
			countEl.textContent = String(n);
			countEl.hidden = n === 0;
			if (emptyState) emptyState.hidden = n > 0;
			if (toggleBtn) toggleBtn.classList.toggle('has-notices', n > 0);
		}

		function getNoticeText(el) {
			var clone = el.cloneNode(true);
			var junk = clone.querySelectorAll('.notice-dismiss, .screen-reader-text, script, style');
			for (var i = 0; i < junk.length; i++) {
				junk[i].remove();
			}
			return (clone.textContent || '').trim().replace(/\s+/g, ' ');
		}

		function showToast(notice) {
			if (!toastStack) return;
			var isFeedback = notice.classList.contains('notice-success') ||
				notice.classList.contains('updated') ||
				notice.classList.contains('notice-error') ||
				notice.classList.contains('error');
			var text = getNoticeText(notice);
			if (!isFeedback || !text || text.length > 180) return;

			var toast = document.createElement('div');
			toast.className = 'psm-toast' + (notice.classList.contains('notice-error') || notice.classList.contains('error') ? ' is-error' : ' is-success');
			toast.textContent = text;
			toastStack.appendChild(toast);

			setTimeout(function () {
				toast.classList.add('is-leaving');
				setTimeout(function () { toast.remove(); }, 250);
			}, 4000);
		}

		function wireNotice(el, moveIntoDrawer) {
			if (!el || el.nodeType !== 1 || el.id === 'psm-notice-empty' || el.classList.contains('psm-notice-history')) return;
			if (el.tagName === 'SCRIPT' || el.tagName === 'STYLE' || el.tagName === 'LINK') return;
			if (el.closest('.hide-if-js, .hidden, [hidden], noscript')) return;
			if (el.style && el.style.display === 'none') return;
			if (moveIntoDrawer && window.getComputedStyle(el).display === 'none') return;
			if (!getNoticeText(el) && !el.querySelector('img, a')) return;

			// If WP core common.js moved an already-collected notice back into #wpbody-content,
			// pull it back into the drawer without re-toasting.
			if (el.dataset.psmCollected === '1') {
				if (moveIntoDrawer && !el.closest('#psm-notice-drawer')) {
					el.classList.add('inline');
					drawerBody.insertBefore(el, emptyState);
				}
				return;
			}

			el.dataset.psmCollected = '1';
			el.classList.add('psm-detached-notice', 'inline');

			var dismissBtn = el.querySelector('.notice-dismiss');
			if (dismissBtn) {
				dismissBtn.addEventListener('click', function () {
					setTimeout(function () {
						el.remove();
						updateCount();
					}, 120);
				});
			}

			if (moveIntoDrawer) {
				drawerBody.insertBefore(el, emptyState);
				logNotice(el);
			}
			showToast(el);
		}

		function logNotice(el) {
			var drawer = document.getElementById('psm-notice-drawer');
			if (!drawer || !drawer.dataset.ajaxUrl || !drawer.dataset.logNonce) return;
			var text = getNoticeText(el);
			if (!text) return;

			var type = 'info';
			if (el.classList.contains('notice-error') || el.classList.contains('error')) {
				type = 'error';
			} else if (el.classList.contains('notice-warning')) {
				type = 'warning';
			} else if (el.classList.contains('notice-success') || el.classList.contains('updated')) {
				type = 'success';
			}

			var body = new URLSearchParams({
				action: 'psm_log_notification',
				nonce: drawer.dataset.logNonce,
				type: type,
				message: text.slice(0, 300),
				page: window.location.pathname + window.location.search
			});

			fetch(drawer.dataset.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				keepalive: true,
				body: body
			}).catch(function () {});
		}

		function sweep() {
			// 1. Wire notices already captured at the PHP layer inside the drawer
			var existing = Array.prototype.slice.call(drawerBody.children);
			for (var i = 0; i < existing.length; i++) {
				wireNotice(existing[i], false);
			}

			// 2. Sweep any late / AJAX / options-head / common.js-relocated notices from #wpbody-content
			var found = root.querySelectorAll(NOTICE_SELECTOR + ', .psm-detached-notice');
			for (var j = 0; j < found.length; j++) {
				if (found[j].closest('#psm-notice-drawer, .media-modal, dialog, .components-modal__frame, .theme-browser, .plugin-card')) continue;
				wireNotice(found[j], true);
			}

			updateCount();
		}

		sweep();
		setTimeout(sweep, 150);

		var observer = new MutationObserver(function (mutations) {
			var dirty = false;
			for (var i = 0; i < mutations.length; i++) {
				if (mutations[i].addedNodes.length > 0) {
					dirty = true;
					break;
				}
			}
			if (dirty) {
				requestAnimationFrame(sweep);
			}
		});
		observer.observe(root, { childList: true, subtree: true });
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init, { once: true });
	} else {
		init();
	}
})();
