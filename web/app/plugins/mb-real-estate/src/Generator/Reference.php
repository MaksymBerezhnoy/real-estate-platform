<?php
/**
 * Generator reference data.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Generator;

use RuntimeException;

/**
 * Property types, districts and agencies the generator draws from.
 */
final class Reference {

	/**
	 * Constructor.
	 *
	 * @param array{slug: string, name: string}                                                               $city City.
	 * @param array<string, array{name: string, weight: int, title_format: string}>                           $property_types Property types by slug. The title format takes rooms, address and area.
	 * @param array<string, array{name: string, price_per_m2: int, apartment_weight: int, house_weight: int}> $districts Districts by slug.
	 * @param array<string, array{name: string, weight: int, title_format: string}>                           $agencies Agencies by slug.
	 */
	public function __construct(
		public readonly array $city,
		public readonly array $property_types,
		public readonly array $districts,
		public readonly array $agencies,
	) {}

	/**
	 * Loads the reference data from the data directory.
	 *
	 * @param string $directory Path to the data directory.
	 * @return self
	 *
	 * @throws RuntimeException When a file is missing or inconsistent.
	 */
	public static function from_directory( string $directory ): self {
		$market = JsonFile::read( $directory . '/market.json' );
		$names  = array();

		foreach ( JsonFile::read( $directory . '/osm/districts.geojson' )['features'] as $feature ) {
			$names[ $feature['properties']['slug'] ] = $feature['properties']['name_uk'];
		}

		$districts = array();

		foreach ( $market['districts'] as $district ) {
			if ( ! isset( $names[ $district['slug'] ] ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
				throw new RuntimeException( sprintf( 'District "%s" has no boundary in districts.geojson.', $district['slug'] ) );
			}

			$districts[ $district['slug'] ] = array(
				'name'             => $names[ $district['slug'] ],
				'price_per_m2'     => (int) $district['price_per_m2'],
				'apartment_weight' => (int) $district['apartment_weight'],
				'house_weight'     => (int) $district['house_weight'],
			);
		}

		return new self(
			array(
				'slug' => $market['city']['slug'],
				'name' => $market['city']['name_uk'],
			),
			self::named_weights( $market['property_types'] ),
			$districts,
			self::named_weights( $market['agencies'] ),
		);
	}

	/**
	 * Indexes a list of named, weighted entries by slug.
	 *
	 * @param list<array<string, mixed>> $entries Entries.
	 * @return array<string, array{name: string, weight: int, title_format: string}>
	 */
	private static function named_weights( array $entries ): array {
		$indexed = array();

		foreach ( $entries as $entry ) {
			$indexed[ $entry['slug'] ] = array(
				'name'         => $entry['name_uk'],
				'weight'       => (int) $entry['weight'],
				'title_format' => (string) ( $entry['title_format_uk'] ?? '' ),
			);
		}

		return $indexed;
	}
}
