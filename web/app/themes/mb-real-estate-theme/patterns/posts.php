<?php
/**
 * Title: List of posts
 * Slug: mb-real-estate-theme/posts
 * Description: Posts of the current page with the pagination.
 * Inserter: no
 *
 * @package MB\RealEstate\Theme
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:heading {"level":1} -->
<h1 class="wp-block-heading"><?php echo wp_kses( __( 'Latest posts', 'mb-real-estate-theme' ), array() ); ?></h1>
<!-- /wp:heading -->

<!-- wp:query {"queryId":0,"query":{"perPage":10,"pages":0,"offset":0,"postType":"post","order":"desc","orderBy":"date","author":"","search":"","exclude":[],"sticky":"","inherit":true,"taxQuery":null,"parents":[],"format":[],"excludeCurrent":null}} -->
<div class="wp-block-query"><!-- wp:post-template -->
<!-- wp:post-title {"isLink":true,"fontSize":"xxx-large"} /-->

<!-- wp:post-date {"metadata":{"bindings":{"datetime":{"source":"core/post-data","args":{"field":"date"}}}}} /-->

<!-- wp:post-excerpt /-->
<!-- /wp:post-template -->

<!-- wp:query-pagination {"layout":{"type":"flex","justifyContent":"space-between"}} -->
<!-- wp:query-pagination-previous <?php echo serialize_block_attributes( array( 'label' => __( 'Newer', 'mb-real-estate-theme' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Encoded by WordPress. ?> /-->

<!-- wp:query-pagination-numbers /-->

<!-- wp:query-pagination-next <?php echo serialize_block_attributes( array( 'label' => __( 'Older', 'mb-real-estate-theme' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Encoded by WordPress. ?> /-->
<!-- /wp:query-pagination -->

<!-- wp:query-no-results -->
<!-- wp:paragraph -->
<p><?php echo wp_kses( __( 'There are no posts yet.', 'mb-real-estate-theme' ), array() ); ?></p>
<!-- /wp:paragraph -->
<!-- /wp:query-no-results --></div>
<!-- /wp:query -->
