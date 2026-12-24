<?php
/**
 * Markup for the stories, notices and releases layouts of [met_posts]. The data
 * side (fields, taxonomy, query helpers, robots) is in inc/media.php. See D58.
 *
 * @package MetHelloElementorChild
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Print an image through wp_get_attachment_image() without ever offering the full
 * original in srcset when a smaller size exists (nothing wider than "large").
 *
 * @param int                  $attachment_id Attachment ID.
 * @param string               $size          Size name.
 * @param array<string,string> $attr          Attributes.
 * @return string
 */
function met_hello_child_media_image( $attachment_id, $size, $attr ) {
	$cap = static function ( $sources ) {
		$max  = max( 300, (int) get_option( 'large_size_w', 1024 ) );
		$kept = array();
		foreach ( (array) $sources as $width => $source ) {
			if ( (int) $width <= $max ) {
				$kept[ $width ] = $source;
			}
		}

		return $kept ? $kept : $sources;
	};

	add_filter( 'wp_calculate_image_srcset', $cap );
	$html = wp_get_attachment_image( $attachment_id, $size, false, $attr );
	remove_filter( 'wp_calculate_image_srcset', $cap );

	return (string) $html;
}

/**
 * The picture frame of a card: a 4:3 box. A landscape picture (ratio 1.2 or wider)
 * fills it. A portrait or square picture is shown whole, on a blurred copy of
 * itself. No picture gives the pattern fallback.
 *
 * @param int    $post_id Post ID.
 * @param string $size    Image size to print.
 * @param string $sizes   The sizes attribute.
 * @param bool   $eager   True for the first image on the page.
 * @param string $extra   Extra class for the frame.
 * @return string
 */
