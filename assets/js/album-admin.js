/**
 * "Album photos" box on the post editor.
 *
 * - Shows the box only while the Gallery category is ticked, without a reload.
 *   Hiding never removes data: the fields stay in the form.
 * - "Add photos" opens the Media Library. A photo uploaded there is converted to
 *   WebP by the server (inc/album-upload.php). While this window is open, the
 *   upload goes the classic way (to the server), not through the browser pipeline
 *   of client-side media processing, which would write JPEG files.
 *   Up to 20 photos can be added; an album that already holds more keeps all of
 *   them, and only adding is blocked.
 * - Drag to order, or use the earlier and later buttons. Remove only takes a
 *   photo out of the album.
 */
(function ($) {
	'use strict';

	var cfg = window.metAlbumAdmin || {};
	var i18n = cfg.i18n || {};
	var limit = parseInt(cfg.limit, 10) || 20;
	var $box = $('#met_hello_child_album');
	var $root = $('[data-met-aa]');
	if (!$root.length) {
		return;
	}

	var $list = $root.find('[data-aa-list]');
	var $ids = $root.find('[data-aa-ids]');
	var $count = $root.find('[data-aa-count]');
	var $add = $root.find('[data-aa-add]');
	var $msg = $root.find('[data-aa-msg]');

	function fmt(str, a, b) {
		return String(str).replace('%1$s', a).replace('%2$s', b).replace('%s', a);
	}

	function say(text) {
		$msg.text(text || '');
	}

	function items() {
		return $list.children('.met-aa__item');
	}

	function sync() {
		var ids = [];
		items().each(function (i) {
			ids.push($(this).attr('data-id'));
			$(this).find('.met-aa__num').text(i + 1);
		});
		$ids.val(ids.join(','));

		var n = ids.length;
		$count.text(n > limit ? fmt(i18n.countOver, n) : fmt(i18n.countOf, n, limit));
		$add.prop('disabled', n >= limit);
		if (n > limit) {
			say(i18n.over);
		} else if (n === limit) {
			say(i18n.full);
		} else if ($msg.data('kind') === 'limit') {
			say('');
		}
		$msg.data('kind', n >= limit ? 'limit' : '');

		var $all = items();
		$all.find('[data-move="-1"]').prop('disabled', false);
		$all.first().find('[data-move="-1"]').prop('disabled', true);
		$all.find('[data-move="1"]').prop('disabled', false);
		$all.last().find('[data-move="1"]').prop('disabled', true);
	}

	function build(att) {
		var thumb = att.sizes && att.sizes.thumbnail ? att.sizes.thumbnail.url : att.url;
		var $li = $('<li class="met-aa__item"></li>').attr('data-id', att.id);
		$li.append($('<img>').attr({ src: thumb, alt: '' }));
		$li.append('<span class="met-aa__num"></span>');
		var $tools = $('<span class="met-aa__tools"></span>');
		$tools.append($('<button type="button" class="button-link met-aa__move" data-move="-1"></button>').html('&larr;').attr('aria-label', i18n.earlier));
		$tools.append($('<button type="button" class="button-link met-aa__move" data-move="1"></button>').html('&rarr;').attr('aria-label', i18n.later));
		$tools.append($('<button type="button" class="button-link met-aa__remove" data-remove></button>').html('&times;').attr('aria-label', i18n.remove));
		$li.append($tools);
		if (att.metAlbumFailed) {
			$li.addClass('has-note').attr('title', i18n.keepWebp);
		}
		return $li;
	}

	$list.sortable({
		items: '> .met-aa__item',
		tolerance: 'pointer',
		update: sync
	});

	$list.on('click', '[data-remove]', function () {
		var $li = $(this).closest('.met-aa__item');
		var $next = $li.next().length ? $li.next() : $li.prev();
		$li.remove();
		sync();
		say(i18n.removed);
		$msg.data('kind', '');
		if ($next.length) {
			$next.find('[data-remove]').trigger('focus');
		} else {
			$add.trigger('focus');
		}
	});

	$list.on('click', '[data-move]', function () {
		var dir = parseInt($(this).attr('data-move'), 10);
		var $li = $(this).closest('.met-aa__item');
		if (dir < 0 && $li.prev().length) {
			$li.insertBefore($li.prev());
		} else if (dir > 0 && $li.next().length) {
			$li.insertAfter($li.next());
		}
		sync();
		$li.find('[data-move="' + dir + '"]').not(':disabled').trigger('focus');
	});

	// Media Library -----------------------------------------------------------

	var frame = null;

	function setUploadFlag(on) {
		var value = on ? cfg.uploadNonce : '';
		try {
			var up = frame && frame.uploader && frame.uploader.uploader;
			if (up && typeof up.param === 'function') {
				up.param('met_album_upload', value);
			}
			if (window.wp && wp.Uploader && wp.Uploader.defaults) {
				wp.Uploader.defaults.multipart_params = wp.Uploader.defaults.multipart_params || {};
				if (on) {
					wp.Uploader.defaults.multipart_params.met_album_upload = value;
				} else {
					delete wp.Uploader.defaults.multipart_params.met_album_upload;
				}
			}
		} catch (e) {}
	}

	// Client-side media processing (the editor since WordPress 7.1, the media window in 7.2):
	// the browser makes the sub-sizes as JPEG. For this window only, hand the files
	// back to the server, which makes WebP. The original function is put back when
	// the window closes, so every other upload keeps the new way.
	var pipelineRoute = null;

	function classicUploads(on) {
		var pipe = window.wp && wp.mediaUploadPipeline;
		if (!pipe || typeof pipe.routeBatch !== 'function') {
			return;
		}
		if (on && !pipelineRoute) {
			pipelineRoute = pipe.routeBatch;
			pipe.routeBatch = function () {
				return undefined; // undefined = leave the files to the classic uploader.
			};
		} else if (!on && pipelineRoute) {
			pipe.routeBatch = pipelineRoute;
			pipelineRoute = null;
		}
	}

	$add.on('click', function () {
		if (!window.wp || !wp.media) {
			return;
		}
		if (!frame) {
			frame = wp.media({
				title: i18n.title,
				button: { text: i18n.button },
				library: { type: 'image' },
				multiple: 'add'
			});

			frame.on('open', function () {
				setUploadFlag(true);
				classicUploads(true);
			});
			frame.on('close', function () {
				setUploadFlag(false);
				classicUploads(false);
			});

			frame.on('select', function () {
				var have = {};
				items().each(function () {
					have[$(this).attr('data-id')] = true;
				});

				var skipped = 0;
				var failed = false;
				var room = Math.max(0, limit - items().length);
				frame.state().get('selection').each(function (model) {
					var att = model.toJSON();
					if (have[att.id]) {
						return;
					}
					if (items().length >= limit) {
						skipped++;
						return;
					}
					$list.append(build(att));
					have[att.id] = true;
					failed = failed || !!att.metAlbumFailed;
				});

				sync();
				if (skipped) {
					say(fmt(i18n.tooMany, room));
					$msg.data('kind', 'limit');
				}
				if (failed) {
					say(i18n.keepWebp);
				}
			});
		}
		frame.open();
	});

	// Show the box only for the Gallery category ----------------------------

	function galleryOn() {
		var id = parseInt(cfg.galleryTermId, 10) || 0;
		if (!id) {
			return true;
		}
		if (window.wp && wp.data && wp.data.select) {
			var ed = wp.data.select('core/editor');
			if (ed && typeof ed.getEditedPostAttribute === 'function') {
				var cats = ed.getEditedPostAttribute('categories');
				if (Array.isArray(cats)) {
					return cats.indexOf(id) !== -1;
				}
			}
		}
		var $cb = $('#in-category-' + id);
		return $cb.length ? $cb.is(':checked') : true;
	}

	function applyVisibility() {
		$box.toggleClass('met-aa-hidden', !galleryOn());
	}

	$(document).on('change', '#categorychecklist input, #category-all input', applyVisibility);
	if (window.wp && wp.data && wp.data.subscribe) {
		var last = null;
		wp.data.subscribe(function () {
			var now = galleryOn();
			if (now !== last) {
				last = now;
				applyVisibility();
			}
		});
	}
	applyVisibility();

	// Facebook link, and the date hint --------------------------------------

	var $fb = $root.find('[data-aa-fb]');
	var $fbFields = $root.find('[data-aa-fbfields]');
	function fbSync() {
		$fbFields.toggle($fb.is(':checked'));
	}
	$fb.on('change', fbSync);
	fbSync();

	var $date = $root.find('#met_album_date');
	var $hint = $root.find('[data-aa-datehint]');
	function hintSync() {
		$hint.toggle(!$date.val());
	}
	$date.on('input change', hintSync);
	hintSync();

	sync();
})(window.jQuery);
