<?php
/**
 * Gallery: the "gallery" listing layout and the album page.
 *
 * - [met_posts category="gallery" layout="gallery"] prints every album, sorted by
 *   album date, with a search box, year filter and a featured album. gallery.js
 *   filters it in the browser. Nothing here depends on the visitor, so the page
 *   caches safely (LiteSpeed).
 * - A gallery post with photos already in the media library, or an old Elementor
 *   album with a Facebook link, renders through single-album.php instead of
 *   single.php. Deleting the photo meta brings the old page back.
 *
 * Album data lives in inc/albums.php. See DECISIONS D46 and D51.
 *
 * @package MetHelloElementorChild
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Slug of the gallery category.
 *
 * @return string
 */
function met_hello_child_gallery_slug() {
	return 'gallery';
}

/**
 * Every published album, newest album date first. At most $cap posts are read.
 *
 * Remembered for the request, so the listing and "More albums" share one query.
 *
 * @param int $cap Most posts to read.
 * @return array<int,array<string,mixed>>
 */
function met_hello_child_get_albums( $cap = 200 ) {
	static $cache = null;

	if ( null !== $cache ) {
		return $cache;
	}

	$cache    = array();
	$term_ids = met_hello_child_listing_slugs_to_ids( met_hello_child_gallery_slug() );
	if ( ! $term_ids ) {
		return $cache;
	}

	$query = new WP_Query(
		array(
			'post_type'           => 'post',
			'post_status'         => 'publish',
			'ignore_sticky_posts' => true,
			'category__in'        => $term_ids,
			'posts_per_page'      => max( 1, (int) $cap ),
			'orderby'             => 'date',
			'order'               => 'DESC',
			'no_found_rows'       => true,
		)
	);

	update_post_thumbnail_cache( $query );
	met_hello_child_prime_album_photos( wp_list_pluck( $query->posts, 'ID' ) );

	foreach ( $query->posts as $post ) {
		$album   = met_hello_child_get_album( $post->ID );
		$cache[] = array(
			'id'       => (int) $post->ID,
			'title'    => get_the_title( $post ),
			'url'      => get_permalink( $post ),
			'thumb_id' => (int) get_post_thumbnail_id( $post->ID ),
			'album'    => $album,
			'year'     => $album['timestamp'] ? gmdate( 'Y', $album['timestamp'] ) : '',
		);
	}

	usort(
		$cache,
		static function ( $a, $b ) {
			if ( $a['album']['timestamp'] === $b['album']['timestamp'] ) {
				return $b['id'] - $a['id'];
			}

			return $b['album']['timestamp'] - $a['album']['timestamp'];
		}
	);

	return $cache;
}

/**
 * The albums nearest in date to a post, not counting the post itself.
 *
 * @param int $post_id Current album post ID.
 * @param int $number  How many to return.
 * @return array<int,array<string,mixed>>
 */
function met_hello_child_get_nearest_albums( $post_id, $number = 3 ) {
	$albums  = met_hello_child_get_albums();
	$current = met_hello_child_get_album( $post_id );
	$others  = array();

	foreach ( $albums as $item ) {
		if ( $item['id'] !== (int) $post_id ) {
			$item['distance'] = abs( $item['album']['timestamp'] - $current['timestamp'] );
			$others[]         = $item;
		}
	}

	usort(
		$others,
		static function ( $a, $b ) {
			if ( $a['distance'] === $b['distance'] ) {
				return $b['album']['timestamp'] - $a['album']['timestamp'];
			}

			return $a['distance'] - $b['distance'];
		}
	);

	return array_slice( $others, 0, max( 1, (int) $number ) );
}

/**
 * The small label on an album card: photo count, "On Facebook", or nothing.
 *
 * @param array<string,mixed> $album Result of met_hello_child_get_album().
 * @return array{type:string,label:string}|null
 */
