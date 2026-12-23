/**
 * Album page: Copy link and Share, "Show all photos", reveal on scroll, and the
 * photo viewer (a <dialog>). Vanilla JS, loaded only on album pages. Every photo
 * is also a plain link to the full image, so the page works without it.
 */
(function () {
	'use strict';

	var page = document.querySelector('.met-album');
	if (!page) {
		return;
	}

	page.classList.add('is-js');
	page.setAttribute('data-ready', '1');

	var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

	/* Copy link and Share ------------------------------------------------- */

	var actions = page.querySelector('[data-album-actions]');
	if (actions) {
		var url = actions.getAttribute('data-url');
		var title = actions.getAttribute('data-title');
		var copyBtn = actions.querySelector('[data-copy]');
		var copyLabel = actions.querySelector('[data-copy-label]');
		var shareBtn = actions.querySelector('[data-share]');
		var menu = actions.querySelector('[data-sharemenu]');
		var copyText = copyLabel ? copyLabel.textContent : '';
		var copyTimer = 0;

		var copied = function () {
			if (!copyLabel) {
				return;
			}
			copyLabel.textContent = actions.getAttribute('data-copied') || 'Copied';
			window.clearTimeout(copyTimer);
			copyTimer = window.setTimeout(function () {
				copyLabel.textContent = copyText;
			}, 2200);
		};

		var legacyCopy = function () {
			var area = document.createElement('textarea');
			area.value = url;
			area.setAttribute('readonly', '');
			area.style.position = 'fixed';
			area.style.opacity = '0';
			document.body.appendChild(area);
			area.select();
			try {
				document.execCommand('copy');
				copied();
			} catch (e) {
				window.prompt('', url);
			}
			document.body.removeChild(area);
		};

		if (copyLabel) {
			copyLabel.setAttribute('aria-live', 'polite');
		}

		if (copyBtn) {
			copyBtn.addEventListener('click', function () {
				if (navigator.clipboard && window.isSecureContext) {
					navigator.clipboard.writeText(url).then(copied, legacyCopy);
				} else {
					legacyCopy();
				}
			});
		}

		var closeMenu = function () {
			if (menu && menu.classList.contains('is-open')) {
				menu.classList.remove('is-open');
				shareBtn.setAttribute('aria-expanded', 'false');
			}
		};

		if (shareBtn) {
			shareBtn.addEventListener('click', function () {
				if (navigator.share) {
					navigator.share({ title: title, url: url }).catch(function () {});
					return;
				}
				var open = menu.classList.toggle('is-open');
				shareBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
			});
			document.addEventListener('click', function (e) {
				if (!actions.contains(e.target)) {
					closeMenu();
				}
			});
			document.addEventListener('keydown', function (e) {
				if (e.key === 'Escape' && menu && menu.classList.contains('is-open')) {
					closeMenu();
					shareBtn.focus();
				}
			});
		}
	}

	/* Photos --------------------------------------------------------------- */

	var section = page.querySelector('[data-album-photos]');
	var links = section ? [].slice.call(section.querySelectorAll('[data-photo]')) : [];

	var showAll = section && section.querySelector('[data-show-all]');
	if (showAll) {
		showAll.addEventListener('click', function () {
			var wide = window.matchMedia('(min-width: 700px)').matches;
			section.classList.add('is-open');
			var first = section.querySelector(wide ? '[data-xd] a' : '[data-xm] a');
			if (first) {
				first.focus();
			}
		});
	}

	/* Viewer --------------------------------------------------------------- */

	var canDialog = typeof document.createElement('dialog').showModal === 'function';
	if (section && links.length && canDialog) {
		var t = function (name, fallback) {
			return section.getAttribute('data-t-' + name) || fallback;
		};
		var icon = function (d) {
			return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' + d + '</svg>';
		};
		var albumTitle = section.getAttribute('data-title') || '';
		var n = links.length;
		var dlg = null;
		var els = {};
		var current = 0;
		var opener = null;
		var pushed = false;

		var build = function () {
			dlg = document.createElement('dialog');
			dlg.className = 'met-viewer';
			dlg.setAttribute('aria-label', t('viewer', 'Photo viewer'));
			dlg.innerHTML =
				'<div class="met-viewer__top"><div class="met-viewer__heading"><p class="met-viewer__title"></p><p class="met-viewer__count" aria-live="polite"></p></div>' +
				'<button type="button" class="met-viewer__btn met-viewer__close">' + icon('<path d="M6 6l12 12M18 6L6 18"/>') + '</button></div>' +
				'<div class="met-viewer__stage">' +
				'<button type="button" class="met-viewer__btn met-viewer__prev">' + icon('<path d="M14.5 6l-6 6 6 6"/>') + '</button>' +
				'<figure class="met-viewer__figure"><img class="met-viewer__img" alt=""></figure>' +
				'<button type="button" class="met-viewer__btn met-viewer__next">' + icon('<path d="M9.5 6l6 6-6 6"/>') + '</button></div>' +
				'<div class="met-viewer__strip"></div>';
			document.body.appendChild(dlg);

			els.title = dlg.querySelector('.met-viewer__title');
			els.count = dlg.querySelector('.met-viewer__count');
			els.img = dlg.querySelector('.met-viewer__img');
			els.strip = dlg.querySelector('.met-viewer__strip');
			els.stage = dlg.querySelector('.met-viewer__stage');
			els.close = dlg.querySelector('.met-viewer__close');
			els.prev = dlg.querySelector('.met-viewer__prev');
			els.next = dlg.querySelector('.met-viewer__next');
			els.title.textContent = albumTitle;
			els.close.setAttribute('aria-label', t('close', 'Close'));
			els.prev.setAttribute('aria-label', t('prev', 'Previous photo'));
			els.next.setAttribute('aria-label', t('next', 'Next photo'));

			links.forEach(function (link, i) {
				var b = document.createElement('button');
				var img = document.createElement('img');
				b.type = 'button';
				b.className = 'met-viewer__thumb';
				b.setAttribute('aria-label', String(t('photo', 'Photo %1$d of %2$d')).replace('%1$d', i + 1).replace('%2$d', n));
				img.src = link.getAttribute('data-thumb') || link.href;
				img.alt = '';
				img.loading = 'lazy';
				b.appendChild(img);
				b.addEventListener('click', function () {
					show(i, true);
				});
				els.strip.appendChild(b);
			});

			els.close.addEventListener('click', function () {
				dlg.close();
			});
			els.prev.addEventListener('click', function () {
				show(current - 1, true);
			});
			els.next.addEventListener('click', function () {
				show(current + 1, true);
			});

			dlg.addEventListener('keydown', function (e) {
				if (e.key === 'ArrowLeft') {
					e.preventDefault();
					show(current - 1, true);
				} else if (e.key === 'ArrowRight') {
					e.preventDefault();
					show(current + 1, true);
				}
			});

			/* Swipe: a quick horizontal drag moves one photo. */
			var sx = 0;
			var sy = 0;
			var tracking = false;
			els.stage.addEventListener('pointerdown', function (e) {
				if (e.target.closest('button')) {
					return;
				}
				tracking = true;
				sx = e.clientX;
				sy = e.clientY;
			});
			els.stage.addEventListener('pointerup', function (e) {
				if (!tracking) {
					return;
				}
				tracking = false;
				var dx = e.clientX - sx;
				var dy = e.clientY - sy;
				if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy) * 1.5) {
					show(current + (dx < 0 ? 1 : -1), true);
				}
			});
			els.stage.addEventListener('pointercancel', function () {
				tracking = false;
			});

			dlg.addEventListener('close', function () {
				document.documentElement.classList.remove('met-viewer-open');
				if (pushed) {
					pushed = false;
					window.history.back();
				}
				if (opener && document.contains(opener)) {
					opener.focus();
				}
			});
		};

		var preload = function (i) {
			var img = new Image();
			img.src = links[(i + n) % n].getAttribute('data-view') || links[(i + n) % n].href;
		};

		var show = function (i, swap) {
			current = (i + n) % n;
			var link = links[current];
			els.img.classList.remove('is-swap');
			if (swap && !reduce) {
				void els.img.offsetWidth;
				els.img.classList.add('is-swap');
			}
			els.img.src = link.getAttribute('data-view') || link.href;
			els.img.alt = link.getAttribute('data-alt') || '';
			els.count.textContent = String(t('photo', 'Photo %1$d of %2$d')).replace('%1$d', current + 1).replace('%2$d', n);

			var thumbs = els.strip.children;
			for (var k = 0; k < thumbs.length; k++) {
				if (k === current) {
					thumbs[k].setAttribute('aria-current', 'true');
				} else {
					thumbs[k].removeAttribute('aria-current');
				}
			}
			var active = thumbs[current];
			if (active) {
				els.strip.scrollLeft = active.offsetLeft - (els.strip.clientWidth - active.offsetWidth) / 2;
			}

			preload(current + 1);
			preload(current - 1);
		};

		var open = function (i, from) {
			if (!dlg) {
				build();
			}
			opener = from;
			show(i, false);
			dlg.showModal();
			document.documentElement.classList.add('met-viewer-open');
			window.history.pushState({ metViewer: true }, '', window.location.href);
			pushed = true;
		};

		section.addEventListener('click', function (e) {
			var link = e.target.closest('[data-photo]');
			if (!link || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
				return;
			}
			e.preventDefault();
			open(links.indexOf(link), link);
		});

		/* Browser Back closes the viewer. */
		window.addEventListener('popstate', function () {
			if (dlg && dlg.open) {
				pushed = false;
				dlg.close();
			}
		});
	}

	/* Reveal on entering the view: rise and fade, once. ------------------- */

	var targets = [].slice.call(page.querySelectorAll('[data-reveal]'));
	if (reduce || !('IntersectionObserver' in window)) {
		targets.forEach(function (el) {
			el.classList.add('is-seen');
		});
		return;
	}

	var io = new IntersectionObserver(
		function (entries) {
			var visible = entries
				.filter(function (e) {
					return e.isIntersecting;
				})
				.map(function (e) {
					return e.target;
				});
			visible.sort(function (a, b) {
				var ra = a.getBoundingClientRect();
				var rb = b.getBoundingClientRect();
				return ra.top - rb.top || ra.left - rb.left;
			});
			var rowTop = null;
			var index = 0;
			visible.forEach(function (el) {
				var top = el.getBoundingClientRect().top;
				if (rowTop === null || Math.abs(top - rowTop) > 6) {
					rowTop = top;
					index = 0;
				}
				el.style.animationDelay = Math.min(index * 80, 240) + 'ms';
				el.classList.add('is-in');
				el.addEventListener('animationend', function done(ev) {
					if (ev.target === el) {
						el.removeEventListener('animationend', done);
						el.classList.remove('is-in');
						el.classList.add('is-seen');
						el.style.animationDelay = '';
					}
				});
				io.unobserve(el);
				index++;
			});
		},
		{ threshold: 0.08, rootMargin: '0px 0px -5% 0px' }
	);

	targets.forEach(function (el) {
		io.observe(el);
	});
})();
