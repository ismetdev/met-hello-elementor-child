<?php
/**
 * "Legal document" page template: helpers, the two page fields, and the assets.
 *
 * The template file is page-templates/template-legal.php. Everything here runs
 * only for a Page that has that template assigned (or, for the meta box, on the
 * Page edit screen), so nothing changes on a site until a Page picks the
 * template. See D57.
 *
 * Page fields (post meta, plain keys so they are easy to read back):
 *  - met_legal_updated  Date the text was last updated, saved as Y-m-d.
 *  - met_legal_label    Short label for the tab bar. Falls back to the title.
 *
 * @package MetHelloElementorChild
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Template file, as WordPress stores it in _wp_page_template.
 */
define( 'MET_HELLO_CHILD_LEGAL_TEMPLATE', 'page-templates/template-legal.php' );

/**
 * Whether the queried Page uses the Legal document template.
 *
 * @return bool
 */
function met_hello_child_is_legal_page() {
	return is_page() && is_page_template( MET_HELLO_CHILD_LEGAL_TEMPLATE );
}

/**
 * Let Pages carry an excerpt. The template prints it as the subtitle.
 *
 * @return void
 */
function met_hello_child_legal_page_excerpt_support() {
	if ( ! post_type_supports( 'page', 'excerpt' ) ) {
		add_post_type_support( 'page', 'excerpt' );
	}
}
add_action( 'init', 'met_hello_child_legal_page_excerpt_support' );

/**
 * Body class, so legal.css can set the page background and the print rules.
 *
 * @param string[] $classes Body classes.
 * @return string[]
 */
function met_hello_child_legal_body_class( $classes ) {
	if ( met_hello_child_is_legal_page() ) {
		$classes[] = 'met-legal-page';
	}

	return $classes;
}
add_filter( 'body_class', 'met_hello_child_legal_body_class' );

/**
 * Load the template CSS and JS on Legal document Pages only.
 *
 * The hero is the standard Page Hero markup, so theme.css is needed too. It is
 * normally gated to styled views, so it is enqueued here with the same arguments
 * as in inc/assets.php (a handle that is already queued is not queued twice).
 *
 * @return void
 */
function met_hello_child_legal_enqueue() {
	if ( ! met_hello_child_is_legal_page() ) {
		return;
	}

	wp_enqueue_style(
		'met-hello-child',
		MET_HELLO_CHILD_URI . 'assets/css/theme.css',
		array( 'hello-elementor', 'hello-elementor-theme-style', 'met-hello-child-tokens' ),
		MET_HELLO_CHILD_VERSION
	);

	wp_enqueue_style(
		'met-hello-child-legal',
		MET_HELLO_CHILD_URI . 'assets/css/legal.css',
		array( 'hello-elementor', 'hello-elementor-theme-style', 'met-hello-child-tokens', 'met-hello-child' ),
		MET_HELLO_CHILD_VERSION
	);

	wp_enqueue_script(
		'met-hello-child-legal',
		MET_HELLO_CHILD_URI . 'assets/js/legal.js',
		array(),
		MET_HELLO_CHILD_VERSION,
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);
}
add_action( 'wp_enqueue_scripts', 'met_hello_child_legal_enqueue', 25 );

/**
 * The published Pages that use the template, in menu order. These are the tabs.
 *
 * Nothing is hard-coded: a new Page with the template shows up by itself.
 *
 * @return array[] Each item has id, label, url.
 */
function met_hello_child_legal_documents() {
	static $docs = null;

	if ( null !== $docs ) {
		return $docs;
	}

	$ids = get_posts(
		array(
			'post_type'      => 'page',
			'post_status'    => 'publish',
			'posts_per_page' => 30,
			'no_found_rows'  => true,
			'fields'         => 'ids',
			'meta_key'       => '_wp_page_template', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a handful of Pages, one query.
			'meta_value'     => MET_HELLO_CHILD_LEGAL_TEMPLATE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			'orderby'        => array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
			),
		)
	);

	$docs = array();
	foreach ( $ids as $id ) {
		$label = trim( (string) get_post_meta( $id, 'met_legal_label', true ) );
		if ( '' === $label ) {
			$label = get_the_title( $id );
		}
		$docs[] = array(
			'id'    => (int) $id,
			'label' => $label,
			'url'   => get_permalink( $id ),
		);
	}

	return $docs;
}

