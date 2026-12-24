<?php
/**
 * Post layout helpers for single.php: event facts, the Past or Upcoming label,
 * the byline, and the "Updated" date.
 *
 * The MetCPT plugin owns the event fields (event_date, event_time, event_venue,
 * event_organiser and metcpt_is_event). This file only reads them. See D52.
 *
 * @package MetHelloElementorChild
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Slug of the Events category.
 *
 * @return string
 */
function met_hello_child_events_slug() {
	/**
	 * Filter the slug of the Events category.
	 *
	 * @param string $slug Category slug.
	 */
	return (string) apply_filters( 'met_hello_child_events_slug', 'events' );
}

/**
 * Whether a post is an event: in the Events category, or marked as an event by
 * MetCPT.
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function met_hello_child_is_event_post( $post_id ) {
	if ( '1' === (string) get_post_meta( $post_id, 'metcpt_is_event', true ) ) {
		return true;
	}

	return has_term( met_hello_child_events_slug(), 'category', $post_id );
}

/**
 * The filled event details of a post, in display order. Empty fields are left out.
 *
 * @param int $post_id Post ID.
 * @return array{date:string,date_label:string,facts:array<int,array{label:string,value:string}>}
 */
function met_hello_child_get_event_facts( $post_id ) {
	$date  = met_hello_child_clean_ymd( get_post_meta( $post_id, 'event_date', true ) );
	$facts = array();

	if ( '' !== $date ) {
		$timestamp = strtotime( $date . ' 12:00:00 UTC' );
		$facts[]   = array(
			'label' => __( 'Date', 'met-hello-child' ),
			'value' => $timestamp ? wp_date( 'j F Y', $timestamp, new DateTimeZone( 'UTC' ) ) : '',
		);
	}

	$map = array(
		'event_time'      => __( 'Time', 'met-hello-child' ),
		'event_venue'     => __( 'Venue', 'met-hello-child' ),
		'event_organiser' => __( 'Organiser', 'met-hello-child' ),
	);
	foreach ( $map as $key => $label ) {
		$value = trim( wp_strip_all_tags( (string) get_post_meta( $post_id, $key, true ) ) );
		if ( '' !== $value ) {
			$facts[] = array(
				'label' => $label,
				'value' => $value,
			);
		}
	}

	$facts = array_values(
		array_filter(
			$facts,
			static function ( $fact ) {
				return '' !== $fact['value'];
			}
		)
	);

	return array(
		'date'  => $date,
		'facts' => $facts,
	);
}

/**
 * Past or upcoming, from the event date and today in the site time zone.
 * An event today is upcoming, not past. '' when the post has no valid date.
 *
 * @param string $event_date Valid Y-m-d, or ''.
 * @return string 'past', 'upcoming' or ''.
 */
function met_hello_child_event_status( $event_date ) {
	if ( '' === $event_date ) {
		return '';
	}

	return $event_date < wp_date( 'Y-m-d' ) ? 'past' : 'upcoming';
}

/**
 * The "Updated" date of a post, as Y-m-d, or '' when it should not show.
 * Shown only when it is a later day than the publish day, in the site time zone.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function met_hello_child_updated_date( $post_id ) {
	$updated = met_hello_child_clean_ymd( get_post_meta( $post_id, '_met_content_updated', true ) );
	if ( '' === $updated ) {
		return '';
	}

	$published = (string) get_post_time( 'Y-m-d', false, $post_id );

	return $updated > $published ? $updated : '';
}

/**
 * Event field keys that count as the post's event details.
 *
 * @return string[]
 */
function met_hello_child_event_meta_keys() {
	return array( 'metcpt_is_event', 'event_date', 'event_time', 'event_venue', 'event_organiser' );
}

/**
 * Remember how a post looked just before a save, to compare after it.
 *
 * @param int|null $post_id  Post ID, or null to read the stored snapshots.
 * @param array    $snapshot Values to store.
 * @return array
 */
function met_hello_child_edit_snapshot( $post_id = null, $snapshot = null ) {
	static $store = array();

	if ( null !== $post_id && null !== $snapshot ) {
		$store[ $post_id ] = $snapshot;
	}

	return null === $post_id ? $store : ( isset( $store[ $post_id ] ) ? $store[ $post_id ] : array() );
}

/**
 * Flag a request that came in with an application password.
 *
 * @param bool|null $set True to set the flag.
 * @return bool
 */
function met_hello_child_app_password_request( $set = null ) {
	static $flag = false;

	if ( true === $set ) {
		$flag = true;
	}

	return $flag;
}
add_action(
	'application_password_did_authenticate',
	static function () {
		met_hello_child_app_password_request( true );
	}
);

/**
 * Whether the current request is a person editing in wp-admin.
 *
 * Counts: the classic or block editor save (a post.php form with a nonce, and the
 * cookie REST request the block editor sends), and Quick Edit. Does not count:
 * autosave, revisions, WP-CLI, cron, XML-RPC, application passwords, bulk edit,
 * and any request that is not signed in as a person who can edit the post.
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function met_hello_child_is_person_edit( $post_id ) {
	if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return false;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ( defined( 'DOING_CRON' ) && DOING_CRON ) || ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
		return false;
	}
	if ( met_hello_child_app_password_request() || ! is_user_logged_in() || ! current_user_can( 'edit_post', $post_id ) ) {
		return false;
	}

	// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- the nonce is checked below, or by core before the save.
	if ( isset( $_REQUEST['bulk_edit'] ) ) {
		return false;
	}

	$action = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : '';

	// The editor form (classic, and the block editor's meta box request).
	if ( 'editpost' === $action ) {
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';

		return (bool) wp_verify_nonce( $nonce, 'update-post_' . $post_id );
	}

	// Quick Edit.
	if ( 'inline-save' === $action ) {
		return defined( 'DOING_AJAX' ) && DOING_AJAX && isset( $_POST['_inline_edit'] ) && (bool) wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_inline_edit'] ) ), 'inlineeditnonce' );
	}

	// The block editor's REST save with the cookie and the REST nonce.
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		$nonce = isset( $_SERVER['HTTP_X_WP_NONCE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_WP_NONCE'] ) ) : '';

		return (bool) wp_verify_nonce( $nonce, 'wp_rest' );
	}
	// phpcs:enable

	return false;
}

/**
 * Snapshot the post and its event details just before a save.
 *
 * @param int $post_id Post ID.
 */
