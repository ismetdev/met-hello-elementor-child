<?php
/**
 * "Related stories" on single posts.
 *
 * Replaces the Related Posts Thumbnails block. The three stories are chosen by how
 * much their words overlap (TF-IDF and cosine similarity), a small bonus for a
 * recent date and for a shared category. The work is never done while a visitor
 * waits: the result is stored in post meta (_met_related) by a background run, and
 * a page view only reads it. See D53.
 *
 * Rules, in short:
 * - Words: from the title and the first 400 words of the text, tags and block
 *   comments removed, lower case, letters, 3 characters or more.
 * - Weight of a word: (1 + ln(count in text)) + 3 when it is in the title, times
 *   ln(N / posts with the word). Words in one post only, or in more than 25% of
 *   the posts, are dropped.
 * - Score: cosine similarity, times 1 + 0.15 * exp(-days apart / 365), times 1.1
 *   for a shared category other than gallery and uncategorized.
 * - Never itself, never a post without a featured image, never the same title as
 *   the post or an earlier pick. The top 3 with a score of 0.15 or more. Fewer than
 *   2 means no section. Never filled up with random posts.
 *
 * Build everything once after install: met_hello_child_related_build_all().
 *
 * @package MetHelloElementorChild
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cron hook of the background rebuild.
 */
define( 'MET_HELLO_CHILD_RELATED_HOOK', 'met_hello_child_related_rebuild' );

/**
 * Lowest score that is shown.
 */
define( 'MET_HELLO_CHILD_RELATED_MIN_SCORE', 0.15 );

/**
 * Words used from the text of a post.
 */
define( 'MET_HELLO_CHILD_RELATED_TEXT_WORDS', 400 );

/**
 * Seconds to wait after a change before the rebuild starts. Many saves in this
 * time cause one rebuild.
 */
define( 'MET_HELLO_CHILD_RELATED_DELAY', 90 );

/**
 * Seconds one background step may run before it hands over to the next one.
 */
define( 'MET_HELLO_CHILD_RELATED_STEP_SECONDS', 20 );

// Scoring: plain functions, no database.

/**
 * The words of a text: lower case, letters first, 3 characters or more.
 *
 * @param string $text Plain text.
 * @param int    $max  Keep only the first $max words, 0 for all.
 * @return string[]
 */
function met_hello_child_related_tokens( $text, $max = 0 ) {
	if ( ! preg_match_all( '/\p{L}[\p{L}\p{N}_]{2,}/u', mb_strtolower( (string) $text, 'UTF-8' ), $found ) ) {
		return array();
	}

	return $max > 0 ? array_slice( $found[0], 0, $max ) : $found[0];
}

/**
 * Plain text of post content: block comments and tags removed, entities decoded.
 *
 * @param string $html Post content.
 * @return string
 */
