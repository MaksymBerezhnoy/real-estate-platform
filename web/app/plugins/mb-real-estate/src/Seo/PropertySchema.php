<?php
/**
 * Structured data of a property.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Seo;

use MB\RealEstate\Card\PropertyCard;
use MB\RealEstate\Card\PropertyCardFactory;
use MB\RealEstate\Contracts\Service;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyTerms;
use MB\RealEstate\Taxonomies\PropertyType;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Describes a property and its breadcrumbs to machines in the words of schema.org.
 */
final class PropertySchema implements Service {

	/**
	 * Words of schema.org by the slug of the property type.
	 */
	private const TYPES = array(
		'apartment' => 'Apartment',
		'house'     => 'House',
	);

	/**
	 * Breadcrumbs that the page shows.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $breadcrumbs = array();

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'block_core_breadcrumbs_items', array( $this, 'read_breadcrumbs' ), PHP_INT_MAX );
		add_action( 'wp_head', array( $this, 'print_schema' ) );
	}

	/**
	 * Keeps the breadcrumbs of the page. A block theme renders the page before its head.
	 *
	 * @param array<int, array<string, mixed>> $items Breadcrumbs.
	 * @return array<int, array<string, mixed>> The same breadcrumbs.
	 */
	public function read_breadcrumbs( array $items ): array {
		$this->breadcrumbs = $items;

		return $items;
	}

	/**
	 * Prints the data on the page of a property.
	 *
	 * @return void
	 */
	public function print_schema(): void {
		// No card for a property with a password: the data would tell the price and the address.
		$card = is_singular( Property::POST_TYPE ) ? ( new PropertyCardFactory() )->create( get_queried_object_id() ) : null;

		if ( null === $card ) {
			return;
		}

		$data = array(
			'@context' => 'https://schema.org',
			'@graph'   => array_values( array_filter( array( self::listing( $card ), $this->breadcrumb_list() ) ) ),
		);

		// A title may contain a closing script tag. JSON_HEX_TAG writes "<" and ">" as codes.
		$json = wp_json_encode( $data, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		if ( false !== $json ) {
			wp_print_inline_script_tag( $json, array( 'type' => 'application/ld+json' ) );
		}
	}

	/**
	 * Returns the listing: the page, the property and the offer.
	 *
	 * @param PropertyCard $card Card of the property.
	 * @return array<string, mixed>
	 */
	private static function listing( PropertyCard $card ): array {
		$price = self::meta( $card, MetaKey::Price );
		$area  = self::meta( $card, MetaKey::Area );

		return self::filled(
			array(
				'@type'      => 'RealEstateListing',
				'url'        => $card->url,
				'name'       => $card->title,
				'inLanguage' => get_bloginfo( 'language' ),
				'datePosted' => get_post_time( DATE_W3C, true, $card->id ),
				'mainEntity' => self::filled(
					array(
						'@type'         => self::type( $card ),
						'name'          => $card->title,
						'address'       => self::address( $card ),
						'geo'           => self::coordinates( $card ),
						'floorSize'     => $area > 0 ? array(
							'@type'    => 'QuantitativeValue',
							'value'    => $area,
							'unitCode' => 'MTK', // Square meters.
						) : null,
						'numberOfRooms' => self::meta( $card, MetaKey::Rooms ),
					)
				),
				'offers'     => self::filled(
					array(
						'@type'         => 'Offer',
						'price'         => $price,
						'priceCurrency' => $price > 0 ? 'USD' : null,
						'availability'  => $card->is_sold ? 'https://schema.org/SoldOut' : 'https://schema.org/InStock',
						'seller'        => '' !== $card->agency ? array(
							'@type' => 'RealEstateAgent',
							'name'  => $card->agency,
						) : null,
					)
				),
			)
		);
	}

	/**
	 * Returns the kind of property.
	 *
	 * @param PropertyCard $card Card of the property.
	 * @return string
	 */
	private static function type( PropertyCard $card ): string {
		$term = PropertyTerms::main( $card->id, PropertyType::TAXONOMY );

		// The slug of a translated term is its own, so the slug of the default language decides.
		if ( null !== $term && function_exists( 'pll_get_term' ) && function_exists( 'pll_default_language' ) ) {
			$original = get_term( (int) pll_get_term( $term->term_id, (string) pll_default_language() ), PropertyType::TAXONOMY );
			$term     = $original instanceof WP_Term ? $original : $term;
		}

		return self::TYPES[ $term->slug ?? '' ] ?? 'Accommodation';
	}

	/**
	 * Returns the address.
	 *
	 * @param PropertyCard $card Card of the property.
	 * @return array<string, mixed>|null Null without a street and a city.
	 */
	private static function address( PropertyCard $card ): ?array {
		$location = PropertyTerms::district( $card->id ) ?? PropertyTerms::main( $card->id, Location::TAXONOMY );
		$city     = null !== $location && $location->parent > 0 ? get_term( $location->parent, Location::TAXONOMY ) : $location;
		$fields   = array_filter(
			array(
				'streetAddress'   => self::meta( $card, MetaKey::Address ),
				'addressLocality' => $city instanceof WP_Term ? self::plain_text( $city->name ) : '',
			)
		);

		return array() === $fields ? null : array( '@type' => 'PostalAddress' ) + $fields + array( 'addressCountry' => 'UA' );
	}

	/**
	 * Returns the coordinates.
	 *
	 * @param PropertyCard $card Card of the property.
	 * @return array<string, mixed>|null Null when one of them is not filled.
	 */
	private static function coordinates( PropertyCard $card ): ?array {
		$latitude  = self::meta( $card, MetaKey::Latitude );
		$longitude = self::meta( $card, MetaKey::Longitude );

		return empty( $latitude ) || empty( $longitude ) ? null : array(
			'@type'     => 'GeoCoordinates',
			'latitude'  => $latitude,
			'longitude' => $longitude,
		);
	}

	/**
	 * Returns the breadcrumbs of the page.
	 *
	 * @return array<string, mixed>|null Null when the page shows none.
	 */
	private function breadcrumb_list(): ?array {
		$items = array();

		foreach ( array_values( $this->breadcrumbs ) as $index => $breadcrumb ) {
			$items[] = self::filled(
				array(
					'@type'    => 'ListItem',
					'position' => $index + 1,
					'name'     => self::plain_text( (string) ( $breadcrumb['label'] ?? '' ) ),
					'item'     => $breadcrumb['url'] ?? null, // The page itself has no link.
				)
			);
		}

		return array() === $items ? null : array(
			'@type'           => 'BreadcrumbList',
			'itemListElement' => $items,
		);
	}

	/**
	 * Returns a meta value with its type and range enforced: a direct import may bypass them.
	 *
	 * @param PropertyCard $card Card of the property.
	 * @param MetaKey      $key  Meta key.
	 * @return int|float|string|bool
	 */
	private static function meta( PropertyCard $card, MetaKey $key ): int|float|string|bool {
		return $key->sanitize( get_post_meta( $card->id, $key->value, true ) );
	}

	/**
	 * Leaves out the empty fields: a price of 0 would be a wrong one.
	 *
	 * @param array<string, mixed> $fields Fields.
	 * @return array<string, mixed>
	 */
	private static function filled( array $fields ): array {
		return array_filter( $fields );
	}

	/**
	 * Returns a label of WordPress without tags and HTML entities.
	 *
	 * @param string $label Title or term name.
	 * @return string
	 */
	private static function plain_text( string $label ): string {
		return html_entity_decode( wp_strip_all_tags( $label ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}
}
