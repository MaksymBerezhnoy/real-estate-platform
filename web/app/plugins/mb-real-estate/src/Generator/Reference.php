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
	 * @param string                                                                                          $title_format   Title format: type name, area.
	 * @param array{slug: string, name: string}                                                               $city           City.
	 * @param array<string, array{name: string, weight: int}>                                                 $property_types Property types by slug.
	 * @param array<string, array{name: string, price_per_m2: int, apartment_weight: int, house_weight: int}> $districts      Districts by slug.
	 * @param array<string, array{name: string, weight: int}>                                                 $agencies       Agencies by slug.
	 */
	public function __construct(
		public readonly string $title_format,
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
		$market = self::read_json( $directory . '/market.json' );
		$names  = array();

		foreach ( self::read_json( $directory . '/osm/districts.geojson' )['features'] as $feature ) {
			$names[ $feature['properties']['slug'] ] = $feature['properties']['name_uk'];
		}

		$districts = array();

		foreach ( $market['districts'] as $district ) {
			if ( ! isset( $names[ $district['slug'] ] ) ) {
				throw new RuntimeException( esc_html( sprintf( 'District "%s" has no boundary in districts.geojson.', $district['slug'] ) ) );
			}

			$districts[ $district['slug'] ] = array(
				'name'             => $names[ $district['slug'] ],
				'price_per_m2'     => (int) $district['price_per_m2'],
				'apartment_weight' => (int) $district['apartment_weight'],
				'house_weight'     => (int) $district['house_weight'],
			);
		}

		return new self(
			$market['title_format_uk'],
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
	 * @param list<array{slug: string, name_uk: string, weight: int}> $entries Entries.
	 * @return array<string, array{name: string, weight: int}>
	 */
	private static function named_weights( array $entries ): array {
		$indexed = array();

		foreach ( $entries as $entry ) {
			$indexed[ $entry['slug'] ] = array(
				'name'   => $entry['name_uk'],
				'weight' => (int) $entry['weight'],
			);
		}

		return $indexed;
	}

	/**
	 * Reads and decodes a JSON file.
	 *
	 * @param string $path File path.
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When the file cannot be read.
	 */
	private static function read_json( string $path ): array {
		if ( ! is_readable( $path ) ) {
			throw new RuntimeException( esc_html( sprintf( 'Reference file "%s" is missing.', $path ) ) );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file, not a URL.
		return (array) json_decode( (string) file_get_contents( $path ), true, 512, JSON_THROW_ON_ERROR );
	}
}
