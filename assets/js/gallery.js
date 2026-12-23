/**
 * Gallery listing: search, year filter, live count, show more, and reveal on
 * scroll. Vanilla JS. Without it every album is already in the page.
 */
(function () {
	'use strict';

	var root = document.querySelector('.met-gallery');
	var grid = root && root.querySelector('[data-gallery-grid]');
	if (!root || !grid) {
		return;
	}

	root.classList.add('is-js');
	root.setAttribute('data-ready', '1');

	var i18n = {};
	try {
		i18n = JSON.parse(root.getAttribute('data-i18n') || '{}');
	} catch (e) {
		i18n = {};
	}

	var perPage = parseInt(root.getAttribute('data-count'), 10) || 12;
	var total = parseInt(root.getAttribute('data-total'), 10) || 0;
	var items = [].slice.call(grid.children);
	var feature = root.querySelector('[data-gallery-feature]');
	var input = root.querySelector('.met-gallery__input');
	var yearButtons = [].slice.call(root.querySelectorAll('.met-gallery__year'));
	var yearSelect = root.querySelector('.met-gallery__select');
	var countEl = root.querySelector('[data-gallery-count]');
	var emptyEl = root.querySelector('[data-gallery-empty]');
	var moreWrap = root.querySelector('[data-gallery-more-wrap]');
	var moreBtn = root.querySelector('[data-gallery-more]');
	var statusEl = root.querySelector('[data-gallery-status]');
	var resetBtn = root.querySelector('[data-gallery-reset]');
	var state = { q: '', year: '', limit: perPage };

	function norm(text) {
		return String(text || '')
			.toLowerCase()
			.replace(/[\u2018\u2019\u02bc]/g, "'")
			.replace(/\s+/g, ' ')
			.trim();
	}

	items.forEach(function (item) {
		var title = item.querySelector('.met-gcard__title');
		var venue = item.querySelector('.met-gcard__venue');
		item._haystack = norm((title ? title.textContent : '') + ' ' + (venue ? venue.textContent : ''));
	});

	function matches(item) {
		if (state.year && item.getAttribute('data-year') !== state.year) {
			return false;
		}
		return !state.q || item._haystack.indexOf(state.q) !== -1;
	}

	function albums(n) {
		return n === 1 ? i18n.albumOne : String(i18n.albumMany || '%d albums').replace('%d', n);
	}

	function apply(opts) {
		opts = opts || {};
		var filtering = state.q !== '' || state.year !== '';
		var shown = [];

		items.forEach(function (item) {
			var isDup = item.hasAttribute('data-dup');
			var ok = filtering ? matches(item) : !isDup;
			item.hidden = !ok;
			if (ok) {
				shown.push(item);
			}
		});

		shown.forEach(function (item, i) {
			var extra = i >= state.limit;
			item.classList.toggle('is-extra', extra);
			if (opts.instant && !extra) {
				item.classList.add('is-seen');
			}
		});

		if (feature) {
			feature.hidden = filtering;
			if (opts.instant) {
				feature.classList.add('is-seen');
			}
		}

		var count = filtering ? shown.length : total;
		var visible = Math.min(state.limit, shown.length) + (feature && !filtering ? 1 : 0);

		if (countEl) {
			countEl.textContent = albums(count);
		}
		if (emptyEl) {
			emptyEl.hidden = shown.length !== 0;
		}
		if (moreWrap) {
			moreWrap.hidden = shown.length <= state.limit;
		}
		if (statusEl) {
			statusEl.textContent = String(i18n.showing || 'Showing %1$d of %2$d').replace('%1$d', visible).replace('%2$d', count);
		}
		if (opts.fade) {
			grid.classList.remove('is-fade');
			void grid.offsetWidth;
			grid.classList.add('is-fade');
		}

		return shown;
	}

	function setYear(year) {
		state.year = year;
		yearButtons.forEach(function (btn) {
			var on = btn.getAttribute('data-year') === year;
			btn.classList.toggle('is-active', on);
			btn.setAttribute('aria-pressed', on ? 'true' : 'false');
		});
		if (yearSelect) {
			yearSelect.value = year;
		}
	}

	function refilter() {
		state.limit = perPage;
		apply({ fade: true, instant: true });
	}

	var timer = 0;
	if (input) {
		input.addEventListener('input', function () {
			window.clearTimeout(timer);
			timer = window.setTimeout(function () {
				state.q = norm(input.value);
				refilter();
			}, 120);
		});
	}

	yearButtons.forEach(function (btn) {
		btn.addEventListener('click', function () {
			setYear(btn.getAttribute('data-year') || '');
			refilter();
		});
	});

	if (yearSelect) {
		yearSelect.addEventListener('change', function () {
			setYear(yearSelect.value);
			refilter();
		});
	}

	if (resetBtn) {
		resetBtn.addEventListener('click', function () {
			if (input) {
				input.value = '';
			}
			state.q = '';
			setYear('');
			refilter();
			if (input) {
				input.focus();
			}
		});
	}

	if (moreBtn) {
		moreBtn.addEventListener('click', function () {
			var before = state.limit;
			state.limit += perPage;
			var shown = apply();
			var first = shown[before];
			var link = first && first.querySelector('a');
			if (link) {
				link.focus({ preventScroll: false });
			}
		});
	}

	apply();

	/* Reveal on entering the view: rise and fade, once. Rows stagger by 80ms, 240ms at most. */
	var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	var targets = [].slice.call(root.querySelectorAll('[data-reveal]'));

	if (reduce || !('IntersectionObserver' in window)) {
		targets.forEach(function (el) {
			el.classList.add('is-seen');
		});
		return;
	}

	function settle(el) {
		el.classList.remove('is-in');
		el.classList.add('is-seen');
		el.style.animationDelay = '';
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
			if (!visible.length) {
				return;
			}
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
				var base = parseInt(el.getAttribute('data-delay'), 10) || 0;
				el.style.animationDelay = base + Math.min(index * 80, 240) + 'ms';
				el.classList.add('is-in');
				el.addEventListener('animationend', function done(ev) {
					if (ev.target === el) {
						el.removeEventListener('animationend', done);
						settle(el);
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
