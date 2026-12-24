/**
 * Single post: the Share button under the title. It opens a small menu with the
 * share links and Copy link. Without this script the links are always visible.
 * Vanilla JS.
 */
(function () {
	'use strict';

	var box = document.querySelector('[data-post-share]');
	if (!box) {
		return;
	}

	var btn = box.querySelector('[data-share]');
	var menu = box.querySelector('[data-sharemenu]');
	var copyBtn = box.querySelector('[data-copy]');
	var copyLabel = box.querySelector('[data-copy-label]');
	if (!btn || !menu) {
		return;
	}

	box.classList.add('is-js');

	function setOpen(open) {
		menu.classList.toggle('is-open', open);
		btn.setAttribute('aria-expanded', open ? 'true' : 'false');
	}

	btn.addEventListener('click', function () {
		setOpen(!menu.classList.contains('is-open'));
	});

	document.addEventListener('click', function (e) {
		if (!box.contains(e.target)) {
			setOpen(false);
		}
	});

	box.addEventListener('keydown', function (e) {
		if (e.key === 'Escape' && menu.classList.contains('is-open')) {
			setOpen(false);
			btn.focus();
		}
	});

	// Keep the menu out of the tab order while it is closed.
	var links = [].slice.call(menu.querySelectorAll('a, button'));
	function syncTabs() {
		var open = menu.classList.contains('is-open');
		links.forEach(function (el) {
			el.tabIndex = open ? 0 : -1;
		});
	}
	new MutationObserver(syncTabs).observe(menu, { attributes: true, attributeFilter: ['class'] });
	syncTabs();

	if (copyBtn) {
		copyBtn.addEventListener('click', function () {
			var url = box.getAttribute('data-url') || window.location.href;
			var done = function () {
				if (copyLabel) {
					var old = copyLabel.textContent;
					copyLabel.textContent = box.getAttribute('data-copied') || 'Copied';
					setTimeout(function () {
						copyLabel.textContent = old;
					}, 1800);
				}
			};
			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(url).then(done, done);
			} else {
				var ta = document.createElement('textarea');
				ta.value = url;
				document.body.appendChild(ta);
				ta.select();
				try {
					document.execCommand('copy');
				} catch (err) {}
				document.body.removeChild(ta);
				done();
			}
		});
	}
})();
