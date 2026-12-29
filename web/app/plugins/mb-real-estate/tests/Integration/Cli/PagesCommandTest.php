<?php
/**
 * Tests for the WP-CLI pages command.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Cli;

use MB\RealEstate\Cli\PagesCommand;
use MB\RealEstate\Generator\JsonFile;
use MB\RealEstate\Tests\Integration\Blocks\SourceBlocks;
use MB\RealEstate\Tests\Integration\Theme\ProjectTheme;
use WP_Post;
use WP_UnitTestCase;

/**
 * Pages command tests on a site without Polylang.
 */
final class PagesCommandTest extends WP_UnitTestCase {

	use SourceBlocks;

	/**
	 * Command under test.
	 *
	 * @var PagesCommand
	 */
	private PagesCommand $command;

	/**
	 * Turns the theme on: the text of the page is there.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		require_once dirname( __DIR__, 2 ) . '/fixtures/wp-cli.php';

		// The build of the blocks may be missing, and the page of the map search shows a block.
		$this->register_source_blocks();
		$this->set_permalink_structure( '/%postname%/' );
		ProjectTheme::activate( 'uk' );
		$this->command = new PagesCommand( dirname( WP_CONTENT_DIR, 2 ) . '/data/pages.json' );
		FakeCli::take();
	}

	/**
	 * Turns the theme off.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->restore_built_blocks();
		ProjectTheme::deactivate();
		$this->set_permalink_structure( '' );
		parent::tear_down();

		// The theme is switched back with the database, so WordPress does not clear its theme.json cache.
		wp_clean_theme_json_cache();
	}

	/**
	 * The command creates the pages with the texts of the theme, and only once.
	 *
	 * @return void
	 */
	public function test_setup(): void {
		$this->command->setup();
		$this->command->setup();

		$this->assertSame(
			array(
				'Success: Created http://example.org/about/',
				'Success: Created http://example.org/agencies/',
				'Success: Created http://example.org/map/',
				'Success: Created http://example.org/mortgage/',
				'Success: Nothing to create.',
			),
			FakeCli::take()
		);
		$this->assertCount( 4, get_pages() );

		$page = get_page_by_path( 'about' );
		$this->assertSame( 'Про проєкт', $page->post_title );

		$html = apply_filters( 'the_content', $page->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- A core filter.
		$this->assertStringContainsString( '>Що всередині</h2>', $html );
		$this->assertStringContainsString( 'href="https://github.com/MaksymBerezhnoy/real-estate-platform/blob/main/README.md#measurement-methodology"', $html );
		$this->assertSame( 4, substr_count( $html, '<tr><td' ) );
		$this->assertStringContainsString( '>1997</td>', $html );
	}

	/**
	 * The page of the map search is wide and shows the map block under a link to the catalog.
	 *
	 * @return void
	 */
	public function test_map_page(): void {
		$this->command->setup();

		$page = get_page_by_path( 'map' );
		$this->assertSame( 'Пошук на карті', $page->post_title );
		$this->assertSame( 'wide-page', get_page_template_slug( $page ) );
		$this->assertNotSame( '', $page->post_excerpt );

		$html = apply_filters( 'the_content', $page->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- A core filter.
		$this->assertStringContainsString( 'href="' . get_post_type_archive_link( 'mbre_property' ) . '">Показати списком</a>', $html );
		$this->assertSame( 1, substr_count( $html, 'data-wp-interactive="mbre/property-map"' ) );
		$this->assertStringContainsString( 'data-wp-init="callbacks.showMap"', $html );
		$this->assertStringNotContainsString( '<h1', $html, 'The only h1 is the title of the page in the template.' );
		$this->assertLessThan( strpos( $html, 'mbre-property-map' ), strpos( $html, 'Показати списком' ) );
	}

	/**
	 * A pattern that is newer than the list of patterns WordPress keeps for the theme is found.
	 *
	 * @return void
	 */
	public function test_pattern_added_after_the_cache(): void {
		$without_the_map = static fn ( array $files ): array => array_filter( $files, static fn ( string $file ): bool => 'map-page.php' !== basename( $file ) );

		// The list as a site has it that ran the theme before the pattern was added.
		add_filter( 'theme_block_pattern_files', $without_the_map );
		wp_get_theme()->delete_pattern_cache();
		wp_get_theme()->get_block_patterns();
		remove_filter( 'theme_block_pattern_files', $without_the_map );
		unregister_block_pattern( 'mb-real-estate-theme/map-page' );
		$this->assertArrayNotHasKey( 'map-page.php', wp_get_theme()->get_block_patterns(), 'WordPress reads the list it has kept.' );

		$this->command->setup();

		$this->assertContains( 'Success: Created http://example.org/map/', FakeCli::take() );
		$this->assertCount( 4, get_pages() );
		$this->assertArrayHasKey( 'map-page.php', wp_get_theme()->get_block_patterns() );
	}

	/**
	 * A page of somebody else with the same address stays as it is, and the other pages are created.
	 *
	 * @testWith ["about"]
	 *           ["agencies"]
	 *           ["map"]
	 *           ["mortgage"]
	 *
	 * @param string $slug Address of the page.
	 * @return void
	 */
	public function test_foreign_page( string $slug ): void {
		$page = $this->create_with_the_address( 'page', $slug );

		$this->command->setup();

		$output = FakeCli::take();
		$this->assertContains( "Warning: The post $page->ID has a text of its own and is left as it is.", $output );
		$this->assertCount( 3, preg_grep( '~^Success: Created http://example\.org/[a-z]+/$~', $output ) );
		$this->assertCount( 4, $output );
		$this->assertCount( 4, get_pages() );
		$this->assertEquals( $page->to_array(), get_post( $page->ID )->to_array() );
	}

	/**
	 * With the address taken by a file the page is still missing, so the command fails before it creates any page.
	 *
	 * @testWith ["about"]
	 *           ["mortgage"]
	 *
	 * @param string $slug Address of the file.
	 * @return void
	 */
	public function test_file_with_the_address( string $slug ): void {
		$file = $this->create_with_the_address( 'attachment', $slug );

		try {
			$this->command->setup();
			$this->fail( 'The command has not stopped.' );
		} catch ( CommandStopped $stopped ) {
			$this->assertStringContainsString( "the post $file->ID has the address of the page \"$slug\" and is not a page", $stopped->getMessage() );
		}

		$this->assertSame( array(), get_pages() );
	}

	/**
	 * A mistake in the data file is named, and no page is created.
	 *
	 * @testWith [{"mortgage": {"template": "wide-pag"}}, "the theme has no template \"wide-pag\" for the page \"mortgage\""]
	 *           [{"mortgage": {"pattern": null}}, "The page \"mortgage\" has no \"pattern\""]
	 *           [{"mortgage": {"en": null}}, "The page \"mortgage\" has no \"en.slug\""]
	 *           [{"mortgage": {"uk": {"title": ""}}}, "The page \"mortgage\" has no \"uk.title\""]
	 *
	 * @param array<string, mixed> $changes Changes of the data.
	 * @param string               $message Part of the message.
	 * @return void
	 */
	public function test_mistake_in_the_data( array $changes, string $message ): void {
		$data = array_replace_recursive( JsonFile::read( dirname( WP_CONTENT_DIR, 2 ) . '/data/pages.json' ), $changes );
		$file = wp_tempnam();
		file_put_contents( $file, wp_json_encode( $data ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary file.

		try {
			( new PagesCommand( $file ) )->setup();
			$this->fail( 'The command has not stopped.' );
		} catch ( CommandStopped $stopped ) {
			$this->assertStringContainsString( $message, $stopped->getMessage() );
		} finally {
			wp_delete_file( $file );
		}

		$this->assertSame( array(), get_pages() );
	}

	/**
	 * Without the theme the page would be empty, so it is not created.
	 *
	 * @return void
	 */
	public function test_missing_theme(): void {
		ProjectTheme::deactivate();
		// With the theme still active the command would read its patterns again.
		switch_theme( WP_DEFAULT_THEME );

		try {
			$this->command->setup();
			$this->fail( 'The command has not stopped.' );
		} catch ( CommandStopped $stopped ) {
			$this->assertStringContainsString( 'wp theme activate mb-real-estate-theme', $stopped->getMessage() );
		}

		$this->assertSame( array(), get_pages() );
	}

	/**
	 * Creates a post with the address of a page of the theme.
	 *
	 * @param string $post_type Post type.
	 * @param string $slug      Slug.
	 * @return WP_Post
	 */
	private function create_with_the_address( string $post_type, string $slug ): WP_Post {
		return self::factory()->post->create_and_get(
			array(
				'post_type' => $post_type,
				'post_name' => $slug,
			)
		);
	}
}
