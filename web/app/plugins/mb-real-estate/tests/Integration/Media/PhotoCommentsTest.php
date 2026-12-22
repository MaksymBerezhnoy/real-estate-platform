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
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

/**
 * Photo comments tests.
 */
final class PhotoCommentsTest extends WP_UnitTestCase {

	/**
	 * Lets a test send several comments in a row: WordPress asks for 15 seconds between them.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		add_filter( 'comment_flood_filter', '__return_false', 20 );
	}

	/**
	 * Nobody can comment on a photo of a property: the property takes no comments either.
	 *
	 * @dataProvider data_roles
	 *
	 * @param string $role Role of the user, empty for a visitor.
	 * @return void
	 */
	public function test_property_photo_takes_no_comments( string $role ): void {
		$photo = $this->create_photo( Property::POST_TYPE );
		wp_set_current_user( '' === $role ? 0 : self::factory()->user->create( array( 'role' => $role ) ) );

		// The photo itself is open: that is how WordPress creates every attachment.
		$this->assertSame( 'open', get_post( $photo )->comment_status );

		$result = $this->comment( $photo );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'comment_closed', $result->get_error_code() );
		$this->assertSame( 0, get_comments( array( 'count' => true ) ) );
	}

	/**
	 * Data provider for the roles.
	 *
	 * @return array<string, array{string}>
	 */
	public static function data_roles(): array {
		return array(
			'visitor'    => array( '' ),
			'subscriber' => array( 'subscriber' ),
			'editor'     => array( 'editor' ),
		);
	}

	/**
	 * The REST API refuses the comment too, and accepts one on a photo of a page.
	 *
	 * @return void
	 */
	public function test_rest_api_refuses_the_comment(): void {
		$this->assertSame( 401, $this->comment_by_rest( $this->create_photo( Property::POST_TYPE ) )->get_status() );

		// A visitor may comment through the REST API only when a site allows it.
		add_filter( 'rest_allow_anonymous_comments', '__return_true' );

		foreach ( array( 0, self::factory()->user->create( array( 'role' => 'subscriber' ) ) ) as $user_id ) {
			wp_set_current_user( $user_id );

			$refused = $this->comment_by_rest( $this->create_photo( Property::POST_TYPE ) );
			$this->assertSame( 403, $refused->get_status() );
			$this->assertSame( 'rest_comment_closed', $refused->as_error()->get_error_code() );

			$this->assertSame( 201, $this->comment_by_rest( $this->create_photo( 'page' ) )->get_status() );
		}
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
		foreach ( array( 'post', 'page' ) as $post_type ) {
			$photo = $this->create_photo( $post_type, array( 'ping_status' => 'open' ) );

			$this->assertInstanceOf( WP_Comment::class, $this->comment( $photo ), $post_type );
			$this->assertTrue( pings_open( $photo ) );

			$closed = $this->create_photo( $post_type, array( 'comment_status' => 'closed' ) );
			$this->assertFalse( comments_open( $closed ) );
		}

		$this->assertTrue( comments_open( self::factory()->post->create() ) );
		$this->assertTrue( comments_open( self::factory()->attachment->create() ) );
		$this->assertFalse( comments_open( 0 ) );
	}

	/**
	 * The main photo of a property that is attached to a post is a photo of that post.
	 *
	 * @return void
	 */
	public function test_main_photo_of_another_post_keeps_its_setting(): void {
		$photo = $this->create_photo( 'post' );
		// set_post_thumbnail() needs an image file, which this attachment does not have.
		update_post_meta( self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) ), '_thumbnail_id', $photo );

		$this->assertTrue( comments_open( $photo ) );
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
	 * Sends a comment through the REST API.
	 *
	 * @param int $post_id Commented post.
	 * @return WP_REST_Response
	 */
	private function comment_by_rest( int $post_id ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/wp/v2/comments' );
		$request->set_body_params(
			array(
				'post'         => $post_id,
				'content'      => "Buy now $post_id",
				'author_name'  => 'Visitor',
				'author_email' => 'visitor@example.com',
			)
		);

		return rest_do_request( $request );
	}

	/**
	 * Sends the comment form as the current user.
	 *
	 * @param int $post_id Commented post.
	 * @return WP_Comment|WP_Error
	 */
	private function comment( int $post_id ): WP_Comment|WP_Error {
		return wp_handle_comment_submission(
			array(
				'comment_post_ID' => $post_id,
				'comment'         => "Buy now $post_id",
				'author'          => 'Visitor',
				'email'           => 'visitor@example.com',
			)
		);
	}
}
