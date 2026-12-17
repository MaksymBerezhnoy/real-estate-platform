<?php
/**
 * Heading of the similar properties. Used by render.php.
 *
 * @package MB\RealEstate
 *
 * @var int    $mbre_level   Heading level of the cards, from 3 to 6.
 * @var string $mbre_all_url Link to the catalog with the district.
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

$mbre_heading = 'h' . ( $mbre_level - 1 );
?>
<div class="mbre-property-grid__header">
	<<?php echo tag_escape( $mbre_heading ); ?> class="mbre-property-grid__title"><?php esc_html_e( 'Similar properties', 'mb-real-estate' ); ?></<?php echo tag_escape( $mbre_heading ); ?>>
	<a class="mbre-property-grid__all" href="<?php echo esc_url( $mbre_all_url ); ?>"><?php esc_html_e( 'All properties in the district', 'mb-real-estate' ); ?></a>
</div>
