<?php
/**
 * Filter panel of the property grid.
 *
 * @package MB\RealEstate
 *
 * @var MB\RealEstate\Grid\GridFilters                                  $mbre_filters       Filters.
 * @var string                                                          $mbre_found         Number of found properties as text.
 * @var string                                                          $mbre_id            Unique prefix of the control IDs.
 * @var string                                                          $mbre_map_url       Address of the map search page, empty without one.
 * @var int                                                             $mbre_max_floor     Highest floor.
 * @var array<string, array{key: string, label: string, error: string}> $mbre_floors        Floor fields.
 * @var array<string, mixed>                                            $mbre_floor_context Values and errors of the floor fields by context key.
 */

declare( strict_types=1 );

use MB\RealEstate\Grid\GridFilters;
use MB\RealEstate\Grid\RouteParameters;

defined( 'ABSPATH' ) || exit;

$mbre_select = static function ( string $field, string $label, bool $is_label_hidden = true ) use ( $mbre_filters, $mbre_id ): void {
	?>
	<label class="<?php echo $is_label_hidden ? 'screen-reader-text' : 'mbre-property-grid__label'; ?>" for="<?php echo esc_attr( "$mbre_id-$field" ); ?>"><?php echo esc_html( $label ); ?></label>
	<select class="mbre-property-grid__control" id="<?php echo esc_attr( "$mbre_id-$field" ); ?>" name="<?php echo esc_attr( GridFilters::name( $field ) ); ?>">
		<?php foreach ( $mbre_filters->options[ $field ] as $value => $text ) { ?>
			<option value="<?php echo esc_attr( (string) $value ); ?>" <?php selected( $mbre_filters->values[ $field ], (string) $value ); ?>><?php echo esc_html( $text ); ?></option>
		<?php } ?>
	</select>
	<?php
};

$mbre_agency  = $mbre_filters->values['agency'];
$mbre_count   = $mbre_filters->count_hidden();
$mbre_toggle  = __( 'Filters', 'mb-real-estate' );
$mbre_hint_id = '' === $mbre_filters->values['floor_min'] . $mbre_filters->values['floor_max'] ? '' : "$mbre_id-floor-hint";

