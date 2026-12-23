<?php
/**
 * Name of a catalog page.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Seo;

use MB\RealEstate\Grid\GridFilters;
use MB\RealEstate\Search\IndexLanguage;
use MB\RealEstate\Search\SearchSort;
use MB\RealEstate\Taxonomies\PropertyTerms;
use MB\RealEstate\Taxonomies\PropertyType;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Names the catalog by the chosen type and district, for its heading and its title.
 */
final class CatalogTitle {

	/**
	 * Returns the name for the filters in the address of the page.
	 *
	 * @return string Plain text: escape it.
	 */
	public static function of_request(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only filters in a shareable link: nothing to protect with a nonce.
		return self::text( new GridFilters( wp_unslash( $_GET ), SearchSort::Newest, ( new IndexLanguage() )->current() ) );
	}

	/**
	 * Returns the name for the filters.
	 *
	 * @param GridFilters $filters Filters of the page.
	 * @return string Plain text: escape it.
	 */
	public static function text( GridFilters $filters ): string {
		$type     = get_term( (int) $filters->values['type'], PropertyType::TAXONOMY );
		$district = $filters->values['district'];

		// A whole phrase for each type: the name of the term is singular, and Ukrainian changes its ending.
		$title = match ( $type instanceof WP_Term ? PropertyTerms::original_slug( $type ) : '' ) {
			'apartment' => __( 'Apartments for sale in Kyiv', 'mb-real-estate' ),
			'house'     => __( 'Houses for sale in Kyiv', 'mb-real-estate' ),
			default     => __( 'Real estate for sale in Kyiv', 'mb-real-estate' ),
		};

		if ( '' === $district ) {
			return $title;
		}

		$name = html_entity_decode( $filters->options['district'][ $district ], ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		/* translators: 1: such as "Apartments for sale in Kyiv", 2: name of the district in its basic form. */
		return sprintf( __( '%1$s: %2$s', 'mb-real-estate' ), $title, $name );
	}
}
