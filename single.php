<?php
/**
 * The template for displaying single blog Posts.
 *
 * Applies to native WordPress Posts only. MetCPT singles are rendered by the
 * MetCPT plugin's own templates and never reach this file. The header and footer
 * come from get_header() / get_footer(), which on this site are produced by the
 * Elementor Theme Builder, so no header or footer markup is hardcoded here.
 *
 * @package MetHelloElementorChild
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

get_header();

while ( have_posts() ) :
	the_post();

	$met_post_id      = get_the_ID();
	$met_primary_term = met_hello_child_get_primary_term();
	$met_reading_time = met_hello_child_reading_time();
	$met_permalink    = get_permalink();
	$met_title        = get_the_title();
	$met_author_url   = get_author_posts_url( (int) get_the_author_meta( 'ID' ) );

	// Back button points to the post's category archive; falls back to the
	// filterable Newsroom URL only when the post has no category.
	$met_term_link  = $met_primary_term ? get_term_link( $met_primary_term ) : '';
	$met_is_gallery = has_term( met_hello_child_gallery_slug(), 'category' );
	if ( $met_is_gallery ) {
		// A gallery post goes back to the Gallery page, not the category archive.
		$met_back_url   = met_hello_child_page_url( 'gallery' );
		$met_back_label = __( 'Back to Gallery', 'met-hello-child' );
	} elseif ( $met_primary_term && ! is_wp_error( $met_term_link ) ) {
		$met_back_url = $met_term_link;
		/* translators: %s: category name. */
		$met_back_label = sprintf( __( 'Back to %s', 'met-hello-child' ), $met_primary_term->name );
	} else {
		$met_back_url   = met_hello_child_back_link_url();
		$met_back_label = __( 'Back to Newsroom', 'met-hello-child' );
	}

	// Event details, label and byline wording. Facts show only when filled in.
	$met_is_event = met_hello_child_is_event_post( $met_post_id );
	$met_event    = $met_is_event ? met_hello_child_get_event_facts( $met_post_id ) : array(
		'date'  => '',
		'facts' => array(),
	);
	$met_status   = $met_is_event ? met_hello_child_event_status( $met_event['date'] ) : '';
	if ( 'past' === $met_status ) {
		$met_label     = __( 'Past event', 'met-hello-child' );
		$met_by_prefix = __( 'Event report by', 'met-hello-child' );
	} elseif ( 'upcoming' === $met_status ) {
		$met_label     = __( 'Upcoming event', 'met-hello-child' );
		$met_by_prefix = __( 'Posted by', 'met-hello-child' );
	} else {
		$met_label     = $met_primary_term ? $met_primary_term->name : __( 'Newsroom', 'met-hello-child' );
		$met_by_prefix = __( 'Posted by', 'met-hello-child' );
	}
	$met_updated = met_hello_child_updated_date( $met_post_id );

	// The one featured image. It is shown in the hero only, never twice.
	$met_thumb_id   = has_post_thumbnail() ? (int) get_post_thumbnail_id() : 0;
	$met_hero_image = '';
	if ( $met_thumb_id ) {
		$met_thumb_alt = trim( (string) get_post_meta( $met_thumb_id, '_wp_attachment_image_alt', true ) );
		if ( '' === $met_thumb_alt ) {
			$met_thumb_alt = $met_title;
		}
		$met_hero_image = met_hello_child_hero_image( $met_thumb_id, $met_thumb_alt );
	}

	$met_has_photos = met_hello_child_has_event_photos( $met_post_id );

	// Render the article first, so the captions of removed repeats of the featured image
	// are known when the hero is printed.
	//
	// Once the first build has run, our "Related stories" replace the plugin's block: it is
	// taken off the content for this request, even when our section is hidden. Until then
	// the plugin's block stays, moved under the photos when there are any.
	$met_taken   = met_hello_child_related_take_over();
	$met_related = ( ! $met_taken && $met_has_photos ) ? met_hello_child_detach_related_posts() : null;

	// Remove repeats of the featured image and title while the content renders, and do not
	// print the MetCPT summary box a second time (the facts are in the hero).
	met_hello_child_dedupe_start( '' !== $met_hero_image ? $met_thumb_id : 0, (string) get_post_field( 'post_content', $met_post_id ) );
	ob_start();
	met_hello_child_without_metcpt_summary( 'the_content' );
	$met_content = ob_get_clean();
	met_hello_child_dedupe_stop();
	$met_captions = met_hello_child_dedupe_captions();

	if ( $met_related ) {
		met_hello_child_restore_related_posts( $met_related );
	}
	?>

	<main id="content" <?php post_class( 'site-main met-view met-single' ); ?>>
		<article class="met-single__article">

			<!-- Post hero: the label, the title, one featured image and the event facts -->
			<header class="post-hero<?php echo '' !== $met_hero_image ? ' post-hero--media' : ''; ?>">
				<div class="container post-hero__inner">
					<div class="post-hero__head">
						<div class="post-hero__eyebrow">
							<?php if ( '' !== $met_status ) : ?>
								<span class="post-hero__label">
									<svg viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><rect x="4" y="5" width="16" height="16" rx="2" stroke="currentColor" stroke-width="1.7"/><path d="M4 9h16M8 3v4M16 3v4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
									<?php echo esc_html( $met_label ); ?>
								</span>
							<?php else : ?>
								<span class="eyebrow eyebrow--on-dark"><?php echo esc_html( $met_label ); ?></span>
							<?php endif; ?>
						</div>
						<?php the_title( '<h1 class="post-hero__title">', '</h1>' ); ?>
						<?php echo met_hello_child_media_hero_pdf( $met_post_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper. ?>
					</div>

					<?php if ( '' !== $met_hero_image ) : ?>
						<figure class="post-hero__media">
							<?php echo $met_hero_image; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped in met_hello_child_hero_image(). ?>
							<?php if ( $met_captions ) : ?>
								<figcaption class="post-hero__caption"><?php echo implode( '<br>', $met_captions ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- cleaned with wp_kses() in met_hello_child_caption_html(). ?></figcaption>
							<?php endif; ?>
						</figure>
					<?php endif; ?>

					<?php if ( $met_event['facts'] ) : ?>
						<dl class="post-facts" style="--facts:<?php echo (int) min( 4, count( $met_event['facts'] ) ); ?>">
							<?php foreach ( $met_event['facts'] as $met_fact ) : ?>
								<div class="post-facts__row">
									<dt><?php echo esc_html( $met_fact['label'] ); ?></dt>
									<dd><?php echo esc_html( $met_fact['value'] ); ?></dd>
								</div>
							<?php endforeach; ?>
						</dl>
					<?php endif; ?>
				</div>
			</header>

			<!-- Byline and article -->
			<div class="post-body">
				<div class="container">
					<div class="post-grid">
						<div class="post-byline">
							<div class="post-byline__text">
								<p class="post-byline__by"><?php echo esc_html( $met_by_prefix ); ?></p>
								<p class="post-byline__name"><a class="post-byline__author" href="<?php echo esc_url( $met_author_url ); ?>"><?php echo esc_html( get_the_author() ); ?></a></p>
								<p class="post-byline__date">
									<span class="post-byline__part">
										<?php
										/* translators: %s: publish date. */
										echo esc_html( sprintf( __( 'Posted %s', 'met-hello-child' ), get_the_date( 'j M Y' ) ) );
										?>
									</span>
									<span class="post-byline__part">
										<?php
										echo esc_html(
											sprintf(
												/* translators: %s: estimated reading time in minutes. */
												_n( '%s min read', '%s min read', $met_reading_time, 'met-hello-child' ),
												number_format_i18n( $met_reading_time )
											)
										);
										?>
									</span>
									<?php if ( '' !== $met_updated ) : ?>
										<span class="post-byline__part">
											<?php
											/* translators: %s: date of the last change by an editor. */
											echo esc_html( sprintf( __( 'Updated %s', 'met-hello-child' ), met_hello_child_album_format_date( $met_updated ) ) );
											?>
										</span>
									<?php endif; ?>
								</p>
							</div>
							<div class="post-byline__share" data-post-share data-url="<?php echo esc_url( $met_permalink ); ?>" data-copied="<?php esc_attr_e( 'Link copied', 'met-hello-child' ); ?>">
								<button type="button" class="post-sharebtn" data-share aria-expanded="false" aria-haspopup="true">
									<svg viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><path d="M12 15V4M12 4l-4 4M12 4l4 4M5 13v6h14v-6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
									<?php esc_html_e( 'Share', 'met-hello-child' ); ?>
								</button>
								<span class="post-sharemenu" data-sharemenu>
									<?php foreach ( met_hello_child_get_share_links( $met_permalink, $met_title ) as $met_share ) : ?>
										<a href="<?php echo esc_url( $met_share['url'] ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr( $met_share['label'] ); ?>">
											<?php
											// Trusted static SVG markup.
											echo met_hello_child_social_icon( $met_share['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
											?>
										</a>
									<?php endforeach; ?>
									<button type="button" class="post-sharemenu__copy" data-copy><span data-copy-label><?php esc_html_e( 'Copy link', 'met-hello-child' ); ?></span></button>
								</span>
							</div>
						</div>

						<div class="post-body__inner">
							<?php
							// Facebook album button, when the editor turned it on. See D46 and D52.
							$met_album_url    = met_hello_child_get_album_button_url( $met_post_id );
							$met_album_button = static function () use ( $met_album_url ) {
								if ( '' === $met_album_url ) {
									return;
								}
								?>
								<div class="post-album">
									<a class="post-album__link" href="<?php echo esc_url( $met_album_url ); ?>" target="_blank" rel="noopener noreferrer">
										<?php echo esc_html( met_hello_child_album_button_label( $met_album_url ) ); ?>
										<svg viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><path d="M7 17L17 7M17 7H9M17 7v8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
										<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'met-hello-child' ); ?></span>
									</a>
								</div>
								<?php
							};

	if ( $met_is_gallery ) {
		$met_album_button();
	}

							echo $met_content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the filtered post content.

							wp_link_pages(
								array(
									'before' => '<div class="post-body__pages">' . esc_html__( 'Pages:', 'met-hello-child' ),
									'after'  => '</div>',
								)
							);

	if ( ! $met_is_gallery ) {
		// Source link and PDF button, when the "Media details" fields are set (D58).
		echo met_hello_child_media_single_extras( $met_post_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper.
		$met_album_button();
	}
	?>
						</div>
					</div>
				</div>
			</div>

			<?php
			if ( $met_has_photos ) {
				get_template_part(
					'template-parts/event-photos',
					null,
					array(
						'post_id' => $met_post_id,
						'title'   => $met_title,
					)
				);
			}
			?>

			<?php
			if ( met_hello_child_related_ready() ) {
				$met_stories = met_hello_child_related_stories( $met_post_id );
				if ( $met_stories ) {
					get_template_part( 'template-parts/related-stories', null, array( 'items' => $met_stories ) );
				}
			}
			?>

			<?php if ( ! empty( $met_related ) ) : ?>
				<div class="post-body post-body--related">
					<div class="container">
						<?php echo met_hello_child_related_posts_html( $met_related ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the plugin's own markup. ?>
					</div>
				</div>
			<?php endif; ?>

			<div class="post-body post-body--end">
				<div class="container">
					<!-- Post end row -->
					<div class="post-end">
						<a class="post-back" href="<?php echo esc_url( $met_back_url ); ?>">
							<svg viewBox="0 0 22 12" fill="none" aria-hidden="true" focusable="false"><path d="M21 6H2M7 1L2 6l5 5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
							<?php echo esc_html( $met_back_label ); ?>
						</a>
						<div class="post-share">
							<span class="post-share__label"><?php echo esc_html__( 'Share', 'met-hello-child' ); ?></span>
							<?php foreach ( met_hello_child_get_share_links( $met_permalink, $met_title ) as $met_share ) : ?>
								<a href="<?php echo esc_url( $met_share['url'] ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr( $met_share['label'] ); ?>">
									<?php
									// Trusted static SVG markup.
									echo met_hello_child_social_icon( $met_share['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									?>
								</a>
							<?php endforeach; ?>
						</div>
					</div>
				</div>
			</div>

		</article>
	</main>

	<?php
endwhile;

get_footer();
