<?php
/**
 * Tests that the test run keeps away from a persistent object cache.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration;

use WP_UnitTestCase;

/**
 * Object cache isolation tests.
 */
final class ObjectCacheTest extends WP_UnitTestCase {

	/**
	 * The drop-in of the site is not loaded: every test flushes the cache, which would empty its Redis.
	 *
	 * @return void
	 */
	public function test_drop_in_is_disabled(): void {
		$this->assertFalse( apply_filters( 'enable_loading_object_cache_dropin', true ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
		$this->assertFalse( (bool) wp_using_ext_object_cache() );
	}
}
