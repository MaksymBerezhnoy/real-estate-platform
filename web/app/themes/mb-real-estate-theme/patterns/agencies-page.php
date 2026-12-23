<?php
/**
 * Title: Agencies page
 * Slug: mb-real-estate-theme/agencies-page
 * Description: Text of the page of agencies: every agency of the demo catalog.
 * Inserter: no
 *
 * @package MB\RealEstate\Theme
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:group {"align":"wide","layout":{"type":"default"}} -->
<div class="wp-block-group alignwide"><!-- wp:paragraph {"fontSize":"large"} -->
<p class="has-large-font-size"><?php echo wp_kses( __( 'Agencies that sell apartments and houses in this catalog. The ones with the most properties come first.', 'mb-real-estate-theme' ), array() ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"textColor":"muted"} -->
<p class="has-muted-color has-text-color"><?php echo wp_kses( __( 'This is a demo catalog: the agencies are invented, like the properties.', 'mb-real-estate-theme' ), array() ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2 class="wp-block-heading"><?php echo wp_kses( __( 'Agencies in the catalog', 'mb-real-estate-theme' ), array() ); ?></h2>
<!-- /wp:heading -->

<!-- wp:mbre/agencies {"count":24} /--></div>
<!-- /wp:group -->
