<?php
/**
 * One featured image per post, shown sharp.
 *
 * The post template prints the featured image in the hero. Many posts also repeat it in
 * the body: a featured image block, a post title block, or the same image added
 * again. While single.php renders the content, those repeats are dropped from the
 * output. Saved content is never changed. See D52.
 *
 * What is removed, and only the featured image's own repeats:
 * - core/post-featured-image and core/post-title blocks.
 * - A core/image block with the featured image's attachment ID, or with the same
 *   upload path (year, month and file, without the size suffix and "-scaled").
 * - In a classic post, an <img> that is the same attachment or upload path, and
 *   the paragraph, link or figure around it when that holds nothing else.
 *
 * A repeated image that has a caption (a [caption] in a classic post, or a figcaption in
 * an image block) is removed too, but its caption text is kept: it is collected here
 * and single.php prints it as a small caption under the hero image. No text is lost.
 *
 * What is kept: an image inside a gallery block, and any image that is a different
 * file, even if its file name is the same.
 *
 * @package MetHelloElementorChild
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * State of the repeat removal for the current render.
 *
 * @param array|null $set New state, or null to read it.
 * @return array{active:bool,id:int,key:string,gallery:array,single:array,blocks:bool,removed:array<int,string>,captions:string[]}
 */
function met_hello_child_dedupe_state( $set = null ) {
	static $state = array(
		'active'   => false,
		'id'       => 0,
		'key'      => '',
		'gallery'  => array(),
		'single'   => array(),
		'blocks'   => false,
		'removed'  => array(),
		'captions' => array(),
	);

	if ( null !== $set ) {
		$state = $set;
	}

	return $state;
}

/**
 * A comparable key for an upload file: "2026/09/dsc00302.jpg". The size suffix
 * (-300x200), "-scaled" and the case are dropped. The year and month stay, so the
 * same file name in another folder is a different file.
 *
 * @param string $path_or_url Upload URL or a path relative to the uploads folder.
 * @return string '' when it is not an upload.
 */
function met_hello_child_upload_key( $path_or_url ) {
	$path = (string) wp_parse_url( (string) $path_or_url, PHP_URL_PATH );
	$pos  = strpos( $path, '/uploads/' );
	if ( false !== $pos ) {
		$path = substr( $path, $pos + 9 );
	}
	$path = ltrim( strtolower( rawurldecode( $path ) ), '/' );
	if ( ! preg_match( '~^(.+?)(\.[a-z0-9]{2,5})$~', $path, $parts ) ) {
		return '';
	}

	$name = preg_replace( '~-scaled$~', '', $parts[1] );
	$name = preg_replace( '~-\d+x\d+$~', '', $name );

	// A bare name with no folder is not an upload path we can trust.
	return false === strpos( $name, '/' ) ? '' : $name . $parts[2];
}

/**
 * Start removing repeats of a featured image while content renders.
 *
 * @param int    $thumb_id Featured image attachment ID, or 0.
 * @param string $content  Raw post content, to find which images sit in galleries.
 */
function met_hello_child_dedupe_start( $thumb_id, $content ) {
	$key = $thumb_id ? met_hello_child_upload_key( (string) get_post_meta( $thumb_id, '_wp_attached_file', true ) ) : '';

	$state = array(
		'active'   => true,
		'id'       => (int) $thumb_id,
		'key'      => $key,
		'gallery'  => array(),
		'single'   => array(),
		'blocks'   => has_blocks( $content ),
		'removed'  => array(),
		'captions' => array(),
	);

	if ( $state['blocks'] ) {
		$walk = static function ( array $blocks, $in_gallery ) use ( &$walk, &$state ) {
			foreach ( $blocks as $block ) {
				$inside = $in_gallery || 'core/gallery' === $block['blockName'];
				if ( 'core/image' === $block['blockName'] ) {
					$state[ $inside ? 'gallery' : 'single' ][ md5( (string) $block['innerHTML'] ) ] = true;
				}
				if ( ! empty( $block['innerBlocks'] ) ) {
					$walk( $block['innerBlocks'], $inside );
				}
			}
		};
		$walk( parse_blocks( $content ), false );
	}

	met_hello_child_dedupe_state( $state );
}

/**
 * Stop removing repeats, and return what was removed.
 *
 * @return string[] Short descriptions, for tests.
 */
function met_hello_child_dedupe_stop() {
	$state  = met_hello_child_dedupe_state();
	$result = $state['removed'];

	$state['active'] = false;
	met_hello_child_dedupe_state( $state );

	return $result;
}

/**
 * Safe HTML of a caption: links and simple text styles stay, everything else goes.
 *
 * @param string $html Caption HTML.
 * @return string '' when there is no text in it.
 */
function met_hello_child_caption_html( $html ) {
	$html = wp_kses(
		trim( (string) $html ),
		array(
			'a'      => array(
				'href'   => true,
				'target' => true,
				'rel'    => true,
			),
			'em'     => array(),
			'i'      => array(),
			'strong' => array(),
			'b'      => array(),
			'br'     => array(),
		)
	);

	return '' === trim( wp_strip_all_tags( $html ) ) ? '' : trim( $html );
}

