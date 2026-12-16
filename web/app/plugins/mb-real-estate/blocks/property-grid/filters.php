<?php
/**
 * Filter panel of the property grid.
 *
 * @package MB\RealEstate
 *
 * @var MB\RealEstate\Grid\GridFilters $mbre_filters Filters.
 * @var string                         $mbre_found   Number of found properties as text.
 * @var string                         $mbre_id      Unique prefix of the control IDs.
 */

declare( strict_types=1 );

use MB\RealEstate\Grid\GridFilters;
use MB\RealEstate\Meta\MetaKey;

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
$mbre_hint_id = '' === $mbre_filters->values['floor_min'] . $mbre_filters->values['floor_max'] ? '' : "$mbre_id-floor-hint";
?>
<form class="mbre-property-grid__panel" role="search" tabindex="-1" data-wp-on--submit="actions.submit" data-wp-on--change="actions.change" data-wp-watch="callbacks.focusPanel" autocomplete="off" aria-label="<?php esc_attr_e( 'Property filters', 'mb-real-estate' ); ?>">
	<div class="mbre-property-grid__filters">
		<label class="screen-reader-text" for="<?php echo esc_attr( "$mbre_id-text" ); ?>"><?php esc_html_e( 'Search by street or title', 'mb-real-estate' ); ?></label>
		<input class="mbre-property-grid__control mbre-property-grid__text" id="<?php echo esc_attr( "$mbre_id-text" ); ?>" type="search" name="<?php echo esc_attr( GridFilters::name( 'text' ) ); ?>" placeholder="<?php esc_attr_e( 'Street or title', 'mb-real-estate' ); ?>" value="<?php echo esc_attr( $mbre_filters->values['text'] ); ?>" data-mbre-context="text" data-wp-bind--value="context.text" data-wp-on--input="actions.type">
		<?php
		$mbre_select( 'type', __( 'Property type', 'mb-real-estate' ) );
		$mbre_select( 'district', __( 'District', 'mb-real-estate' ) );
		$mbre_select( 'price_max', __( 'Price', 'mb-real-estate' ) );
		?>
		<fieldset class="mbre-property-grid__floors">
			<legend class="mbre-property-grid__label mbre-property-grid__legend"><?php esc_html_e( 'Floor', 'mb-real-estate' ); ?></legend>
			<?php
			foreach ( array(
				'floor_min' => array( 'floorMin', _x( 'from', 'floor range', 'mb-real-estate' ) ),
				'floor_max' => array( 'floorMax', _x( 'to', 'floor range', 'mb-real-estate' ) ),
			) as $mbre_field => list( $mbre_key, $mbre_label ) ) {
				?>
				<label class="mbre-property-grid__label" for="<?php echo esc_attr( "$mbre_id-$mbre_field" ); ?>"><?php echo esc_html( $mbre_label ); ?></label>
				<input class="mbre-property-grid__control mbre-property-grid__floor" id="<?php echo esc_attr( "$mbre_id-$mbre_field" ); ?>" type="number" min="1" max="<?php echo esc_attr( (string) MetaKey::Floor->range()[1] ); ?>" step="1" inputmode="numeric" name="<?php echo esc_attr( GridFilters::name( $mbre_field ) ); ?>" value="<?php echo esc_attr( $mbre_filters->values[ $mbre_field ] ); ?>" data-mbre-context="<?php echo esc_attr( $mbre_key ); ?>" data-wp-bind--value="<?php echo esc_attr( "context.$mbre_key" ); ?>" data-wp-on--input="actions.type"<?php echo '' === $mbre_hint_id ? '' : ' aria-describedby="' . esc_attr( $mbre_hint_id ) . '"'; ?>>
			<?php } ?>
		</fieldset>
		<fieldset class="mbre-property-grid__rooms">
			<legend class="screen-reader-text"><?php esc_html_e( 'Number of rooms', 'mb-real-estate' ); ?></legend>
			<?php foreach ( $mbre_filters->options['rooms'] as $mbre_value => $mbre_text ) { ?>
				<label class="mbre-property-grid__room">
					<input class="mbre-property-grid__radio" type="radio" name="<?php echo esc_attr( GridFilters::name( 'rooms' ) ); ?>" value="<?php echo esc_attr( (string) $mbre_value ); ?>" <?php checked( $mbre_filters->values['rooms'], (string) $mbre_value ); ?>>
					<span><?php echo esc_html( $mbre_text ); ?></span>
				</label>
			<?php } ?>
		</fieldset>
		<button class="mbre-property-grid__button" type="submit" data-wp-bind--hidden="context.isLive"><?php esc_html_e( 'Show', 'mb-real-estate' ); ?></button>
		<?php if ( $mbre_filters->is_active() ) { ?>
			<a class="mbre-property-grid__button" href="<?php echo esc_url( $mbre_filters->reset_url() ); ?>" data-wp-on--click="actions.reset"><?php esc_html_e( 'Reset', 'mb-real-estate' ); ?></a>
		<?php } ?>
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
		<div class="mbre-property-grid__sort"><?php $mbre_select( 'sort', __( 'Sort order', 'mb-real-estate' ), false ); ?></div>
	</div>
</form>
