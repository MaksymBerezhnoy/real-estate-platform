<?php
/**
 * Title: Map search page
 * Slug: mb-real-estate-theme/map-page
 * Description: Text of the page of the map search: a link to the catalog and the map.
 * Inserter: no
 *
 * @package MB\RealEstate\Theme
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:buttons {"align":"wide"} -->
<div class="wp-block-buttons alignwide"><!-- wp:button {"className":"is-style-outline"} -->
<div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url( mbre_catalog_url() ); ?>"><?php echo wp_kses( __( 'Show as a list', 'mb-real-estate-theme' ), array() ); ?></a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons -->

<!-- wp:mbre/property-map {"align":"wide"} /-->
