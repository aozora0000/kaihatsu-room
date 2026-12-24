<?php
/**
 * Tests for GitHub plugin update integration.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Tests\Functional\Update;

use KaihatsuRoom\Update\ReleaseRepository;
use KaihatsuRoom\Update\Updater;
use WP_Error;
use WP_UnitTestCase;

class UpdaterTest extends WP_UnitTestCase {

	/**
	 * HTTP mock callback.
	 *
	 * @var callable|null
	 */
	private $http_handler = null;

	/**
	 * Temporary directories created by tests.
	 *
	 * @var string[]
	 */
	private $dirs = array();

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
		foreach ( $this->dirs as $dir ) {
			$this->remove_dir( $dir );
		}
		$this->dirs = array();
		ReleaseRepository::clear_cache();
		parent::tear_down();
	}

	/**
	 * Mock the manifest HTTP response.
	 *
	 * @param array $releases Releases.
	 */
	private function mock_manifest( $releases = null ) {
		if ( null === $releases ) {
			$releases = array(
				array(
					'version'       => '2.0.0',
					'requires_php'  => '7.4',
					'requires_wp'   => '6.0',
					'tested_wp'     => '7.2',
					'prerelease'    => false,
					'published_at'  => '2026-01-01T00:00:00Z',
					'package'       => 'https://github.com/aozora0000/kaihatsu-room/releases/download/v2.0.0/kaihatsu-room.zip',
					'sha256'        => str_repeat( 'a', 64 ),
					'changelog_url' => 'https://github.com/aozora0000/kaihatsu-room/releases/tag/v2.0.0',
				),
			);
		}
		$body               = array(
			'schema_version' => 1,
			'slug'           => 'kaihatsu-room',
			'releases'       => $releases,
		);
		$this->http_handler = function () use ( $body ) {
			return array(
				'headers'  => array( 'etag' => '"test"' ),
				'body'     => wp_json_encode( $body ),
				'response' => array( 'code' => 200, 'message' => 'OK' ),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		add_filter( 'pre_http_request', $this->http_handler, 10, 3 );
	}

	/**
	 * Recursively remove a directory.
	 *
	 * @param string $dir Directory.
	 */
	private function remove_dir( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		foreach ( (array) scandir( $dir ) as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}
			$path = $dir . '/' . $item;
			if ( is_dir( $path ) ) {
				$this->remove_dir( $path );
			} else {
				unlink( $path );
			}
		}
		rmdir( $dir );
	}

	public function test_hooks_are_registered() {
		$this->assertSame( 10, has_filter( 'update_plugins_' . Updater::HOSTNAME, array( Updater::class, 'filter_update_response' ) ) );
		$this->assertSame( 20, has_filter( 'pre_set_site_transient_update_plugins', array( Updater::class, 'filter_update_transient' ) ) );
		$this->assertSame( 20, has_filter( 'plugins_api', array( Updater::class, 'filter_plugins_api' ) ) );
		$this->assertSame( 10, has_filter( 'upgrader_pre_download', array( Updater::class, 'filter_pre_download' ) ) );
		$this->assertSame( 20, has_filter( 'upgrader_source_selection', array( Updater::class, 'filter_source_selection' ) ) );
		$this->assertSame( 10, has_action( 'upgrader_process_complete', array( Updater::class, 'action_process_complete' ) ) );
	}

	public function test_update_response_and_transient_injection() {
		$this->mock_manifest();
		$plugin_file = Updater::plugin_file();
		$plugin_data = array(
			'Version'    => '1.0.1',
			'UpdateURI'  => Updater::UPDATE_URI,
		);

		$response = Updater::filter_update_response( false, $plugin_data, $plugin_file, array() );
		$this->assertIsArray( $response );
		$this->assertSame( '2.0.0', $response['new_version'] );
		$this->assertSame( Updater::UPDATE_URI, $response['id'] );
		$this->assertSame( 'kaihatsu-room', $response['slug'] );
		$this->assertSame( $plugin_file, $response['plugin'] );
		$this->assertSame( '7.4', $response['requires_php'] );
		$this->assertSame( '6.0', $response['requires'] );

		$this->assertFalse( Updater::filter_update_response( false, $plugin_data, 'other/other.php', array() ) );

		$transient                = new \stdClass();
		$transient->checked      = array( $plugin_file => '1.0.1' );
		$transient->response     = array();
		$result                   = Updater::filter_update_transient( $transient );
		$this->assertArrayHasKey( $plugin_file, $result->response );
		$this->assertIsObject( $result->response[ $plugin_file ] );
		$this->assertSame( '2.0.0', $result->response[ $plugin_file ]->new_version );

		$transient2                    = new \stdClass();
		$transient2->checked         = array( 'other/other.php' => '1.0.0' );
		$transient2->response        = array();
		$this->assertSame( $transient2, Updater::filter_update_transient( $transient2 ) );
		$this->assertEmpty( $transient2->response );
	}

	public function test_plugins_api_returns_information_only_for_our_slug() {
		$this->mock_manifest();
		$info = Updater::filter_plugins_api( false, 'plugin_information', (object) array( 'slug' => 'kaihatsu-room' ) );
		$this->assertIsObject( $info );
		$this->assertSame( 'kaihatsu-room', $info->slug );
		$this->assertSame( '2.0.0', $info->version );
		$this->assertSame( '7.4', $info->requires_php );
		$this->assertStringContainsString( 'kaihatsu-room.zip', $info->download_link );

		$other = new \stdClass();
		$this->assertSame( $other, Updater::filter_plugins_api( $other, 'plugin_information', (object) array( 'slug' => 'other-plugin' ) ) );
		$this->assertFalse( Updater::filter_plugins_api( false, 'query_plugins', (object) array( 'slug' => 'kaihatsu-room' ) ) );
	}

	public function test_pre_download_ignores_other_plugins_and_rejects_untrusted_package() {
		$hook_extra = array( 'plugin' => Updater::plugin_file() );
		$untrusted  = Updater::filter_pre_download( false, 'https://evil.example/kaihatsu-room.zip', null, $hook_extra );
		$this->assertWPError( $untrusted );
		$this->assertSame( 'package_url_untrusted', $untrusted->get_error_code() );
		$this->assertSame( false, Updater::filter_pre_download( false, 'https://evil.example/kaihatsu-room.zip', null, array( 'plugin' => 'other/other.php' ) ) );
		$this->assertSame( 'cached.zip', Updater::filter_pre_download( 'cached.zip', 'https://github.com/aozora0000/kaihatsu-room/releases/download/v2.0.0/kaihatsu-room.zip', null, $hook_extra ) );
		$this->assertSame( false, Updater::filter_pre_download( false, 'https://github.com/aozora0000/kaihatsu-room/releases/download/v2.0.0/kaihatsu-room.zip', null, array( 'plugin' => 'other/other.php' ) ) );
	}

	public function test_source_selection_normalizes_root_and_wrapper_packages() {
		$base = rtrim( sys_get_temp_dir(), '/\\' ) . '/ddk-updater-' . strtolower( wp_generate_password( 8, false ) );
		$this->dirs[] = $base;
		$remote       = $base . '/remote';
		$source       = $remote . '/unpacked';
		wp_mkdir_p( $source );
		file_put_contents( $source . '/kaihatsu-room.php', '<?php' );
		file_put_contents( $source . '/readme.txt', 'readme' );
		$result = Updater::filter_source_selection( $source, $remote, null, array( 'plugin' => Updater::plugin_file() ) );
		$this->assertSame( $remote . '/kaihatsu-room', $result );
		$this->assertFileExists( $result . '/kaihatsu-room.php' );
		$this->assertFileExists( $result . '/readme.txt' );

		$base2        = rtrim( sys_get_temp_dir(), '/\\' ) . '/ddk-updater-' . strtolower( wp_generate_password( 8, false ) );
		$this->dirs[] = $base2;
		$source2      = $base2 . '/unpacked';
		wp_mkdir_p( $source2 . '/kaihatsu-room' );
		file_put_contents( $source2 . '/kaihatsu-room/kaihatsu-room.php', '<?php' );
		$result2 = Updater::filter_source_selection( $source2, $base2, null, array( 'plugin' => Updater::plugin_file() ) );
		$this->assertSame( $source2 . '/kaihatsu-room', $result2 );

		$this->assertSame( 'unchanged', Updater::filter_source_selection( 'unchanged', $base2, null, array( 'plugin' => 'other/other.php' ) ) );
	}

	public function test_check_version_status_reports_available_uptodate_and_incompatible() {
		$this->mock_manifest();
		$available = Updater::check_version_status( true );
		$this->assertIsArray( $available );
		$this->assertSame( 'available', $available['status'] );
		$this->assertSame( '2.0.0', $available['release']['version'] );

		ReleaseRepository::clear_cache();
		remove_filter( 'pre_http_request', $this->http_handler, 10 );
		$this->mock_manifest(
			array(
				array(
					'version'       => KAIHATSU_ROOM_VERSION,
					'requires_php'  => '7.4',
					'requires_wp'   => '6.0',
					'tested_wp'     => '7.2',
					'prerelease'    => false,
					'published_at'  => '2026-01-01T00:00:00Z',
					'package'       => 'https://github.com/aozora0000/kaihatsu-room/releases/download/v' . KAIHATSU_ROOM_VERSION . '/kaihatsu-room.zip',
					'sha256'        => str_repeat( 'b', 64 ),
					'changelog_url' => 'https://github.com/aozora0000/kaihatsu-room/releases/tag/v' . KAIHATSU_ROOM_VERSION,
				),
			)
		);
		$uptodate = Updater::check_version_status( true );
		$this->assertIsArray( $uptodate );
		$this->assertSame( 'uptodate', $uptodate['status'] );

		ReleaseRepository::clear_cache();
		remove_filter( 'pre_http_request', $this->http_handler, 10 );
		$this->mock_manifest(
			array(
				array(
					'version'       => '3.0.0',
					'requires_php'  => '99.0',
					'requires_wp'   => '6.0',
					'tested_wp'     => '7.2',
					'prerelease'    => false,
					'published_at'  => '2026-02-01T00:00:00Z',
					'package'       => 'https://github.com/aozora0000/kaihatsu-room/releases/download/v3.0.0/kaihatsu-room.zip',
					'sha256'        => str_repeat( 'c', 64 ),
					'changelog_url' => 'https://github.com/aozora0000/kaihatsu-room/releases/tag/v3.0.0',
				),
			)
		);
		$incompatible = Updater::check_version_status( true );
		$this->assertIsArray( $incompatible );
		$this->assertSame( 'incompatible', $incompatible['status'] );
		$this->assertSame( '3.0.0', $incompatible['release']['version'] );
	}

	public function test_check_version_status_returns_wp_error_when_fetch_fails() {
		ReleaseRepository::clear_cache();
		$this->http_handler = static function () {
			return new WP_Error( 'http_request_failed', 'offline' );
		};
		add_filter( 'pre_http_request', $this->http_handler, 10, 3 );
		$result = Updater::check_version_status( true );
		$this->assertWPError( $result );
		$this->assertSame( 'release_fetch_failed', $result->get_error_code() );
	}

	public function test_process_complete_clears_cache_only_for_our_plugin() {
		set_site_transient(
			ReleaseRepository::CACHE_KEY,
			array(
				'schema_version' => 1,
				'fetched_at'     => time(),
				'time'           => time(),
				'etag'           => '"x"',
				'releases'       => array(),
			),
			ReleaseRepository::CACHE_TTL
		);
		Updater::action_process_complete( null, array( 'plugin' => 'other/other.php' ) );
		$this->assertNotFalse( get_site_transient( ReleaseRepository::CACHE_KEY ) );
		Updater::action_process_complete( null, array( 'plugin' => Updater::plugin_file() ) );
		$this->assertFalse( get_site_transient( ReleaseRepository::CACHE_KEY ) );
	}
}
