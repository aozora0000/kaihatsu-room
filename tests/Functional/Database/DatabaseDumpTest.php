<?php
/**
 * Tests for database dump helpers.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Tests\Functional\Database;

use KaihatsuRoom\Database\DbAnonymizer;
use KaihatsuRoom\Database\DbDump;
use KaihatsuRoom\Support\ZipReader;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names are generated internally for test fixtures.

class DatabaseDumpTest extends WP_UnitTestCase {

	/**
	 * Temporary table name.
	 *
	 * @var string
	 */
	private $table = '';

	/**
	 * Dump archives created by tests.
	 *
	 * @var string[]
	 */
	private $created_dumps = array();

	public function set_up() {
		parent::set_up();
		DbAnonymizer::clear_cache();
		global $wpdb;
		$this->table = $wpdb->prefix . 'ddk_dump_' . strtolower( wp_generate_password( 6, false ) );
		$charset     = $wpdb->get_charset_collate();
		$table       = $this->table;
		$wpdb->query(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			title varchar(255) NOT NULL,
			body text NULL,
			data longblob NULL,
			bits bit(4) NULL,
			price decimal(10,2) NOT NULL DEFAULT 0.00,
			PRIMARY KEY  (id)
		) {$charset}"
		);
		$wpdb->query( "INSERT INTO {$table} (title, body, data, bits, price) VALUES ('日本語 ''quote''', 'line1\nline2', 0x00ff10, b'1010', 12.50)" );
		$wpdb->query( "INSERT INTO {$table} (title, body, data, bits, price) VALUES ('二行目', NULL, NULL, NULL, 0.00)" );
	}

	public function tear_down() {
		global $wpdb;
		$wpdb->query( "DROP TABLE IF EXISTS `{$this->table}`" );
		foreach ( $this->created_dumps as $file ) {
			DbDump::delete_dump( $file );
		}
		DbAnonymizer::clear_cache();
		parent::tear_down();
	}

	public function test_get_tables_and_filter_tables() {
		global $wpdb;
		$tables = DbDump::get_tables();
		$this->assertContains( $wpdb->prefix . 'options', $tables );
		$this->assertContains( $wpdb->prefix . 'posts', $tables );

		$this->assertSame( array( $wpdb->prefix . 'options' ), DbDump::filter_tables( array( $wpdb->prefix . 'options', 'ddk_not_a_real_table' ) ) );
		$this->assertSame( array(), DbDump::filter_tables( array() ) );
	}

	public function test_get_table_stats_returns_information_schema_estimates() {
		global $wpdb;
		$stats = DbDump::get_table_stats();
		$this->assertIsArray( $stats );
		$this->assertArrayHasKey( $wpdb->prefix . 'options', $stats );

		$options = $stats[ $wpdb->prefix . 'options' ];
		$this->assertArrayHasKey( 'rows', $options );
		$this->assertArrayHasKey( 'data_bytes', $options );
		$this->assertArrayHasKey( 'index_bytes', $options );
		$this->assertArrayHasKey( 'total_bytes', $options );
		$this->assertArrayHasKey( 'engine', $options );
		$this->assertIsInt( $options['rows'] );
		$this->assertGreaterThanOrEqual( 0, $options['rows'] );
		$this->assertSame( $options['data_bytes'] + $options['index_bytes'], $options['total_bytes'] );
	}

	public function test_suggest_filenames_format() {
		global $wpdb;
		$database  = preg_replace( '/[^0-9A-Za-z_-]/', '_', (string) $wpdb->dbname );
		$database  = trim( (string) $database, '_' );
		$database  = '' === $database ? 'database' : $database;
		$filenames = DbDump::suggest_filenames();
		$this->assertMatchesRegularExpression( '/^dump-' . preg_quote( $database, '/' ) . '-\d{8}-\d{6}\.zip$/', $filenames['zip'] );
		$this->assertMatchesRegularExpression( '/^dump-' . preg_quote( $database, '/' ) . '-\d{8}-\d{6}\.sql$/', $filenames['sql'] );
	}

	public function test_stream_sql_contains_structure_and_data() {
		$this->assertTrue( DbDump::is_supported() );

		$chunks = array();
		DbDump::stream_sql(
			array( $this->table ),
			static function ( $chunk ) use ( &$chunks ) {
				$chunks[] = $chunk;
			}
		);
		$sql = implode( '', $chunks );

		$this->assertStringContainsString( 'SET FOREIGN_KEY_CHECKS = 0;', $sql );
		$this->assertStringContainsString( 'DROP TABLE IF EXISTS `' . $this->table . '`;', $sql );
		$this->assertMatchesRegularExpression( '/CREATE (?:TEMPORARY )?TABLE `' . preg_quote( $this->table, '/' ) . '`/', $sql );
		$this->assertStringContainsString( 'INSERT INTO `' . $this->table . '` (`id`, `title`, `body`, `data`, `bits`, `price`) VALUES', $sql );
		$this->assertStringContainsString( "'日本語 \\'quote\\''", $sql );
		$this->assertStringContainsString( 'line1\\nline2', $sql );
		$this->assertStringContainsString( '0x00ff10', $sql ); // phpcs:ignore PHPCompatibility.Miscellaneous.ValidIntegers.HexNumericStringFound -- SQL literal, not a PHP number.
		$this->assertStringContainsString( '12.50', $sql );
		$this->assertStringContainsString( "(2, '二行目', NULL, NULL, NULL, 0.00)", $sql );
		$this->assertStringContainsString( 'SET FOREIGN_KEY_CHECKS = 1;', $sql );
	}

	public function test_stream_sql_can_dump_structure_only() {
		$chunks = array();
		DbDump::stream_sql(
			array( $this->table ),
			static function ( $chunk ) use ( &$chunks ) {
				$chunks[] = $chunk;
			},
			array()
		);
		$sql = implode( '', $chunks );

		$this->assertStringContainsString( '-- Structure tables: ' . $this->table, $sql );
		$this->assertStringContainsString( 'DROP TABLE IF EXISTS `' . $this->table . '`;', $sql );
		$this->assertMatchesRegularExpression( '/CREATE (?:TEMPORARY )?TABLE `' . preg_quote( $this->table, '/' ) . '`/', $sql );
		$this->assertStringNotContainsString( 'INSERT INTO', $sql );
	}

	public function test_create_list_resolve_and_delete_archive_in_dbdump_directory() {
		global $wpdb;
		$this->assertTrue( DbDump::is_supported() );
		$table     = $wpdb->prefix . 'options';
		$filenames = DbDump::suggest_filenames();

		$created               = DbDump::create_archive( array( $table ), $filenames['zip'], array() );
		$this->created_dumps[] = $created['file'];
		$expected_dir          = DbDump::get_dump_dir();
		$this->assertSame( realpath( $expected_dir ), realpath( dirname( $created['path'] ) ) );
		$this->assertStringStartsWith( 'dump-', basename( $created['file'] ) );
		$this->assertFileExists( $created['path'] );
		$this->assertGreaterThan( 0, $created['size'] );

		$listed = wp_list_pluck( DbDump::list_dumps(), 'file' );
		$this->assertContains( $created['file'], $listed );

		$reader  = new ZipReader( $created['path'] );
		$entries = $reader->get_entries();
		$this->assertCount( 1, $entries );
		$sql = $reader->get_entry_contents( $entries[0] );
		$reader->close();
		$this->assertStringContainsString( 'CREATE TABLE `' . $table . '`', $sql );
		$this->assertStringNotContainsString( 'INSERT INTO', $sql );

		$this->assertSame( realpath( $created['path'] ), DbDump::resolve_dump_path( $created['file'] ) );
		$this->assertWPError( DbDump::resolve_dump_path( '../outside.zip' ) );
		$this->assertWPError( DbDump::resolve_dump_path( 'missing.zip' ) );

		$this->assertTrue( DbDump::delete_dump( $created['file'] ) );
		$this->assertFileDoesNotExist( $created['path'] );
		$this->created_dumps = array();
	}

	public function test_stream_sql_can_dump_data_only() {
		$chunks = array();
		DbDump::stream_sql(
			array(),
			static function ( $chunk ) use ( &$chunks ) {
				$chunks[] = $chunk;
			},
			array( $this->table )
		);
		$sql = implode( '', $chunks );

		$this->assertStringContainsString( '-- Data tables: ' . $this->table, $sql );
		$this->assertStringNotContainsString( 'DROP TABLE IF EXISTS', $sql );
		$this->assertStringNotContainsString( 'CREATE TABLE', $sql );
		$this->assertStringContainsString( 'INSERT INTO `' . $this->table . '`', $sql );
		$this->assertStringContainsString( "(2, '二行目', NULL, NULL, NULL, 0.00)", $sql );
	}

	public function test_stream_sql_can_anonymize_personal_data() {
		global $wpdb;
		$wpdb->query( "INSERT INTO {$this->table} (title, body, price) VALUES ('taro@example.com', '090-1234-5678 / 192.168.1.1', 0.00)" );

		$chunks = array();
		DbDump::stream_sql(
			array(),
			static function ( $chunk ) use ( &$chunks ) {
				$chunks[] = $chunk;
			},
			array( $this->table ),
			true
		);
		$sql = implode( '', $chunks );

		$this->assertStringContainsString( '-- Anonymized: personal information and email addresses masked', $sql );
		$this->assertStringContainsString( 'xxxx@xxxxxxx.xxx', $sql );
		$this->assertStringContainsString( '000-0000-0000 / 000.000.0.0', $sql );
		$this->assertStringNotContainsString( 'taro@example.com', $sql );
		$this->assertStringNotContainsString( '090-1234-5678', $sql );
		$this->assertStringNotContainsString( '192.168.1.1', $sql );
	}
}
