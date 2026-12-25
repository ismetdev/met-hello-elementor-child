<?php
/**
 * Media pages: the stories, notices and releases layouts of [met_posts], the
 * "Media details" post fields, and the Programme taxonomy. See D58.
 *
 * Layouts (News and CSR, Announcements, Press Releases):
 *   [met_posts category="news" layout="stories" filter="year" search="yes" more="yes"]
 *   [met_posts category="csr" layout="stories" filter="programme" more="yes"]
 *   [met_posts category="announcements" layout="notices" more="yes"]
 *   [met_posts category="press-releases" layout="releases" contact_email="a@b.my" more="yes"]
 *
 * Post fields (post meta, keys as written):
 *  - met_source_name  Name of the media outlet, for example Bernama.
 *  - met_source_url   Link to the original report.
 *  - met_release_pdf  Attachment ID of a PDF in the Media Library.
 *
 * Filters, search and paging are plain GET links and a GET form, so they work with
 * JS off. Query variables: met_year, met_prog, met_q, met_pg.
 *
 * The markup lives in inc/media-render.php. Existing layouts are not touched.
 *
 * @package MetHelloElementorChild
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The layouts this file adds to [met_posts].
 *
 * @return string[]
 */
function met_hello_child_media_layouts() {
	return array( 'stories', 'notices', 'releases' );
}

/**
 * Posts shown per page when the shortcode gives no count.
 *
 * @param string $layout Layout name.
 * @return int
 */
function met_hello_child_media_default_count( $layout ) {
	return 'releases' === $layout ? 40 : 10;
}

// ---- Programme taxonomy ----

/**
 * Register the CSR Programme taxonomy: editable in the admin and in REST, never a
 * public page, never in a sitemap.
 *
 * @return void
 */
function met_hello_child_media_register_taxonomy() {
	register_taxonomy(
		'met_programme',
		'post',
		array(
			'labels'             => array(
				'name'          => __( 'Programmes', 'met-hello-child' ),
				'singular_name' => __( 'Programme', 'met-hello-child' ),
				'menu_name'     => __( 'Programmes', 'met-hello-child' ),
				'add_new_item'  => __( 'Add new programme', 'met-hello-child' ),
				'search_items'  => __( 'Search programmes', 'met-hello-child' ),
				'not_found'     => __( 'No programmes found.', 'met-hello-child' ),
			),
			'hierarchical'       => false,
			'public'             => false,
			'publicly_queryable' => false,
			'show_ui'            => true,
			'show_in_menu'       => true,
			'show_in_nav_menus'  => false,
			'show_in_rest'       => true,
			'show_admin_column'  => true,
			'show_tagcloud'      => false,
			'query_var'          => false,
			'rewrite'            => false,
			'description'        => __( 'CSR programme, such as Ramadan or Zakat. Shown on CSR cards.', 'met-hello-child' ),
		)
	);
}
add_action( 'init', 'met_hello_child_media_register_taxonomy' );

// ---- Post fields ----

/**
 * Sanitise the attachment ID of a release PDF. Anything that is not a PDF in the
 * Media Library becomes 0.
 *
 * @param mixed $value Raw value.
 * @return int
 */
function met_hello_child_media_sanitize_pdf( $value ) {
	$id = absint( $value );
	if ( $id < 1 || 'attachment' !== get_post_type( $id ) || 'application/pdf' !== get_post_mime_type( $id ) ) {
		return 0;
	}

	return $id;
}

/**
 * Sanitise the original report link: http or https only.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function met_hello_child_media_sanitize_url( $value ) {
	return esc_url_raw( trim( (string) $value ), array( 'http', 'https' ) );
}

/**
 * Register the three fields, so they also work over REST for bulk entry.
 *
 * @return void
 */
function met_hello_child_media_register_meta() {
	$auth = static function ( $allowed, $meta_key, $post_id ) {
		return current_user_can( 'edit_post', $post_id );
	};

	register_post_meta(
		'post',
		'met_source_name',
		array(
			'type'              => 'string',
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => 'sanitize_text_field',
			'auth_callback'     => $auth,
		)
	);
	register_post_meta(
		'post',
		'met_source_url',
		array(
			'type'              => 'string',
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => 'met_hello_child_media_sanitize_url',
			'auth_callback'     => $auth,
		)
	);
	register_post_meta(
		'post',
		'met_release_pdf',
		array(
			'type'              => 'integer',
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => 'met_hello_child_media_sanitize_pdf',
			'auth_callback'     => $auth,
		)
	);
}
add_action( 'init', 'met_hello_child_media_register_meta' );

