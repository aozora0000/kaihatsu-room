<?php
/**
 * Tests for database restore validation and import.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Tests\Functional\Database;

use KaihatsuRoom\Database\DbDump;
use KaihatsuRoom\Database\DbRestore;
use KaihatsuRoom\Support\ZipReader;
use KaihatsuRoom\Support\ZipStream;
use WP_Error;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names are generated internally for test fixtures.
// phpcs:disable WordPress.DB.RestrictedFunctions.mysql_mysqli_query,WordPress.DB.RestrictedFunctions.mysql_mysqli_fetch_row,WordPress.DB.RestrictedFunctions.mysql_mysqli_free_result,WordPress.DB.RestrictedFunctions.mysql_mysqli_error

class DbRestoreTest extends WP_UnitTestCase {

	/**
	 * Tables created during a test.
	 *
	 * @var string[]
	 */
	private $tables = array();

	public function tear_down() {
		global $wpdb;
		foreach ( $this->tables as $table ) {
			$wpdb->query( 'DROP TABLE IF EXISTS `' . $table . '`' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		$leftover = $wpdb->get_col( "SHOW TABLES LIKE 'ddk_rst_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		foreach ( (array) $leftover as $table ) {
			$wpdb->query( 'DROP TABLE IF EXISTS `' . $table . '`' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		$this->tables = array();
		parent::tear_down();
	}

	private function table_name( $suffix = '' ) {
		global $wpdb;
		return 'ddk_test_' . strtolower( wp_generate_password( 6, false ) ) . $suffix;
	}

	private function create_real_table( $table, $rows = array() ) {
		global $wpdb;
		$this->tables[] = $table;
		$dbh            = $wpdb->dbh;
		$result         = mysqli_query( $dbh, "CREATE TABLE `{$table}` (id int NOT NULL PRIMARY KEY, title varchar(255) NOT NULL, body text NULL) ENGINE=InnoDB" );
		$this->assertNotFalse( $result, mysqli_error( $dbh ) );
		foreach ( $rows as $row ) {
			$this->insert_raw( $table, $row );
		}
	}

	private function insert_raw( $table, $row ) {
		global $wpdb;
		$dbh = $wpdb->dbh;
		$sql = "INSERT INTO `{$table}` (id, title, body) VALUES (" . (int) $row[0] . ", '" . $wpdb->_real_escape( $row[1] ) . "', " . ( null === $row[2] ? 'NULL' : "'" . $wpdb->_real_escape( $row[2] ) . "'" ) . ')';
		$this->assertNotFalse( mysqli_query( $dbh, $sql ), mysqli_error( $dbh ) );
	}

	private function fetch_rows( $table ) {
		global $wpdb;
		$result = mysqli_query( $wpdb->dbh, "SELECT id, title, body FROM `{$table}` ORDER BY id" );
		$rows   = array();
		while ( $row = mysqli_fetch_row( $result ) ) {
			$rows[] = $row;
		}
		mysqli_free_result( $result );
		return $rows;
	}

	private function make_sql_file( $sql ) {
		$path = tempnam( get_temp_dir(), 'ddk-sql-' );
		file_put_contents( $path, $sql );
		return $path;
	}

	public function test_restore_successfully_drops_recreates_and_imports() {
		$table = $this->table_name();
		$this->create_real_table( $table, array( array( 99, 'old row', 'old body' ) ) );

		$sql  = "SET NAMES utf8mb4;\n"
			. "SET FOREIGN_KEY_CHECKS = 0;\n"
			. "DROP TABLE IF EXISTS `{$table}`;\n"
			. "CREATE TABLE `{$table}` (id int NOT NULL PRIMARY KEY, title varchar(255) NOT NULL, body text NULL) ENGINE=InnoDB;\n"
			. "INSERT INTO `{$table}` (id, title, body) VALUES (1, '日本語', 'line1\\nline2'),(2, 'second', NULL);\n"
			. "SET FOREIGN_KEY_CHECKS = 1;\n";
		$path = $this->make_sql_file( $sql );

		$result = DbRestore::restore_sql_file( $path, array( 'backup' => false ) );
		unlink( $path );

		$this->assertNotWPError( $result );
		$this->assertSame( array( $table ), $result['tables'] );
		$this->assertSame( array( $table ), $result['dropped'] );
		$this->assertSame( 2, $result['inserted'] );
		$this->assertSame(
			array(
				array( '1', '日本語', "line1\nline2" ),
				array( '2', 'second', null ),
			),
			$this->fetch_rows( $table )
		);
	}

	public function test_invalid_sql_is_rejected_before_dropping_tables() {
		$table = $this->table_name();
		$this->create_real_table( $table, array( array( 7, 'keep me', 'safe' ) ) );

		$sql  = "CREATE TABLE `{$table}` (id int NOT NULL PRIMARY KEY, title varchar(255) NOT NULL, body text NULL) ENGINE=InnoDB;\n"
			. "INSERT INTO `{$table}` (missing_column) VALUES ('x');\n";
		$path = $this->make_sql_file( $sql );

		$result = DbRestore::restore_sql_file( $path, array( 'backup' => false ) );
		unlink( $path );

		$this->assertWPError( $result );
		$this->assertSame( 'restore_validation_failed', $result->get_error_code() );
		$this->assertSame( array( array( '7', 'keep me', 'safe' ) ), $this->fetch_rows( $table ) );

		global $wpdb;
		$this->assertSame( array(), $wpdb->get_col( "SHOW TABLES LIKE 'ddk_rst_%'" ) );
	}

	public function test_static_audit_rejects_unsupported_and_unsafe_statements() {
		$table = $this->table_name();
		$this->create_real_table( $table, array( array( 1, 'row', 'body' ) ) );

		$cases = array(
			"TRUNCATE TABLE `{$table}`;" => 'restore_unsupported_statement',
			"DROP TABLE `{$table}`;"     => 'restore_drop_without_create',
			"CREATE TABLE `{$table}` (id int PRIMARY KEY);\nCREATE TABLE `{$table}` (id int PRIMARY KEY);" => 'restore_duplicate_table',
			'INSERT INTO no_such_table_ddk (id) VALUES (1);' => 'restore_unknown_table',
		);

		foreach ( $cases as $sql => $expected ) {
			$path   = $this->make_sql_file( $sql );
			$result = DbRestore::restore_sql_file( $path, array( 'backup' => false ) );
			unlink( $path );
			$this->assertWPError( $result, $sql );
			$this->assertSame( $expected, $result->get_error_code(), $sql );
		}

		// A second CREATE for a different table with the same name is only a duplicate when repeated.
		$sql  = "CREATE TABLE `{$table}` (id int PRIMARY KEY, title varchar(255), body text);\nINSERT INTO `{$table}` (id, title, body) VALUES (1, 'a', 'b')";
		$path = $this->make_sql_file( $sql );
		$ok   = DbRestore::restore_sql_file( $path, array( 'backup' => false ) );
		unlink( $path );
		$this->assertNotWPError( $ok );
	}

	public function test_restore_upload_accepts_zip_with_single_sql_entry() {
		$table = $this->table_name();
		$this->create_real_table( $table, array() );

		$sql      = "CREATE TABLE `{$table}` (id int NOT NULL PRIMARY KEY, title varchar(255) NOT NULL, body text NULL) ENGINE=InnoDB;\n"
			. "INSERT INTO `{$table}` (id, title, body) VALUES (5, 'from zip', 'ok');\n";
		$zip_path = tempnam( get_temp_dir(), 'ddk-restore-' ) . '.zip';

		$zip = new ZipStream( $zip_path );
		$zip->add_stream(
			'nested/dump.sql',
			static function ( $emit ) use ( $sql ) {
				$emit( $sql );
			}
		);
		$zip->close();

		$result = DbRestore::restore_upload( $zip_path, 'backup.zip', array( 'backup' => false ) );
		unlink( $zip_path );

		$this->assertNotWPError( $result );
		$this->assertSame( 'zip', $result['source'] );
		$this->assertSame( array( array( '5', 'from zip', 'ok' ) ), $this->fetch_rows( $table ) );
	}

	public function test_restore_upload_rejects_unsupported_extension_and_bad_zip() {
		$path   = $this->make_sql_file( 'SELECT 1;' );
		$result = DbRestore::restore_upload( $path, 'dump.txt', array( 'backup' => false ) );
		unlink( $path );
		$this->assertWPError( $result );
		$this->assertSame( 'restore_invalid_type', $result->get_error_code() );

		$bad = tempnam( get_temp_dir(), 'ddk-bad-' ) . '.zip';
		file_put_contents( $bad, 'not a zip' );
		$result = DbRestore::restore_upload( $bad, 'bad.zip', array( 'backup' => false ) );
		unlink( $bad );
		$this->assertWPError( $result );
		$this->assertSame( 'restore_zip_invalid', $result->get_error_code() );

		// ZIP containing two SQL files must be rejected.
		$two = tempnam( get_temp_dir(), 'ddk-two-' ) . '.zip';
		$zip = new ZipStream( $two );
		$zip->add_stream(
			'a.sql',
			static function ( $emit ) {
				$emit( 'SELECT 1;' );
			}
		);
		$zip->add_stream(
			'b.sql',
			static function ( $emit ) {
				$emit( 'SELECT 2;' );
			}
		);
		$zip->close();
		$result = DbRestore::restore_upload( $two, 'two.zip', array( 'backup' => false ) );
		unlink( $two );
		$this->assertWPError( $result );
		$this->assertSame( 'restore_zip_multiple_sql', $result->get_error_code() );
	}

	public function test_restore_data_only_inserts_into_existing_table() {
		$table = $this->table_name();
		$this->create_real_table( $table, array( array( 1, 'existing', 'row' ) ) );

		$sql    = "INSERT INTO `{$table}` (id, title, body) VALUES (2, 'appended', 'new');\n";
		$path   = $this->make_sql_file( $sql );
		$result = DbRestore::restore_sql_file( $path, array( 'backup' => false ) );
		unlink( $path );

		$this->assertNotWPError( $result );
		$this->assertSame( array(), $result['dropped'] );
		$this->assertSame( 1, $result['inserted'] );
		$this->assertSame(
			array(
				array( '1', 'existing', 'row' ),
				array( '2', 'appended', 'new' ),
			),
			$this->fetch_rows( $table )
		);
	}

	public function test_read_statements_handles_comments_quotes_and_multiline_inserts() {
		$table = $this->table_name();
		$this->create_real_table( $table, array() );

		$sql    = "-- line comment\n"
			. "# hash comment\n"
			. "/* block comment */\n"
			. "CREATE TABLE `{$table}` (\n"
			. "  id int NOT NULL PRIMARY KEY,\n"
			. "  title varchar(255) NOT NULL,\n"
			. "  body text NULL\n"
			. ");\n"
			. "INSERT INTO `{$table}` (id, title, body) VALUES (1, 'semi;colon ''quote''', 'multi\nline');\n"
			. "INSERT INTO `{$table}` (id, title, body) VALUES (2, 'back\\\\slash', NULL);\n";
		$path   = $this->make_sql_file( $sql );
		$result = DbRestore::restore_sql_file( $path, array( 'backup' => false ) );
		unlink( $path );

		$this->assertNotWPError( $result );
		$this->assertSame( 2, $result['inserted'] );
		$rows = $this->fetch_rows( $table );
		$this->assertSame( "semi;colon 'quote'", $rows[0][1] );
		$this->assertSame( "multi\nline", $rows[0][2] );
		$this->assertSame( 'back\\slash', $rows[1][1] );
	}

	public function test_validate_upload_checks_sql_without_modifying_tables() {
		$table = $this->table_name();
		$this->create_real_table( $table, array( array( 5, 'keep me', 'unchanged' ) ) );
		$new_table = $this->table_name();

		$sql    = "SET NAMES utf8mb4;\n"
			. "SET FOREIGN_KEY_CHECKS = 0;\n"
			. "CREATE TABLE `{$new_table}` (id int NOT NULL PRIMARY KEY, title varchar(255) NOT NULL, body text NULL) ENGINE=InnoDB;\n"
			. "INSERT INTO `{$new_table}` (id, title, body) VALUES (1, 'validated', 'not imported');\n"
			. "SET FOREIGN_KEY_CHECKS = 1;\n";
		$path   = $this->make_sql_file( $sql );
		$result = DbRestore::validate_upload( $path, 'dump.sql' );
		unlink( $path );

		$this->assertNotWPError( $result );
		$this->assertSame( array( $new_table ), $result['tables'] );
		$this->assertSame( array( $new_table ), $result['insert_tables'] );
		$this->assertSame( 'sql', $result['source'] );
		$this->assertSame( array( array( '5', 'keep me', 'unchanged' ) ), $this->fetch_rows( $table ) );

		global $wpdb;
		$this->assertSame( array(), $wpdb->get_col( "SHOW TABLES LIKE '{$new_table}'" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->assertSame( array(), $wpdb->get_col( "SHOW TABLES LIKE 'ddk_rst_%'" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		$zip_path = tempnam( get_temp_dir(), 'ddk-validate-' ) . '.zip';
		$zip      = new ZipStream( $zip_path );
		$zip->add_stream(
			'dump.sql',
			static function ( $emit ) use ( $sql ) {
				$emit( $sql );
			}
		);
		$zip->close();
		$result = DbRestore::validate_upload( $zip_path, basename( $zip_path ) );
		unlink( $zip_path );

		$this->assertNotWPError( $result );
		$this->assertSame( 'zip', $result['source'] );
		$this->assertSame( array( $new_table ), $result['tables'] );
		$this->assertSame( array(), $wpdb->get_col( "SHOW TABLES LIKE '{$new_table}'" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	public function test_restore_with_anonymize_masks_personal_data() {
		$table = $this->table_name();
		$this->create_real_table( $table, array( array( 1, 'old', 'old' ) ) );

		$sql = "CREATE TABLE `{$table}` (id int NOT NULL PRIMARY KEY, title varchar(255) NOT NULL, body text NULL) ENGINE=InnoDB;\n"
			. "INSERT INTO `{$table}` (id, title, body) VALUES (1, 'taro@example.com', '090-1234-5678 / 192.168.1.1');\n";
		$path = $this->make_sql_file( $sql );

		$result = DbRestore::restore_sql_file( $path, array( 'anonymize' => true, 'backup' => false ) );
		unlink( $path );

		$this->assertNotWPError( $result );
		$this->assertTrue( $result['anonymized'] );
		$this->assertNull( $result['backup'] );
		$this->assertSame(
			array( array( '1', 'xxxx@xxxxxxx.xxx', '000-0000-0000 / 000.000.0.0' ) ),
			$this->fetch_rows( $table )
		);
	}

	public function test_restore_creates_pre_restore_backup_before_import() {
		$table = $this->table_name();
		$this->create_real_table( $table, array( array( 1, 'old before backup', 'old body' ) ) );

		$sql = "DROP TABLE IF EXISTS `{$table}`;\n"
			. "CREATE TABLE `{$table}` (id int NOT NULL PRIMARY KEY, title varchar(255) NOT NULL, body text NULL) ENGINE=InnoDB;\n"
			. "INSERT INTO `{$table}` (id, title, body) VALUES (1, 'restored', 'new body');\n";
		$path = $this->make_sql_file( $sql );

		$result = DbRestore::restore_sql_file( $path, array( 'backup' => true ) );
		unlink( $path );

		$this->assertNotWPError( $result );
		$this->assertIsArray( $result['backup'] );
		$this->assertStringStartsWith( 'pre-restore-', $result['backup']['file'] );
		$this->assertFileExists( $result['backup']['path'] );
		$this->assertSame( array( array( '1', 'restored', 'new body' ) ), $this->fetch_rows( $table ) );

		$reader = new ZipReader( $result['backup']['path'] );
		try {
			$entries = $reader->get_entries();
			$this->assertNotEmpty( $entries );
			$backup_sql = $reader->get_entry_contents( $entries[0] );
			$this->assertStringContainsString( 'old before backup', $backup_sql );
		} finally {
			$reader->close();
		}
		DbDump::delete_dump( $result['backup']['file'] );
		$this->assertFileDoesNotExist( $result['backup']['path'] );
	}
}
