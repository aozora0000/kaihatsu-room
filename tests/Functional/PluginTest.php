<?php
/**
 * Plugin bootstrap, autoloader, and version tests.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Tests;

use KaihatsuRoom\WpConfig;
use WP_UnitTestCase;

class PluginTest extends WP_UnitTestCase {

	public function test_psr4_autoloader_loads_classes() {
		foreach ( array( 'Admin', 'Backup', 'Cli', 'DbDump', 'DbRestore', 'PhpIni', 'MailCapture', 'QueryLogger', 'Storage', 'WpConfig', 'ZipReader', 'ZipStream' ) as $class ) {
			$this->assertTrue( class_exists( 'KaihatsuRoom\\' . $class ), $class );
		}
		$this->assertFileExists( KAIHATSU_ROOM_FILE );
		$this->assertDirectoryExists( KAIHATSU_ROOM_DIR );
		$this->assertIsString( KAIHATSU_ROOM_URL );
	}

	public function test_plugin_header_version_matches_constant_and_requirements() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$headers = get_plugin_data( dirname( __DIR__, 2 ) . '/kaihatsu-room.php', false, false );

		$this->assertSame( KAIHATSU_ROOM_VERSION, $headers['Version'] );
		$this->assertSame( '7.4', $headers['RequiresPHP'] );
		$this->assertSame( '6.0', $headers['RequiresWP'] );
		$this->assertSame( 'kaihatsu-room', $headers['TextDomain'] );
		$this->assertStringContainsString( '開発室 (kaihatsu-room)', $headers['Name'] );
	}

	public function test_phpcompatibility_configs_cover_php_74_to_85() {
		$root = dirname( __DIR__, 2 );
		foreach ( array( 'phpcs.xml.dist', 'phpcs-compat.xml.dist' ) as $file ) {
			$content = file_get_contents( $root . '/' . $file );
			$this->assertStringContainsString( '<config name="testVersion" value="7.4-8.5"/>', $content, $file );
			$this->assertStringContainsString( '<config name="minimum_wp_version" value="6.0"/>', $content, $file );
		}
	}

	public function test_wp_config_reader_returns_state_keys() {
		$this->assertFileExists( WpConfig::get_path() );
		$state = WpConfig::get_state();
		foreach ( array( 'WP_DEBUG', 'WP_DEBUG_DISPLAY', 'display_errors', 'WP_DEBUG_LOG', 'SAVEQUERIES' ) as $key ) {
			$this->assertArrayHasKey( $key, $state );
			$this->assertIsBool( $state[ $key ] );
		}
	}
}