/**
 * Add the "Media details" box to the Post edit screen.
 *
 * @return void
 */
function met_hello_child_media_add_meta_box() {
	add_meta_box(
		'met_hello_child_media',
		__( 'Media details', 'met-hello-child' ),
		'met_hello_child_media_render_meta_box',
		'post',
		'normal',
		'default'
	);
}
add_action( 'add_meta_boxes', 'met_hello_child_media_add_meta_box' );

/**
 * Render the box.
 *
 * @param WP_Post $post Post being edited.
 * @return void
 */
function met_hello_child_media_render_meta_box( $post ) {
	wp_nonce_field( 'met_hello_child_media_save', 'met_hello_child_media_nonce' );

	$name   = (string) get_post_meta( $post->ID, 'met_source_name', true );
	$url    = (string) get_post_meta( $post->ID, 'met_source_url', true );
	$pdf_id = met_hello_child_media_sanitize_pdf( get_post_meta( $post->ID, 'met_release_pdf', true ) );
	$pdf    = $pdf_id ? wp_basename( (string) get_attached_file( $pdf_id ) ) : '';
	?>
	<p class="description"><?php esc_html_e( 'For News and Press Release posts. Empty fields change nothing on the post.', 'met-hello-child' ); ?></p>
	<p>
		<label for="met_source_name"><strong><?php esc_html_e( 'Media name', 'met-hello-child' ); ?></strong></label><br>
		<input type="text" class="widefat" id="met_source_name" name="met_source_name" value="<?php echo esc_attr( $name ); ?>" placeholder="<?php esc_attr_e( 'For example Bernama', 'met-hello-child' ); ?>">
	</p>
	<p>
		<label for="met_source_url"><strong><?php esc_html_e( 'Link to the original report', 'met-hello-child' ); ?></strong></label><br>
		<input type="url" class="widefat" id="met_source_url" name="met_source_url" value="<?php echo esc_attr( $url ); ?>" placeholder="https://">
	</p>
	<p>
		<strong><?php esc_html_e( 'Release PDF', 'met-hello-child' ); ?></strong><br>
		<input type="hidden" id="met_release_pdf" name="met_release_pdf" value="<?php echo esc_attr( (string) $pdf_id ); ?>">
		<span id="met_release_pdf_name"><?php echo '' === $pdf ? esc_html__( 'No PDF chosen.', 'met-hello-child' ) : esc_html( $pdf ); ?></span>
		<button type="button" class="button" id="met_release_pdf_pick" data-title="<?php esc_attr_e( 'Choose a PDF', 'met-hello-child' ); ?>" data-button="<?php esc_attr_e( 'Use this PDF', 'met-hello-child' ); ?>" data-none="<?php esc_attr_e( 'No PDF chosen.', 'met-hello-child' ); ?>"><?php esc_html_e( 'Choose PDF', 'met-hello-child' ); ?></button>
		<button type="button" class="button-link" id="met_release_pdf_clear"<?php echo $pdf_id ? '' : ' hidden'; ?>><?php esc_html_e( 'Remove', 'met-hello-child' ); ?></button>
	</p>
	<?php
}

/**
 * Save the box.
 *
 * @param int $post_id Post ID being saved.
 * @return void
 */
