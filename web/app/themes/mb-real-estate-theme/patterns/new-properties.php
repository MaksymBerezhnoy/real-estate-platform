<?php
/**
 * Title: New properties
 * Slug: mb-real-estate-theme/new-properties
 * Description: The newest properties with a link to the catalog.
 * Inserter: no
 *
 * @package MB\RealEstate\Theme
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:group {"align":"wide","style":{"spacing":{"blockGap":"var:preset|spacing|50"}},"layout":{"type":"default"}} -->
<div class="wp-block-group alignwide"><!-- wp:group {"style":{"spacing":{"blockGap":"var:preset|spacing|60"}},"layout":{"type":"flex","flexWrap":"wrap","justifyContent":"space-between"}} -->
<div class="wp-block-group"><!-- wp:heading -->
<h2 class="wp-block-heading"><?php echo wp_kses( __( 'New properties', 'mb-real-estate-theme' ), array() ); ?></h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"mbre-more-link","style":{"typography":{"fontWeight":"600"}}} -->
<p class="mbre-more-link" style="font-weight:600"><a href="<?php echo esc_url( mbre_catalog_url() ); ?>"><?php echo wp_kses( __( 'All properties', 'mb-real-estate-theme' ), array() ); ?></a></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:mbre/property-grid {"count":4,"className":"is-style-row"} -->
<!-- wp:mbre/property-card /-->
<!-- /wp:mbre/property-grid --></div>
<!-- /wp:group -->
