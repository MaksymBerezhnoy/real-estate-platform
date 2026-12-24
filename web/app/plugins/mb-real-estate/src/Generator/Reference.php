<?php
/**
 * Generator reference data.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Generator;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Property types, districts and agencies the generator draws from.
 */
final class Reference {

	/**
	 * Constructor.
	 *
	 * @param array{slug: string, name: string}                                                                                    $city City.
	 * @param array<string, array{name: string, weight: int, title_format: string}>                                                $property_types Property types by slug. The title format takes rooms, address and area.
	 * @param array<string, array{name: string, other_names: string, price_per_m2: int, apartment_weight: int, house_weight: int}> $districts Districts by slug.
	 * @param array<string, array{name: string, weight: int, title_format: string, phone: string}>                                 $agencies Agencies by slug.
	 * @param array<string, array{slug: string, name: string}>                                                                     $features Features by the key used in the descriptions.
	 */
	public function __construct(
		public readonly array $city,
		public readonly array $property_types,
		public readonly array $districts,
		public readonly array $agencies,
		public readonly array $features,
	) {}

	/**
	 * Loads the reference data from the data directory.
	 *
	 * @param string $directory Path to the data directory.
	 * @param string $language  Language of the names and the titles: uk or en.
	 * @return self
	 *
	 * @throws RuntimeException When a file is missing or inconsistent.
	 */
	public static function from_directory( string $directory, string $language = 'uk' ): self {
		$market = JsonFile::read( $directory . '/market.json' );
		$names  = array();

		foreach ( JsonFile::read( $directory . '/osm/districts.geojson' )['features'] as $feature ) {
			$names[ $feature['properties']['slug'] ] = $feature['properties'][ "name_$language" ];
		}

		foreach ( $market['property_types'] as $type ) {
			// Every property of the type would have an empty title.
			if ( '' === trim( (string) ( $type[ "title_format_$language" ] ?? '' ) ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
				throw new RuntimeException( sprintf( 'Property type "%s" has no "title_format_%s" in market.json.', $type['slug'], $language ) );
			}
		}

		$districts = array();

		foreach ( $market['districts'] as $district ) {
			if ( ! isset( $names[ $district['slug'] ] ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
				throw new RuntimeException( sprintf( 'District "%s" has no boundary in districts.geojson.', $district['slug'] ) );
			}

			$districts[ $district['slug'] ] = array(
				'name'             => $names[ $district['slug'] ],
				'other_names'      => (string) ( $district[ "other_names_$language" ] ?? '' ),
				'price_per_m2'     => (int) $district['price_per_m2'],
				'apartment_weight' => (int) $district['apartment_weight'],
				'house_weight'     => (int) $district['house_weight'],
			);
		}

		$features = array();

		foreach ( JsonFile::read( $directory . '/features.json' )['features'] as $feature ) {
			$features[ $feature['key'] ] = array(
				'slug' => $feature['slug'],
				'name' => $feature[ "name_$language" ],
			);
		}

		return new self(
			array(
				'slug' => $market['city']['slug'],
				'name' => $market['city'][ "name_$language" ],
			),
			self::named_weights( $market['property_types'], $language ),
			$districts,
			self::named_weights( $market['agencies'], $language ),
			$features,
		);
	}

	/**
	 * Indexes a list of named, weighted entries by slug.
	 *
	 * @param list<array<string, mixed>> $entries  Entries.
	 * @param string                     $language Language of the names.
	 * @return array<string, array{name: string, weight: int, title_format: string, phone: string}>
	 */
	private static function named_weights( array $entries, string $language ): array {
		$indexed = array();

		foreach ( $entries as $entry ) {
			$indexed[ $entry['slug'] ] = array(
				'name'         => $entry[ "name_$language" ],
				'weight'       => (int) $entry['weight'],
				'title_format' => (string) ( $entry[ "title_format_$language" ] ?? '' ),
				'phone'        => (string) ( $entry['phone'] ?? '' ),
			);
		}

		return $indexed;
	}
}
