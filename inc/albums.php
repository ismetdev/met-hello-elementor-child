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
 * Since 1.13.0 an album also has a date, a venue, a featured flag and the IDs of
 * its photos (_met_album_photos). met_hello_child_get_album() returns all of it,
 * with fallbacks. Since 1.14.0 an album may hold up to 20 photos on this site, added
 * with the "Album photos" box, and the Facebook button is a choice. See D52.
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
 * Most photos that can be added to an album. Albums that already hold more keep
 * all of them.
 */
define( 'MET_HELLO_CHILD_ALBUM_LIMIT', 20 );

/**
 * Whether the Facebook album button is on for a post.
 *
 * _met_album_fb_show is '1' or '0'. When it was never saved, the post is an older
 * one: the button shows when it has a link, as before.
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function met_hello_child_album_button_enabled( $post_id ) {
	$flag = get_post_meta( (int) $post_id, '_met_album_fb_show', true );
	$url  = met_hello_child_get_album_url( $post_id );

	if ( '' === $url ) {
		return false;
	}

	return '' === $flag ? true : '1' === (string) $flag;
}

/**
 * The link for the Facebook album button, or '' when the button is off.
 *
 * @param int|null $post_id Post ID, or null for the current post.
 * @return string
 */
function met_hello_child_get_album_button_url( $post_id = null ) {
	$post_id = $post_id ? (int) $post_id : (int) get_the_ID();

	return met_hello_child_album_button_enabled( $post_id ) ? met_hello_child_get_album_url( $post_id ) : '';
}

/**
 * Register the "Album photos" meta box on the Post edit screen. It sits under the
 * editor. album-admin.js hides it until the Gallery category is ticked.
 */
