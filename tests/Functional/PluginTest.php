<?php
/**
 * Plugin bootstrap, autoloader, and version tests.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Tests\Functional;

use KaihatsuRoom\Config\WpConfig;
use WP_UnitTestCase;

class PluginTest extends WP_UnitTestCase {

	public function test_psr4_autoloader_loads_classes() {
		$classes = array(
			'KaihatsuRoom\\Admin\\Admin',
			'KaihatsuRoom\\Admin\\Pages\\SettingsPage',
			'KaihatsuRoom\\Admin\\Pages\\MailsPage',
			'KaihatsuRoom\\Admin\\Pages\\DebugLogPage',
			'KaihatsuRoom\\Admin\\Pages\\ErrorReportingPage',
			'KaihatsuRoom\\Admin\\Pages\\TestLoginPage',
			'KaihatsuRoom\\Admin\\Pages\\QueryLogPage',
			'KaihatsuRoom\\Admin\\Pages\\LoginLogPage',
			'KaihatsuRoom\\Admin\\Pages\\BackupsPage',
			'KaihatsuRoom\\Admin\\Pages\\DbPage',
			'KaihatsuRoom\\Admin\\Ajax\\DebugLogAjax',
			'KaihatsuRoom\\Admin\\Ajax\\QueryLogAjax',
			'KaihatsuRoom\\Auth\\TestLogin',
			'KaihatsuRoom\\Backup\\Backup',
			'KaihatsuRoom\\Cli\\Cli',
			'KaihatsuRoom\\Config\\ErrorReporting',
			'KaihatsuRoom\\Config\\PhpIni',
			'KaihatsuRoom\\Config\\WpConfig',
			'KaihatsuRoom\\Database\\DbAnonymizer',
			'KaihatsuRoom\\Database\\DbDump',
			'KaihatsuRoom\\Database\\DbRestore',
			'KaihatsuRoom\\Log\\QueryLogger',
			'KaihatsuRoom\\Mail\\MailCapture',
			'KaihatsuRoom\\Support\\Storage',
			'KaihatsuRoom\\Support\\ZipIgnore',
			'KaihatsuRoom\\Support\\ZipReader',
			'KaihatsuRoom\\Support\\ZipStream',
			'KaihatsuRoom\\Update\\PackageVerifier',
			'KaihatsuRoom\\Update\\ReleaseRepository',
			'KaihatsuRoom\\Update\\ReleaseResolver',
			'KaihatsuRoom\\Update\\Updater',
		);
		foreach ( $classes as $class ) {
			$this->assertTrue( class_exists( $class ), $class );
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
		$this->assertSame( 'https://github.com/aozora0000/kaihatsu-room', $headers['UpdateURI'] );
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
		foreach ( array( 'WP_DEBUG', 'WP_DEBUG_DISPLAY', 'WP_DEBUG_LOG', 'SAVEQUERIES', 'enable_wp_debug_mode_checks' ) as $key ) {
			$this->assertArrayHasKey( $key, $state );
			$this->assertIsBool( $state[ $key ] );
		}
	}
}
