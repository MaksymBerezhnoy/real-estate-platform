<?php
/**
 * Tags for the preview of a link.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Seo;

use MB\RealEstate\Card\PropertyCardFactory;
use MB\RealEstate\Contracts\Service;
use MB\RealEstate\PostTypes\Property;

defined( 'ABSPATH' ) || exit;

/**
 * Prints what messengers and social networks show for a link: Open Graph and the kind of the Twitter card.
 *
 * It repeats the title, the description, the address and the languages that the head already has for search engines.
 */
final class SocialTags implements Service {

	/**
	 * A photo 1536 px wide: networks ask for at least 1200 px, and the original is heavier.
	 */
	private const IMAGE_SIZE = '1536x1536';

	/**
	 * Title of the page without the name of the site.
	 *
	 * @var string
	 */
	private string $title = '';

	/**
	 * Description of the page, empty when it has none.
	 *
	 * @var string
	 */
	private string $description = '';

	/**
	 * Canonical address of the page, empty when it has none.
	 *
	 * @var string
	 */
	private string $url = '';

	/**
	 * Locales of the translations of the page.
	 *
	 * @var string[]
	 */
	private array $translations = array();

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'document_title_parts', array( $this, 'read_title' ), PHP_INT_MAX );
		add_filter( 'pll_rel_hreflang_attributes', array( $this, 'read_translations' ), PHP_INT_MAX );
		add_action( 'mbre_page_described', array( $this, 'read_description' ), 10, 2 );
		// WordPress, Polylang and SearchEngineTags print the tags that it repeats with the priority of 1.
		add_action( 'wp_head', array( $this, 'print_tags' ), 2 );
	}

	/**
	 * Keeps the title of the page. The name of the site has a tag of its own.
	 *
	 * @param array<string, string> $parts Parts of the title.
	 * @return array<string, string> The same parts.
	 */
	public function read_title( array $parts ): array {
		$title = implode( ' – ', array_filter( array_diff_key( $parts, array( 'site' => '' ) ) ) );
		// WordPress changes the text of the whole title the same way, but later.
		$this->title = capital_P_dangit( convert_chars( wptexturize( $title ) ) );

		return $parts;
	}

	/**
	 * Keeps the languages of the page, which Polylang has found for search engines.
	 *
	 * @param array<string, string> $addresses Addresses by hreflang, also the one of the page itself.
	 * @return array<string, string> The same addresses.
	 */
	public function read_translations( array $addresses ): array {
		$this->translations = array();

		foreach ( PLL()->model->get_languages_list() as $language ) {
			$hreflang = $language->get_locale( 'display' );

			// Polylang shortens "en-US" to "en" when there is no other English.
			if ( get_locale() !== $language->locale && ( isset( $addresses[ $hreflang ] ) || isset( $addresses[ explode( '-', $hreflang )[0] ] ) ) ) {
				$this->translations[] = $language->locale;
			}
		}

		return $addresses;
	}

	/**
	 * Keeps the description and the address of the page.
	 *
	 * @param string $description Description, empty when the page has none.
	 * @param string $url         Canonical address, empty when the page has none.
	 * @return void
	 */
	public function read_description( string $description, string $url ): void {
		$this->description = $description;
		$this->url         = $url;
	}

	/**
	 * Prints the tags.
	 *
	 * @return void
	 */
	public function print_tags(): void {
		if ( is_404() ) {
			return;
		}

		list( $image, $width, $height, $alt ) = self::image() ?? array( '', 0, 0, '' );

		self::print_tag( 'og:site_name', get_bloginfo( 'name' ) );
		self::print_tag( 'og:locale', self::open_graph_locale( get_locale() ) );

		foreach ( $this->translations as $locale ) {
			self::print_tag( 'og:locale:alternate', self::open_graph_locale( $locale ) );
		}

		self::print_tag( 'og:type', is_singular() && ! is_front_page() ? 'article' : 'website' );
		self::print_tag( 'og:title', $this->title );
		self::print_tag( 'og:description', $this->description );
		self::print_tag( 'og:url', $this->url );

		if ( '' !== $image ) {
			self::print_tag( 'og:image', $image );
			self::print_tag( 'og:image:width', (string) $width );
			self::print_tag( 'og:image:height', (string) $height );
			self::print_tag( 'og:image:alt', $alt );
		}

		// Twitter takes the rest from Open Graph.
		printf( '<meta name="twitter:card" content="%s" />' . "\n", '' !== $image ? 'summary_large_image' : 'summary' );
	}

	/**
	 * Prints a tag of Open Graph, unless it is empty.
	 *
	 * @param string $property Name.
	 * @param string $content  Value.
	 * @return void
	 */
	private static function print_tag( string $property, string $content ): void {
		if ( '' !== $content ) {
			printf( '<meta property="%s" content="%s" />' . "\n", esc_attr( $property ), esc_attr( $content ) );
		}
	}

	/**
	 * Returns the cover of the property, or the photo of the theme.
	 *
	 * @return array{string, int, int, string}|null Address, width, height and alternative text, empty for the photo of the theme.
	 */
	private static function image(): ?array {
		// No card for a property with a password.
		$card  = is_singular( Property::POST_TYPE ) ? ( new PropertyCardFactory() )->create( get_queried_object_id() ) : null;
		$cover = null !== $card ? wp_get_attachment_image_src( $card->image_id, self::IMAGE_SIZE ) : false;

		// Not every messenger shows WebP. The original of a JPEG photo is still JPEG, see WebpSizes.
		if ( null !== $card && false !== $cover && str_ends_with( $cover[0], '.webp' ) ) {
			$cover = wp_get_attachment_image_src( $card->image_id, 'full' );
		}

		if ( null !== $card && false !== $cover ) {
			return array( $cover[0], $cover[1], $cover[2], $card->image_alt );
		}

		/**
		 * Filters the image for the pages without a photo of their own.
		 *
		 * @param array{string, int, int}|null $image Address, width and height.
		 */
		$image = apply_filters( 'mbre_social_image', null );

		return null === $image ? null : array( $image[0], $image[1], $image[2], '' );
	}

	/**
	 * Returns a locale with a country, as Open Graph wants it. WordPress has none in the Ukrainian one.
	 *
	 * @param string $locale Locale of WordPress.
	 * @return string
	 */
	private static function open_graph_locale( string $locale ): string {
		return 'uk' === $locale ? 'uk_UA' : $locale;
	}
}
