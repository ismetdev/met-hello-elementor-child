<?php
/**
 * Template Name: Legal document
 *
 * Long legal text (privacy policy, personal data notice, terms of use): a
 * petrol hero, a sticky tab bar to the sibling documents, an "On this page"
 * list built from the H2 headings, and the Page's own block editor content.
 * Assigned per Page, so no existing Page changes. See D57 and inc/legal.php.
 *
 * @package MetHelloElementorChild
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

while ( have_posts() ) :
	the_post();

	// What the_content() prints, kept in a variable so the headings can get ids
	// and the "On this page" list can be built before anything is output.
	$met_legal_html = apply_filters( 'the_content', get_the_content() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
	$met_legal_html = str_replace( ']]>', ']]&gt;', $met_legal_html );
	$met_legal      = met_hello_child_legal_prepare_content( $met_legal_html );
	$met_legal_toc  = $met_legal['toc'];
	$met_legal_docs = met_hello_child_legal_documents();
	$met_legal_date = met_hello_child_legal_updated_text( get_the_ID() );
	$met_legal_sub  = trim( (string) get_post_field( 'post_excerpt', get_the_ID() ) );
	$met_legal_cur  = get_the_ID();
	?>

	<main id="content" class="met-legal<?php echo $met_legal_toc ? '' : ' met-legal--no-toc'; ?>">

		<div class="met-view met-page-hero met-page-hero--standard">
			<header class="met-hero">
				<div class="container met-hero__inner">
					<div class="met-hero__eyebrow">
						<span class="eyebrow eyebrow--on-dark"><?php esc_html_e( 'Governance', 'met-hello-child' ); ?></span>
					</div>

					<h1 class="met-hero__title"><?php the_title(); ?></h1>

					<?php if ( '' !== $met_legal_sub ) : ?>
						<div class="met-hero__desc"><?php echo esc_html( $met_legal_sub ); ?></div>
					<?php endif; ?>

					<p class="met-hero__meta met-legal__meta">
						<?php if ( '' !== $met_legal_date ) : ?>
							<span>
								<?php
								/* translators: %s: date, for example 6 July 2026. */
								printf( esc_html__( 'Last updated %s', 'met-hello-child' ), esc_html( $met_legal_date ) );
								?>
							</span>
							<span class="met-hero__meta-sep" aria-hidden="true"></span>
						<?php endif; ?>
						<span>
							<?php
							/* translators: %d: reading time in minutes. */
							printf( esc_html__( '%d min read', 'met-hello-child' ), (int) $met_legal['minutes'] );
							?>
						</span>
					</p>
				</div>
			</header>
		</div>

		<div class="met-legal__bar">
			<div class="met-legal__bar-inner">
				<?php if ( count( $met_legal_docs ) > 1 ) : ?>
					<nav class="met-legal__tabs" aria-label="<?php esc_attr_e( 'Legal documents', 'met-hello-child' ); ?>">
						<?php foreach ( $met_legal_docs as $met_legal_doc ) : ?>
							<a href="<?php echo esc_url( $met_legal_doc['url'] ); ?>"<?php echo $met_legal_doc['id'] === $met_legal_cur ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $met_legal_doc['label'] ); ?></a>
						<?php endforeach; ?>
					</nav>
				<?php else : ?>
					<span></span>
				<?php endif; ?>

				<button type="button" class="met-legal__print" hidden><?php esc_html_e( 'Print or save as PDF', 'met-hello-child' ); ?></button>
			</div>
			<div class="met-legal__prog" aria-hidden="true"></div>
		</div>

		<div class="met-legal__layout">

			<?php if ( $met_legal_toc ) : ?>
				<aside class="met-legal__toc" aria-label="<?php esc_attr_e( 'On this page', 'met-hello-child' ); ?>">
					<p class="met-legal__toc-h"><?php esc_html_e( 'On this page', 'met-hello-child' ); ?></p>
					<ul>
						<?php foreach ( $met_legal_toc as $met_legal_item ) : ?>
							<li><a href="#<?php echo esc_attr( $met_legal_item['id'] ); ?>"><?php echo esc_html( $met_legal_item['text'] ); ?></a></li>
						<?php endforeach; ?>
					</ul>
				</aside>
			<?php endif; ?>

			<article class="met-legal__article">

				<?php if ( $met_legal_toc ) : ?>
					<details class="met-legal__mtoc">
						<summary><?php esc_html_e( 'On this page', 'met-hello-child' ); ?></summary>
						<nav aria-label="<?php esc_attr_e( 'On this page', 'met-hello-child' ); ?>">
							<?php foreach ( $met_legal_toc as $met_legal_item ) : ?>
								<a href="#<?php echo esc_attr( $met_legal_item['id'] ); ?>"><?php echo esc_html( $met_legal_item['text'] ); ?></a>
							<?php endforeach; ?>
						</nav>
					</details>
				<?php endif; ?>

				<div class="met-legal__body">
					<?php echo $met_legal['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the_content output, same as core. ?>
					<?php wp_link_pages(); ?>
				</div>

			</article>

		</div>

	</main>

	<?php
endwhile;

get_footer();
