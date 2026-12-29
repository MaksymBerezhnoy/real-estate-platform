<?php
/**
 * Tests for the cache of language model answers and the record of its failures.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Ai;

use LogicException;
use MB\RealEstate\Ai\CachedModel;
use MB\RealEstate\Ai\FailureLog;
use MB\RealEstate\Ai\ModelFailure;
use Throwable;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The options table shows what is really stored.

/**
 * Answer cache and failure record tests with a fake model.
 */
final class CachedModelTest extends WP_UnitTestCase {

	private const SCHEMA = array( 'type' => 'object' );

	/**
	 * Asks a model and returns its failure, if any.
	 *
	 * @param CachedModel $model Model.
	 * @return Throwable|null
	 *
	 * @phpstan-impure
	 */
	private static function failure_of( CachedModel $model ): ?Throwable {
		try {
			$model->complete( 'Instructions.', 'Podil', self::SCHEMA );
		} catch ( Throwable $failure ) {
			return $failure;
		}

		return null;
	}

	/**
	 * The same phrase is asked once, in any case of its letters, and the answer expires in a day.
	 *
	 * @return void
	 */
	public function test_answer_is_kept(): void {
		global $wpdb;

		$fake  = new FakeModel( array( 'rooms' => 2 ) );
		$model = new CachedModel( $fake, new FailureLog( true ) );

		$this->assertTrue( $model->is_configured() );
		$this->assertSame( array( 'rooms' => 2 ), $model->complete( 'Instructions.', 'Two rooms in Podil', self::SCHEMA ) );
		$this->assertSame( array( 'rooms' => 2 ), $model->complete( 'Instructions.', 'two rooms in PODIL', self::SCHEMA ) );
		$this->assertCount( 1, $fake->calls );

		$timeouts = $wpdb->get_col( "SELECT option_value FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_timeout\\_mbre\\_ai\\_answer\\_%'" );

		$this->assertCount( 1, $timeouts );
		$this->assertLessThanOrEqual( time() + CachedModel::LIFETIME, (int) $timeouts[0] );
		// The phrase is in no name of an option.
		$this->assertSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '%podil%'" ) );
	}

	/**
	 * Another phrase, other instructions (language, names of the terms), another schema (term IDs) or model miss.
	 *
	 * @return void
	 */
	public function test_answer_depends_on_the_whole_question(): void {
		$fake  = new FakeModel( array( 'rooms' => 2 ) );
		$model = new CachedModel( $fake, new FailureLog( true ) );

		$model->complete( 'Instructions.', 'Podil', self::SCHEMA );
		$model->complete( 'Instructions.', 'Podil 2', self::SCHEMA );
		$model->complete( 'Other instructions.', 'Podil', self::SCHEMA );
		$model->complete( 'Instructions.', 'Podil', array( 'type' => 'object' ) + array( 'required' => array( 'rooms' ) ) );
		$this->assertCount( 4, $fake->calls );

		add_filter( 'mbre_ai_model', static fn (): string => 'another-model' );
		$model->complete( 'Instructions.', 'Podil', self::SCHEMA );
		$this->assertCount( 5, $fake->calls );

		remove_all_filters( 'mbre_ai_model' );
		$model->complete( 'Instructions.', 'Podil', self::SCHEMA );
		$this->assertCount( 5, $fake->calls );
	}

	/**
	 * A failure is thrown on, not kept, and counted; the next answer forgets it.
	 *
	 * @return void
	 */
	public function test_failure_is_recorded_and_not_kept(): void {
		$failures = new FailureLog( true );
		$fake     = new FakeModel( new ModelFailure( 'The provider answered with the status 401 (authentication_error).' ) );
		$model    = new CachedModel( $fake, $failures );

		$this->assertNull( $failures->last() );
		$this->assertInstanceOf( ModelFailure::class, self::failure_of( $model ) );
		$this->assertInstanceOf( ModelFailure::class, self::failure_of( $model ) );
		$this->assertCount( 2, $fake->calls );

		$last = $failures->last();

		$this->assertNotNull( $last );
		$this->assertSame( 2, $last['count'] );
		$this->assertSame( 'The provider answered with the status 401 (authentication_error).', $last['message'] );
		$this->assertEqualsWithDelta( time(), $last['time'], 5 );

		( new CachedModel( new FakeModel( array( 'rooms' => 2 ) ), $failures ) )->complete( 'Instructions.', 'Podil', self::SCHEMA );
		$this->assertNull( $failures->last() );
		$this->assertFalse( get_option( FailureLog::OPTION ) );
	}

