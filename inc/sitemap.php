<?php
/**
 * Sitemap page: the [met_sitemap] shortcode.
 *
 * Prints a search box and a list of links built from the menu assigned to the
 * "Sitemap page" menu location. Menu shape: a top level item is a section heading
 * (its URL is ignored), a child is a link, and a child that has its own children is
 * a group heading with those children as its links. See D55.
 *
 * @package MetHelloElementorChild
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the menu location the sitemap list is read from.
 *
 * @return void
 */
function met_hello_child_sitemap_register_menu() {
	register_nav_menu( 'met-sitemap', __( 'Sitemap page', 'met-hello-child' ) );
}
add_action( 'after_setup_theme', 'met_hello_child_sitemap_register_menu' );

/**
 * Whether the queried Page uses the [met_sitemap] shortcode.
 *
 * @return bool
 */
function met_hello_child_is_sitemap_page() {
	static $result = array();

	if ( ! is_singular() ) {
		return false;
	}

	$post_id = get_queried_object_id();
	if ( ! isset( $result[ $post_id ] ) ) {
		$result[ $post_id ] = met_hello_child_page_has_shortcode( 'met_sitemap' );
	}

	return $result[ $post_id ];
}

/**
 * Body class that marks the Sitemap page, so sitemap.css can line the hero text up
 * with the content for this page only.
 *
 * @param string[] $classes Body classes.
 * @return string[]
 */
function met_hello_child_sitemap_body_class( $classes ) {
	if ( met_hello_child_is_sitemap_page() ) {
		$classes[] = 'met-sitemap-page';
	}

	return $classes;
}
add_filter( 'body_class', 'met_hello_child_sitemap_body_class' );

/**
 * Load sitemap.css on the Sitemap page only.
 *
 * @return void
 */
function met_hello_child_sitemap_enqueue() {
	if ( ! met_hello_child_is_sitemap_page() ) {
		return;
	}

	wp_enqueue_style(
		'met-hello-child-sitemap',
		MET_HELLO_CHILD_URI . 'assets/css/sitemap.css',
		array( 'hello-elementor', 'hello-elementor-theme-style', 'met-hello-child-tokens' ),
		MET_HELLO_CHILD_VERSION
	);
}
add_action( 'wp_enqueue_scripts', 'met_hello_child_sitemap_enqueue' );

/**
 * Sector colour classes a menu item may carry, and the modifier each one gets.
 *
 * @return array<string, string>
 */
function met_hello_child_sitemap_tones() {
	return array(
		'met-sector-education'  => 'education',
		'met-sector-property'   => 'property',
		'met-sector-healthcare' => 'healthcare',
	);
}

/**
 * Whether a menu item may be shown. A link to a page or post is shown only when
 * that page or post is published.
 *
 * @param object $item Menu item.
 * @return bool
 */
function met_hello_child_sitemap_item_visible( $item ) {
	if ( '' === trim( (string) $item->title ) || '' === (string) $item->url ) {
		return false;
	}

	if ( 'post_type' === $item->type ) {
		return 'publish' === get_post_status( (int) $item->object_id );
	}

	return true;
}

/**
 * Read the assigned menu and return the sections to print.
 *
 * Each section: title, links (direct links), groups (title, tone, links). Items that
 * are hidden, and sections or groups left empty, are removed.
 *
 * @return array[]
 */
function met_hello_child_sitemap_sections() {
	$locations = get_nav_menu_locations();
	if ( empty( $locations['met-sitemap'] ) ) {
		return array();
	}

	$items = wp_get_nav_menu_items( $locations['met-sitemap'] );
	if ( empty( $items ) || ! is_array( $items ) ) {
		return array();
	}

	$children = array();
	foreach ( $items as $item ) {
		$children[ (int) $item->menu_item_parent ][] = $item;
	}

	$tones    = met_hello_child_sitemap_tones();
	$sections = array();

	foreach ( isset( $children[0] ) ? $children[0] : array() as $top ) {
		$links  = array();
		$groups = array();

		foreach ( isset( $children[ (int) $top->ID ] ) ? $children[ (int) $top->ID ] : array() as $child ) {
			$grand = isset( $children[ (int) $child->ID ] ) ? $children[ (int) $child->ID ] : array();

			if ( ! $grand ) {
				if ( met_hello_child_sitemap_item_visible( $child ) ) {
					$links[] = $child;
				}
				continue;
			}

			$group_links = array_values( array_filter( $grand, 'met_hello_child_sitemap_item_visible' ) );
			if ( ! $group_links ) {
				continue;
			}

			$tone = '';
			foreach ( (array) $child->classes as $class ) {
				if ( isset( $tones[ $class ] ) ) {
					$tone = $tones[ $class ];
					break;
				}
			}

			$groups[] = array(
				'title' => $child->title,
				'tone'  => $tone,
				'links' => $group_links,
			);
		}

		if ( ! $links && ! $groups ) {
			continue;
		}

		$sections[] = array(
			'title'  => $top->title,
			'links'  => $links,
			'groups' => $groups,
		);
	}

	return $sections;
}

