<?php
/**
 * The template for an album post: a hero, the photo grid, the viewer, and more
 * albums.
 *
 * Chosen by met_hello_child_album_template() in inc/gallery.php, for gallery posts
 * that have photos in the media library or are old Elementor albums with an
 * external link. Every other post keeps single.php. See DECISIONS D51.
 *
 * @package MetHelloElementorChild
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

get_header();

while ( have_posts() ) :
	the_post();

	$met_post_id     = get_the_ID();
	$met_title       = get_the_title();
	$met_album       = met_hello_child_get_album( $met_post_id );
	$met_photos      = $met_album['photos'];
	$met_total       = $met_album['photo_count'];
	$met_gallery_url = met_hello_child_page_url( 'gallery' );
	$met_permalink   = get_permalink();
	$met_text        = met_hello_child_album_text( $met_post_id );
	$met_more        = met_hello_child_get_nearest_albums( $met_post_id, 3 );

	/* translators: 1: photo number, 2: number of photos. */
	$met_photo_label = __( 'Photo %1$d of %2$d', 'met-hello-child' );

	// How the grid is laid out. Every photo is 3:2. The last row may be part filled,
	// aligned left. Desktop: 1 to 4 photos use that many columns, 6 uses 3, 8 uses 4,
	// and every other count from 5 up has a 2x2 lead photo. Phone: 2 columns, and from
	// 3 photos a full width lead photo. See assets/css/album.css.
	$met_lead_m = $met_total >= 3;
	$met_lead_d = $met_total >= 5 && ! in_array( $met_total, array( 6, 8 ), true );
	if ( $met_total <= 4 ) {
		$met_size = 'n' . $met_total;
	} else {
		$met_size = 6 === $met_total ? 'n6' : 'many';
	}
	$met_grid = 'met-photos met-photos--' . $met_size;
	if ( $met_lead_m ) {
		$met_grid .= ' has-lead-m';
	}
	if ( $met_lead_d ) {
		$met_grid .= ' has-lead-d';
	}
	// On phone, an odd last photo spans both columns, and two rows so it stays 3:2.
	$met_last_wide = $met_lead_m && 1 === ( $met_total - 1 ) % 2;
	?>

	<main id="content" <?php post_class( $met_total > 0 ? 'site-main met-view met-album' : 'site-main met-view met-album met-album--cover' ); ?>>
		<script>(function(r){r.className+=' is-js';setTimeout(function(){if(!r.hasAttribute('data-ready')){r.className=r.className.replace(' is-js','');}},3000);})(document.currentScript.parentNode);</script>

		<header class="met-album-hero">
			<div class="container met-album-hero__inner">
				<a class="met-album-hero__back" href="<?php echo esc_url( $met_gallery_url ); ?>">
					<?php echo met_hello_child_gallery_icon( 'back' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trusted static SVG. ?>
					<?php esc_html_e( 'All albums', 'met-hello-child' ); ?>
				</a>
				<h1 class="met-album-hero__title"><?php echo esc_html( $met_title ); ?></h1>
				<div class="met-album-hero__row">
					<p class="met-album-hero__meta">
						<?php
						$met_meta = array();
						if ( '' !== $met_album['date_label'] ) {
							$met_meta[] = $met_album['date_label'];
						}
						if ( '' !== $met_album['venue'] ) {
							$met_meta[] = $met_album['venue'];
						}
						if ( $met_total > 0 ) {
							$met_meta[] = sprintf(
								/* translators: %s: number of photos. */
								_n( '%s photo', '%s photos', $met_total, 'met-hello-child' ),
								number_format_i18n( $met_total )
							);
						}
						foreach ( $met_meta as $met_index => $met_part ) {
							if ( $met_index > 0 ) {
								echo '<span class="met-album-hero__sep" aria-hidden="true">&middot;</span>';
							}
							echo '<span>' . esc_html( $met_part ) . '</span>';
						}
						?>
					</p>
					<div class="met-album-actions" data-album-actions data-url="<?php echo esc_url( $met_permalink ); ?>" data-title="<?php echo esc_attr( $met_title ); ?>" data-copied="<?php esc_attr_e( 'Copied', 'met-hello-child' ); ?>">
						<button type="button" class="met-album-btn" data-copy>
							<?php echo met_hello_child_gallery_icon( 'copy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trusted static SVG. ?>
							<span data-copy-label><?php esc_html_e( 'Copy link', 'met-hello-child' ); ?></span>
						</button>
						<span class="met-album-share">
							<button type="button" class="met-album-btn" data-share aria-expanded="false">
								<?php echo met_hello_child_gallery_icon( 'share' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trusted static SVG. ?>
								<?php esc_html_e( 'Share', 'met-hello-child' ); ?>
							</button>
							<span class="met-album-sharemenu" data-sharemenu>
								<?php foreach ( met_hello_child_get_share_links( $met_permalink, $met_title ) as $met_share ) : ?>
									<a href="<?php echo esc_url( $met_share['url'] ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr( $met_share['label'] ); ?>">
										<?php echo met_hello_child_social_icon( $met_share['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trusted static SVG. ?>
									</a>
								<?php endforeach; ?>
							</span>
						</span>
					</div>
				</div>
			</div>
		</header>

		<?php if ( $met_total > 0 ) : ?>
			<section class="met-album__photos" aria-label="<?php esc_attr_e( 'Photos', 'met-hello-child' ); ?>" data-album-photos data-title="<?php echo esc_attr( $met_title ); ?>" data-t-photo="<?php echo esc_attr( $met_photo_label ); ?>" data-t-close="<?php echo esc_attr__( 'Close', 'met-hello-child' ); ?>" data-t-prev="<?php echo esc_attr__( 'Previous photo', 'met-hello-child' ); ?>" data-t-next="<?php echo esc_attr__( 'Next photo', 'met-hello-child' ); ?>" data-t-viewer="<?php echo esc_attr__( 'Photo viewer', 'met-hello-child' ); ?>" data-more-d="<?php echo $met_total > 21 ? '1' : '0'; ?>" data-more-m="<?php echo $met_total > 11 ? '1' : '0'; ?>">
				<div class="container">
					<div class="met-photos-wrap">
						<ul class="<?php echo esc_attr( $met_grid ); ?>">
							<?php
							foreach ( $met_photos as $met_index => $met_id ) :
								$met_alt = trim( (string) get_post_meta( $met_id, '_wp_attachment_image_alt', true ) );
								if ( '' === $met_alt ) {
									/* translators: 1: album title, 2: photo number. */
									$met_alt = sprintf( __( '%1$s, photo %2$d', 'met-hello-child' ), $met_title, $met_index + 1 );
								}
								$met_li = 'met-photos__item';
								if ( $met_last_wide && $met_index === $met_total - 1 ) {
									$met_li .= ' is-m2';
								}
								$met_data = '';
								if ( $met_index >= 21 ) {
									$met_data .= ' data-xd';
								}
								if ( $met_index >= 11 ) {
									$met_data .= ' data-xm';
								}
								$met_is_lead = ( 0 === $met_index );
								?>
								<li class="<?php echo esc_attr( $met_li ); ?>"<?php echo $met_data; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static attribute names built above. ?> data-reveal>
									<a class="met-photos__link" href="<?php echo esc_url( (string) wp_get_attachment_url( $met_id ) ); ?>" data-photo data-view="<?php echo esc_url( (string) wp_get_attachment_image_url( $met_id, '1536x1536' ) ); ?>" data-thumb="<?php echo esc_url( (string) wp_get_attachment_image_url( $met_id, 'thumbnail' ) ); ?>" data-alt="<?php echo esc_attr( $met_alt ); ?>">
										<?php
										echo wp_get_attachment_image( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core escapes it.
											$met_id,
											'medium_large',
											false,
											array(
												'alt'      => $met_alt,
												'loading'  => $met_index < 4 ? 'eager' : 'lazy',
												'decoding' => 'async',
												'sizes'    => $met_is_lead ? '(min-width: 700px) 50vw, 100vw' : '(min-width: 700px) 25vw, 50vw',
											)
										);
										?>
									</a>
								</li>
							<?php endforeach; ?>
						</ul>
					</div>
					<?php if ( $met_total > 11 ) : ?>
						<div class="met-album__showall">
							<button type="button" class="met-gallery__btn" data-show-all>
								<?php
								/* translators: %s: number of photos. */
								echo esc_html( sprintf( __( 'Show all %s photos', 'met-hello-child' ), number_format_i18n( $met_total ) ) );
								?>
							</button>
						</div>
					<?php endif; ?>
				</div>
			</section>
		<?php elseif ( has_post_thumbnail() ) : ?>
			<section class="met-album__cover">
				<div class="container">
					<figure class="met-album__coverframe" data-reveal>
						<?php
						echo wp_get_attachment_image( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core escapes it.
							get_post_thumbnail_id(),
							'large',
							false,
							array(
								'alt'      => $met_title,
								'decoding' => 'async',
								'sizes'    => '(min-width: 1320px) 1280px, 100vw',
							)
						);
						?>
					</figure>
				</div>
			</section>
		<?php endif; ?>

		<?php if ( '' !== $met_album['url'] ) : ?>
			<div class="met-album__external">
				<div class="container">
					<div class="met-album__narrow">
					<a class="met-album__fb" href="<?php echo esc_url( $met_album['url'] ); ?>" target="_blank" rel="noopener noreferrer">
						<?php echo esc_html( met_hello_child_album_button_label( $met_album['url'] ) ); ?>
						<?php echo met_hello_child_gallery_icon( 'link' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trusted static SVG. ?>
						<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'met-hello-child' ); ?></span>
					</a>
					</div>
				</div>
			</div>
		<?php endif; ?>

		<?php if ( '' !== $met_text ) : ?>
			<section class="met-album__text">
				<div class="container">
					<div class="met-album__narrow">
						<div class="met-album__prose">
							<?php echo wp_kses_post( $met_text ); ?>
						</div>
					</div>
				</div>
			</section>
		<?php endif; ?>

		<?php if ( $met_more ) : ?>
			<section class="met-album__more" aria-labelledby="met-more-title">
				<div class="container">
					<h2 class="met-album__moretitle" id="met-more-title" data-reveal><?php esc_html_e( 'More albums', 'met-hello-child' ); ?></h2>
					<ul class="met-gallery__grid met-album__moregrid">
						<?php
						foreach ( $met_more as $met_more_item ) {
							get_template_part(
								'template-parts/gallery-card',
								null,
								array(
									'item'    => $met_more_item,
									'variant' => 'more',
									'reveal'  => true,
								)
							);
						}
						?>
					</ul>
				</div>
			</section>
		<?php endif; ?>
	</main>

	<?php
endwhile;

get_footer();