	/**
	 * The message of an exception that is not a ModelFailure could quote anything: only its class is recorded.
	 *
	 * @return void
	 */
	public function test_unexpected_failure(): void {
		$failures = new FailureLog( true );
		$model    = new CachedModel( new FakeModel( new LogicException( 'Podil and a key' ) ), $failures );

		$this->assertInstanceOf( LogicException::class, self::failure_of( $model ) );
		$this->assertSame( 'Unexpected LogicException.', $failures->last()['message'] ?? '' );
	}

	/**
	 * Site Health has the test: good without a failure, otherwise the escaped message, the count and the time.
	 *
	 * @return void
	 */
	public function test_site_health(): void {
		$failures = new FailureLog( true );
		$tests    = apply_filters( 'site_status_tests', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- A hook of WordPress.

		$this->assertInstanceOf( FailureLog::class, $tests['direct'][ FailureLog::TEST ]['test'][0] ?? null );
		$this->assertSame( 'good', $failures->check()['status'] );

		$failures->record( 'First.' );
		$failures->record( '<script>alert(1)</script> & "more"' . str_repeat( 'x', 500 ) );
		$result = $failures->check();

		$this->assertSame( 'recommended', $result['status'] );
		$this->assertSame( FailureLog::TEST, $result['test'] );
		$this->assertStringContainsString( '&lt;script&gt;alert(1)&lt;/script&gt; &amp; &quot;more&quot;', $result['description'] );
		$this->assertStringNotContainsString( '<script', $result['description'] );
		$this->assertStringContainsString( ': 2.', $result['description'] );
		$this->assertStringContainsString( wp_date( 'Y-m-d', time() ), $result['description'] );
		$this->assertSame( 200, mb_strlen( $failures->last()['message'] ?? '' ) );
	}

	/**
	 * Messages of the Claude client and how serious Site Health takes them.
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public static function data_kinds(): array {
		return array(
			'wrong key'     => array( 'The language model answered with status 401 (authentication_error).', 'critical', 'API key' ),
			'no permission' => array( 'The language model answered with status 403 (permission_error).', 'critical', 'API key' ),
			'unknown model' => array( 'The language model answered with status 404 (not_found_error).', 'critical', 'API key' ),
			'bad request'   => array( 'The language model answered with status 400 (invalid_request_error).', 'critical', 'API key' ),
			'rate limit'    => array( 'The language model answered with status 429 (rate_limit_error).', 'recommended', 'passes by itself' ),
			'overloaded'    => array( 'The language model answered with status 529 (overloaded_error).', 'recommended', 'passes by itself' ),
			'server error'  => array( 'The language model answered with status 500 (api_error).', 'recommended', 'passes by itself' ),
			'timeout'       => array( 'The language model did not answer in time.', 'recommended', 'passes by itself' ),
		);
	}

	/**
	 * A refusal of the provider is critical and asks for the key; a passing failure is not. Without a key neither shows.
	 *
	 * @dataProvider data_kinds
	 *
	 * @param string $message Message of the failure.
	 * @param string $status  Expected status.
	 * @param string $advice  Part of the expected advice.
	 * @return void
	 */
	public function test_kinds_of_failure( string $message, string $status, string $advice ): void {
		( new FailureLog( true ) )->record( $message );
		$result = ( new FailureLog( true ) )->check();

		$this->assertSame( $status, $result['status'] );
		$this->assertStringContainsString( $advice, $result['description'] );

		$without_key = ( new FailureLog( false ) )->check();

		$this->assertSame( 'good', $without_key['status'] );
		$this->assertStringContainsString( 'no API key', $without_key['label'] );
		$this->assertStringNotContainsString( 'status', $without_key['description'] );
	}
}
