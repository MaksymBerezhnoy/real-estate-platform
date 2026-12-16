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
 * @param string               $content Rendered cover block.
 * @param array<string, mixed> $block   Parsed block.
 * @return string
 */
function mbre_prioritize_hero_photo( string $content, array $block ): string {
	if ( 'mbre-hero' !== ( $block['attrs']['className'] ?? '' ) ) {
		return $content;
	}

	$tags = new WP_HTML_Tag_Processor( $content );

	if ( $tags->next_tag( array( 'tag_name' => 'img' ) ) ) {
		$tags->set_attribute( 'fetchpriority', 'high' );
	}

	return $tags->get_updated_html();
}
add_filter( 'render_block_core/cover', 'mbre_prioritize_hero_photo', 10, 2 );
