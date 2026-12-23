<?php
/**
 * Database restore helpers.
 *
 * Validates an uploaded SQL dump (optionally inside a ZIP archive) against
 * temporary scratch tables before dropping and recreating the target tables.
 * Uses pure-PHP ZipReader so neither ZipArchive nor Phar is required.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Database;

use KaihatsuRoom\Support\ZipReader;

use mysqli_sql_exception;
use RuntimeException;
use Throwable;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Database restore validation and import.
 */
class DbRestore {

	/**
	 * Whether the restore feature is available.
	 *
	 * @return bool
	 */
	public static function is_supported() {
		return DbDump::is_supported();
	}

	/**
	 * Restore an uploaded .sql or .zip file.
	 *
	 * @param string             $path     Uploaded temporary file path.
	 * @param string             $filename Original filename (used only for the extension).
	 * @param array<string,bool> $options  Options: anonymize, backup.
	 * @return array|WP_Error
	 */
	public static function restore_upload( $path, $filename = '', $options = array() ) {
		$path = (string) $path;
		if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			return new WP_Error( 'restore_file_missing', 'リストア用のファイルが見つかりません。' );
		}
		if ( ! self::is_supported() ) {
			return new WP_Error( 'restore_unsupported', 'この環境では DB リストアに必要な mysqli 機能を利用できません。' );
		}
		$size = (int) filesize( $path );
		if ( $size <= 0 ) {
			return new WP_Error( 'restore_empty_file', 'ファイルが空です。' );
		}

		$extension = strtolower( pathinfo( (string) $filename, PATHINFO_EXTENSION ) );
		if ( 'sql' === $extension ) {
			return self::restore_sql_file( $path, $options );
		}
		if ( 'zip' !== $extension ) {
			return new WP_Error( 'restore_invalid_type', 'リストアには .sql または .zip ファイルを指定してください。' );
		}

