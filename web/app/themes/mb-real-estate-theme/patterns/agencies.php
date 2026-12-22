<?php
/**
 * Title: Agencies
 * Slug: mb-real-estate-theme/agencies
 * Description: Agencies with links to their properties.
 * Inserter: no
 *
 * @package MB\RealEstate\Theme
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:group {"align":"wide","anchor":"agencies","style":{"spacing":{"blockGap":"var:preset|spacing|50"}},"layout":{"type":"default"}} -->
<div class="wp-block-group alignwide" id="agencies"><!-- wp:group {"style":{"spacing":{"blockGap":"var:preset|spacing|20"}},"layout":{"type":"default"}} -->
<div class="wp-block-group"><!-- wp:heading -->
<h2 class="wp-block-heading"><?php echo wp_kses( __( 'Agencies in the catalog', 'mb-real-estate-theme' ), array() ); ?></h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"textColor":"muted"} -->
<p class="has-muted-color has-text-color"><?php echo wp_kses( __( 'Choose an agency to see its properties in the catalog.', 'mb-real-estate-theme' ), array() ); ?></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:mbre/agencies /--></div>
<!-- /wp:group -->
