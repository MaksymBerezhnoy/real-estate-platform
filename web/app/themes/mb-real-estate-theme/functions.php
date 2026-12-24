<?php
/**
 * Theme functions.
 *
 * @package MB\RealEstate\Theme
 */

declare( strict_types=1 );

use MB\RealEstate\Grid\CatalogTerms;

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
 * Finds terms in every language, all at once: a search for one term is a query, and Polylang adds another one.
 *
 * @param string               $taxonomy Taxonomy.
 * @param array<string, mixed> $query    Slugs or IDs to look for.
 * @return WP_Term[]
 */
function mbre_find_terms( string $taxonomy, array $query ): array {
	$terms = get_terms(
		$query + array(
			'taxonomy'               => $taxonomy,
			'hide_empty'             => false,
			'update_term_meta_cache' => false,
			// Without it Polylang looks only in the language of the page.
			'lang'                   => '',
		)
	);

	return is_array( $terms ) ? $terms : array();
}

/**
 * Returns links to terms in the language of the page, without the terms that do not exist in it.
 *
 * @param string                $taxonomy Taxonomy.
 * @param array<string, string> $texts    Texts by term slug.
 * @return array<string, array{string, string}> Texts and addresses by term slug.
 */
function mbre_term_links( string $taxonomy, array $texts ): array {
	$terms = array_column( mbre_find_terms( $taxonomy, array( 'slug' => array_keys( $texts ) ) ), null, 'slug' );
	$links = array();

	if ( function_exists( 'pll_get_term' ) && false !== pll_current_language() ) {
		$ids = array_filter( array_map( static fn ( WP_Term $term ): int => (int) pll_get_term( $term->term_id ), $terms ) );

		// On a Ukrainian page these are the same terms.
		if ( wp_list_pluck( $terms, 'term_id' ) !== $ids ) {
			// WordPress finds every term for an empty list.
			$found = array() === $ids ? array() : mbre_find_terms( $taxonomy, array( 'include' => array_values( $ids ) ) );
			$found = array_column( $found, null, 'term_id' );
			$terms = array_filter( array_map( static fn ( int $id ): ?WP_Term => $found[ $id ] ?? null, $ids ) );
		}
	}

	foreach ( array_intersect_key( $texts, $terms ) as $slug => $text ) {
		// The archive of a district redirects to the catalog, and search engines keep that address.
		$url = 'mbre_location' === $taxonomy ? CatalogTerms::url( $terms[ $slug ] ) : get_term_link( $terms[ $slug ] );

		if ( is_string( $url ) ) {
			$links[ $slug ] = array( $text, $url );
		}
	}

	return $links;
}

/**
 * Returns links to the districts that the site shows first: in the hero, the tiles and the footer.
 *
 * @return array<string, array{string, string}> Names and addresses by slug.
 */
function mbre_main_districts(): array {
	return mbre_term_links(
		'mbre_location',
		// Each has a photo, see assets/images/README.md.
		array(
			'podilskyi'   => __( 'Podilskyi', 'mb-real-estate-theme' ),
			'pecherskyi'  => __( 'Pecherskyi', 'mb-real-estate-theme' ),
			'dniprovskyi' => __( 'Dniprovskyi', 'mb-real-estate-theme' ),
		)
	);
}

/**
 * Reads pages in every language and status, all at once.
 *
 * @param array<string, mixed> $query Slugs or IDs to look for.
 * @return WP_Post[]
 */
function mbre_read_pages( array $query ): array {
	return get_posts(
		$query + array(
			'post_type'              => 'page',
			'post_status'            => 'any',
			'posts_per_page'         => -1,
			'update_post_meta_cache' => false,
			// Without it Polylang looks only in the language of the page.
			'lang'                   => '',
		)
	);
}

/**
 * Finds the pages of the theme that every visitor can read, in the language of the page.
 *
 * It always looks for all of them, so the footer gets from the cache what the header has read.
 *
 * @return array<string, WP_Post> Pages by the slug of the Ukrainian one.
 *
 * @phpstan-impure
 */