/**
 * Print a list of links.
 *
 * @param object[] $links  Menu items.
 * @param string   $class_name Extra class on the <ul>.
 * @return void
 */
function met_hello_child_sitemap_list( $links, $class_name = '' ) {
	?>
	<ul class="met-sitemap__links <?php echo esc_attr( $class_name ); ?>">
		<?php foreach ( $links as $link ) : ?>
			<li><a class="met-sitemap__link" href="<?php echo esc_url( $link->url ); ?>"><span><?php echo esc_html( $link->title ); ?></span></a></li>
		<?php endforeach; ?>
	</ul>
	<?php
}

/**
 * [met_sitemap] shortcode.
 *
 * @return string
 */
function met_hello_child_sitemap_shortcode() {
	static $instance = 0;
	++$instance;

	$base     = 'met-sitemap-' . $instance;
	$sections = met_hello_child_sitemap_sections();

	ob_start();
	?>
	<div class="met-sitemap">
		<div class="met-sitemap__inner">

			<section class="met-sitemap__search" aria-labelledby="<?php echo esc_attr( $base ); ?>-search-title">
				<h2 class="met-sitemap__title" id="<?php echo esc_attr( $base ); ?>-search-title"><?php esc_html_e( 'Search the website', 'met-hello-child' ); ?></h2>
				<div class="met-sitemap__search-body">
					<form class="met-sitemap__form" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
						<label class="met-sitemap__sr" for="<?php echo esc_attr( $base ); ?>-s"><?php esc_html_e( 'Search the website', 'met-hello-child' ); ?></label>
						<span class="met-sitemap__field">
							<svg class="met-sitemap__icon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="7"></circle><path d="M20 20l-3.5-3.5"></path></svg>
							<input class="met-sitemap__input" type="search" id="<?php echo esc_attr( $base ); ?>-s" name="s" placeholder="<?php esc_attr_e( 'Keyword', 'met-hello-child' ); ?>" aria-describedby="<?php echo esc_attr( $base ); ?>-help" autocomplete="off">
						</span>
						<button class="met-sitemap__button" type="submit"><?php esc_html_e( 'Search', 'met-hello-child' ); ?></button>
					</form>
					<p class="met-sitemap__help" id="<?php echo esc_attr( $base ); ?>-help"><?php esc_html_e( 'For news articles, events and tender notices, which are not listed below.', 'met-hello-child' ); ?></p>
				</div>
			</section>

			<?php if ( ! $sections && current_user_can( 'edit_theme_options' ) ) : ?>
				<p class="met-sitemap__note">
					<?php
					printf(
						/* translators: %s: link to Appearance > Menus. */
						esc_html__( 'The sitemap list is empty. Assign a menu to the "Sitemap page" location in %s.', 'met-hello-child' ),
						'<a href="' . esc_url( admin_url( 'nav-menus.php?action=locations' ) ) . '">' . esc_html__( 'Appearance, Menus', 'met-hello-child' ) . '</a>'
					);
					?>
				</p>
			<?php endif; ?>

			<?php if ( $sections ) : ?>
				<nav class="met-sitemap__nav" aria-label="<?php esc_attr_e( 'Sitemap', 'met-hello-child' ); ?>">
					<?php foreach ( $sections as $index => $section ) : ?>
						<?php $section_id = $base . '-section-' . ( $index + 1 ); ?>
						<section class="met-sitemap__section" aria-labelledby="<?php echo esc_attr( $section_id ); ?>">
							<div class="met-sitemap__head">
								<h2 class="met-sitemap__title" id="<?php echo esc_attr( $section_id ); ?>"><?php echo esc_html( $section['title'] ); ?></h2>
								<?php if ( $section['groups'] && $section['links'] ) : ?>
									<?php met_hello_child_sitemap_list( $section['links'], 'met-sitemap__links--lead' ); ?>
								<?php endif; ?>
							</div>
							<div class="met-sitemap__content">
								<?php if ( $section['groups'] ) : ?>
									<div class="met-sitemap__groups">
										<?php foreach ( $section['groups'] as $g_index => $group ) : ?>
											<div class="met-sitemap__group<?php echo '' !== $group['tone'] ? ' met-sitemap__group--' . esc_attr( $group['tone'] ) : ''; ?>">
												<h3 class="met-sitemap__group-title" id="<?php echo esc_attr( $section_id . '-group-' . ( $g_index + 1 ) ); ?>"><?php echo esc_html( $group['title'] ); ?></h3>
												<?php met_hello_child_sitemap_list( $group['links'], 'met-sitemap__links--stack' ); ?>
											</div>
										<?php endforeach; ?>
									</div>
								<?php else : ?>
									<?php met_hello_child_sitemap_list( $section['links'], 'met-sitemap__links--grid' ); ?>
								<?php endif; ?>
							</div>
						</section>
					<?php endforeach; ?>
				</nav>
			<?php endif; ?>

		</div>
	</div>
	<?php

	return ob_get_clean();
}
add_shortcode( 'met_sitemap', 'met_hello_child_sitemap_shortcode' );
