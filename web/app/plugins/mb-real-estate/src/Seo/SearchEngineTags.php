<?php
/**
 * Tags for search engines.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Seo;

use MB\RealEstate\Card\PropertyCard;
use MB\RealEstate\Card\PropertyCardFactory;
use MB\RealEstate\Contracts\Service;
use MB\RealEstate\Grid\GridPanel;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Support\LocalNumber;

defined( 'ABSPATH' ) || exit;

/**
 * Prints the descriptions of the pages, the title and the canonical address of the catalog, and keeps filtered pages out of the index.
 */
final class SearchEngineTags implements Service {

	/**
	 * Characters of a description that search results show, more or less.
	 */
	private const MAX_LENGTH = 160;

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
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'add_page_excerpts' ) );
		add_action( 'mbre_grid_page_shown', array( $this, 'read_catalog' ) );
		add_filter( 'wp_robots', array( $this, 'limit_robots' ) );
		add_filter( 'document_title_parts', array( $this, 'name_catalog' ) );
		add_action( 'wp_head', array( $this, 'print_tags' ), 1 );
	}

	/**
	 * Shows the excerpt in the editor of a page: it is the description of the page.
	 *
	 * @return void
	 */
	public function add_page_excerpts(): void {
		add_post_type_support( 'page', 'excerpt' );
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
	 * Asks search engines to follow the links of a filtered catalog page without keeping the page itself.
	 *
	 * @param array<string, bool|string> $robots Directives.
	 * @return array<string, bool|string>
	 */
	public function limit_robots( array $robots ): array {
		return $this->is_catalog() && null === $this->canonical ? wp_robots_no_robots( $robots ) : $robots;
	}

	/**
	 * Puts the type, the district and the page number into the title of the catalog.
	 *
	 * @param array<string, string> $parts Parts of the title.
	 * @return array<string, string>
	 */
	public function name_catalog( array $parts ): array {
		if ( ! $this->is_catalog() ) {
			return $parts;
		}

		$page = $this->panel->criteria->page;
		$name = array(
			'title' => CatalogTitle::text( $this->panel->filters ),
			/* translators: %s: page number. */
			'page'  => $page > 1 ? sprintf( __( 'Page %s', 'mb-real-estate' ), LocalNumber::format( $page ) ) : '',
		);

		// First, because WordPress prints the parts in their order. It leaves out an empty one.
		return $name + $parts;
	}

	/**
	 * Prints the description and the canonical address of the page.
	 *
	 * @return void
	 */
	public function print_tags(): void {
		$description = $this->description();
		$canonical   = $this->canonical_address();

		if ( mb_strlen( $description, 'UTF-8' ) > self::MAX_LENGTH ) {
			$description = mb_substr( $description, 0, self::MAX_LENGTH - 1, 'UTF-8' ) . '…';
		}

		if ( '' !== $description ) {
			printf( '<meta name="description" content="%s" />' . "\n", esc_attr( $description ) );
		}

		if ( null !== $canonical ) {
			printf( '<link rel="canonical" href="%s" />' . "\n", esc_url( $canonical ) );
		} elseif ( is_singular() ) {
			$canonical = wp_get_canonical_url( get_queried_object_id() );
		}

		/**
		 * Fires when the description and the canonical address of the page are known.
		 *
		 * @param string $description Description, empty when the page has none.
		 * @param string $url         Canonical address, empty when the page has none.
		 */
		do_action( 'mbre_page_described', $description, (string) $canonical );
	}

	/**
	 * Returns the canonical address of the home page and of the catalog.
	 *
	 * @return string|null Null for a page without one, and for a single post or page: WordPress prints it itself.
	 */
	private function canonical_address(): ?string {
		if ( is_front_page() && ! is_singular() ) {
			// Polylang changes home_url() only for the theme.
			return function_exists( 'pll_home_url' ) ? pll_home_url() : home_url( '/' );
		}

		return $this->is_catalog() ? $this->canonical : null;
	}

	/**
	 * Checks whether the page is the catalog and its grid is known.
	 *
	 * @return bool
	 *
	 * @phpstan-assert-if-true !null $this->panel
	 */
	private function is_catalog(): bool {
		return null !== $this->panel && is_post_type_archive( Property::POST_TYPE );
	}

	/**
	 * Returns the description of the page.
	 *
	 * @return string Empty when there is nothing to say.
	 */
	private function description(): string {
		if ( is_front_page() ) {
			return __( 'Apartments and houses for sale in Kyiv from real estate agencies: prices, photos, districts and a mortgage calculator.', 'mb-real-estate' );
		}

		if ( is_singular( Property::POST_TYPE ) ) {
			// No card for a property with a password: it would tell the price and the address.
			$card = ( new PropertyCardFactory() )->create( get_queried_object_id() );

			return null === $card ? '' : self::describe_property( $card );
		}

		if ( is_page() ) {
			$page_id = get_queried_object_id();

			return post_password_required( $page_id ) ? '' : wp_strip_all_tags( (string) get_post_field( 'post_excerpt', $page_id, 'raw' ), true );
		}

		return $this->is_catalog() && null !== $this->canonical ? self::describe_catalog( $this->panel ) : '';
	}

	/**
	 * Describes a property by its fields.
	 *
	 * @param PropertyCard $card Card of the property.
	 * @return string Empty when no field is filled.
	 */
	private static function describe_property( PropertyCard $card ): string {
		$fields = array_filter( array( $card->rooms, $card->area, $card->floor, $card->price, $card->address ), static fn ( string $field ): bool => '' !== $field );

		if ( array() === $fields ) {
			return '';
		}

		/* translators: %s: rooms, area, floor, price and address of a property. */
		$format = $card->is_sold ? __( 'Sold: %s.', 'mb-real-estate' ) : __( 'For sale: %s.', 'mb-real-estate' );

		// The address is the last one: a long description is cut. The last field may be a shortened word with its own period.
		return sprintf( $format, rtrim( implode( ', ', $fields ), '.' ) );
	}

	/**
	 * Describes the whole catalog or one district.
	 *
	 * @param GridPanel $panel Filters of the page and what the index answered.
	 * @return string
	 */
	private static function describe_catalog( GridPanel $panel ): string {
		$district = $panel->filters->values['district'];

		if ( '' === $district ) {
			return __( 'All apartments and houses for sale in Kyiv, with prices and photos. Choose by district, price, number of rooms and floor.', 'mb-real-estate' );
		}

		$name = $panel->filters->options['district'][ $district ];

		if ( null === $panel->result ) {
			/* translators: %s: district. */
			return sprintf( __( '%s, Kyiv: apartments and houses for sale, with prices and photos.', 'mb-real-estate' ), $name );
		}

		$total = $panel->result->total;

		/* translators: 1: district, 2: number of properties. */
		$format = _n( '%1$s, Kyiv: %2$s property for sale. Apartments and houses with prices and photos.', '%1$s, Kyiv: %2$s properties for sale. Apartments and houses with prices and photos.', $total, 'mb-real-estate' );

		return sprintf( $format, $name, LocalNumber::format( $total ) );
	}
}
