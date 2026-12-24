<?php
/**
 * Mortgage calculator block template.
 *
 * @package MB\RealEstate
 *
 * @var array<string, mixed> $attributes Block attributes.
 * @var WP_Block             $block      Block instance.
 */

declare( strict_types=1 );

use MB\RealEstate\Card\Figures;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\Mortgage\Mortgage;
use MB\RealEstate\PostTypes\Property;

defined( 'ABSPATH' ) || exit;

// get_post( 0 ) would return the current post of the loop.
$mbre_post_id     = (int) ( $block->context['postId'] ?? 0 );
$mbre_post        = $mbre_post_id > 0 ? get_post( $mbre_post_id ) : null;
$mbre_is_property = $mbre_post instanceof WP_Post && Property::POST_TYPE === $mbre_post->post_type;

if ( $mbre_is_property ) {
	$mbre_price = (int) get_post_meta( $mbre_post_id, MetaKey::Price->value, true );

	// The calculator would reveal the price that a password hides, so an entered password does not open it.
	if ( ! Property::is_public( $mbre_post ) || $mbre_price <= 0 || get_post_meta( $mbre_post_id, MetaKey::Sold->value, true ) ) {
		return;
	}
} else {
	$mbre_price = (int) MetaKey::Price->sanitize( $attributes['price'] ?? 0 );
}

// The sliders by their context key.
$mbre_sliders = array(
	'down'  => array(
		'label' => __( 'Down payment', 'mb-real-estate' ),
		'min'   => 10,
		'max'   => 70,
		'step'  => 5,
	),
	'years' => array(
		'label' => __( 'Loan term', 'mb-real-estate' ),
		'min'   => 1,
		'max'   => 20,
		'step'  => 1,
	),
	'rate'  => array(
		'label' => __( 'Annual interest rate', 'mb-real-estate' ),
		'min'   => 5,
		'max'   => 25,
		'step'  => 0.5,
	),
);

$mbre_mortgage      = new Mortgage( $mbre_price );
$mbre_decimal_point = $GLOBALS['wp_locale']->number_format['decimal_point'];
$mbre_year_labels   = array();

// Ukrainian has three plural forms: the script takes a ready label instead of choosing one.
foreach ( range( $mbre_sliders['years']['min'], $mbre_sliders['years']['max'] ) as $mbre_years ) {
	/* translators: %d: number of years. */
	$mbre_year_labels[ $mbre_years ] = sprintf( _n( '%d year', '%d years', $mbre_years, 'mb-real-estate' ), $mbre_years );
}

$mbre_context = array(
	'price'        => $mbre_price,
	// Text of the price field, which may be empty or unfinished while the visitor types.
	'priceText'    => (string) $mbre_price,
	'down'         => Mortgage::DEFAULT_DOWN_PERCENT,
	'years'        => Mortgage::DEFAULT_YEARS,
	'rate'         => Mortgage::DEFAULT_RATE,
	'yearLabels'   => $mbre_year_labels,
	'decimalPoint' => $mbre_decimal_point,
	// The script makes it true: until then the controls would change nothing.
	'isLive'       => false,
	/* translators: %s: monthly payment, such as $1 156. Read by screen readers. */
	'announcement' => __( 'Monthly payment: %s', 'mb-real-estate' ),
	// The same texts as getLabels() returns in the browser.
	'labels'       => array(
		'down'           => sprintf( '%d%% · %s', Mortgage::DEFAULT_DOWN_PERCENT, Figures::money( $mbre_mortgage->down_payment ) ),
		'years'          => $mbre_year_labels[ Mortgage::DEFAULT_YEARS ],
		'rate'           => str_replace( '.', $mbre_decimal_point, (string) Mortgage::DEFAULT_RATE ) . '%',
		'monthlyPayment' => Figures::money( $mbre_mortgage->monthly_payment ),
		'loan'           => Figures::money( $mbre_mortgage->loan ),
	),
);

$mbre_level   = $attributes['headingLevel'] ?? 2;
$mbre_heading = in_array( $mbre_level, array( 2, 3, 4, 5, 6 ), true ) ? "h$mbre_level" : 'h2';
$mbre_id      = wp_unique_prefixed_id( 'mbre-mortgage-calculator-' );
$mbre_wrapper = array(
	'class'           => 'mbre-mortgage-calculator',
	'aria-labelledby' => "$mbre_id-title",
);

