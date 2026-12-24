<?php
/**
 * Tests for SAVEQUERIES query logging.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Tests\Functional\Log;

use KaihatsuRoom\Log\QueryLogger;
use KaihatsuRoom\Support\Storage;
use WP_UnitTestCase;

class QueryLoggerTest extends WP_UnitTestCase {

	/**
	 * Original query log existence/content.
	 *
	 * @var array{exists:bool,content:string}
	 */
	private $original_log = array();

	/**
	 * Set up fixtures.
	 */
	public function set_up() {
		parent::set_up();
		Storage::ensure_dir();
		$path               = Storage::get_query_log_path();
		$this->original_log = array(
			'exists'  => file_exists( $path ),
			'content' => file_exists( $path ) ? (string) file_get_contents( $path ) : '',
		);
		QueryLogger::clear_log();
	}

	/**
	 * Restore the original query log.
	 */
	public function tear_down() {
		$path = Storage::get_query_log_path();
		if ( $this->original_log['exists'] ) {
			file_put_contents( $path, $this->original_log['content'] );
		} elseif ( file_exists( $path ) ) {
			unlink( $path );
		}
		parent::tear_down();
	}

	/**
	 * Test record writes the current request's queries as JSONL.
	 */
	public function test_record_appends_current_request_queries() {
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true );
		}
		global $wpdb;
		$original_queries = isset( $wpdb->queries ) ? $wpdb->queries : null;
		$original_request = $_REQUEST; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$original_method  = isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$original_uri     = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$wpdb->queries             = array(
			array( 'SELECT 1', 0.012, 'caller.php:10', 100.5 ),
			array( 'SELECT 2', 0.003, 'caller.php:20', 100.6 ),
		);
		$_REQUEST                  = array();
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['REQUEST_URI']    = '/wp-json/test?x=1';

		try {
			QueryLogger::record();

			$path  = Storage::get_query_log_path();
			$lines = file( $path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
			$this->assertNotEmpty( $lines );
			$entry = json_decode( end( $lines ), true );
			$this->assertIsArray( $entry );
			$this->assertSame( 'POST', $entry['method'] );
			$this->assertSame( '/wp-json/test?x=1', $entry['uri'] );
			$this->assertSame( 2, $entry['count'] );
			$this->assertEqualsWithDelta( 0.015, $entry['total'], 0.0001 );
			$this->assertSame( 'SELECT 1', $entry['queries'][0]['sql'] );
			$this->assertSame( 'caller.php:10', $entry['queries'][0]['caller'] );
			$this->assertSame( 0.012, $entry['queries'][0]['time'] );
		} finally {
			$wpdb->queries = $original_queries;
			$_REQUEST      = $original_request;
			if ( null === $original_method ) {
				unset( $_SERVER['REQUEST_METHOD'] );
			} else {
				$_SERVER['REQUEST_METHOD'] = $original_method;
			}
			if ( null === $original_uri ) {
				unset( $_SERVER['REQUEST_URI'] );
			} else {
				$_SERVER['REQUEST_URI'] = $original_uri;
			}
		}
	}

	/**
	 * Test own admin AJAX/admin-post requests are not recorded.
	 */
	public function test_record_ignores_plugin_own_requests() {
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true );
		}
		global $wpdb;
		$original_queries = isset( $wpdb->queries ) ? $wpdb->queries : null;
		$original_request = $_REQUEST;

		$wpdb->queries = array( array( 'SELECT 1', 0.01, 'caller.php:10', 100.0 ) );
		$_REQUEST      = array( 'action' => 'kaihatsu_room_get_debug_log' );
		try {
			QueryLogger::record();
			$this->assertSame( '', (string) @file_get_contents( Storage::get_query_log_path() ) );
		} finally {
			$wpdb->queries = $original_queries;
			$_REQUEST      = $original_request;
		}
	}

	/**
	 * Test get_recent_queries reverses requests and queries and respects limits.
	 */
	public function test_get_recent_queries_reads_newest_first_and_skips_invalid_lines() {
		$first  = array(
			'time'    => 100.0,
			'method'  => 'GET',
			'uri'     => '/old',
			'total'   => 0.3,
			'count'   => 2,
			'queries' => array(
				array(
					'sql'    => 'SELECT old1',
					'time'   => 0.1,
					'caller' => 'a.php:1',
					'start'  => 1.0,
				),
				array(
					'sql'    => 'SELECT old2',
					'time'   => 0.2,
					'caller' => 'a.php:2',
					'start'  => 1.1,
				),
			),
		);
		$second = array(
			'time'    => 200.0,
			'method'  => 'POST',
			'uri'     => '/new',
			'total'   => 0.5,
			'count'   => 2,
			'queries' => array(
				array(
					'sql'    => 'SELECT new1',
					'time'   => 0.2,
					'caller' => 'b.php:1',
					'start'  => 2.0,
				),
				array(
					'sql'    => 'SELECT new2',
					'time'   => 0.3,
					'caller' => 'b.php:2',
					'start'  => 2.1,
				),
			),
		);
		$lines  = implode(
			"\n",
			array(
				'not json',
				wp_json_encode( $first ),
				wp_json_encode( array( 'queries' => array() ) ),
				wp_json_encode( $second ),
			)
		);
		file_put_contents( Storage::get_query_log_path(), $lines . "\n" );

		$result = QueryLogger::get_recent_queries( 3 );
		$this->assertTrue( $result['exists'] );
		$this->assertSame( 3, count( $result['rows'] ) );
		$this->assertSame( array( 'SELECT new2', 'SELECT new1', 'SELECT old2' ), wp_list_pluck( $result['rows'], 'sql' ) );
		$this->assertSame( 'b.php:2', $result['rows'][0]['caller'] );
		$this->assertSame( 'POST', $result['rows'][0]['request_method'] );
		$this->assertSame( '/new', $result['rows'][0]['request_uri'] );
		$this->assertEqualsWithDelta( 200.0, $result['latest_request']['time'], 0.0001 );
		$this->assertSame( 'POST', $result['latest_request']['method'] );
		$this->assertSame( '/new', $result['latest_request']['uri'] );
		$this->assertSame( 2, $result['latest_request']['count'] );
		$this->assertSame( 2, $result['request_count'] );
	}

	/**
	 * Test clear_log truncates the file and is safe when missing.
	 */
	public function test_clear_log_truncates_file() {
		$path = Storage::get_query_log_path();
		file_put_contents( $path, "data\n" );
		$this->assertTrue( QueryLogger::clear_log() );
		$this->assertSame( '', file_get_contents( $path ) );

		unlink( $path );
		$this->assertTrue( QueryLogger::clear_log() );
		$this->assertFileDoesNotExist( $path );
	}

	/**
	 * Test oversized log is trimmed before appending a new request.
	 */
	public function test_record_trims_oversized_log_before_appending() {
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true );
		}
		global $wpdb;
		$original_queries = isset( $wpdb->queries ) ? $wpdb->queries : null;
		$original_request = $_REQUEST;
		$filter           = static function () {
			return 1024;
		};
		add_filter( 'kaihatsu_room_query_log_max_bytes', $filter );

		try {
			$path = Storage::get_query_log_path();
			$old  = wp_json_encode(
				array(
					'time'    => 1.0,
					'method'  => 'GET',
					'uri'     => '/old',
					'total'   => 0.01,
					'count'   => 1,
					'queries' => array(
						array(
							'sql'    => str_repeat( 'A', 6000 ),
							'time'   => 0.01,
							'caller' => 'c.php:1',
							'start'  => 1.0,
						),
					),
				)
			);
			file_put_contents( $path, $old . "\n" );

			$wpdb->queries = array( array( 'SELECT newest', 0.01, 'caller.php:1', 2.0 ) );
			$_REQUEST      = array();
			QueryLogger::record();

			clearstatcache( true, $path );
			$this->assertLessThan( 5000, filesize( $path ) );
			$content = file_get_contents( $path );
			$this->assertStringContainsString( 'SELECT newest', $content );
			$this->assertStringNotContainsString( str_repeat( 'A', 600 ), $content );
		} finally {
			remove_filter( 'kaihatsu_room_query_log_max_bytes', $filter );
			$wpdb->queries = $original_queries;
			$_REQUEST      = $original_request;
		}
	}
}
