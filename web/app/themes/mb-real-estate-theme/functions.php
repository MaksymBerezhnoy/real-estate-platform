<?php
/**
 * Theme functions.
 *
 * @package MB\RealEstate\Theme
 */

declare( strict_types=1 );

/**
 * Makes the browser load the hero photo first.
 *
 * The cover block cannot save this attribute, and WordPress adds it only to images with a width and a height.
 *
 * @param string $content Rendered cover block.
 * @return string
 */
function mbre_prioritize_hero_photo( string $content ): string {
	$tags = new WP_HTML_Tag_Processor( $content );

	if ( $tags->next_tag() && $tags->has_class( 'mbre-hero' ) && $tags->next_tag( array( 'tag_name' => 'img' ) ) ) {
		$tags->set_attribute( 'fetchpriority', 'high' );
	}

	return $tags->get_updated_html();
}
add_filter( 'render_block_core/cover', 'mbre_prioritize_hero_photo' );

/**
 * Makes the browser load the photo of a district only when the visitor scrolls to it.
 *
 * The cover block cannot save these attributes either. Every photo of a tile has the same size.
 *
 * @param string $content Rendered cover block.
 * @return string
 */
function mbre_delay_tile_photo( string $content ): string {
	$tags = new WP_HTML_Tag_Processor( $content );

	if ( $tags->next_tag() && $tags->has_class( 'mbre-tile' ) && $tags->next_tag( array( 'tag_name' => 'img' ) ) ) {
		$tags->set_attribute( 'width', '1000' );
		$tags->set_attribute( 'height', '500' );
		$tags->set_attribute( 'loading', 'lazy' );
	}

	return $tags->get_updated_html();
}
add_filter( 'render_block_core/cover', 'mbre_delay_tile_photo' );

/**
 * Adds the styles of the covers, which load only on a page with a cover.
 *
 * @return void
 */
function mbre_add_cover_styles(): void {
	wp_enqueue_block_style(
		'core/cover',
		array(
			'handle' => 'mbre-cover',
			'src'    => get_theme_file_uri( 'assets/css/cover.css' ),
			'path'   => get_theme_file_path( 'assets/css/cover.css' ),
			'ver'    => wp_get_theme()->get( 'Version' ),
		)
	);
}
add_action( 'init', 'mbre_add_cover_styles' );

/**
 * Adds the styles of the property page, the only page with breadcrumbs.
 *
 * @return void
 */
function mbre_add_property_styles(): void {
	wp_enqueue_block_style(
		'core/breadcrumbs',
		array(
			'handle' => 'mbre-property',
			'src'    => get_theme_file_uri( 'assets/css/property.css' ),
			'path'   => get_theme_file_path( 'assets/css/property.css' ),
			'ver'    => wp_get_theme()->get( 'Version' ),
		)
	);
}
add_action( 'init', 'mbre_add_property_styles' );
