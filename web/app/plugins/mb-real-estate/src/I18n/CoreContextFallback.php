<?php
/**
 * Translations of WordPress strings that got a context.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\I18n;

use MB\RealEstate\Contracts\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps a string of WordPress translated while the translation of WordPress is older than WordPress.
 *
 * WordPress 7.2 gave the label of the breadcrumbs a context, and a translation made for an earlier version
 * has it only without one. An entry can be removed once the translation of every language of the site has it.
 */
final class CoreContextFallback implements Service {

	/**
	 * Contexts by the text that had none before.
	 *
	 * @var array<string, list<string>>
	 */
	private const STRINGS = array(
		'Breadcrumbs' => array( 'aria label' ),
	);

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'gettext_with_context_default', array( $this, 'translate_without_context' ), 10, 3 );
	}

	/**
	 * Returns the translation without the context when there is none with it.
	 *
	 * @param string $translation Translation, the text itself when there is none.
	 * @param string $text        Text to translate.
	 * @param string $context     Context of the text.
	 * @return string
	 */
	public function translate_without_context( string $translation, string $text, string $context ): string {
		if ( $translation !== $text || ! in_array( $context, self::STRINGS[ $text ] ?? array(), true ) ) {
			return $translation;
		}

		// phpcs:ignore WordPress.WP.I18n.LowLevelTranslationFunction, WordPress.WP.I18n.NonSingularStringLiteralText, WordPress.WP.I18n.MissingArgDomain -- A string of WordPress from the list above, not one of the plugin.
		return translate( $text );
	}
}
