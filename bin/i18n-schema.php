<?php

/**
 * Lets "wp i18n make-pot" work without a network: it takes the list of translated block.json fields from this directory.
 *
 *   wp --require=bin/i18n-schema.php i18n make-pot ...
 *
 * The command downloads the list from develop.svn.wordpress.org. WP-CLI 2.12 stops when the server does not answer: it
 * does not catch the error, and the copy to fall back to is missing in its phar file. block-i18n.json is the file of
 * WordPress (wp-includes, GPL-2.0-or-later); a unit test compares the two.
 */

declare( strict_types=1 );

use WP_CLI\I18n\JsonSchemaExtractor;

WP_CLI::add_hook(
	'before_invoke:i18n make-pot',
	static function (): void {
		$extractor = new ReflectionClass( JsonSchemaExtractor::class );
		$schema    = json_decode( (string) file_get_contents( __DIR__ . '/block-i18n.json' ), false, 512, JSON_THROW_ON_ERROR );

		// The command would take an empty value for a missing one and download the list.
		if ( ! $schema instanceof stdClass ) {
			throw new UnexpectedValueException( 'bin/block-i18n.json is not a JSON object.' );
		}

		// The command asks its cache first.
		$extractor->getProperty( 'schema_cache' )->setValue( null, array( $extractor->getConstant( 'BLOCK_JSON_SOURCE' ) => $schema ) );
	}
);
