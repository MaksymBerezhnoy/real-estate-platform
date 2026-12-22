<?php
/**
 * Language setup.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\I18n;

use MB\RealEstate\PostTypes\Property;
use PLL_Language;
use RuntimeException;
use WP_Error;
use WP_Syntex\Polylang\Options\Options;

/**
 * Creates the languages of the site in Polylang and gives the existing content the default one.
 */
final class LanguageSetup {

	public const DEFAULT_LANGUAGE = 'uk';

	/**
	 * Locales by language code. Polylang knows their names and flags.
	 */
	private const LOCALES = array(
		self::DEFAULT_LANGUAGE => 'uk',
		'en'                   => 'en_US',
	);

	/**
	 * Polylang options: the code is a directory in the address, except for the default language.
	 */
	private const OPTIONS = array(
		'force_lang'    => 1,
		'rewrite'       => true,
		'hide_default'  => true,
		'redirect_lang' => false,
		// The address alone decides the language, not the browser.
		'browser'       => false,
		'media_support' => false,
	);

	/**
	 * Checks whether Polylang is active: it loads its API after it has started.
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		return function_exists( 'PLL' );
	}

	/**
	 * Sets everything up. What is already there stays.
	 *
	 * @return array{languages: list<string>, posts: int, terms: int} Created languages, and content that got the default one.
	 *
	 * @throws RuntimeException When Polylang refuses a language or an option.
	 */
	public function run(): array {
		$model   = PLL()->model;
		$options = $this->options();
		$created = array();

		$this->check( $options->merge( self::OPTIONS ) );

		foreach ( array_keys( self::LOCALES ) as $order => $code ) {
			if ( $model->get_language( $code ) instanceof PLL_Language ) {
				continue;
			}

			$this->check(
				$model->add_language(
					array(
						'locale'     => self::LOCALES[ $code ],
						'term_group' => $order,
					)
				)
			);
			$created[] = $code;
		}

		$model->update_default_lang( self::DEFAULT_LANGUAGE );

		if ( pll_default_language() !== self::DEFAULT_LANGUAGE ) {
			throw new RuntimeException( 'Polylang did not change the default language.' );
		}

		$missing = $this->find_without_language();

		if ( array() !== array_filter( $missing ) ) {
			// Polylang writes 1000 rows at a time, without the hooks of every post.
			$model->set_language_in_mass();
			// It leaves the cached terms of the objects: a persistent cache would keep them without a language.
			wp_cache_delete_multiple( $missing['posts'], 'language_relationships' );
			wp_cache_delete_multiple( $missing['terms'], 'term_language_relationships' );
		}

		// Polylang would do it at the end of the request.
		$options->save_all();
		// The next request builds the rules with the new addresses.
		delete_option( 'rewrite_rules' );
		// The setup wizard would open on the next visit to the admin.
		delete_transient( 'pll_activation_redirect' );

		return array( 'languages' => $created ) + array_map( 'count', $missing );
	}

	/**
	 * Returns the languages of the site.
	 *
	 * @return list<array{code: string, locale: string, is_default: bool, url: string, properties: int}>
	 */
	public function languages(): array {
		return array_map(
			static fn ( PLL_Language $language ): array => array(
				'code'       => $language->slug,
				'locale'     => $language->locale,
				'is_default' => (bool) $language->is_default,
				'url'        => $language->get_home_url(),
				'properties' => pll_count_posts( $language->slug, array( 'post_type' => Property::POST_TYPE ) ),
			),
			array_values( PLL()->model->get_languages_list() )
		);
	}

	/**
	 * Counts the translated content that has no language.
	 *
	 * @return array{posts: int, terms: int}
	 */
	public function without_language(): array {
		return array_map( 'count', $this->find_without_language() );
	}

	/**
	 * Finds the translated content that has no language.
	 *
	 * @return array{posts: array<int, int>, terms: array<int, int>} IDs.
	 */
	private function find_without_language(): array {
		$objects = PLL()->model->get_objects_with_no_lang();

		return array(
			'posts' => $objects['posts'] ?? array(),
			'terms' => $objects['terms'] ?? array(),
		);
	}

	/**
	 * Returns the options of Polylang. The stubs lose the namespace of the class.
	 *
	 * @return Options
	 */
	private function options(): Options {
		/** @var Options $options */ // phpcs:ignore Generic.Commenting.DocComment.MissingShort -- Type for PHPStan.
		$options = PLL()->model->options;

		return $options;
	}

	/**
	 * Turns an error of Polylang into an exception.
	 *
	 * @param mixed $result Result of a call. An error without messages means success.
	 * @return void
	 *
	 * @throws RuntimeException When there is an error.
	 */
	private function check( mixed $result ): void {
		if ( $result instanceof WP_Error && $result->has_errors() ) {
			throw new RuntimeException( esc_html( implode( ' ', $result->get_error_messages() ) ) );
		}
	}
}
