<?php
/**
 * Random content addresses of WordPress.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Seo;

use MB\RealEstate\Contracts\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Turns off the addresses of WordPress 7.2 that redirect to a random post, here to a random property.
 *
 * The catalog has no use for them: they lead to sold properties too and give search engines one more redirect.
 */
final class RandomContent implements Service {

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'wp_enable_random_content_redirect', '__return_false' );
	}
}
