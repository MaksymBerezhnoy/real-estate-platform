<?php
/**
 * Numbers in the format of the language.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Formats a number for people, as plain text.
 */
final class LocalNumber {

	/**
	 * Formats a number. In Ukrainian WordPress separates thousands with "&nbsp;": it becomes a no-break space.
	 *
	 * @param float $number   Number.
	 * @param int   $decimals Digits after the decimal point.
	 * @return string
	 */
	public static function format( float $number, int $decimals = 0 ): string {
		return html_entity_decode( number_format_i18n( $number, $decimals ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}
}
