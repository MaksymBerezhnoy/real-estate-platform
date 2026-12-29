<?php
/**
 * Page of the theme.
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
 * Creates a page in the languages of the site. Its text is a pattern of the theme.
 */
final class ThemePage {

	/**
	 * Constructor.
	 *
	 * @param string                               $name     Name for the messages.
	 * @param string                               $pattern  Pattern with the text.
	 * @param string                               $template Template of the theme, empty for the usual one.
	 * @param array<string, array<string, string>> $texts    Slug, title and description by language.
	 */
	private function __construct( private readonly string $name, private readonly string $pattern, private readonly string $template, private readonly array $texts ) {
	}

	/**
	 * Reads the pages from a file.
	 *
	 * @param string $file JSON file with the pattern, the template, and the slug, the title and the description in each language.
	 * @return array<string, self> Pages by name.
	 *
	 * @throws RuntimeException When the file cannot be read, or a page in it has no text.
	 */
	public static function all( string $file ): array {
		$pages = array();

		foreach ( JsonFile::read( $file ) as $name => $page ) {
			$name  = (string) $name;
			$texts = array();

			foreach ( array( LanguageSetup::DEFAULT_LANGUAGE, EnglishVersions::LANGUAGE ) as $language ) {
				foreach ( array( 'slug', 'title', 'description' ) as $field ) {
					$texts[ $language ][ $field ] = self::required( $page, $name, $language, $field );
				}
			}

			$pages[ $name ] = new self( $name, self::required( $page, $name, 'pattern' ), isset( $page['template'] ) ? self::required( $page, $name, 'template' ) : '', $texts );
		}

		return $pages;
	}

	/**
	 * Returns a text from the data of a page.
	 *
	 * @param mixed  $value   Data of the page.
	 * @param string $name    Name of the page.
	 * @param string ...$path Keys that lead to the text.
	 * @return string
	 *
	 * @throws RuntimeException When there is no such text.
	 */
	private static function required( mixed $value, string $name, string ...$path ): string {
		foreach ( $path as $key ) {
			$value = is_array( $value ) ? $value[ $key ] ?? null : null;
		}

		if ( ! is_string( $value ) || '' === $value ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
			throw new RuntimeException( sprintf( 'The page "%1$s" has no "%2$s" in the file of the pages.', $name, implode( '.', $path ) ) );
		}

		return $value;
	}

	/**
	 * Checks that the pages can be created or are already there. Changes nothing.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the theme has no text or template for the page, or a page found is not the right one.
	 */
	public function check(): void {
		if ( ! $this->has_pattern() ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
			throw new RuntimeException( sprintf( 'Nothing is changed: the active theme has no pattern "%1$s" with the text of the page "%2$s". Run "wp theme activate mb-real-estate-theme", or update the theme.', $this->pattern, $this->name ) );
		}

		// WordPress looks at the template only after it has saved the page.
		if ( '' !== $this->template && ! isset( wp_get_theme()->get_page_templates( null, 'page' )[ $this->template ] ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
			throw new RuntimeException( sprintf( 'Nothing is changed: the theme has no template "%1$s" for the page "%2$s".', $this->template, $this->name ) );
		}

		$pages = $this->find();

		foreach ( $pages as $language => $page_id ) {
			$this->check_post( $page_id, EnglishVersions::are_possible() ? $language : null );
		}

		if ( $this->is_complete( $pages ) ) {
			return;
		}

		foreach ( $this->with_own_text() as $page_id ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
			throw new RuntimeException( sprintf( 'Nothing is changed: the post %1$d has the address of the page "%2$s" and a text of its own, so it gets no translation.', $page_id, $this->name ) );
		}
	}

	/**
	 * Checks whether the theme has the pattern, also one that is newer than the list WordPress keeps.
	 *
	 * @return bool
	 */
	private function has_pattern(): bool {
		$registry = WP_Block_Patterns_Registry::get_instance();

		if ( ! $registry->is_registered( $this->pattern ) ) {
			// WordPress keeps the list of the pattern files per version of the theme: a file added since is not in it.
			wp_get_theme()->delete_pattern_cache();
			_register_theme_block_patterns();
		}

		return $registry->is_registered( $this->pattern );
	}

	/**
	 * Creates the missing pages and links them. What is already there stays.
	 *
	 * @return list<int>|null IDs of the created pages, none when they were only linked, null when nothing was missing.
	 *
	 * @throws RuntimeException When the check fails, or a page or the link is not saved.
	 *
	 * @phpstan-impure
	 */
	public function create(): ?array {
		$this->check();

		$pages = $this->find();

		if ( $this->is_complete( $pages ) ) {
			return null;
		}

		$has_english = EnglishVersions::are_possible();
		$created     = array();

		foreach ( array_diff_key( $this->texts(), $pages ) as $language => $text ) {
			$page_id = $this->insert( $text );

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
		return array_values( array_filter( $this->find(), fn ( int $page_id ): bool => ! str_contains( (string) get_post_field( 'post_content', $page_id, 'raw' ), $this->pattern ) ) );
	}

	/**
	 * Returns the texts in the languages of the site.
	 *
	 * @return array<string, array<string, string>> Slug, title and description by language.
	 */
	private function texts(): array {
		$languages = EnglishVersions::are_possible() ? array( LanguageSetup::DEFAULT_LANGUAGE, EnglishVersions::LANGUAGE ) : array( LanguageSetup::DEFAULT_LANGUAGE );

		return array_intersect_key( $this->texts, array_flip( $languages ) );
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
	 * Stops at a post that cannot be the page.
	 *
	 * @param int         $page_id  Page ID.
	 * @param string|null $language Language that the page must have, null on a site with one language.
	 * @return void
	 *
	 * @throws RuntimeException When the post is not a page, is in the trash or has another language.
	 */
	private function check_post( int $page_id, ?string $language ): void {
		$problem = null;

		if ( 'trash' === get_post_status( $page_id ) ) {
			// Polylang still counts it as a translation.
			$problem = 'is in the trash: restore it or delete it permanently';
		} elseif ( 'page' !== get_post_type( $page_id ) ) {
			$problem = sprintf( 'has the address of the page "%s" and is not a page', $this->name );
		} elseif ( null !== $language && pll_get_post_language( $page_id ) !== $language ) {
			$problem = sprintf( 'has to be in the language "%s"', $language );
		}

		if ( null !== $problem ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
			throw new RuntimeException( sprintf( 'Nothing is changed: the post %1$d %2$s.', $page_id, $problem ) );
		}
	}

	/**
	 * Checks whether every page is there and linked.
	 *
	 * @param array<string, int> $pages IDs by language.
	 * @return bool
	 */
	private function is_complete( array $pages ): bool {
		return array() === array_diff_key( $this->texts(), $pages ) && ( ! EnglishVersions::are_possible() || self::are_linked( $pages ) );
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
					'post_type'     => 'page',
					'post_status'   => 'publish',
					'post_name'     => $text['slug'],
					'post_title'    => $text['title'],
					'post_excerpt'  => $text['description'],
					'page_template' => $this->template,
					'post_content'  => sprintf( '<!-- wp:pattern {"slug":"%s"} /-->', $this->pattern ),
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
