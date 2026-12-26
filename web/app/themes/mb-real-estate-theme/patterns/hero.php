<?php
/**
 * Title: Home page hero
 * Slug: mb-real-estate-theme/hero
 * Description: Photo of Kyiv with the page title and the property search.
 * Inserter: no
 *
 * @package MB\RealEstate\Theme
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

// Points of the photo in its own pixels, 1920 x 1280.
$mbre_places = array(
	array(
		'x'    => 790,
		'y'    => 858,
		'text' => __( 'River Station', 'mb-real-estate-theme' ),
	),
	array(
		'x'    => 440,
		'y'    => 1012,
		'text' => __( 'Poshtova Square', 'mb-real-estate-theme' ),
	),
	array(
		'x'    => 1590,
		'y'    => 652,
		'text' => __( 'Havanskyi Bridge', 'mb-real-estate-theme' ),
	),
);

$mbre_points = array(
	'podilskyi'  => array( 716, 700 ),
	'obolonskyi' => array( 1410, 470 ),
);

$mbre_districts = mbre_term_links(
	'mbre_location',
	array(
		'podilskyi'  => __( 'Podilskyi', 'mb-real-estate-theme' ),
		'obolonskyi' => __( 'Obolonskyi', 'mb-real-estate-theme' ),
	)
);

foreach ( $mbre_districts as $mbre_slug => list( $mbre_name, $mbre_link ) ) {
	$mbre_places[] = array(
		'x'    => $mbre_points[ $mbre_slug ][0],
		'y'    => $mbre_points[ $mbre_slug ][1],
		'text' => $mbre_name,
		'note' => __( 'View properties', 'mb-real-estate-theme' ),
		'url'  => $mbre_link,
	);
}

$mbre_story = array(
	'photo'  => get_theme_file_uri( 'assets/images/hero-kyiv-podil.webp' ),
	// Both files are made from the photo, see assets/images/README.md.
	'map'    => get_theme_file_uri( 'assets/images/hero-kyiv-podil-map.webp' ),
	'lines'  => get_theme_file_uri( 'assets/images/hero-kyiv-podil-lines.bin' ),
	'places' => $mbre_places,
);

$mbre_steps = array(
	array(
		__( 'Start with a district', 'mb-real-estate-theme' ),
		__( 'Podil, the river bank or a quiet street further away: choose the part of Kyiv that suits you.', 'mb-real-estate-theme' ),
	),
	array(
		__( 'See what is around', 'mb-real-estate-theme' ),
		__( 'On Podil the metro, the embankment and the old streets are a short walk from each other.', 'mb-real-estate-theme' ),
	),
	array(
		__( 'Open the homes for sale', 'mb-real-estate-theme' ),
		__( 'Choose a district on the photo to see its properties in the catalog.', 'mb-real-estate-theme' ),
	),
);
?>
<!-- wp:mbre/photo-story <?php echo serialize_block_attributes( $mbre_story ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Encoded by WordPress. ?> -->
<!-- wp:group {"className":"mbre-photo-story__first","style":{"spacing":{"padding":{"top":"var:preset|spacing|110","right":"var:preset|spacing|60","bottom":"var:preset|spacing|110","left":"var:preset|spacing|60"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group mbre-photo-story__first" style="padding-top:var(--wp--preset--spacing--110);padding-right:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--110);padding-left:var(--wp--preset--spacing--60)"><!-- wp:group {"align":"wide","layout":{"type":"constrained","contentSize":"940px","justifyContent":"left"}} -->
<div class="wp-block-group alignwide"><!-- wp:heading {"level":1,"textColor":"base","fontSize":"display"} -->
<h1 class="wp-block-heading has-base-color has-text-color has-display-font-size"><?php echo wp_kses( __( 'Find your home in Kyiv', 'mb-real-estate-theme' ), array() ); ?></h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"textColor":"base","fontSize":"large"} -->
<p class="has-base-color has-text-color has-large-font-size"><?php echo wp_kses( __( 'Apartments and houses from the city agencies in one catalog.', 'mb-real-estate-theme' ), array() ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:mbre/property-search /--></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
<?php foreach ( $mbre_steps as list( $mbre_title, $mbre_text ) ) { ?>

<!-- wp:group {"className":"mbre-photo-story__step photo_story_step__js","style":{"spacing":{"padding":{"right":"var:preset|spacing|60","left":"var:preset|spacing|60"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group mbre-photo-story__step photo_story_step__js" style="padding-right:var(--wp--preset--spacing--60);padding-left:var(--wp--preset--spacing--60)"><!-- wp:group {"align":"wide","layout":{"type":"default"}} -->
<div class="wp-block-group alignwide"><!-- wp:group {"className":"mbre-photo-story__panel","style":{"border":{"radius":"var:preset|border-radius|x-large"},"shadow":"var:preset|shadow|large","spacing":{"blockGap":"var:preset|spacing|30","padding":{"top":"var:preset|spacing|60","right":"var:preset|spacing|60","bottom":"var:preset|spacing|60","left":"var:preset|spacing|60"}}},"backgroundColor":"base","layout":{"type":"default"}} -->
<div class="wp-block-group mbre-photo-story__panel has-base-background-color has-background" style="border-radius:var(--wp--preset--border-radius--x-large);padding-top:var(--wp--preset--spacing--60);padding-right:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--60);padding-left:var(--wp--preset--spacing--60);box-shadow:var(--wp--preset--shadow--large)"><!-- wp:paragraph {"style":{"typography":{"fontWeight":"800","lineHeight":"1.15"}},"fontSize":"huge","fontFamily":"heading"} -->
<p class="has-heading-font-family has-huge-font-size" style="font-weight:800;line-height:1.15"><?php echo wp_kses( $mbre_title, array() ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"textColor":"muted","fontSize":"large"} -->
<p class="has-muted-color has-text-color has-large-font-size"><?php echo wp_kses( $mbre_text, array() ); ?></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
<?php } ?>
<!-- /wp:mbre/photo-story -->
