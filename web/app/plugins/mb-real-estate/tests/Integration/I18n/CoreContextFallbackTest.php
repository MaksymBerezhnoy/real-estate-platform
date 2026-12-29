<?php
/**
 * Tests for the translations of WordPress strings that got a context.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\I18n;

use MB\RealEstate\I18n\CoreContextFallback;
use MB\RealEstate\I18n\TextDomain;
use WP_Translation_Controller;
use WP_UnitTestCase;

/**
 * Tests of the fallback for a translation of WordPress that is older than WordPress itself.
 */
final class CoreContextFallbackTest extends WP_UnitTestCase {

	/**
	 * Puts the translation of the test run back.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		unload_textdomain( 'default' );
		WP_Translation_Controller::get_instance()->set_locale( 'en_US' );
		load_default_textdomain( 'en_US' );

		parent::tear_down();
	}

	/**
	 * The booted plugin has the fallback, and only for the strings of WordPress.
	 *
	 * @return void
	 */
	public function test_booted_plugin(): void {
		$callbacks = array_merge( ...array_values( $GLOBALS['wp_filter']['gettext_with_context_default']->callbacks ?? array() ) );
		$classes   = array_map( static fn ( array $callback ): string => is_array( $callback['function'] ) ? $callback['function'][0]::class : '', $callbacks );

		$this->assertContains( CoreContextFallback::class, $classes );
		$this->assertFalse( has_filter( 'gettext_with_context' ) );
	}

	/**
	 * A translation without the context is used while the one with the context is missing.
	 *
	 * @return void
	 */
	public function test_lagging_translation(): void {
		$this->load( 'lagging' );

		$this->assertSame( 'Навігаційні стежки', $this->translate( 'aria label' ) );
		// Only the listed contexts: another one may need another word.
		$this->assertSame( 'Breadcrumbs', $this->translate( 'block title' ) );
		$this->assertSame( 'Breadcrumbs', $this->translate( 'aria label', TextDomain::DOMAIN ) );
	}

	/**
	 * The translation with the context wins once WordPress has it.
	 *
	 * @return void
	 */
	public function test_current_translation(): void {
		$this->load( 'current' );

		$this->assertSame( 'Навігаційна стежка', $this->translate( 'aria label' ) );
	}

	/**
	 * English stays as it is.
	 *
	 * @return void
	 */
	public function test_english(): void {
		$this->assertSame( 'Breadcrumbs', $this->translate( 'aria label' ) );
	}

	/**
	 * The label of the breadcrumbs block is Ukrainian with the older translation.
	 *
	 * @return void
	 */
	public function test_breadcrumbs_block(): void {
		$this->load( 'lagging' );
		$this->go_to( (string) get_permalink( self::factory()->post->create() ) );

		$this->assertStringContainsString( 'aria-label="Навігаційні стежки"', do_blocks( '<!-- wp:breadcrumbs /-->' ) );
	}

	/**
	 * Translates the label of the breadcrumbs the way WordPress does.
	 *
	 * @param string $context Context of the label.
	 * @param string $domain  Text domain.
	 * @return string
	 */
	private function translate( string $context, string $domain = 'default' ): string {
		// phpcs:ignore WordPress.WP.I18n.LowLevelTranslationFunction, WordPress.WP.I18n.NonSingularStringLiteralContext, WordPress.WP.I18n.NonSingularStringLiteralDomain -- A string of WordPress in the contexts and domains of the tests.
		return translate_with_gettext_context( 'Breadcrumbs', $context, $domain );
	}

	/**
	 * Loads a Ukrainian translation of WordPress.
	 *
	 * @param string $name Name of the fixture.
	 * @return void
	 */
	private function load( string $name ): void {
		unload_textdomain( 'default' );
		$this->assertTrue( load_textdomain( 'default', __DIR__ . "/fixtures/core/$name-uk.mo", 'uk' ) );
	}
}
