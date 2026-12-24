<?php
/**
 * Agencies block template.
 *
 * @package MB\RealEstate
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

declare( strict_types=1 );

use MB\RealEstate\Card\Initials;
use MB\RealEstate\Grid\AgencyList;
use MB\RealEstate\Grid\CatalogTerms;

defined( 'ABSPATH' ) || exit;

$mbre_agencies = AgencyList::find( (int) ( $attributes['count'] ?? 3 ) );

if ( array() === $mbre_agencies ) {
	return;
}
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'mbre-agencies' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapes every attribute itself. ?>>
	<?php // Safari does not announce a list without markers as a list. ?>
	<ul class="mbre-agencies__list" role="list">
		<?php foreach ( $mbre_agencies as $mbre_agency ) { ?>
			<?php $mbre_name = html_entity_decode( $mbre_agency->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ); ?>
			<li class="mbre-agencies__card">
				<div class="mbre-agencies__header">
					<span class="mbre-agencies__initials" aria-hidden="true"><?php echo esc_html( Initials::of( $mbre_name ) ); ?></span>
					<h3 class="mbre-agencies__name"><?php echo esc_html( $mbre_name ); ?></h3>
				</div>
				<a class="mbre-agencies__link" href="<?php echo esc_url( (string) CatalogTerms::url( $mbre_agency ) ); ?>"><?php esc_html_e( 'All properties of the agency', 'mb-real-estate' ); ?><span class="screen-reader-text"> <?php echo esc_html( $mbre_name ); ?></span></a>
			</li>
		<?php } ?>
	</ul>
</div>