function met_hello_child_media_save_meta( $post_id ) {
	if ( ! isset( $_POST['met_hello_child_media_nonce'] ) ) {
		return;
	}

	$nonce = sanitize_text_field( wp_unslash( $_POST['met_hello_child_media_nonce'] ) );
	if ( ! wp_verify_nonce( $nonce, 'met_hello_child_media_save' ) ) {
		return;
	}

	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$values = array(
		'met_source_name' => isset( $_POST['met_source_name'] ) ? sanitize_text_field( wp_unslash( $_POST['met_source_name'] ) ) : '',
		'met_source_url'  => isset( $_POST['met_source_url'] ) ? met_hello_child_media_sanitize_url( sanitize_text_field( wp_unslash( $_POST['met_source_url'] ) ) ) : '',
		'met_release_pdf' => isset( $_POST['met_release_pdf'] ) ? met_hello_child_media_sanitize_pdf( absint( wp_unslash( $_POST['met_release_pdf'] ) ) ) : 0,
	);

	foreach ( $values as $key => $value ) {
		if ( '' === $value || 0 === $value ) {
			delete_post_meta( $post_id, $key );
		} else {
			update_post_meta( $post_id, $key, $value );
		}
	}
}
add_action( 'save_post_post', 'met_hello_child_media_save_meta' );

/**
 * Load the media picker script on the Post edit screen.
 *
 * @param string $hook Admin page hook.
 * @return void
 */
function met_hello_child_media_admin_assets( $hook ) {
	if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
		return;
	}

	$screen = get_current_screen();
	if ( ! $screen || 'post' !== $screen->post_type ) {
		return;
	}

	wp_enqueue_media();
	wp_enqueue_script(
		'met-hello-child-media-admin',
		MET_HELLO_CHILD_URI . 'assets/js/media-admin.js',
		array( 'jquery', 'media-editor' ),
		MET_HELLO_CHILD_VERSION,
		true
	);
}
add_action( 'admin_enqueue_scripts', 'met_hello_child_media_admin_assets' );

/**
 * The source and PDF details of a post, ready to print. Empty when none are set.
 *
 * @param int $post_id Post ID.
 * @return array{name:string,url:string,pdf_url:string}
 */
function met_hello_child_media_details( $post_id ) {
	$url     = met_hello_child_media_sanitize_url( get_post_meta( $post_id, 'met_source_url', true ) );
	$name    = trim( (string) get_post_meta( $post_id, 'met_source_name', true ) );
	$pdf_id  = met_hello_child_media_sanitize_pdf( get_post_meta( $post_id, 'met_release_pdf', true ) );
	$pdf_url = $pdf_id ? (string) wp_get_attachment_url( $pdf_id ) : '';

	return array(
		'name'    => $name,
		'url'     => $url,
		'pdf_url' => $pdf_url,
	);
}

/**
 * True when the post is a press release that has a valid PDF. Only then the PDF
 * button moves to the hero (1.18.1). The category slug goes through the site
 * mapping, so a site with its own slug for press releases works too.
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function met_hello_child_media_pdf_in_hero( $post_id ) {
	if ( 'post' !== get_post_type( $post_id ) ) {
		return false;
	}

	$slug = function_exists( 'met_hello_child_map_category_slug' ) ? met_hello_child_map_category_slug( 'press-releases' ) : 'press-releases';
	if ( ! has_category( $slug, $post_id ) ) {
		return false;
	}

	$d = met_hello_child_media_details( $post_id );

	return '' !== $d['pdf_url'];
}

/**
 * The "Download PDF" button for the hero of a press release, with the file size.
 * Returns '' unless the post is a press release with a valid PDF.
 *
 * @param int $post_id Post ID.
 * @return string Escaped HTML.
 */
function met_hello_child_media_hero_pdf( $post_id ) {
	if ( ! met_hello_child_media_pdf_in_hero( $post_id ) ) {
		return '';
	}

	$d      = met_hello_child_media_details( $post_id );
	$pdf_id = met_hello_child_media_sanitize_pdf( get_post_meta( $post_id, 'met_release_pdf', true ) );
	$file   = $pdf_id ? get_attached_file( $pdf_id ) : '';
	$bytes  = ( $file && is_readable( $file ) ) ? (int) filesize( $file ) : 0;
	$size   = $bytes > 0 ? size_format( $bytes, $bytes < MB_IN_BYTES ? 0 : 1 ) : '';
	$title  = wp_strip_all_tags( get_the_title( $post_id ) );
	/* translators: %s: title of the press release. */
	$aria = sprintf( __( 'Download PDF: %s (opens in a new tab)', 'met-hello-child' ), $title );
	/* translators: %s: file size, for example 236 KB. */
	$size_tx = '' !== $size ? sprintf( __( 'PDF, %s', 'met-hello-child' ), $size ) : __( 'PDF', 'met-hello-child' );

	ob_start();
	?>
	<div class="post-hero__download">
		<a class="post-hero__pdf" href="<?php echo esc_url( $d['pdf_url'] ); ?>" target="_blank" rel="noopener" aria-label="<?php echo esc_attr( $aria ); ?>">
			<svg viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><path d="M12 4v11m0 0l-4-4m4 4l4-4M5 20h14" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
			<?php esc_html_e( 'Download PDF', 'met-hello-child' ); ?>
		</a>
		<span class="post-hero__pdf-size"><?php echo esc_html( $size_tx ); ?></span>
	</div>
	<?php
	return (string) ob_get_clean();
}