function met_hello_child_album_chip( $album ) {
	if ( $album['photo_count'] > 0 ) {
		return array(
			'type'  => 'photos',
			'label' => sprintf(
				/* translators: %s: number of photos. */
				_n( '%s photo', '%s photos', $album['photo_count'], 'met-hello-child' ),
				number_format_i18n( $album['photo_count'] )
			),
		);
	}

	if ( '' !== $album['url'] ) {
		return array(
			'type'  => 'link',
			'label' => __( 'On Facebook', 'met-hello-child' ),
		);
	}

	return null;
}

/**
 * Inline SVG icon for the gallery views. Trusted static markup.
 *
 * @param string $name photos, link, back, copy, share, close, prev, next, arrow.
 * @return string
 */
function met_hello_child_gallery_icon( $name ) {
	$paths = array(
		'photos' => '<rect x="8.5" y="8.5" width="11" height="11" rx="2"/><path d="M15.5 8.5V6.5a2 2 0 0 0-2-2h-7a2 2 0 0 0-2 2v7a2 2 0 0 0 2 2h2"/>',
		'link'   => '<path d="M7 17L17 7M17 7H9M17 7v8"/>',
		'back'   => '<path d="M14.5 6l-6 6 6 6"/>',
		'copy'   => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 0 1 2-2h8"/>',
		'share'  => '<path d="M12 15V4M8 8l4-4 4 4M5 13v5a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-5"/>',
		'close'  => '<path d="M6 6l12 12M18 6L6 18"/>',
		'prev'   => '<path d="M14.5 6l-6 6 6 6"/>',
		'next'   => '<path d="M9.5 6l6 6-6 6"/>',
		'search' => '<circle cx="11" cy="11" r="6.5"/><path d="M16 16l4 4"/>',
	);

	if ( ! isset( $paths[ $name ] ) ) {
		return '';
	}

	return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
}

/**
 * Print an album's image, using sizes WordPress already made, with a srcset.
 *
 * @param int                  $attachment_id Attachment ID.
 * @param string               $size          Registered size name.
 * @param array<string,string> $attr          Extra attributes.
 * @return string
 */
function met_hello_child_album_image( $attachment_id, $size, $attr = array() ) {
	if ( $attachment_id < 1 ) {
		return '';
	}

	return (string) wp_get_attachment_image( $attachment_id, $size, false, $attr );
}

/**
 * Render the gallery layout of [met_posts].
 *
 * @param array<string,string> $atts Shortcode attributes, already merged with defaults.
 * @return string
 */