function mbre_find_pages(): array {
	$pages = mbre_read_pages(
		array(
			// The Ukrainian addresses in data/pages.json, which is not a part of the theme. Tests fail when the two differ.
			'post_name__in' => array( 'about', 'agencies', 'mortgage' ),
			'post_parent'   => 0,
		)
	);
	$pages = array_column( $pages, null, 'post_name' );

	if ( function_exists( 'pll_get_post' ) && false !== pll_current_language() ) {
		$ids = array_filter( array_map( static fn ( WP_Post $page ): int => (int) pll_get_post( $page->ID ), $pages ) );

		// On a Ukrainian page these are the same pages.
		if ( wp_list_pluck( $pages, 'ID' ) !== $ids ) {
			// WordPress finds every page for an empty list.
			$found = array() === $ids ? array() : mbre_read_pages( array( 'post__in' => array_values( $ids ) ) );
			$found = array_column( $found, null, 'ID' );
			$pages = array_filter( array_map( static fn ( int $id ): ?WP_Post => $found[ $id ] ?? null, $ids ) );
		}
	}

	return array_filter( $pages, static fn ( WP_Post $page ): bool => 'publish' === $page->post_status && '' === $page->post_password );
}

/**
 * Returns links to the pages of the theme in the language of the page.
 *
 * A link to a page that visitors cannot open keeps the address it came with, or is left out when it has none.
 *
 * @param array<string, array{0: string, 1?: string}> $links Texts and other addresses by the slug of the Ukrainian page.
 * @return array<string, array{0: string, 1: string, 2?: int}> Texts, addresses and page IDs by slug.
 *
 * @phpstan-impure
 */
function mbre_page_links( array $links ): array {
	$pages  = mbre_find_pages();
	$result = array();

	foreach ( $links as $slug => $link ) {
		if ( isset( $pages[ $slug ] ) ) {
			$result[ $slug ] = array( $link[0], (string) get_permalink( $pages[ $slug ] ), $pages[ $slug ]->ID );
		} elseif ( isset( $link[1] ) ) {
			$result[ $slug ] = $link;
		}
	}

	return $result;
}

/**
 * Returns the markup of a menu for a pattern.
 *
 * @param string                                      $label      Name of the menu for screen readers.
 * @param array<array{0: string, 1: string, 2?: int}> $links Texts, addresses and, for a page, its ID.
 * @param array<string, mixed>                        $attributes Attributes of the navigation block.
 * @return string
 */
function mbre_menu( string $label, array $links, array $attributes ): string {
	$blocks = '';

	foreach ( $links as $item ) {
		$link = array(
			// Not esc_html(): WordPress makes an apostrophe typographic only while it is not an entity.
			'label' => wp_kses( $item[0], array() ),
			'url'   => $item[1],
			'kind'  => 'custom',
		);

		if ( isset( $item[2] ) ) {
			// WordPress marks the link to the current page by its ID.
			$link = array(
				'id'   => $item[2],
				'kind' => 'post-type',
				'type' => 'page',
			) + $link;
		}

		$blocks .= "\n" . get_comment_delimited_block_content( 'core/navigation-link', $link, '' ) . "\n";
	}

	$attributes['ariaLabel'] = $label;
	$attributes             += array( 'overlayMenu' => 'never' );

	return get_comment_delimited_block_content( 'core/navigation', $attributes, $blocks );
}

/**
 * Lets the heading of the catalog follow the filters, which change the page without loading it.
 *
 * @param string $content Rendered heading.
 * @return string
 */
function mbre_update_catalog_title( string $content ): string {
	if ( ! str_contains( $content, 'mbre-catalog-title' ) ) {
		return $content;
	}

	$tags = new WP_HTML_Tag_Processor( $content );

	if ( $tags->next_tag( array( 'class_name' => 'mbre-catalog-title' ) ) ) {
		$tags->set_attribute( 'data-wp-interactive', 'mbre/catalog-title' );
		$tags->set_attribute( 'data-wp-router-region', 'mbre-catalog-title' );
	}

	return $tags->get_updated_html();
}
add_filter( 'render_block_core/heading', 'mbre_update_catalog_title' );

/**
 * Returns the photo that messengers show for a link to a page without its own one.
 *
 * @return array{string, int, int} Address, width and height.
 */
function mbre_social_image(): array {
	return array( get_theme_file_uri( 'assets/images/social-kyiv-podil.jpg' ), 1200, 630 );
}
add_filter( 'mbre_social_image', 'mbre_social_image' );

