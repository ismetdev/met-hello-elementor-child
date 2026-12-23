<?php
/**
 * One album card, for the gallery grid and for "More albums" on an album page.
 *
 * The whole card is one link to the album post, never straight to Facebook (D46).
 * It uses no loop globals: everything comes in through $args.
 *
 * @package MetHelloElementorChild
 *
 * @var array{item:array<string,mixed>,is_dup?:bool,is_extra?:bool,variant?:string,reveal?:bool} $args Passed by get_template_part().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$met_item    = $args['item'];
$met_album   = $met_item['album'];
$met_variant = isset( $args['variant'] ) ? $args['variant'] : 'grid';
$met_chip    = met_hello_child_album_chip( $met_album );

$met_li_class = 'met-gallery__item';
if ( ! empty( $args['is_extra'] ) ) {
	$met_li_class .= ' is-extra';
}
if ( 'more' === $met_variant ) {
	$met_li_class .= ' met-gallery__item--more';
}

$met_img = met_hello_child_album_image(
	$met_item['thumb_id'],
	'medium_large',
	array(
		'alt'      => '',
		'loading'  => 'lazy',
		'decoding' => 'async',
		'sizes'    => 'more' === $met_variant ? '(min-width: 900px) 410px, (min-width: 700px) 30vw, 92vw' : '(min-width: 1320px) 410px, (min-width: 900px) 30vw, 46vw',
	)
);
?>
<li class="<?php echo esc_attr( $met_li_class ); ?>"
	<?php echo empty( $args['reveal'] ) ? '' : 'data-reveal'; ?>
	data-year="<?php echo esc_attr( $met_item['year'] ); ?>"
	data-id="<?php echo esc_attr( (string) $met_item['id'] ); ?>"
	<?php echo empty( $args['is_dup'] ) ? '' : 'data-dup="1" hidden'; ?>>
	<a class="met-gcard" href="<?php echo esc_url( $met_item['url'] ); ?>">
		<span class="met-gcard__media">
			<?php if ( '' !== $met_img ) : ?>
				<?php echo $met_img; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_get_attachment_image() escapes its output. ?>
			<?php else : ?>
				<span class="met-gcard__fallback" aria-hidden="true"></span>
			<?php endif; ?>
			<?php if ( $met_chip && 'grid' === $met_variant ) : ?>
				<span class="met-gcard__chip">
					<?php echo met_hello_child_gallery_icon( 'photos' === $met_chip['type'] ? 'photos' : 'link' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trusted static SVG. ?>
					<?php echo esc_html( $met_chip['label'] ); ?>
				</span>
			<?php endif; ?>
		</span>
		<h3 class="met-gcard__title"><?php echo esc_html( $met_item['title'] ); ?></h3>
		<span class="met-gcard__meta">
			<?php if ( '' !== $met_album['date_label'] ) : ?>
				<span class="met-gcard__date"><?php echo esc_html( $met_album['date_label'] ); ?></span>
			<?php endif; ?>
			<?php if ( 'more' === $met_variant ) : ?>
				<?php if ( $met_chip ) : ?>
					<span class="met-gcard__count"><?php echo esc_html( $met_chip['label'] ); ?></span>
				<?php endif; ?>
			<?php elseif ( '' !== $met_album['venue'] ) : ?>
				<span class="met-gcard__venue"><?php echo esc_html( $met_album['venue'] ); ?></span>
			<?php endif; ?>
		</span>
	</a>
</li>