/**
 * The block at the end of a single post: the source line with a link to the
 * original report, and the PDF button. Returns '' when both are empty.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function met_hello_child_media_single_extras( $post_id ) {
	$d = met_hello_child_media_details( $post_id );

	// A press release with a PDF shows the button in the hero instead (1.18.1).
	if ( met_hello_child_media_pdf_in_hero( $post_id ) ) {
		$d['pdf_url'] = '';
	}

	if ( '' === $d['url'] && '' === $d['pdf_url'] ) {
		return '';
	}

	$name = $d['name'];
	if ( '' === $name && '' !== $d['url'] ) {
		$host = wp_parse_url( $d['url'], PHP_URL_HOST );
		$name = $host ? preg_replace( '/^www\./', '', $host ) : '';
	}

	ob_start();
	?>
	<div class="post-source">
		<?php if ( '' !== $d['url'] ) : ?>
			<p class="post-source__line">
				<?php
				/* translators: %s: name of the media outlet. */
				printf( esc_html__( 'Source: %s', 'met-hello-child' ), '<strong>' . esc_html( $name ) . '</strong>' );
				?>
			</p>
			<a class="post-source__btn post-source__btn--line" href="<?php echo esc_url( $d['url'] ); ?>" target="_blank" rel="noopener">
				<?php esc_html_e( 'Read the original report', 'met-hello-child' ); ?>
				<svg viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><path d="M7 17L17 7M17 7H9M17 7v8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
				<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'met-hello-child' ); ?></span>
			</a>
		<?php endif; ?>
		<?php if ( '' !== $d['pdf_url'] ) : ?>
			<a class="post-source__btn" href="<?php echo esc_url( $d['pdf_url'] ); ?>" target="_blank" rel="noopener">
				<?php esc_html_e( 'Download PDF', 'met-hello-child' ); ?>
				<svg viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><path d="M12 4v11m0 0l-4-4m4 4l4-4M5 20h14" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
				<span class="screen-reader-text"><?php esc_html_e( '(PDF, opens in a new tab)', 'met-hello-child' ); ?></span>
			</a>
		<?php endif; ?>
	</div>
	<?php
	return (string) ob_get_clean();
}

// ---- Request, options and query ----

/**
 * The filter values in the URL, cleaned but not yet checked against what exists.
 *
 * @return array{year:string,prog:string,q:string,pg:int}
 */
function met_hello_child_media_request() {
	// Plain GET links and a GET form: there is no nonce to check, and every value is cleaned here and whitelisted by the caller.
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$year = isset( $_GET['met_year'] ) ? sanitize_text_field( wp_unslash( $_GET['met_year'] ) ) : '';
	$prog = isset( $_GET['met_prog'] ) ? sanitize_title( wp_unslash( $_GET['met_prog'] ) ) : '';
	$q    = isset( $_GET['met_q'] ) ? sanitize_text_field( wp_unslash( $_GET['met_q'] ) ) : '';
	$pg   = isset( $_GET['met_pg'] ) ? absint( wp_unslash( $_GET['met_pg'] ) ) : 1;
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	if ( 'earlier' !== $year && ! preg_match( '/^\d{4}$/', $year ) ) {
		$year = '';
	}

	return array(
		'year' => $year,
		'prog' => $prog,
		'q'    => mb_substr( $q, 0, 80 ),
		'pg'   => min( 999, max( 1, $pg ) ),
	);
}

/**
 * Years that have posts in the given categories, newest first.
 *
 * @param int[] $cat_ids Category term IDs, or none for every post.
 * @return int[]
 */
