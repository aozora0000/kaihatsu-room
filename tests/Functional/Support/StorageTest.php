<?php
/**
 * Tests for storage helpers.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Tests\Functional\Support;

use KaihatsuRoom\Support\Storage;
use WP_UnitTestCase;

class StorageTest extends WP_UnitTestCase {

	public function test_ensure_dir_creates_protected_data_directory() {
		$dir = Storage::ensure_dir();
		$this->assertIsString( $dir );
		$this->assertDirectoryExists( $dir );
		$this->assertFileExists( $dir . '/.htaccess' );
		$this->assertFileExists( $dir . '/index.php' );
		$this->assertStringContainsString( 'Require all denied', file_get_contents( $dir . '/.htaccess' ) );
	}

	public function test_log_and_backup_paths_live_in_data_dir() {
		$dir = Storage::get_dir();
		$this->assertSame( $dir . '/queries.log', Storage::get_query_log_path() );
		$this->assertSame( $dir . '/email', Storage::get_email_dir() );
		$this->assertDirectoryExists( Storage::get_email_dir() );
		$this->assertSame( $dir . '/wp-config.backup.php', Storage::get_config_backup_path() );
		$this->assertSame( $dir . '/debug.log', Storage::get_debug_log_path() );
		$this->assertSame( $dir . '/login.log', Storage::get_test_login_log_path() );
	}

	public function test_read_tail_handles_empty_file() {
		$path = tempnam( get_temp_dir(), 'ddk-empty-' );
		file_put_contents( $path, '' );

		$result = Storage::read_tail( $path );
		$this->assertTrue( $result['exists'] );
		$this->assertSame( '', $result['content'] );
		$this->assertSame( 0, $result['size'] );
		$this->assertSame( md5( '' ) . ':0', $result['signature'] );
		unlink( $path );
	}

	public function test_read_tail_returns_tail_content_and_drops_partial_line() {
		$path = tempnam( get_temp_dir(), 'ddk-tail-' );
		file_put_contents( $path, "line1\nline2\nline3\nline4\n" );

		$result = Storage::read_tail( $path, 12 );
		$this->assertTrue( $result['exists'] );
		$this->assertStringEndsWith( "line4\n", $result['content'] );
		$this->assertStringNotContainsString( 'line1', $result['content'] );
		$this->assertSame( 24, $result['size'] );
		$this->assertNotSame( '', $result['signature'] );

		unlink( $path );

		$missing = Storage::read_tail( $path );
		$this->assertFalse( $missing['exists'] );
		$this->assertSame( 'missing', $missing['signature'] );
	}

	public function test_clean_dir_removes_contents_but_keeps_protection_files() {
		$dir = Storage::ensure_dir();
		$this->assertIsString( $dir );

		$nested = $dir . '/backups/nested';
		wp_mkdir_p( $nested );
		file_put_contents( $dir . '/queries.log', 'log data' );
		file_put_contents( $dir . '/wp-config.backup.php', 'backup config' );
		file_put_contents( $nested . '/archive.zip', 'zip data' );
		wp_mkdir_p( $dir . '/dbdump' );
		file_put_contents( $dir . '/dbdump/dump.zip', 'dump data' );
		wp_mkdir_p( $dir . '/email' );
		file_put_contents( $dir . '/email/mail-test.eml', 'mail data' );
		file_put_contents( $dir . '/email/index.php', '<?php' );

		$result = Storage::clean_dir();
		$this->assertIsArray( $result );
		$this->assertGreaterThanOrEqual( 6, $result['files'] );
		$this->assertGreaterThan( 0, $result['bytes'] );

		$this->assertFileDoesNotExist( $dir . '/queries.log' );
		$this->assertFileDoesNotExist( $dir . '/wp-config.backup.php' );
		$this->assertDirectoryDoesNotExist( $dir . '/backups' );
		$this->assertDirectoryDoesNotExist( $dir . '/dbdump' );
		$this->assertDirectoryDoesNotExist( $dir . '/email' );
		$this->assertFileExists( $dir . '/.htaccess' );
		$this->assertFileExists( $dir . '/index.php' );
	}
}