function met_hello_child_render_gallery( $atts ) {
	$count  = max( 1, min( 60, (int) $atts['count'] ) );
	$empty  = sanitize_text_field( $atts['empty'] );
	$albums = met_hello_child_get_albums();

	if ( ! $albums ) {
		return met_hello_child_listing_empty( $empty );
	}

	$feature = null;
	$years   = array();
	foreach ( $albums as $item ) {
		if ( null === $feature && $item['album']['featured'] ) {
			$feature = $item;
		}
		if ( '' !== $item['year'] ) {
			$years[ $item['year'] ] = $item['year'];
		}
	}
	krsort( $years );
	$years = array_values( $years );

	$i18n = array(
		'albumOne'  => __( '1 album', 'met-hello-child' ),
		/* translators: %d: number of albums. */
		'albumMany' => __( '%d albums', 'met-hello-child' ),
		/* translators: 1: albums shown, 2: albums in total. */
		'showing'   => __( 'Showing %1$d of %2$d', 'met-hello-child' ),
	);

	ob_start();
	?>
	<div class="met-gallery" data-count="<?php echo esc_attr( (string) $count ); ?>" data-total="<?php echo esc_attr( (string) count( $albums ) ); ?>" data-i18n="<?php echo esc_attr( (string) wp_json_encode( $i18n ) ); ?>">
		<script>(function(r){r.className+=' is-js';setTimeout(function(){if(!r.hasAttribute('data-ready')){r.className=r.className.replace(' is-js','');}},3000);})(document.currentScript.parentNode);</script>

		<div class="met-gallery__toolbar" role="search">
			<div class="met-gallery__search">
				<label class="screen-reader-text" for="met-gallery-search"><?php esc_html_e( 'Search albums by title or venue', 'met-hello-child' ); ?></label>
				<?php echo met_hello_child_gallery_icon( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trusted static SVG. ?>
				<input type="search" id="met-gallery-search" class="met-gallery__input" placeholder="<?php esc_attr_e( 'Search by title or venue…', 'met-hello-child' ); ?>" autocomplete="off">
			</div>
			<?php if ( count( $years ) > 6 ) : ?>
				<div class="met-gallery__yearselect">
					<label class="screen-reader-text" for="met-gallery-year"><?php esc_html_e( 'Filter by year', 'met-hello-child' ); ?></label>
					<select id="met-gallery-year" class="met-gallery__select">
						<option value=""><?php esc_html_e( 'All years', 'met-hello-child' ); ?></option>
						<?php foreach ( $years as $year ) : ?>
							<option value="<?php echo esc_attr( $year ); ?>"><?php echo esc_html( $year ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			<?php else : ?>
				<div class="met-gallery__years" role="group" aria-label="<?php esc_attr_e( 'Filter by year', 'met-hello-child' ); ?>">
					<button type="button" class="met-gallery__year is-active" data-year="" aria-pressed="true"><span class="met-gallery__yl-full"><?php esc_html_e( 'All years', 'met-hello-child' ); ?></span><span class="met-gallery__yl-short" aria-hidden="true"><?php esc_html_e( 'All', 'met-hello-child' ); ?></span></button>
					<?php foreach ( $years as $year ) : ?>
						<button type="button" class="met-gallery__year" data-year="<?php echo esc_attr( $year ); ?>" aria-pressed="false"><?php echo esc_html( $year ); ?></button>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<p class="met-gallery__count" aria-live="polite" data-gallery-count>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: number of albums. */
						_n( '%s album', '%s albums', count( $albums ), 'met-hello-child' ),
						number_format_i18n( count( $albums ) )
					)
				);
				?>
			</p>
		</div>

		<?php if ( $feature ) : ?>
			<?php get_template_part( 'template-parts/gallery-featured', null, array( 'item' => $feature ) ); ?>
		<?php endif; ?>

		<ul class="met-gallery__grid" data-gallery-grid>
			<?php
			$visible = 0;
			foreach ( $albums as $item ) {
				$is_dup = $feature && $item['id'] === $feature['id'];
				$extra  = false;
				if ( ! $is_dup ) {
					$extra = $visible >= $count;
					++$visible;
				}
				get_template_part(
					'template-parts/gallery-card',
					null,
					array(
						'item'     => $item,
						'is_dup'   => $is_dup,
						'is_extra' => $extra,
						'variant'  => 'grid',
						'reveal'   => true,
					)
				);
			}
			?>
		</ul>

		<div class="met-gallery__empty" data-gallery-empty hidden>
			<p><?php esc_html_e( 'No albums match your search.', 'met-hello-child' ); ?></p>
			<button type="button" class="met-gallery__btn" data-gallery-reset><?php esc_html_e( 'Show all albums', 'met-hello-child' ); ?></button>
		</div>

		<div class="met-gallery__more" data-gallery-more-wrap hidden>
			<button type="button" class="met-gallery__btn" data-gallery-more><?php esc_html_e( 'Show more albums', 'met-hello-child' ); ?></button>
			<p class="met-gallery__status" data-gallery-status></p>
		</div>
	</div>
	<?php
	return (string) ob_get_clean();
}

/**
 * Whether the page being viewed prints the gallery layout of [met_posts].
 *
 * Reads post_content and the Elementor data, because an Elementor Shortcode
 * widget keeps its text in _elementor_data.
 *
 * @return bool
 */
function met_hello_child_page_has_gallery_layout() {
	static $result = array();

	if ( ! is_singular( 'page' ) ) {
		return false;
	}

	$post_id = get_queried_object_id();
	if ( isset( $result[ $post_id ] ) ) {
		return $result[ $post_id ];
	}

	$pattern = '/\[met_posts[^\]]*layout=\\\\*["\']?gallery/';
	$found   = (bool) preg_match( $pattern, (string) get_post_field( 'post_content', $post_id ) );
	if ( ! $found ) {
		$data  = get_post_meta( $post_id, '_elementor_data', true );
		$found = is_string( $data ) && (bool) preg_match( $pattern, $data );
	}

	$result[ $post_id ] = $found;

	return $found;
}

