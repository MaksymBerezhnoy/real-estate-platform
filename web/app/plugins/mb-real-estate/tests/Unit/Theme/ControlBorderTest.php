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
	 * Fields, selects, chips, filter buttons and page links, also with a modifier: "__page", but not "__pages" or "__page-list".
	 */
	private const CONTROLS = '/__(control|text|floor|button|page|room|radio|price|slider)(--[\w-]+)?(?![\w-])/';

	/**
	 * The color of a control, or the dark one of a chosen chip and the current page.
	 */
	private const ALLOWED = '/ ?var\(--wp--preset--color--(control-border|contrast)\)$/';

	/**
	 * The color of a field with a wrong value.
	 */
	private const ALLOWED_INVALID = '/ ?var\(--wp--preset--color--error\)$/';

	/**
	 * The border stands out from every background that a field or its panel has in the theme.
	 *
	 * @dataProvider data_backgrounds
	 *
	 * @param string $background Palette slug.
	 * @return void
	 */
	public function test_contrast( string $background ): void {
		$this->assertGreaterThanOrEqual( self::MIN_CONTRAST, self::contrast( 'control-border', $background ) );
	}

	/**
	 * The message about a wrong value is text, so WCAG 1.4.3 asks for 4.5:1. The border of its field needs less.
	 *
	 * @dataProvider data_error_backgrounds
	 *
	 * @param string $background Palette slug of the background.
	 * @return void
	 */
	public function test_error_contrast( string $background ): void {
		$this->assertGreaterThanOrEqual( 4.5, self::contrast( 'error', $background ) );
	}

	/**
	 * Data provider for the backgrounds of an error.
	 *
	 * @return array<string, array{string}>
	 */
	public static function data_error_backgrounds(): array {
		return array(
			'field and page' => array( 'base' ),
			'light panel'    => array( 'surface' ),
		);
	}

	/**
	 * Returns the contrast of two colors of the palette.
	 *
	 * @param string $color      Palette slug.
	 * @param string $background Palette slug.
	 * @return float
	 */
	private static function contrast( string $color, string $background ): float {
		// Repository root: Theme -> Unit -> tests -> mb-real-estate -> plugins -> app -> web -> root.
		$theme = json_decode( (string) file_get_contents( dirname( __DIR__, 7 ) . '/web/app/themes/mb-real-estate-theme/theme.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.

		$palette = array_column( $theme['settings']['color']['palette'], 'color', 'slug' );
		self::assertArrayHasKey( $color, $palette );

		$luminance = array( self::luminance( $palette[ $color ] ), self::luminance( $palette[ $background ] ) );

		return ( max( $luminance ) + 0.05 ) / ( min( $luminance ) + 0.05 );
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
	 * The controls of a block have a border of that color, and no rule gives them a paler one.
	 *
	 * @dataProvider data_controls
	 *
	 * @param string   $block    Block directory.
	 * @param string[] $controls Selectors of the controls with a border, without the block class.
	 * @return void
	 */
	public function test_controls_use_the_color( string $block, array $controls ): void {
		$bordered = array();

		foreach ( self::border_colors( $block ) as list( $selector, $property, $value ) ) {
			if ( 1 !== preg_match( self::CONTROLS, $selector ) ) {
				continue;
			}

			$allowed = str_ends_with( $selector, '[aria-invalid="true"]' ) ? self::ALLOWED_INVALID : self::ALLOWED;
			$this->assertMatchesRegularExpression( $allowed, $value, "{$selector} { {$property} }" );

			if ( 'border' === $property && str_ends_with( $value, '--control-border)' ) ) {
				$bordered[] = $selector;
			}
		}

		$expected = array_map( static fn ( string $control ): string => ".mbre-{$block}{$control}", $controls );

		$this->assertSame( array(), array_diff( $expected, $bordered ), 'Controls without the border.' );
	}

	/**
	 * Data provider for the blocks with a form.
	 *
	 * @return array<string, array{string, string[]}>
	 */
	public static function data_controls(): array {
		return array(
			'catalog filter' => array( 'property-grid', array( '__control', '__button', '__page', '__room span' ) ),
			'home search'    => array( 'property-search', array( '__control' ) ),
			'calculator'     => array( 'mortgage-calculator', array( '__price' ) ),
		);
	}

	/**
	 * Returns the declarations of a block that set a border color, one for every selector.
	 *
	 * @param string $block Block directory.
	 * @return array<int, array{string, string, string}> Selector, property and value.
	 */
	private static function border_colors( string $block ): array {
		$styles = (string) file_get_contents( dirname( __DIR__, 3 ) . "/blocks/{$block}/style.scss" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		$styles = (string) preg_replace( '~/\*.*?\*/|(?<!:)//[^\n]*~s', '', $styles );
		$parts  = (array) preg_split( '/([{};])/', $styles, -1, PREG_SPLIT_DELIM_CAPTURE );
		$levels = array( array( '' ) );
		$found  = array();

		// Every text is followed by the character that ends it.
		foreach ( array_chunk( $parts, 2 ) as $part ) {
			$text = trim( (string) $part[0] );
			$end  = $part[1] ?? '';

			if ( '{' === $end ) {
				$levels[] = self::nested( (array) end( $levels ), $text );
				continue;
			}

			if ( 1 === preg_match( '/^(border(?:-(?!radius|width|style|collapse|spacing)[a-z-]+)?):\s*(.+)$/s', $text, $match ) ) {
				foreach ( (array) end( $levels ) as $selector ) {
					$found[] = array( $selector, $match[1], $match[2] );
				}
			}

			if ( '}' === $end ) {
				array_pop( $levels );
			}
		}

		return $found;
	}

	/**
	 * Returns the full selectors of a nested rule. A media query keeps those of its parent.
	 *
	 * @param string[] $parents Selectors of the parent rule.
	 * @param string   $rule    Selector list as written.
	 * @return string[]
	 */
	private static function nested( array $parents, string $rule ): array {
		if ( str_starts_with( $rule, '@' ) ) {
			return $parents;
		}

		$selectors = array();

		foreach ( $parents as $parent ) {
			foreach ( explode( ',', $rule ) as $selector ) {
				$selector    = trim( $selector );
				$selectors[] = str_contains( $selector, '&' ) ? str_replace( '&', $parent, $selector ) : trim( "{$parent} {$selector}" );
			}
		}

		return $selectors;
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