function met_hello_child_add_album_meta_box() {
	add_meta_box(
		'met_hello_child_album',
		__( 'Album photos', 'met-hello-child' ),
		'met_hello_child_render_album_meta_box',
		'post',
		'normal',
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
		'url'         => met_hello_child_get_album_button_url( $post_id ),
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
 * Apply the 20 photo limit to a submitted list.
 *
 * Photos already in the album are always kept, in the submitted order. New photos
 * are added only while the album stays at or under the limit, so an album that
 * already holds more (the old ones hold up to 113) opens and saves whole, and only
 * adding is blocked.
 *
 * @param int[] $submitted Submitted attachment IDs, in order.
 * @param int[] $existing  IDs already saved on the post.
 * @param int   $dropped   Receives how many new photos were left out.
 * @return int[]
 */
function met_hello_child_limit_album_photos( array $submitted, array $existing, &$dropped = 0 ) {
	$dropped = 0;
	$valid   = met_hello_child_valid_image_ids( $submitted );
	$known   = array_flip( $existing );
	$kept    = 0;

	foreach ( $valid as $id ) {
		if ( isset( $known[ $id ] ) ) {
			++$kept;
		}
	}

	$room   = max( 0, MET_HELLO_CHILD_ALBUM_LIMIT - $kept );
	$result = array();
	foreach ( $valid as $id ) {
		if ( isset( $known[ $id ] ) ) {
			$result[] = $id;
		} elseif ( $room > 0 ) {
			$result[] = $id;
			--$room;
		} else {
			++$dropped;
		}
	}

	return $result;
}

/**
 * Render the "Album photos" meta box.
 *
 * @param WP_Post $post Current Post being edited.
 */
function met_hello_child_render_album_meta_box( $post ) {
	wp_nonce_field( 'met_hello_child_album_save', 'met_hello_child_album_nonce' );

	$met_album_url      = get_post_meta( $post->ID, '_met_album_url', true );
	$met_album_date     = met_hello_child_clean_ymd( get_post_meta( $post->ID, '_met_album_date', true ) );
	$met_album_venue    = get_post_meta( $post->ID, '_met_album_venue', true );
	$met_album_featured = '1' === (string) get_post_meta( $post->ID, '_met_album_featured', true );
	$met_fb_on          = met_hello_child_album_button_enabled( $post->ID );
	$met_photos         = met_hello_child_valid_image_ids( met_hello_child_parse_id_list( get_post_meta( $post->ID, '_met_album_photos', true ) ) );
	$met_total          = count( $met_photos );
	$met_limit          = MET_HELLO_CHILD_ALBUM_LIMIT;
	$met_event_date     = met_hello_child_clean_ymd( get_post_meta( $post->ID, 'event_date', true ) );
	$met_event_venue    = trim( (string) get_post_meta( $post->ID, 'event_venue', true ) );
	$met_event_label    = '' === $met_event_date ? '' : met_hello_child_album_format_date( $met_event_date );
	?>
	<div class="met-aa" data-met-aa data-limit="<?php echo esc_attr( $met_limit ); ?>">
		<p class="met-aa__count" data-aa-count aria-live="polite">
			<?php echo esc_html( met_hello_child_album_count_label( $met_total ) ); ?>
		</p>
		<ul class="met-aa__list" data-aa-list>
			<?php foreach ( $met_photos as $met_index => $met_id ) : ?>
				<li class="met-aa__item" data-id="<?php echo esc_attr( $met_id ); ?>">
					<?php echo wp_get_attachment_image( $met_id, 'thumbnail', false, array( 'alt' => '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core escapes it. ?>
					<span class="met-aa__num"><?php echo esc_html( $met_index + 1 ); ?></span>
					<span class="met-aa__tools">
						<button type="button" class="button-link met-aa__move" data-move="-1" aria-label="<?php esc_attr_e( 'Move earlier', 'met-hello-child' ); ?>">&larr;</button>
						<button type="button" class="button-link met-aa__move" data-move="1" aria-label="<?php esc_attr_e( 'Move later', 'met-hello-child' ); ?>">&rarr;</button>
						<button type="button" class="button-link met-aa__remove" data-remove aria-label="<?php esc_attr_e( 'Remove from album', 'met-hello-child' ); ?>">&times;</button>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
		<input type="hidden" name="met_album_photos" value="<?php echo esc_attr( implode( ',', $met_photos ) ); ?>" data-aa-ids>
		<p>
			<button type="button" class="button button-primary" data-aa-add><?php esc_html_e( 'Add photos', 'met-hello-child' ); ?></button>
			<span class="description met-aa__help"><?php esc_html_e( 'Drag photos to change the order, or use the arrow buttons. Removing a photo only takes it out of this album.', 'met-hello-child' ); ?></span>
		</p>
		<p class="met-aa__msg" data-aa-msg role="status"></p>
		<p class="description">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %d: photo limit. */
					__( 'Photos you add here are saved as WebP, at most 2048px wide, at quality 80. An album can hold %d photos.', 'met-hello-child' ),
					$met_limit
				)
			);
			?>
		</p>

		<hr>

		<div class="met-aa__fields">
			<p>
				<label for="met_album_date"><strong><?php esc_html_e( 'Event date', 'met-hello-child' ); ?></strong></label><br>
				<input type="date" id="met_album_date" name="met_album_date" value="<?php echo esc_attr( $met_album_date ); ?>">
				<?php if ( '' !== $met_event_label ) : ?>
					<span class="description met-aa__hint" data-aa-datehint data-for="met_album_date">
						<?php
						/* translators: %s: the event date. */
						echo esc_html( sprintf( __( 'Empty uses the event date: %s', 'met-hello-child' ), $met_event_label ) );
						?>
					</span>
				<?php else : ?>
					<span class="description met-aa__hint"><?php esc_html_e( 'Empty uses the event date, then the post date. The gallery sorts by this date.', 'met-hello-child' ); ?></span>
				<?php endif; ?>
			</p>
			<p>
				<label for="met_album_venue"><strong><?php esc_html_e( 'Venue', 'met-hello-child' ); ?></strong></label><br>
				<input type="text" class="widefat" id="met_album_venue" name="met_album_venue" value="<?php echo esc_attr( $met_album_venue ); ?>" placeholder="<?php echo esc_attr( $met_event_venue ); ?>">
			</p>
			<p>
				<label for="met_album_featured">
					<input type="checkbox" id="met_album_featured" name="met_album_featured" value="1" <?php checked( $met_album_featured ); ?>>
					<strong><?php esc_html_e( 'Feature this album', 'met-hello-child' ); ?></strong>
				</label><br>
				<span class="description"><?php esc_html_e( 'The newest featured album shows above the gallery grid.', 'met-hello-child' ); ?></span>
			</p>
			<p>
				<label for="met_album_fb_show">
					<input type="checkbox" id="met_album_fb_show" name="met_album_fb_show" value="1" <?php checked( $met_fb_on ); ?> data-aa-fb>
					<strong><?php esc_html_e( 'Show Facebook album button on this post', 'met-hello-child' ); ?></strong>
				</label>
			</p>
			<p data-aa-fbfields>
				<label for="met_album_url"><strong><?php esc_html_e( 'Facebook album link', 'met-hello-child' ); ?></strong></label><br>
				<input type="url" class="widefat" id="met_album_url" name="met_album_url" value="<?php echo esc_attr( $met_album_url ); ?>" placeholder="https://facebook.com/...">
			</p>
		</div>
	</div>
	<?php
}

/**
 * The count line of the Album photos box: "8 of 20 photos", or "113 photos" when
 * an old album is over the limit.
 *
 * @param int $count Number of photos.
 * @return string
 */
function met_hello_child_album_count_label( $count ) {
	if ( $count > MET_HELLO_CHILD_ALBUM_LIMIT ) {
		/* translators: %s: number of photos. */
		return sprintf( _n( '%s photo', '%s photos', $count, 'met-hello-child' ), number_format_i18n( $count ) );
	}

	/* translators: 1: number of photos, 2: photo limit. */
	return sprintf( __( '%1$s of %2$s photos', 'met-hello-child' ), number_format_i18n( $count ), number_format_i18n( MET_HELLO_CHILD_ALBUM_LIMIT ) );
}

/**
 * Save the "Album photos" meta box fields.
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

	// Photos. Only when the field was sent, so a save that does not carry the box
	// never changes the list.
	if ( isset( $_POST['met_album_photos'] ) ) {
		$met_submitted = met_hello_child_parse_id_list( sanitize_text_field( wp_unslash( $_POST['met_album_photos'] ) ) );
		$met_existing  = met_hello_child_valid_image_ids( met_hello_child_parse_id_list( get_post_meta( $post_id, '_met_album_photos', true ) ) );
		$met_final     = met_hello_child_limit_album_photos( $met_submitted, $met_existing, $met_dropped );
		met_hello_child_save_meta_value( $post_id, '_met_album_photos', implode( ',', $met_final ) );

		if ( $met_dropped > 0 ) {
			set_transient(
				'met_hello_child_album_notice_' . get_current_user_id(),
				sprintf(
					/* translators: 1: number of photos left out, 2: photo limit. */
					_n( '%1$d photo was not added. An album can hold %2$d photos.', '%1$d photos were not added. An album can hold %2$d photos.', $met_dropped, 'met-hello-child' ),
					$met_dropped,
					MET_HELLO_CHILD_ALBUM_LIMIT
				),
				120
			);
		}
	}

	// Facebook button: a choice. The link is kept when the box is unticked.
	$met_fb_on = isset( $_POST['met_album_fb_show'] );
	if ( $met_fb_on ) {
		$met_album_url = isset( $_POST['met_album_url'] ) ? esc_url_raw( wp_unslash( $_POST['met_album_url'] ), array( 'http', 'https' ) ) : '';
		met_hello_child_save_meta_value( $post_id, '_met_album_url', $met_album_url );
		update_post_meta( $post_id, '_met_album_fb_show', '1' );
	} elseif ( '' !== (string) get_post_meta( $post_id, '_met_album_url', true ) || '' !== (string) get_post_meta( $post_id, '_met_album_fb_show', true ) ) {
		update_post_meta( $post_id, '_met_album_fb_show', '0' );
	}

	// Event date: a strict Y-m-d, anything else is dropped.
	$met_album_date = isset( $_POST['met_album_date'] ) ? met_hello_child_clean_ymd( sanitize_text_field( wp_unslash( $_POST['met_album_date'] ) ) ) : '';
	met_hello_child_save_meta_value( $post_id, '_met_album_date', $met_album_date );

	// Venue: plain text.
	$met_album_venue = isset( $_POST['met_album_venue'] ) ? sanitize_text_field( wp_unslash( $_POST['met_album_venue'] ) ) : '';
	met_hello_child_save_meta_value( $post_id, '_met_album_venue', $met_album_venue );

	// Featured: "1" or absent.
	met_hello_child_save_meta_value( $post_id, '_met_album_featured', isset( $_POST['met_album_featured'] ) ? '1' : '' );
}
add_action( 'save_post_post', 'met_hello_child_save_album_meta' );

