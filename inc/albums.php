<?php
/**
 * External photo album link for Posts.
 *
 * The Group uploads high-resolution event photos to Facebook, not the WordPress
 * media library, to keep hosting disk usage down. A Post in the "gallery"
 * category holds the cover image and description here, and _met_album_url points
 * at the Facebook album. single.php renders a "View the full album" button when
 * it is set, and the [met_posts layout="album"] card marks it. See DECISIONS D46.
 *
 * Since 1.13.0 an album also has a date, a venue, a featured flag and, for the old
 * albums only, the IDs of photos already in the media library (_met_album_photos).
 * met_hello_child_get_album() returns all of it, with fallbacks. New photos are
 * never imported: D46 stands.
 *
 * @package MetHelloElementorChild
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The external album URL for a post, or '' when unset.
 *
 * @param int|null $post_id Post ID, or null for the current post.
 * @return string
 */
function met_hello_child_get_album_url( $post_id = null ) {
	$post_id = $post_id ? $post_id : get_the_ID();

	return (string) get_post_meta( (int) $post_id, '_met_album_url', true );
}

/**
 * Register the "External album" meta box on the Post edit screen.
 */
function met_hello_child_add_album_meta_box() {
	add_meta_box(
		'met_hello_child_album',
		__( 'External album', 'met-hello-child' ),
		'met_hello_child_render_album_meta_box',
		'post',
		'side',
		'default'
	);
}
add_action( 'add_meta_boxes', 'met_hello_child_add_album_meta_box' );

/**
 * A date string as strict Y-m-d, or '' when it is not a real calendar date.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function met_hello_child_clean_ymd( $value ) {
	$value = trim( (string) $value );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
		return '';
	}

	$date = DateTime::createFromFormat( '!Y-m-d', $value );

	return ( $date && $date->format( 'Y-m-d' ) === $value ) ? $value : '';
}

/**
 * Format a Y-m-d string as "j M Y". Uses UTC so the day never shifts.
 *
 * @param string $ymd Valid Y-m-d date.
 * @return string
 */
function met_hello_child_album_format_date( $ymd ) {
	$timestamp = strtotime( $ymd . ' 12:00:00 UTC' );

	return $timestamp ? wp_date( 'j M Y', $timestamp, new DateTimeZone( 'UTC' ) ) : '';
}

/**
 * Split a comma separated list into unique positive integers, in order.
 *
 * @param mixed $value Raw value.
 * @return int[]
 */
function met_hello_child_parse_id_list( $value ) {
	$ids = array();

	foreach ( explode( ',', (string) $value ) as $part ) {
		$id = absint( trim( $part ) );
		if ( $id > 0 ) {
			$ids[ $id ] = $id;
		}
	}

	return array_values( $ids );
}

/**
 * Keep only the IDs that are image attachments, in the original order.
 *
 * One query for the whole list. Results are remembered for the request, so the
 * gallery listing can check every album with a single query (see
 * met_hello_child_prime_album_photos()).
 *
 * @param int[] $ids Attachment IDs.
 * @return int[]
 */
function met_hello_child_valid_image_ids( array $ids ) {
	static $known = array();

	$unknown = array_diff( $ids, array_keys( $known ) );
	if ( $unknown ) {
		$found = get_posts(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'inherit',
				'post_mime_type'         => 'image',
				'post__in'               => array_values( $unknown ),
				'posts_per_page'         => count( $unknown ),
				'fields'                 => 'ids',
				'orderby'                => 'none',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'update_post_meta_cache' => false,
				'suppress_filters'       => true,
			)
		);
		foreach ( $unknown as $id ) {
			$known[ $id ] = in_array( $id, $found, true );
		}
	}

	return array_values(
		array_filter(
			$ids,
			static function ( $id ) use ( $known ) {
				return ! empty( $known[ $id ] );
			}
		)
	);
}

/**
 * Check the photo IDs of many posts in one query, so later per-post calls cost
 * nothing.
 *
 * @param int[] $post_ids Post IDs.
 */
