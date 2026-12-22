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
 * Returns links to terms in the language of the page, without the terms that do not exist in it.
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
			// The slugs are Ukrainian, so Polylang must not look for them in the language of the page.
			'lang'                   => '',
		)
	);
	$terms = is_array( $terms ) ? array_column( $terms, null, 'slug' ) : array();
	$links = array();

	foreach ( array_intersect_key( $texts, $terms ) as $slug => $text ) {
		$term = $terms[ $slug ];

		if ( function_exists( 'pll_get_term' ) && false !== pll_current_language() ) {
			$term = get_term( (int) pll_get_term( $term->term_id ) );
		}

		$url = $term instanceof WP_Term ? get_term_link( $term ) : null;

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
 * Names the language switcher, or hides it when there is only one language to choose.
 *
 * Polylang leaves out a language without content, and translates the name only with its own language pack.
 *
 * @param string $content Rendered switcher.
 * @return string
 */
function mbre_prepare_language_switcher( string $content ): string {
	$tags = new WP_HTML_Tag_Processor( substr_count( $content, ' hreflang=' ) > 1 ? $content : '' );

	if ( $tags->next_tag( array( 'class_name' => 'pll-switcher' ) ) ) {
		$tags->set_attribute( 'aria-label', __( 'Language', 'mb-real-estate-theme' ) );
	}

	return $tags->get_updated_html();
}
add_filter( 'render_block_polylang/language-switcher', 'mbre_prepare_language_switcher' );

/**
 * Adds the styles of the language switcher, which load only together with it.
 *
 * @return void
 */
function mbre_add_language_styles(): void {
	wp_enqueue_block_style(
		'polylang/language-switcher',
		array(
			'handle' => 'mbre-languages',
			'src'    => get_theme_file_uri( 'assets/css/languages.css' ),
			'path'   => get_theme_file_path( 'assets/css/languages.css' ),
			'ver'    => wp_get_theme()->get( 'Version' ),
		)
	);
}
add_action( 'init', 'mbre_add_language_styles' );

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
