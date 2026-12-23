<?php
/**
 * Tests for the languages of the site.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Polylang;

use MB\RealEstate\Cli\LanguagesCommand;
use MB\RealEstate\I18n\CoreTranslations;
use MB\RealEstate\I18n\LanguageSetup;
use MB\RealEstate\I18n\TranslatedContent;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\Meta\PropertyMeta;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexLanguage;
use MB\RealEstate\Search\IndexRebuilder;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexSync;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\LanguagesLostException;
use MB\RealEstate\Search\LocationSync;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Feature;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use MB\RealEstate\Tests\Integration\Cli\CommandStopped;
use MB\RealEstate\Tests\Integration\Cli\FakeCli;
use MB\RealEstate\Tests\Integration\Search\BreaksQueries;
use MB\RealEstate\Tests\Integration\Search\DetachSync;
use PLL_Admin;
use PLL_Admin_Classic_Editor;
use PLL_Admin_Filters_Post;
use PLL_Admin_Links;
use PLL_Frontend_Links;
use PLL_Model;
use PLL_Sync_Post_Metas;
use Polylang;
use RuntimeException;
use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_Syntex\Polylang\Model\Languages;
use WP_Syntex\Polylang\Options\Options;
use WP_UnitTestCase;
use WPDieException;

/**
 * Languages tests with the real Polylang.
 */
final class LanguagesTest extends WP_UnitTestCase {