/**
 * The "Last updated" date as text, or an empty string when none is set.
 *
 * @param int $post_id Page ID.
 * @return string
 */
function met_hello_child_legal_updated_text( $post_id ) {
	$value = (string) get_post_meta( $post_id, 'met_legal_updated', true );
	if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
		return '';
	}

	// Noon UTC and the UTC zone, so the day never shifts with the site timezone.
	return wp_date( 'j F Y', strtotime( $value . ' 12:00:00 UTC' ), new DateTimeZone( 'UTC' ) );
}

/**
 * Turn the Page content into what the template prints.
 *
 * Does four things to the filtered content:
 *  1. Gives every H2 a stable, unique id and lists it for "On this page".
 *  2. Counts the words for the reading time.
 *  3. Wraps the text before the first H2 in an intro box, and each top level H2
 *     with what follows it in a section, so a section can animate and carry its
 *     hairline. An H2 nested inside another block is listed but not wrapped. If
 *     the markup does not balance, nothing is wrapped and the CSS styles the
 *     bare H2 instead.
 *
 * @param string $html Content after the_content filters.
 * @return array {
 *     @type string $html    Content to print.
 *     @type array  $toc     Items with id and text.
 *     @type int    $minutes Reading time in minutes, at least 1.
 * }
 */
function met_hello_child_legal_prepare_content( $html ) {
	$toc   = array();
	$used  = array();
	$count = 0;
	$orig  = $html;

	$html = preg_replace_callback(
		'~<h2(\s[^>]*)?>(.*?)</h2>~is',
		static function ( $m ) use ( &$toc, &$used, &$count, $orig ) {
			++$count;
			$attrs = isset( $m[1] ) ? $m[1] : '';
			$text  = trim( html_entity_decode( wp_strip_all_tags( $m[2] ), ENT_QUOTES, 'UTF-8' ) );

			if ( '' === $text ) {
				return $m[0];
			}

			if ( preg_match( '~\sid\s*=\s*(["\'])(.*?)\1~i', $attrs, $found ) && '' !== $found[2] ) {
				$id          = $found[2];
				$used[ $id ] = true;
				$toc[]       = array(
					'id'   => $id,
					'text' => $text,
				);
				return $m[0];
			}

			$base = sanitize_title( $text );
			if ( '' === $base || false !== strpos( $base, '%' ) ) {
				$base = 'section-' . $count;
			}
			$id = $base;
			$n  = 2;
			while ( isset( $used[ $id ] ) || false !== strpos( $orig, 'id="' . $id . '"' ) ) {
				$id = $base . '-' . $n;
				++$n;
			}
			$used[ $id ] = true;
			$toc[]       = array(
				'id'   => $id,
				'text' => $text,
			);

			return '<h2' . $attrs . ' id="' . esc_attr( $id ) . '">' . $m[2] . '</h2>';
		},
		$html
	);

	if ( ! is_string( $html ) ) {
		$html = $orig;
		$toc  = array();
	}

	$words   = preg_match_all( '/\S+/u', wp_strip_all_tags( $html ) );
	$minutes = max( 1, (int) ceil( (int) $words / 225 ) );

	return array(
		'html'    => met_hello_child_legal_wrap_sections( $html ),
		'toc'     => $toc,
		'minutes' => $minutes,
	);
}

/**
 * Wrap the intro and each top level H2 section. Returns the input unchanged when
 * the tags do not balance.
 *
 * @param string $html Content with ids already added.
 * @return string
 */