/**
 * Whether a post is shown with the album template.
 *
 * True for a gallery post when it has at least one valid photo ID, or when it is
 * an old Elementor album (template elementor_header_footer) with an external
 * album link and no photos on this site.
 *
 * Two kinds of gallery post keep the post layout (single.php) instead: an event
 * with photos that is not an old Elementor album shows its photos under the
 * article. See met_hello_child_has_event_photos() and D52.
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function met_hello_child_is_album_post( $post_id ) {
	if ( 'post' !== get_post_type( $post_id ) || ! has_term( met_hello_child_gallery_slug(), 'category', $post_id ) ) {
		return false;
	}

	$old = 'elementor_header_footer' === get_page_template_slug( $post_id );

	$album = met_hello_child_get_album( $post_id );
	if ( $album['photo_count'] > 0 ) {
		return $old || ! met_hello_child_is_event_post( $post_id );
	}

	return '' !== $album['url'] && $old;
}

/**
 * Whether a post is an event in the Gallery with photos, shown with the post
 * layout and a photo section under the article.
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function met_hello_child_has_event_photos( $post_id ) {
	return 'post' === get_post_type( $post_id )
		&& has_term( met_hello_child_gallery_slug(), 'category', $post_id )
		&& met_hello_child_is_event_post( $post_id )
		&& ! met_hello_child_is_album_post( $post_id )
		&& met_hello_child_get_album( $post_id )['photo_count'] > 0;
}

/**
 * Use single-album.php for album posts.
 *
 * Priority 1000 is after Elementor (11) and Essential Addons (999). Any post that
 * is not an album keeps the template WordPress picked.
 *
 * @param string $template Template path chosen so far.
 * @return string
 */
function met_hello_child_album_template( $template ) {
	if ( ! is_singular( 'post' ) || ! met_hello_child_is_album_post( get_queried_object_id() ) ) {
		return $template;
	}

	$file = MET_HELLO_CHILD_DIR . 'single-album.php';

	return is_readable( $file ) ? $file : $template;
}
add_filter( 'template_include', 'met_hello_child_album_template', 1000 );

/**
 * Whether the current request renders the album template.
 *
 * @return bool
 */
function met_hello_child_is_album_view() {
	return is_singular( 'post' ) && met_hello_child_is_album_post( get_queried_object_id() );
}

/**
 * Body classes: one marks the Gallery page, one marks an album page. The Gallery
 * class lets gallery.css move the hero text onto the grid's left edge for that
 * page only.
 *
 * @param string[] $classes Body classes.
 * @return string[]
 */
function met_hello_child_gallery_body_class( $classes ) {
	if ( met_hello_child_page_has_gallery_layout() ) {
		$classes[] = 'met-gallery-page';
	}
	if ( met_hello_child_is_album_view() ) {
		$classes[] = 'met-album-page';
	}

	return $classes;
}
add_filter( 'body_class', 'met_hello_child_gallery_body_class' );

/**
 * Send /gallery/page/N/ to /gallery/ once the gallery layout is on the page.
 * The layout prints every album on one page, so the old numbered pages are gone.
 */
function met_hello_child_gallery_redirect_pages() {
	if ( ! is_singular( 'page' ) || (int) get_query_var( 'paged' ) < 2 || ! met_hello_child_page_has_gallery_layout() ) {
		return;
	}

	wp_safe_redirect( get_permalink( get_queried_object_id() ), 301 );
	exit;
}
add_action( 'template_redirect', 'met_hello_child_gallery_redirect_pages', 9 );

/**
 * Load the gallery and album assets only where they are used.
 */
