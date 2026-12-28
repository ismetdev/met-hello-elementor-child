<?php
/**
 * Block editor: a default WordPress writing canvas for every post type.
 *
 * The theme.json "styles" block and the parent's editor stylesheet are meant for the
 * front end. The block editor also loads them into the writing canvas, so a Post
 * opened in wp-admin looked like the site: cream background, serif headings, theme
 * links, an 880px column. This filter drops only that styling from the editor
 * settings. The front end still reads theme.json as before. See D54 and D60.
 *
 * Applies to every post type opened in the normal post editor (Posts, Pages and
 * every custom post type). Not the Site Editor or the widgets editor, and not the
 * internal types listed in met_hello_child_editor_canvas_applies().
 *
 * Kept on purpose: the colour and font size presets and their CSS variables, so
 * blocks that use them still render and the sidebar pickers still list them.
 *
 * @package MetHelloElementorChild
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the default canvas applies to a post type.
 *
 * One rule for the settings filter and the stylesheet loader, so they always
 * match. Every post type qualifies except the internal ones the block editor
 * uses for templates, reusable blocks and navigation menus.
 *
 * @param string $post_type Post type name.
 * @return bool
 */
function met_hello_child_editor_canvas_applies( $post_type ) {
	if ( ! is_string( $post_type ) || '' === $post_type ) {
		return false;
	}

	$excluded = array( 'wp_template', 'wp_template_part', 'wp_block', 'wp_navigation' );

	return ! in_array( $post_type, $excluded, true );
}

/**
 * Remove the theme's own canvas styling from the post editor settings.
 *
 * Every post type opened in the normal post editor. The Site Editor and the
 * widgets editor use other contexts and are left alone.
 *
 * @param array                   $settings Block editor settings.
 * @param WP_Block_Editor_Context $context  Where the editor is open.
 * @return array
 */
function met_hello_child_editor_canvas( $settings, $context ) {
	if ( ! $context instanceof WP_Block_Editor_Context || 'core/edit-post' !== $context->name || empty( $context->post ) || ! met_hello_child_editor_canvas_applies( $context->post->post_type ) ) {
		return $settings;
	}

	if ( ! empty( $settings['styles'] ) && is_array( $settings['styles'] ) ) {
		$settings['styles'] = array_values(
			array_filter(
				$settings['styles'],
				static function ( $style ) {
					// Global styles from theme.json, and add_editor_style() files.
					return ! isset( $style['__unstableType'] ) || 'theme' !== $style['__unstableType'];
				}
			)
		);
	}

	/*
	 * theme.json sets an 880px content width and a 1280px wide width. Replace them
	 * with the standard WordPress classic widths (840px and 1100px). The layout
	 * settings must stay, because they are what makes the Wide and Full width
	 * alignments work in the editor. Without them blocks stay in one narrow column.
	 */
	if ( isset( $settings['__experimentalFeatures']['layout'] ) ) {
		$settings['__experimentalFeatures']['layout']['contentSize'] = '840px';
		$settings['__experimentalFeatures']['layout']['wideSize']    = '1100px';
	}

	return $settings;
}
add_filter( 'block_editor_settings_all', 'met_hello_child_editor_canvas', 20, 2 );

/**
 * Load core's own classic layout stylesheet in the post editor.
 *
 * WordPress loads it only for themes without theme.json. It gives the standard
 * centred 840px column and the 8px canvas padding. The theme.json here would
 * otherwise leave the blocks flush left and full width.
 *
 * @return void
 */
function met_hello_child_editor_classic_layout() {
	$screen = is_admin() && function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	if ( ! $screen || 'post' !== $screen->base || ! $screen->is_block_editor() || ! met_hello_child_editor_canvas_applies( (string) $screen->post_type ) ) {
		return;
	}

	wp_enqueue_style( 'wp-editor-classic-layout-styles' );
}
add_action( 'enqueue_block_assets', 'met_hello_child_editor_classic_layout' );