function met_hello_child_related_clean( $html ) {
	$html = preg_replace( '/<!--.*?-->/s', ' ', (string) $html );
	$html = preg_replace( '/<(script|style)\b.*?<\/\1>/is', ' ', $html );
	$html = preg_replace( '/<[^>]*>/', ' ', $html );

	return html_entity_decode( $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}

/**
 * Weighted word vectors for a set of posts.
 *
 * @param array<int,array{title:string,text:string}> $docs Plain title and text by post ID.
 * @return array{n:int,words:string[],vec:array<int,array<int,float>>,norm:array<int,float>}
 *               Words are numbered; vec holds word number => weight for each post.
 */
function met_hello_child_related_vectors( array $docs ) {
	$n     = count( $docs );
	$parts = array();
	$df    = array();

	foreach ( $docs as $id => $doc ) {
		$counts = array_count_values( met_hello_child_related_tokens( $doc['text'], MET_HELLO_CHILD_RELATED_TEXT_WORDS ) );
		$title  = array_fill_keys( array_unique( met_hello_child_related_tokens( $doc['title'] ) ), true );

		$parts[ $id ] = array( $counts, $title );
		foreach ( array_keys( $counts + $title ) as $word ) {
			$df[ $word ] = isset( $df[ $word ] ) ? $df[ $word ] + 1 : 1;
		}
	}

	$words = array();
	$ids   = array();
	$vec   = array();
	$norm  = array();
	$max   = 0.25 * $n;

	foreach ( $parts as $id => $part ) {
		list( $counts, $title ) = $part;
		$vector                 = array();
		$sum                    = 0.0;

		foreach ( array_keys( $counts + $title ) as $word ) {
			if ( $df[ $word ] < 2 || $df[ $word ] > $max ) {
				continue;
			}
			$weight = ( isset( $counts[ $word ] ) ? 1 + log( $counts[ $word ] ) : 0 ) + ( isset( $title[ $word ] ) ? 3 : 0 );
			$weight = round( $weight * log( $n / $df[ $word ] ), 8 );

			if ( ! isset( $ids[ $word ] ) ) {
				$ids[ $word ] = count( $words );
				$words[]      = $word;
			}
			$vector[ $ids[ $word ] ] = $weight;
			$sum                    += $weight * $weight;
		}

		$vec[ $id ]  = $vector;
		$norm[ $id ] = sqrt( $sum );
	}

	return array(
		'n'     => $n,
		'words' => $words,
		'vec'   => $vec,
		'norm'  => $norm,
	);
}

/**
 * Word number => posts that hold it, for quick scoring.
 *
 * @param array<int,array<int,float>> $vec Vectors by post ID.
 * @return array<int,array<int,float>>
 */
function met_hello_child_related_index( array $vec ) {
	$index = array();
	foreach ( $vec as $id => $vector ) {
		foreach ( $vector as $word => $weight ) {
			$index[ $word ][ $id ] = $weight;
		}
	}

	return $index;
}

/**
 * The best stories for one post.
 *
 * @param int                                                            $id    Post ID.
 * @param array{vec:array,norm:array}                                    $space Result of met_hello_child_related_vectors().
 * @param array<int,array{title:string,ts:int,cats:string[],thumb:bool}> $meta  Per post: lower case title, timestamp, category slugs, has a featured image.
 * @param array<int,array<int,float>>                                    $index Result of met_hello_child_related_index().
 * @param int                                                            $limit How many to return.
 * @return array<int,float> Post ID => score, best first. Empty when fewer than 2 qualify.
 */
function met_hello_child_related_rank( $id, array $space, array $meta, array $index, $limit = 3 ) {
	if ( empty( $space['vec'][ $id ] ) || empty( $space['norm'][ $id ] ) ) {
		return array();
	}

	$dot = array();
	foreach ( $space['vec'][ $id ] as $word => $weight ) {
		foreach ( $index[ $word ] as $other => $other_weight ) {
			if ( $other !== $id ) {
				$dot[ $other ] = ( isset( $dot[ $other ] ) ? $dot[ $other ] : 0 ) + $weight * $other_weight;
			}
		}
	}

	$self   = $meta[ $id ];
	$scores = array();
	foreach ( $dot as $other => $value ) {
		if ( empty( $meta[ $other ]['thumb'] ) || $meta[ $other ]['title'] === $self['title'] || empty( $space['norm'][ $other ] ) ) {
			continue;
		}

		$score  = $value / ( $space['norm'][ $id ] * $space['norm'][ $other ] );
		$days   = abs( $self['ts'] - $meta[ $other ]['ts'] ) / DAY_IN_SECONDS;
		$score *= 1 + 0.15 * exp( -$days / 365 );
		if ( array_intersect( $self['cats'], $meta[ $other ]['cats'] ) ) {
			$score *= 1.1;
		}
		$scores[ $other ] = $score;
	}
	arsort( $scores );

	$picked = array();
	$titles = array( $self['title'] => true );
	foreach ( $scores as $other => $score ) {
		if ( $score < MET_HELLO_CHILD_RELATED_MIN_SCORE || count( $picked ) >= $limit ) {
			break;
		}
		if ( isset( $titles[ $meta[ $other ]['title'] ] ) ) {
			continue;
		}
		$titles[ $meta[ $other ]['title'] ] = true;
		$picked[ $other ]                   = round( $score, 4 );
	}

	return count( $picked ) >= 2 ? $picked : array();
}

// Building: reads the posts, stores the result in post meta.

/**
 * State of the background build.
 *
 * @param array|null $set New state, or null to read it.
 * @return array
 */
function met_hello_child_related_state( $set = null ) {
	if ( null !== $set ) {
		update_option( 'met_hello_child_related_state', $set, false );

		return $set;
	}

	$state = get_option( 'met_hello_child_related_state' );

	return is_array( $state ) ? $state : array( 'stage' => 'idle' );
}

/**
 * Whether the first full build has finished on this site.
 *
 * @return bool
 */
function met_hello_child_related_ready() {
	return (bool) get_option( 'met_hello_child_related_ready' );
}

/**
 * The published posts, in chunks, as plain title and text plus the data the rules
 * need. Content is read a chunk at a time, so memory stays small.
 *
 * @return array{docs:array,meta:array} Docs and meta by post ID.
 */
function met_hello_child_related_collect() {
	global $wpdb;

	$gallery = function_exists( 'met_hello_child_gallery_slug' ) ? met_hello_child_gallery_slug() : 'gallery';
	$skip    = array( $gallery, 'uncategorized' );
	$all     = array_map( 'intval', $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status = 'publish' ORDER BY ID" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one read of IDs.
	$docs    = array();
	$meta    = array();

	foreach ( array_chunk( $all, 60 ) as $chunk ) {
		$posts = get_posts(
			array(
				'post_type'              => 'post',
				'post_status'            => 'publish',
				'post__in'               => $chunk,
				'orderby'                => 'post__in',
				'posts_per_page'         => count( $chunk ),
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => true,
				'suppress_filters'       => true,
			)
		);

		foreach ( $posts as $post ) {
			$cats = array();
			foreach ( (array) get_the_terms( $post->ID, 'category' ) as $term ) {
				if ( $term instanceof WP_Term && ! in_array( $term->slug, $skip, true ) ) {
					$cats[] = $term->slug;
				}
			}

			$docs[ $post->ID ] = array(
				'title' => html_entity_decode( (string) $post->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'text'  => met_hello_child_related_clean( $post->post_content ),
			);
			$meta[ $post->ID ] = array(
				'title' => trim( mb_strtolower( $docs[ $post->ID ]['title'], 'UTF-8' ) ),
				'ts'    => (int) strtotime( $post->post_date_gmt . ' UTC' ),
				'cats'  => $cats,
				'thumb' => (int) get_post_meta( $post->ID, '_thumbnail_id', true ) > 0,
			);
		}

		clean_post_cache( 0 );
		wp_cache_flush_runtime();
	}

	return array(
		'docs' => $docs,
		'meta' => $meta,
	);
}

/**
 * Tell the page cache that these posts changed. Only these posts, never the site.
 *
 * @param int[] $ids Post IDs.
 */
function met_hello_child_related_purge( array $ids ) {
	foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
		clean_post_cache( $id );
		// LiteSpeed Cache's own hook: purge the page of one post.
		do_action( 'litespeed_purge_post', $id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		if ( function_exists( 'rocket_clean_post' ) ) {
			rocket_clean_post( $id );
		}
	}
}

/**
 * Do one step of the build, as far as the time budget allows.
 *
 * Stages: "prepare" reads the posts and stores their word weights; "rank" works
 * through the posts in batches and writes _met_related for each. The old lists are
 * used until a post gets its new one.
 *
 * @param int $budget Seconds to run, 0 for no limit.
 * @return array The state. 'stage' is 'idle' when everything is done.
 */
function met_hello_child_related_build_step( $budget = 0 ) {
	$started = microtime( true );
	$state   = met_hello_child_related_state();

	if ( 'idle' === $state['stage'] ) {
		$state = array(
			'stage'   => 'prepare',
			'started' => time(),
			'pos'     => 0,
			'spent'   => 0,
			'changed' => array(),
			'counts'  => array(
				3 => 0,
				2 => 0,
				0 => 0,
			),
		);
	}

	if ( 'prepare' === $state['stage'] ) {
		$data   = met_hello_child_related_collect();
		$space  = met_hello_child_related_vectors( $data['docs'] );
		$corpus = array(
			'space' => $space,
			'meta'  => $data['meta'],
			'ids'   => array_keys( $data['docs'] ),
		);
		unset( $data );
		update_option( 'met_hello_child_related_corpus', $corpus, false );

		$state['stage'] = 'rank';
		$state['pos']   = 0;
		$state['total'] = count( $corpus['ids'] );
		met_hello_child_related_state( $state );
	}

	if ( 'rank' === $state['stage'] ) {
		$corpus = get_option( 'met_hello_child_related_corpus' );
		if ( ! is_array( $corpus ) || empty( $corpus['ids'] ) ) {
			$state['stage'] = 'idle';

			return met_hello_child_related_state( $state );
		}
		$index = met_hello_child_related_index( $corpus['space']['vec'] );

		$total = count( $corpus['ids'] );
		while ( $state['pos'] < $total ) {
			$id     = $corpus['ids'][ $state['pos'] ];
			$picked = met_hello_child_related_rank( $id, $corpus['space'], $corpus['meta'], $index, 3 );
			$new    = $picked ? implode( ',', array_keys( $picked ) ) : '-';
			$old    = (string) get_post_meta( $id, '_met_related', true );

			if ( $new !== $old ) {
				update_post_meta( $id, '_met_related', $new );
				$state['changed'][] = $id;
			}

			++$state['counts'][ count( $picked ) ];
			++$state['pos'];

			if ( $budget > 0 && ( microtime( true ) - $started ) >= $budget && $state['pos'] < $total ) {
				$state['spent'] = ( isset( $state['spent'] ) ? $state['spent'] : 0 ) + round( microtime( true ) - $started, 2 );

				return met_hello_child_related_state( $state );
			}
		}

		met_hello_child_related_purge( $state['changed'] );
		update_option( 'met_hello_child_related_ready', time(), true );
		$state['stage']    = 'idle';
		$state['spent']    = ( isset( $state['spent'] ) ? $state['spent'] : 0 ) + round( microtime( true ) - $started, 2 );
		$state['finished'] = time();
		$state['changed']  = count( $state['changed'] );
		met_hello_child_related_state( $state );
	}

	return $state;
}

/**
 * Build every list once. Call this after install, from WP-CLI or any admin code,
 * for example: wp eval 'print_r( met_hello_child_related_build_all() );'
 *
 * It runs to the end with no time limit. A page view never calls it.
 *
 * @return array{posts:int,three:int,two:int,none:int,seconds:float,peak_mb:float}
 */
function met_hello_child_related_build_all() {
	// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- not allowed on some hosts.
	@set_time_limit( 0 );
	wp_raise_memory_limit( 'admin' );

	$t0 = microtime( true );
	met_hello_child_related_state( array( 'stage' => 'idle' ) );
	do {
		$state = met_hello_child_related_build_step( 0 );
	} while ( 'idle' !== $state['stage'] );

	return array(
		'posts'   => (int) array_sum( $state['counts'] ),
		'three'   => (int) $state['counts'][3],
		'two'     => (int) $state['counts'][2],
		'none'    => (int) $state['counts'][0],
		'seconds' => round( microtime( true ) - $t0, 2 ),
		'peak_mb' => round( memory_get_peak_usage( true ) / 1048576, 1 ),
	);
}

/**
 * Cron: continue or start the background build.
 */
function met_hello_child_related_cron() {
	$state = met_hello_child_related_build_step( MET_HELLO_CHILD_RELATED_STEP_SECONDS );

	if ( 'idle' !== $state['stage'] ) {
		wp_schedule_single_event( time() + 10, MET_HELLO_CHILD_RELATED_HOOK );

		return;
	}

	// A change that came in while the build ran needs one more run.
	if ( (int) get_option( 'met_hello_child_related_dirty' ) > (int) $state['started'] ) {
		met_hello_child_related_schedule();
	}
}
add_action( MET_HELLO_CHILD_RELATED_HOOK, 'met_hello_child_related_cron' );

/**
 * Ask for a rebuild in a short while. One pending run covers every change before it.
 */
function met_hello_child_related_schedule() {
	update_option( 'met_hello_child_related_dirty', time(), false );

	if ( ! wp_next_scheduled( MET_HELLO_CHILD_RELATED_HOOK ) ) {
		wp_schedule_single_event( time() + MET_HELLO_CHILD_RELATED_DELAY, MET_HELLO_CHILD_RELATED_HOOK );
	}
}

/**
 * Pages that list a post as related, so their cached copy can be refreshed.
 *
 * @param int $post_id Post ID.
 * @return int[]
 */
function met_hello_child_related_listing( $post_id ) {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- reverse lookup of one meta key.
	$rows = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_met_related' AND meta_value REGEXP %s",
			'(^|,)' . (int) $post_id . '(,|$)'
		)
	);

	return array_map( 'intval', $rows );
}

/**
 * A post changed status: rebuild later, and refresh at once the pages that list it
 * when it left the published posts.
 *
 * @param string  $new_status New status.
 * @param string  $old_status Old status.
 * @param WP_Post $post       Post.
 */
function met_hello_child_related_on_status( $new_status, $old_status, $post ) {
	if ( 'post' !== $post->post_type || ( 'publish' !== $new_status && 'publish' !== $old_status ) ) {
		return;
	}

	if ( 'publish' === $old_status && 'publish' !== $new_status ) {
		met_hello_child_related_purge( met_hello_child_related_listing( $post->ID ) );
	}

	met_hello_child_related_schedule();
}
add_action( 'transition_post_status', 'met_hello_child_related_on_status', 10, 3 );

/**
 * A published post was saved.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post.
 */
function met_hello_child_related_on_save( $post_id, $post ) {
	if ( 'publish' === $post->post_status && ! wp_is_post_revision( $post_id ) && ! wp_is_post_autosave( $post_id ) ) {
		met_hello_child_related_schedule();
	}
}
add_action( 'save_post_post', 'met_hello_child_related_on_save', 10, 2 );

/**
 * Categories changed on a published post. The block editor saves them after the post.
 *
 * @param int    $object_id Post ID.
 * @param array  $terms     Terms.
 * @param array  $tt_ids    Term taxonomy IDs.
 * @param string $taxonomy  Taxonomy.
 */
function met_hello_child_related_on_terms( $object_id, $terms, $tt_ids, $taxonomy ) {
	if ( 'category' === $taxonomy && 'publish' === get_post_status( $object_id ) && 'post' === get_post_type( $object_id ) ) {
		met_hello_child_related_schedule();
	}
}
add_action( 'set_object_terms', 'met_hello_child_related_on_terms', 10, 4 );

/**
 * The featured image was set, changed or removed on a published post.
 *
 * @param int|int[] $meta_id    Meta ID.
 * @param int       $object_id  Post ID.
 * @param string    $meta_key   Meta key.
 */
function met_hello_child_related_on_thumb( $meta_id, $object_id, $meta_key ) {
	if ( '_thumbnail_id' === $meta_key && 'publish' === get_post_status( $object_id ) && 'post' === get_post_type( $object_id ) ) {
		met_hello_child_related_schedule();
	}
}
add_action( 'added_post_meta', 'met_hello_child_related_on_thumb', 10, 3 );
add_action( 'updated_post_meta', 'met_hello_child_related_on_thumb', 10, 3 );
add_action( 'deleted_post_meta', 'met_hello_child_related_on_thumb', 10, 3 );

/**
 * A post is deleted for good.
 *
 * @param int $post_id Post ID.
 */
function met_hello_child_related_on_delete( $post_id ) {
	if ( 'post' === get_post_type( $post_id ) && 'publish' === get_post_status( $post_id ) ) {
		met_hello_child_related_purge( met_hello_child_related_listing( $post_id ) );
		met_hello_child_related_schedule();
	}
}
add_action( 'before_delete_post', 'met_hello_child_related_on_delete' );

// Showing.

/**
 * The cards to show for a post. Reads the stored list, then checks that every
 * story is still published and has a featured image.
 *
 * @param int $post_id Post ID.
 * @return array<int,array{id:int,url:string,title:string,thumb:int,cat:string,date:string}> Empty when there are fewer than 2.
 */
function met_hello_child_related_stories( $post_id ) {
	$raw = (string) get_post_meta( $post_id, '_met_related', true );
	if ( '' === $raw || '-' === $raw ) {
		return array();
	}

	$ids = array_slice( array_filter( array_map( 'intval', explode( ',', $raw ) ) ), 0, 3 );
	_prime_post_caches( $ids, true, true );

	$items = array();
	foreach ( $ids as $id ) {
		$story = get_post( $id );
		if ( ! $story || 'post' !== $story->post_type || 'publish' !== $story->post_status ) {
			continue;
		}
		$thumb = (int) get_post_thumbnail_id( $story );
		if ( ! $thumb ) {
			continue;
		}

		$term    = met_hello_child_get_primary_term( $id );
		$items[] = array(
			'id'    => $id,
			'url'   => get_permalink( $story ),
			'title' => get_the_title( $story ),
			'thumb' => $thumb,
			'cat'   => $term ? $term->name : '',
			'date'  => get_the_date( 'j M Y', $story ),
		);
	}

	if ( count( $items ) < 2 ) {
		return array();
	}

	_prime_post_caches( wp_list_pluck( $items, 'thumb' ), false, true );

	return $items;
}

/**
 * Take the Related Posts Thumbnails block off the content of this request, so two
 * "related" blocks never show. Done on single.php once the first build has run, even
 * when our section is hidden. Does nothing when the plugin is not there.
 *
 * @return bool True when the plugin's block was taken off.
 */
function met_hello_child_related_take_over() {
	if ( ! met_hello_child_related_ready() ) {
		return false;
	}

	return null !== met_hello_child_detach_related_posts();
}
