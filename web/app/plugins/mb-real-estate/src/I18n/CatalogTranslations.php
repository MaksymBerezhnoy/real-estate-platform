<?php
/**
 * Catalog translations.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\I18n;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\Grid\GridFilters;
use MB\RealEstate\PostTypes\Property;
use PLL_Frontend_Links;
use PLL_Language;

defined( 'ABSPATH' ) || exit;

/**
 * Finds the catalog in another language without counting its properties.
 *
 * Polylang hides the link to an empty archive, and for that it counts every property on each request.
 */
final class CatalogTranslations implements Service {

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'pll_pre_translation_url', array( $this, 'find_url' ), 10, 2 );
		add_filter( 'pll_translation_url', array( $this, 'hide_empty' ), 10, 2 );
	}

	/**
	 * Returns the address of the catalog before Polylang counts the properties.
	 *
	 * @param string       $url      Address found by another filter, empty when there is none.
	 * @param PLL_Language $language Language of the translation.
	 * @return string
	 */
	public function find_url( string $url, PLL_Language $language ): string {
		$links = PLL()->links;

		return '' === $url && is_post_type_archive( Property::POST_TYPE ) && $links instanceof PLL_Frontend_Links
			// The other language may have fewer pages. Polylang drops only its own kind of a page number.
			? remove_query_arg( GridFilters::name( 'page' ), $links->get_archive_url( $language ) )
			: $url;
	}

	/**
	 * Drops the address of a catalog without properties, as Polylang does.
	 *
	 * @param string|null $url  Address of the translation.
	 * @param string      $code Language code.
	 * @return string|null
	 */
	public function hide_empty( ?string $url, string $code ): ?string {
		return is_post_type_archive( Property::POST_TYPE ) && ! $this->has_properties( $code ) ? null : $url;
	}

	/**
	 * Checks whether a language has a published property.
	 *
	 * @param string $code Language code.
	 * @return bool
	 */
	private function has_properties( string $code ): bool {
		$ids = get_posts(
			array(
				'post_type'   => Property::POST_TYPE,
				'lang'        => $code,
				'numberposts' => 1,
				'fields'      => 'ids',
				// By date the database would sort every property first.
				'orderby'     => 'none',
			)
		);

		return array() !== $ids;
	}
}
