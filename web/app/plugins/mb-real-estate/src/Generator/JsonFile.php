<?php
/**
 * JSON file reader.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Generator;

use JsonException;
use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Reads reference data files.
 */
final class JsonFile {

	/**
	 * Reads and decodes a JSON file.
	 *
	 * @param string $path File path.
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When the file cannot be read or is not valid JSON.
	 */
	public static function read( string $path ): array {
		if ( ! is_readable( $path ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
			throw new RuntimeException( sprintf( 'Reference file "%s" is missing.', $path ) );
		}

		try {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file, not a URL.
			return (array) json_decode( (string) file_get_contents( $path ), true, 512, JSON_THROW_ON_ERROR );
		} catch ( JsonException $exception ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
			throw new RuntimeException( sprintf( 'Reference file "%s" is not valid JSON: %s', $path, $exception->getMessage() ), 0, $exception );
		}
	}
}
