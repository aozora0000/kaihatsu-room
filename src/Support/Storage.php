<?php
/**
 * Storage helpers for logs, backups and protected data directory.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Support;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Protected storage directory and tail-reading helpers.
 */
class Storage {

	const DATA_DIR = 'kaihatsu-room';

	/**
	 * Return the plugin data directory path, creating it if needed.
	 *
	 * @return string
	 */
	public static function get_dir() {
		$dir = trailingslashit( WP_CONTENT_DIR ) . self::DATA_DIR;
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		return $dir;
	}

	/**
	 * Create the data directory with protective files.
	 *
	 * @return string|false Directory path when writable, false otherwise.
	 */
	public static function ensure_dir() {
		$dir = self::get_dir();
		if ( ! is_dir( $dir ) ) {
			return false;
		}

		$htaccess = $dir . '/.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			$rules = "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n"
				. "<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n";
			@file_put_contents( $htaccess, $rules ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		$index = $dir . '/index.php';
		if ( ! file_exists( $index ) ) {
			@file_put_contents( $index, "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		return is_writable( $dir ) ? $dir : false;
	}

	/**
	 * Remove generated contents of the data directory while keeping protection files.
	 *
	 * Deletes logs, captured emails, config backup, directory backups, DB dumps,
	 * and any other entries except the top-level `.htaccess` and `index.php`.
	 *
	 * @return array{files:int,bytes:int}|WP_Error
	 */
	public static function clean_dir() {
		$dir = self::ensure_dir();
		if ( false === $dir ) {
			return new WP_Error( 'storage_clean_failed', 'データディレクトリに書き込みできません。' );
		}

		$entries = @scandir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! is_array( $entries ) ) {
			return new WP_Error( 'storage_clean_failed', 'データディレクトリを読み込めませんでした。' );
		}

		$protected = array( '.htaccess', 'index.php' );
		$deleted   = 0;
		$bytes     = 0;

		foreach ( $entries as $entry ) {
			if ( '.' === $entry || '..' === $entry || in_array( $entry, $protected, true ) ) {
				continue;
			}

			$path = $dir . '/' . $entry;
			if ( is_link( $path ) || is_file( $path ) ) {
				$size = is_file( $path ) ? (int) @filesize( $path ) : 0; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( ! @unlink( $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
					return new WP_Error( 'storage_clean_failed', sprintf( '削除できませんでした: %s', $entry ) );
				}
				++$deleted;
				$bytes += $size;
				continue;
			}

			if ( is_dir( $path ) ) {
				$result = self::remove_path( $path );
				if ( is_wp_error( $result ) ) {
					return $result;
				}
				$deleted += $result['files'];
				$bytes   += $result['bytes'];
			}
		}

		self::ensure_dir();

		return array(
			'files' => $deleted,
			'bytes' => $bytes,
		);
	}

	/**
	 * Recursively remove a file or directory.
	 *
	 * @param string $path Absolute path.
	 * @return array{files:int,bytes:int}|WP_Error
	 */
	private static function remove_path( $path ) {
		if ( is_link( $path ) || is_file( $path ) ) {
			$size = is_file( $path ) ? (int) @filesize( $path ) : 0; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( ! @unlink( $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
				return new WP_Error( 'storage_clean_failed', sprintf( '削除できませんでした: %s', basename( $path ) ) );
			}
			return array(
				'files' => 1,
				'bytes' => $size,
			);
		}

		if ( ! is_dir( $path ) ) {
			return array(
				'files' => 0,
				'bytes' => 0,
			);
		}

		$entries = @scandir( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! is_array( $entries ) ) {
			return new WP_Error( 'storage_clean_failed', sprintf( 'ディレクトリを読み込めませんでした: %s', basename( $path ) ) );
		}

		$files = 0;
		$bytes = 0;
		foreach ( $entries as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}
			$child  = $path . '/' . $entry;
			$result = self::remove_path( $child );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$files += $result['files'];
			$bytes += $result['bytes'];
		}

		if ( ! @rmdir( $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return new WP_Error( 'storage_clean_failed', sprintf( 'ディレクトリを削除できませんでした: %s', basename( $path ) ) );
		}

		return array(
			'files' => $files,
			'bytes' => $bytes,
		);
	}

	/**
	 * Path of the WordPress debug log.
	 *
	 * @return string
	 */
	public static function get_debug_log_path() {
		return self::get_dir() . '/debug.log';
	}

	/**
	 * Path of the test-login access log.
	 *
	 * @return string
	 */
	public static function get_test_login_log_path() {
		return self::get_dir() . '/login.log';
	}

	/**
	 * Path of the plugin query log.
	 *
	 * @return string
	 */
	public static function get_query_log_path() {
		return self::get_dir() . '/queries.log';
	}

	/**
	 * Directory for captured mail .eml files, creating it if needed.
	 *
	 * @return string
	 */
	public static function get_email_dir() {
		$dir = self::get_dir() . '/email';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		return $dir;
	}

	/**
	 * Path of the wp-config backup file.
	 *
	 * @return string
	 */
	public static function get_config_backup_path() {
		return self::get_dir() . '/wp-config.backup.php';
	}

	/**
	 * Read the tail of a file and return metadata used for change detection.
	 *
	 * @param string $path      File path.
	 * @param int    $max_bytes Maximum bytes to read from the end.
	 * @return array{exists:bool,content:string,signature:string,size:int,mtime:int}
	 */
	public static function read_tail( $path, $max_bytes = 1048576 ) {
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return array(
				'exists'    => false,
				'content'   => '',
				'signature' => 'missing',
				'size'      => 0,
				'mtime'     => 0,
			);
		}

		$size  = (int) filesize( $path );
		$mtime = (int) filemtime( $path );

		if ( 0 === $size ) {
			return array(
				'exists'    => true,
				'content'   => '',
				'signature' => md5( '' ) . ':0',
				'size'      => 0,
				'mtime'     => $mtime,
			);
		}

		$handle = @fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $handle ) {
			return array(
				'exists'    => false,
				'content'   => '',
				'signature' => 'unreadable',
				'size'      => $size,
				'mtime'     => $mtime,
			);
		}

		$offset = max( 0, $size - $max_bytes );
		if ( $offset > 0 ) {
			fseek( $handle, $offset );
		}
		$content = stream_get_contents( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		if ( $offset > 0 ) {
			// Drop the first partial line.
			$newline = strpos( $content, "\n" );
			if ( false !== $newline ) {
				$content = substr( $content, $newline + 1 );
			}
		}

		return array(
			'exists'    => true,
			'content'   => (string) $content,
			'signature' => md5( (string) $content ) . ':' . $size,
			'size'      => $size,
			'mtime'     => $mtime,
		);
	}
}
