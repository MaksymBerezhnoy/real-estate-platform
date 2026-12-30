<?php
/**
 * Tests for the language of the card field of the property search endpoint.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Polylang;

use MB\RealEstate\I18n\LanguageSetup;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexLanguage;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Tests\Integration\Blocks\SourceBlocks;
use PLL_Admin;
use PLL_Model;
use Polylang;
use RuntimeException;
use WP_Locale_Switcher;
use WP_REST_Request;
use WP_Syntex\Polylang\Options\Options;
use WP_UnitTestCase;

/**
 * Tests of "card_html" with the real Polylang: a request to the REST API has the locale of the site, not of its "lang".
 */
final class CardLanguageTest extends WP_UnitTestCase {

	use SourceBlocks;

	/**
	 * Locale switcher of the test site, replaced for the test.
	 *
	 * @var WP_Locale_Switcher|null
	 */
	private ?WP_Locale_Switcher $locale_switcher = null;

	/**
	 * Creates the languages and starts Polylang as the next request would.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		if ( ! class_exists( Polylang::class ) ) {
			$this->markTestSkipped( 'The suite needs a process of its own: use "composer test:polylang".' );
		}

		$this->start_polylang();
		( new LanguageSetup() )->run();
		$this->start_polylang();
		$this->register_source_blocks();

		// The test site keeps the plugin outside its plugins directory, so the translations are named by their path.
		load_plugin_textdomain( 'mb-real-estate', false, plugin_basename( dirname( __DIR__, 2 ) . '/languages' ) );

		/*
		 * The translations of the plugin are in the repository; those of WordPress may not be installed here,
		 * and WordPress switches only to a locale it had when it started.
		 */
		add_filter( 'get_available_languages', static fn ( array $locales ): array => array_merge( $locales, array( 'uk' ) ) );
		$this->locale_switcher = $GLOBALS['wp_locale_switcher'];
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- A fresh core switcher, restored in tear_down().
		$GLOBALS['wp_locale_switcher'] = new WP_Locale_Switcher();
		$GLOBALS['wp_locale_switcher']->init();
	}

	/**
	 * Puts the built blocks back.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->restore_built_blocks();

		if ( null !== $this->locale_switcher ) {
			$GLOBALS['wp_locale_switcher'] = $this->locale_switcher; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Restores the core switcher.
		}

		parent::tear_down();
	}

	/**
	 * The texts of a card are in the language of the request, and the locale of the request is back afterwards.
	 *
	 * @return void
	 */
	public function test_card_in_the_language_of_the_request(): void {
		$language = new IndexLanguage();
		$this->assertSame( array( 'uk', 'en_US', '' ), array( $language->locale( 'uk' ), $language->locale( 'en' ), $language->locale( 'de' ) ) );

		$post_ids = array();

		foreach ( array( 'uk', 'en' ) as $code ) {
			$post_ids[ $code ] = self::factory()->post->create(
				array(
					'post_type'  => Property::POST_TYPE,
					'meta_input' => array(
						MetaKey::Rooms->value => 2,
						MetaKey::Area->value  => 62,
					),
				)
			);
			pll_set_post_language( $post_ids[ $code ], $code );
		}

		$table = new IndexTable();
		$table->write( $table->name(), ( new RowBuilder() )->build_many( array_values( $post_ids ) ) );
		( new IndexState() )->mark_complete( microtime( true ) );

		$texts  = array(
			'uk' => array( '2 кімн.', '62 м²' ),
			'en' => array( '2 rooms', '62 m²' ),
		);
		$locale = determine_locale();

		// Twice: the second request for a language finds its translations still there.
		foreach ( array( 'uk', 'en', 'uk', 'en' ) as $code ) {
			$request = new WP_REST_Request( 'GET', '/mbre/v1/properties' );
			$request->set_query_params(
				array(
					'lang'    => $code,
					'_fields' => 'id,card_html',
				)
			);
			$items = rest_do_request( $request )->get_data();

			$this->assertSame( array( $post_ids[ $code ] ), array_column( $items, 'id' ) );

			foreach ( $texts[ $code ] as $text ) {
				$this->assertStringContainsString( $text, $items[0]['card_html'], $code );
			}

			$this->assertSame( $locale, determine_locale(), 'The rest of the request keeps its locale.' );
		}
	}

	/**
	 * A card that throws leaves the locale of the request as it was.
	 *
	 * @return void
	 */
	public function test_locale_is_restored_after_a_failure(): void {
		$post_id = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
		pll_set_post_language( $post_id, 'uk' );

		$table = new IndexTable();
		$table->write( $table->name(), ( new RowBuilder() )->build_many( array( $post_id ) ) );
		( new IndexState() )->mark_complete( microtime( true ) );

		$locale = determine_locale();
		$inside = '';
		add_filter(
			'render_block_mbre/property-card',
			static function ( string $html ) use ( &$inside ): string {
				$inside = determine_locale();

				if ( 'uk' === $inside ) {
					throw new RuntimeException( 'A filter of the card failed.' );
				}

				return $html;
			}
		);

		$request = new WP_REST_Request( 'GET', '/mbre/v1/properties' );
		$request->set_query_params(
			array(
				'lang'    => 'uk',
				'_fields' => 'card_html',
			)
		);

		try {
			rest_do_request( $request );
			$this->fail( 'The failure of the card is not hidden.' );
		} catch ( RuntimeException $failure ) {
			$this->assertSame( 'A filter of the card failed.', $failure->getMessage() );
		}

		$this->assertSame( 'uk', $inside, 'The card was rendered in the language of the request.' );
		$this->assertNotSame( 'uk', $locale );
		$this->assertSame( $locale, determine_locale() );
	}

	/**
	 * Starts Polylang with the stored languages.
	 *
	 * @return void
	 */
	private function start_polylang(): void {
		$options = new Options();
		( new Polylang() )->init_context( PLL_Admin::class, new PLL_Model( $options ) );
	}
}
