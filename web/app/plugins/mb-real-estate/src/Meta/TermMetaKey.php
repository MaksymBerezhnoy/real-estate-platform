<?php
/**
 * Term meta keys.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Meta;

use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Location;

defined( 'ABSPATH' ) || exit;

/**
 * Meta keys of the terms. The values are stored in the database: do not rename.
 */
enum TermMetaKey: string {

	case OtherNames = 'mbre_other_names';
	case Phone      = 'mbre_phone';

	/**
	 * Longest stored value in characters.
	 */
	private const MAX_LENGTH = 100;

	/**
	 * Returns the taxonomy whose terms have the value.
	 *
	 * @return string
	 */
	public function taxonomy(): string {
		return match ( $this ) {
			self::OtherNames => Location::TAXONOMY,
			self::Phone      => Agency::TAXONOMY,
		};
	}

	/**
	 * Returns the label of the field on the screens of a term.
	 *
	 * @return string
	 */
	public function label(): string {
		return match ( $this ) {
			self::OtherNames => __( 'Other names', 'mb-real-estate' ),
			self::Phone      => __( 'Phone', 'mb-real-estate' ),
		};
	}

	/**
	 * Returns a human-readable description for the REST schema and the screens of a term.
	 *
	 * @return string
	 */
	public function description(): string {
		return match ( $this ) {
			self::OtherNames => __( 'What else people call the district, separated by commas. The text search finds its properties by these names.', 'mb-real-estate' ),
			self::Phone      => __( 'Phone number for buyers, on the page of every property of the agency.', 'mb-real-estate' ),
		};
	}

	/**
	 * Casts a raw value to a short text; a phone keeps only what a number is written with.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public function sanitize( mixed $value ): string {
		$text = sanitize_text_field( is_scalar( $value ) ? (string) $value : '' );

		if ( self::Phone === $this ) {
			$text = (string) preg_replace( '/[^0-9+() -]/', '', $text );
		}

		return trim( mb_substr( trim( $text ), 0, self::MAX_LENGTH, 'UTF-8' ) );
	}

	/**
	 * Returns the value of a term. A direct import may bypass the rules of a saved value, so they are applied here too.
	 *
	 * @param int $term_id Term ID.
	 * @return string Empty when there is none.
	 *
	 * @phpstan-impure
	 */
	public function of( int $term_id ): string {
		return $this->sanitize( get_term_meta( $term_id, $this->value, true ) );
	}
}