function met_hello_child_media_years( array $cat_ids ) {
	global $wpdb;

	$cat_ids = array_map( 'intval', $cat_ids );
	$key     = 'years_' . md5( implode( ',', $cat_ids ) );
	$cached  = wp_cache_get( $key, 'met_media' );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	if ( $cat_ids ) {
		$in = implode( ',', $cat_ids ); // Integers only, cast above.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- one small read; the IDs are integers.
		$rows = $wpdb->get_col( "SELECT DISTINCT YEAR(p.post_date) FROM {$wpdb->posts} p INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE p.post_type = 'post' AND p.post_status = 'publish' AND tt.taxonomy = 'category' AND tt.term_id IN ({$in}) ORDER BY 1 DESC" );
	} else {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- one small read.
		$rows = $wpdb->get_col( "SELECT DISTINCT YEAR(post_date) FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status = 'publish' ORDER BY 1 DESC" );
	}

	$years = array_values( array_filter( array_map( 'intval', (array) $rows ) ) );
	wp_cache_set( $key, $years, 'met_media', 60 );

	return $years;
}

/**
 * The year pills: the latest three years with posts, plus "Earlier" when older
 * posts exist.
 *
 * @param int[] $years Years with posts, newest first.
 * @return array{years:int[],earlier:bool}
 */
function met_hello_child_media_year_options( array $years ) {
	return array(
		'years'   => array_slice( $years, 0, 3 ),
		'earlier' => count( $years ) > 3,
	);
}

/**
 * Programme terms that have at least one post in the listed categories.
 *
 * @param int[] $cat_ids Category term IDs, or none for every post.
 * @return WP_Term[] Keyed by slug.
 */
function met_hello_child_media_programmes( array $cat_ids ) {
	$args = array(
		'post_type'              => 'post',
		'post_status'            => 'publish',
		'ignore_sticky_posts'    => true,
		'posts_per_page'         => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- ids only, one read.
		'fields'                 => 'ids',
		'no_found_rows'          => true,
		'update_post_meta_cache' => false,
		'update_post_term_cache' => false,
		'tax_query'              => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- the posts that have any programme.
			array(
				'taxonomy' => 'met_programme',
				'operator' => 'EXISTS',
			),
		),
	);
	if ( $cat_ids ) {
		$args['category__in'] = $cat_ids;
	}

	$ids = get_posts( $args );
	if ( ! $ids ) {
		return array();
	}

	$terms = wp_get_object_terms( $ids, 'met_programme', array( 'orderby' => 'name' ) );
	$out   = array();
	if ( is_array( $terms ) ) {
		foreach ( $terms as $term ) {
			$out[ $term->slug ] = $term;
		}
	}
	ksort( $out );

	return $out;
}

/**
 * Let a media listing query also match the media name (met_source_name).
 *
 * Only runs for a query that carries met_media_src, so no other search changes.
 *
 * @param string   $search Search SQL.
 * @param WP_Query $query  The query.
 * @return string
 */
function met_hello_child_media_search_source( $search, $query ) {
	global $wpdb;

	$term = (string) $query->get( 'met_media_src' );
	if ( '' === $term || '' === $search ) {
		return $search;
	}

	$like = '%' . $wpdb->esc_like( $term ) . '%';

	return $wpdb->prepare(
		" AND ( (1=1 {$search}) OR ( {$wpdb->posts}.post_password = '' AND EXISTS ( SELECT 1 FROM {$wpdb->postmeta} pm WHERE pm.post_id = {$wpdb->posts}.ID AND pm.meta_key = 'met_source_name' AND pm.meta_value LIKE %s ) ) )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $search is core's own prepared search SQL; the term goes through prepare().
		$like
	);
}
add_filter( 'posts_search', 'met_hello_child_media_search_source', 10, 2 );

// ---- Page detection, assets, robots and canonical ----

/**
 * Whether the queried Page uses one of the media layouts.
 *
 * Reads the page text and the Elementor data, as the gallery check does.
 *
 * @return bool
 */
