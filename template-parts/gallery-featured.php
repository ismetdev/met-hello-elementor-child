<?php
/**
 * The featured album block above the gallery grid. One link to the album post.
 *
 * @package MetHelloElementorChild
 *
 * @var array{item:array<string,mixed>} $args Passed by get_template_part().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$met_item  = $args['item'];
$met_album = $met_item['album'];

$met_img = met_hello_child_album_image(
	$met_item['thumb_id'],
	'large',
	array(
		'alt'           => '',
		'loading'       => 'eager',
		'fetchpriority' => 'high',
		'decoding'      => 'async',
		'sizes'         => '(min-width: 1320px) 700px, (min-width: 900px) 55vw, 100vw',
	)
);
?>
<a class="met-gfeat" href="<?php echo esc_url( $met_item['url'] ); ?>" data-gallery-feature data-reveal data-delay="120">
	<span class="met-gfeat__media">
		<?php if ( '' !== $met_img ) : ?>
			<?php echo $met_img; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_get_attachment_image() escapes its output. ?>
		<?php else : ?>
			<span class="met-gcard__fallback" aria-hidden="true"></span>
		<?php endif; ?>
	</span>
	<span class="met-gfeat__body">
		<span class="met-gfeat__eyebrow"><?php esc_html_e( 'Featured album', 'met-hello-child' ); ?></span>
		<h2 class="met-gfeat__title"><?php echo esc_html( $met_item['title'] ); ?></h2>
		<?php if ( '' !== $met_album['date_label'] ) : ?>
			<span class="met-gfeat__line"><?php echo esc_html( $met_album['date_label'] ); ?></span>
		<?php endif; ?>
		<?php if ( '' !== $met_album['venue'] ) : ?>
			<span class="met-gfeat__line"><?php echo esc_html( $met_album['venue'] ); ?></span>
		<?php endif; ?>
		<span class="met-gfeat__btn"><?php esc_html_e( 'View album', 'met-hello-child' ); ?></span>
	</span>
</a>