/**
 * Keep the caption of a removed image, once.
 *
 * @param string $html Caption HTML.
 */
function met_hello_child_dedupe_keep_caption( $html ) {
	$html = met_hello_child_caption_html( $html );
	if ( '' === $html ) {
		return;
	}

	$state = met_hello_child_dedupe_state();
	if ( ! in_array( $html, $state['captions'], true ) ) {
		$state['captions'][] = $html;
		met_hello_child_dedupe_state( $state );
	}
}

/**
 * The captions of the images that were removed as repeats, for the hero image.
 *
 * @return string[] Safe HTML, one entry per caption.
 */
function met_hello_child_dedupe_captions() {
	$state = met_hello_child_dedupe_state();

	return $state['captions'];
}

/**
 * Drop the blocks that repeat the featured image or the title.
 *
 * @param string $content Block HTML.
 * @param array  $block   Parsed block.
 * @return string
 */
function met_hello_child_dedupe_block( $content, $block ) {
	$state = met_hello_child_dedupe_state();
	if ( ! $state['active'] ) {
		return $content;
	}

	$name = isset( $block['blockName'] ) ? $block['blockName'] : '';

	if ( 'core/post-featured-image' === $name || 'core/post-title' === $name ) {
		$state['removed'][] = $name;
		met_hello_child_dedupe_state( $state );

		return '';
	}

	if ( 'core/image' !== $name || ( 0 === $state['id'] && '' === $state['key'] ) ) {
		return $content;
	}

	$hash = md5( (string) $block['innerHTML'] );
	// In a gallery, the image is part of that set. If the same markup is also a
	// standalone image, it is not clear which one this is, so keep it.
	if ( isset( $state['gallery'][ $hash ] ) ) {
		return $content;
	}

	$same = ! empty( $block['attrs']['id'] ) && (int) $block['attrs']['id'] === $state['id'];
	if ( ! $same && '' !== $state['key'] && preg_match( '~<img\b[^>]*\bsrc=["\']([^"\']+)["\']~i', $content, $m ) ) {
		$same = met_hello_child_upload_key( $m[1] ) === $state['key'];
	}
	if ( ! $same ) {
		return $content;
	}

	$state['removed'][] = 'core/image';
	met_hello_child_dedupe_state( $state );

	// A caption is text: keep it for the hero image.
	if ( preg_match( '~<figcaption\b[^>]*>(.*?)</figcaption>~is', $content, $cap ) ) {
		met_hello_child_dedupe_keep_caption( $cap[1] );
	}

	return '';
}
add_filter( 'render_block', 'met_hello_child_dedupe_block', 20, 2 );

/**
 * Remove repeats of the featured image from a classic post (no blocks).
 *
 * @param string $html Content HTML.
 * @return string
 */
function met_hello_child_dedupe_classic( $html ) {
	$state = met_hello_child_dedupe_state();
	if ( ! $state['active'] || ( 0 === $state['id'] && '' === $state['key'] ) || $state['blocks'] ) {
		return $html;
	}
	if ( ! preg_match_all( '~<img\b[^>]*>~i', $html, $found, PREG_OFFSET_CAPTURE ) ) {
		return $html;
	}

	$ranges = array();
	foreach ( $found[0] as $hit ) {
		list( $tag, $start ) = $hit;
		$end                 = $start + strlen( $tag );

		$same = false;
		if ( preg_match( '~\bwp-image-(\d+)\b~', $tag, $m ) && (int) $m[1] === $state['id'] ) {
			$same = true;
		} elseif ( '' !== $state['key'] && preg_match( '~\bsrc=["\']([^"\']+)["\']~i', $tag, $m ) ) {
			$same = met_hello_child_upload_key( $m[1] ) === $state['key'];
		}
		if ( ! $same ) {
			continue;
		}

		$before = substr( $html, 0, $start );
		$after  = substr( $html, $end );

		// Inside a classic gallery: part of that set.
		$gal = strrpos( $before, 'gallery-item' );
		if ( false !== $gal && ! preg_match( '~</(dl|figure|li)>~i', substr( $before, $gal ) ) ) {
			continue;
		}

		$from = $start;
		$to   = $end;

		// A link around the image to a file in uploads: take it with the image.
		if ( preg_match( '~<a\b[^>]*href=["\'][^"\']*/uploads/[^"\']*["\'][^>]*>\s*$~i', $before, $a, PREG_OFFSET_CAPTURE ) && preg_match( '~^\s*</a>~i', $after, $b ) ) {
			$from = $a[0][1];
			$to   = $end + strlen( $b[0] );
		}

		$before = substr( $html, 0, $from );
		$after  = substr( $html, $to );

		$caption = '';
		if ( preg_match( '~<figure\b[^>]*>\s*$~i', $before, $f, PREG_OFFSET_CAPTURE ) && preg_match( '~^\s*(?:<figcaption\b[^>]*>(.*?)</figcaption>\s*)?</figure>~is', $after, $g ) ) {
			// A figure with only the image, or the image and its caption.
			$from    = $f[0][1];
			$to     += strlen( $g[0] );
			$caption = isset( $g[1] ) ? $g[1] : '';
		} elseif ( preg_match( '~<div\b[^>]*class=["\'][^"\']*\bwp-caption\b[^"\']*["\'][^>]*>\s*$~i', $before, $f, PREG_OFFSET_CAPTURE ) && preg_match( '~^\s*(?:</p>\s*)?<p\b[^>]*class=["\'][^"\']*\bwp-caption-text\b[^"\']*["\'][^>]*>(.*?)</p>\s*</div>~is', $after, $g ) ) {
			// The older caption markup: a div with a paragraph. wpautop may close a paragraph
			// it never opened, so a stray </p> before the caption is taken too.
			$from    = $f[0][1];
			$to     += strlen( $g[0] );
			$caption = $g[1];
		} elseif ( preg_match( '~<figure\b[^>]*>\s*$~i', $before ) ) {
			continue; // A figure with other content: keep it.
		}

		// A paragraph that holds nothing else goes with it.
		$before = substr( $html, 0, $from );
		$after  = substr( $html, $to );
		if ( preg_match( '~<p\b[^>]*>\s*$~i', $before, $p, PREG_OFFSET_CAPTURE ) && preg_match( '~^\s*</p>~i', $after, $q ) ) {
			$from = $p[0][1];
			$to  += strlen( $q[0] );
		}

		if ( '' !== $caption ) {
			met_hello_child_dedupe_keep_caption( $caption );
			$state = met_hello_child_dedupe_state();
		}

		$ranges[] = array( $from, $to );
	}

	// Remove from the end so earlier offsets stay valid.
	rsort( $ranges );
	foreach ( $ranges as $range ) {
		$html               = substr( $html, 0, $range[0] ) . substr( $html, $range[1] );
		$state['removed'][] = 'img';
	}
	met_hello_child_dedupe_state( $state );

	return $html;
}
add_filter( 'the_content', 'met_hello_child_dedupe_classic', 9999 );

