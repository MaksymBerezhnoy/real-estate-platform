<?php
/**
 * Tests for the languages of the site.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Polylang;

use MB\RealEstate\Cli\LanguagesCommand;
use MB\RealEstate\I18n\LanguageSetup;
use MB\RealEstate\I18n\TranslatedContent;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexLanguage;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Feature;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use MB\RealEstate\Tests\Integration\Cli\FakeCli;
use PLL_Admin;
use PLL_Model;
use Polylang;
use WP_Syntex\Polylang\Options\Options;
use WP_UnitTestCase;

/**
 * Languages tests with the real Polylang.
 */
final class LanguagesTest extends WP_UnitTestCase {

	/**
	 * Command under test.
	 *
	 * @var LanguagesCommand
	 */
	private LanguagesCommand $command;

	/**
	 * Property and district created before the languages.
	 *
	 * @var array{property: int, district: int}
	 */
	private array $existing;

	/**
	 * Creates content without a language, runs the command and starts Polylang as the next request would.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		if ( ! class_exists( Polylang::class ) ) {
			$this->markTestSkipped( 'Polylang is not installed or the suite does not run alone: use "composer test:polylang".' );
		}

		require_once dirname( __DIR__ ) . '/fixtures/wp-cli.php';

		$this->set_permalink_structure( '/%postname%/' );
		$this->start_polylang();
		$this->existing = array(
			'property' => self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) ),
			'district' => self::factory()->term->create( array( 'taxonomy' => Location::TAXONOMY ) ),
		);

		// A visit before the command: the object cache remembers that there is no language.
		update_object_term_cache( array( $this->existing['property'] ), Property::POST_TYPE );
		update_object_term_cache( array( $this->existing['district'] ), 'term' );

		FakeCli::take();
		$this->command = new LanguagesCommand( new LanguageSetup() );
		$this->command->setup();
		$this->start_polylang();
	}

	/**
	 * The command creates both languages and gives the existing content the default one.
	 *
	 * @return void
	 */
	public function test_setup(): void {
		$output = implode( "\n", FakeCli::take() );

		$this->assertStringContainsString( 'Success: Created languages: uk, en.', $output );
		$this->assertStringContainsString( 'The site language is not Ukrainian', $output );
		$this->assertSame( array( 'uk', 'en' ), pll_languages_list() );
		$this->assertSame( array( 'uk', 'en_US' ), pll_languages_list( array( 'fields' => 'locale' ) ) );
		$this->assertSame( 'uk', pll_default_language() );
		$this->assertSame( 'uk', pll_get_post_language( $this->existing['property'] ) );
		$this->assertSame( 'uk', pll_get_term_language( $this->existing['district'] ) );
		$this->assertTrue( has_term( 'uk', 'language', $this->existing['property'] ) );
		$this->assertSame( 'uk', ( new IndexLanguage() )->of_property( $this->existing['property'] ) );
	}

	/**
	 * Only English has a prefix in the address, and files are not translated.
	 *
	 * @return void
	 */
	public function test_addresses(): void {
		$this->assertSame( home_url( '/' ), pll_home_url( 'uk' ) );
		$this->assertSame( home_url( '/en/' ), pll_home_url( 'en' ) );
		$this->assertFalse( pll_is_translated_post_type( 'attachment' ) );
	}