// The title still names the section for screen readers when a heading above says the same.
$mbre_title_class = 'mbre-mortgage-calculator__title' . ( $attributes['showTitle'] ?? true ? '' : ' screen-reader-text' );

// A link to the anchor then moves the focus here too, without a script.
if ( '' !== ( $attributes['anchor'] ?? '' ) ) {
	$mbre_wrapper['tabindex'] = '-1';
}

// WordPress fills in the bound texts and values below from the context, so the page needs no script to show them.
?>
<section <?php echo get_block_wrapper_attributes( $mbre_wrapper ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapes every attribute itself. ?> data-wp-interactive="mbre/mortgage-calculator" data-wp-init="callbacks.enable" <?php echo wp_interactivity_data_wp_context( $mbre_context ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Encodes quotes, tags and ampersands itself. ?>>
	<<?php echo tag_escape( $mbre_heading ); ?> class="<?php echo esc_attr( $mbre_title_class ); ?>" id="<?php echo esc_attr( "$mbre_id-title" ); ?>"><?php esc_html_e( 'Mortgage calculator', 'mb-real-estate' ); ?></<?php echo tag_escape( $mbre_heading ); ?>>
	<?php if ( ! $mbre_is_property ) { ?>
		<div>
			<label class="mbre-mortgage-calculator__label" for="<?php echo esc_attr( "$mbre_id-price" ); ?>"><?php esc_html_e( 'Property price, $', 'mb-real-estate' ); ?></label>
			<input class="mbre-mortgage-calculator__price" id="<?php echo esc_attr( "$mbre_id-price" ); ?>" type="number" min="0" max="<?php echo esc_attr( (string) MetaKey::Price->range()[1] ); ?>" step="1" inputmode="numeric" autocomplete="off" data-wp-bind--disabled="!context.isLive" data-wp-bind--value="context.priceText" data-wp-on--input="actions.typePrice" data-wp-on--change="actions.correctPrice">
		</div>
	<?php } ?>
	<?php foreach ( $mbre_sliders as $mbre_key => $mbre_slider ) { ?>
		<div>
			<div class="mbre-mortgage-calculator__row">
				<label class="mbre-mortgage-calculator__label" for="<?php echo esc_attr( "$mbre_id-$mbre_key" ); ?>"><?php echo esc_html( $mbre_slider['label'] ); ?></label>
				<span data-wp-text="<?php echo esc_attr( "context.labels.$mbre_key" ); ?>"></span>
			</div>
			<input class="mbre-mortgage-calculator__slider" id="<?php echo esc_attr( "$mbre_id-$mbre_key" ); ?>" type="range" min="<?php echo esc_attr( (string) $mbre_slider['min'] ); ?>" max="<?php echo esc_attr( (string) $mbre_slider['max'] ); ?>" step="<?php echo esc_attr( (string) $mbre_slider['step'] ); ?>" autocomplete="off" data-wp-bind--disabled="!context.isLive" data-mbre-context="<?php echo esc_attr( $mbre_key ); ?>" data-wp-bind--value="<?php echo esc_attr( "context.$mbre_key" ); ?>" data-wp-bind--aria-valuetext="<?php echo esc_attr( "context.labels.$mbre_key" ); ?>" data-wp-on--input="actions.moveSlider">
		</div>
	<?php } ?>
	<div class="mbre-mortgage-calculator__result">
		<span><?php esc_html_e( 'Monthly payment', 'mb-real-estate' ); ?></span>
		<span class="mbre-mortgage-calculator__payment" data-wp-text="context.labels.monthlyPayment"></span>
		<span class="mbre-mortgage-calculator__note"><?php esc_html_e( 'Loan amount:', 'mb-real-estate' ); ?> <span data-wp-text="context.labels.loan"></span></span>
	</div>
	<p class="mbre-mortgage-calculator__note"><?php esc_html_e( 'This is an estimate. Check the terms with your bank.', 'mb-real-estate' ); ?></p>
</section>