if ( $mbre_count > 0 ) {
	/* translators: %d: number of the chosen filters. */
	$mbre_toggle = sprintf( __( 'Filters (%d)', 'mb-real-estate' ), $mbre_count );
}
?>
<form class="mbre-property-grid__panel" role="search" tabindex="-1" data-wp-bind--novalidate="context.isLive" data-wp-on--submit="actions.submit" data-wp-on--change="actions.change" data-wp-watch="callbacks.focusPanel" autocomplete="off" aria-label="<?php esc_attr_e( 'Property filters', 'mb-real-estate' ); ?>">
	<p class="mbre-property-grid__notice" hidden data-wp-init="callbacks.showNotice" data-wp-bind--hidden="!context.notice" data-wp-text="context.notice"></p>
	<div class="mbre-property-grid__filters">
		<label class="screen-reader-text" for="<?php echo esc_attr( "$mbre_id-text" ); ?>"><?php esc_html_e( 'Search by district, street or title', 'mb-real-estate' ); ?></label>
		<input class="mbre-property-grid__control mbre-property-grid__text" id="<?php echo esc_attr( "$mbre_id-text" ); ?>" type="search" name="<?php echo esc_attr( GridFilters::name( 'text' ) ); ?>" placeholder="<?php esc_attr_e( 'District, street or title', 'mb-real-estate' ); ?>" value="<?php echo esc_attr( $mbre_filters->values['text'] ); ?>" data-mbre-context="text" data-wp-bind--value="context.text" data-wp-on--input="actions.type">
		<?php
		// A GET form replaces the query string of its address, and with plain permalinks the page itself is there.
		// esc_textarea(), because esc_attr() leaves an entity in the value as it is, and the browser would send another value.
		foreach ( RouteParameters::all() as $mbre_name => $mbre_value ) {
			?>
			<input type="hidden" name="<?php echo esc_attr( $mbre_name ); ?>" value="<?php echo esc_textarea( $mbre_value ); ?>">
			<?php
		}
		?>
		<button class="mbre-property-grid__button mbre-property-grid__toggle" type="button" aria-expanded="false" aria-controls="<?php echo esc_attr( "$mbre_id-filters" ); ?>" data-wp-bind--aria-expanded="context.isOpen" data-wp-on--click="actions.toggleFilters">
			<?php echo esc_html( $mbre_toggle ); ?>
		</button>
		<div class="mbre-property-grid__more" id="<?php echo esc_attr( "$mbre_id-filters" ); ?>">
			<?php
			$mbre_select( 'type', __( 'Property type', 'mb-real-estate' ) );
			$mbre_select( 'district', __( 'District', 'mb-real-estate' ) );
			?>
			<div class="mbre-property-grid__range">
				<?php
				$mbre_select( 'price_min', __( 'Price from', 'mb-real-estate' ) );
				$mbre_select( 'price_max', __( 'Price to', 'mb-real-estate' ) );
				?>
			</div>
			<div class="mbre-property-grid__range">
				<?php
				$mbre_select( 'area_min', __( 'Area from', 'mb-real-estate' ) );
				$mbre_select( 'area_max', __( 'Area to', 'mb-real-estate' ) );
				?>
			</div>
			<fieldset class="mbre-property-grid__floors" data-wp-on--focusout="actions.leaveFloors">
				<legend class="mbre-property-grid__label mbre-property-grid__legend"><?php esc_html_e( 'Floor', 'mb-real-estate' ); ?></legend>
				<?php foreach ( $mbre_floors as $mbre_field => $mbre_floor ) { ?>
					<label class="mbre-property-grid__label" for="<?php echo esc_attr( "$mbre_id-$mbre_field" ); ?>"><?php echo esc_html( $mbre_floor['label'] ); ?></label>
					<input class="mbre-property-grid__control mbre-property-grid__floor" id="<?php echo esc_attr( "$mbre_id-$mbre_field" ); ?>" type="number" min="1" max="<?php echo esc_attr( (string) $mbre_max_floor ); ?>" step="1" inputmode="numeric" name="<?php echo esc_attr( GridFilters::name( $mbre_field ) ); ?>" value="<?php echo esc_attr( $mbre_floor_context[ $mbre_floor['key'] ] ); ?>" aria-describedby="<?php echo esc_attr( trim( "$mbre_hint_id $mbre_id-$mbre_field-error" ) ); ?>" data-mbre-context="<?php echo esc_attr( $mbre_floor['key'] ); ?>" data-mbre-error="<?php echo esc_attr( $mbre_floor['error'] ); ?>" data-wp-bind--value="<?php echo esc_attr( "context.{$mbre_floor['key']}" ); ?>" data-wp-bind--aria-invalid="<?php echo esc_attr( "context.invalid.{$mbre_floor['key']}" ); ?>" data-wp-on--input="actions.type">
				<?php } ?>
				<?php foreach ( $mbre_floors as $mbre_field => $mbre_floor ) { ?>
					<p class="mbre-property-grid__error" id="<?php echo esc_attr( "$mbre_id-$mbre_field-error" ); ?>" data-wp-text="<?php echo esc_attr( "context.errors.{$mbre_floor['key']}" ); ?>"></p>
				<?php } ?>
			</fieldset>
			<fieldset class="mbre-property-grid__rooms">
				<legend class="mbre-property-grid__label mbre-property-grid__legend"><?php esc_html_e( 'Number of rooms', 'mb-real-estate' ); ?></legend>
				<?php foreach ( $mbre_filters->options['rooms'] as $mbre_value => $mbre_text ) { ?>
					<label class="mbre-property-grid__room">
						<input class="mbre-property-grid__radio" type="radio" name="<?php echo esc_attr( GridFilters::name( 'rooms' ) ); ?>" value="<?php echo esc_attr( (string) $mbre_value ); ?>" <?php checked( $mbre_filters->values['rooms'], (string) $mbre_value ); ?>>
						<span><?php echo esc_html( $mbre_text ); ?></span>
					</label>
				<?php } ?>
			</fieldset>
			<button class="mbre-property-grid__button" type="submit" data-wp-bind--hidden="context.isLive"><?php esc_html_e( 'Show', 'mb-real-estate' ); ?></button>
			<?php if ( $mbre_filters->is_active() ) { ?>
				<a class="mbre-property-grid__reset" href="<?php echo esc_url( $mbre_filters->reset_url() ); ?>" data-wp-on--click="actions.reset"><?php esc_html_e( 'Reset the filters', 'mb-real-estate' ); ?></a>
			<?php } ?>
		</div>
	</div>
	<?php if ( '' !== $mbre_hint_id ) { ?>
		<p class="mbre-property-grid__hint" id="<?php echo esc_attr( $mbre_hint_id ); ?>"><?php esc_html_e( 'Houses are not shown: they have no floor.', 'mb-real-estate' ); ?></p>
	<?php } ?>
	<?php if ( '' !== $mbre_agency ) { ?>
		<div class="mbre-property-grid__agency">
			<input type="hidden" name="<?php echo esc_attr( GridFilters::name( 'agency' ) ); ?>" value="<?php echo esc_attr( $mbre_agency ); ?>">
			<?php /* translators: %s: agency name. */ ?>
			<p class="mbre-property-grid__agency-name"><?php echo esc_html( sprintf( __( 'Agency: %s', 'mb-real-estate' ), $mbre_filters->options['agency'][ $mbre_agency ] ) ); ?></p>
			<a class="mbre-property-grid__button" href="<?php echo esc_url( $mbre_filters->url_without( 'agency' ) ); ?>" data-wp-on--click="actions.reset"><?php esc_html_e( 'Remove the agency filter', 'mb-real-estate' ); ?></a>
		</div>
	<?php } ?>
	<div class="mbre-property-grid__toolbar">
		<p class="mbre-property-grid__found"><?php echo esc_html( $mbre_found ); ?></p>
		<?php if ( '' !== $mbre_map_url ) { ?>
			<a class="mbre-property-grid__map" href="<?php echo esc_url( $mbre_map_url ); ?>">
				<svg class="mbre-property-grid__map-icon" aria-hidden="true" focusable="false" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 4 3 6v14l6-2 6 2 6-2V4l-6 2-6-2z"/><path d="M9 4v14M15 6v14"/></svg>
				<?php esc_html_e( 'Show on the map', 'mb-real-estate' ); ?>
			</a>
		<?php } ?>
		<div class="mbre-property-grid__sort"><?php $mbre_select( 'sort', __( 'Sort order', 'mb-real-estate' ), false ); ?></div>
	</div>
</form>
