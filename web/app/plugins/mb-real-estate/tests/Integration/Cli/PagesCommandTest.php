<?php
/**
 * Tests for the WP-CLI pages command.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Cli;

use MB\RealEstate\Cli\PagesCommand;
use MB\RealEstate\Pages\AboutPage;
use MB\RealEstate\Tests\Integration\Theme\ProjectTheme;
use WP_Post;
use WP_UnitTestCase;

/**
 * Pages command tests on a site without Polylang.
 */
final class PagesCommandTest extends WP_UnitTestCase {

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

		$this->set_permalink_structure( '/%postname%/' );
		ProjectTheme::activate( 'uk' );
		$this->command = new PagesCommand( new AboutPage( dirname( WP_CONTENT_DIR, 2 ) . '/data/about-page.json' ) );
		FakeCli::take();
	}

	/**
	 * Turns the theme off.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		ProjectTheme::deactivate();
		$this->set_permalink_structure( '' );
		parent::tear_down();

		// The theme is switched back with the database, so WordPress does not clear its theme.json cache.
		wp_clean_theme_json_cache();
	}

	/**
	 * The command creates one page with the text of the theme, and only once.
	 *
	 * @return void
	 */
	public function test_setup(): void {
		$this->command->setup();
		$this->command->setup();

		$this->assertSame( array( 'Success: Created http://example.org/about/', 'Success: Nothing to create.' ), FakeCli::take() );
		$this->assertCount( 1, get_pages() );

		$page = get_page_by_path( 'about' );
		$this->assertSame( 'Про проєкт', $page->post_title );

		$html = apply_filters( 'the_content', $page->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- A core filter.
		$this->assertStringContainsString( '>Що всередині</h2>', $html );
		$this->assertStringContainsString( 'href="https://github.com/MaksymBerezhnoy/real-estate-platform/blob/main/README.md#measurement-methodology"', $html );
		$this->assertSame( 4, substr_count( $html, '<tr><td' ) );
		$this->assertStringContainsString( '>1997</td>', $html );
	}

	/**
	 * A page of somebody else with the same address stays as it is, and the command says so without a failure.
	 *
	 * @return void
	 */
	public function test_foreign_page(): void {
		$page = $this->create_with_the_address( 'page' );

		$this->command->setup();

		$this->assertSame( array( "Warning: The post $page->ID has a text of its own and is left as it is.", 'Success: Nothing to create.' ), FakeCli::take() );
		$this->assertCount( 1, get_pages() );
		$this->assertEquals( $page->to_array(), get_post( $page->ID )->to_array() );
	}

	/**
	 * With the address taken by a file the page is still missing, so the command fails.
	 *
	 * @return void
	 */
	public function test_file_with_the_address(): void {
		$file = $this->create_with_the_address( 'attachment' );

		try {
			$this->command->setup();
			$this->fail( 'The command has not stopped.' );
		} catch ( CommandStopped $stopped ) {
			$this->assertStringContainsString( "the post $file->ID has the address of the page about the project and is not a page", $stopped->getMessage() );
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

		try {
			$this->command->setup();
			$this->fail( 'The command has not stopped.' );
		} catch ( CommandStopped $stopped ) {
			$this->assertStringContainsString( 'wp theme activate mb-real-estate-theme', $stopped->getMessage() );
		}

		$this->assertSame( array(), get_pages() );
	}

	/**
	 * Creates a post with the address of the page about the project.
	 *
	 * @param string $post_type Post type.
	 * @return WP_Post
	 */
	private function create_with_the_address( string $post_type ): WP_Post {
		return self::factory()->post->create_and_get(
			array(
				'post_type' => $post_type,
				'post_name' => 'about',
			)
		);
	}
}
