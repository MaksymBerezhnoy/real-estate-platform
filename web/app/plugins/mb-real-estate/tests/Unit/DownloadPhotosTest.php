<?php
/**
 * Tests for the script that downloads the photo set.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Runs a copy of bin/download-photos.sh in a temporary project. A stand-in for curl keeps it off the network.
 *
 * phpcs:disable WordPress.WP.AlternativeFunctions -- The unit tests run without WordPress.
 */
final class DownloadPhotosTest extends TestCase {

	/**
	 * Saves "photo" as every download and writes down its arguments and its input.
	 */
	private const CURL = <<<'SH'
		#!/bin/sh
		cat >> "$0.input"
		echo "$@" >> "$0.log"
		while [ $# -gt 1 ]; do
			if [ "$1" = -o ]; then printf photo > "$2"; fi
			shift
		done
		SH;

	private const URL = 'https://example.org/photo.jpeg?w=1920';

	/**
	 * Temporary project.
	 *
	 * @var string
	 */
	private string $directory;

	/**
	 * Creates the project with the script and the stand-in for curl.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->directory = sys_get_temp_dir() . '/' . uniqid( 'mbre-download-' );

		foreach ( array( '', '/project', '/project/bin', '/project/data', '/tools' ) as $path ) {
			mkdir( $this->directory . $path );
		}

		// Repository root: Unit -> tests -> mb-real-estate -> plugins -> app -> web -> root.
		copy( dirname( __DIR__, 6 ) . '/bin/download-photos.sh', $this->directory . '/project/bin/download-photos.sh' );
		file_put_contents( $this->directory . '/tools/curl', self::CURL );
		chmod( $this->directory . '/tools/curl', 0755 );
	}

	/**
	 * Deletes the project.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ( array_reverse( $this->entries() ) as $path ) {
			is_dir( $this->directory . $path ) ? rmdir( $this->directory . $path ) : unlink( $this->directory . $path );
		}

		rmdir( $this->directory );
	}

	/**
	 * Every photo is downloaded once, and curl takes nothing of the list for an option, a pattern or its input.
	 *
	 * @return void
	 */
	public function test_download(): void {
		$list = array( self::photo( 'one.jpg' ), self::photo( 'two.jpg', 'https://example.org/{../../../evil}' ) );

		list( $status, $output ) = $this->download( $list );

		$this->assertSame( 0, $status, $output );
		$this->assertStringContainsString( 'Downloaded: 2, already present: 0, failed: 0', $output );
		$this->assertSame( array( 'one.jpg', 'two.jpg' ), $this->photos() );
		$this->assertSame( '', file_get_contents( $this->directory . '/tools/curl.input' ) );

		$calls = $this->curl_calls();
		$this->assertCount( 2, $calls );

		foreach ( $calls as $index => $call ) {
			$this->assertStringContainsString( '--globoff --proto =https --proto-redir =https ', $call );
			$this->assertStringEndsWith( ' --url ' . $list[ $index ]['download_url'], $call );
		}

		$this->assertStringContainsString( 'Downloaded: 0, already present: 2, failed: 0', $this->download( $list )[1] );
	}

	/**
	 * A wrong item is refused before curl runs, and the next photo is still downloaded.
	 *
	 * @dataProvider data_wrong_items
	 *
	 * @param string $file    File name.
	 * @param string $url     Address.
	 * @param string $message Part of the error.
	 * @param string $sum     Checksum, empty for the right one.
	 * @return void
	 */
	public function test_wrong_item( string $file, string $url, string $message, string $sum = '' ): void {
		$wrong = array_replace( self::photo( $file, $url ), '' === $sum ? array() : array( 'sha256' => $sum ) );

		list( $status, $output ) = $this->download( array( $wrong, self::photo( 'good.jpg' ) ) );

		$this->assertSame( 1, $status, $output );
		$this->assertStringContainsString( $message, $output );
		$this->assertStringContainsString( 'Downloaded: 1, already present: 0, failed: 1', $output );
		$this->assertStringNotContainsString( "\033", $output, 'The terminal must not get control characters of the list.' );
		$this->assertCount( 1, $this->curl_calls() );
		$this->assertSame( array( 'good.jpg' ), $this->photos() );
	}

	/**
	 * Data provider for wrong items.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3?: string}>
	 */
	public static function data_wrong_items(): array {
		return array(
			'file outside'        => array( '../x.jpg', self::URL, 'wrong file name' ),
			'directory inside'    => array( 'photos/x.jpg', self::URL, 'wrong file name' ),
			'empty name'          => array( '', self::URL, 'wrong file name' ),
			'current directory'   => array( '.', self::URL, 'wrong file name' ),
			'parent directory'    => array( '..', self::URL, 'wrong file name' ),
			'curl option'         => array( 'x.jpg', '-K-', 'wrong address' ),
			'local file'          => array( 'x.jpg', 'file:///etc/hosts', 'wrong address' ),
			'unencrypted address' => array( 'x.jpg', 'http://example.org/x.jpg', 'wrong address' ),
			'no address'          => array( 'x.jpg', '', 'wrong address' ),
			'control characters'  => array( "\033[2Jx.jpg", self::URL, 'wrong file name' ),
			'in the address'      => array( 'x.jpg', "https://\033[2J", 'wrong address' ),
			'output pattern'      => array( '#1', self::URL, 'wrong file name' ),
			'unfinished download' => array( 'good.jpg.part', self::URL, 'wrong file name' ),
			'program'             => array( 'x.php', self::URL, 'wrong file name' ),
			'program type'        => array( 'x.php.jpg', self::URL, 'wrong file name' ),
			'short checksum'      => array( 'x.jpg', self::URL, 'wrong checksum', 'abc' ),
			'moved fields'        => array( '', 'x.jpg', 'wrong', 'https://example.org/x' ),
		);
	}

	/**
	 * Two photos cannot have one file, also when only the case of the names differs, as on macOS.
	 *
	 * @return void
	 */
	public function test_repeated_file_name(): void {
		$list = array( self::photo( 'one.jpg' ), self::photo( 'one.jpg' ), self::photo( 'ONE.jpg' ), self::photo( 'one-1.jpg' ), self::photo( 'e.jpg' ) );

		list( $status, $output ) = $this->download( $list );

		$this->assertSame( 1, $status, $output );
		$this->assertStringContainsString( 'FAIL      one.jpg (repeated file name', $output );
		$this->assertStringContainsString( 'FAIL      ONE.jpg (repeated file name', $output );
		$this->assertStringContainsString( 'Downloaded: 3, already present: 0, failed: 2', $output );
		$this->assertCount( 3, $this->curl_calls() );
	}

	/**
	 * A file that cannot be read has no checksum, and an empty one in the list must not match it.
	 *
	 * @return void
	 */
	public function test_unreadable_photo_without_a_checksum(): void {
		$path = $this->directory . '/project/data/photos/one.jpg';
		mkdir( dirname( $path ) );
		touch( $path );
		chmod( $path, 0 );

		list( $status, $output ) = $this->download( array( array( 'sha256' => '' ) + self::photo( 'one.jpg' ) ) );

		$this->assertSame( 1, $status, $output );
		$this->assertStringContainsString( 'FAIL      one.jpg (wrong checksum', $output );
	}

	/**
	 * A list that cannot be read to the end, or is empty, stops the script before the first download.
	 *
	 * @dataProvider data_wrong_lists
	 *
	 * @param string $manifest Content of the list.
	 * @return void
	 */
	public function test_wrong_list( string $manifest ): void {
		list( $status, $output ) = $this->download( $manifest );

		$this->assertSame( 1, $status, $output );
		$this->assertStringContainsString( 'data/photos.json is wrong or empty', $output );
		$this->assertSame( array(), $this->curl_calls() );
	}

	/**
	 * Data provider for wrong lists.
	 *
	 * @return array<string, array{string}>
	 */
	public static function data_wrong_lists(): array {
		$good = json_encode( self::photo( 'good.jpg' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- The unit tests run without WordPress.

		return array(
			'broken JSON'         => array( '{' ),
			'no photos'           => array( '{"files":[]}' ),
			'empty list'          => array( '{"photos":[]}' ),
			'wrong item between'  => array( "{\"photos\":[$good,5,$good]}" ),
			'list as a file name' => array( '{"photos":[{"file":["x.jpg"]}]}' ),
		);
	}

	/**
	 * A directory with the name of a photo is an error: the file would land inside it.
	 *
	 * @return void
	 */
	public function test_directory_instead_of_a_photo(): void {
		mkdir( $this->directory . '/project/data/photos' );
		mkdir( $this->directory . '/project/data/photos/one.jpg' );

		list( $status, $output ) = $this->download( array( self::photo( 'one.jpg' ) ) );

		$this->assertSame( 1, $status, $output );
		$this->assertStringContainsString( 'FAIL      one.jpg (a directory has this name)', $output );
		$this->assertSame( array( 'one.jpg' ), $this->photos() );
	}

	/**
	 * A file with another checksum is not kept.
	 *
	 * @return void
	 */
	public function test_wrong_checksum(): void {
		list( $status, $output ) = $this->download( array( array( 'sha256' => str_repeat( '0', 64 ) ) + self::photo( 'one.jpg' ) ) );

		$this->assertSame( 1, $status, $output );
		$this->assertStringContainsString( 'checksum mismatch', $output );
		$this->assertSame( array(), $this->photos() );
	}

	/**
	 * Returns an item of the list.
	 *
	 * @param string $file File name.
	 * @param string $url  Address.
	 * @return array{file: string, download_url: string, sha256: string}
	 */
	private static function photo( string $file, string $url = self::URL ): array {
		return array(
			'file'         => $file,
			'download_url' => $url,
			'sha256'       => hash( 'sha256', 'photo' ),
		);
	}

	/**
	 * Runs the script. Nothing may appear outside the photo directory.
	 *
	 * @param array<int, array<string, string>>|string $photos Items, or the content of the whole list.
	 * @return array{int, string} Exit code and output.
	 */
	private function download( array|string $photos ): array {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- The unit tests run without WordPress.
		file_put_contents( $this->directory . '/project/data/photos.json', is_string( $photos ) ? $photos : json_encode( array( 'photos' => $photos ) ) );
		$before = $this->entries();

		$pipes = array();
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- The script is what the test runs.
		$process = proc_open(
			array( 'bash', '-c', 'exec bash "$0" 2>&1', $this->directory . '/project/bin/download-photos.sh' ),
			array( 1 => array( 'pipe', 'w' ) ),
			$pipes,
			null,
			array( 'PATH' => $this->directory . '/tools:' . getenv( 'PATH' ) )
		);
		$this->assertIsResource( $process );

		$output = (string) stream_get_contents( $pipes[1] );
		$status = proc_close( $process );

		$allowed = '#^/(project/data/photos(/[^/]+)?|tools/curl\.(log|input))$#';
		$this->assertSame( array(), preg_grep( $allowed, array_diff( $this->entries(), $before ), PREG_GREP_INVERT ), 'Files outside the photo directory.' );

		return array( $status, $output );
	}

	/**
	 * Returns the arguments of every curl call.
	 *
	 * @return string[]
	 */
	private function curl_calls(): array {
		$log = $this->directory . '/tools/curl.log';

		return is_file( $log ) ? (array) file( $log, FILE_IGNORE_NEW_LINES ) : array();
	}

	/**
	 * Returns the names in the photo directory.
	 *
	 * @return string[]
	 */
	private function photos(): array {
		return array_values( str_replace( '/project/data/photos/', '', preg_grep( '#^/project/data/photos/#', $this->entries() ) ) );
	}

	/**
	 * Returns everything in the temporary directory, sorted, a directory before its content.
	 *
	 * @return string[]
	 */
	private function entries(): array {
		$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $this->directory, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::SELF_FIRST );
		$paths = array_map( fn ( \SplFileInfo $file ): string => substr( $file->getPathname(), strlen( $this->directory ) ), array_values( iterator_to_array( $files ) ) );

		sort( $paths );

		return $paths;
	}
}