function met_hello_child_prime_album_photos( array $post_ids ) {
	$all = array();
	foreach ( $post_ids as $post_id ) {
		$all = array_merge( $all, met_hello_child_parse_id_list( get_post_meta( (int) $post_id, '_met_album_photos', true ) ) );
	}

	if ( $all ) {
		met_hello_child_valid_image_ids( array_values( array_unique( $all ) ) );
	}
}

/**
 * All album data for a post, with fallbacks.
 *
 * Date comes from _met_album_date, else event_date, else the post date.
 * Venue comes from _met_album_venue, else event_venue, else ''.
 *
 * @param int|null $post_id Post ID, or null for the current post.
 * @return array{url:string,date:string,date_label:string,timestamp:int,venue:string,featured:bool,photos:int[],photo_count:int}
 */
function met_hello_child_get_album( $post_id = null ) {
	$post_id = $post_id ? (int) $post_id : (int) get_the_ID();

	$date = met_hello_child_clean_ymd( get_post_meta( $post_id, '_met_album_date', true ) );
	if ( '' === $date ) {
		$date = met_hello_child_clean_ymd( get_post_meta( $post_id, 'event_date', true ) );
	}
	if ( '' === $date ) {
		$date = substr( (string) get_post_field( 'post_date', $post_id ), 0, 10 );
		$date = met_hello_child_clean_ymd( $date );
	}

	$venue = trim( (string) get_post_meta( $post_id, '_met_album_venue', true ) );
	if ( '' === $venue ) {
		$venue = trim( (string) get_post_meta( $post_id, 'event_venue', true ) );
	}

	$photos = met_hello_child_valid_image_ids( met_hello_child_parse_id_list( get_post_meta( $post_id, '_met_album_photos', true ) ) );

	return array(
		'url'         => met_hello_child_get_album_url( $post_id ),
		'date'        => $date,
		'date_label'  => '' === $date ? '' : met_hello_child_album_format_date( $date ),
		'timestamp'   => '' === $date ? 0 : (int) strtotime( $date . ' 12:00:00 UTC' ),
		'venue'       => wp_strip_all_tags( $venue ),
		'featured'    => '1' === (string) get_post_meta( $post_id, '_met_album_featured', true ),
		'photos'      => $photos,
		'photo_count' => count( $photos ),
	);
}

/**
 * Render the "External album" meta box fields.
 *
 * @param WP_Post $post Current Post being edited.
 */
