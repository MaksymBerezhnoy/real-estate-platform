<?php
/**
 * Initials of a name.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Card;

defined( 'ABSPATH' ) || exit;

/**
 * Makes the two characters that stand in for a logo.
 */
final class Initials {

	/**
	 * Returns the first characters of the first two words, or the first two of a single word.
	 *
	 * @param string $name Name as plain text.
	 * @return string Empty for a name without letters and digits.
	 */
	public static function of( string $name ): string {
		// An apostrophe is a part of a Ukrainian word.
		$name  = str_replace( array( "'", '’', 'ʼ' ), '', $name );
		$words = preg_split( '/[^\p{L}\p{M}\p{N}]+/u', $name, 3, PREG_SPLIT_NO_EMPTY );
		$words = false === $words ? array() : $words;
		$chars = isset( $words[1] ) ? mb_substr( $words[0], 0, 1 ) . mb_substr( $words[1], 0, 1 ) : mb_substr( $words[0] ?? '', 0, 2 );

		return mb_strtoupper( $chars );
	}
}