function met_hello_child_legal_wrap_sections( $html ) {
	if ( false === stripos( $html, '<h2' ) ) {
		return $html;
	}

	$void   = array( 'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr' );
	$parts  = preg_split( '~(<[^>]+>)~', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
	$depth  = 0;
	$out    = '';
	$in_sec = false;
	$intro  = '';

	if ( ! is_array( $parts ) ) {
		return $html;
	}

	foreach ( $parts as $part ) {
		if ( '' === $part ) {
			continue;
		}

		if ( '<' !== $part[0] || ! preg_match( '~^<(/?)([a-z][a-z0-9]*)~i', $part, $tag ) ) {
			// Text, a comment or a doctype: no depth change.
			if ( $in_sec ) {
				$out .= $part;
			} else {
				$intro .= $part;
			}
			continue;
		}

		$name    = strtolower( $tag[2] );
		$closing = '/' === $tag[1];

		if ( $closing ) {
			--$depth;
			if ( $depth < 0 ) {
				return $html;
			}
		} elseif ( 'h2' === $name && 0 === $depth ) {
			if ( $in_sec ) {
				$out .= '</section>';
			}
			$out   .= '<section class="met-legal__sec">';
			$in_sec = true;
		}

		if ( $in_sec ) {
			$out .= $part;
		} else {
			$intro .= $part;
		}

		if ( ! $closing && ! in_array( $name, $void, true ) && '/>' !== substr( $part, -2 ) ) {
			++$depth;
		}
	}

	if ( 0 !== $depth ) {
		return $html;
	}

	if ( $in_sec ) {
		$out .= '</section>';
	}

	if ( '' !== trim( $intro ) ) {
		$out = '<div class="met-legal__intro">' . $intro . '</div>' . $out;
	}

	return $out;
}

/**
 * Add the "Legal document" meta box to the Page edit screen.
 *
 * @return void
 */
function met_hello_child_legal_add_meta_box() {
	add_meta_box(
		'met_hello_child_legal',
		__( 'Legal document', 'met-hello-child' ),
		'met_hello_child_legal_render_meta_box',
		'page',
		'side',
		'default'
	);
}
add_action( 'add_meta_boxes', 'met_hello_child_legal_add_meta_box' );

/**
 * Render the two fields.
 *
 * @param WP_Post $post Page being edited.
 * @return void
 */
function met_hello_child_legal_render_meta_box( $post ) {
	wp_nonce_field( 'met_hello_child_legal_save', 'met_hello_child_legal_nonce' );

	$updated = (string) get_post_meta( $post->ID, 'met_legal_updated', true );
	$label   = (string) get_post_meta( $post->ID, 'met_legal_label', true );
	?>
	<p class="description">
		<?php esc_html_e( 'Used only when the Template is set to "Legal document".', 'met-hello-child' ); ?>
	</p>
	<p>
		<label for="met_legal_updated"><strong><?php esc_html_e( 'Last updated', 'met-hello-child' ); ?></strong></label><br>
		<input type="date" class="widefat" id="met_legal_updated" name="met_legal_updated" value="<?php echo esc_attr( $updated ); ?>">
		<span class="description"><?php esc_html_e( 'Shown under the title. Leave empty to hide the date.', 'met-hello-child' ); ?></span>
	</p>
	<p>
		<label for="met_legal_label"><strong><?php esc_html_e( 'Tab label', 'met-hello-child' ); ?></strong></label><br>
		<input type="text" class="widefat" id="met_legal_label" name="met_legal_label" value="<?php echo esc_attr( $label ); ?>" maxlength="40">
		<span class="description"><?php esc_html_e( 'Short name for the tab bar, such as "Privacy". Empty uses the page title.', 'met-hello-child' ); ?></span>
	</p>
	<p class="description">
		<?php esc_html_e( 'The subtitle is the Excerpt. Page order sets the tab order.', 'met-hello-child' ); ?>
	</p>
	<?php
}

/**
 * Save the two fields.
 *
 * @param int $post_id Page ID being saved.
 * @return void
 */
function met_hello_child_legal_save_meta( $post_id ) {
	if ( ! isset( $_POST['met_hello_child_legal_nonce'] ) ) {
		return;
	}

	$nonce = sanitize_text_field( wp_unslash( $_POST['met_hello_child_legal_nonce'] ) );
	if ( ! wp_verify_nonce( $nonce, 'met_hello_child_legal_save' ) ) {
		return;
	}

	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}

	if ( ! current_user_can( 'edit_page', $post_id ) ) {
		return;
	}

	$updated = isset( $_POST['met_legal_updated'] ) ? sanitize_text_field( wp_unslash( $_POST['met_legal_updated'] ) ) : '';
	if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $updated, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
		$updated = '';
	}

	$label = isset( $_POST['met_legal_label'] ) ? sanitize_text_field( wp_unslash( $_POST['met_legal_label'] ) ) : '';

	if ( '' === $updated ) {
		delete_post_meta( $post_id, 'met_legal_updated' );
	} else {
		update_post_meta( $post_id, 'met_legal_updated', $updated );
	}

	if ( '' === $label ) {
		delete_post_meta( $post_id, 'met_legal_label' );
	} else {
		update_post_meta( $post_id, 'met_legal_label', $label );
	}
}
add_action( 'save_post_page', 'met_hello_child_legal_save_meta' );
