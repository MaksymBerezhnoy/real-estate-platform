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

<!-- wp:mbre/agencies {"count":24,"headingLevel":2} /--></div>
<!-- /wp:group -->