		$tmp   = '';
		$error = null;
		try {
			$extracted = self::extract_sql_from_zip( $path );
			if ( is_wp_error( $extracted ) ) {
				return $extracted;
			}
			$tmp    = $extracted;
			$result = self::restore_sql_file( $tmp, $options );
			if ( is_wp_error( $result ) ) {
				$error = $result;
			} else {
				$result['source'] = 'zip';
				return $result;
			}
		} finally {
			if ( '' !== $tmp && file_exists( $tmp ) ) {
				@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
			}
		}
		return $error;
	}

	/**
	 * Validate an uploaded .sql or .zip file without modifying any tables.
	 *
	 * Runs the same static audit and scratch-table execution check as restore,
	 * but never drops or imports into the real target tables.
	 *
	 * @param string $path     Uploaded or stored file path.
	 * @param string $filename Original filename (used only for the extension).
	 * @return array|WP_Error
	 */
	public static function validate_upload( $path, $filename = '' ) {
		$path = (string) $path;
		if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			return new WP_Error( 'restore_file_missing', 'チェック用のファイルが見つかりません。' );
		}
		if ( ! self::is_supported() ) {
			return new WP_Error( 'restore_unsupported', 'この環境では DB リストアに必要な mysqli 機能を利用できません。' );
		}
		$size = (int) filesize( $path );
		if ( $size <= 0 ) {
			return new WP_Error( 'restore_empty_file', 'ファイルが空です。' );
		}

		$extension = strtolower( pathinfo( (string) $filename, PATHINFO_EXTENSION ) );
		if ( 'sql' === $extension ) {
			return self::validate_sql_file( $path );
		}
		if ( 'zip' !== $extension ) {
			return new WP_Error( 'restore_invalid_type', 'チェックには .sql または .zip ファイルを指定してください。' );
		}

		$tmp   = '';
		$error = null;
		try {
			$extracted = self::extract_sql_from_zip( $path );
			if ( is_wp_error( $extracted ) ) {
				return $extracted;
			}
			$tmp    = $extracted;
			$result = self::validate_sql_file( $tmp );
			if ( is_wp_error( $result ) ) {
				$error = $result;
			} else {
				$result['source'] = 'zip';
				return $result;
			}
		} finally {
			if ( '' !== $tmp && file_exists( $tmp ) ) {
				@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
			}
		}
		return $error;
	}

	/**
	 * Validate a SQL file without dropping or importing any tables.
	 *
	 * @param string $sql_path SQL file path.
	 * @return array|WP_Error
	 */
	public static function validate_sql_file( $sql_path ) {
		$sql_path = (string) $sql_path;
		if ( '' === $sql_path || ! is_file( $sql_path ) || ! is_readable( $sql_path ) ) {
			return new WP_Error( 'restore_file_missing', 'SQL ファイルが見つかりません。' );
		}
		if ( ! self::is_supported() ) {
			return new WP_Error( 'restore_unsupported', 'この環境では DB リストアに必要な mysqli 機能を利用できません。' );
		}
		$size = (int) filesize( $sql_path );
		if ( $size <= 0 ) {
			return new WP_Error( 'restore_empty_file', 'SQL ファイルが空です。' );
		}

		$meta = self::analyze_file( $sql_path );
		if ( is_wp_error( $meta ) ) {
			return $meta;
		}

		global $wpdb;
		$dbh = $wpdb->dbh;
		if ( ! $dbh instanceof \mysqli ) {
			return new WP_Error( 'restore_unsupported', 'この環境では DB リストアに必要な mysqli 機能を利用できません。' );
		}

		$validation = self::validate_on_scratch_tables( $dbh, $sql_path, $meta );
		if ( is_wp_error( $validation ) ) {
			return $validation;
		}

		return array(
			'tables'        => $meta['create'],
			'insert_tables' => $meta['insert'],
			'statements'    => $meta['statements'],
			'bytes'         => $meta['bytes'],
			'source'        => 'sql',
		);
	}

	/**
	 * Extract the single .sql entry from a ZIP archive into a temp file.
	 *
	 * @param string $zip_path ZIP file path.
	 * @return string|WP_Error Temp SQL file path.
	 */
	private static function extract_sql_from_zip( $zip_path ) {
		$reader = null;
		$tmp    = '';
		$output = null;
		try {
			$reader  = new ZipReader( $zip_path );
			$entries = $reader->get_entries();
			$matches = array();
			foreach ( $entries as $entry ) {
				$name = ltrim( str_replace( '\\', '/', (string) $entry['name'] ), '/' );
				if ( '' === $name || 0 === strpos( $name, '__MACOSX/' ) || 0 === strpos( basename( $name ), '._' ) ) {
					continue;
				}
				if ( ! empty( $entry['is_dir'] ) ) {
					continue;
				}
				if ( strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) ) !== 'sql' ) {
					continue;
				}
				if ( ! empty( $entry['is_symlink'] ) ) {
					return new WP_Error( 'restore_zip_symlink', 'ZIP 内の SQL エントリにシンボリックリンクは使用できません。' );
				}
				$matches[] = $entry;
			}

			if ( empty( $matches ) ) {
				return new WP_Error( 'restore_zip_no_sql', 'ZIP 内に .sql ファイルが見つかりません。' );
			}
			if ( count( $matches ) > 1 ) {
				return new WP_Error( 'restore_zip_multiple_sql', 'ZIP 内の .sql ファイルは 1 つだけにしてください。' );
			}

			$entry = $matches[0];

			$tmp = tempnam( get_temp_dir(), 'ddk-restore-' );
			if ( false === $tmp || '' === $tmp ) {
				return new WP_Error( 'restore_temp_failed', '一時ファイルを作成できませんでした。' );
			}
			$output = fopen( $tmp, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
			if ( false === $output ) {
				return new WP_Error( 'restore_temp_failed', '一時ファイルを作成できませんでした。' );
			}
			$reader->copy_entry( $entry, $output );
			fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			$output = null;
			$reader->close();
			$reader = null;
			return $tmp;
		} catch ( RuntimeException $e ) {
			if ( is_resource( $output ) ) {
				fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			}
			if ( '' !== $tmp && file_exists( $tmp ) ) {
				@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
			}
			return new WP_Error( 'restore_zip_invalid', 'ZIP を読み込めませんでした: ' . $e->getMessage() );
		} finally {
			if ( $reader instanceof ZipReader ) {
				$reader->close();
			}
		}
	}

	/**
	 * Validate and restore a SQL file.
	 *
	 * The SQL is parsed twice before touching the database: first for a static
	 * statement/table audit, then to execute it against scratch tables in the
	 * same database. Only after validation succeeds are the target tables
	 * dropped and the real import executed.
	 *
	 * @param string $sql_path SQL file path.
	 * @param array  $options  Options: anonymize (bool), backup (bool, default true).
	 * @return array|WP_Error
	 */
	public static function restore_sql_file( $sql_path, $options = array() ) {
		$options  = array_merge(
			array(
				'anonymize' => false,
				'backup'    => true,
			),
			is_array( $options ) ? $options : array()
		);
		$sql_path = (string) $sql_path;
		if ( '' === $sql_path || ! is_file( $sql_path ) || ! is_readable( $sql_path ) ) {
			return new WP_Error( 'restore_file_missing', 'SQL ファイルが見つかりません。' );
		}
		if ( ! self::is_supported() ) {
			return new WP_Error( 'restore_unsupported', 'この環境では DB リストアに必要な mysqli 機能を利用できません。' );
		}
		$size = (int) filesize( $sql_path );
		if ( $size <= 0 ) {
			return new WP_Error( 'restore_empty_file', 'SQL ファイルが空です。' );
		}

		$work_path = $sql_path;
		$anon_tmp  = '';
		if ( ! empty( $options['anonymize'] ) ) {
			$sanitized = DbAnonymizer::sanitize_sql_file( $sql_path );
			if ( is_wp_error( $sanitized ) ) {
				return $sanitized;
			}
			$anon_tmp  = $sanitized;
			$work_path = $anon_tmp;
		}

		try {
			global $wpdb;
			$dbh = $wpdb->dbh;
			if ( ! $dbh instanceof \mysqli ) {
				return new WP_Error( 'restore_unsupported', 'この環境では DB リストアに必要な mysqli 機能を利用できません。' );
			}

			$meta = self::analyze_and_validate_on_scratch_tables( $dbh, $work_path );
			if ( is_wp_error( $meta ) ) {
				return $meta;
			}

			$backup = null;
			if ( ! empty( $options['backup'] ) ) {
				$backup = self::create_pre_restore_backup();
				if ( is_wp_error( $backup ) ) {
					return $backup;
				}
			}

			$result = self::import_sql( $dbh, $work_path, $meta );
			if ( is_array( $result ) ) {
				$result['backup']     = $backup;
				$result['anonymized'] = ! empty( $options['anonymize'] );
			}
			return $result;
		} finally {
			if ( '' !== $anon_tmp && file_exists( $anon_tmp ) ) {
				@unlink( $anon_tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
			}
		}
	}

	/**
	 * Create a full database backup before dropping and importing restore tables.
	 *
	 * @return array|WP_Error Backup archive info.
	 */
	private static function create_pre_restore_backup() {
		if ( ! DbDump::is_supported() ) {
			return new WP_Error( 'restore_backup_failed', 'リストア前のバックアップに必要な mysqli 機能を利用できません。' );
		}
		$tables = DbDump::get_tables();
		if ( empty( $tables ) ) {
			return new WP_Error( 'restore_backup_failed', 'リストア前のバックアップ対象テーブルがありません。' );
		}
		$name = 'pre-restore-' . wp_date( 'Ymd-His' ) . '.zip';
		try {
			return DbDump::create_archive( $tables, $name, $tables, false );
		} catch ( \Throwable $e ) {
			return new WP_Error( 'restore_backup_failed', 'リストア前のバックアップ作成に失敗しました: ' . $e->getMessage() );
		}
	}

	/**
	 * Static audit of all statements in a SQL file.
	 *
	 * @param string $sql_path SQL file path.
	 * @return array|WP_Error
	 */
	private static function analyze_file( $sql_path ) {
		$create = array();
		$drop   = array();
		$insert = array();
		$count  = 0;
		$bytes  = 0;

		try {
			foreach ( self::read_statements( $sql_path ) as $statement ) {
				++$count;
				$bytes += strlen( $statement['sql'] );
				$kind   = self::classify_statement( $statement['sql'], $statement['line'] );
				if ( is_wp_error( $kind ) ) {
					return $kind;
				}
				if ( 'set' === $kind['type'] ) {
					continue;
				}
				$table = $kind['table'];
				if ( 'create' === $kind['type'] ) {
					if ( isset( $create[ $table ] ) ) {
						return new WP_Error( 'restore_duplicate_table', sprintf( '同じテーブルの CREATE TABLE が複数あります（%d 行目）: %s', $statement['line'], $table ) );
					}
					$create[ $table ] = true;
				} elseif ( 'drop' === $kind['type'] ) {
					$drop[ $table ] = true;
				} elseif ( 'insert' === $kind['type'] ) {
					$insert[ $table ] = true;
				}
			}
		} catch ( RuntimeException $e ) {
			return new WP_Error( 'restore_invalid_sql', $e->getMessage() );
		}

		if ( $count < 1 ) {
			return new WP_Error( 'restore_empty', '復元できる SQL ステートメントが見つかりません。' );
		}

		foreach ( array_keys( $drop ) as $table ) {
			if ( ! isset( $create[ $table ] ) ) {
				return new WP_Error( 'restore_drop_without_create', sprintf( 'CREATE TABLE を含まないテーブルは DROP できません: %s', $table ) );
			}
		}

		if ( empty( $create ) && empty( $insert ) ) {
			return new WP_Error( 'restore_empty', '復元できる SQL ステートメントが見つかりません。' );
		}

		$existing = DbDump::get_tables();
		foreach ( array_keys( $insert ) as $table ) {
			if ( ! isset( $create[ $table ] ) && ! in_array( $table, $existing, true ) ) {
				return new WP_Error( 'restore_unknown_table', sprintf( 'INSERT 先のテーブルが存在しません: %s', $table ) );
			}
		}

		return array(
			'create'     => array_keys( $create ),
			'drop'       => array_keys( $drop ),
			'insert'     => array_keys( $insert ),
			'statements' => $count,
			'bytes'      => $bytes,
		);
	}

	/**
	 * Run the static audit and scratch-table validation in one SQL pass.
	 *
	 * Original tables are never touched during this phase. Scratch tables are
	 * always removed and session settings restored in the finally block.
	 *
	 * @param \mysqli $dbh      Database connection.
	 * @param string  $sql_path SQL file path.
	 * @return array|WP_Error Analysis metadata on success.
	 */
	private static function analyze_and_validate_on_scratch_tables( $dbh, $sql_path ) {
		$state       = self::get_session_state( $dbh );
		$prefix      = 'ddk_rst_' . strtolower( wp_generate_password( 8, false ) ) . '_';
		$scratch     = array();
		$counter     = 0;
		$create      = array();
		$drop        = array();
		$insert      = array();
		$count       = 0;
		$bytes       = 0;
		$current_line = 0;
		$existing    = null;

		try {
			self::run_query( $dbh, 'SET SESSION FOREIGN_KEY_CHECKS = 0' );
			try {
				foreach ( self::read_statements( $sql_path ) as $statement ) {
					$current_line = (int) $statement['line'];
					++$count;
					$bytes += strlen( $statement['sql'] );
					$kind   = self::classify_statement( $statement['sql'], $statement['line'] );
					if ( is_wp_error( $kind ) ) {
						return $kind;
					}
					if ( 'set' === $kind['type'] ) {
						$error = self::run_validation_query( $dbh, $statement['sql'], $current_line );
						if ( is_wp_error( $error ) ) {
							return $error;
						}
						continue;
					}
					if ( 'drop' === $kind['type'] ) {
						$drop[ $kind['table'] ] = true;
						continue;
					}
					$table = $kind['table'];
					if ( 'create' === $kind['type'] ) {
						if ( isset( $create[ $table ] ) ) {
							return new WP_Error( 'restore_duplicate_table', sprintf( '同じテーブルの CREATE TABLE が複数あります（%d 行目）: %s', $statement['line'], $table ) );
						}
						$create[ $table ] = true;
						if ( ! isset( $scratch[ $table ] ) ) {
							$scratch[ $table ] = $prefix . (string) ++$counter;
						}
						$rewritten = self::rewrite_create_table( $statement['sql'], $scratch[ $table ] );
						if ( null === $rewritten ) {
							return new WP_Error( 'restore_validation_failed', sprintf( 'SQL の検証用書き換えに失敗しました（%d 行目）', $current_line ) );
						}
						$error = self::run_validation_query( $dbh, $rewritten, $current_line );
						if ( is_wp_error( $error ) ) {
							return $error;
						}
						continue;
					}

					$insert[ $table ] = true;
					if ( ! isset( $scratch[ $table ] ) ) {
						if ( null === $existing ) {
							$existing = DbDump::get_tables();
						}
						if ( ! in_array( $table, $existing, true ) ) {
							return new WP_Error( 'restore_unknown_table', sprintf( 'INSERT 先のテーブルが存在しません: %s', $table ) );
						}
						$scratch[ $table ] = $prefix . (string) ++$counter;
						$error             = self::run_validation_query(
							$dbh,
							'CREATE TABLE ' . self::quote_identifier( $scratch[ $table ] ) . ' LIKE ' . self::quote_identifier( $table ),
							$current_line
						);
						if ( is_wp_error( $error ) ) {
							return $error;
						}
					}
					$rewritten = self::rewrite_insert_table( $statement['sql'], $scratch[ $table ] );
					if ( null === $rewritten ) {
						return new WP_Error( 'restore_validation_failed', sprintf( 'SQL の検証用書き換えに失敗しました（%d 行目）', $current_line ) );
					}
					$error = self::run_validation_query( $dbh, $rewritten, $current_line );
					if ( is_wp_error( $error ) ) {
						return $error;
					}
				}
			} catch ( RuntimeException $e ) {
				return new WP_Error( 'restore_invalid_sql', $e->getMessage() );
			}
		} finally {
			try {
				self::run_query( $dbh, 'SET SESSION FOREIGN_KEY_CHECKS = 0' );
				foreach ( $scratch as $scratch_table ) {
					self::run_query( $dbh, 'DROP TABLE IF EXISTS ' . self::quote_identifier( $scratch_table ) );
				}
			} catch ( RuntimeException $e ) {
				unset( $e );
			}
			self::restore_session_state( $dbh, $state );
		}

		if ( $count < 1 ) {
			return new WP_Error( 'restore_empty', '復元できる SQL ステートメントが見つかりません。' );
		}
		foreach ( array_keys( $drop ) as $table ) {
			if ( ! isset( $create[ $table ] ) ) {
				return new WP_Error( 'restore_drop_without_create', sprintf( 'CREATE TABLE を含まないテーブルは DROP できません: %s', $table ) );
			}
		}
		if ( empty( $create ) && empty( $insert ) ) {
			return new WP_Error( 'restore_empty', '復元できる SQL ステートメントが見つかりません。' );
		}

		return array(
			'create'     => array_keys( $create ),
			'drop'       => array_keys( $drop ),
			'insert'     => array_keys( $insert ),
			'statements' => $count,
			'bytes'      => $bytes,
		);
	}

	/**
	 * Run one validation query and wrap failures with the current line number.
	 *
	 * @param \mysqli $dbh  Database connection.
	 * @param string  $sql  SQL statement.
	 * @param int     $line Source line number.
	 * @return true|WP_Error
	 */
	private static function run_validation_query( $dbh, $sql, $line ) {
		try {
			self::run_query( $dbh, $sql );
		} catch ( RuntimeException $e ) {
			return new WP_Error( 'restore_validation_failed', sprintf( 'SQL の検証でエラーが発生しました（%d 行目付近）: %s', $line, $e->getMessage() ) );
		}
		return true;
	}

	/**
	 * Validate a SQL file by executing it against scratch tables.
	 *
	 * Original tables are never touched during this phase. Scratch tables are
	 * always removed and session settings restored in the finally block.
	 *
	 * @param \mysqli $dbh      Database connection.
	 * @param string  $sql_path SQL file path.
	 * @param array   $meta     Analysis metadata.
	 * @return true|WP_Error
	 */
	private static function validate_on_scratch_tables( $dbh, $sql_path, $meta ) {
		$state   = self::get_session_state( $dbh );
		$prefix  = 'ddk_rst_' . strtolower( wp_generate_password( 8, false ) ) . '_';
		$scratch = array();
		$counter = 0;
		foreach ( $meta['create'] as $table ) {
			$scratch[ $table ] = $prefix . (string) ++$counter;
		}
		foreach ( $meta['insert'] as $table ) {
			if ( ! isset( $scratch[ $table ] ) ) {
				$scratch[ $table ] = $prefix . (string) ++$counter;
			}
		}

		$current_line = 0;
		try {
			self::run_query( $dbh, 'SET SESSION FOREIGN_KEY_CHECKS = 0' );

			foreach ( $meta['insert'] as $table ) {
				if ( in_array( $table, $meta['create'], true ) ) {
					continue;
				}
				$scratch_for = $scratch[ $table ];
				self::run_query( $dbh, 'CREATE TABLE ' . self::quote_identifier( $scratch_for ) . ' LIKE ' . self::quote_identifier( $table ) );
			}

			foreach ( self::read_statements( $sql_path ) as $statement ) {
				$current_line = (int) $statement['line'];
				$kind         = self::classify_statement( $statement['sql'], $statement['line'] );
				if ( is_wp_error( $kind ) ) {
					return $kind;
				}
				if ( 'set' === $kind['type'] ) {
					self::run_query( $dbh, $statement['sql'] );
					continue;
				}
				if ( 'drop' === $kind['type'] ) {
					continue;
				}
				$table = $kind['table'];
				if ( ! isset( $scratch[ $table ] ) ) {
					return new WP_Error( 'restore_validation_failed', sprintf( '検証対象外のテーブルが指定されました（%d 行目）: %s', $current_line, $table ) );
				}
				$rewritten = 'create' === $kind['type']
					? self::rewrite_create_table( $statement['sql'], $scratch[ $table ] )
					: self::rewrite_insert_table( $statement['sql'], $scratch[ $table ] );
				if ( null === $rewritten ) {
					return new WP_Error( 'restore_validation_failed', sprintf( 'SQL の検証用書き換えに失敗しました（%d 行目）', $current_line ) );
				}
				self::run_query( $dbh, $rewritten );
			}
		} catch ( RuntimeException $e ) {
			return new WP_Error( 'restore_validation_failed', sprintf( 'SQL の検証でエラーが発生しました（%d 行目付近）: %s', $current_line, $e->getMessage() ) );
		} finally {
			try {
				self::run_query( $dbh, 'SET SESSION FOREIGN_KEY_CHECKS = 0' );
				foreach ( $scratch as $scratch_table ) {
					self::run_query( $dbh, 'DROP TABLE IF EXISTS ' . self::quote_identifier( $scratch_table ) );
				}
			} catch ( RuntimeException $e ) {
				unset( $e );
			}
			self::restore_session_state( $dbh, $state );
		}

		return true;
	}

	/**
	 * Drop target tables and import the validated SQL file.
	 *
	 * @param \mysqli $dbh      Database connection.
	 * @param string  $sql_path SQL file path.
	 * @param array   $meta     Analysis metadata.
	 * @return array|WP_Error
	 */
	private static function import_sql( $dbh, $sql_path, $meta ) {
		$state        = self::get_session_state( $dbh );
		$dropped      = array();
		$executed     = 0;
		$inserted     = 0;
		$current_line = 0;

		try {
			self::run_query( $dbh, 'SET SESSION FOREIGN_KEY_CHECKS = 0' );

			foreach ( $meta['create'] as $table ) {
				self::run_query( $dbh, 'DROP TABLE IF EXISTS ' . self::quote_identifier( $table ) );
				$dropped[] = $table;
			}

			foreach ( self::read_statements( $sql_path ) as $statement ) {
				$current_line = (int) $statement['line'];
				$kind         = self::classify_statement( $statement['sql'], $statement['line'] );
				if ( is_wp_error( $kind ) ) {
					return $kind;
				}
				if ( 'drop' === $kind['type'] ) {
					continue;
				}
				self::run_query( $dbh, $statement['sql'] );
				++$executed;
				if ( 'insert' === $kind['type'] ) {
					$inserted += max( 0, (int) \mysqli_affected_rows( $dbh ) ); // phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_affected_rows
				}
			}
		} catch ( RuntimeException $e ) {
			return new WP_Error( 'restore_execute_failed', sprintf( 'インポート中にエラーが発生しました（%d 行目付近）: %s', $current_line, $e->getMessage() ) );
		} finally {
			self::restore_session_state( $dbh, $state );
		}

		return array(
			'tables'     => $meta['create'],
			'dropped'    => $dropped,
			'statements' => $executed,
			'inserted'   => $inserted,
			'bytes'      => $meta['bytes'],
			'source'     => 'sql',
		);
	}

	/**
	 * Stream SQL statements from a file.
	 *
	 * Handles single/double quoted strings, backtick identifiers, line comments
	 * and block comments. Conditional comments (/*! ... *\/) are rejected.
	 *
	 * @param string $path SQL file path.
	 * @return \Generator<int, array{sql:string,line:int}>
	 * @throws RuntimeException When the file cannot be read or contains an unterminated construct.
	 */
	private static function read_statements( $path ) {
		$handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( false === $handle ) {
			throw new RuntimeException( 'SQL ファイルを開けませんでした。' );
		}

		$current    = '';
		$start_line = 0;
		$line_no    = 0;
		$quote      = '';
		$in_block   = false;

		try {
			while ( ! feof( $handle ) ) {
				$line = fgets( $handle );
				if ( false === $line ) {
					break;
				}
				++$line_no;
				$length = strlen( $line );

				for ( $i = 0; $i < $length; $i++ ) {
					$char = $line[ $i ];

					if ( $in_block ) {
						if ( '*' === $char && $i + 1 < $length && '/' === $line[ $i + 1 ] ) {
							$in_block = false;
							++$i;
						}
						continue;
					}

					if ( '' !== $quote ) {
						$current .= $char;
						if ( "'" === $quote || '"' === $quote ) {
							if ( '\\' === $char ) {
								if ( $i + 1 < $length ) {
									$current .= $line[ ++$i ];
								}
								continue;
							}
							if ( $char === $quote ) {
								if ( $i + 1 < $length && $line[ $i + 1 ] === $quote ) {
									$current .= $line[ ++$i ];
									continue;
								}
								$quote = '';
							}
						} elseif ( '`' === $quote && '`' === $char ) {
							if ( $i + 1 < $length && '`' === $line[ $i + 1 ] ) {
								$current .= $line[ ++$i ];
								continue;
							}
							$quote = '';
						}
						continue;
					}

					if ( "'" === $char || '"' === $char || '`' === $char ) {
						if ( 0 === $start_line ) {
							$start_line = $line_no;
						}
						$quote    = $char;
						$current .= $char;
						continue;
					}

					// Line comment: -- followed by whitespace/control or end of line.
					if ( '-' === $char && $i + 1 < $length && '-' === $line[ $i + 1 ] ) {
						$after = $i + 2 < $length ? $line[ $i + 2 ] : '';
						if ( '' === $after || ctype_space( $after ) || ord( $after ) < 32 ) {
							break;
						}
					}

					// Hash line comment.
					if ( '#' === $char ) {
						break;
					}

					// Block comment.
					if ( '/' === $char && $i + 1 < $length && '*' === $line[ $i + 1 ] ) {
						$next = $i + 2 < $length ? $line[ $i + 2 ] : '';
						if ( '!' === $next || '+' === $next ) {
							throw new RuntimeException( sprintf( '条件付きコメントはサポートしていません（%d 行目）。', $line_no ) );
						}
						$in_block = true;
						++$i;
						$current .= ' ';
						continue;
					}

					if ( ';' === $char ) {
						$trimmed = trim( $current );
						if ( '' !== $trimmed ) {
							yield array(
								'sql'  => $trimmed,
								'line' => 0 === $start_line ? $line_no : $start_line,
							);
						}
						$current    = '';
						$start_line = 0;
						continue;
					}

					if ( '' === $start_line && ! ctype_space( $char ) ) {
						$start_line = $line_no;
					}
					$current .= $char;
				}
			}

			if ( $in_block ) {
				throw new RuntimeException( 'ブロックコメントが閉じられていません。' );
			}
			if ( '' !== $quote ) {
				throw new RuntimeException( sprintf( '引用符が閉じられていません（%d 行目付近）。', 0 === $start_line ? $line_no : $start_line ) );
			}
			$trimmed = trim( $current );
			if ( '' !== $trimmed ) {
				yield array(
					'sql'  => $trimmed,
					'line' => 0 === $start_line ? $line_no : $start_line,
				);
			}
		} finally {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
	}

	/**
	 * Classify one SQL statement.
	 *
	 * Only SET (limited variables), DROP TABLE, CREATE TABLE and INSERT are
	 * allowed. Unknown or dangerous statements are rejected before validation.
	 *
	 * @param string $sql  Statement SQL.
	 * @param int    $line Line number.
	 * @return array|WP_Error
	 */
	private static function classify_statement( $sql, $line ) {
		$sql = trim( (string) $sql );
		if ( '' === $sql ) {
			return new WP_Error( 'restore_empty', '空の SQL ステートメントがあります。' );
		}

		if ( preg_match( '/^SET\s+(?:NAMES\s+[A-Za-z0-9_]+|(?:FOREIGN_KEY_CHECKS|UNIQUE_CHECKS|SQL_MODE|AUTOCOMMIT|SQL_NOTES)\s*=\s*(?:\'[^\']*\'|"[^"]*"|[A-Za-z0-9_.,-]+)|(?:CHARACTER_SET_CLIENT|CHARACTER_SET_RESULTS|COLLATION_CONNECTION)\s*=\s*[A-Za-z0-9_]+)\s*$/is', $sql ) ) {
			return array(
				'type' => 'set',
				'sql'  => $sql,
			);
		}

		if ( preg_match( '/^DROP\s+TABLE\s+(?:IF\s+EXISTS\s+)?(`(?:``|[^`])+`|[A-Za-z0-9_$]+)\s*$/is', $sql, $matches ) ) {
			$table = self::parse_table_identifier( $matches[1] );
			if ( null === $table ) {
				return new WP_Error( 'restore_invalid_table', sprintf( 'テーブル名が不正です（%d 行目）。', $line ) );
			}
			return array(
				'type'  => 'drop',
				'table' => $table,
				'sql'   => $sql,
			);
		}

		if ( preg_match( '/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?(`(?:``|[^`])+`|[A-Za-z0-9_$]+)\s*\(/is', $sql, $matches ) ) {
			$table = self::parse_table_identifier( $matches[1] );
			if ( null === $table ) {
				return new WP_Error( 'restore_invalid_table', sprintf( 'テーブル名が不正です（%d 行目）。', $line ) );
			}
			return array(
				'type'  => 'create',
				'table' => $table,
				'sql'   => $sql,
			);
		}

		if ( preg_match( '/^INSERT\s+INTO\s+(`(?:``|[^`])+`|[A-Za-z0-9_$]+)(?=\s|\(|$)/is', $sql, $matches ) ) {
			$table = self::parse_table_identifier( $matches[1] );
			if ( null === $table ) {
				return new WP_Error( 'restore_invalid_table', sprintf( 'テーブル名が不正です（%d 行目）。', $line ) );
			}
			return array(
				'type'  => 'insert',
				'table' => $table,
				'sql'   => $sql,
			);
		}

		/* translators: 1: line number, 2: SQL excerpt. */
		return new WP_Error( 'restore_unsupported_statement', sprintf( 'サポートされていない SQL ステートメントです（%d 行目）: %s', $line, self::excerpt( $sql ) ) );
	}

	/**
	 * Parse a quoted or unquoted table identifier.
	 *
	 * @param string $raw Raw token.
	 * @return string|null
	 */
	private static function parse_table_identifier( $raw ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return null;
		}
		if ( '`' === $raw[0] && '`' === substr( $raw, -1 ) && strlen( $raw ) >= 2 ) {
			$raw = str_replace( '``', '`', substr( $raw, 1, -1 ) );
		}
		if ( '' === $raw || false !== strpos( $raw, "\0" ) || strlen( $raw ) > 64 ) {
			return null;
		}
		return $raw;
	}

	/**
	 * Short SQL excerpt for error messages.
	 *
	 * @param string $sql SQL.
	 * @return string
	 */
	private static function excerpt( $sql ) {
		$sql = preg_replace( '/\s+/', ' ', trim( (string) $sql ) );
		return mb_strlen( $sql, 'UTF-8' ) > 80 ? mb_substr( $sql, 0, 80, 'UTF-8' ) . '…' : $sql;
	}

	/**
	 * Rewrite CREATE TABLE target to a scratch table name.
	 *
	 * @param string $sql      SQL.
	 * @param string $scratch  Scratch table name.
	 * @return string|null
	 */
	private static function rewrite_create_table( $sql, $scratch ) {
		$result = preg_replace_callback(
			'/^(\s*CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?)(`(?:``|[^`])+`|[A-Za-z0-9_$]+)/i',
			static function ( $matches ) use ( $scratch ) {
				return $matches[1] . self::quote_identifier( $scratch );
			},
			(string) $sql,
			1
		);
		return is_string( $result ) ? $result : null;
	}

	/**
	 * Rewrite INSERT INTO target to a scratch table name.
	 *
	 * @param string $sql     SQL.
	 * @param string $scratch Scratch table name.
	 * @return string|null
	 */
	private static function rewrite_insert_table( $sql, $scratch ) {
		$result = preg_replace_callback(
			'/^(\s*INSERT\s+INTO\s+)(`(?:``|[^`])+`|[A-Za-z0-9_$]+)/i',
			static function ( $matches ) use ( $scratch ) {
				return $matches[1] . self::quote_identifier( $scratch );
			},
			(string) $sql,
			1
		);
		return is_string( $result ) ? $result : null;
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

	/**
	 * Run one SQL statement through mysqli and throw on error.
	 *
	 * @param \mysqli $dbh Database connection.
	 * @param string  $sql SQL.
	 * @throws RuntimeException On query failure.
	 */
	private static function run_query( $dbh, $sql ) {
		try {
			$result = \mysqli_query( $dbh, $sql ); // phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_query
		} catch ( mysqli_sql_exception $e ) {
			throw new RuntimeException( $e->getMessage() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal validation error detail.
		}
		if ( false === $result ) {
			$error = \mysqli_error( $dbh ); // phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_error
			throw new RuntimeException( '' !== $error ? $error : 'クエリの実行に失敗しました。' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal validation error detail.
		}
		if ( $result instanceof \mysqli_result ) {
			\mysqli_free_result( $result ); // phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_free_result
		}
	}

	/**
	 * Read relevant session SQL settings.
	 *
	 * @param \mysqli $dbh Database connection.
	 * @return array
	 */
	private static function get_session_state( $dbh ) {
		$state = array(
			'sql_mode' => '',
			'fk'       => 1,
			'uq'       => 1,
			'ac'       => 1,
			'charset'  => '',
		);
		try {
			$result = \mysqli_query( $dbh, 'SELECT @@SESSION.sql_mode AS sql_mode, @@SESSION.foreign_key_checks AS fk, @@SESSION.unique_checks AS uq, @@SESSION.autocommit AS ac' ); // phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_query
			if ( $result instanceof \mysqli_result ) {
				$row = \mysqli_fetch_assoc( $result ); // phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_fetch_assoc
				\mysqli_free_result( $result ); // phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_free_result
				if ( is_array( $row ) ) {
					$state['sql_mode'] = isset( $row['sql_mode'] ) ? (string) $row['sql_mode'] : '';
					$state['fk']       = isset( $row['fk'] ) ? (int) $row['fk'] : 1;
					$state['uq']       = isset( $row['uq'] ) ? (int) $row['uq'] : 1;
					$state['ac']       = isset( $row['ac'] ) ? (int) $row['ac'] : 1;
				}
			}
			$charset = \mysqli_character_set_name( $dbh ); // phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_character_set_name
			if ( is_string( $charset ) && preg_match( '/^[A-Za-z0-9_]+$/', $charset ) ) {
				$state['charset'] = $charset;
			}
		} catch ( Throwable $e ) {
			unset( $e );
		}
		return $state;
	}

	/**
	 * Restore session SQL settings changed by the dump.
	 *
	 * @param \mysqli $dbh   Database connection.
	 * @param array   $state Session state captured earlier.
	 */
	private static function restore_session_state( $dbh, $state ) {
		try {
			self::run_query( $dbh, "SET SESSION sql_mode = '" . \mysqli_real_escape_string( $dbh, (string) $state['sql_mode'] ) . "'" ); // phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_real_escape_string
			self::run_query( $dbh, 'SET SESSION foreign_key_checks = ' . ( ! empty( $state['fk'] ) ? '1' : '0' ) );
			self::run_query( $dbh, 'SET SESSION unique_checks = ' . ( ! empty( $state['uq'] ) ? '1' : '0' ) );
			self::run_query( $dbh, 'SET SESSION autocommit = ' . ( ! empty( $state['ac'] ) ? '1' : '0' ) );
			if ( ! empty( $state['charset'] ) ) {
				self::run_query( $dbh, 'SET NAMES ' . $state['charset'] );
			}
		} catch ( RuntimeException $e ) {
			unset( $e );
		}
	}
}