function met_hello_child_render_album_meta_box( $post ) {
	wp_nonce_field( 'met_hello_child_album_save', 'met_hello_child_album_nonce' );

	$met_album_url      = get_post_meta( $post->ID, '_met_album_url', true );
	$met_album_date     = met_hello_child_clean_ymd( get_post_meta( $post->ID, '_met_album_date', true ) );
	$met_album_venue    = get_post_meta( $post->ID, '_met_album_venue', true );
	$met_album_featured = '1' === (string) get_post_meta( $post->ID, '_met_album_featured', true );
	$met_album_photos   = met_hello_child_valid_image_ids( met_hello_child_parse_id_list( get_post_meta( $post->ID, '_met_album_photos', true ) ) );
	?>
	<p>
		<label for="met_album_url"><strong><?php esc_html_e( 'Album URL', 'met-hello-child' ); ?></strong></label>
	</p>
	<p>
		<input type="url" class="widefat" id="met_album_url" name="met_album_url" value="<?php echo esc_attr( $met_album_url ); ?>" placeholder="https://facebook.com/...">
	</p>
	<p class="description">
		<?php esc_html_e( 'Paste the public link to the Facebook album (or any external gallery). When set, the album page shows a "View the full album" button and the gallery marks the card "On Facebook".', 'met-hello-child' ); ?>
	</p>

	<p>
		<label for="met_album_date"><strong><?php esc_html_e( 'Album date', 'met-hello-child' ); ?></strong></label>
	</p>
	<p>
		<input type="date" class="widefat" id="met_album_date" name="met_album_date" value="<?php echo esc_attr( $met_album_date ); ?>">
	</p>
	<p class="description">
		<?php esc_html_e( 'The day of the event. Empty uses the event date, then the post date. The gallery sorts by this date.', 'met-hello-child' ); ?>
	</p>

	<p>
		<label for="met_album_venue"><strong><?php esc_html_e( 'Venue', 'met-hello-child' ); ?></strong></label>
	</p>
	<p>
		<input type="text" class="widefat" id="met_album_venue" name="met_album_venue" value="<?php echo esc_attr( $met_album_venue ); ?>">
	</p>
	<p class="description">
		<?php esc_html_e( 'Empty uses the event venue. If both are empty, no venue shows.', 'met-hello-child' ); ?>
	</p>

	<p>
		<label for="met_album_featured">
			<input type="checkbox" id="met_album_featured" name="met_album_featured" value="1" <?php checked( $met_album_featured ); ?>>
			<strong><?php esc_html_e( 'Feature this album', 'met-hello-child' ); ?></strong>
		</label>
	</p>
	<p class="description">
		<?php esc_html_e( 'The newest featured album shows above the gallery grid.', 'met-hello-child' ); ?>
	</p>

	<p>
		<strong><?php esc_html_e( 'Photos on this site', 'met-hello-child' ); ?></strong><br>
		<?php
		echo esc_html(
			sprintf(
				/* translators: %s: number of photos. */
				_n( '%s photo', '%s photos', count( $met_album_photos ), 'met-hello-child' ),
				number_format_i18n( count( $met_album_photos ) )
			)
		);
		?>
	</p>
	<p class="description">
		<?php esc_html_e( 'Read only. Used by the old albums whose photos are already in the media library.', 'met-hello-child' ); ?>
	</p>
	<?php
}

/**
 * Save the "External album" meta box fields.
 *
 * @param int $post_id Post ID being saved.
 */
function met_hello_child_save_album_meta( $post_id ) {
	if ( ! isset( $_POST['met_hello_child_album_nonce'] ) ) {
		return;
	}

	$met_album_nonce = sanitize_text_field( wp_unslash( $_POST['met_hello_child_album_nonce'] ) );
	if ( ! wp_verify_nonce( $met_album_nonce, 'met_hello_child_album_save' ) ) {
		return;
	}

	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	// Album URL.
	$met_album_url = isset( $_POST['met_album_url'] ) ? esc_url_raw( wp_unslash( $_POST['met_album_url'] ), array( 'http', 'https' ) ) : '';
	met_hello_child_save_meta_value( $post_id, '_met_album_url', $met_album_url );

	// Album date: a strict Y-m-d, anything else is dropped.
	$met_album_date = isset( $_POST['met_album_date'] ) ? met_hello_child_clean_ymd( sanitize_text_field( wp_unslash( $_POST['met_album_date'] ) ) ) : '';
	met_hello_child_save_meta_value( $post_id, '_met_album_date', $met_album_date );

	// Venue: plain text.
	$met_album_venue = isset( $_POST['met_album_venue'] ) ? sanitize_text_field( wp_unslash( $_POST['met_album_venue'] ) ) : '';
	met_hello_child_save_meta_value( $post_id, '_met_album_venue', $met_album_venue );

	// Featured: "1" or absent.
	met_hello_child_save_meta_value( $post_id, '_met_album_featured', isset( $_POST['met_album_featured'] ) ? '1' : '' );

	// _met_album_photos is read only here. It is filled in by script, never by this form.
}
add_action( 'save_post_post', 'met_hello_child_save_album_meta' );

/**
 * Store a meta value, or delete the key when the value is empty.
 *
 * @param int    $post_id Post ID.
 * @param string $key     Meta key.
 * @param string $value   Clean value.
 */
function met_hello_child_save_meta_value( $post_id, $key, $value ) {
	if ( '' === $value ) {
		delete_post_meta( $post_id, $key );
	} else {
		update_post_meta( $post_id, $key, $value );
	}
}
