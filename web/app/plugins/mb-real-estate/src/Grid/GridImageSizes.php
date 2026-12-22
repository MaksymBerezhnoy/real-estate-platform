<?php
/**
 * Photo widths in the property grid.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Grid;

defined( 'ABSPATH' ) || exit;

/**
 * Tells the browser how wide a card photo is before the styles are loaded.
 *
 * Follows the columns in blocks/property-grid/style.scss and the layout widths in theme.json.
 */
final class GridImageSizes {

	/**
	 * Up to four columns in a grid of the wide width.
	 */
	private const WIDE = '(min-width: 1320px) 300px, (min-width: 1240px) calc(25vw - 30px), (min-width: 936px) calc(33.33vw - 32px), (min-width: 632px) calc(50vw - 36px), calc(100vw - 48px)';

	/**
	 * Up to two columns in a grid of the content width.
	 */
	private const CONTENT = '(min-width: 808px) 368px, (min-width: 632px) calc(50vw - 36px), calc(100vw - 48px)';

	/**
	 * Returns the sizes attribute of a photo.
	 *
	 * @param string $align Alignment of the grid, an empty string for none.
	 * @return string
	 */
	public static function for_align( string $align ): string {
		return 'wide' === $align ? self::WIDE : self::CONTENT;
	}
}
