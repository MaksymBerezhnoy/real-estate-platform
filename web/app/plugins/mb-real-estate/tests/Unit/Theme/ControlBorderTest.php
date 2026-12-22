<?php
/**
 * Tests for the contrast of the form field borders.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit\Theme;

use PHPUnit\Framework\TestCase;

/**
 * The border is all that shows an empty white field on a white page, so WCAG 1.4.11 asks for 3:1.
 */
final class ControlBorderTest extends TestCase {

	private const MIN_CONTRAST = 3.0;

	/**
	 * The border stands out from every background that a field or its panel has in the theme.
	 *
	 * @dataProvider data_backgrounds
	 *
	 * @param string $background Palette slug.
	 * @return void
	 */
	public function test_contrast( string $background ): void {
		// Repository root: Theme -> Unit -> tests -> mb-real-estate -> plugins -> app -> web -> root.
		$theme = json_decode( (string) file_get_contents( dirname( __DIR__, 7 ) . '/web/app/themes/mb-real-estate-theme/theme.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.

		$palette = array_column( $theme['settings']['color']['palette'], 'color', 'slug' );
		$this->assertArrayHasKey( 'control-border', $palette );

		$luminance = array( self::luminance( $palette['control-border'] ), self::luminance( $palette[ $background ] ) );
		$contrast  = ( max( $luminance ) + 0.05 ) / ( min( $luminance ) + 0.05 );

		$this->assertGreaterThanOrEqual( self::MIN_CONTRAST, $contrast );
	}

	/**
	 * Data provider for the backgrounds.
	 *
	 * @return array<string, array{string}>
	 */
	public static function data_backgrounds(): array {
		return array(
			'field, page and search panel' => array( 'base' ),
			'calculator panel'             => array( 'surface' ),
			'section on the home page'     => array( 'primary-tint' ),
			'navy section'                 => array( 'contrast' ),
		);
	}

	/**
	 * The fields of every block with a form use that color.
	 *
	 * @dataProvider data_blocks
	 *
	 * @param string $block Block directory.
	 * @return void
	 */
	public function test_blocks_use_the_color( string $block ): void {
		$styles = (string) file_get_contents( dirname( __DIR__, 3 ) . "/blocks/{$block}/style.scss" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.

		preg_match_all( '/border: 1px solid ([^;]+);/', $styles, $matches );

		$this->assertSame( array( 'var(--wp--preset--color--control-border)' ), $matches[1] );
	}

	/**
	 * Data provider for the blocks with a form.
	 *
	 * @return array<string, array{string}>
	 */
	public static function data_blocks(): array {
		return array(
			'catalog filter' => array( 'property-grid' ),
			'home search'    => array( 'property-search' ),
			'calculator'     => array( 'mortgage-calculator' ),
		);
	}

	/**
	 * Returns the relative luminance of a color as WCAG 2 defines it.
	 *
	 * @param string $color Color, #RRGGBB.
	 * @return float
	 */
	private static function luminance( string $color ): float {
		$channels = array_map(
			static function ( string $hex ): float {
				$value = hexdec( $hex ) / 255;

				return $value <= 0.04045 ? $value / 12.92 : ( ( $value + 0.055 ) / 1.055 ) ** 2.4;
			},
			str_split( ltrim( $color, '#' ), 2 )
		);

		return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
	}
}