/**
 * Tell the editor when photos were left out because of the limit.
 */
function met_hello_child_album_admin_notice() {
	$key  = 'met_hello_child_album_notice_' . get_current_user_id();
	$text = get_transient( $key );
	if ( ! $text ) {
		return;
	}

	delete_transient( $key );
	printf( '<div class="notice notice-warning is-dismissible"><p>%s</p></div>', esc_html( $text ) );
}
add_action( 'admin_notices', 'met_hello_child_album_admin_notice' );

/**
 * Load the Album photos box script and styles on the post editor.
 *
 * @param string $hook Admin page hook.
 */
function met_hello_child_album_admin_assets( $hook ) {
	if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
		return;
	}

	$screen = get_current_screen();
	if ( ! $screen || 'post' !== $screen->post_type ) {
		return;
	}

	$post_id = isset( $GLOBALS['post']->ID ) ? (int) $GLOBALS['post']->ID : 0;
	wp_enqueue_media( $post_id ? array( 'post' => $post_id ) : array() );

	wp_enqueue_style( 'met-hello-child-album-admin', MET_HELLO_CHILD_URI . 'assets/css/album-admin.css', array(), MET_HELLO_CHILD_VERSION );
	wp_enqueue_script( 'met-hello-child-album-admin', MET_HELLO_CHILD_URI . 'assets/js/album-admin.js', array( 'jquery', 'jquery-ui-sortable' ), MET_HELLO_CHILD_VERSION, true );

	$term = get_term_by( 'slug', met_hello_child_gallery_slug(), 'category' );
	wp_localize_script(
		'met-hello-child-album-admin',
		'metAlbumAdmin',
		array(
			'limit'         => MET_HELLO_CHILD_ALBUM_LIMIT,
			'galleryTermId' => $term ? (int) $term->term_id : 0,
			'uploadNonce'   => wp_create_nonce( 'met_hello_child_album_upload' ),
			'i18n'          => array(
				/* translators: 1: number of photos, 2: photo limit. */
				'countOf'   => __( '%1$s of %2$s photos', 'met-hello-child' ),
				/* translators: %s: number of photos. */
				'countOver' => __( '%s photos', 'met-hello-child' ),
				'full'      => __( 'This album has 20 photos. Remove one to add another.', 'met-hello-child' ),
				'over'      => __( 'This album already has more than 20 photos. You can reorder or remove photos, but not add more.', 'met-hello-child' ),
				/* translators: %s: number of photos that still fit. */
				'tooMany'   => __( 'Only %s more photos fit. The rest were not added.', 'met-hello-child' ),
				'title'     => __( 'Add photos to the album', 'met-hello-child' ),
				'button'    => __( 'Add to album', 'met-hello-child' ),
				'removed'   => __( 'Photo removed from the album. The file stays in the media library.', 'met-hello-child' ),
				'keepWebp'  => __( 'This photo could not be converted to WebP. It was uploaded as it is.', 'met-hello-child' ),
				'earlier'   => __( 'Move earlier', 'met-hello-child' ),
				'later'     => __( 'Move later', 'met-hello-child' ),
				'remove'    => __( 'Remove from album', 'met-hello-child' ),
			),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'met_hello_child_album_admin_assets' );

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
