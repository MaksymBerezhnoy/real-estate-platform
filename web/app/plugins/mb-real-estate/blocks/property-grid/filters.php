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

defined( 'ABSPATH' ) || exit;

$mbre_select = static function ( string $field, string $label, bool $is_label_hidden = true ) use ( $mbre_filters, $mbre_id ): void {
	?>
	<label class="<?php echo $is_label_hidden ? 'screen-reader-text' : 'mbre-property-grid__label'; ?>" for="<?php echo esc_attr( "$mbre_id-$field" ); ?>"><?php echo esc_html( $label ); ?></label>
	<select class="mbre-property-grid__control" id="<?php echo esc_attr( "$mbre_id-$field" ); ?>" name="<?php echo esc_attr( GridFilters::PREFIX . $field ); ?>">
		<?php foreach ( $mbre_filters->options[ $field ] as $value => $text ) { ?>
			<option value="<?php echo esc_attr( (string) $value ); ?>" <?php selected( $mbre_filters->values[ $field ], (string) $value ); ?>><?php echo esc_html( $text ); ?></option>
		<?php } ?>
	</select>
	<?php
};
?>
<form class="mbre-property-grid__panel" role="search" tabindex="-1" data-wp-on--submit="actions.submit" data-wp-on--change="actions.change" data-wp-watch="callbacks.focusPanel" autocomplete="off" aria-label="<?php esc_attr_e( 'Property filters', 'mb-real-estate' ); ?>">
	<div class="mbre-property-grid__filters">
		<label class="screen-reader-text" for="<?php echo esc_attr( "$mbre_id-text" ); ?>"><?php esc_html_e( 'Search by street or title', 'mb-real-estate' ); ?></label>
		<input class="mbre-property-grid__control mbre-property-grid__text" id="<?php echo esc_attr( "$mbre_id-text" ); ?>" type="search" name="<?php echo esc_attr( GridFilters::PREFIX . 'text' ); ?>" placeholder="<?php esc_attr_e( 'Street or title', 'mb-real-estate' ); ?>" value="<?php echo esc_attr( $mbre_filters->values['text'] ); ?>" data-wp-bind--value="context.text" data-wp-on--input="actions.type">
		<?php
		$mbre_select( 'type', __( 'Property type', 'mb-real-estate' ) );
		$mbre_select( 'district', __( 'District', 'mb-real-estate' ) );
		$mbre_select( 'price_max', __( 'Price', 'mb-real-estate' ) );
		?>
		<fieldset class="mbre-property-grid__rooms">
			<legend class="screen-reader-text"><?php esc_html_e( 'Number of rooms', 'mb-real-estate' ); ?></legend>
			<?php foreach ( $mbre_filters->options['rooms'] as $mbre_value => $mbre_text ) { ?>
				<label class="mbre-property-grid__room">
					<input class="mbre-property-grid__radio" type="radio" name="<?php echo esc_attr( GridFilters::PREFIX . 'rooms' ); ?>" value="<?php echo esc_attr( (string) $mbre_value ); ?>" <?php checked( $mbre_filters->values['rooms'], (string) $mbre_value ); ?>>
					<span><?php echo esc_html( $mbre_text ); ?></span>
				</label>
			<?php } ?>
		</fieldset>
		<button class="mbre-property-grid__button" type="submit" data-wp-bind--hidden="context.isLive"><?php esc_html_e( 'Show', 'mb-real-estate' ); ?></button>
		<?php if ( $mbre_filters->is_active() ) { ?>
			<a class="mbre-property-grid__button" href="<?php echo esc_url( $mbre_filters->reset_url() ); ?>" data-wp-on--click="actions.reset"><?php esc_html_e( 'Reset', 'mb-real-estate' ); ?></a>
		<?php } ?>
	</div>
	<div class="mbre-property-grid__toolbar">
		<p class="mbre-property-grid__found"><?php echo esc_html( $mbre_found ); ?></p>
		<div class="mbre-property-grid__sort"><?php $mbre_select( 'sort', __( 'Sort order', 'mb-real-estate' ), false ); ?></div>
	</div>
</form>
