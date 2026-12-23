<?php
/**
 * Translations of a catalog page for search engines.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Seo;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\Grid\GridPanel;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\PropertySearch;
use MB\RealEstate\Search\SearchCriteria;
use PLL_Frontend_Links;
use PLL_Language;

defined( 'ABSPATH' ) || exit;

/**
 * Makes the hreflang links of Polylang lead to the canonical address of the same catalog page in the other language.
 *
 * The language switcher keeps its own addresses: a visitor wants the same filters, a search engine an indexed page.
 */
final class CatalogAlternates implements Service {

	/**
	 * Grid of the requested catalog page.
	 *
	 * @var GridPanel|null
	 */
	private ?GridPanel $panel = null;

	/**
	 * Canonical address of the requested catalog page, null when the page is not for the index.
	 *
	 * @var string|null
	 */
	private ?string $canonical = null;

	/**
	 * Constructor.
	 *
	 * @param PropertySearch $search Search.
	 */
	public function __construct( private readonly PropertySearch $search ) {
	}

	/**
	 * Registers the service's hooks. Without Polylang nothing calls the second one.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'mbre_grid_page_shown', array( $this, 'read_catalog' ) );
		add_filter( 'pll_rel_hreflang_attributes', array( $this, 'replace_addresses' ) );
	}

	/**
	 * Keeps what the grid of the page has found. A block theme renders the page before its head.
	 *
	 * @param GridPanel $panel Filters of the page and what the index answered.
	 * @return void
	 */
	public function read_catalog( GridPanel $panel ): void {
		$this->panel = $panel;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A public read-only address, nothing to protect with a nonce.
		$this->canonical = CatalogAddress::canonical( $panel, wp_unslash( $_GET ) );
	}

	/**
	 * Replaces the addresses, and drops those of pages that are not for the index.
	 *
	 * @param array<string, string> $addresses Addresses by hreflang.
	 * @return array<string, string> Empty when the page has no translation.
	 */
	public function replace_addresses( array $addresses ): array {
		$links = PLL()->links;

		if ( ! is_post_type_archive( Property::POST_TYPE ) || ! $links instanceof PLL_Frontend_Links ) {
			return $addresses;
		}

		// Without a grid the catalog has no canonical address either.
		if ( null === $this->panel || null === $this->canonical ) {
			return array();
		}

		$found = array();

		foreach ( PLL()->model->get_languages_list() as $language ) {
			// Polylang chooses between "en" and "en-US" itself.
			$hreflang = array_search( $links->get_translation_url( $language ), $addresses, true );
			$address  = pll_current_language() === $language->slug ? $this->canonical : $this->translate( $this->panel, $language );

			if ( false !== $hreflang && null !== $address ) {
				$found[ $hreflang ] = $address;
			}
		}

		// A page alone needs no link to itself.
		return count( $found ) > 1 ? $found : array();
	}

	/**
	 * Returns the canonical address of the page in another language.
	 *
	 * @param GridPanel    $panel    Grid of the requested page.
	 * @param PLL_Language $language Language.
	 * @return string|null Null when there is no such page or it is not for the index.
	 */
	private function translate( GridPanel $panel, PLL_Language $language ): ?string {
		$catalog  = get_post_type_archive_link( Property::POST_TYPE );
		$district = $panel->filters->values['district'];
		$page     = $panel->criteria->page;

		if ( false === $catalog ) {
			return null;
		}

		if ( '' !== $district ) {
			$district = (string) (int) pll_get_term( (int) $district, $language->slug );

			if ( '0' === $district ) {
				return null;
			}
		}

		// The first page of the whole catalog always exists. Of the others only the index knows.
		if ( ( '' !== $district || $page > 1 ) && ! $this->has_page( $district, $page, $panel->criteria->per_page, $language->slug ) ) {
			return null;
		}

		return CatalogAddress::build( PLL()->links_model->switch_language_in_link( $catalog, $language ), $district, $page );
	}

	/**
	 * Checks whether a page of the catalog shows a property.
	 *
	 * @param string $district District ID, empty for the whole catalog.
	 * @param int    $page     Page number.
	 * @param int    $per_page Properties per page.
	 * @param string $language Language code.
	 * @return bool
	 */
	private function has_page( string $district, int $page, int $per_page, string $language ): bool {
		$result = $this->search->search( SearchCriteria::from_input( compact( 'district', 'page', 'per_page' ) ), $language );

		return null !== $result && array() !== $result->ids;
	}
}