/**
 * Makes the sign of the logo the icon of the site until an administrator chooses another one.
 *
 * @param string $url     Address of the icon.
 * @param int    $size    Size of the icon. The browser resizes the one of the theme.
 * @param int    $blog_id Site of the network, 0 for the current one.
 * @return string
 */
function mbre_site_icon_url( string $url, int $size, int $blog_id ): string {
	$icon_id = is_multisite() && $blog_id > 0 ? get_blog_option( $blog_id, 'site_icon' ) : get_option( 'site_icon' );

	return (int) $icon_id > 0 ? $url : get_theme_file_uri( 'assets/images/site-icon.png' );
}
add_filter( 'get_site_icon_url', 'mbre_site_icon_url', 10, 3 );

/**
 * Gives the browser of a phone the brand color of the palette.
 *
 * @return void
 */
function mbre_print_theme_color(): void {
	$palette = wp_get_global_settings( array( 'color', 'palette', 'theme' ) );
	$colors  = array_column( is_array( $palette ) ? $palette : array(), 'color', 'slug' );

	if ( isset( $colors['primary'] ) ) {
		printf( '<meta name="theme-color" content="%s" />' . "\n", esc_attr( $colors['primary'] ) );
	}
}
add_action( 'wp_head', 'mbre_print_theme_color' );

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
 * Returns the short label of a language in the switcher.
 *
 * @param string $language Language of a link, such as "uk" or "en-US".
 * @return string
 */
function mbre_language_label( string $language ): string {
	$code = explode( '-', $language )[0];

	// Ukrainians know their language by the code of the country.
	return 'uk' === $code ? 'UA' : strtoupper( $code );
}

/**
 * Names the language switcher and shortens its labels, or hides it when there is only one language to choose.
 *
 * Polylang leaves out a language without content, and translates the name only with its own language pack. The filters
 * of the catalog change the page without loading it, so the router of WordPress has to update the switcher as well.
 *
 * @param string $content Rendered switcher.
 * @return string
 */
function mbre_prepare_language_switcher( string $content ): string {
	$tags = new WP_HTML_Tag_Processor( substr_count( $content, ' hreflang=' ) > 1 ? $content : '' );

	if ( $tags->next_tag( array( 'class_name' => 'pll-switcher' ) ) ) {
		$tags->set_attribute( 'aria-label', __( 'Language', 'mb-real-estate-theme' ) );
		$tags->set_attribute( 'data-wp-interactive', 'mbre/languages' );
		// The same on every page, and different for a second switcher.
		$tags->set_attribute( 'data-wp-router-region', wp_unique_prefixed_id( 'mbre-languages-' ) );
	}

	$language = null;

	while ( $tags->next_tag() ) {
		if ( 'A' === $tags->get_tag() ) {
			$tags->set_bookmark( 'link' );
			$language = (string) $tags->get_attribute( 'lang' );
		} elseif ( null !== $language && $tags->has_class( 'pll-switcher-label' ) && $tags->next_token() ) {
			$label = mbre_language_label( $language );
			$name  = $tags->get_modifiable_text();
			$tags->set_modifiable_text( $label );
			$tags->seek( 'link' );
			// Screen readers get the language in full. Voice control needs the visible label in the name.
			$tags->set_attribute( 'aria-label', "$label, $name" );
			// The loop meets the same label again.
			$language = null;
		}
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
 * Adds the styles of the header and its menu.
 *
 * @return void
 */
function mbre_add_menu_styles(): void {
	wp_enqueue_block_style(
		'core/navigation',
		array(
			'handle' => 'mbre-menu',
			'src'    => get_theme_file_uri( 'assets/css/menu.css' ),
			'path'   => get_theme_file_path( 'assets/css/menu.css' ),
			'ver'    => wp_get_theme()->get( 'Version' ),
		)
	);
}
add_action( 'init', 'mbre_add_menu_styles' );

/**
 * Adds the styles of the footer.
 *
 * @return void
 */
function mbre_add_footer_styles(): void {
	wp_enqueue_block_style(
		'core/columns',
		array(
			'handle' => 'mbre-footer',
			'src'    => get_theme_file_uri( 'assets/css/footer.css' ),
			'path'   => get_theme_file_path( 'assets/css/footer.css' ),
			'ver'    => wp_get_theme()->get( 'Version' ),
		)
	);
}
add_action( 'init', 'mbre_add_footer_styles' );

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
