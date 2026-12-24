<?php
/**
 * Tests for wp-config.php restore helpers.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Tests\Functional\Config;

use KaihatsuRoom\Support\Storage;
use KaihatsuRoom\Config\WpConfig;
use WP_UnitTestCase;

class WpConfigTest extends WP_UnitTestCase {

	/**
	 * Original wp-config.php content.
	 *
	 * @var string
	 */
	private $original_config = '';

	/**
	 * Original backup existence/content.
	 *
	 * @var array{exists:bool,content:string}
	 */
	private $original_backup = array();

	/**
	 * Set up fixtures.
	 */
	public function set_up() {
		parent::set_up();
		Storage::ensure_dir();
		$path                    = WpConfig::get_path();
		$this->original_config   = (string) file_get_contents( $path );
		$backup                  = Storage::get_config_backup_path();
		$this->original_backup   = array(
			'exists'  => file_exists( $backup ),
			'content' => file_exists( $backup ) ? (string) file_get_contents( $backup ) : '',
		);
	}

	/**
	 * Restore original config and backup files.
	 */
	public function tear_down() {
		$path   = WpConfig::get_path();
		$backup = Storage::get_config_backup_path();
		file_put_contents( $path, $this->original_config );
		if ( $this->original_backup['exists'] ) {
			file_put_contents( $backup, $this->original_backup['content'] );
		} elseif ( file_exists( $backup ) ) {
			unlink( $backup );
		}
		parent::tear_down();
	}

	/**
	 * Test restore removes managed blocks when no backup exists.
	 */
	public function test_restore_removes_managed_blocks_without_backup() {
		$path   = WpConfig::get_path();
		$backup = Storage::get_config_backup_path();
		if ( file_exists( $backup ) ) {
			unlink( $backup );
		}
		$block   = WpConfig::MARKER_BEGIN . "\ndefine( 'SAVEQUERIES', true );\n" . WpConfig::MARKER_END . "\n";
		$legacy  = WpConfig::LEGACY_MARKER_BEGIN . "\ndefine( 'WP_DEBUG_LOG', true );\n" . WpConfig::LEGACY_MARKER_END . "\n";
		$content = str_replace( "/* That's all, stop editing!", $block . "\n" . $legacy . "\n/* That's all, stop editing!", $this->original_config );
		file_put_contents( $path, $content );

		$result = WpConfig::restore();
		$this->assertIsArray( $result );
		$this->assertSame( 'block', $result['source'] );
		$this->assertFalse( $result['backup_deleted'] );
		$restored = file_get_contents( $path );
		$this->assertStringNotContainsString( WpConfig::MARKER_BEGIN, $restored );
		$this->assertStringNotContainsString( WpConfig::LEGACY_MARKER_BEGIN, $restored );
		$this->assertStringNotContainsString( 'SAVEQUERIES', $restored );
		$this->assertStringNotContainsString( 'WP_DEBUG_LOG', $restored );
		$this->assertSame( $this->original_config, $restored );
	}

	/**
	 * Test update rewrites existing calls, preserves comments/custom log path, inserts missing block, and keeps first backup.
	 */
	public function test_update_rewrites_managed_settings_and_creates_backup_once() {
		$path   = WpConfig::get_path();
		$backup = Storage::get_config_backup_path();
		if ( file_exists( $backup ) ) {
			unlink( $backup );
		}
		$original = "<?php\n"
			. "// define( 'WP_DEBUG', false );\n"
			. "define( 'WP_DEBUG', false );\n"
			. "ini_set( 'display_errors', '0' );\n"
			. "define( 'WP_DEBUG_LOG', '/custom/path/debug.log' );\n"
			. "define( 'KAIHATSU_ROOM_ENABLE_WP_DEBUG_MODE_CHECKS', true );\n"
			. "/* That's all, stop editing! Happy publishing. */\n";
		file_put_contents( $path, $original );

		$values = array(
			'WP_DEBUG'         => true,
			'WP_DEBUG_DISPLAY' => false,
			'WP_DEBUG_LOG'     => true,
			'SAVEQUERIES'      => true,
		);
		$this->assertTrue( WpConfig::update( $values ) );

		$content = file_get_contents( $path );
		$this->assertStringContainsString( "// define( 'WP_DEBUG', false );", $content );
		$this->assertMatchesRegularExpression( "/define\\(\\s*'WP_DEBUG',\\s*true\\s*\\);/", $content );
		$this->assertStringNotContainsString( "ini_set( 'display_errors'", $content );
		$this->assertStringContainsString( "define( 'WP_DEBUG_LOG', __DIR__ . '/wp-content/kaihatsu-room/debug.log' );", $content );
		$this->assertStringContainsString( "ini_set( 'log_errors', '1' );", $content );
		$this->assertStringContainsString( "ini_set( 'error_log', __DIR__ . '/wp-content/kaihatsu-room/debug.log' );", $content );
		$this->assertStringContainsString( WpConfig::MARKER_BEGIN, $content );
		$this->assertStringContainsString( "define( 'WP_DEBUG_DISPLAY', false );", $content );
		$this->assertStringContainsString( "define( 'SAVEQUERIES', true );", $content );
		$this->assertStringNotContainsString( 'KAIHATSU_ROOM_ENABLE_WP_DEBUG_MODE_CHECKS', $content );
		$this->assertStringContainsString( '/* BEGIN kaihatsu-room enable_wp_debug_mode_checks */', $content );
		$this->assertStringContainsString( "\$GLOBALS['wp_filter']['enable_wp_debug_mode_checks'][10][] = array(", $content );
		$this->assertSame( 1, substr_count( $content, 'return false; // 標準の wp_debug_mode() の上書きをスキップ' ) );
		$this->assertSame( 0, substr_count( $content, 'return true;' ) );
		$this->assertFileExists( $backup );
		$this->assertSame( $original, file_get_contents( $backup ) );

		$values['WP_DEBUG'] = false;
		$this->assertTrue( WpConfig::update( $values ) );
		$updated = file_get_contents( $path );
		$this->assertMatchesRegularExpression( "/define\\(\\s*'WP_DEBUG',\\s*false\\s*\\);/", $updated );
		$this->assertSame( $original, file_get_contents( $backup ) );
	}

	/**
	 * Test restore returns a no-op error when there is neither backup nor managed block.
	 */
	public function test_restore_returns_noop_error_when_nothing_to_restore() {
		$path   = WpConfig::get_path();
		$backup = Storage::get_config_backup_path();
		if ( file_exists( $backup ) ) {
			unlink( $backup );
		}
		file_put_contents( $path, "<?php\n// clean config\n" );

		$result = WpConfig::restore();
		$this->assertWPError( $result );
		$this->assertSame( 'ddk_config_noop', $result->get_error_code() );
		$this->assertSame( "<?php\n// clean config\n", file_get_contents( $path ) );
	}

	/**
	 * Test restore restores from backup and deletes the backup file.
	 */
	public function test_restore_uses_backup_and_deletes_it() {
		$path   = WpConfig::get_path();
		$backup = Storage::get_config_backup_path();
		$backup_content = "<?php\n// restored from backup\n";
		file_put_contents( $backup, $backup_content );

		$result = WpConfig::restore();
		$this->assertIsArray( $result );
		$this->assertSame( 'backup', $result['source'] );
		$this->assertTrue( $result['backup_deleted'] );
		$this->assertSame( $backup_content, file_get_contents( $path ) );
		$this->assertFileDoesNotExist( $backup );
	}

	/**
	 * Test double-quoted defines are rewritten and non-global calls are ignored.
	 */
	public function test_update_handles_double_quoted_defines_and_ignores_non_global_calls() {
		$path   = WpConfig::get_path();
		$backup = Storage::get_config_backup_path();
		if ( file_exists( $backup ) ) {
			unlink( $backup );
		}
		$original = "<?php\n"
			. "define( \"WP_DEBUG\", false );\n"
			. "define( \"WP_DEBUG_LOG\", \"/var/log/custom.log\" );\n"
			. "\$obj->define( 'SAVEQUERIES', true );\n"
			. "SomeClass::define( 'WP_DEBUG_DISPLAY', true );\n"
			. "/* That's all, stop editing! Happy publishing. */\n";
		file_put_contents( $path, $original );

		$values = array(
			'WP_DEBUG'         => true,
			'WP_DEBUG_DISPLAY' => false,
			'WP_DEBUG_LOG'     => true,
			'SAVEQUERIES'      => false,
		);
		$this->assertTrue( WpConfig::update( $values ) );

		$content = file_get_contents( $path );
		$this->assertStringContainsString( 'define( "WP_DEBUG", true );', $content );
		$this->assertStringContainsString( 'define( "WP_DEBUG_LOG", __DIR__ . \'/wp-content/kaihatsu-room/debug.log\' );', $content );
		$this->assertStringContainsString( "ini_set( 'log_errors', '1' );", $content );
		$this->assertStringContainsString( "ini_set( 'error_log', __DIR__ . '/wp-content/kaihatsu-room/debug.log' );", $content );
		$this->assertStringContainsString( "\$obj->define( 'SAVEQUERIES', true );", $content );
		$this->assertStringContainsString( "SomeClass::define( 'WP_DEBUG_DISPLAY', true );", $content );
		$this->assertStringContainsString( WpConfig::MARKER_BEGIN, $content );
		$this->assertStringContainsString( "define( 'SAVEQUERIES', false );", $content );

		$marker_pos = strpos( $content, WpConfig::MARKER_BEGIN );
		$stop_pos   = strpos( $content, "/* That's all, stop editing!" );
		$this->assertNotFalse( $marker_pos );
		$this->assertNotFalse( $stop_pos );
		$this->assertLessThan( $stop_pos, $marker_pos );
	}

	/**
	 * Test update rejects invalid original PHP without writing or creating a backup.
	 */
	public function test_update_rejects_invalid_original_php_without_writing() {
		$path   = WpConfig::get_path();
		$backup = Storage::get_config_backup_path();
		if ( file_exists( $backup ) ) {
			unlink( $backup );
		}
		$invalid = "<?php\ndefine( 'WP_DEBUG', false;\n";
		file_put_contents( $path, $invalid );

		$result = WpConfig::update(
			array(
				'WP_DEBUG'         => true,
				'WP_DEBUG_DISPLAY' => false,
					'WP_DEBUG_LOG'     => false,
				'SAVEQUERIES'      => false,
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'ddk_config_parse', $result->get_error_code() );
		$this->assertSame( $invalid, file_get_contents( $path ) );
		$this->assertFileDoesNotExist( $backup );
	}

	/**
	 * Test restore rejects invalid backup syntax without overwriting current config.
	 */
	public function test_restore_rejects_invalid_backup_without_overwriting() {
		$path   = WpConfig::get_path();
		$backup = Storage::get_config_backup_path();
		$backup_content = "<?php\ndefine( 'BROKEN'\n";
		$current        = "<?php\n// current config\n";
		file_put_contents( $path, $current );
		file_put_contents( $backup, $backup_content );

		$result = WpConfig::restore();

		$this->assertWPError( $result );
		$this->assertSame( 'ddk_config_parse', $result->get_error_code() );
		$this->assertSame( $current, file_get_contents( $path ) );
		$this->assertSame( $backup_content, file_get_contents( $backup ) );
	}
}
