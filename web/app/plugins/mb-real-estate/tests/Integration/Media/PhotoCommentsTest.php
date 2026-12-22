<?php
/**
 * Tests for the comments on property photos.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Media;

use MB\RealEstate\PostTypes\Property;
use WP_Comment;
use WP_Error;
use WP_UnitTestCase;

/**
 * Photo comments tests.
 */
final class PhotoCommentsTest extends WP_UnitTestCase {

	/**
	 * A visitor cannot comment on a photo of a property: the property takes no comments either.
	 *
	 * @return void
	 */
	public function test_property_photo_takes_no_comments(): void {
		$photo = $this->create_photo( Property::POST_TYPE );

		// The photo itself is open: that is how WordPress creates every attachment.
		$this->assertSame( 'open', get_post( $photo )->comment_status );

		$result = $this->comment( $photo );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'comment_closed', $result->get_error_code() );
		$this->assertSame( 0, get_comments( array( 'count' => true ) ) );
	}

	/**
	 * A property photo takes no pingbacks, even when the site accepts them.
	 *
	 * @return void
	 */
	public function test_property_photo_takes_no_pings(): void {
		$photo = $this->create_photo( Property::POST_TYPE, array( 'ping_status' => 'open' ) );

		$this->assertFalse( pings_open( $photo ) );
	}

	/**
	 * Photos of other posts and posts themselves keep their own setting.
	 *
	 * @return void
	 */
	public function test_other_posts_keep_their_setting(): void {
		$photo = $this->create_photo( 'post', array( 'ping_status' => 'open' ) );

		$this->assertInstanceOf( WP_Comment::class, $this->comment( $photo ) );
		$this->assertTrue( pings_open( $photo ) );
		$this->assertTrue( comments_open( get_post( $photo )->post_parent ) );
		$this->assertTrue( comments_open( self::factory()->attachment->create() ) );
		$this->assertFalse( comments_open( 0 ) );
	}

	/**
	 * Creates a published post with an attachment.
	 *
	 * @param string               $post_type Type of the post.
	 * @param array<string, mixed> $fields    Fields of the attachment.
	 * @return int Attachment ID.
	 */
	private function create_photo( string $post_type, array $fields = array() ): int {
		$post_id = self::factory()->post->create( array( 'post_type' => $post_type ) );

		return self::factory()->attachment->create( array( 'post_parent' => $post_id ) + $fields );
	}

	/**
	 * Sends the comment form as an anonymous visitor.
	 *
	 * @param int $post_id Commented post.
	 * @return WP_Comment|WP_Error
	 */
	private function comment( int $post_id ): WP_Comment|WP_Error {
		return wp_handle_comment_submission(
			array(
				'comment_post_ID' => $post_id,
				'comment'         => 'Buy now',
				'author'          => 'Visitor',
				'email'           => 'visitor@example.com',
			)
		);
	}
}
