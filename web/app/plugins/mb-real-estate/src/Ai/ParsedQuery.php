<?php
/**
 * Result of parsing a search phrase.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Ai;

defined( 'ABSPATH' ) || exit;

/**
 * Filters read from a visitor's phrase, or the phrase itself when they could not be read.
 */
final class ParsedQuery {

	public const PARSED = 'parsed';

	public const FALLBACK = 'fallback';

	public const NOT_CONFIGURED = 'not_configured';

	public const PROVIDER_ERROR = 'provider_error';

	public const TIMEOUT = 'timeout';

	public const INVALID_ANSWER = 'invalid_answer';

	public const NOTHING_RECOGNISED = 'nothing_recognised';

	/**
	 * The terms to choose from could not be read: the search itself is likely to fail too.
	 */
	public const UNAVAILABLE = 'unavailable';

	/**
	 * Constructor.
	 *
	 * @param string               $status   PARSED or FALLBACK.
	 * @param string|null          $reason   Why the phrase was not parsed, null when it was.
	 * @param string               $language Language of the term IDs.
	 * @param array<string, mixed> $filters  Checked, non-empty arguments of GET /mbre/v1/properties.
	 */
	private function __construct(
		public readonly string $status,
		public readonly ?string $reason,
		public readonly string $language,
		public readonly array $filters,
	) {
	}

	/**
	 * Returns the result of a phrase that was understood.
	 *
	 * @param string               $language Language of the term IDs.
	 * @param array<string, mixed> $filters  Checked filters.
	 * @return self
	 */
	public static function parsed( string $language, array $filters ): self {
		return new self( self::PARSED, null, $language, $filters );
	}

	/**
	 * Returns the result that sends the phrase to the plain text search.
	 *
	 * @param string $reason   One of the reason constants.
	 * @param string $language Language of the request.
	 * @param string $phrase   Normalized phrase.
	 * @return self
	 */
	public static function fallback( string $reason, string $language, string $phrase ): self {
		return new self( self::FALLBACK, $reason, $language, '' === $phrase ? array() : array( 'text' => $phrase ) );
	}

	/**
	 * Returns the body of a REST response.
	 *
	 * @return array{status: string, reason: string|null, lang: string, filters: object}
	 */
	public function to_array(): array {
		return array(
			'status'  => $this->status,
			'reason'  => $this->reason,
			'lang'    => $this->language,
			// An empty list would become "[]" in JSON.
			'filters' => (object) $this->filters,
		);
	}
}