function met_hello_child_snapshot_before_save( $post_id ) {
	$post = get_post( $post_id );
	if ( ! $post || 'post' !== $post->post_type ) {
		return;
	}

	$meta = array();
	foreach ( met_hello_child_event_meta_keys() as $key ) {
		$meta[ $key ] = (string) get_post_meta( $post_id, $key, true );
	}

	met_hello_child_edit_snapshot(
		$post_id,
		array(
			'status'  => $post->post_status,
			'title'   => $post->post_title,
			'content' => $post->post_content,
			'meta'    => $meta,
		)
	);
}
add_action( 'pre_post_update', 'met_hello_child_snapshot_before_save', 1 );

/**
 * After a save, store today's date when a person changed the title, the content
 * or the event details of a post that was already published.
 *
 * Runs after the save and again after the REST meta update, against the same
 * snapshot, so the block editor's two requests are each judged on their own.
 * Category, image and album changes never count. The date is stored in
 * _met_content_updated, never in post_modified. Nothing is backfilled.
 *
 * @param int $post_id Post ID.
 */
function met_hello_child_maybe_mark_updated( $post_id ) {
	$snapshot = met_hello_child_edit_snapshot( $post_id );
	if ( ! $snapshot || 'publish' !== $snapshot['status'] ) {
		return;
	}

	$post = get_post( $post_id );
	if ( ! $post || 'post' !== $post->post_type || 'publish' !== $post->post_status || ! met_hello_child_is_person_edit( $post_id ) ) {
		return;
	}

	// Line endings and edge spaces are not a change: a browser form sends \r\n.
	$same    = static function ( $a, $b ) {
		return trim( str_replace( "\r\n", "\n", (string) $a ) ) === trim( str_replace( "\r\n", "\n", (string) $b ) );
	};
	$changed = ! $same( $snapshot['title'], $post->post_title ) || ! $same( $snapshot['content'], $post->post_content );
	if ( ! $changed ) {
		foreach ( met_hello_child_event_meta_keys() as $key ) {
			if ( (string) get_post_meta( $post_id, $key, true ) !== $snapshot['meta'][ $key ] ) {
				$changed = true;
				break;
			}
		}
	}
	if ( ! $changed ) {
		return;
	}

	$today = wp_date( 'Y-m-d' );
	if ( $today > (string) get_post_time( 'Y-m-d', false, $post ) ) {
		update_post_meta( $post_id, '_met_content_updated', $today );
	}
}
add_action( 'save_post', 'met_hello_child_maybe_mark_updated', 99 );
add_action(
	'rest_after_insert_post',
	static function ( $post ) {
		met_hello_child_maybe_mark_updated( (int) $post->ID );
	}
);

/**
 * Do not print the MetCPT summary box a second time: single.php shows the facts in
 * the hero. Wraps the_content() on the new layout. MetCPT is not edited.
 *
 * @param callable $render Prints the content.
 */
function met_hello_child_without_metcpt_summary( $render ) {
	$had = false;
	if ( function_exists( 'metcpt_event_summary_content' ) ) {
		$priority = has_filter( 'the_content', 'metcpt_event_summary_content' );
		if ( false !== $priority ) {
			$had = true;
			remove_filter( 'the_content', 'metcpt_event_summary_content', $priority );
		}
	}

	$render();

	if ( $had ) {
		add_filter( 'the_content', 'metcpt_event_summary_content', $priority );
	}
}

/**
 * Take the Related Posts Thumbnails block off the_content, so single.php can print
 * it after the event photos. Looks for RelatedPostsThumbnails::auto_show. Returns
 * null, and changes nothing, when it is not there.
 *
 * @return array{priority:int,callback:callable}|null
 */
function met_hello_child_detach_related_posts() {
	global $wp_filter;

	if ( empty( $wp_filter['the_content'] ) ) {
		return null;
	}

	foreach ( $wp_filter['the_content']->callbacks as $priority => $callbacks ) {
		foreach ( $callbacks as $entry ) {
			$cb = $entry['function'];
			if ( is_array( $cb ) && isset( $cb[0], $cb[1] ) && is_object( $cb[0] ) && 'auto_show' === $cb[1] && 'RelatedPostsThumbnails' === get_class( $cb[0] ) ) {
				remove_filter( 'the_content', $cb, $priority );

				return array(
					'priority' => (int) $priority,
					'callback' => $cb,
				);
			}
		}
	}

	return null;
}

/**
 * Put the Related Posts callback back on the_content.
 *
 * @param array $related Result of met_hello_child_detach_related_posts().
 */
function met_hello_child_restore_related_posts( $related ) {
	add_filter( 'the_content', $related['callback'], $related['priority'] );
}

/**
 * The Related Posts block on its own, for the post that is being shown.
 * The plugin method adds its block to the content it is given, so it is given an empty string.
 * auto_show() adds its block to the content it is given, so it is given ''.
 *
 * @param array $related Result of met_hello_child_detach_related_posts().
 * @return string
 */
function met_hello_child_related_posts_html( $related ) {
	return (string) call_user_func( $related['callback'], '' );
}
