<?php
/**
 * Property search block template.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

use MB\RealEstate\Grid\GridFilters;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Rest\ParseController;
use MB\RealEstate\Search\IndexLanguage;
use MB\RealEstate\Search\SearchCriteria;

defined( 'ABSPATH' ) || exit;

$mbre_url = get_post_type_archive_link( Property::POST_TYPE );

if ( ! $mbre_url ) {
	return;
}

// With plain permalinks the archive is ?post_type=..., and a GET form replaces the query string of its address.
wp_parse_str( (string) wp_parse_url( $mbre_url, PHP_URL_QUERY ), $mbre_hidden );

// The labels are hidden here, so the first option of each list says what it is about.
$mbre_selects = array(
	'district'  => array(
		'label'   => __( 'District', 'mb-real-estate' ),
		'options' => GridFilters::districts(),
	),
	'type'      => array(
		'label'   => __( 'Property type', 'mb-real-estate' ),
		'options' => GridFilters::types(),
	),
	'rooms'     => array(
		'label'   => __( 'Number of rooms', 'mb-real-estate' ),
		'options' => array( '' => __( 'Rooms: all', 'mb-real-estate' ) ) + GridFilters::rooms(),
	),
	'price_max' => array(
		'label'   => __( 'Price to', 'mb-real-estate' ),
		'options' => GridFilters::highest_prices(),
	),
);

$mbre_id      = wp_unique_prefixed_id( 'mbre-property-search-' );
$mbre_wrapper = array(
	'class'           => 'mbre-property-search',
	'aria-labelledby' => "$mbre_id-title",
);

/**
 * Filters whether the search form offers the AI mode. The plugin answers that the phrase parser has a model to call.
 *
 * @param bool $is_offered Whether to offer the mode.
 */
$mbre_is_ai = true === apply_filters( 'mbre_ai_search_offered', false );

