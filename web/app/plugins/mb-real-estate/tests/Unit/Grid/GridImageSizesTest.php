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
		$theme   = json_decode( (string) file_get_contents( self::THEME_JSON ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		$layout  = $theme['settings']['layout'];
		$spacing = array_column( $theme['settings']['spacing']['spacingSizes'], 'size', 'slug' );
		$padding = $theme['styles']['spacing']['padding'];
		$gap     = (int) $spacing['60'];
		$margins = (int) $spacing[ basename( strtr( $padding['left'], '|', '/' ) ) ] + (int) $spacing[ basename( strtr( $padding['right'], '|', '/' ) ) ];
		$widths  = array(
			'wide' => (int) $layout['wideSize'],
			''     => (int) $layout['contentSize'],
		);

		foreach ( $widths as $align => $max_width ) {
			for ( $screen = 320; $screen <= 1920; $screen++ ) {
				// A column is at least 280px wide, as in the prototype.
				$grid    = min( $max_width, $screen - $margins );
				$columns = max( 1, intdiv( $grid + $gap, 280 + $gap ) );

				$this->assertEqualsWithDelta( ( $grid - $gap * ( $columns - 1 ) ) / $columns, $this->evaluate( GridImageSizes::for_align( $align ), $screen ), 0.5, "Align '$align', screen {$screen}px" );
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