	use BreaksQueries;
	use DetachSync;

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
			$this->markTestSkipped( 'The suite needs a process of its own: use "composer test:polylang".' );
		}

		require_once dirname( __DIR__ ) . '/fixtures/wp-cli.php';

		// WordPress unregisters the meta keys after each test.
		( new PropertyMeta() )->register_meta();
		$this->set_permalink_structure( '/%postname%/' );
		$this->start_polylang();
		$this->existing = array(
			'property' => self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) ),
			'district' => self::factory()->term->create( array( 'taxonomy' => Location::TAXONOMY ) ),
		);

		// A visit before the command: the object cache remembers that there is no language.
		update_object_term_cache( array( $this->existing['property'] ), Property::POST_TYPE );
		update_object_term_cache( array( $this->existing['district'] ), 'term' );

		// The translations of WordPress are on the disk, and the command never reaches the network.
		add_filter( 'get_available_languages', array( $this, 'add_translations' ) );
		add_filter( 'translations_api', static fn (): WP_Error => new WP_Error( 'mbre_test', 'No network.' ) );

		FakeCli::take();
		$this->command = new LanguagesCommand( new LanguageSetup(), new CoreTranslations() );
		$this->command->setup();
		$this->start_polylang();
	}

	/**
	 * Adds the translations of WordPress that the languages of the tests need.
	 *
	 * @param array<int, string> $locales Locales with a translation on the disk.
	 * @return array<int, string>
	 */
	public function add_translations( array $locales ): array {
		return array( ...$locales, 'uk', 'en_GB' );
	}

	/**
	 * The command creates both languages and gives the existing content the default one.
	 *
	 * @return void
	 */
	public function test_setup(): void {
		$output = implode( "\n", FakeCli::take() );

		$this->assertStringContainsString( 'Created languages: uk, en.', $output );
		$this->assertStringContainsString( 'Success: Downloaded translations of WordPress: none.', $output );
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
		$this->assertCount( 2, $output );
		$this->assertStringStartsWith( 'Created languages: none. Ukrainian assigned to 0 posts and 0 terms', $output[0] );
		$this->assertSame( 'Success: Downloaded translations of WordPress: none.', $output[1] );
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
	 * Without the translation of WordPress the command stops with an error, but first tells what it has changed.
	 *
	 * The next run finds no content without a language, so it could not repeat the warning about the index.
	 *
	 * @return void
	 */
	public function test_setup_needs_the_translation_of_wordpress(): void {
		remove_filter( 'get_available_languages', array( $this, 'add_translations' ) );
		wp_delete_object_term_relationships( $this->existing['property'], 'language' );
		// Polylang keeps the list of posts without a language until a post changes.
		clean_post_cache( $this->existing['property'] );
		FakeCli::take();

		try {
			$this->command->setup();
			$this->fail( 'The command has to stop.' );
		} catch ( CommandStopped $exception ) {
			$this->assertStringContainsString( 'WordPress could not download its translation', $exception->getMessage() );
		}

		$output = FakeCli::take();
		$this->assertCount( 2, $output );
		$this->assertStringStartsWith( 'Created languages: none. Ukrainian assigned to 1 posts and 0 terms', $output[0] );
		$this->assertStringContainsString( 'the catalog stays empty until "wp mbre index rebuild"', $output[1] );
		$this->start_polylang();
		$this->assertSame( array( 'uk', 'en' ), pll_languages_list() );
		$this->assertSame( 'uk', pll_get_post_language( $this->existing['property'] ) );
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
	 * Saving an empty translation, linked to a filled one later, does not erase the values of the other.
	 *
	 * @dataProvider data_empty_translations
	 *
	 * @param bool $has_defaults Whether the editor has stored the default of every field.
	 * @return void
	 */
	public function test_empty_translation_erases_nothing( bool $has_defaults ): void {
		$ukrainian = $this->existing['property'];
		$english   = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
		pll_set_post_language( $english, 'en' );
		$this->fill( $ukrainian );
		$values = get_post_meta( $ukrainian );

		if ( $has_defaults ) {
			$this->store_defaults( $english );
		}

		$this->link( $english );
		wp_update_post( array( 'ID' => $english ) );
		$this->assertSame( $values, get_post_meta( $ukrainian ), 'After saving the translation.' );

		// The panel of the open editor still has the defaults and sends all of them.
		$this->store_defaults( $english );
		wp_update_post( array( 'ID' => $english ) );
		$this->assertSame( $values, get_post_meta( $ukrainian ), 'After saving the fields of the translation.' );

		wp_update_post( array( 'ID' => $ukrainian ) );
		$this->assertEquals( $values[ MetaKey::Price->value ], get_post_meta( $english, MetaKey::Price->value, false ) );
		$this->assertEquals( $values[ MetaKey::Sold->value ], get_post_meta( $english, MetaKey::Sold->value, false ) );
	}

	/**
	 * Data for test_empty_translation_erases_nothing().
	 *
	 * @return array<string, array{bool}>
	 */
	public static function data_empty_translations(): array {
		return array(
			'nothing stored'  => array( false ),
			'defaults stored' => array( true ),
		);
	}

	/**
	 * A value that is deleted or set to its default in one language changes in the other too.
	 *
	 * @return void
	 */
	public function test_deliberate_removal_is_shared(): void {
		$ukrainian = $this->existing['property'];
		$english   = $this->create_translation();
		$this->fill( $ukrainian );

		delete_post_meta( $english, MetaKey::Price->value );
		update_post_meta( $english, MetaKey::PreviousPrice->value, 0 );
		update_post_meta( $english, MetaKey::Sold->value, false );
		wp_update_post( array( 'ID' => $english ) );

		$this->assertFalse( metadata_exists( 'post', $ukrainian, MetaKey::Price->value ) );
		$this->assertEquals( 0, get_post_meta( $ukrainian, MetaKey::PreviousPrice->value, true ) );
		$this->assertFalse( (bool) get_post_meta( $ukrainian, MetaKey::Sold->value, true ) );
		$this->assertNotEmpty( get_post_meta( $ukrainian, MetaKey::Area->value, true ) );
	}

	/**
	 * The address stays per language also when Polylang synchronizes all custom fields.
	 *
	 * @return void
	 */
	public function test_address_with_synchronized_custom_fields(): void {
		$ukrainian = $this->existing['property'];
		$english   = $this->create_translation();
		$options   = new Options();
		$options->set( 'sync', array( 'post_meta' ) );
		$options->save_all();
		$this->start_polylang();

		update_post_meta( $ukrainian, MetaKey::Address->value, 'Ukrainian address' );
		update_post_meta( $english, MetaKey::Address->value, 'English address' );
		update_post_meta( $ukrainian, 'other_field', 'Shared' );
		wp_update_post( array( 'ID' => $english ) );

		$this->assertSame( 'Ukrainian address', get_post_meta( $ukrainian, MetaKey::Address->value, true ) );
		$this->assertSame( 'English address', get_post_meta( $english, MetaKey::Address->value, true ) );
		$this->assertSame( 'Shared', get_post_meta( $english, 'other_field', true ), 'The setting is on.' );
	}

	/**
	 * A new translation starts with every value of the original, the address included.
	 *
	 * @return void
	 */
	public function test_new_translation_is_filled(): void {
		$english = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
		$this->fill( $this->existing['property'] );

		( new PLL_Sync_Post_Metas( $GLOBALS['polylang'] ) )->copy( $this->existing['property'], $english, 'en' );

		foreach ( MetaKey::cases() as $key ) {
			$this->assertSame( get_post_meta( $this->existing['property'], $key->value, false ), get_post_meta( $english, $key->value, false ), $key->value );
		}
	}

	/**
	 * A value cleared in a new translation before its first save does not reach the original.
	 *
	 * @return void
	 */
	public function test_value_cleared_before_the_first_save_stays_in_the_original(): void {
		// A known limit, see "Languages" in the README: change this test when the first save shares cleared values.
		$original = $this->existing['property'];
		$this->fill( $original );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$english = $this->open_new_translation( $original );
		$this->assertTrue( (bool) get_post_meta( $english, MetaKey::Sold->value, true ), 'The form starts with the values of the original.' );

		// The editor sends the fields first, and then the form of Polylang with the link.
		$request = new WP_REST_Request( 'POST', rest_get_route_for_post( $english ) );
		$request->set_param( 'status', 'publish' );
		$request->set_param(
			'meta',
			array(
				MetaKey::Sold->value  => false,
				MetaKey::Price->value => 99,
			)
		);
		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		$this->assertSame( array( 'en' => $english ), pll_get_post_translations( $english ) );
		$this->submit_languages( $english, $original );
		wp_update_post( array( 'ID' => $english ) );

		$this->assertTrue( (bool) get_post_meta( $original, MetaKey::Sold->value, true ) );
		$this->assertFalse( (bool) get_post_meta( $english, MetaKey::Sold->value, true ) );
		$this->assertEquals( 99, get_post_meta( $original, MetaKey::Price->value, true ), 'A filled value is shared.' );

		wp_update_post( array( 'ID' => $original ) );
		$this->assertTrue( (bool) get_post_meta( $english, MetaKey::Sold->value, true ) );
	}

	/**
	 * The translation of a protected property has its password before anything can publish it.
	 *
	 * @return void
	 */
	public function test_new_translation_of_a_protected_property_is_never_open(): void {
		$original = $this->existing['property'];
		$sync     = $this->start_index();
		$this->fill( $original );
		// WordPress removes a backslash from data without additional slashes.
		$this->set_password( $original, 'one\two' );
		$this->log_in();

		$english = $this->open_new_translation( $original );
		$this->assertSame( 'one\two', get_post( $english )->post_password );

		// The first request of the editor publishes the translation, and it is not linked yet.
		$this->save_in_editor( $english, array( 'status' => 'publish' ) );
		$this->assertSame( array( 'en' => $english ), pll_get_post_translations( $english ) );
		$this->assert_protected( $english );

		$this->submit_languages( $english, $original );
		wp_update_post( array( 'ID' => $english ) );
		$sync->flush();

		$this->assert_protected( $original );
		$this->assert_protected( $english );
		$this->assertSame( array(), $this->indexed() );
	}

	/**
	 * A password set or removed in one language is set or removed in the other by the same save.
	 *
	 * @dataProvider data_languages
	 *
	 * @param string $code Language that the editor saves.
	 * @return void
	 */
	public function test_password_is_shared( string $code ): void {
		$posts = array(
			'uk' => $this->existing['property'],
			'en' => $this->create_translation(),
		);
		$sync  = $this->start_index();
		$this->fill( $posts['uk'] );
		update_post_meta( $posts['uk'], MetaKey::Sold->value, false );
		$sync->flush();
		$this->assertSame( array_values( $posts ), $this->indexed() );
		$this->log_in();

		foreach ( array( 'first', 'second' ) as $password ) {
			$this->save_in_editor( $posts[ $code ], array( 'password' => $password ) );
			$sync->flush();

			$this->assertSame( array( $password, $password ), array( get_post( $posts['uk'] )->post_password, get_post( $posts['en'] )->post_password ) );
			$this->assert_protected( $posts['uk'] );
			$this->assert_protected( $posts['en'] );
			$this->assertSame( array(), $this->indexed() );
		}

		$this->save_in_editor( $posts[ $code ], array( 'password' => '' ) );
		$sync->flush();

		$this->assertTrue( Property::is_public( get_post( $posts['uk'] ) ) );
		$this->assertTrue( Property::is_public( get_post( $posts['en'] ) ) );
		$this->assertSame( array_values( $posts ), $this->indexed() );
	}

	/**
	 * Linking an open property to a protected one protects both, and the values of the saved one still win.
	 *
	 * @dataProvider data_languages
	 *
	 * @param string $code Language that is saved after the linking.
	 * @return void
	 */
	public function test_linking_shares_the_password( string $code ): void {
		$posts = array(
			'uk' => $this->existing['property'],
			'en' => self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) ),
		);
		pll_set_post_language( $posts['en'], 'en' );
		$this->set_password( $posts['uk'], 'secret' );
		update_post_meta( $posts['uk'], MetaKey::Price->value, 10 );
		update_post_meta( $posts['en'], MetaKey::Price->value, 20 );

		$this->link( $posts['en'] );
		wp_update_post( array( 'ID' => $posts[ $code ] ) );

		$price = 'uk' === $code ? 10 : 20;

		foreach ( $posts as $post_id ) {
			$this->assert_protected( $post_id );
			$this->assertEquals( $price, get_post_meta( $post_id, MetaKey::Price->value, true ) );
		}
	}

	/**
	 * Data for the tests that save one of the languages.
	 *
	 * @return array<string, array{string}>
	 */
	public static function data_languages(): array {
		return array(
			'original'    => array( 'uk' ),
			'translation' => array( 'en' ),
		);
	}

	/**
	 * WordPress removes the password of a private property. That does not open its translation.
	 *
	 * @return void
	 */
	public function test_private_property_does_not_open_its_translation(): void {
		$original = $this->existing['property'];
		$english  = $this->create_translation();
		$this->set_password( $original, 'secret' );
		$this->log_in();

		$this->save_in_editor(
			$original,
			array(
				'status'   => 'private',
				'password' => '',
			)
		);
		$this->assertSame( '', get_post( $original )->post_password );
		$this->assert_protected( $english );

		$this->save_in_editor( $original, array( 'status' => 'publish' ) );
		$this->assert_protected( $original );
	}

	/**
	 * A person who cannot edit the original cannot remove its password through a translation.
	 *
	 * @return void
	 */
	public function test_password_needs_the_right_to_edit_every_translation(): void {
		$original = $this->existing['property'];
		$english  = $this->create_translation();
		$this->set_password( $original, 'secret' );
		$author = $this->log_in( 'author' );
		wp_update_post(
			array(
				'ID'          => $english,
				'post_author' => $author,
			)
		);

		foreach ( array( '', 'other' ) as $password ) {
			$this->save_in_editor( $english, array( 'password' => $password ) );

			$this->assertSame( 'secret', get_post( $original )->post_password );
			$this->assertSame( 'secret', get_post( $english )->post_password );
		}
	}

	/**
	 * A person who cannot edit a property cannot start its translation, whatever its status is.
	 *
	 * @dataProvider data_foreign
	 *
	 * @param array{post_password?: string, post_status?: string} $fields Fields of the original.
	 * @return void
	 */
	public function test_property_is_not_translated_without_the_right_to_edit_it( array $fields ): void {
		$original    = $this->create_closed( $fields );
		$before      = $this->state( $original );
		$contributor = $this->log_in( 'contributor' );

		$this->assert_refused( fn () => $this->open_new_translation( $original ) );

		$this->assertSame( array(), get_posts( $this->all_of( $contributor ) ) );
		$this->assertSame( $before, $this->state( $original ) );
	}

	/**
	 * A person who cannot edit a property cannot link another one to it, and nothing is copied either way.
	 *
	 * @dataProvider data_foreign
	 *
	 * @param array{post_password?: string, post_status?: string} $fields Fields of the original.
	 * @return void
	 */
	public function test_property_is_not_linked_without_the_right_to_edit_it( array $fields ): void {
		$original = $this->create_closed( $fields );
		$before   = $this->state( $original );
		$author   = $this->log_in( 'author' );
		$english  = self::factory()->post->create(
			array(
				'post_type'   => Property::POST_TYPE,
				'post_status' => 'draft',
				'post_author' => $author,
			)
		);
		pll_set_post_language( $english, 'en' );
		update_post_meta( $english, MetaKey::Price->value, 5 );
		$own = $this->state( $english );

		$this->assert_refused( fn () => $this->submit_languages( $english, $original ) );
		$this->save_in_editor( $english, array( 'title' => 'Mine' ) );
		$this->assertSame( array( 'en' => $english ), pll_get_post_translations( $english ) );

		// The property does not take the place of another translation either.
		$ukrainian = self::factory()->post->create(
			array(
				'post_type'   => Property::POST_TYPE,
				'post_status' => 'draft',
				'post_author' => $author,
			)
		);
		pll_set_post_language( $ukrainian, 'uk' );
		$this->submit_languages( $english, $ukrainian );
		$this->assert_refused( fn () => $this->submit_languages( $english, $original ) );

		$this->assertSame(
			array(
				'en' => $english,
				'uk' => $ukrainian,
			),
			pll_get_post_translations( $english )
		);
		$this->assertSame( $own, $this->state( $english ) );
		$this->assertSame( $before, $this->state( $original ) );
		$this->assertStringNotContainsString( 'secret', (string) wp_json_encode( get_posts( $this->all_of( $author ) ) ) );
	}

	/**
	 * A draft of somebody else is not linked, so a password that it gets later stays with those who can edit it.
	 *
	 * @return void
	 */
	public function test_password_set_later_does_not_reach_a_stranger(): void {
		$this->synchronize_districts();
		$original = $this->create_closed( array( 'post_status' => 'draft' ) );
		$english  = $this->create_own( 'contributor', 'en' );

		$this->assert_refused( fn () => $this->submit_languages( $english, $original ) );

		$this->log_in();
		wp_update_post(
			array(
				'ID'            => $original,
				'post_status'   => 'publish',
				'post_password' => 'secret',
			)
		);
		wp_set_object_terms( $original, $this->existing['district'], Location::TAXONOMY );

		$this->assertSame( 'secret', get_post( $original )->post_password );
		$this->assertSame( '', get_post( $english )->post_password );
		$this->assertSame( 0, get_post_meta( $english, MetaKey::Price->value, true ) );
		$this->assertSame( array(), wp_get_object_terms( $english, Location::TAXONOMY ) );
		$this->assertSame( array( 'en' => $english ), pll_get_post_translations( $english ) );
	}

	/**
	 * A link to an own property does not push somebody else's out of its translations.
	 *
	 * @return void
	 */
	public function test_translation_of_a_stranger_is_not_replaced(): void {
		$english = $this->create_own( 'author', 'en' );
		$this->link( $english );
		$ukrainian = $this->create_own( 'author', 'uk' );
		wp_update_post(
			array(
				'ID'          => $english,
				'post_author' => get_current_user_id(),
			)
		);

		$this->assert_refused( fn () => $this->submit_languages( $english, $ukrainian ) );
		$this->assert_refused( fn () => $this->submit_languages( $ukrainian, $english, 'uk' ) );

		$this->assertSame( $this->existing['property'], pll_get_post( $english, 'uk' ) );
	}

	/**
	 * A property linked by an editor does not give its place next to somebody else's to another own property.
	 *
	 * The form of Polylang has no field for the language of the saved property, but Polylang accepts one.
	 *
	 * @return void
	 */
	public function test_translation_does_not_give_its_place_to_another_one(): void {
		$original = $this->create_closed( array() );
		$english  = $this->create_own( 'contributor', 'en' );
		$this->link( $english );
		$other  = $this->create_own( 'contributor', 'en' );
		$linked = array(
			'uk' => $original,
			'en' => $english,
		);
		$before = $this->state( $other );

		$this->assert_refused( fn () => $this->submit_languages( $english, array( 'en' => $other ) + $linked ) );
		$this->assert_refused( fn () => $this->submit_languages( $english, array( 'en' => $other ) ) );

		// The same links pass, with the property itself among them or without it.
		$this->submit_languages( $english, $linked );
		$this->submit_languages( $english, $original );

		$this->assertSame( $original, pll_get_post( $english, 'uk' ) );
		$this->assertSame( $english, pll_get_post( $original, 'en' ) );
		$this->assertSame( array( 'en' => $other ), pll_get_post_translations( $other ) );
		$this->assertSame( $before, $this->state( $other ) );
	}

	/**
	 * A draft that an editor replaced among the translations does not come back through a change of languages.
	 *
	 * Polylang leaves such a draft in the group and removes it only from the list.
	 *
	 * @return void
	 */
	public function test_replaced_translation_leaves_the_group(): void {
		$original = $this->create_closed( array( 'post_status' => 'draft' ) );
		$english  = $this->create_own( 'contributor', 'en' );
		$replaced = $this->create_own( 'contributor', 'uk' );
		$person   = get_current_user_id();
		$before   = $this->state( $replaced );
		$this->submit_languages( $english, $replaced );

		$this->log_in( 'editor' );
		$this->submit_languages( $english, $original );
		$this->assertSame( array( 'uk' => $replaced ), pll_get_post_translations( $replaced ) );

		// A change of the group itself takes nobody else out of it.
		$group = get_term( wp_get_object_terms( $english, 'post_translations', array( 'fields' => 'ids' ) )[0] );
		wp_update_term( $group->term_id, 'post_translations' );
		// Nor does a list that cannot be read.
		wp_update_term( $group->term_id, 'post_translations', array( 'description' => '' ) );
		wp_update_term( $group->term_id, 'post_translations', array( 'description' => $group->description ) );
		$this->assertSame( $original, pll_get_post( $english, 'uk' ) );
		$this->assertSame( $english, pll_get_post( $original, 'en' ) );

		wp_set_current_user( $person );
		$this->assert_refused( fn () => $this->change_post_language( 'quick edit', $english, 'uk' ) );
		$this->change_post_language( 'quick edit', $replaced, 'en' );
		$this->assertSame( array( 'en' => $replaced ), pll_get_post_translations( $replaced ) );
		$this->assertSame( $english, pll_get_post( $original, 'en' ) );

		$this->log_in();
		wp_update_post(
			array(
				'ID'            => $original,
				'post_status'   => 'publish',
				'post_password' => 'secret',
			)
		);
		$this->assertSame( 'secret', get_post( $english )->post_password );
		$this->assertSame( $before, $this->state( $replaced ) );
	}

	/**
	 * The owner of a property that an editor replaced saves its form without a change.
	 *
	 * @return void
	 */
	public function test_form_of_a_replaced_translation_is_saved(): void {
		$original = $this->existing['property'];
		$english  = $this->create_own( 'editor', 'en' );
		$other    = $this->create_own( 'editor', 'uk' );
		$this->submit_languages( $english, $original );
		$this->submit_languages( $english, $other );
		wp_update_post(
			array(
				'ID'          => $original,
				'post_status' => 'draft',
				'post_author' => $this->log_in( 'contributor' ),
			)
		);

		// The form shows the translation that Polylang finds.
		$this->submit_languages( $original, (int) pll_get_post( $original, 'en' ), 'uk' );

		$this->assertSame( array( 'uk' => $original ), pll_get_post_translations( $original ) );
		$this->assertSame( $other, pll_get_post( $english, 'uk' ) );
	}

	/**
	 * A draft of another type that lost its place next to a property does not come back to it.
	 *
	 * @dataProvider data_links_to_another_type
	 *
	 * @param bool $is_linked_by_code Whether code made the first link: the form refuses it.
	 * @return void
	 */
	public function test_replaced_post_of_another_type_leaves_the_group( bool $is_linked_by_code ): void {
		$english  = $this->create_own( 'contributor', 'en' );
		$original = $this->create_own( 'contributor', 'uk' );
		$post     = $this->create_own( 'contributor', 'uk', 'post' );
		$person   = get_current_user_id();
		$before   = $this->state( $post );

		if ( $is_linked_by_code ) {
			pll_save_post_translations(
				array(
					'uk' => $post,
					'en' => $english,
				)
			);
			$this->assertSame( $english, pll_get_post( $post, 'en' ) );
		} else {
			$this->assert_refused( fn () => $this->submit_languages( $english, $post ) );
		}

		$this->submit_languages( $english, $original );
		$this->submit_languages( $original, 0, 'uk' );

		$this->log_in( 'editor' );
		$translation = $this->open_new_translation( $original );
		$this->save_in_editor( $translation, array( 'status' => 'publish' ) );
		$this->submit_languages( $translation, $original );
		$this->assertSame( $translation, pll_get_post( $original, 'en' ) );

		wp_set_current_user( $person );
		$this->assertNotEmpty( wp_delete_post( $original, true ) );
		// The form shows the translation that Polylang finds.
		$this->submit_languages( $post, (int) pll_get_post( $post, 'en' ), 'uk' );

		$this->log_in();
		$this->fill( $translation );
		$this->set_password( $translation, 'secret' );

		$this->assertSame( 'secret', get_post( $translation )->post_password );
		$this->assertSame( array( 'uk' => $post ), pll_get_post_translations( $post ) );
		$this->assertSame( $before, $this->state( $post ) );
	}

	/**
	 * Data for test_replaced_post_of_another_type_leaves_the_group().
	 *
	 * @return array<string, array{bool}>
	 */
	public static function data_links_to_another_type(): array {
		return array(
			'form' => array( false ),
			'code' => array( true ),
		);
	}

	/**
	 * Nobody links a property to a post of another type. Other types are linked as before.
	 *
	 * @return void
	 */
	public function test_property_is_linked_only_to_a_property(): void {
		$property = $this->create_own( 'editor', 'en' );
		$post     = $this->create_own( 'editor', 'uk', 'post' );
		$other    = $this->create_own( 'editor', 'en', 'post' );
		$alone    = array( 'en' => $property );

		$this->assert_refused( fn () => $this->submit_languages( $property, $post ) );
		$this->assert_refused( fn () => $this->submit_languages( $post, $property, 'uk' ) );
		$this->assertSame( $alone, pll_get_post_translations( $property ) );

		$this->submit_languages( $post, $other, 'uk' );
		$this->assertSame( $other, pll_get_post( $post, 'en' ) );

		// A form opened before its translation was deleted.
		$deleted = $this->create_own( 'editor', 'uk' );
		wp_delete_post( $deleted, true );
		$this->submit_languages( $property, $deleted );
		$this->assertSame( $alone, pll_get_post_translations( $property ) );

		// A link made by code does not stop the form, which can also remove it.
		$linked = $this->create_own( 'editor', 'uk', 'post' );
		pll_save_post_translations( $alone + array( 'uk' => $linked ) );
		$this->submit_languages( $property, $linked );
		$this->assertSame( $linked, pll_get_post( $property, 'uk' ) );
		$this->submit_languages( $property, 0 );
		$this->assertSame( $alone, pll_get_post_translations( $property ) );
	}

	/**
	 * A property and a post of another type share nothing, even when code has linked them.
	 *
	 * @return void
	 */
	public function test_property_shares_nothing_with_another_type(): void {
		$district = $this->synchronize_districts();
		$options  = new Options();
		$options->set( 'sync', array( 'post_meta' ) );
		$options->save_all();
		$this->start_polylang();

		$property = $this->existing['property'];
		$post     = self::factory()->post->create();
		pll_set_post_language( $post, 'en' );
		$this->link( $post );
		$this->log_in();
		$before = $this->state( $post );

		$this->create_closed( array( 'post_password' => 'secret' ) );
		$this->assertSame( 'secret', get_post( $property )->post_password );
		$this->assertSame( $post, pll_get_post( $property, 'en' ) );
		$this->assertSame( $before, $this->state( $post ) );

		wp_set_object_terms( $property, array(), Location::TAXONOMY );
		$before = $this->state( $property );
		update_post_meta( $post, MetaKey::Price->value, 5 );
		wp_set_object_terms( $post, $district, Location::TAXONOMY );
		$this->set_password( $post, 'other' );
		$this->assertSame( $before, $this->state( $property ) );

		// The second save changes no password: next to a property it would take the one of the translation.
		$this->set_password( $property, '' );
		wp_update_post( array( 'ID' => $property ) );
		$this->assertSame( '', get_post( $property )->post_password );
	}

	/**
	 * WP-CLI and WP-Cron have no user and change the language of a linked property.
	 *
	 * @return void
	 */
	public function test_language_is_changed_without_a_user(): void {
		$original = $this->create_closed( array( 'post_password' => 'secret' ) );
		$english  = $this->create_translation();
		wp_set_current_user( 0 );

		pll_set_post_language( $english, 'uk' );

		$this->assertSame( 'uk', pll_get_post_language( $english ) );
		$this->assertSame( array( 'uk' => $original ), pll_get_post_translations( $original ) );
	}

	/**
	 * Nobody changes the language of a property next to a translation that they cannot edit. Without one it is free.
	 *
	 * @dataProvider data_language_requests
	 *
	 * @param string $request Request that changes the language.
	 * @return void
	 */
	public function test_language_needs_the_right_to_edit_every_translation( string $request ): void {
		$original = $this->create_closed( array() );
		$english  = $this->create_own( 'contributor', 'en' );
		$free     = $this->create_own( 'contributor', 'en' );
		$this->link( $english );

		$this->assert_refused( fn () => $this->change_post_language( $request, array( $free, $english ), 'uk' ) );
		$this->assertSame( 'en', pll_get_post_language( $english ) );
		$this->assertSame( $english, pll_get_post( $original, 'en' ) );
		$this->assertSame( 'bulk edit' === $request ? 'en' : 'uk', pll_get_post_language( $free ) );

		// The language that the property already has is not a change.
		$this->change_post_language( $request, $english, 'en' );
		$this->assertSame( $original, pll_get_post( $english, 'uk' ) );

		$this->log_in( 'editor' );
		$this->change_post_language( $request, $english, 'uk' );
		$this->assertSame( array( 'uk' => $english ), pll_get_post_translations( $english ) );
	}

	/**
	 * Data for test_language_needs_the_right_to_edit_every_translation().
	 *
	 * @return array<string, array{string}>
	 */
	public static function data_language_requests(): array {
		return array(
			'quick edit'                     => array( 'quick edit' ),
			'bulk edit'                      => array( 'bulk edit' ),
			'language field of the editor'   => array( 'ajax' ),
			'form of the editor'             => array( 'form' ),
			'code that acts for this person' => array( 'function' ),
		);
	}

	/**
	 * An editor changes the language of a property and chooses its translation in one form.
	 *
	 * @return void
	 */
	public function test_language_is_changed_together_with_the_link(): void {
		$first  = $this->create_own( 'editor', 'en' );
		$second = $this->create_own( 'editor', 'en' );

		$this->submit_languages( $first, $second, 'uk' );

		$this->assertSame( $second, pll_get_post( $first, 'en' ) );
		$this->assertSame( $first, pll_get_post( $second, 'uk' ) );
	}

	/**
	 * Whoever can edit both properties links them, saves the form again and removes the link.
	 *
	 * @dataProvider data_roles
	 *
	 * @param string $role   Role.
	 * @param bool   $is_own Whether both properties belong to the person.
	 * @return void
	 */
	public function test_links_with_the_right_to_edit_both( string $role, bool $is_own ): void {
		$english  = $this->create_own( $role, 'en' );
		$original = $this->existing['property'];

		if ( $is_own ) {
			wp_update_post(
				array(
					'ID'          => $original,
					'post_status' => 'contributor' === $role ? 'draft' : 'publish',
					'post_author' => get_current_user_id(),
				)
			);
		}

		foreach ( array( $original, $original, 0 ) as $translation ) {
			$this->submit_languages( $english, $translation );
			$this->assertSame( $translation, (int) pll_get_post( $english, 'uk' ) );
		}

		$this->assertSame( 'auto-draft', get_post( $this->open_new_translation( $original ) )->post_status );
	}

	/**
	 * Data for test_links_with_the_right_to_edit_both().
	 *
	 * @return array<string, array{string, bool}>
	 */
	public static function data_roles(): array {
		return array(
			'contributor' => array( 'contributor', true ),
			'author'      => array( 'author', true ),
			'editor'      => array( 'editor', false ),
		);
	}

	/**
	 * A contributor cannot edit an own property after it is published, so an editor starts the translation.
	 *
	 * @return void
	 */
	public function test_contributor_does_not_translate_a_published_property(): void {
		$original = $this->create_own( 'contributor', 'uk' );
		wp_publish_post( $original );

		$this->assert_refused( fn () => $this->open_new_translation( $original ) );
	}

	/**
	 * A translation linked by an editor is saved by its author, and the numbers still reach the open original.
	 *
	 * @return void
	 */
	public function test_link_made_by_an_editor_stays(): void {
		$original = $this->existing['property'];
		$english  = $this->create_own( 'author', 'en' );
		$this->link( $english );

		$this->submit_languages( $english, $original );
		$this->save_in_editor( $english, array( 'meta' => array( MetaKey::Price->value => 7 ) ) );

		$this->assertSame( $original, pll_get_post( $english, 'uk' ) );
		$this->assertEquals( 7, get_post_meta( $original, MetaKey::Price->value, true ) );

		$this->assert_refused( fn () => $this->submit_languages( $english, 0 ) );
	}

	/**
	 * A person who can edit only the translation keeps its link and cannot change the closed original through it.
	 *
	 * @dataProvider data_closed
	 *
	 * @param array{post_password?: string, post_status?: string} $closed Fields that close the property.
	 * @return void
	 */
	public function test_closed_property_is_not_changed_through_its_translation( array $closed ): void {
		$original = $this->create_closed( $closed );
		$english  = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
		pll_set_post_language( $english, 'en' );
		$this->link( $english );
		wp_update_post(
			array(
				'ID'          => $original,
				'post_author' => self::factory()->user->create( array( 'role' => 'administrator' ) ),
			)
		);
		$before = $this->state( $original );
		$author = $this->log_in( 'author' );
		wp_update_post(
			array(
				'ID'          => $english,
				'post_author' => $author,
			)
		);
		$district = $this->synchronize_districts();

		// Another plugin adds a field of its own, as the support of wpml-config.xml does.
		add_filter( 'pll_copy_post_metas', static fn ( array $keys ): array => array( ...$keys, 'other_field' ), 50 );

		$this->submit_languages( $english, $original );
		$this->assertCount( 2, pll_get_post_translations( $english ) );
		update_post_meta( $english, 'other_field', 'Shared' );

		$this->save_in_editor( $english, array( 'meta' => array( MetaKey::Price->value => 7 ) ) );
		delete_post_meta( $english, MetaKey::Rooms->value );
		wp_set_object_terms( $english, $district, Location::TAXONOMY );
		wp_set_object_terms( $english, array(), Location::TAXONOMY );
		wp_update_post( array( 'ID' => $english ) );

		$this->assertSame( $before, $this->state( $original ) );

		$this->assert_refused( fn () => $this->submit_languages( $english, 0 ) );
		$this->assertCount( 2, pll_get_post_translations( $english ) );
	}

	/**
	 * Data for the tests of somebody else's property.
	 *
	 * @return array<string, array{array{post_password?: string, post_status?: string}}>
	 */
	public static function data_foreign(): array {
		return array(
			...self::data_closed(),
			'public' => array( array() ),
			'draft'  => array( array( 'post_status' => 'draft' ) ),
		);
	}

	/**
	 * Data for the tests of a closed property.
	 *
	 * @return array<string, array{array{post_password?: string, post_status?: string}}>
	 */
	public static function data_closed(): array {
		return array(
			'password' => array( array( 'post_password' => 'secret' ) ),
			'private'  => array( array( 'post_status' => 'private' ) ),
		);
	}

	/**
	 * A password from a person who cannot edit the translation closes one language, and the numbers are still shared.
	 *
	 * @return void
	 */
	public function test_password_without_the_right_to_edit_the_translation(): void {
		$original = $this->existing['property'];
		$english  = $this->create_translation();
		$author   = $this->log_in( 'author' );
		wp_update_post(
			array(
				'ID'          => $original,
				'post_author' => $author,
			)
		);

		$this->save_in_editor( $original, array( 'password' => 'secret' ) );
		$this->save_in_editor( $original, array( 'meta' => array( MetaKey::Price->value => 7 ) ) );

		$this->assert_protected( $original );
		$this->assertTrue( Property::is_public( get_post( $english ) ) );
		$this->assertEquals( 7, get_post_meta( $english, MetaKey::Price->value, true ) );

		// The author of the translation does not get the password by saving it.
		wp_update_post(
			array(
				'ID'          => $english,
				'post_author' => $this->log_in( 'author' ),
			)
		);
		$this->assertSame( '', get_post( $english )->post_password );

		// An editor may edit both, so any save makes them equal.
		$this->log_in( 'editor' );
		wp_update_post( array( 'ID' => $english ) );
		$this->assert_protected( $english );
	}

	/**
	 * The catalog links to its other language only when that one has properties, and never counts them all.
	 *
	 * @return void
	 */
	public function test_catalog_translations(): void {
		$queries = array();
		add_filter(
			'query',
			static function ( string $query ) use ( &$queries ): string {
				$queries[] = $query;

				return $query;
			}
		);

		$english = $this->create_translation();
		wp_update_post(
			array(
				'ID'          => $english,
				'post_status' => 'draft',
			)
		);
		$this->assertSame( array( home_url( '/properties/' ), '' ), $this->catalog_urls() );

		wp_publish_post( $english );
		$this->assertSame( array( home_url( '/properties/' ), home_url( '/en/properties/' ) ), $this->catalog_urls() );
		$this->assertSame( array(), preg_grep( '/COUNT\( \* \) AS num_posts.*pll_tr/s', $queries ) );
	}

	/**
	 * A language and a code that do not match stop the command before it changes anything.
	 *
	 * @dataProvider data_mismatched_languages
	 *
	 * @param string $code    Language that gets other data.
	 * @param string $slug    Its new code.
	 * @param string $locale  Its new locale.
	 * @param string $message Part of the message.
	 * @return void
	 */
	public function test_mismatched_language( string $code, string $slug, string $locale, string $message ): void {
		$this->change_language( $code, $slug, $locale );
		$other = 'uk' === $code ? 'en' : 'uk';
		PLL()->model->delete_language( PLL()->model->get_language( $other )->term_id );
		$post_id = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
		wp_delete_object_term_relationships( $post_id, 'language' );
		$this->start_polylang();
		$options = get_option( 'polylang' );

		try {
			$this->command->setup();
			$this->fail( 'The command has to stop.' );
		} catch ( CommandStopped $exception ) {
			$this->assertStringContainsString( $message, $exception->getMessage() );
		}

		$this->assertSame( array( $slug ), pll_languages_list() );
		$this->assertSame( $options, get_option( 'polylang' ) );
		$this->assertFalse( pll_get_post_language( $post_id ) );
	}

	/**
	 * Data for test_mismatched_language().
	 *
	 * @return array<string, array{string, string, string, string}>
	 */
	public static function data_mismatched_languages(): array {
		return array(
			'Ukrainian with another code'     => array( 'uk', 'ua', 'uk', 'uk has the code "ua" in Polylang, and the site needs "uk"' ),
			'British English with code "uk"'  => array( 'uk', 'uk', 'en_GB', 'The code "uk" belongs to the language en_GB in Polylang, and the site needs it for uk' ),
			'another language with code "en"' => array( 'en', 'en', 'de_DE', 'The code "en" belongs to the language de_DE in Polylang, and the site needs it for en_US' ),
		);
	}

	/**
	 * Two languages may have one locale: the command notices the wrong one.
	 *
	 * @return void
	 */
	public function test_two_languages_with_one_locale(): void {
		$this->change_language( 'uk', 'uk', 'en_GB' );
		$this->change_language( 'en', 'en', 'en_GB' );
		$this->start_polylang();

		$this->expectException( CommandStopped::class );
		$this->expectExceptionMessage( 'The code "uk" belongs to the language en_GB in Polylang' );
		$this->command->setup();
	}

	/**
	 * English of another country is English: the command keeps it.
	 *
	 * @return void
	 */
	public function test_other_english(): void {
		$this->change_language( 'en', 'en', 'en_GB' );
		$this->start_polylang();
		$this->command->setup();

		$this->assertSame( array( 'uk', 'en_GB' ), pll_languages_list( array( 'fields' => 'locale' ) ) );
	}

	/**
	 * Values of a post that is not a property stay per language.
	 *
	 * @return void
	 */
	public function test_other_posts_share_nothing(): void {
		$this->assertSame( array( 'mbre_test' ), ( new TranslatedContent() )->share_meta( array( 'mbre_test' ), true, self::factory()->post->create(), 0 ) );
	}

	/**
	 * A row is never written with another language because something could not be read.
	 *
	 * @return void
	 * @throws Throwable When a row was built and is wrong.
	 */
	public function test_failed_read_does_not_change_the_language_of_a_row(): void {
		// Polylang adds its taxonomies to a post type that is registered after it, as on the site.
		( new Property() )->register_post_type();
		$english = $this->create_translation();
		$builder = new RowBuilder();
		$rows    = $builder->build_many( array( $english ) );
		$this->assertSame( 'en', $rows[0]['lang'] );
		// The language of a row that is built without Polylang: it must differ from that of the property.
		add_filter( 'pre_option_WPLANG', static fn (): string => 'uk' );

		foreach ( array( 'one query fails', 'all the next ones fail too' ) as $mode ) {
			$number = 0;

			do {
				++$number;
				$count = PHP_INT_MAX;
				$built = null;
				$this->forget_languages();

				try {
					$count = $this->with_broken_queries(
						'SELECT',
						static function () use ( $builder, $english, &$built ): void {
							$built = $builder->build_many( array( $english ) );
						},
						$number,
						'one query fails' === $mode ? $number : PHP_INT_MAX
					);
					$this->assertSame( $rows, $built, "Query $number, $mode" );
				} catch ( Throwable $exception ) {
					if ( null !== $built ) {
						throw $exception;
					}
				}
			} while ( $count >= $number );

			$this->assertGreaterThan( 5, $number );
		}
	}

	/**
	 * A list of languages that cannot be read stops the rows, also after the database works again.
	 *
	 * @return void
	 */
	public function test_lost_languages_stop_the_rows(): void {
		$english  = $this->create_translation();
		$language = new IndexLanguage();
		$this->forget_languages();
		$this->with_broken_queries( "'term_language'", static fn (): array => PLL()->model->get_languages_list() );
		$this->assertSame( array(), pll_languages_list() );

		$this->expectException( LanguagesLostException::class );
		$language->of_property( $english );
	}

	/**
	 * A row that cannot be rebuilt without the languages stays, and the index is not complete any more.
	 *
	 * @return void
	 */
	public function test_lost_languages_keep_the_row(): void {
		$sync    = $this->start_index();
		$state   = new IndexState();
		$english = $this->create_translation();
		wp_update_post( array( 'ID' => $english ) );
		$sync->flush();
		$state->mark_complete( microtime( true ) );
		$this->assertSame( 'en', $this->indexed_language( $english ) );
		$this->assertTrue( $state->is_complete() );

		// The language of a row that is built without Polylang: it must differ from that of the property.
		add_filter( 'pre_option_WPLANG', static fn (): string => 'uk' );
		update_post_meta( $english, MetaKey::Price->value, 77 );
		$this->forget_languages();
		$log = ini_set( 'error_log', '/dev/null' ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- The expected error is not for the console.
		$this->with_broken_queries( "'term_language'", array( $sync, 'flush' ) );
		ini_set( 'error_log', (string) $log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Restored.

		$this->assertSame( 'en', $this->indexed_language( $english ) );
		$this->assertFalse( $state->is_complete() );
	}

	/**
	 * Only a failure stops the rows: neither a property without a language nor a site without languages does.
	 *
	 * @return void
	 */
	public function test_property_without_a_language(): void {
		$language = new IndexLanguage();
		$post_id  = $this->existing['property'];
		wp_delete_object_term_relationships( $post_id, IndexLanguage::TAXONOMY );
		$this->assertFalse( pll_get_post_language( $post_id ) );
		$this->assertSame( 'uk', $language->of_property( $post_id ) );

		/**
		 * The stubs of Polylang lose the namespace of the class.
		 *
		 * @var Languages $languages
		 */
		$languages = PLL()->model->languages;

		foreach ( $languages->get_list() as $item ) {
			$languages->delete( $item->term_id );
		}

		$this->assertSame( array(), pll_languages_list() );
		$this->assertSame( 'en', $language->of_property( $post_id ) );
	}

	/**
	 * A row gets the new language of a property in the same request, without a save.
	 *
	 * @return void
	 */
	public function test_row_follows_the_language(): void {
		$sync    = $this->start_index();
		$post_id = $this->existing['property'];
		wp_update_post( array( 'ID' => $post_id ) );
		$sync->flush();
		$this->assertSame( 'uk', $this->indexed_language( $post_id ) );

		pll_set_post_language( $post_id, 'en' );
		$sync->flush();
		$this->assertSame( 'en', $this->indexed_language( $post_id ) );
	}

	/**
	 * Polylang moves the translation of a location too, past the hooks for a change of a term.
	 *
	 * @return void
	 */
	public function test_rows_follow_the_translation_of_a_moved_location(): void {
		$sync      = $this->start_index();
		$locations = new LocationSync( new IndexTable(), new IndexState(), $sync, new IndexRebuilder( new IndexTable(), new IndexState(), new RowBuilder() ) );
		$locations->register();
		$terms = array();

		foreach ( array( 'city', 'old', 'new', 'block' ) as $name ) {
			foreach ( array( 'uk', 'en' ) as $code ) {
				$parent                  = array(
					'city'  => 0,
					'old'   => $terms['city'][ $code ] ?? 0,
					'new'   => $terms['city'][ $code ] ?? 0,
					'block' => $terms['old'][ $code ] ?? 0,
				);
				$terms[ $name ][ $code ] = self::factory()->term->create(
					array(
						'taxonomy' => Location::TAXONOMY,
						'parent'   => $parent[ $name ],
					)
				);
				pll_set_term_language( $terms[ $name ][ $code ], $code );
			}

			pll_save_term_translations( $terms[ $name ] );
		}

		$english = $this->create_translation();
		wp_set_object_terms( $english, $terms['block']['en'], Location::TAXONOMY );
		$locations->flush();
		$sync->flush();
		$this->assertSame( $terms['old']['en'], $this->indexed_district( $english ) );

		wp_update_term( $terms['block']['uk'], Location::TAXONOMY, array( 'parent' => $terms['new']['uk'] ) );
		$this->assertSame( $terms['new']['en'], get_term( $terms['block']['en'] )->parent );
		$locations->flush();
		$sync->flush();
		$this->assertSame( $terms['new']['en'], $this->indexed_district( $english ) );
	}

	/**
	 * Empties the caches, the stored list of languages included.
	 *
	 * @return void
	 */
	private function forget_languages(): void {
		PLL()->model->clean_languages_cache();
		wp_cache_flush();
		wp_load_alloptions();
	}

	/**
	 * Creates the English translation of the existing property.
	 *
	 * @return int
	 */
	private function create_translation(): int {
		$english = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );

		pll_set_post_language( $english, 'en' );
		$this->link( $english );

		return $english;
	}

	/**
	 * Changes the code and the locale of a language, as the settings page of Polylang does.
	 *
	 * @param string $code   Current code.
	 * @param string $slug   New code.
	 * @param string $locale New locale.
	 * @return void
	 */
	private function change_language( string $code, string $slug, string $locale ): void {
		$language = PLL()->model->get_language( $code );
		$result   = PLL()->model->update_language(
			array(
				'lang_id'    => $language->term_id,
				'name'       => $language->name,
				'slug'       => $slug,
				'locale'     => $locale,
				'rtl'        => 0,
				'term_group' => $language->term_group,
			)
		);

		$this->assertNotWPError( $result );
	}

	/**
	 * Logs a new person in and creates an own draft.
	 *
	 * @param string $role      Role.
	 * @param string $language  Language of the draft.
	 * @param string $post_type Post type.
	 * @return int Post ID.
	 */
	private function create_own( string $role, string $language, string $post_type = Property::POST_TYPE ): int {
		$user_id = get_current_user_id();

		// One person can own several properties.
		if ( ! in_array( $role, wp_get_current_user()->roles, true ) ) {
			$user_id = $this->log_in( $role );
		}

		$post_id = self::factory()->post->create(
			array(
				'post_type'   => $post_type,
				'post_status' => 'draft',
				'post_author' => $user_id,
			)
		);
		pll_set_post_language( $post_id, $language );

		return $post_id;
	}

	/**
	 * Closes the existing property, with values and a district, for everybody who cannot edit it.
	 *
	 * @param array{post_password?: string, post_status?: string} $closed Fields that close the property.
	 * @return int Property ID.
	 */
	private function create_closed( array $closed ): int {
		$post_id = $this->existing['property'];
		$this->fill( $post_id );
		wp_set_object_terms( $post_id, $this->existing['district'], Location::TAXONOMY );
		wp_update_post( array( 'ID' => $post_id ) + $closed );

		return $post_id;
	}

	/**
	 * Turns on the setting "Taxonomies" of the synchronization for the districts.
	 *
	 * @return int English translation of the existing district.
	 */
	private function synchronize_districts(): int {
		add_filter( 'pll_copy_taxonomies', static fn (): array => array( Location::TAXONOMY ) );
		$district = self::factory()->term->create( array( 'taxonomy' => Location::TAXONOMY ) );
		pll_set_term_language( $district, 'en' );
		pll_save_term_translations(
			array(
				'uk' => $this->existing['district'],
				'en' => $district,
			)
		);

		return $district;
	}

	/**
	 * Returns what a translation could take from a property or change in it.
	 *
	 * @param int $post_id Property ID.
	 * @return array<string, mixed>
	 */
	private function state( int $post_id ): array {
		$post = get_post( $post_id );

		return array(
			'status'   => $post->post_status,
			'password' => $post->post_password,
			'meta'     => array_diff_key( get_post_meta( $post_id ), array( '_edit_last' => true ) ),
			'terms'    => wp_get_object_terms( $post_id, Location::TAXONOMY, array( 'fields' => 'ids' ) ),
			'row'      => array() !== ( new RowBuilder() )->build_many( array( $post_id ) ),
		);
	}

	/**
	 * Returns the query of every property of a person.
	 *
	 * @param int $user_id User ID.
	 * @return array<string, mixed>
	 */
	private function all_of( int $user_id ): array {
		return array(
			'post_type'   => Property::POST_TYPE,
			'author'      => $user_id,
			'post_status' => array( 'auto-draft', 'draft', 'pending', 'publish', 'private', 'trash' ),
			'numberposts' => -1,
			'lang'        => '',
		);
	}

	/**
	 * Asserts that a request ends with the code 403.
	 *
	 * @param callable $request Request.
	 * @return void
	 */
	private function assert_refused( callable $request ): void {
		try {
			$request();
		} catch ( WPDieException $exception ) {
			$this->assertSame( 403, $exception->getCode() );

			return;
		}

		$this->fail( 'The request has to be refused.' );
	}

	/**
	 * Logs a new person in.
	 *
	 * @param string $role Role.
	 * @return int User ID.
	 */
	private function log_in( string $role = 'administrator' ): int {
		$user_id = self::factory()->user->create( array( 'role' => $role ) );
		wp_set_current_user( $user_id );

		return $user_id;
	}

	/**
	 * Saves a property with the request of the block editor.
	 *
	 * @param int                  $post_id Property ID.
	 * @param array<string, mixed> $changes Changed fields.
	 * @return void
	 */
	private function save_in_editor( int $post_id, array $changes ): void {
		$request = new WP_REST_Request( 'POST', rest_get_route_for_post( $post_id ) );
		$request->set_body_params( $changes );

		$this->assertSame( 200, rest_do_request( $request )->get_status() );
	}

	/**
	 * Sets the password of a property.
	 *
	 * @param int    $post_id  Property ID.
	 * @param string $password Password.
	 * @return void
	 */
	private function set_password( int $post_id, string $password ): void {
		wp_update_post(
			array(
				'ID'            => $post_id,
				'post_password' => wp_slash( $password ),
			)
		);
	}

	/**
	 * Asserts that a published property needs a password, and that a visitor gets no fields of it from the REST API.
	 *
	 * @param int $post_id Property ID.
	 * @return void
	 */
	private function assert_protected( int $post_id ): void {
		$this->assertSame( 'publish', get_post_status( $post_id ) );
		$this->assertFalse( Property::is_public( get_post( $post_id ) ) );

		$user_id = get_current_user_id();
		wp_set_current_user( 0 );
		$data = rest_do_request( new WP_REST_Request( 'GET', rest_get_route_for_post( $post_id ) ) )->get_data();
		wp_set_current_user( $user_id );

		$this->assertTrue( $data['content']['protected'] );
		$this->assertSame( array(), (array) ( $data['meta'] ?? array() ) );
	}

	/**
	 * Starts to write the changes to an empty index. Calling flush() stands for the end of a request.
	 *
	 * @return IndexSync
	 */
	private function start_index(): IndexSync {
		$sync = new IndexSync( new IndexTable(), new IndexState(), new RowBuilder() );
		$this->detach_sync();
		$sync->register();

		return $sync;
	}

	/**
	 * Returns the properties that have a row in the index.
	 *
	 * @return int[]
	 */
	private function indexed(): array {
		global $wpdb;

		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT post_id FROM %i ORDER BY post_id', ( new IndexTable() )->name() ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The table of the plugin.
	}

	/**
	 * Returns the language in the row of a property.
	 *
	 * @param int $post_id Property ID.
	 * @return string|null
	 */
	private function indexed_language( int $post_id ): ?string {
		global $wpdb;

		return $wpdb->get_var( $wpdb->prepare( 'SELECT lang FROM %i WHERE post_id = %d', ( new IndexTable() )->name(), $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The table of the plugin.
	}

	/**
	 * Returns the district in the row of a property.
	 *
	 * @phpstan-impure
	 *
	 * @param int $post_id Property ID.
	 * @return int
	 */
	private function indexed_district( int $post_id ): int {
		global $wpdb;

		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT district_id FROM %i WHERE post_id = %d', ( new IndexTable() )->name(), $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The table of the plugin.
	}

	/**
	 * Opens the editor with a new English translation, as the "+" of Polylang does.
	 *
	 * @param int $original Property ID.
	 * @return int Post ID.
	 */
	private function open_new_translation( int $original ): int {
		$polylang             = $GLOBALS['polylang'];
		$polylang->links      = new PLL_Admin_Links( $polylang );
		$GLOBALS['pagenow']   = 'post-new.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The page of a new post.
		$GLOBALS['post_type'] = Property::POST_TYPE; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The page of a new post.
		$_GET                 = array(
			'post_type' => Property::POST_TYPE,
			'from_post' => (string) $original,
			'new_lang'  => 'en',
			'_wpnonce'  => wp_create_nonce( 'new-post-translation' ),
		);
		$_REQUEST             = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Set above.

		try {
			do_action( 'load-post-new.php' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- A hook of WordPress.

			$english         = self::factory()->post->create(
				array(
					'post_type'   => Property::POST_TYPE,
					'post_status' => 'auto-draft',
				)
			);
			$GLOBALS['post'] = get_post( $english ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The page of a new post.
			use_block_editor_for_post( $english );
		} finally {
			$_GET               = array();
			$_REQUEST           = array();
			$GLOBALS['pagenow'] = 'index.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As before.
			unset( $GLOBALS['post'], $GLOBALS['post_type'] );
		}

		return $english;
	}

	/**
	 * Sends the "Languages" form of the editor, which links the translations.
	 *
	 * @param int                    $post_id      Post ID.
	 * @param int|array<string, int> $translations Post ID in the other language, 0 for none, or IDs by language.
	 * @param string                 $language     Language of the post.
	 * @return void
	 */
	private function submit_languages( int $post_id, int|array $translations, string $language = 'en' ): void {
		if ( is_int( $translations ) ) {
			$translations = array( 'en' === $language ? 'uk' : 'en' => $translations );
		}

		$_POST    = array(
			'post_ID'          => (string) $post_id,
			'post_lang_choice' => $language,
			'post_tr_lang'     => array_map( 'strval', $translations ),
			'_pll_nonce'       => wp_create_nonce( 'pll_language' ),
		);
		$_REQUEST = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Set above.

		// Its constructor registers the handler of the form.
		new PLL_Admin_Filters_Post( $GLOBALS['polylang'] );

		try {
			do_action( 'load-post.php' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- A hook of WordPress.
		} finally {
			$_POST    = array();
			$_REQUEST = array();
		}
	}

	/**
	 * Changes the language of properties with one of the requests of the admin.
	 *
	 * @param string    $request  Request: "quick edit", "bulk edit", "ajax", "form" or "function".
	 * @param int|int[] $post_ids Post IDs. Only the bulk edit sends them together.
	 * @param string    $language Language.
	 * @return void
	 * @throws WPDieException When the request is refused.
	 */
	private function change_post_language( string $request, int|array $post_ids, string $language ): void {
		// Their constructors register the handlers.
		new PLL_Admin_Filters_Post( $GLOBALS['polylang'] );
		new PLL_Admin_Classic_Editor( $GLOBALS['polylang'] );

		// Without these an answer to an AJAX request would end the process.
		$is_ajax = static fn (): bool => 'ajax' === $request;
		add_filter( 'wp_doing_ajax', $is_ajax );
		add_filter( 'wp_die_ajax_handler', array( $this, 'get_wp_die_handler' ) );

		foreach ( 'bulk edit' === $request ? array( (array) $post_ids ) : (array) $post_ids as $post_id ) {
			if ( 'function' === $request ) {
				pll_set_post_language( $post_id, $language );
				continue;
			}

			list( $hook, $fields ) = match ( $request ) {
				'quick edit' => array(
					'wp_ajax_inline-save',
					array(
						'post_ID'            => $post_id,
						'inline_lang_choice' => $language,
						'_inline_edit'       => wp_create_nonce( 'inlineeditnonce' ),
					),
				),
				'bulk edit'  => array(
					'load-edit.php',
					array(
						'bulk_edit'          => 'Update',
						'inline_lang_choice' => $language,
						'post'               => $post_id,
						'_wpnonce'           => wp_create_nonce( 'bulk-posts' ),
					),
				),
				'ajax'       => array(
					'wp_ajax_post_lang_choice',
					array(
						'action'     => 'post_lang_choice',
						'post_id'    => $post_id,
						'lang'       => $language,
						'post_type'  => Property::POST_TYPE,
						'_pll_nonce' => wp_create_nonce( 'pll_language' ),
					),
				),
				default      => array(
					'load-post.php',
					array(
						'post_ID'          => $post_id,
						'post_lang_choice' => $language,
						'_pll_nonce'       => wp_create_nonce( 'pll_language' ),
					),
				),
			};

			$_GET     = 'bulk edit' === $request ? $fields : array();
			$_POST    = 'bulk edit' === $request ? array() : $fields;
			$_REQUEST = $fields;
			ob_start();
			// As in the AJAX tests of WordPress: the answer sends a header, and PHPUnit has already printed.
			$level = error_reporting( E_ALL & ~E_WARNING ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting, WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_error_reporting -- Restored below.

			try {
				do_action( $hook ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hooks of WordPress.
			} catch ( WPDieException $exception ) {
				// An answer to an AJAX request ends this way too.
				if ( 403 === $exception->getCode() ) {
					throw $exception;
				}
			} finally {
				error_reporting( $level ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting, WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_error_reporting -- Restores it.
				ob_end_clean();
				$_GET     = array();
				$_POST    = array();
				$_REQUEST = array();
			}
		}
	}

	/**
	 * Returns the addresses that Polylang prints in the head of the catalog.
	 *
	 * @return string[] Ukrainian and English, empty when there is none.
	 */
	private function catalog_urls(): array {
		// The archive rule is only added while pretty permalinks are on.
		( new Property() )->register_post_type();
		flush_rewrite_rules( false );
		$this->go_to( home_url( '/properties/' ) );
		$this->assertTrue( is_post_type_archive( Property::POST_TYPE ) );

		// The site has these links, the admin has others.
		$polylang        = $GLOBALS['polylang'];
		$links           = $polylang->links;
		$polylang->links = new PLL_Frontend_Links( $polylang );
		$urls            = array_map( array( $polylang->links, 'get_translation_url' ), PLL()->model->get_languages_list() );
		$polylang->links = $links;

		return $urls;
	}

	/**
	 * Links a post to the existing property as its English translation.
	 *
	 * @param int $english Post ID.
	 * @return void
	 */
	private function link( int $english ): void {
		pll_save_post_translations(
			array(
				'uk' => $this->existing['property'],
				'en' => $english,
			)
		);
	}

	/**
	 * Gives a property a value for every meta key.
	 *
	 * @param int $post_id Property ID.
	 * @return void
	 */
	private function fill( int $post_id ): void {
		foreach ( MetaKey::cases() as $index => $key ) {
			update_post_meta(
				$post_id,
				$key->value,
				match ( $key->type() ) {
					'string'  => 'Khreshchatyk Street, 1',
					'boolean' => true,
					default   => $index + 10,
				}
			);
		}
	}

	/**
	 * Sends the default of every meta key, as the editor does after a change of any field in the property panel.
	 *
	 * @param int $post_id Property ID.
	 * @return void
	 */
	private function store_defaults( int $post_id ): void {
		$meta = array();

		foreach ( MetaKey::cases() as $key ) {
			$meta[ $key->value ] = $key->default();
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$request = new WP_REST_Request( 'POST', rest_get_route_for_post( $post_id ) );
		$request->set_param( 'meta', $meta );

		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		$this->assertTrue( metadata_exists( 'post', $post_id, MetaKey::Price->value ) );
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
