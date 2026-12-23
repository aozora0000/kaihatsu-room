<?php
/**
 * Database dump download helpers.
 *
 * Streams an SQL dump as a single ZIP entry without creating temporary files
 * or buffering the whole dump in memory.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Database;

use KaihatsuRoom\Support\Storage;
use KaihatsuRoom\Support\ZipStream;

use RuntimeException;
use Throwable;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Database dump generation and streaming ZIP download.
 */
class DbDump {

	/**
	 * Return the base tables in the current WordPress database.
	 *
	 * @return string[]
	 */
	public static function get_tables() {
		global $wpdb;
		if ( ! is_object( $wpdb ) ) {
			return array();
		}

		$tables = $wpdb->get_col( "SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		if ( ! is_array( $tables ) ) {
			return array();
		}

		$tables = array_values( array_filter( array_map( 'strval', $tables ), 'strlen' ) );
		sort( $tables, SORT_NATURAL | SORT_FLAG_CASE );
		return $tables;
	}

	/**
	 * Estimated row counts and sizes from information_schema.
	 *
	 * TABLE_ROWS is an estimate for InnoDB tables. Returns an empty array when
	 * the statistics cannot be read.
	 *
	 * @return array<string,array{rows:int,data_bytes:int,index_bytes:int,total_bytes:int,engine:string}>
	 */
	public static function get_table_stats() {
		global $wpdb;
		if ( ! is_object( $wpdb ) ) {
			return array();
		}

		$database = isset( $wpdb->dbname ) ? (string) $wpdb->dbname : '';
		if ( '' === $database && defined( 'DB_NAME' ) ) {
			$database = (string) DB_NAME;
		}
		if ( '' === $database ) {
			return array();
		}

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT TABLE_NAME, ENGINE, TABLE_ROWS, DATA_LENGTH, INDEX_LENGTH FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_TYPE = 'BASE TABLE'",
				$database
			),
			ARRAY_A
		); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( ! is_array( $rows ) ) {
			return array();
		}

		$stats = array();
		foreach ( $rows as $row ) {
			$name = isset( $row['TABLE_NAME'] ) ? (string) $row['TABLE_NAME'] : '';
			if ( '' === $name ) {
				continue;
			}
			$data_bytes     = max( 0, isset( $row['DATA_LENGTH'] ) ? (int) $row['DATA_LENGTH'] : 0 );
			$index_bytes    = max( 0, isset( $row['INDEX_LENGTH'] ) ? (int) $row['INDEX_LENGTH'] : 0 );
			$stats[ $name ] = array(
				'rows'        => max( 0, isset( $row['TABLE_ROWS'] ) ? (int) $row['TABLE_ROWS'] : 0 ),
				'data_bytes'  => $data_bytes,
				'index_bytes' => $index_bytes,
				'total_bytes' => $data_bytes + $index_bytes,
				'engine'      => isset( $row['ENGINE'] ) ? (string) $row['ENGINE'] : '',
			);
		}
		return $stats;
	}

	/**
	 * Keep only tables that exist in the current database.
	 *
	 * @param string[] $requested Requested table names.
	 * @return string[]
	 */
	public static function filter_tables( $requested ) {
		$requested = array_values( array_unique( array_map( 'strval', (array) $requested ) ) );
		if ( empty( $requested ) ) {
			return array();
		}

		$available = self::get_tables();
		return array_values( array_intersect( $available, $requested ) );
	}

	/**
	 * Whether direct unbuffered mysqli queries are available.
	 *
	 * @return bool
	 */
	public static function is_supported() {
		global $wpdb;
		return is_object( $wpdb )
			&& isset( $wpdb->dbh )
			&& $wpdb->dbh instanceof \mysqli
			&& function_exists( 'mysqli_query' )
			&& function_exists( 'mysqli_fetch_row' )
			&& defined( 'MYSQLI_USE_RESULT' );
	}

	/**
	 * Return suggested ZIP and SQL filenames.
	 *
	 * @return array{zip:string,sql:string}
	 */
	public static function suggest_filenames() {
		global $wpdb;
		$database = '';
		if ( isset( $wpdb ) && ! empty( $wpdb->dbname ) ) {
			$database = (string) $wpdb->dbname;
		} elseif ( defined( 'DB_NAME' ) ) {
			$database = (string) DB_NAME;
		}
		$database = preg_replace( '/[^0-9A-Za-z_-]/', '_', $database );
		$database = trim( (string) $database, '_' );
		if ( '' === $database ) {
			$database = 'database';
		}

		$stamp = function_exists( 'wp_date' ) ? wp_date( 'Ymd-His' ) : gmdate( 'Ymd-His' );
		$stamp = preg_replace( '/[^0-9A-Za-z_-]/', '', (string) $stamp );
		if ( '' === $stamp ) {
			$stamp = gmdate( 'Ymd-His' );
		}
		$prefix = 'dump-' . $database . '-' . $stamp;
		return array(
			'zip' => $prefix . '.zip',
			'sql' => $prefix . '.sql',
		);
	}

	/**
	 * Return the protected directory where database dumps are stored.
	 *
	 * @return string
	 */
	public static function get_dump_dir() {
		$dir = Storage::get_dir() . '/dbdump';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( is_dir( $dir ) && ! file_exists( $dir . '/index.php' ) ) {
			@file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.PHP.NoSilencedErrors.Discouraged
		}
		return $dir;
	}

	/**
	 * Create a ZIP database dump file in the protected dbdump directory.
	 *
	 * @param string[]      $structure_tables Validated table names whose structure is dumped.
	 * @param string        $zip_name         Archive filename.
	 * @param string[]|null $data_tables      Validated table names whose data is dumped. Null uses $structure_tables.
	 * @param bool          $anonymize        Whether to mask personal information and email addresses in string data.
	 * @return array{file:string,path:string,size:int,mtime:int,tables:string[],structure_tables:string[],data_tables:string[]}
	 * @throws RuntimeException When the dump cannot be generated or saved.
	 */
	public static function create_archive( $structure_tables, $zip_name = '', $data_tables = null, $anonymize = false ) {
		$structure_tables = self::filter_tables( $structure_tables );
		$data_tables      = null === $data_tables ? $structure_tables : self::filter_tables( $data_tables );
		$all_tables       = array_values( array_unique( array_merge( $structure_tables, $data_tables ) ) );
		if ( empty( $all_tables ) ) {
			throw new RuntimeException( 'ダンプするテーブルが選択されていません。' );
		}
		if ( ! self::is_supported() ) {
			throw new RuntimeException( 'この環境では DB ダンプに必要な mysqli 機能を利用できません。' );
		}

		$dir = self::get_dump_dir();
		if ( ! is_dir( $dir ) || ! is_writable( $dir ) ) {
			throw new RuntimeException( 'DBダンプの保存ディレクトリに書き込めません。' );
		}

		$filenames = self::suggest_filenames();
		if ( '' === $zip_name ) {
			$zip_name = $filenames['zip'];
		}
		$zip_name = preg_replace( '/[^0-9A-Za-z._-]/', '_', (string) $zip_name );
		if ( '' === $zip_name ) {
			$zip_name = $filenames['zip'];
		}
		if ( strtolower( pathinfo( $zip_name, PATHINFO_EXTENSION ) ) !== 'zip' ) {
			$zip_name .= '.zip';
		}

		$base = preg_replace( '/\.zip$/i', '', $zip_name );
		$name = $base . '.zip';
		$i    = 2;
		while ( file_exists( $dir . '/' . $name ) && $i < 1000 ) {
			$name = $base . '-' . $i . '.zip';
			++$i;
		}
		$zip_path = $dir . '/' . $name;
		$sql_name = preg_replace( '/\.zip$/i', '', $name ) . '.sql';

		$zip = null;
		try {
			$zip = new ZipStream( $zip_path );
			$zip->add_stream(
				$sql_name,
				function ( $emit ) use ( $structure_tables, $data_tables, $anonymize ) {
					self::stream_sql( $structure_tables, $emit, $data_tables, $anonymize );
				}
			);
			$zip->close();
		} catch ( Throwable $e ) {
			if ( $zip instanceof ZipStream ) {
				try {
					$zip->close();
				} catch ( Throwable $ignored ) {
					unset( $ignored );
				}
			}
			if ( is_file( $zip_path ) ) {
				@unlink( $zip_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
			}
			throw new RuntimeException( 'DBダンプの作成に失敗しました: ' . $e->getMessage() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		return array(
			'file'             => $name,
			'path'             => $zip_path,
			'size'             => (int) filesize( $zip_path ),
			'mtime'            => (int) filemtime( $zip_path ),
			'tables'           => $all_tables,
			'structure_tables' => $structure_tables,
			'data_tables'      => $data_tables,
		);
	}

	/**
	 * List stored database dump ZIP files, newest first.
	 *
	 * @return array<int,array{file:string,path:string,size:int,mtime:int}>
	 */
	public static function list_dumps() {
		$dir       = self::get_dump_dir();
		$zip_files = glob( $dir . '/*.zip' );
		if ( ! is_array( $zip_files ) ) {
			return array();
		}

		$items = array();
		foreach ( $zip_files as $zip_path ) {
			if ( ! is_file( $zip_path ) ) {
				continue;
			}
			$items[] = array(
				'file'  => basename( $zip_path ),
				'path'  => $zip_path,
				'size'  => (int) filesize( $zip_path ),
				'mtime' => (int) filemtime( $zip_path ),
			);
		}

		usort(
			$items,
			static function ( $a, $b ) {
				if ( $a['mtime'] === $b['mtime'] ) {
					return strcmp( $b['file'], $a['file'] );
				}
				return $b['mtime'] <=> $a['mtime'];
			}
		);

		return $items;
	}

	/**
	 * Resolve a stored database dump filename to its absolute path.
	 *
	 * @param string $filename ZIP filename.
	 * @return string|WP_Error
	 */
	public static function resolve_dump_path( $filename ) {
		$name = basename( str_replace( '\\', '/', (string) $filename ) );
		if ( '' === $name || strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) ) !== 'zip' ) {
			return new WP_Error( 'db_dump_invalid_file', 'DBダンプファイル名が不正です。' );
		}
		$dir = realpath( self::get_dump_dir() );
		if ( ! is_string( $dir ) ) {
			return new WP_Error( 'db_dump_missing', 'DBダンプディレクトリが見つかりません。' );
		}
		$path = realpath( $dir . '/' . $name );
		if ( ! is_string( $path ) || ! is_file( $path ) || ! is_readable( $path ) ) {
			return new WP_Error( 'db_dump_missing', 'DBダンプファイルが見つかりません。' );
		}
		if ( dirname( $path ) !== $dir ) {
			return new WP_Error( 'db_dump_invalid_file', 'DBダンプファイル名が不正です。' );
		}
		return $path;
	}

	/**
	 * Delete a stored database dump ZIP file.
	 *
	 * @param string $filename ZIP filename.
	 * @return true|WP_Error
	 */
	public static function delete_dump( $filename ) {
		$path = self::resolve_dump_path( $filename );
		if ( is_wp_error( $path ) ) {
			return $path;
		}
		if ( ! @unlink( $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
			return new WP_Error( 'db_dump_delete_failed', 'DBダンプを削除できませんでした。' );
		}
		return true;
	}

	/**
	 * Stream a ZIP archive containing the SQL dump directly to the browser.
	 *
	 * @param string[]      $tables      Validated table names whose structure is dumped.
	 * @param string        $zip_name    Download filename.
	 * @param string[]|null $data_tables Validated table names whose data is dumped. Null uses $tables.
	 * @param bool          $anonymize   Whether to mask personal information and email addresses in string data.
	 * @throws RuntimeException When the dump cannot be generated.
	 */
	public static function stream_download( $tables, $zip_name = '', $data_tables = null, $anonymize = false ) {
		$structure_tables = self::filter_tables( $tables );
		$data_tables      = null === $data_tables ? $structure_tables : self::filter_tables( $data_tables );
		$all_tables       = array_values( array_unique( array_merge( $structure_tables, $data_tables ) ) );
		if ( empty( $all_tables ) ) {
			throw new RuntimeException( 'ダンプするテーブルが選択されていません。' );
		}
		if ( ! self::is_supported() ) {
			throw new RuntimeException( 'この環境では DB ダンプのストリーミングに必要な mysqli 機能を利用できません。' );
		}

		$filenames = self::suggest_filenames();
		if ( '' === $zip_name ) {
			$zip_name = $filenames['zip'];
		}
		$zip_name = preg_replace( '/[^0-9A-Za-z._-]/', '_', (string) $zip_name );
		if ( '' === $zip_name ) {
			$zip_name = $filenames['zip'];
		}
		$sql_name = preg_replace( '/\.zip$/i', '', $zip_name ) . '.sql';

		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . str_replace( '"', '', $zip_name ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Accel-Buffering: no' );

		$zip = new ZipStream();
		$zip->add_stream(
			$sql_name,
			function ( $emit ) use ( $structure_tables, $data_tables, $anonymize ) {
				self::stream_sql( $structure_tables, $emit, $data_tables, $anonymize );
			}
		);
		$zip->finish();
	}

	/**
	 * Emit the SQL dump for the given tables in chunks.
	 *
	 * Structure (DROP/CREATE) and data (INSERT) selections are independent.
	 * Passing null for $data_tables keeps the legacy behaviour where every
	 * structure table also includes its data.
	 *
	 * @param string[]      $tables      Validated table names whose structure is dumped.
	 * @param callable      $emit        Chunk writer.
	 * @param string[]|null $data_tables Validated table names whose data is dumped. Null uses $tables.
	 * @param bool          $anonymize   Whether to mask personal information and email addresses in string data.
	 * @throws RuntimeException When a query fails.
	 */
	public static function stream_sql( $tables, callable $emit, $data_tables = null, $anonymize = false ) {
		global $wpdb;

		$structure_tables = array_values( array_unique( array_map( 'strval', (array) $tables ) ) );
		$data_tables      = null === $data_tables ? $structure_tables : array_values( array_unique( array_map( 'strval', (array) $data_tables ) ) );
		$all_tables       = array_values( array_unique( array_merge( $structure_tables, $data_tables ) ) );
		if ( empty( $all_tables ) ) {
			throw new RuntimeException( 'ダンプするテーブルが選択されていません。' );
		}

		$database = defined( 'DB_NAME' ) ? str_replace( array( "\r", "\n" ), ' ', (string) DB_NAME ) : '';
		$emit( "-- 開発室 (kaihatsu-room) Database Dump\n" );
		$emit( '-- Generated: ' . gmdate( 'Y-m-d H:i:s' ) . " UTC\n" );
		$emit( '-- Database: ' . $database . "\n" );
		$emit( '-- Tables: ' . str_replace( array( "\r", "\n" ), ' ', implode( ', ', $all_tables ) ) . "\n" );
		$emit( '-- Structure tables: ' . str_replace( array( "\r", "\n" ), ' ', implode( ', ', $structure_tables ) ) . "\n" );
		$emit( '-- Data tables: ' . str_replace( array( "\r", "\n" ), ' ', implode( ', ', $data_tables ) ) . "\n" );
		if ( $anonymize ) {
			$emit( "-- Anonymized: personal information and email addresses masked\n" );
		}
		$anonymizer_rules = $anonymize ? DbAnonymizer::get_rules() : null;
		$emit( "\n" );
		$emit( "SET NAMES utf8mb4;\n" );
		$emit( "SET FOREIGN_KEY_CHECKS = 0;\n" );
		$emit( "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n" );

		foreach ( $all_tables as $table ) {
			if ( connection_aborted() ) {
				throw new RuntimeException( 'ダウンロードが中断されました。' );
			}

			$has_structure = in_array( $table, $structure_tables, true );
			$has_data      = in_array( $table, $data_tables, true );
			$quoted        = self::quote_identifier( $table );
			$safe_table    = str_replace( array( "\r", "\n", '`' ), array( ' ', ' ', "''" ), (string) $table );

			if ( $has_structure ) {
				$create_row = $wpdb->get_row( "SHOW CREATE TABLE {$quoted}", ARRAY_N ); // phpcs:ignore WordPress.DB
				if ( empty( $create_row[1] ) ) {
					throw new RuntimeException( sprintf( 'テーブル %s の定義を取得できませんでした。', $table ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
				}

				$emit( "\n--\n-- Table structure for table `" . $safe_table . "`\n--\n\n" );
				$emit( "DROP TABLE IF EXISTS {$quoted};\n" );
				$emit( $create_row[1] . ";\n" );
			}

			if ( ! $has_data ) {
				$emit( "\n" );
				continue;
			}

			$columns = $wpdb->get_results( "SHOW COLUMNS FROM {$quoted}", ARRAY_A ); // phpcs:ignore WordPress.DB
			if ( empty( $columns ) ) {
				throw new RuntimeException( sprintf( 'テーブル %s のカラム情報を取得できませんでした。', $table ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			}

			$column_names = array();
			$column_types = array();
			foreach ( $columns as $column ) {
				$column_names[] = isset( $column['Field'] ) ? (string) $column['Field'] : '';
				$column_types[] = isset( $column['Type'] ) ? (string) $column['Type'] : '';
			}

			$result = \mysqli_query( $wpdb->dbh, "SELECT * FROM {$quoted}", MYSQLI_USE_RESULT ); // phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_query
			if ( false === $result ) {
				throw new RuntimeException( sprintf( 'テーブル %s のデータを取得できませんでした: %s', $table, \mysqli_error( $wpdb->dbh ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped,WordPress.DB.RestrictedFunctions.mysql_mysqli_error
			}

			$emit( "\n--\n-- Data for table `" . $safe_table . "`\n--\n\n" );

			$prefix      = 'INSERT INTO ' . $quoted . ' (' . implode( ', ', array_map( array( __CLASS__, 'quote_identifier' ), $column_names ) ) . ') VALUES ';
			$batch       = '';
			$batch_rows  = 0;
			$batch_bytes = 0;

			try {
				while ( true ) {
					if ( connection_aborted() ) {
						throw new RuntimeException( 'ダウンロードが中断されました。' );
					}

					$row = \mysqli_fetch_row( $result ); // phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_fetch_row
					if ( null === $row || false === $row ) {
						if ( \mysqli_errno( $wpdb->dbh ) ) { // phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_errno
							throw new RuntimeException( sprintf( 'テーブル %s のデータ取得中にエラーが発生しました: %s', $table, \mysqli_error( $wpdb->dbh ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped,WordPress.DB.RestrictedFunctions.mysql_mysqli_error
						}
						break;
					}

					$values = array();
					foreach ( $row as $index => $value ) {
						$type     = isset( $column_types[ $index ] ) ? $column_types[ $index ] : '';
						$values[] = self::format_value( $wpdb, $value, $type, $anonymize, $anonymizer_rules );
					}
					$tuple     = '(' . implode( ', ', $values ) . ')';
					$tuple_len = strlen( $tuple );

					if ( $batch_rows > 0 && ( $batch_rows >= 100 || $batch_bytes + $tuple_len + 1 > 524288 ) ) {
						$emit( $prefix . $batch . ";\n" );
						$batch       = '';
						$batch_rows  = 0;
						$batch_bytes = 0;
					}

					$batch .= ( $batch_rows > 0 ? ',' : '' ) . $tuple;
					++$batch_rows;
					$batch_bytes += $tuple_len + ( $batch_rows > 1 ? 1 : 0 );
				}

				if ( $batch_rows > 0 ) {
					$emit( $prefix . $batch . ";\n" );
				}
			} finally {
				\mysqli_free_result( $result ); // phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_free_result
			}

			$emit( "\n" );
		}

		$emit( "SET FOREIGN_KEY_CHECKS = 1;\n" );
	}

	/**
	 * Format one database value as an SQL literal.
	 *
	 * @param \wpdb      $wpdb  WordPress database object.
	 * @param mixed      $value Column value.
	 * @param string     $type      MySQL column type.
	 * @param bool       $anonymize        Whether to mask personal information and email addresses.
	 * @param array|null $anonymizer_rules Optional preloaded anonymization rules.
	 * @return string
	 */
	private static function format_value( $wpdb, $value, $type, $anonymize = false, $anonymizer_rules = null ) {
		if ( null === $value ) {
			return 'NULL';
		}

		$value      = (string) $value;
		$type_lower = strtolower( trim( (string) $type ) );

		if ( 0 === strpos( $type_lower, 'bit' ) ) {
			if ( is_numeric( $value ) ) {
				return (string) (int) $value;
			}
			return '' === $value ? "''" : '0x' . bin2hex( $value );
		}

		$is_binary = false !== strpos( $type_lower, 'blob' )
			|| false !== strpos( $type_lower, 'binary' );

		if ( $is_binary ) {
			return '' === $value ? "''" : '0x' . bin2hex( $value );
		}

		if ( preg_match( '/^(tinyint|smallint|mediumint|int|bigint|decimal|numeric|float|double|real|year)\b/', $type_lower ) && is_numeric( $value ) ) {
			return $value;
		}
		if ( $anonymize ) {
			$value = DbAnonymizer::sanitize_value( $value, $anonymizer_rules );
		}

		return "'" . $wpdb->_real_escape( $value ) . "'";
	}

	/**
	 * Quote a MySQL identifier.
	 *
	 * @param string $identifier Identifier.
	 * @return string
	 */
	private static function quote_identifier( $identifier ) {
		return '`' . str_replace( '`', '``', (string) $identifier ) . '`';
	}
}