function met_hello_child_media_pic( $post_id, $size, $sizes, $eager = false, $extra = '' ) {
	$thumb_id = (int) get_post_thumbnail_id( $post_id );
	$class    = trim( 'met-media__pic ' . $extra );

	if ( $thumb_id < 1 ) {
		return '<span class="' . esc_attr( $class . ' is-none' ) . '"><span class="met-media__fallback" aria-hidden="true"></span></span>';
	}

	$meta  = wp_get_attachment_metadata( $thumb_id );
	$w     = is_array( $meta ) && ! empty( $meta['width'] ) ? (int) $meta['width'] : 0;
	$h     = is_array( $meta ) && ! empty( $meta['height'] ) ? (int) $meta['height'] : 0;
	$whole = $w > 0 && $h > 0 && ( $w / $h ) < 1.2;

	$main = met_hello_child_media_image(
		$thumb_id,
		$size,
		array(
			'class'         => 'is-main',
			'alt'           => '',
			'sizes'         => $sizes,
			'loading'       => $eager ? 'eager' : 'lazy',
			'decoding'      => 'async',
			'fetchpriority' => $eager ? 'high' : 'auto',
		)
	);

	if ( '' === $main ) {
		return '<span class="' . esc_attr( $class . ' is-none' ) . '"><span class="met-media__fallback" aria-hidden="true"></span></span>';
	}

	$back = '';
	if ( $whole ) {
		$back   = met_hello_child_media_image(
			$thumb_id,
			'medium',
			array(
				'class'       => 'is-bg',
				'alt'         => '',
				'aria-hidden' => 'true',
				'sizes'       => '160px',
				'loading'     => $eager ? 'eager' : 'lazy',
				'decoding'    => 'async',
			)
		);
		$class .= ' is-whole';
	}

	// wp_get_attachment_image() escapes its own output.
	return '<span class="' . esc_attr( $class ) . '">' . $back . $main . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

/**
 * The small line above a card title: a label, then the date.
 *
 * @param int    $post_id Post ID.
 * @param string $label   Source or programme name, or ''.
 * @return string Escaped HTML.
 */
function met_hello_child_media_meta_line( $post_id, $label ) {
	$date = esc_html( get_the_date( 'j F Y', $post_id ) );

	if ( '' === $label ) {
		return '<span class="met-media__date">' . $date . '</span>';
	}

	return '<span class="met-media__src">' . esc_html( $label ) . '</span> &middot; <span class="met-media__date">' . $date . '</span>';
}

/**
 * The label on a stories card: the programme name for a programme listing,
 * otherwise the media name. Empty when the post has none.
 *
 * @param int    $post_id Post ID.
 * @param string $filter  The listing's filter attribute.
 * @return string
 */
function met_hello_child_media_card_label( $post_id, $filter ) {
	if ( 'programme' === $filter ) {
		$terms = get_the_terms( $post_id, 'met_programme' );
		if ( is_array( $terms ) && $terms ) {
			return (string) $terms[0]->name;
		}

		return '';
	}

	return trim( (string) get_post_meta( $post_id, 'met_source_name', true ) );
}

/**
 * Items for the "More in Media" tiles: the other children of the menu item that
 * is this page's parent in the header menu. Nothing is hard-coded.
 *
 * @return array{title:string,items:array<int,array{title:string,url:string,text:string}>}
 */
function met_hello_child_media_more_items() {
	$empty     = array(
		'title' => '',
		'items' => array(),
	);
	$locations = get_nav_menu_locations();
	$menu_id   = isset( $locations['menu-1'] ) ? (int) $locations['menu-1'] : 0;
	if ( ! $menu_id ) {
		return $empty;
	}

	$menu_items = wp_get_nav_menu_items( $menu_id );
	if ( ! is_array( $menu_items ) || ! $menu_items ) {
		return $empty;
	}

	$page_id = (int) get_queried_object_id();
	$current = null;
	foreach ( $menu_items as $item ) {
		if ( (int) $item->object_id === $page_id && 'page' === $item->object ) {
			$current = $item;
			break;
		}
	}

	$parent = null;
	if ( $current && (int) $current->menu_item_parent ) {
		foreach ( $menu_items as $item ) {
			if ( (int) $item->ID === (int) $current->menu_item_parent ) {
				$parent = $item;
				break;
			}
		}
	}

	// Not in the menu: fall back to the top level item called Media.
	if ( ! $parent ) {
		foreach ( $menu_items as $item ) {
			if ( ! (int) $item->menu_item_parent && 'media' === sanitize_title( $item->title ) ) {
				$parent = $item;
				break;
			}
		}
	}

	if ( ! $parent ) {
		return $empty;
	}

	$items = array();
	foreach ( $menu_items as $item ) {
		if ( (int) $parent->ID !== (int) $item->menu_item_parent || ( $current ? (int) $current->ID : 0 ) === (int) $item->ID ) {
			continue;
		}
		if ( 'post_type' === $item->type && 'publish' !== get_post_status( (int) $item->object_id ) ) {
			continue;
		}

		$text = trim( (string) $item->description );
		if ( '' === $text && 'post_type' === $item->type ) {
			$text = trim( (string) get_post_field( 'post_excerpt', (int) $item->object_id ) );
		}

		$items[] = array(
			'title' => (string) $item->title,
			'url'   => (string) $item->url,
			'text'  => $text,
		);
	}

	return array(
		'title' => (string) $parent->title,
		'items' => $items,
	);
}

/**
 * Render a media layout of [met_posts].
 *
 * @param array<string,string> $atts   Shortcode attributes, merged with defaults.
 * @param string               $layout stories, notices or releases.
 * @return string
 */
function met_hello_child_render_media( $atts, $layout ) {
	$count  = '' === (string) $atts['count'] ? met_hello_child_media_default_count( $layout ) : (int) $atts['count'];
	$count  = max( 1, min( 100, $count ) );
	$empty  = sanitize_text_field( $atts['empty'] );
	$filter = in_array( $atts['filter'], array( 'year', 'programme' ), true ) ? $atts['filter'] : '';
	$search = met_hello_child_listing_is_yes( $atts['search'] );
	$more   = met_hello_child_listing_is_yes( $atts['more'] );
	$email  = sanitize_email( $atts['contact_email'] );

	$tax_query = met_hello_child_listing_tax_query( $atts['category'], $atts['exclude_category'] );
	if ( false === $tax_query ) {
		return met_hello_child_listing_empty( $empty );
	}

	$cat_ids  = met_hello_child_listing_slugs_to_ids( $atts['category'] );
	$req      = met_hello_child_media_request();
	$page_id  = (int) get_queried_object_id();
	$page_url = $page_id ? (string) get_permalink( $page_id ) : home_url( '/' );

	// Options for the filter, and the request checked against them.
	$year     = '';
	$prog     = '';
	$year_opt = array(
		'years'   => array(),
		'earlier' => false,
	);
	$progs    = array();

	if ( 'year' === $filter ) {
		$year_opt = met_hello_child_media_year_options( met_hello_child_media_years( $cat_ids ) );
		if ( 'earlier' === $req['year'] && $year_opt['earlier'] ) {
			$year = 'earlier';
		} elseif ( in_array( (int) $req['year'], $year_opt['years'], true ) ) {
			$year = (string) (int) $req['year'];
		}
	} elseif ( 'programme' === $filter ) {
		$progs = met_hello_child_media_programmes( $cat_ids );
		if ( isset( $progs[ $req['prog'] ] ) ) {
			$prog = $req['prog'];
		}
	}

	$q     = $search ? $req['q'] : '';
	$paged = $req['pg'];

	$query_args = array(
		'post_type'           => 'post',
		'post_status'         => 'publish',
		'ignore_sticky_posts' => true,
		'posts_per_page'      => $count,
		'paged'               => $paged,
	);

	if ( $prog ) {
		$tax_query[]           = array(
			'taxonomy' => 'met_programme',
			'field'    => 'slug',
			'terms'    => array( $prog ),
		);
		$tax_query['relation'] = 'AND';
	}
	if ( $tax_query ) {
		$query_args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- category and programme are the point of this listing.
	}

	if ( '' !== $year ) {
		if ( 'earlier' === $year ) {
			$query_args['date_query'] = array(
				array(
					'before'    => (int) end( $year_opt['years'] ) . '-01-01',
					'inclusive' => false,
				),
			);
		} else {
			$query_args['date_query'] = array( array( 'year' => (int) $year ) );
		}
	}

	if ( '' !== $q ) {
		$query_args['s']             = $q;
		$query_args['met_media_src'] = $q;
	}

	$query = new WP_Query( $query_args );

	// Link builder: the clean page plus the current choices, with some changed.
	$state = array(
		'met_year' => $year,
		'met_prog' => $prog,
		'met_q'    => $q,
	);
	$link  = static function ( array $over = array() ) use ( $page_url, $state ) {
		$args = array_filter( array_merge( $state, $over ), 'strlen' );

		return $args ? add_query_arg( array_map( 'rawurlencode', $args ), $page_url ) : $page_url;
	};

	$is_filtered = ( '' !== $year || '' !== $prog || '' !== $q );

	$bar_label = array(
		'year'      => __( 'Filter by year', 'met-hello-child' ),
		'programme' => __( 'Filter by programme', 'met-hello-child' ),
	);

	ob_start();
	?>
	<div class="met-media met-media--<?php echo esc_attr( $layout ); ?>">

		<?php if ( '' !== $filter || $search ) : ?>
			<div class="met-media__bar">
				<?php if ( 'year' === $filter ) : ?>
					<nav class="met-media__pills" aria-label="<?php echo esc_attr( $bar_label['year'] ); ?>">
						<a class="met-media__pill" href="<?php echo esc_url( $link( array( 'met_year' => '' ) ) ); ?>"<?php echo '' === $year ? ' aria-current="true"' : ''; ?>><?php esc_html_e( 'All', 'met-hello-child' ); ?></a>
						<?php foreach ( $year_opt['years'] as $y ) : ?>
							<a class="met-media__pill" href="<?php echo esc_url( $link( array( 'met_year' => (string) $y ) ) ); ?>"<?php echo (string) $y === $year ? ' aria-current="true"' : ''; ?>><?php echo esc_html( (string) $y ); ?></a>
						<?php endforeach; ?>
						<?php if ( $year_opt['earlier'] ) : ?>
							<a class="met-media__pill" href="<?php echo esc_url( $link( array( 'met_year' => 'earlier' ) ) ); ?>"<?php echo 'earlier' === $year ? ' aria-current="true"' : ''; ?>><?php esc_html_e( 'Earlier', 'met-hello-child' ); ?></a>
						<?php endif; ?>
					</nav>
				<?php elseif ( 'programme' === $filter && $progs ) : ?>
					<nav class="met-media__pills" aria-label="<?php echo esc_attr( $bar_label['programme'] ); ?>">
						<a class="met-media__pill" href="<?php echo esc_url( $link( array( 'met_prog' => '' ) ) ); ?>"<?php echo '' === $prog ? ' aria-current="true"' : ''; ?>><?php esc_html_e( 'All', 'met-hello-child' ); ?></a>
						<?php foreach ( $progs as $slug => $term ) : ?>
							<a class="met-media__pill" href="<?php echo esc_url( $link( array( 'met_prog' => $slug ) ) ); ?>"<?php echo $slug === $prog ? ' aria-current="true"' : ''; ?>><?php echo esc_html( $term->name ); ?></a>
						<?php endforeach; ?>
					</nav>
				<?php else : ?>
					<span></span>
				<?php endif; ?>

				<?php if ( $search ) : ?>
					<form class="met-media__search" role="search" method="get" action="<?php echo esc_url( $page_url ); ?>">
						<label class="screen-reader-text" for="met-media-q-<?php echo esc_attr( (string) $page_id ); ?>"><?php esc_html_e( 'Search', 'met-hello-child' ); ?></label>
						<button type="submit" class="met-media__search-btn" aria-label="<?php esc_attr_e( 'Search', 'met-hello-child' ); ?>">
							<svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"></circle><path d="M20 20l-3.5-3.5"></path></svg>
						</button>
						<input type="search" id="met-media-q-<?php echo esc_attr( (string) $page_id ); ?>" name="met_q" value="<?php echo esc_attr( $q ); ?>" placeholder="<?php esc_attr_e( 'Search', 'met-hello-child' ); ?>" maxlength="80">
						<?php if ( '' !== $year ) : ?>
							<input type="hidden" name="met_year" value="<?php echo esc_attr( $year ); ?>">
						<?php endif; ?>
						<?php if ( '' !== $prog ) : ?>
							<input type="hidden" name="met_prog" value="<?php echo esc_attr( $prog ); ?>">
						<?php endif; ?>
					</form>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<?php
		if ( ! $query->have_posts() ) :
			$message = $is_filtered
				? ( 'year' === $filter ? __( 'No stories match. Try another word or year.', 'met-hello-child' ) : __( 'No stories match. Try another word or programme.', 'met-hello-child' ) )
				: ( '' !== $empty ? $empty : __( 'Nothing here yet. Please check back soon.', 'met-hello-child' ) );
			?>
			<p class="met-media__none" role="status">
				<?php echo esc_html( $message ); ?>
				<?php if ( $is_filtered ) : ?>
					<a href="<?php echo esc_url( $page_url ); ?>"><?php esc_html_e( 'Clear filters', 'met-hello-child' ); ?></a>
				<?php endif; ?>
			</p>
			<?php
		elseif ( 'stories' === $layout ) :
			met_hello_child_media_print_stories( $query, $paged, $filter );
		elseif ( 'notices' === $layout ) :
			met_hello_child_media_print_notices( $query );
		else :
			met_hello_child_media_print_releases( $query, $email );
		endif;

		$pager = met_hello_child_media_pager( $query, $paged, $link );
		if ( '' !== $pager ) {
			echo $pager; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from paginate_links(), escaped there.
		}

		if ( $more ) {
			met_hello_child_media_print_more();
		}
		?>
	</div>
	<?php
	wp_reset_postdata();

	return (string) ob_get_clean();
}

/**
 * The stories layout: a lead story on page 1, then a three column grid.
 *
 * @param WP_Query $query  Listing query.
 * @param int      $paged  Page number.
 * @param string   $filter The listing's filter attribute.
 * @return void
 */
function met_hello_child_media_print_stories( $query, $paged, $filter ) {
	$index = 0;
	$grid  = false;

	while ( $query->have_posts() ) :
		$query->the_post();
		$post_id = get_the_ID();
		$label   = met_hello_child_media_card_label( $post_id, $filter );
		$is_lead = ( 1 === $paged && 0 === $index );

		if ( $is_lead ) :
			$excerpt = trim( wp_trim_words( get_the_excerpt(), 32 ) );
			?>
			<a class="met-media__card met-media__lead" href="<?php echo esc_url( get_permalink() ); ?>">
				<?php echo met_hello_child_media_pic( $post_id, 'large', '(min-width: 1321px) 670px, (min-width: 1001px) 54vw, 94vw', true, 'met-media__pic--lead' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper. ?>
				<div class="met-media__lead-body">
					<span class="met-media__meta"><?php echo met_hello_child_media_meta_line( $post_id, $label ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper. ?></span>
					<h2 class="met-media__lead-title"><?php echo esc_html( get_the_title() ); ?></h2>
					<?php if ( '' !== $excerpt ) : ?>
						<span class="met-media__lead-text"><?php echo esc_html( $excerpt ); ?></span>
					<?php endif; ?>
					<span class="met-media__more-link"><?php esc_html_e( 'Read story', 'met-hello-child' ); ?> &rsaquo;</span>
				</div>
			</a>
			<?php
		else :
			if ( ! $grid ) {
				echo '<div class="met-media__grid">';
				$grid = true;
			}
			?>
			<a class="met-media__card met-media__tile" href="<?php echo esc_url( get_permalink() ); ?>">
				<?php echo met_hello_child_media_pic( $post_id, 'medium_large', '(min-width: 1321px) 395px, (min-width: 1001px) 30vw, (min-width: 681px) 46vw, 92vw' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper. ?>
				<span class="met-media__meta"><?php echo met_hello_child_media_meta_line( $post_id, $label ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper. ?></span>
				<h3 class="met-media__title"><?php echo esc_html( get_the_title() ); ?></h3>
			</a>
			<?php
		endif;

		++$index;
	endwhile;

	if ( $grid ) {
		echo '</div>';
	}
}

/**
 * The notices layout: a row per post with a date column, title, excerpt, thumbnail.
 *
 * @param WP_Query $query Listing query.
 * @return void
 */
function met_hello_child_media_print_notices( $query ) {
	echo '<div class="met-media__rows">';

	while ( $query->have_posts() ) :
		$query->the_post();
		$post_id  = get_the_ID();
		$greeting = has_category( 'wishes', $post_id );
		$excerpt  = trim( wp_trim_words( get_the_excerpt(), 34 ) );
		?>
		<a class="met-media__card met-media__row" href="<?php echo esc_url( get_permalink() ); ?>">
			<span class="met-media__when">
				<span class="met-media__day"><?php echo esc_html( get_the_date( 'j', $post_id ) ); ?></span>
				<span class="met-media__mon"><?php echo esc_html( get_the_date( 'F Y', $post_id ) ); ?></span>
			</span>
			<div class="met-media__rowtext">
				<?php if ( $greeting ) : ?>
					<span class="met-media__tag"><?php esc_html_e( 'Greeting', 'met-hello-child' ); ?></span>
				<?php endif; ?>
				<h2 class="met-media__rowtitle"><?php echo esc_html( get_the_title() ); ?></h2>
				<?php if ( '' !== $excerpt ) : ?>
					<span class="met-media__rowexcerpt"><?php echo esc_html( $excerpt ); ?></span>
				<?php endif; ?>
			</div>
			<?php echo met_hello_child_media_pic( $post_id, 'medium_large', '(min-width: 681px) 220px, 96px', false, 'met-media__pic--thumb' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper. ?>
		</a>
		<?php
	endwhile;

	echo '</div>';
}

/**
 * The releases layout: text rows grouped by year, with a "Media enquiries" card.
 *
 * @param WP_Query $query Listing query.
 * @param string   $email Contact address for the card, or ''.
 * @return void
 */
function met_hello_child_media_print_releases( $query, $email ) {
	$groups = array();

	while ( $query->have_posts() ) :
		$query->the_post();
		$post_id = get_the_ID();

		$groups[ get_the_date( 'Y', $post_id ) ][] = array(
			'url'   => get_permalink(),
			'title' => get_the_title(),
			'date'  => get_the_date( 'j F Y', $post_id ),
			'pdf'   => (bool) met_hello_child_media_details( $post_id )['pdf_url'],
		);
	endwhile;
	?>
	<div class="met-media__releases<?php echo '' === $email ? ' has-no-card' : ''; ?>">
		<div class="met-media__years">
			<?php foreach ( $groups as $year => $items ) : ?>
				<section class="met-media__year">
					<h2 class="met-media__yearhead"><?php echo esc_html( (string) $year ); ?></h2>
					<ul class="met-media__rel-list">
						<?php foreach ( $items as $item ) : ?>
							<li>
								<a class="met-media__card met-media__release" href="<?php echo esc_url( $item['url'] ); ?>">
									<span class="met-media__reldate"><?php echo esc_html( $item['date'] ); ?></span>
									<h3 class="met-media__reltitle">
										<?php echo esc_html( $item['title'] ); ?>
										<?php if ( $item['pdf'] ) : ?>
											<b class="met-media__pdf">PDF</b>
										<?php endif; ?>
									</h3>
									<svg class="met-media__arrow" aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"></path></svg>
								</a>
							</li>
						<?php endforeach; ?>
					</ul>
				</section>
			<?php endforeach; ?>
		</div>

		<?php if ( '' !== $email ) : ?>
			<aside class="met-media__contact">
				<h2><?php esc_html_e( 'Media enquiries', 'met-hello-child' ); ?></h2>
				<p><?php esc_html_e( 'For statements, interviews or photos, please contact us.', 'met-hello-child' ); ?></p>
				<p class="met-media__contact-mail"><?php echo esc_html( $email ); ?></p>
				<a class="met-media__contact-btn" href="<?php echo esc_url( 'mailto:' . $email ); ?>"><?php esc_html_e( 'Send email', 'met-hello-child' ); ?></a>
			</aside>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Numbered pages with Previous and Next, keeping the current filters.
 *
 * @param WP_Query $query  Listing query.
 * @param int      $paged  Current page.
 * @param callable $link   Link builder from the renderer.
 * @return string Markup, or '' when there is one page.
 */
function met_hello_child_media_pager( $query, $paged, $link ) {
	$total = (int) $query->max_num_pages;
	if ( $total < 2 ) {
		return '';
	}

	$base   = $link( array() );
	$format = ( false === strpos( $base, '?' ) ? '?' : '&' ) . 'met_pg=%#%';

	$items = paginate_links(
		array(
			'base'      => $base . '%_%',
			'format'    => $format,
			'total'     => $total,
			'current'   => min( $paged, $total ),
			'mid_size'  => 1,
			'end_size'  => 1,
			'prev_text' => '&lsaquo; ' . __( 'Previous', 'met-hello-child' ),
			'next_text' => __( 'Next', 'met-hello-child' ) . ' &rsaquo;',
			'type'      => 'array',
		)
	);

	if ( ! is_array( $items ) || ! $items ) {
		return '';
	}

	$html = '<nav class="met-media__pager" aria-label="' . esc_attr__( 'Pages', 'met-hello-child' ) . '"><ul>';
	foreach ( $items as $item ) {
		$html .= '<li>' . $item . '</li>';
	}

	return $html . '</ul></nav>';
}

/**
 * The "More in Media" tiles, built from the header menu.
 *
 * @return void
 */
function met_hello_child_media_print_more() {
	$more = met_hello_child_media_more_items();
	if ( ! $more['items'] ) {
		return;
	}

	$heading = '' !== $more['title']
		/* translators: %s: section name from the menu, for example Media. */
		? sprintf( __( 'More in %s', 'met-hello-child' ), $more['title'] )
		: __( 'More', 'met-hello-child' );
	?>
	<section class="met-media__moresec">
		<h2><?php echo esc_html( $heading ); ?></h2>
		<div class="met-media__moregrid">
			<?php foreach ( $more['items'] as $item ) : ?>
				<a class="met-media__moretile" href="<?php echo esc_url( $item['url'] ); ?>">
					<span class="met-media__moretitle"><?php echo esc_html( $item['title'] ); ?> &rsaquo;</span>
					<?php if ( '' !== $item['text'] ) : ?>
						<span class="met-media__moretext"><?php echo esc_html( $item['text'] ); ?></span>
					<?php endif; ?>
				</a>
			<?php endforeach; ?>
		</div>
	</section>
	<?php
}
