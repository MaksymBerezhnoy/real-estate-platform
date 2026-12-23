<?php
/**
 * Property descriptions.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Generator;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Picks a pre-written description whose claims match the property parameters.
 */
final class Descriptions {

	/**
	 * A text that claims a low floor fits floors up to this one.
	 */
	private const LOW_FLOOR_MAX = 3;

	/**
	 * A text that claims a high floor fits floors from this one.
	 */
	private const HIGH_FLOOR_MIN = 6;

	/**
	 * Tallest apartment building a text with the feature can describe.
	 */
	private const MAX_FLOORS_BY_FEATURE = array(
		'low_rise_building' => 5,
		'historic_building' => 9,
	);

	/**
	 * Constructor.
	 *
	 * @param array<string, array<int, array<string, mixed>>>    $records      Description records by property type.
	 * @param array<string, array<string, array<int, int|null>>> $size_classes Area ranges by property type and size class.
	 */
	private function __construct( private readonly array $records, private readonly array $size_classes ) {}

	/**
	 * Loads the descriptions from the data directory.
	 *
	 * @param string $directory Path to the data directory.
	 * @return self
	 */
	public static function from_directory( string $directory ): self {
		$data    = JsonFile::read( $directory . '/descriptions/descriptions.json' );
		$records = array();

		foreach ( $data['descriptions'] as $record ) {
			$records[ $record['type'] ][] = $record;
		}

		return new self( $records, $data['metadata']['size_classes'] );
	}

	/**
	 * Picks the description of one property.
	 *
	 * @param PropertyDraft $draft Sampled parameters.
	 * @param Dice          $dice  Random stream of the property.
	 * @return array{text: string, text_en: string, features: array<int, string>} Ukrainian and English text and feature keys.
	 *
	 * @throws RuntimeException When no text fits the parameters.
	 */
	public function pick( PropertyDraft $draft, Dice $dice ): array {
		$size    = $this->size_class( $draft );
		$fitting = array_values(
			array_filter(
				$this->records[ $draft->type ] ?? array(),
				fn ( array $record ): bool => $this->fits( $record, $draft, $size )
			)
		);

		if ( array() === $fitting ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
			throw new RuntimeException( sprintf( 'No description for a %s with %d rooms and %s m2.', $draft->type, $draft->rooms, $draft->area ) );
		}

		$record = $fitting[ $dice->integer( 0, count( $fitting ) - 1 ) ];

		return array(
			'text'     => $record['uk'],
			'text_en'  => $record['en'],
			'features' => $record['features'],
		);
	}

	/**
	 * Returns the size class of a property: xs, s, m, l or xl.
	 *
	 * @param PropertyDraft $draft Sampled parameters.
	 * @return string
	 */
	private function size_class( PropertyDraft $draft ): string {
		foreach ( $this->size_classes[ $draft->type ] ?? array() as $size => $range ) {
			if ( $draft->area >= $range[0] && ( null === $range[1] || $draft->area < $range[1] ) ) {
				return $size;
			}
		}

		return '';
	}

	/**
	 * Checks whether the claims of a text agree with the property parameters.
	 *
	 * @param array<string, mixed> $record Description record.
	 * @param PropertyDraft        $draft  Sampled parameters.
	 * @param string               $size   Size class of the property.
	 * @return bool
	 */
	private function fits( array $record, PropertyDraft $draft, string $size ): bool {
		if ( $draft->rooms < $record['rooms'][0] || $draft->rooms > $record['rooms'][1] || ! in_array( $size, $record['sizes'], true ) ) {
			return false;
		}

		// A house text names its number of storeys.
		if ( null !== $record['storeys'] ) {
			return $draft->floors_total >= $record['storeys'][0] && $draft->floors_total <= $record['storeys'][1];
		}

		foreach ( self::MAX_FLOORS_BY_FEATURE as $feature => $max_floors ) {
			if ( $draft->floors_total > $max_floors && in_array( $feature, $record['features'], true ) ) {
				return false;
			}
		}

		return match ( $record['floor'] ) {
			'low'   => $draft->floor <= self::LOW_FLOOR_MAX,
			'high'  => $draft->floor >= self::HIGH_FLOOR_MIN,
			'top'   => $draft->floor === $draft->floors_total,
			default => true,
		};
	}
}
