<?php
/**
 * Tests for the photo widths of the property grid.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit\Grid;

use MB\RealEstate\Grid\GridImageSizes;
use PHPUnit\Framework\TestCase;

/**
 * Grid image sizes tests.
 */
final class GridImageSizesTest extends TestCase {

	private const THEME_JSON = __DIR__ . '/../../../../../themes/mb-real-estate-theme/theme.json';

	/**
	 * On every screen the browser is told the width that the columns of the grid really have.
	 *
	 * @return void
	 */
	public function test_sizes_match_the_columns(): void {
		$layout = json_decode( (string) file_get_contents( self::THEME_JSON ), true )['settings']['layout']; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.

		foreach ( array(
			'wide' => (int) $layout['wideSize'],
			''     => (int) $layout['contentSize'],
		) as $align => $max_width ) {
			for ( $screen = 320; $screen <= 1920; $screen++ ) {
				// The page padding is 24px on each side, and so is the gap; a column is at least 280px wide.
				$grid    = min( $max_width, $screen - 48 );
				$columns = max( 1, intdiv( $grid + 24, 280 + 24 ) );

				$this->assertEqualsWithDelta( ( $grid - 24 * ( $columns - 1 ) ) / $columns, $this->evaluate( GridImageSizes::for_align( $align ), $screen ), 0.5, "Align '$align', screen {$screen}px" );
			}
		}
	}

	/**
	 * Evaluates a sizes attribute the way a browser does: the first matching condition wins.
	 *
	 * @param string $sizes  Attribute value.
	 * @param int    $screen Screen width.
	 * @return float
	 */
	private function evaluate( string $sizes, int $screen ): float {
		foreach ( explode( ', ', $sizes ) as $size ) {
			$this->assertSame( 1, preg_match( '/^(?:\(min-width: (\d+)px\) )?(?:(\d+)px|calc\(([\d.]+)vw - (\d+)px\))$/', $size, $match ), $size );

			if ( $screen >= (int) $match[1] ) {
				return '' !== $match[2] ? (float) $match[2] : (float) $match[3] * $screen / 100 - (int) $match[4];
			}
		}

		return 0;
	}
}