function met_hello_child_page_has_media_layout() {
	static $result = array();

	if ( ! is_singular() ) {
		return false;
	}

	$post_id = get_queried_object_id();
	if ( isset( $result[ $post_id ] ) ) {
		return $result[ $post_id ];
	}

	$pattern = '/\[met_posts[^\]]*layout=\\\\*["\']?(?:' . implode( '|', met_hello_child_media_layouts() ) . ')\b/';
	$found   = (bool) preg_match( $pattern, (string) get_post_field( 'post_content', $post_id ) );
	if ( ! $found ) {
		$data  = get_post_meta( $post_id, '_elementor_data', true );
		$found = is_string( $data ) && (bool) preg_match( $pattern, $data );
	}

	$result[ $post_id ] = $found;

	return $found;
}

/**
 * Load media.css where a media layout is used, and nowhere else.
 *
 * @return void
 */
function met_hello_child_media_enqueue() {
	if ( ! met_hello_child_page_has_media_layout() ) {
		return;
	}

	wp_enqueue_style(
		'met-hello-child-media',
		MET_HELLO_CHILD_URI . 'assets/css/media.css',
		array( 'hello-elementor', 'hello-elementor-theme-style', 'met-hello-child-tokens' ),
		MET_HELLO_CHILD_VERSION
	);
}
add_action( 'wp_enqueue_scripts', 'met_hello_child_media_enqueue', 30 );

/**
 * Whether this request is a filtered or searched view of a media page.
 *
 * Any of the filter variables in the URL counts, valid or not.
 *
 * @return bool
 */
function met_hello_child_media_is_filtered_view() {
	if ( ! met_hello_child_page_has_media_layout() ) {
		return false;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only tests that a variable is present.
	return isset( $_GET['met_year'] ) || isset( $_GET['met_prog'] ) || isset( $_GET['met_q'] );
}

/**
 * Filtered and search views are not indexed. Links on them are still followed.
 *
 * @param array<string,mixed> $robots Core robots directives.
 * @return array<string,mixed>
 */
function met_hello_child_media_wp_robots( $robots ) {
	if ( met_hello_child_media_is_filtered_view() ) {
		$robots['noindex'] = true;
		$robots['follow']  = true;
		unset( $robots['index'] );
	}

	return $robots;
}
add_filter( 'wp_robots', 'met_hello_child_media_wp_robots', 20 );

/**
 * Same rule for Yoast SEO, which prints its own robots tag.
 *
 * @param string $robots Robots string.
 * @return string
 */
function met_hello_child_media_wpseo_robots( $robots ) {
	return met_hello_child_media_is_filtered_view() ? 'noindex, follow' : $robots;
}
add_filter( 'wpseo_robots', 'met_hello_child_media_wpseo_robots', 20 );

/**
 * The canonical URL of a media page: the clean page. Page 2 and later of an
 * unfiltered list keep their own page number, so they do not point at page 1.
 *
 * @param string $canonical Current canonical.
 * @return string
 */
function met_hello_child_media_canonical( $canonical ) {
	if ( ! met_hello_child_page_has_media_layout() ) {
		return $canonical;
	}

	$clean = get_permalink( get_queried_object_id() );
	if ( ! $clean ) {
		return $canonical;
	}

	$req = met_hello_child_media_request();
	if ( ! met_hello_child_media_is_filtered_view() && $req['pg'] > 1 ) {
		return add_query_arg( 'met_pg', $req['pg'], $clean );
	}

	return $clean;
}
add_filter( 'wpseo_canonical', 'met_hello_child_media_canonical', 20 );
add_filter( 'get_canonical_url', 'met_hello_child_media_canonical', 20 );

/**
 * Yoast prints no canonical link on a noindex page. A filtered or search view
 * is noindex, so print the canonical here when Yoast is active. Without Yoast,
 * core prints it through get_canonical_url above.
 *
 * @return void
 */
function met_hello_child_media_print_canonical() {
	if ( ! defined( 'WPSEO_VERSION' ) || ! met_hello_child_page_has_media_layout() || ! met_hello_child_media_is_filtered_view() ) {
		return;
	}

	$clean = get_permalink( get_queried_object_id() );
	if ( $clean ) {
		echo '<link rel="canonical" href="' . esc_url( $clean ) . '" />' . "\n";
	}
}
add_action( 'wp_head', 'met_hello_child_media_print_canonical', 5 );