/**
 * Pixel size of an attachment, from its metadata or, when that is missing, from
 * the file.
 *
 * @param int $id Attachment ID.
 * @return array{0:int,1:int} Width and height, 0 when unknown.
 */
function met_hello_child_image_size( $id ) {
	$meta = wp_get_attachment_metadata( $id );
	if ( is_array( $meta ) && ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) {
		return array( (int) $meta['width'], (int) $meta['height'] );
	}

	$file = get_attached_file( $id );
	$info = $file && is_readable( $file ) ? wp_getimagesize( $file ) : false;

	return $info ? array( (int) $info[0], (int) $info[1] ) : array( 0, 0 );
}

/**
 * The hero image: one tag, sharp, never enlarged, never cropped.
 *
 * Sources go up to the full size, so 2x and 3x screens get a sharp file. `sizes`
 * matches the layout (see assets/css/single-event.css): a 663px column on a wide
 * screen, then the page width up to 720px. A tall image is shown whole, at most
 * 560px high, so its width is smaller and `sizes` says so. Nothing is bigger than
 * the file itself.
 *
 * @param int    $id  Attachment ID.
 * @param string $alt Alt text.
 * @return string Escaped <img> tag, or ''.
 */
function met_hello_child_hero_image( $id, $alt ) {
	$url = wp_get_attachment_image_url( $id, 'full' );
	if ( ! $url ) {
		return '';
	}

	list( $w, $h ) = met_hello_child_image_size( $id );
	$meta          = wp_get_attachment_metadata( $id );
	$srcset        = ( is_array( $meta ) && $w && $h ) ? wp_get_attachment_image_srcset( $id, 'full', $meta ) : '';

	$max_h = 560;
	$wide  = $w ? min( $w, 663 ) : 663;
	$mid   = $w ? min( $w, 720 ) : 720;
	if ( $w && $h ) {
		$at_max_h = (int) floor( $max_h * $w / $h );
		$wide     = min( $wide, $at_max_h );
		$mid      = min( $mid, $at_max_h );
	}

	$sizes = sprintf(
		'(min-width: 1001px) %1$dpx, (min-width: 601px) min(calc(100vw - 40px), %2$dpx), min(calc(100vw - 40px), %2$dpx)',
		$wide,
		$mid
	);

	$attrs = array(
		'src'           => $url,
		'class'         => 'post-hero__img',
		'alt'           => $alt,
		'decoding'      => 'async',
		'fetchpriority' => 'high',
		'data-no-lazy'  => '1',
	);
	if ( '' !== $srcset ) {
		$attrs['srcset'] = $srcset;
		$attrs['sizes']  = $sizes;
	}
	if ( $w && $h ) {
		$attrs['width']  = (string) $w;
		$attrs['height'] = (string) $h;
		$attrs['style']  = '--w:' . $w . 'px';
	}

	$html = '<img';
	foreach ( $attrs as $name => $value ) {
		$html .= ' ' . $name . '="' . esc_attr( $value ) . '"';
	}

	return $html . ' />';
}
