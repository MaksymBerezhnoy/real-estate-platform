<?php
/**
 * AI mode of the search form.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Ai;

use MB\RealEstate\Contracts\FilterModel;
use MB\RealEstate\Contracts\Service;
use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * Tells the search form whether to offer the AI mode: only when the phrase parser has a model to call.
 */
final class SearchMode implements Service {

	/**
	 * Filter that the search block applies under this name. Its value says nothing about the key except that there is one.
	 */
	public const FILTER = 'mbre_ai_search_offered';

	/**
	 * Constructor.
	 *
	 * @param FilterModel $model The model of the phrase parser.
	 */
	public function __construct( private readonly FilterModel $model ) {
	}

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( self::FILTER, array( $this, 'is_offered' ) );
	}

	/**
	 * Checks whether the model can be called, as the route of the parser does.
	 *
	 * @return bool
	 */
	public function is_offered(): bool {
		try {
			return $this->model->is_configured();
		} catch ( Throwable ) {
			return false;
		}
	}
}
