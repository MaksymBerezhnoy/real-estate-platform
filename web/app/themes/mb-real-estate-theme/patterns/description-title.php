<?php
/**
 * Title: Property description title
 * Slug: mb-real-estate-theme/description-title
 * Description: Heading above the description of a property.
 * Inserter: no
 *
 * @package MB\RealEstate\Theme
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:heading {"fontSize":"xxx-large"} -->
<h2 class="wp-block-heading has-xxx-large-font-size"><?php echo wp_kses( __( 'About the property', 'mb-real-estate-theme' ), array() ); ?></h2>
<!-- /wp:heading -->
