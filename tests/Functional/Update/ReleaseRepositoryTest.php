<?php
/**
 * Tests for GitHub release manifest fetching and caching.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Tests\Functional\Update;

use KaihatsuRoom\Update\ReleaseRepository;
use WP_Error;
use WP_UnitTestCase;

class ReleaseRepositoryTest extends WP_UnitTestCase {

	/**
	 * HTTP mock callback.
	 *
	 * @var callable|null
	 */
	private $http_handler = null;

	public function set_up() {
		parent::set_up();
		ReleaseRepository::clear_cache();
		$this->http_handler = null;
	}

	public function tear_down() {
		if ( $this->http_handler ) {
			remove_filter( 'pre_http_request', $this->http_handler, 10 );
			$this->http_handler = null;
		}
		ReleaseRepository::clear_cache();
		parent::tear_down();
	}

	/**
	 * Install a mocked HTTP response for release manifest requests.
	 *
	 * @param callable $callback Mock callback.
	 */
	private function mock_http( $callback ) {
		$this->http_handler = $callback;
		add_filter( 'pre_http_request', $callback, 10, 3 );
	}

	/**
	 * Valid release fixture.
	 *
	 * @param string $version Version.
	 * @param array  $overrides Overrides.
	 * @return array
	 */
	private function release( $version = '2.0.0', $overrides = array() ) {
		return array_merge(
			array(
				'version'       => $version,
				'requires_php'  => '7.4',
				'requires_wp'   => '6.0',
				'tested_wp'     => '7.2',
				'prerelease'    => false,
				'published_at'  => '2026-01-01T00:00:00Z',
				'package'       => 'https://github.com/aozora0000/kaihatsu-room/releases/download/v' . $version . '/kaihatsu-room.zip',
				'sha256'        => str_repeat( 'a', 64 ),
				'changelog_url' => 'https://github.com/aozora0000/kaihatsu-room/releases/tag/v' . $version,
			),
			$overrides
		);
	}

	/**
	 * Manifest fixture.
	 *
	 * @param array $releases Releases.
	 * @return array
	 */
	private function manifest( $releases = array() ) {
		return array(
			'schema_version' => 1,
			'slug'           => 'kaihatsu-room',
			'releases'       => $releases ? $releases : array( $this->release() ),
		);
	}

	/**
	 * Build a mocked HTTP response.
	 *
	 * @param mixed  $body Body.
	 * @param int    $code Status.
	 * @param array  $headers Headers.
	 * @return array
	 */
	private function response( $body, $code = 200, $headers = array() ) {
		return array(
			'headers'  => $headers,
			'body'     => is_string( $body ) ? $body : wp_json_encode( $body ),
			'response' => array(
				'code'    => $code,
				'message' => 200 === $code ? 'OK' : 'Error',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	public function test_fetches_manifest_and_caches_it() {
		$requests = 0;
		$this->mock_http(
			function ( $preempt, $args, $url ) use ( &$requests ) {
				++$requests;
				$this->assertSame( ReleaseRepository::RELEASES_URL, $url );
				$this->assertTrue( $args['sslverify'] );
				$this->assertSame( 0, $args['redirection'] );
				$this->assertSame( 10, $args['timeout'] );
				$this->assertSame( ReleaseRepository::MAX_BYTES, $args['limit_response_size'] );
				$this->assertStringContainsString( 'application/json', $args['headers']['Accept'] );
				return $this->response( $this->manifest(), 200, array( 'etag' => '"v1"' ) );
			}
		);

		$first  = ReleaseRepository::get_releases();
		$second = ReleaseRepository::get_releases();
		$this->assertNotWPError( $first );
		$this->assertCount( 1, $first );
		$this->assertSame( '2.0.0', $first[0]['version'] );
		$this->assertSame( $first, $second );
		$this->assertSame( 1, $requests );
	}

	public function test_etag_conditional_request_handles_304_and_refreshes_cache() {
		$manifest = $this->manifest();
		set_site_transient(
			ReleaseRepository::CACHE_KEY,
			array(
				'schema_version' => 1,
				'fetched_at'     => time() - 100,
				'time'           => time() - 100,
				'etag'           => '"v1"',
				'releases'       => $manifest['releases'],
			),
			ReleaseRepository::CACHE_TTL
		);
		$seen_if_none_match = false;
		$this->mock_http(
			function ( $preempt, $args ) use ( &$seen_if_none_match ) {
				$seen_if_none_match = isset( $args['headers']['If-None-Match'] ) && '"v1"' === $args['headers']['If-None-Match'];
				return $this->response( '', 304, array( 'etag' => '"v1"' ) );
			}
		);

		$releases = ReleaseRepository::get_releases( true );
		$this->assertTrue( $seen_if_none_match );
		$this->assertNotWPError( $releases );
		$this->assertSame( $manifest['releases'], $releases );
		$cache = get_site_transient( ReleaseRepository::CACHE_KEY );
		$this->assertGreaterThan( time() - 100, $cache['fetched_at'] );
	}

	public function test_failure_preserves_valid_cache_and_uses_short_negative_cache_without_cache() {
		$manifest = $this->manifest();
		$mode     = 'ok';
		$requests = 0;
		$this->mock_http(
			function () use ( &$mode, &$requests, $manifest ) {
				++$requests;
				if ( 'fail' === $mode ) {
					return new WP_Error( 'http_request_failed', 'network down' );
				}
				return $this->response( $manifest );
			}
		);

		$this->assertNotWPError( ReleaseRepository::get_releases() );
		$mode = 'fail';
		$kept = ReleaseRepository::get_releases( true );
		$this->assertNotWPError( $kept );
		$this->assertSame( $manifest['releases'], $kept );
		$this->assertSame( 2, $requests );

		ReleaseRepository::clear_cache();
		$failed = ReleaseRepository::get_releases();
		$this->assertWPError( $failed );
		$this->assertSame( 'release_fetch_failed', $failed->get_error_code() );
		$this->assertSame( 3, $requests );

		$negative = ReleaseRepository::get_releases();
		$this->assertWPError( $negative );
		$this->assertSame( 3, $requests );
	}

	public function test_rejects_invalid_manifest_schema_and_untrusted_package_url() {
		$responses = array(
			'not-json',
			wp_json_encode( array( 'schema_version' => 2 ) ),
			wp_json_encode( $this->manifest( array( $this->release( '2.0.0', array( 'package' => 'https://evil.example/kaihatsu-room.zip' ) ) ) ) ),
			wp_json_encode( $this->manifest( array( $this->release( '2.0.0', array( 'sha256' => 'short' ) ) ) ) ),
		);
		foreach ( $responses as $body ) {
			ReleaseRepository::clear_cache();
			$this->mock_http(
				function () use ( $body ) {
					return $this->response( $body );
				}
			);
			$result = ReleaseRepository::get_releases( true );
			$this->assertWPError( $result );
			$this->assertSame( 'release_fetch_failed', $result->get_error_code() );
			remove_filter( 'pre_http_request', $this->http_handler, 10 );
			$this->http_handler = null;
		}
	}

	public function test_finds_release_by_package_and_clear_cache() {
		$this->mock_http(
			function () {
				return $this->response( $this->manifest() );
			}
		);
		$package = $this->release()['package'];
		$found   = ReleaseRepository::get_release_by_package( $package );
		$this->assertIsArray( $found );
		$this->assertSame( '2.0.0', $found['version'] );
		$this->assertNull( ReleaseRepository::get_release_by_package( 'https://github.com/aozora0000/kaihatsu-room/releases/download/v9.9.9/kaihatsu-room.zip' ) );

		$this->assertNotFalse( get_site_transient( ReleaseRepository::CACHE_KEY ) );
		ReleaseRepository::clear_cache();
		$this->assertFalse( get_site_transient( ReleaseRepository::CACHE_KEY ) );
	}
}
