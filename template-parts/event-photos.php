<?php
/**
 * "Event photos": the photo section under the article of an event in the Gallery.
 *
 * Nine photos show first, the first one at 2x2. "Show all N photos" opens the rest.
 * Up to 9 photos use the album page grid rules. The viewer is the album page's
 * (assets/js/album.js). See DECISIONS D52 and assets/css/single-event.css.
 *
 * @package MetHelloElementorChild
 *
 * Args: post_id (int), title (string).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$met_args   = wp_parse_args(
	isset( $args ) ? $args : array(),
	array(
		'post_id' => 0,
		'title'   => '',
	)
);
$met_title  = (string) $met_args['title'];
$met_album  = met_hello_child_get_album( (int) $met_args['post_id'] );
$met_photos = $met_album['photos'];
$met_total  = $met_album['photo_count'];
if ( $met_total < 1 ) {
	return;
}

/* translators: 1: photo number, 2: number of photos. */
$met_photo_label = __( 'Photo %1$d of %2$d', 'met-hello-child' );
$met_closed      = 9;

// Grid rules are the album page's: 1 to 4 photos use that many columns, 6 uses 3,
// and every other count from 5 up has a 2x2 lead photo. Phone: a full width lead
// photo from 3 photos. The columns per screen size are set in single-event.css.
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
$met_last_wide = $met_lead_m && 1 === ( $met_total - 1 ) % 2;
$met_more      = $met_total > $met_closed;
?>
<section class="met-album met-evphotos" aria-labelledby="met-evphotos-title">
	<script>(function(r){r.className+=' is-js';setTimeout(function(){if(!r.hasAttribute('data-ready')){r.className=r.className.replace(' is-js','');}},3000);})(document.currentScript.parentNode);</script>
	<div class="container">
		<div class="met-evphotos__head">
			<h2 class="met-evphotos__title" id="met-evphotos-title"><?php esc_html_e( 'Event photos', 'met-hello-child' ); ?></h2>
			<p class="met-evphotos__count">
				<?php
				/* translators: %s: number of photos. */
				echo esc_html( sprintf( _n( '%s photo', '%s photos', $met_total, 'met-hello-child' ), number_format_i18n( $met_total ) ) );
				?>
			</p>
		</div>
		<div data-album-photos data-title="<?php echo esc_attr( $met_title ); ?>" data-t-photo="<?php echo esc_attr( $met_photo_label ); ?>" data-t-close="<?php echo esc_attr__( 'Close', 'met-hello-child' ); ?>" data-t-prev="<?php echo esc_attr__( 'Previous photo', 'met-hello-child' ); ?>" data-t-next="<?php echo esc_attr__( 'Next photo', 'met-hello-child' ); ?>" data-t-viewer="<?php echo esc_attr__( 'Photo viewer', 'met-hello-child' ); ?>" data-more-d="<?php echo $met_more ? '1' : '0'; ?>" data-more-m="<?php echo $met_more ? '1' : '0'; ?>">
			<div class="met-photos-wrap">
				<ul class="<?php echo esc_attr( $met_grid ); ?>">
					<?php
					foreach ( $met_photos as $met_index => $met_id ) :
						$met_alt = trim( (string) get_post_meta( $met_id, '_wp_attachment_image_alt', true ) );
						if ( '' === $met_alt ) {
							/* translators: 1: post title, 2: photo number. */
							$met_alt = sprintf( __( '%1$s, photo %2$d', 'met-hello-child' ), $met_title, $met_index + 1 );
						}
						$met_li = 'met-photos__item';
						if ( $met_last_wide && $met_index === $met_total - 1 ) {
							$met_li .= ' is-m2';
						}
						$met_data = $met_index >= $met_closed ? ' data-xd data-xm' : '';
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
										'loading'  => 'lazy',
										'decoding' => 'async',
										'sizes'    => 0 === $met_index ? '(min-width: 1001px) 640px, (min-width: 600px) 66vw, 100vw' : '(min-width: 1001px) 320px, (min-width: 600px) 33vw, 50vw',
									)
								);
								?>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
			<?php if ( $met_more ) : ?>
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
	</div>
</section>