function met_hello_child_enqueue_gallery_assets() {
	$is_gallery = met_hello_child_page_has_gallery_layout();
	$is_album   = met_hello_child_is_album_view();
	$is_photos  = is_singular( 'post' ) && ! $is_album && met_hello_child_has_event_photos( get_queried_object_id() );

	if ( ! $is_gallery && ! $is_album && ! $is_photos ) {
		return;
	}

	$deps = array( 'hello-elementor', 'hello-elementor-theme-style', 'met-hello-child-tokens' );

	wp_enqueue_style( 'met-hello-child-gallery', MET_HELLO_CHILD_URI . 'assets/css/gallery.css', $deps, MET_HELLO_CHILD_VERSION );

	if ( $is_gallery ) {
		wp_enqueue_script(
			'met-hello-child-gallery',
			MET_HELLO_CHILD_URI . 'assets/js/gallery.js',
			array(),
			MET_HELLO_CHILD_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	if ( $is_album || $is_photos ) {
		wp_enqueue_style( 'met-hello-child-album', MET_HELLO_CHILD_URI . 'assets/css/album.css', array( 'met-hello-child-gallery' ), MET_HELLO_CHILD_VERSION );
		wp_enqueue_script(
			'met-hello-child-album',
			MET_HELLO_CHILD_URI . 'assets/js/album.js',
			array(),
			MET_HELLO_CHILD_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}
}
add_action( 'wp_enqueue_scripts', 'met_hello_child_enqueue_gallery_assets', 30 );

/**
 * Written text for an album page: Text Editor widgets only on an Elementor post,
 * the_content on any other post.
 *
 * Headings repeat the title or caption photos, and icon lists hold the date and
 * venue, so neither is read. post_content of an Elementor post holds old copied
 * markup, so it is never read there. Inline styles and spans are removed.
 *
 * @param int $post_id Post ID.
 * @return string Safe HTML, or ''.
 */
function met_hello_child_album_text( $post_id ) {
	$data = get_post_meta( $post_id, '_elementor_data', true );

	if ( is_string( $data ) && '' !== $data ) {
		$tree = json_decode( $data, true );
		$html = '';
		if ( is_array( $tree ) ) {
			foreach ( met_hello_child_collect_text_editors( $tree ) as $editor ) {
				$html .= $editor;
			}
		}
	} else {
		ob_start();
		the_content();
		$html = (string) ob_get_clean();
	}

	$allowed = array(
		'p'          => array(),
		'br'         => array(),
		'strong'     => array(),
		'b'          => array(),
		'em'         => array(),
		'i'          => array(),
		'a'          => array(
			'href'   => true,
			'target' => true,
			'rel'    => true,
		),
		'ul'         => array(),
		'ol'         => array(),
		'li'         => array(),
		'h2'         => array(),
		'h3'         => array(),
		'h4'         => array(),
		'blockquote' => array(),
	);
	$html    = wp_kses( $html, $allowed );

	return '' === trim( wp_strip_all_tags( $html ) ) ? '' : wpautop( $html );
}

/**
 * Collect the HTML of every Text Editor widget in an Elementor data tree.
 *
 * @param array<int,mixed> $elements Elementor elements.
 * @return string[]
 */
function met_hello_child_collect_text_editors( array $elements ) {
	$found = array();

	foreach ( $elements as $element ) {
		if ( ! is_array( $element ) ) {
			continue;
		}
		if ( isset( $element['widgetType'] ) && 'text-editor' === $element['widgetType'] && ! empty( $element['settings']['editor'] ) && is_string( $element['settings']['editor'] ) ) {
			$found[] = $element['settings']['editor'];
		}
		if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
			$found = array_merge( $found, met_hello_child_collect_text_editors( $element['elements'] ) );
		}
	}

	return $found;
}

/**
 * Label for the external album button. Says Facebook when the link goes there.
 *
 * @param string $url Album URL.
 * @return string
 */
function met_hello_child_album_button_label( $url ) {
	$host = (string) wp_parse_url( $url, PHP_URL_HOST );
	$host = preg_replace( '/^www\./', '', strtolower( $host ) );

	if ( 'facebook.com' === $host || '.facebook.com' === substr( $host, -13 ) || 'fb.com' === $host || 'fb.me' === $host || 'fb.watch' === $host ) {
		return __( 'View the full album on Facebook', 'met-hello-child' );
	}

	return __( 'View the full album', 'met-hello-child' );
}