if ( $mbre_is_ai ) {
	$mbre_examples = array(
		// The first one is also the placeholder of the field: it has to fit a phone.
		__( 'Two rooms in Podil up to 120,000', 'mb-real-estate' ),
		__( 'House in Holosiiv up to 300,000', 'mb-real-estate' ),
		__( 'Three rooms in Obolon from 80 m²', 'mb-real-estate' ),
	);

	// The build writes the version next to the file; the tests render the source, which has none.
	$mbre_asset   = __DIR__ . '/request.asset.php';
	$mbre_version = is_readable( $mbre_asset ) ? ( require $mbre_asset )['version'] : '';

	// The same for every search form of the page: what the script needs to ask the parser and to check its answer.
	wp_interactivity_state(
		'mbre/property-search',
		array(
			'route'    => esc_url_raw( rest_url( 'mbre/v1' . ParseController::ROUTE ) ),
			// The part of the script that is loaded with the first phrase, see view.js.
			'request'  => esc_url_raw( add_query_arg( array_filter( array( 'ver' => $mbre_version ) ), plugins_url( 'request.js', __FILE__ ) ) ),
			'language' => ( new IndexLanguage() )->current(),
			'limits'   => array(
				'rooms' => SearchCriteria::MAX_ROOMS,
				'price' => MetaKey::Price->range()[1],
				'area'  => MetaKey::Area->range()[1],
				'floor' => MetaKey::Floor->range()[1],
				'text'  => SearchCriteria::MAX_TEXT_LENGTH,
			),
			'texts'    => array(
				'pending' => __( 'Reading your request…', 'mb-real-estate' ),
				'empty'   => __( 'Type what you are looking for.', 'mb-real-estate' ),
				/* translators: %s: time of day, such as 14:35. */
				'limited' => __( 'The AI search has had too many requests. Try again after %s, or search by text now.', 'mb-real-estate' ),
			),
		)
	);

	// The state of this form. Everything is off until the script starts: without it the form is a plain one.
	$mbre_wrapper = array(
		'data-wp-interactive'         => 'mbre/property-search',
		'data-wp-context'             => (string) wp_json_encode(
			array(
				'isLive'    => false,
				'isAi'      => false,
				'isBusy'    => false,
				'isLimited' => false,
				'isLeaving' => false,
				'phrase'    => '',
				'status'    => '',
			)
		),
		'data-wp-init'                => 'callbacks.start',
		'data-wp-on--submit'          => 'actions.submit',
		// A page restored from the back-forward cache was left while waiting for the answer.
		'data-wp-on-window--pageshow' => 'actions.restore',
	) + $mbre_wrapper;
}
?>
<form <?php echo get_block_wrapper_attributes( $mbre_wrapper ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapes every attribute itself. ?> role="search" method="get" action="<?php echo esc_url( $mbre_url ); ?>">
	<?php if ( ! $mbre_is_ai ) { ?>
		<p class="mbre-property-search__title" id="<?php echo esc_attr( "$mbre_id-title" ); ?>"><?php esc_html_e( 'Search by parameters', 'mb-real-estate' ); ?></p>
	<?php } else { ?>
		<div class="mbre-property-search__header">
			<?php // The name of the form is the title that is shown: a hidden part of a label is not read. ?>
			<p class="mbre-property-search__title" id="<?php echo esc_attr( "$mbre_id-title" ); ?>">
				<span data-wp-bind--hidden="context.isAi"><?php esc_html_e( 'Search by parameters', 'mb-real-estate' ); ?></span>
				<span hidden data-wp-bind--hidden="!context.isAi"><?php esc_html_e( 'Describe what matters to you', 'mb-real-estate' ); ?></span>
			</p>
			<div class="mbre-property-search__modes" role="group" aria-label="<?php esc_attr_e( 'Search mode', 'mb-real-estate' ); ?>" hidden data-wp-bind--hidden="!context.isLive">
				<button class="mbre-property-search__mode" type="button" value="" aria-disabled="false" data-wp-bind--aria-disabled="context.isBusy" aria-pressed="true" data-wp-bind--aria-pressed="!context.isAi" data-wp-on--click="actions.setMode"><?php echo esc_html_x( 'Classic', 'search mode', 'mb-real-estate' ); ?></button>
				<button class="mbre-property-search__mode" type="button" value="ai" aria-disabled="false" data-wp-bind--aria-disabled="context.isBusy" aria-pressed="false" data-wp-bind--aria-pressed="context.isAi" data-wp-on--click="actions.setMode">
					<?php // Two sparkles, the usual sign of AI. The name of the button is its text. ?>
					<svg class="mbre-property-search__mode-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M10 4c.6 5.5 3.5 8.4 9 9-5.5.6-8.4 3.5-9 9-.6-5.5-3.5-8.4-9-9 5.5-.6 8.4-3.5 9-9Z"/><path d="M19 1c.3 2.4 1.6 3.7 4 4-2.4.3-3.7 1.6-4 4-.3-2.4-1.6-3.7-4-4 2.4-.3 3.7-1.6 4-4Z"/></svg>
					<?php esc_html_e( 'AI search', 'mb-real-estate' ); ?>
				</button>
			</div>
		</div>
	<?php } ?>
	<?php foreach ( $mbre_hidden as $mbre_name => $mbre_value ) { ?>
		<input type="hidden" name="<?php echo esc_attr( (string) $mbre_name ); ?>" value="<?php echo esc_attr( $mbre_value ); ?>">
	<?php } ?>
	<?php if ( $mbre_is_ai ) { ?>
		<?php // The parts of both modes stand in one place, so the form is as tall as the taller of them in either mode. ?>
		<div class="mbre-property-search__panels">
	<?php } ?>
	<div class="mbre-property-search__fields"<?php echo $mbre_is_ai ? ' data-wp-bind--hidden="context.isAi"' : ''; ?>>
		<label class="screen-reader-text" for="<?php echo esc_attr( "$mbre_id-text" ); ?>"><?php esc_html_e( 'Search by district, street or title', 'mb-real-estate' ); ?></label>
		<input class="mbre-property-search__control" id="<?php echo esc_attr( "$mbre_id-text" ); ?>" type="search" name="<?php echo esc_attr( GridFilters::PREFIX . 'text' ); ?>" placeholder="<?php esc_attr_e( 'District, street or title', 'mb-real-estate' ); ?>">
		<?php foreach ( $mbre_selects as $mbre_field => $mbre_select ) { ?>
			<label class="screen-reader-text" for="<?php echo esc_attr( "$mbre_id-$mbre_field" ); ?>"><?php echo esc_html( $mbre_select['label'] ); ?></label>
			<select class="mbre-property-search__control" id="<?php echo esc_attr( "$mbre_id-$mbre_field" ); ?>" name="<?php echo esc_attr( GridFilters::PREFIX . $mbre_field ); ?>">
				<?php foreach ( $mbre_select['options'] as $mbre_value => $mbre_text ) { ?>
					<option value="<?php echo esc_attr( (string) $mbre_value ); ?>"><?php echo esc_html( $mbre_text ); ?></option>
				<?php } ?>
			</select>
		<?php } ?>
		<?php if ( ! $mbre_is_ai ) { ?>
			<button class="mbre-property-search__button wp-element-button" type="submit"><?php esc_html_e( 'Search', 'mb-real-estate' ); ?></button>
		<?php } else { ?>
			<?php // The browser is opening the catalog. Not disabled: a loading that the visitor stops leaves the form usable. ?>
			<button class="mbre-property-search__button wp-element-button mbre-waiting-button" type="submit" data-wp-class--is-waiting="context.isLeaving">
				<span class="mbre-waiting-button__label"><?php esc_html_e( 'Search', 'mb-real-estate' ); ?></span>
				<span class="mbre-waiting-button__busy"><span class="mbre-waiting-spinner" aria-hidden="true"></span><?php esc_html_e( 'Searching…', 'mb-real-estate' ); ?></span>
			</button>
		<?php } ?>
	</div>
	<?php if ( $mbre_is_ai ) { ?>
		<div class="mbre-property-search__ai" hidden data-wp-bind--hidden="!context.isAi">
			<?php // Busy is this line only: the status below must stay outside, or a screen reader holds its text back. ?>
			<div class="mbre-property-search__request" role="group" aria-label="<?php esc_attr_e( 'Your request', 'mb-real-estate' ); ?>" aria-busy="false" data-wp-bind--aria-busy="context.isBusy">
				<label class="screen-reader-text" for="<?php echo esc_attr( "$mbre_id-phrase" ); ?>"><?php esc_html_e( 'Your request in your own words', 'mb-real-estate' ); ?></label>
				<?php // Without a name: the phrase goes to the parser, and the address of the catalog gets the filters. ?>
				<input class="mbre-property-search__control mbre-property-search__phrase mbre_search_phrase__js" id="<?php echo esc_attr( "$mbre_id-phrase" ); ?>" type="search" maxlength="<?php echo esc_attr( (string) SearchCriteria::MAX_TEXT_LENGTH ); ?>" placeholder="<?php echo esc_attr( $mbre_examples[0] ); ?>" autocomplete="off" data-wp-bind--value="context.phrase" data-wp-bind--required="context.isAi" data-wp-bind--readonly="context.isBusy" data-wp-on--input="actions.type">
				<?php // Not disabled while waiting: a disabled button would lose the focus. ?>
				<button class="mbre-property-search__button wp-element-button mbre-waiting-button" type="submit" aria-disabled="false" data-wp-bind--aria-disabled="context.isBusy" data-wp-class--is-waiting="context.isBusy">
					<span class="mbre-waiting-button__label"><?php echo esc_html_x( 'Find', 'AI search button', 'mb-real-estate' ); ?></span>
					<span class="mbre-waiting-button__busy"><span class="mbre-waiting-spinner" aria-hidden="true"></span><?php esc_html_e( 'Searching…', 'mb-real-estate' ); ?></span>
				</button>
			</div>
			<?php // While waiting the text is only for a screen reader: the button shows it. The line keeps its room. ?>
			<p class="mbre-property-search__status" role="status"><span data-wp-class--screen-reader-text="context.isBusy" data-wp-text="context.status"></span></p>
			<button class="mbre-property-search__plain" type="button" hidden data-wp-bind--hidden="!context.isLimited" data-wp-on--click="actions.searchAsText"><?php esc_html_e( 'Search by text', 'mb-real-estate' ); ?></button>
			<?php // After a refusal the offer of the plain search stands in their place: an example would be refused too. ?>
			<div class="mbre-property-search__examples mbre_search_examples__js" role="group" aria-labelledby="<?php echo esc_attr( "$mbre_id-examples" ); ?>" data-wp-bind--hidden="context.isLimited">
				<span id="<?php echo esc_attr( "$mbre_id-examples" ); ?>"><?php esc_html_e( 'Try:', 'mb-real-estate' ); ?></span>
				<?php foreach ( $mbre_examples as $mbre_example ) { ?>
					<button class="mbre-property-search__example" type="button" aria-disabled="false" data-wp-bind--aria-disabled="context.isBusy" data-wp-on--click="actions.useExample"><?php echo esc_html( $mbre_example ); ?></button>
				<?php } ?>
			</div>
		</div>
		<?php // The end of the place of both parts. ?>
		</div>
	<?php } ?>
</form>
