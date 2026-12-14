<?php
/**
 * The Polylang functions that the index uses.
 *
 * The language comes from a global; without it they behave as if Polylang had no languages, so
 * loading this file does not affect other tests.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- The names belong to Polylang.

/**
 * Returns the language of a post.
 *
 * @param int $post_id Post ID.
 * @return string|false
 */
function pll_get_post_language( int $post_id ): string|false {
	return 0 === $post_id ? false : ( $GLOBALS['mbre_test_post_language'] ?? false );
}

/**
 * Returns the default language.
 *
 * @return string|false
 */
function pll_default_language(): string|false {
	return $GLOBALS['mbre_test_default_language'] ?? false;
}

/**
 * Returns the language of the request.
 *
 * @return string|false
 */
function pll_current_language(): string|false {
	return $GLOBALS['mbre_test_current_language'] ?? false;
}
