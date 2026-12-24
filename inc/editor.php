<?php
/**
 * Block editor: a default WordPress writing canvas for Posts.
 *
 * The theme.json "styles" block and the parent's editor stylesheet are meant for the
 * front end. The block editor also loads them into the writing canvas, so a Post
 * opened in wp-admin looked like the site: cream background, serif headings, theme
 * links, an 880px column. This filter drops only that styling from the editor
 * settings. The front end still reads theme.json as before. See D54.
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
 * Remove the theme's own canvas styling from the Post editor settings.
 *
 * Posts only. Pages and every other post type keep what they had.
 *
 * @param array                   $settings Block editor settings.
 * @param WP_Block_Editor_Context $context  Where the editor is open.
 * @return array
 */
function met_hello_child_editor_canvas( $settings, $context ) {
	if ( empty( $context->post ) || 'post' !== $context->post->post_type ) {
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
	 * theme.json sets an 880px content width and a 1280px wide width. Remove both, so
	 * the standard column from core's classic layout stylesheet (below) is used.
	 */
	if ( isset( $settings['__experimentalFeatures']['layout'] ) ) {
		unset(
			$settings['__experimentalFeatures']['layout']['contentSize'],
			$settings['__experimentalFeatures']['layout']['wideSize']
		);
	}

	return $settings;
}
add_filter( 'block_editor_settings_all', 'met_hello_child_editor_canvas', 20, 2 );

/**
 * Load core's own classic layout stylesheet in the Post editor.
 *
 * WordPress loads it only for themes without theme.json. It gives the standard
 * centred 840px column and the 8px canvas padding. The theme.json here would
 * otherwise leave the blocks flush left and full width.
 *
 * @return void
 */
function met_hello_child_editor_classic_layout() {
	$screen = is_admin() && function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	if ( ! $screen || 'post' !== $screen->base || 'post' !== $screen->post_type || ! $screen->is_block_editor() ) {
		return;
	}

	wp_enqueue_style( 'wp-editor-classic-layout-styles' );
}
add_action( 'enqueue_block_assets', 'met_hello_child_editor_classic_layout' );
