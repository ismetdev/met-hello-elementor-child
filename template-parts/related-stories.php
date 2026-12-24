<?php
/**
 * "Related stories": up to 3 cards under a post (single.php). The whole card is one
 * link, so the image has an empty alt: the title is in the same link.
 *
 * @package MetHelloElementorChild
 *
 * @var array{items:array<int,array<string,mixed>>} $args Passed by get_template_part().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $args['items'] ) ) {
	return;
}
?>
<section class="met-related" aria-labelledby="met-related-title">
	<div class="container">
		<h2 class="met-related__title" id="met-related-title"><?php esc_html_e( 'Related stories', 'met-hello-child' ); ?></h2>
		<ul class="met-related__list">
			<?php foreach ( $args['items'] as $met_story ) : ?>
				<li class="met-related__item">
					<a class="met-rcard" href="<?php echo esc_url( $met_story['url'] ); ?>">
						<span class="met-rcard__media">
							<?php
							echo wp_get_attachment_image( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core escapes its output.
								$met_story['thumb'],
								'medium_large',
								false,
								array(
									'alt'      => '',
									'loading'  => 'lazy',
									'decoding' => 'async',
									'sizes'    => '(min-width: 1321px) 384px, (min-width: 1001px) calc((100vw - 88px) / 3), (min-width: 601px) calc((100vw - 80px) / 3), 120px',
								)
							);
							?>
						</span>
						<span class="met-rcard__body">
							<h3 class="met-rcard__title"><?php echo esc_html( $met_story['title'] ); ?></h3>
							<span class="met-rcard__meta">
								<?php if ( '' !== $met_story['cat'] ) : ?>
									<span class="met-rcard__cat"><?php echo esc_html( $met_story['cat'] ); ?></span>
								<?php endif; ?>
								<span class="met-rcard__date"><?php echo esc_html( $met_story['date'] ); ?></span>
							</span>
						</span>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
</section>
