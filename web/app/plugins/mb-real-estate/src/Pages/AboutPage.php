<?php
/**
 * Page about the project.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Pages;

use MB\RealEstate\Generator\EnglishVersions;
use MB\RealEstate\Generator\JsonFile;
use MB\RealEstate\I18n\LanguageSetup;
use RuntimeException;
use WP_Block_Patterns_Registry;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Creates the page about the project in the languages of the site. Its text is a pattern of the theme.
 */
final class AboutPage {

	public const PATTERN = 'mb-real-estate-theme/about';

	/**
	 * Constructor.
	 *
	 * @param string $file JSON file with the slug, the title and the description in each language.
	 */
	public function __construct( private readonly string $file ) {
	}

	/**
	 * Creates the missing pages and links them. What is already there stays.
	 *
	 * @return list<int>|null IDs of the created pages, none when they were only linked, null when nothing was missing.
	 *
	 * @throws RuntimeException When a page found is not the right one, or a page or the link is not saved.
	 *
	 * @phpstan-impure
	 */
	public function create(): ?array {
		if ( ! WP_Block_Patterns_Registry::get_instance()->is_registered( self::PATTERN ) ) {
			throw new RuntimeException( 'The text of the page is in the theme: run "wp theme activate mb-real-estate-theme".' );
		}

		$has_english = EnglishVersions::are_possible();
		$pages       = $this->find();

		foreach ( $pages as $language => $page_id ) {
			self::check( $page_id, $has_english ? $language : null );
		}

		$texts   = $this->texts();
		$missing = array_keys( array_diff_key( $texts, $pages ) );

		if ( array() === $missing && ( ! $has_english || self::are_linked( $pages ) ) ) {
			return null;
		}

		foreach ( $this->with_own_text() as $page_id ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
			throw new RuntimeException( sprintf( 'Nothing is changed: the post %d has the address of the page about the project and a text of its own, so it gets no translation.', $page_id ) );
		}

		$created = array();

		foreach ( $missing as $language ) {
			$page_id = $this->insert( $texts[ $language ] );

			if ( $has_english ) {
				pll_set_post_language( $page_id, $language );
			}

			$pages[ $language ] = $page_id;
			$created[]          = $page_id;
		}

		if ( $has_english ) {
			// The last step: a repeated run links what a failed one has left.
			EnglishVersions::link_posts( $pages[ LanguageSetup::DEFAULT_LANGUAGE ], $pages[ EnglishVersions::LANGUAGE ] );
		}

		return $created;
	}

	/**
	 * Says what may surprise the owner of the site in the pages, which stay as they are.
	 *
	 * @return list<string>
	 */
	public function warnings(): array {
		$unpublished = array_filter( $this->find(), static fn ( int $page_id ): bool => 'publish' !== get_post_status( $page_id ) );

		return array(
			...array_map( static fn ( int $page_id ): string => sprintf( 'The post %d has a text of its own and is left as it is.', $page_id ), $this->with_own_text() ),
			...array_map( static fn ( int $page_id ): string => sprintf( 'The post %d is not published: visitors cannot open it.', $page_id ), array_values( $unpublished ) ),
		);
	}

	/**
	 * Finds the pages whose text is not the pattern of the theme: of somebody else, or saved in the editor.
	 *
	 * @return list<int> IDs.
	 */
	private function with_own_text(): array {
		return array_values( array_filter( $this->find(), static fn ( int $page_id ): bool => ! str_contains( (string) get_post_field( 'post_content', $page_id, 'raw' ), self::PATTERN ) ) );
	}

	/**
	 * Reads the texts in the languages of the site.
	 *
	 * @return array<string, array<string, string>> Slug, title and description by language.
	 */
	private function texts(): array {
		$languages = EnglishVersions::are_possible() ? array( LanguageSetup::DEFAULT_LANGUAGE, EnglishVersions::LANGUAGE ) : array( LanguageSetup::DEFAULT_LANGUAGE );

		return array_intersect_key( JsonFile::read( $this->file ), array_flip( $languages ) );
	}

	/**
	 * Finds the pages by their addresses. A translation may have got another address since.
	 *
	 * @return array<string, int> IDs by language.
	 */
	private function find(): array {
		$pages = array_filter( array_map( static fn ( array $text ): ?WP_Post => get_page_by_path( $text['slug'] ), $this->texts() ) );
		$pages = array_map( static fn ( WP_Post $page ): int => $page->ID, $pages );

		return EnglishVersions::are_possible() && 1 === count( $pages ) ? $pages + pll_get_post_translations( reset( $pages ) ) : $pages;
	}

	/**
	 * Stops at a page that is not ready to be the page about the project.
	 *
	 * @param int         $page_id  Page ID.
	 * @param string|null $language Language that the page must have, null on a site with one language.
	 * @return void
	 *
	 * @throws RuntimeException When the post is not a page, is in the trash or has another language.
	 */
	private static function check( int $page_id, ?string $language ): void {
		$problem = null;

		if ( 'trash' === get_post_status( $page_id ) ) {
			// Polylang still counts it as a translation.
			$problem = 'is in the trash: restore it or delete it permanently';
		} elseif ( 'page' !== get_post_type( $page_id ) ) {
			$problem = 'has the address of the page about the project and is not a page';
		} elseif ( null !== $language && pll_get_post_language( $page_id ) !== $language ) {
			$problem = sprintf( 'has to be in the language "%s"', $language );
		}

		if ( null !== $problem ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
			throw new RuntimeException( sprintf( 'Nothing is changed: the post %1$d %2$s.', $page_id, $problem ) );
		}
	}

	/**
	 * Checks whether the pages are translations of each other.
	 *
	 * @param array<string, int> $pages IDs by language.
	 * @return bool
	 */
	private static function are_linked( array $pages ): bool {
		return pll_get_post( $pages[ LanguageSetup::DEFAULT_LANGUAGE ], EnglishVersions::LANGUAGE ) === $pages[ EnglishVersions::LANGUAGE ];
	}

	/**
	 * Creates a page.
	 *
	 * @param array<string, string> $text Slug, title and description.
	 * @return int Page ID.
	 *
	 * @throws RuntimeException When the page is not saved.
	 */
	private function insert( array $text ): int {
		$page_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_name'    => $text['slug'],
					'post_title'   => $text['title'],
					'post_excerpt' => $text['description'],
					'post_content' => sprintf( '<!-- wp:pattern {"slug":"%s"} /-->', self::PATTERN ),
				)
			),
			true
		);

		if ( is_wp_error( $page_id ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
			throw new RuntimeException( sprintf( 'The page "%s" is not saved: %s', $text['slug'], $page_id->get_error_message() ) );
		}

		return $page_id;
	}
}
