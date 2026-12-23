<?php
/**
 * Tests for the page of the search index.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Admin;

use MB\RealEstate\Admin\IndexPage;
use MB\RealEstate\I18n\TextDomain;
use WP_UnitTestCase;

/**
 * Index page tests. They use a fixture asset file, so no build is needed.
 */
final class IndexPageTest extends WP_UnitTestCase {

	private const FIXTURES = __DIR__ . '/../../fixtures/admin';

	/**
	 * Removes the menu, the script and the styles after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		wp_dequeue_script( IndexPage::HANDLE );
		wp_deregister_script( IndexPage::HANDLE );
		wp_dequeue_style( 'wp-components' );
		remove_submenu_page( 'tools.php', IndexPage::SLUG );

		parent::tear_down();
	}

	/**
	 * Only a user who may rebuild the index over REST gets the page.
	 *
	 * @testWith ["administrator", true]
	 *           ["editor", false]
	 *
	 * @param string $role     Role.
	 * @param bool   $has_page Whether the page is in the Tools menu.
	 * @return void
	 */
	public function test_page_is_for_administrators( string $role, bool $has_page ): void {
		$this->log_in( $role );
		$page = new IndexPage( self::FIXTURES );
		$page->register();
		$this->assertSame( 10, has_action( 'admin_menu', array( $page, 'add' ) ) );

		$page->add();

		$this->assertSame( $has_page, $this->is_in_menu() );
	}

	/**
	 * The page has a heading, the element for the script and a text for a browser without scripts.
	 *
	 * @return void
	 */
	public function test_markup(): void {
		$html = get_echo( array( new IndexPage( self::FIXTURES ), 'render' ) );

		$this->assertStringContainsString( '<h1>Property index</h1>', $html );
		$this->assertStringContainsString( '<div class="index_page__js"></div>', $html );
		$this->assertStringContainsString( '<noscript>', $html );
		$this->assertStringNotContainsString( 'npm run build', $html );
	}

	/**
	 * The script and the styles of the components load on this page only.
	 *
	 * @return void
	 */
	public function test_script_is_only_on_the_page(): void {
		$page = new IndexPage( self::FIXTURES );
		$page->register();
		$this->assertSame( 10, has_action( 'admin_enqueue_scripts', array( $page, 'enqueue' ) ) );

		$page->enqueue( 'tools_page_other' );
		$this->assertFalse( wp_script_is( IndexPage::HANDLE ) );

		$page->enqueue( 'tools_page_' . IndexPage::SLUG );
		$this->assertTrue( wp_script_is( IndexPage::HANDLE ) );
		$this->assertTrue( wp_style_is( 'wp-components' ) );

		$script = wp_scripts()->registered[ IndexPage::HANDLE ];
		$this->assertStringEndsWith( '/index-page.js', $script->src );
		$this->assertSame( array( 'wp-api-fetch', 'wp-element' ), array_slice( $script->deps, 0, 2 ) );
		$this->assertSame( 'fixture', $script->ver );
		$this->assertSame( TextDomain::DOMAIN, $script->textdomain );
	}

	/**
	 * Without a build the page says what to do.
	 *
	 * @return void
	 */
	public function test_missing_build(): void {
		$page = new IndexPage( __DIR__ );
		$page->enqueue( 'tools_page_' . IndexPage::SLUG );
		$html = get_echo( array( $page, 'render' ) );

		$this->assertFalse( wp_script_is( IndexPage::HANDLE ) );
		$this->assertStringContainsString( 'npm run build', $html );
		$this->assertStringNotContainsString( 'index_page__js', $html );
	}

	/**
	 * Logs in a new user.
	 *
	 * @param string $role Role.
	 * @return void
	 */
	private function log_in( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	/**
	 * Checks whether the page is in the Tools menu.
	 *
	 * @return bool
	 */
	private function is_in_menu(): bool {
		global $submenu;

		return in_array( IndexPage::SLUG, array_column( $submenu['tools.php'] ?? array(), 2 ), true );
	}
}