	/**
	 * A second run creates nothing and keeps the language of a translation.
	 *
	 * @return void
	 */
	public function test_setup_is_idempotent(): void {
		$english   = $this->create_translation();
		$languages = get_terms(
			array(
				'taxonomy'   => 'language',
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);
		$options   = get_option( 'polylang' );

		FakeCli::take();
		$this->command->setup();

		$output = FakeCli::take();
		$this->assertCount( 1, $output );
		$this->assertStringStartsWith( 'Success: Created languages: none. Ukrainian assigned to 0 posts and 0 terms', $output[0] );
		$this->assertSame(
			$languages,
			get_terms(
				array(
					'taxonomy'   => 'language',
					'hide_empty' => false,
					'fields'     => 'ids',
				)
			)
		);
		$this->assertSame( $options, get_option( 'polylang' ) );
		$this->assertSame( 'en', pll_get_post_language( $english ) );
	}

	/**
	 * The status names the languages and counts the content without one.
	 *
	 * @return void
	 */
	public function test_status(): void {
		$this->create_translation();
		FakeCli::take();

		$this->command->status( array(), array( 'format' => 'json' ) );
		$status = json_decode( FakeCli::take()[0], true );

		$this->assertSame( array( 'uk', 'en' ), array_column( $status['languages'], 'code' ) );
		$this->assertSame( array( true, false ), array_column( $status['languages'], 'is_default' ) );
		$this->assertSame( array( 1, 1 ), array_column( $status['languages'], 'properties' ) );
		$this->assertSame(
			array(
				'posts' => 0,
				'terms' => 0,
			),
			$status['without_language']
		);

		$this->command->status( array(), array() );
		$output = FakeCli::take();

		$this->assertStringStartsWith( 'uk (uk), default: ', $output[0] );
		$this->assertStringStartsWith( 'en (en_US): ', $output[1] );
		$this->assertSame( 'Without a language: 0 posts, 0 terms', $output[2] );
	}

	/**
	 * Properties and their terms are translated, agencies are not.
	 *
	 * @return void
	 */
	public function test_translated_content(): void {
		$this->assertTrue( pll_is_translated_post_type( Property::POST_TYPE ) );
		$this->assertTrue( pll_is_translated_taxonomy( PropertyType::TAXONOMY ) );
		$this->assertTrue( pll_is_translated_taxonomy( Location::TAXONOMY ) );
		$this->assertTrue( pll_is_translated_taxonomy( Feature::TAXONOMY ) );
		$this->assertFalse( pll_is_translated_taxonomy( Agency::TAXONOMY ) );
	}

	/**
	 * Numbers and flags changed in one language reach the other in both directions, the address does not.
	 *
	 * @return void
	 */
	public function test_shared_meta(): void {
		$ukrainian = $this->existing['property'];
		$english   = $this->create_translation();

		foreach ( MetaKey::cases() as $index => $key ) {
			$value = match ( $key->type() ) {
				'string'  => 'Khreshchatyk Street, 1',
				'boolean' => true,
				default   => $index + 10,
			};

			update_post_meta( $ukrainian, $key->value, $value );

			$this->assertEquals(
				MetaKey::Address === $key ? '' : $value,
				get_post_meta( $english, $key->value, true ),
				$key->value
			);
		}

		update_post_meta( $english, MetaKey::Price->value, 95000 );

		$this->assertEquals( 95000, get_post_meta( $ukrainian, MetaKey::Price->value, true ) );
	}

	/**
	 * Values of a post that is not a property stay per language.
	 *
	 * @return void
	 */
	public function test_other_posts_share_nothing(): void {
		$this->assertSame( array( 'mbre_test' ), ( new TranslatedContent() )->share_meta( array( 'mbre_test' ), true, self::factory()->post->create() ) );
	}

	/**
	 * Creates the English translation of the existing property.
	 *
	 * @return int
	 */
	private function create_translation(): int {
		$english = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );

		pll_set_post_language( $english, 'en' );
		pll_save_post_translations(
			array(
				'uk' => $this->existing['property'],
				'en' => $english,
			)
		);

		return $english;
	}

	/**
	 * Starts Polylang with the saved options and languages. It loads its synchronization only when there are languages.
	 *
	 * @return void
	 */
	private function start_polylang(): void {
		$options  = new Options();
		$polylang = ( new Polylang() )->init_context( PLL_Admin::class, new PLL_Model( $options ) );

		// Polylang loads a module once per process.
		require WP_PLUGIN_DIR . '/polylang/src/modules/sync/load.php';
	}
}
