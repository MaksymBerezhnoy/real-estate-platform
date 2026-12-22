<?php
/**
 * Theme functions.
 *
 * @package MB\RealEstate\Theme
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * Returns the address of the catalog, or of the home page while the plugin is not active.
 *
 * @return string
 */
function mbre_catalog_url(): string {
	$url = get_post_type_archive_link( 'mbre_property' );

	return is_string( $url ) ? $url : home_url( '/' );
}

/**
 * Returns links to terms, without the terms that do not exist.
 *
 * @param string                $taxonomy Taxonomy.
 * @param array<string, string> $texts    Texts by term slug.
 * @return array<string, array{string, string}> Texts and addresses by term slug.
 */
function mbre_term_links( string $taxonomy, array $texts ): array {
	// All at once: a search by slug is a query for every term.
	$terms = get_terms(
		array(
			'taxonomy'               => $taxonomy,
			'slug'                   => array_keys( $texts ),
			'hide_empty'             => false,
			'update_term_meta_cache' => false,
		)
	);
	$terms = is_array( $terms ) ? array_column( $terms, null, 'slug' ) : array();
	$links = array();

	foreach ( array_intersect_key( $texts, $terms ) as $slug => $text ) {
		$url = get_term_link( $terms[ $slug ] );

		if ( is_string( $url ) ) {
			$links[ $slug ] = array( $text, $url );
		}
	}

	return $links;
}

/**
 * Returns the markup of a menu for a pattern.
 *
 * @param string                       $label      Name of the menu for screen readers.
 * @param array<array{string, string}> $links      Texts and addresses.
 * @param array<string, mixed>         $attributes Attributes of the navigation block.
 * @return string
 */
function mbre_menu( string $label, array $links, array $attributes ): string {
	$blocks = '';

	foreach ( $links as list( $text, $url ) ) {
		$link    = array(
			// Not esc_html(): WordPress makes an apostrophe typographic only while it is not an entity.
			'label' => wp_kses( $text, array() ),
			'url'   => $url,
			'kind'  => 'custom',
		);
		$blocks .= "\n" . get_comment_delimited_block_content( 'core/navigation-link', $link, '' ) . "\n";
	}

	$attributes['overlayMenu'] = 'never';
	$attributes['ariaLabel']   = $label;

	return get_comment_delimited_block_content( 'core/navigation', $attributes, $blocks );
}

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
 * Adds the styles of the property page, and of its template in the site editor.
 *
 * @return void
 */
function mbre_add_property_styles(): void {
	if ( ! is_admin() && ! is_singular( 'mbre_property' ) ) {
		return;
	}

	wp_enqueue_style( 'mbre-property', get_theme_file_uri( 'assets/css/property.css' ), array(), wp_get_theme()->get( 'Version' ) );
	// With the path WordPress prints a small file into the page.
	wp_style_add_data( 'mbre-property', 'path', get_theme_file_path( 'assets/css/property.css' ) );
}
add_action( 'enqueue_block_assets', 'mbre_add_property_styles' );
