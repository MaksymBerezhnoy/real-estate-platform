<?php
/**
 * Title: Mortgage calculator
 * Slug: mb-real-estate-theme/mortgage
 * Description: Mortgage calculator with a price field.
 * Inserter: no
 *
 * @package MB\RealEstate\Theme
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:group {"align":"wide","anchor":"mortgage","style":{"spacing":{"blockGap":"var:preset|spacing|50"}},"layout":{"type":"default"}} -->
<div class="wp-block-group alignwide" id="mortgage"><!-- wp:group {"style":{"spacing":{"blockGap":"var:preset|spacing|20"}},"layout":{"type":"default"}} -->
<div class="wp-block-group"><!-- wp:heading -->
<h2 class="wp-block-heading"><?php echo wp_kses( __( 'Calculate your monthly payment', 'mb-real-estate-theme' ), array() ); ?></h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"textColor":"muted"} -->
<p class="has-muted-color has-text-color"><?php echo wp_kses( __( 'Enter the price of the home, then change the down payment, the term and the rate.', 'mb-real-estate-theme' ), array() ); ?></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:mbre/mortgage-calculator {"headingLevel":3,"showTitle":false} /--></div>
<!-- /wp:group -->
