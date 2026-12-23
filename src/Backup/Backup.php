<?php
/**
 * Directory backup helpers: ZIP creation, listing, download helpers and extraction.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Backup;

use KaihatsuRoom\Support\Storage;
use KaihatsuRoom\Support\ZipIgnore;
use KaihatsuRoom\Support\ZipReader;
use KaihatsuRoom\Support\ZipStream;

use Exception;
use FilesystemIterator;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Directory ZIP backup creation, listing, extraction, and deletion.
 */
class Backup {

	const OPTION_DIRS = 'kaihatsu_room_backup_dirs';

	/**
	 * Return the protected directory where ZIP backups are stored.
	 *
	 * @return string
	 */
	public static function get_backup_dir() {
		$dir = Storage::get_dir() . '/backups';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( is_dir( $dir ) && ! file_exists( $dir . '/index.php' ) ) {
			@file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.PHP.NoSilencedErrors.Discouraged
		}
		return $dir;
	}

	/**
	 * Real path of the WordPress root directory.
	 *
	 * @return string
	 */
	private static function root_path() {
		static $root = null;
		if ( null === $root ) {
			$real = realpath( ABSPATH );
			$root = untrailingslashit( wp_normalize_path( false !== $real ? $real : ABSPATH ) );
		}
		return $root;
	}

	/**
	 * Real path of the WordPress content directory.
	 *
	 * @return string
	 */
	private static function content_path() {
		static $content = null;
		if ( null === $content ) {
			$dir     = defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR : ABSPATH . 'wp-content';
			$real    = realpath( $dir );
			$content = untrailingslashit( wp_normalize_path( false !== $real ? $real : $dir ) );
		}
		return $content;
	}

	/**
	 * Whether a path is equal to or inside a base directory.
	 *
	 * @param string $path Path.
	 * @param string $base Base directory.
	 * @return bool
	 */
	private static function is_inside( $path, $base ) {
		$path = untrailingslashit( wp_normalize_path( $path ) );
		$base = untrailingslashit( wp_normalize_path( $base ) );
		if ( $path === $base ) {
			return true;
		}
		return 0 === strpos( $path . '/', $base . '/' );
	}

	/**
	 * Real path of the plugin data directory (excluded from backups).
	 *
	 * @return string
	 */
	private static function get_data_dir_real() {
		$dir  = Storage::get_dir();
		$real = realpath( $dir );
		return untrailingslashit( wp_normalize_path( false !== $real ? $real : $dir ) );
	}

	/**
	 * Convert a path under the WordPress root into a root-relative path.
	 *
	 * @param string $path Absolute path.
	 * @return string
	 */
	private static function to_relative( $path ) {
		$root = self::root_path();
		$path = untrailingslashit( wp_normalize_path( $path ) );
		if ( $path === $root ) {
			return '.';
		}
		if ( 0 === strpos( $path . '/', $root . '/' ) ) {
			return ltrim( substr( $path, strlen( $root ) ), '/' );
		}
		return $path;
	}

	/**
	 * Validate and normalize a user-supplied directory path.
	 *
	 * Paths must exist and reside inside wp-content, and must not be inside
	 * the plugin's protected data directory.
	 *
	 * @param string $input Relative or absolute directory path.
	 * @return string|WP_Error Root-relative path.
	 */
	public static function normalize_dir( $input ) {
		$input = trim( wp_normalize_path( (string) $input ) );
		if ( '' === $input ) {
			return new WP_Error( 'backup_dir_empty', 'ディレクトリのパスを入力してください。' );
		}

		if ( '.' === $input ) {
			$input = self::root_path();
		} elseif ( 0 !== strpos( $input, '/' ) ) {
			$input = self::root_path() . '/' . ltrim( $input, '/' );
		}

		$real = realpath( $input );
		if ( false === $real || ! is_dir( $real ) ) {
			/* translators: %s: Directory path. */
			return new WP_Error( 'backup_dir_missing', sprintf( 'ディレクトリが見つかりません: %s', $input ) );
		}

		$real = untrailingslashit( wp_normalize_path( $real ) );
		if ( ! self::is_inside( $real, self::root_path() ) ) {
			return new WP_Error( 'backup_dir_outside', 'WordPress ディレクトリ内のディレクトリのみ指定できます。' );
		}
		if ( ! self::is_inside( $real, self::content_path() ) ) {
			return new WP_Error( 'backup_dir_outside_content', 'バックアップ対象は wp-content ディレクトリ以下のみ指定できます。' );
		}
		if ( self::is_inside( $real, self::get_data_dir_real() ) ) {
			return new WP_Error( 'backup_dir_excluded', 'バックアップデータディレクトリは対象にできません。' );
		}

		return self::to_relative( $real );
	}

	/**
	 * Normalize multiple directory inputs, collecting errors.
	 *
	 * @param string[] $inputs Input paths.
	 * @return array{dirs:string[],errors:string[]}
	 */
	public static function normalize_dir_list( $inputs ) {
		$dirs   = array();
		$errors = array();

		foreach ( (array) $inputs as $input ) {
			$input = trim( (string) $input );
			if ( '' === $input ) {
				continue;
			}
			$result = self::normalize_dir( $input );
			if ( is_wp_error( $result ) ) {
				$errors[] = $result->get_error_message();
				continue;
			}
			if ( ! in_array( $result, $dirs, true ) ) {
				$dirs[] = $result;
			}
		}

		return array(
			'dirs'   => $dirs,
			'errors' => $errors,
		);
	}

	/**
	 * Default backup target directories: the currently active theme directory.
	 *
	 * @return string[] Root-relative directory paths.
	 */
	public static function get_default_dirs() {
		$theme_dir = function_exists( 'get_stylesheet_directory' ) ? get_stylesheet_directory() : '';
		if ( '' === $theme_dir ) {
			return array();
		}
		$normalized = self::normalize_dir( $theme_dir );
		return is_wp_error( $normalized ) ? array() : array( $normalized );
	}

	/**
	 * Saved backup target directories (validated at read time).
	 *
	 * Falls back to the active theme directory when the option has not been saved yet.
	 *
	 * @return string[]
	 */
	public static function get_saved_dirs() {
		$saved = get_option( self::OPTION_DIRS, null );
		if ( null === $saved || ! is_array( $saved ) ) {
			return self::get_default_dirs();
		}

		$result = self::normalize_dir_list( $saved );
		return $result['dirs'];
	}

	/**
	 * List selectable directories inside wp-content for the admin picker.
	 *
	 * Hidden directories, symlinks, node_modules and the plugin data directory
	 * are skipped. The list is breadth-first and capped to keep the page light.
	 *
	 * @param int $max_depth Maximum directory depth below wp-content.
	 * @param int $limit     Maximum number of choices.
	 * @return string[] Root-relative directory paths under wp-content.
	 */
	public static function list_directory_choices( $max_depth = 4, $limit = 400 ) {
		$root    = self::root_path();
		$content = self::content_path();
		$data    = self::get_data_dir_real();
		$limit   = max( 0, (int) $limit );
		$choices = array();
		if ( $limit < 1 || ! self::is_inside( $content, $root ) ) {
			return $choices;
		}

		$content_rel = self::to_relative( $content );
		if ( '.' === $content_rel || '' === $content_rel || 0 === strpos( $content_rel, '/' ) || 0 === strpos( $content_rel, '..' ) ) {
			return $choices;
		}

		$choices[] = $content_rel;
		$queue     = array(
			array( $content, $content_rel, 0 ),
		);

		while ( ! empty( $queue ) ) {
			if ( count( $choices ) >= $limit ) {
				break;
			}
			list( $abs, $rel, $depth ) = array_shift( $queue );
			if ( $depth >= $max_depth ) {
				continue;
			}

			$entries = @scandir( $abs ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( ! is_array( $entries ) ) {
				continue;
			}

			foreach ( $entries as $entry ) {
				if ( '.' === $entry || '..' === $entry || 0 === strpos( $entry, '.' ) || 'node_modules' === $entry ) {
					continue;
				}

				$child_abs = $abs . DIRECTORY_SEPARATOR . $entry;
				if ( is_link( $child_abs ) || ! is_dir( $child_abs ) ) {
					continue;
				}

				$real = realpath( $child_abs );
				if ( false === $real ) {
					continue;
				}
				$real = untrailingslashit( wp_normalize_path( $real ) );
				if ( ! self::is_inside( $real, $root ) || ! self::is_inside( $real, $content ) || self::is_inside( $real, $data ) ) {
					continue;
				}

				$child_rel = '' === $rel ? $entry : $rel . '/' . $entry;
				if ( ! in_array( $child_rel, $choices, true ) ) {
					$choices[] = $child_rel;
				}
				if ( count( $choices ) >= $limit ) {
					break;
				}
				$queue[] = array( $child_abs, $child_rel, $depth + 1 );
			}
		}

		sort( $choices, SORT_NATURAL | SORT_FLAG_CASE );
		return $choices;
	}

	/**
	 * Resolve a validated root-relative directory into an absolute path.
	 *
	 * @param string $relative Root-relative path.
	 * @return string
	 */
	public static function resolve_dir( $relative ) {
		if ( '.' === $relative ) {
			return self::root_path();
		}
		return self::root_path() . '/' . ltrim( (string) $relative, '/' );
	}

	/**
	 * List stored ZIP backups, newest first.
	 *
	 * @return array<int,array{file:string,path:string,size:int,mtime:int,dirs:string[],files:int}>
	 */
	public static function list_backups() {
		$dir       = self::get_backup_dir();
		$zip_files = glob( $dir . '/*.zip' );
		if ( ! is_array( $zip_files ) ) {
			return array();
		}

		$items = array();
		foreach ( $zip_files as $zip_path ) {
			if ( ! is_file( $zip_path ) ) {
				continue;
			}
			$filename  = basename( $zip_path );
			$meta_path = self::get_meta_path( $filename );
			$meta      = array();
			if ( is_file( $meta_path ) ) {
				$decoded = json_decode( (string) file_get_contents( $meta_path ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				if ( is_array( $decoded ) ) {
					$meta = $decoded;
				}
			}
			$items[] = array(
				'file'  => $filename,
				'path'  => $zip_path,
				'size'  => (int) filesize( $zip_path ),
				'mtime' => (int) filemtime( $zip_path ),
				'dirs'  => isset( $meta['dirs'] ) && is_array( $meta['dirs'] ) ? array_values( array_map( 'strval', $meta['dirs'] ) ) : array(),
				'files' => isset( $meta['files'] ) ? (int) $meta['files'] : 0,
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
	 * Metadata sidecar path for a ZIP backup.
	 *
	 * @param string $filename ZIP filename.
	 * @return string
	 */
	private static function get_meta_path( $filename ) {
		$base = preg_replace( '/\.zip$/i', '', (string) $filename );
		return self::get_backup_dir() . '/' . $base . '.json';
	}

	/**
	 * Determine the original backup target directory from archive metadata.
	 *
	 * A single target directory restores in place into that directory. Multiple
	 * target directories or a WordPress-root target restore relative to the
	 * WordPress root ('.'). Returns an empty string when metadata is missing.
	 *
	 * @param string $filename ZIP filename.
	 * @return string Root-relative directory, '.' for WordPress root, or ''.
	 */
	public static function get_original_destination( $filename ) {
		$dirs = self::get_metadata_dirs( $filename );
		if ( empty( $dirs ) ) {
			return '';
		}
		if ( in_array( '.', $dirs, true ) || 1 !== count( $dirs ) ) {
			return '.';
		}
		return $dirs[0];
	}

	/**
	 * Read validated target directories from the metadata sidecar.
	 *
	 * @param string $filename ZIP filename.
	 * @return string[]
	 */
	private static function get_metadata_dirs( $filename ) {
		$filename = basename( wp_normalize_path( (string) $filename ) );
		if ( '' === $filename || ! preg_match( '/\.zip$/i', $filename ) ) {
			return array();
		}
		$meta_path = self::get_meta_path( $filename );
		if ( ! is_file( $meta_path ) || ! is_readable( $meta_path ) ) {
			return array();
		}
		$decoded = json_decode( (string) file_get_contents( $meta_path ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! is_array( $decoded ) || ! isset( $decoded['dirs'] ) || ! is_array( $decoded['dirs'] ) || empty( $decoded['dirs'] ) ) {
			return array();
		}
		$dirs = array();
		foreach ( $decoded['dirs'] as $dir ) {
			if ( ! is_scalar( $dir ) ) {
				return array();
			}
			$dir = trim( str_replace( '\\', '/', (string) $dir ), '/' );
			if ( '' === $dir || false !== strpos( $dir, "\0" ) || preg_match( '/^[A-Za-z]:/', $dir ) ) {
				return array();
			}
			if ( '.' === $dir ) {
				$dirs[] = '.';
				continue;
			}
			$segments = explode( '/', $dir );
			foreach ( $segments as $segment ) {
				if ( '' === $segment || '.' === $segment || '..' === $segment ) {
					return array();
				}
			}
			$dirs[] = implode( '/', $segments );
		}
		return array_values( array_unique( $dirs ) );
	}

	/**
	 * Top-level directory name stored in a backup archive for a target directory.
	 *
	 * @param string $relative_dir Target directory relative to the WordPress root.
	 * @return string
	 */
	private static function archive_root_name( $relative_dir ) {
		$dir = trim( str_replace( '\\', '/', (string) $relative_dir ), '/' );
		if ( '' === $dir || '.' === $dir ) {
			return '';
		}
		$segments = explode( '/', $dir );
		return (string) end( $segments );
	}

	/**
	 * Normalize a ZIP entry name (slashes and leading "./" segments).
	 *
	 * @param string $name Entry name.
	 * @return string
	 */
	private static function normalize_entry_name( $name ) {
		$name = str_replace( '\\', '/', (string) $name );
		while ( 0 === strpos( $name, './' ) ) {
			$name = substr( $name, 2 );
		}
		return $name;
	}

	/**
	 * Detect whether archive entries use the legacy root-relative layout or the
	 * current target-directory (basename) layout.
	 *
	 * @param array    $entries   ZipReader entries.
	 * @param string[] $meta_dirs Validated target directories.
	 * @return string 'old', 'new' or 'raw'.
	 */
	private static function detect_archive_layout( $entries, $meta_dirs ) {
		if ( empty( $meta_dirs ) || in_array( '.', $meta_dirs, true ) ) {
			return 'raw';
		}
		$new_map = array();
		foreach ( $meta_dirs as $dir ) {
			$root = self::archive_root_name( $dir );
			if ( '' === $root || isset( $new_map[ $root ] ) ) {
				$new_map = array();
				break;
			}
			$new_map[ $root ] = $dir;
		}
		$old_ok = true;
		$new_ok = ! empty( $new_map );
		foreach ( $entries as $entry ) {
			$name = self::normalize_entry_name( (string) $entry['name'] );
			if ( '' === $name ) {
				continue;
			}
			$in_old = false;
			foreach ( $meta_dirs as $dir ) {
				if ( $name === $dir || 0 === strpos( $name, $dir . '/' ) ) {
					$in_old = true;
					break;
				}
			}
			if ( ! $in_old ) {
				$old_ok = false;
			}
			if ( $new_ok ) {
				$slash = strpos( $name, '/' );
				$top   = false === $slash ? $name : substr( $name, 0, $slash );
				if ( ! isset( $new_map[ $top ] ) ) {
					$new_ok = false;
				}
			}
		}
		if ( $old_ok && $new_ok ) {
			return 'old';
		}
		if ( $new_ok ) {
			return 'new';
		}
		if ( $old_ok ) {
			return 'old';
		}
		if ( 1 === count( $meta_dirs ) ) {
			return 'flat';
		}
		return 'raw';
	}

	/**
	 * Build the default archive name from the selected directories.
	 *
	 * Example: backup-20261222-101500-uploads.
	 *
	 * @param string[] $dirs Root-relative directory paths.
	 * @return string
	 */
	private static function default_archive_name( $dirs ) {
		$names = array();
		foreach ( (array) $dirs as $dir ) {
			$dir = trim( str_replace( '\\', '/', (string) $dir ), '/' );
			if ( '' === $dir || '.' === $dir ) {
				$part = 'root';
			} else {
				$segments = explode( '/', $dir );
				$part     = (string) end( $segments );
			}
			$part = sanitize_file_name( $part );
			$part = trim( $part, ". \t\n\r\0\x0B" );
			if ( '' !== $part && ! in_array( $part, $names, true ) ) {
				$names[] = $part;
			}
		}

		$base = 'backup-' . wp_date( 'Ymd-His' );
		if ( ! empty( $names ) ) {
			$base .= '-' . implode( '-', $names );
		}
		if ( strlen( $base ) > 80 ) {
			$base = trim( substr( $base, 0, 80 ), ". \t\n\r\0\x0B-" );
		}
		return $base;
	}

	/**
	 * Sanitize a requested archive name.
	 *
	 * @param string   $name Raw name.
	 * @param string[] $dirs Selected directories used for the default name.
	 * @return string
	 */
	private static function sanitize_archive_name( $name, $dirs = array() ) {
		$name = sanitize_file_name( (string) $name );
		$name = preg_replace( '/\.zip$/i', '', $name );
		$name = trim( $name, ". \t\n\r\0\x0B" );
		if ( '' === $name ) {
			$name = self::default_archive_name( $dirs );
		}
		if ( strlen( $name ) > 80 ) {
			$name = substr( $name, 0, 80 );
		}
		return $name;
	}

	/**
	 * Create a ZIP archive of one or more directories inside the WordPress root.
	 *
	 * Directory entries are stored relative to the WordPress root, so extracting
	 * the archive at the WordPress root restores the original layout.
	 *
	 * @param string[] $dirs Directory paths (relative or absolute).
	 * @param string   $name Optional archive filename (without extension).
	 * @return array|WP_Error
	 */
	public static function create_archive( $dirs, $name = '' ) {
		$normalized = self::normalize_dir_list( $dirs );
		if ( ! empty( $normalized['errors'] ) ) {
			return new WP_Error( 'backup_invalid_dir', implode( ' ', $normalized['errors'] ) );
		}
		$dirs = $normalized['dirs'];
		if ( empty( $dirs ) ) {
			return new WP_Error( 'backup_no_dir', 'バックアップ対象ディレクトリが指定されていません。' );
		}

		$backup_dir = self::get_backup_dir();
		if ( ! is_dir( $backup_dir ) || ! wp_is_writable( $backup_dir ) ) {
			return new WP_Error( 'backup_dir_unwritable', 'バックアップ保存先に書き込めません。' );
		}

		$single_target = 1 === count( $dirs );
		$roots         = array();
		foreach ( $dirs as $relative_dir ) {
			if ( ! is_dir( self::resolve_dir( $relative_dir ) ) ) {
				/* translators: %s: Directory path. */
				return new WP_Error( 'backup_dir_missing', sprintf( 'バックアップ対象ディレクトリが見つかりません: %s', $relative_dir ) );
			}
			$root = self::archive_root_name( $relative_dir );
			if ( '' === $root ) {
				continue;
			}
			if ( isset( $roots[ $root ] ) ) {
				/* translators: %s: Directory name. */
				return new WP_Error( 'backup_duplicate_basename', sprintf( '同じ名前のバックアップ対象ディレクトリが複数あるため ZIP にまとめられません: %s', $root ) );
			}
			$roots[ $root ] = $relative_dir;
		}

		$filename  = self::sanitize_archive_name( $name, $dirs );
		$base      = preg_replace( '/\.zip$/i', '', $filename );
		$candidate = $base . '.zip';
		$suffix    = 2;
		while ( file_exists( $backup_dir . '/' . $candidate ) ) {
			$candidate = $base . '-' . $suffix . '.zip';
			++$suffix;
		}
		$filename = $candidate;
		$zip_path = $backup_dir . '/' . $filename;

		try {
			$zip = new ZipStream( $zip_path );
		} catch ( Exception $e ) {
			@unlink( $zip_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
			/* translators: %s: Error message. */
			return new WP_Error( 'backup_open_failed', sprintf( 'ZIP ファイルを作成できませんでした: %s', $e->getMessage() ) );
		}

		$excluded   = self::get_data_dir_real();
		$file_count = 0;

		try {
			foreach ( $dirs as $relative_dir ) {
				$abs_dir = self::resolve_dir( $relative_dir );
				$root    = $single_target ? '' : self::archive_root_name( $relative_dir );
				if ( '' !== $root ) {
					$zip->add_directory( $root );
				}

				$abs_dir_norm = rtrim( wp_normalize_path( $abs_dir ), '/' );
				$ignore       = new ZipIgnore( $abs_dir_norm );
				$ignore_prefix = $abs_dir_norm . '/';
				$directory    = new RecursiveDirectoryIterator( $abs_dir, FilesystemIterator::SKIP_DOTS );
				$filter       = new RecursiveCallbackFilterIterator(
					$directory,
					static function ( $current ) use ( $excluded, $ignore, $ignore_prefix ) {
						if ( $current->isLink() ) {
							return false;
						}
						$path = wp_normalize_path( $current->getPathname() );
						if ( $excluded && self::is_inside( $path, $excluded ) ) {
							return false;
						}
						if ( 0 === strpos( $path, $ignore_prefix ) ) {
							$inner_path = substr( $path, strlen( $ignore_prefix ) );
							if ( '' !== $inner_path && $ignore->is_ignored( $inner_path, $current->isDir() ) ) {
								return false;
							}
						}
						return true;
					}
				);
				$iterator  = new RecursiveIteratorIterator( $filter, RecursiveIteratorIterator::SELF_FIRST );

				foreach ( $iterator as $item ) {
					$path = wp_normalize_path( $item->getPathname() );
					if ( $excluded && self::is_inside( $path, $excluded ) ) {
						continue;
					}
					$relative_path = self::to_relative( $path );
					if ( '.' === $relative_path || '' === $relative_path ) {
						continue;
					}
					$prefix = $relative_dir . '/';
					$inner  = 0 === strpos( $relative_path, $prefix ) ? substr( $relative_path, strlen( $prefix ) ) : $relative_path;
					$inner  = ltrim( $inner, '/' );
					if ( '' === $inner ) {
						continue;
					}
					$entry = '' !== $root ? $root . '/' . $inner : $inner;
					if ( $item->isDir() ) {
						$zip->add_directory( $entry );
						continue;
					}
					if ( ! $item->isFile() ) {
						continue;
					}
					$zip->add_stream(
						$entry,
						static function ( $emit ) use ( $path ) {
							$handle = fopen( $path, 'rb' );
							if ( false === $handle ) {
								throw new RuntimeException( 'ファイルを読み込めませんでした: ' . $path ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
							}
							try {
								while ( ! feof( $handle ) ) {
									$chunk = fread( $handle, 65536 );
									if ( false === $chunk ) {
										throw new RuntimeException( 'ファイルの読み込みに失敗しました: ' . $path );
									}
									if ( '' !== $chunk ) {
										$emit( $chunk );
									}
								}
							} finally {
								fclose( $handle );
							}
						}
					);
					++$file_count;
				}
			}
			$zip->close();
		} catch ( Exception $e ) {
			try {
				$zip->close();
			} catch ( Exception $ignored ) {
				unset( $ignored );
			}
			@unlink( $zip_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
			/* translators: %s: Error message. */
			return new WP_Error( 'backup_iterate_failed', sprintf( 'ディレクトリの読み込みに失敗しました: %s', $e->getMessage() ) );
		}

		$size = (int) filesize( $zip_path );
		$meta = array(
			'file'       => $filename,
			'created_at' => current_time( 'mysql' ),
			'dirs'       => $dirs,
			'files'      => $file_count,
			'size'       => $size,
		);
		@file_put_contents( self::get_meta_path( $filename ), wp_json_encode( $meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.PHP.NoSilencedErrors.Discouraged

		return array(
			'file'  => $filename,
			'path'  => $zip_path,
			'size'  => $size,
			'files' => $file_count,
			'dirs'  => $dirs,
		);
	}

	/**
	 * Build the archive name for one directory when creating individual archives.
	 *
	 * @param string $dir      Root-relative target directory.
	 * @param string $base     User supplied archive base name.
	 * @param bool   $multiple Whether multiple directories are being created.
	 * @return string
	 */
	public static function archive_name_for_directory( $dir, $base = '', $multiple = false ) {
		$base = trim( (string) $base );
		if ( '' === $base ) {
			return '';
		}
		if ( ! $multiple ) {
			return $base;
		}
		$dir = trim( str_replace( '\\', '/', (string) $dir ), '/' );
		if ( '' === $dir || '.' === $dir ) {
			$label = 'root';
		} else {
			$segments = explode( '/', $dir );
			$label    = (string) end( $segments );
		}
		$label = sanitize_file_name( $label );
		$label = trim( $label, ". \t\n\r\0\x0B" );
		if ( '' === $label ) {
			$label = 'dir';
		}
		return $base . '-' . $label;
	}

	/**
	 * Create one ZIP archive per target directory.
	 *
	 * @param string[] $dirs Directory paths (relative or absolute).
	 * @param string   $name Optional archive filename base (without extension).
	 * @return array[]|WP_Error List of create_archive() results.
	 */
	public static function create_individual_archives( $dirs, $name = '' ) {
		$normalized = self::normalize_dir_list( $dirs );
		if ( ! empty( $normalized['errors'] ) ) {
			return new WP_Error( 'backup_invalid_dir', implode( ' ', $normalized['errors'] ) );
		}
		$dirs = $normalized['dirs'];
		if ( empty( $dirs ) ) {
			return new WP_Error( 'backup_no_dir', 'バックアップ対象ディレクトリが指定されていません。' );
		}

		$multiple = count( $dirs ) > 1;
		$archives = array();
		foreach ( $dirs as $dir ) {
			$single_name = self::archive_name_for_directory( $dir, $name, $multiple );
			$result      = self::create_archive( array( $dir ), $single_name );
			if ( is_wp_error( $result ) ) {
				foreach ( $archives as $created ) {
					self::delete_archive( $created['file'] );
				}
				return $result;
			}
			$archives[] = $result;
		}
		return $archives;
	}

	/**
	 * Resolve and validate a ZIP backup filename inside the backup directory.
	 *
	 * @param string $filename Raw filename.
	 * @return string|WP_Error Absolute path.
	 */
	public static function resolve_archive_path( $filename ) {
		$filename = basename( wp_normalize_path( (string) $filename ) );
		if ( '' === $filename || ! preg_match( '/\.zip$/i', $filename ) ) {
			return new WP_Error( 'backup_invalid_file', 'ZIP ファイル名が不正です。' );
		}

		$backup_dir = self::get_backup_dir();
		$path       = $backup_dir . '/' . $filename;
		$real       = realpath( $path );
		if ( false === $real || ! is_file( $real ) ) {
			return new WP_Error( 'backup_missing', 'バックアップファイルが見つかりません。' );
		}
		if ( ! self::is_inside( $real, realpath( $backup_dir ) ) ) {
			return new WP_Error( 'backup_invalid_file', 'ZIP ファイル名が不正です。' );
		}

		return $real;
	}

	/**
	 * Lexically canonicalize a path (handles '.' and '..' without requiring existence).
	 *
	 * @param string $path Path.
	 * @return string|false
	 */
	private static function canonical_path( $path ) {
		$path = str_replace( '\\', '/', (string) $path );
		if ( false !== strpos( $path, "\0" ) ) {
			return false;
		}
		$absolute = 0 === strpos( $path, '/' );
		$parts    = array();
		foreach ( explode( '/', $path ) as $part ) {
			if ( '' === $part || '.' === $part ) {
				continue;
			}
			if ( '..' === $part ) {
				if ( empty( $parts ) ) {
					return false;
				}
				array_pop( $parts );
				continue;
			}
			$parts[] = $part;
		}
		$result = ( $absolute ? '/' : '' ) . implode( '/', $parts );
		return '' === $result ? '/' : $result;
	}

	/**
	 * Default extraction destination for an archive.
	 *
	 * Uses the original target directory recorded in the archive metadata so
	 * the backup can be restored in place. Falls back to a unique restore
	 * directory when metadata is unavailable.
	 *
	 * @param string      $filename ZIP filename.
	 * @param string|null $original Optional precomputed original destination.
	 * @return string Root-relative destination path.
	 */
	public static function suggest_destination( $filename, $original = null ) {
		if ( null === $original ) {
			$original = self::get_original_destination( $filename );
		}
		if ( '' !== $original ) {
			return $original;
		}

		$base = sanitize_file_name( preg_replace( '/\.zip$/i', '', basename( (string) $filename ) ) );
		if ( '' === $base ) {
			$base = 'restore-' . wp_date( 'Ymd-His' );
		}
		$relative  = 'wp-content/restore/' . $base;
		$candidate = $relative;
		$suffix    = 2;
		while ( file_exists( self::root_path() . '/' . $candidate ) ) {
			$candidate = $relative . '-' . $suffix;
			++$suffix;
		}
		return $candidate;
	}

	/**
	 * Normalize and prepare an extraction destination directory.
	 *
	 * @param string $destination Raw destination (relative or absolute).
	 * @param string $filename    ZIP filename used for default path.
	 * @param bool   $overwrite   Allow extracting into a non-empty directory.
	 * @return string|WP_Error Absolute destination path.
	 */
	private static function prepare_destination( $destination, $filename, $overwrite ) {
		$destination = trim( (string) $destination );
		if ( '' === $destination ) {
			$destination = self::suggest_destination( $filename );
		}
		$destination = wp_normalize_path( $destination );
		if ( 0 !== strpos( $destination, '/' ) ) {
			$destination = self::root_path() . '/' . ltrim( $destination, '/' );
		}

		$canonical = self::canonical_path( $destination );
		if ( false === $canonical ) {
			return new WP_Error( 'backup_dest_invalid', '展開先のパスが不正です。' );
		}
		if ( ! self::is_inside( $canonical, self::root_path() ) ) {
			return new WP_Error( 'backup_dest_outside', '展開先は WordPress ディレクトリ内を指定してください。' );
		}
		if ( self::is_inside( $canonical, self::get_data_dir_real() ) ) {
			return new WP_Error( 'backup_dest_excluded', '展開先にバックアップデータディレクトリは指定できません。' );
		}
		if ( file_exists( $canonical ) && ! is_dir( $canonical ) ) {
			return new WP_Error( 'backup_dest_file', '展開先に同名のファイルが存在します。' );
		}
		if ( is_dir( $canonical ) && ! $overwrite ) {
			$entries = scandir( $canonical );
			if ( is_array( $entries ) && count( $entries ) > 2 ) {
				return new WP_Error( 'backup_dest_not_empty', '展開先ディレクトリが空ではありません。別のパスを指定するか「上書きを許可」をチェックしてください。' );
			}
		}

		if ( ! is_dir( $canonical ) && ! wp_mkdir_p( $canonical ) ) {
			return new WP_Error( 'backup_dest_mkdir', '展開先ディレクトリを作成できませんでした。' );
		}

		$real = realpath( $canonical );
		if ( false === $real || ! is_dir( $real ) ) {
			return new WP_Error( 'backup_dest_failed', '展開先ディレクトリを準備できませんでした。' );
		}
		$real = untrailingslashit( wp_normalize_path( $real ) );
		if ( ! self::is_inside( $real, self::root_path() ) || self::is_inside( $real, self::get_data_dir_real() ) ) {
			return new WP_Error( 'backup_dest_outside', '展開先は WordPress ディレクトリ内を指定してください。' );
		}
		if ( ! is_writable( $real ) ) {
			return new WP_Error( 'backup_dest_unwritable', '展開先ディレクトリに書き込めません。' );
		}

		return $real;
	}

	/**
	 * Whether a ZIP entry name is safe to extract (no absolute path or traversal).
	 *
	 * @param string $name Entry name.
	 * @return bool
	 */
	private static function is_safe_entry_name( $name ) {
		$name = str_replace( '\\', '/', (string) $name );
		if ( '' === $name || false !== strpos( $name, "\0" ) ) {
			return false;
		}
		if ( 0 === strpos( $name, '/' ) || preg_match( '/^[A-Za-z]:/', $name ) ) {
			return false;
		}
		foreach ( explode( '/', $name ) as $part ) {
			if ( '..' === $part ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Extract a stored ZIP backup into a destination inside the WordPress root.
	 *
	 * @param string $filename    ZIP filename inside the backup directory.
	 * @param string $destination Destination path (relative or absolute).
	 * @param bool   $overwrite   Allow extracting into a non-empty directory.
	 * @return array|WP_Error
	 */
	public static function extract_archive( $filename, $destination = '', $overwrite = false ) {
		$archive = self::resolve_archive_path( $filename );
		if ( is_wp_error( $archive ) ) {
			return $archive;
		}

		$dest = self::prepare_destination( $destination, basename( $archive ), (bool) $overwrite );
		if ( is_wp_error( $dest ) ) {
			return $dest;
		}

		try {
			$reader = new ZipReader( $archive );
		} catch ( RuntimeException $e ) {
			return new WP_Error( 'backup_extract_open', 'ZIP ファイルを開けませんでした。' );
		}

		try {
			$entries = $reader->get_entries();
			foreach ( $entries as $entry ) {
				if ( ! self::is_safe_entry_name( (string) $entry['name'] ) ) {
					/* translators: %s: ZIP entry name. */
					return new WP_Error( 'backup_zip_slip', sprintf( '安全でないパスを含む ZIP のため展開を中止しました: %s', (string) $entry['name'] ) );
				}
			}

			$filename   = basename( $archive );
			$original   = self::get_original_destination( $filename );
			$dest_rel   = self::to_relative( $dest );
			$meta_dirs  = self::get_metadata_dirs( $filename );
			$layout     = self::detect_archive_layout( $entries, $meta_dirs );
			$prefix     = '';
			$prefix_map = array();

			if ( 'old' === $layout ) {
				$prefix = ( '' !== $original && '.' !== $original && $dest_rel === $original ) ? $original : '';
			} elseif ( 'new' === $layout ) {
				if ( 1 === count( $meta_dirs ) && '.' !== $meta_dirs[0] && $dest_rel === $meta_dirs[0] ) {
					$prefix = self::archive_root_name( $meta_dirs[0] );
				} elseif ( '.' === $original && '.' === $dest_rel ) {
					foreach ( $meta_dirs as $dir ) {
						$root = self::archive_root_name( $dir );
						if ( '' !== $root ) {
							$prefix_map[ $root ] = $dir;
						}
					}
				}
			}

			$extracted = self::extract_entries( $reader, $entries, $dest, $prefix, $prefix_map );
			if ( is_wp_error( $extracted ) ) {
				return $extracted;
			}

			return array(
				'file'        => basename( $archive ),
				'destination' => $dest,
				'relative'    => self::to_relative( $dest ),
				'entries'     => count( $entries ),
			);
		} finally {
			$reader->close();
		}
	}

	/**
	 * Extract all archive entries using the pure-PHP reader.
	 *
	 * When $strip_prefix is set, that root-relative directory prefix is removed
	 * from each entry so a single-directory backup restores in place.
	 *
	 * @param ZipReader                      $reader       Open archive reader.
	 * @param array<int,array<string,mixed>> $entries      Archive entries.
	 * @param string                         $dest         Absolute destination directory.
	 * @param string                         $strip_prefix Root-relative prefix to strip, or ''.
	 * @param array<string,string>           $prefix_map   Optional top-level basename to target directory map.
	 * @return true|WP_Error
	 */
	private static function extract_entries( $reader, $entries, $dest, $strip_prefix = '', $prefix_map = array() ) {
		$prefix = '' === $strip_prefix ? '' : $strip_prefix . '/';
		foreach ( $entries as $entry ) {
			$name = self::normalize_entry_name( $entry['name'] );
			if ( '' !== $prefix ) {
				if ( $name !== $strip_prefix && 0 !== strpos( $name, $prefix ) ) {
					return new WP_Error( 'backup_extract_scope', 'ZIP の内容がバックアップ対象ディレクトリと一致しません。' );
				}
				$relative = $name === $strip_prefix ? '' : ltrim( substr( $name, strlen( $prefix ) ), '/' );
			} elseif ( ! empty( $prefix_map ) ) {
				$name  = ltrim( $name, '/' );
				$slash = strpos( $name, '/' );
				$top   = false === $slash ? $name : substr( $name, 0, $slash );
				if ( ! isset( $prefix_map[ $top ] ) ) {
					return new WP_Error( 'backup_extract_scope', 'ZIP の内容がバックアップ対象ディレクトリと一致しません。' );
				}
				$rest     = false === $slash ? '' : ltrim( substr( $name, $slash + 1 ), '/' );
				$relative = $prefix_map[ $top ] . ( '' !== $rest ? '/' . $rest : '' );
			} else {
				$relative = ltrim( $name, '/' );
			}
			if ( '' === $relative ) {
				continue;
			}
			if ( ! self::is_safe_entry_name( $relative ) || ! empty( $entry['is_symlink'] ) || self::has_symlink_component( $dest, $relative ) ) {
				return new WP_Error( 'backup_extract_unsafe', '安全でないパスまたはシンボリックリンクが含まれるため展開を中止しました。' );
			}
			$is_dir = ! empty( $entry['is_dir'] ) || '/' === substr( $name, -1 );
			$target = untrailingslashit( $dest ) . '/' . rtrim( $relative, '/' );
			if ( $is_dir ) {
				if ( ! is_dir( $target ) && ! wp_mkdir_p( $target ) ) {
					return new WP_Error( 'backup_extract_failed', 'ZIP の展開に失敗しました。' );
				}
				continue;
			}
			$parent = dirname( $target );
			if ( ! is_dir( $parent ) && ! wp_mkdir_p( $parent ) ) {
				return new WP_Error( 'backup_extract_failed', 'ZIP の展開に失敗しました。' );
			}
			if ( is_dir( $target ) ) {
				return new WP_Error( 'backup_extract_failed', 'ZIP の展開に失敗しました。' );
			}
			$output = fopen( $target, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
			if ( ! is_resource( $output ) ) {
				return new WP_Error( 'backup_extract_failed', 'ZIP の展開に失敗しました。' );
			}
			try {
				$reader->copy_entry( $entry, $output );
			} catch ( RuntimeException $e ) {
				return new WP_Error( 'backup_extract_failed', 'ZIP の展開に失敗しました。' );
			} finally {
				fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			}
		}
		return true;
	}

	/**
	 * Whether any existing path component below a base directory is a symlink.
	 *
	 * @param string $base     Base directory.
	 * @param string $relative Relative path below base.
	 * @return bool
	 */
	private static function has_symlink_component( $base, $relative ) {
		$path = untrailingslashit( $base );
		foreach ( explode( '/', str_replace( '\\', '/', (string) $relative ) ) as $part ) {
			if ( '' === $part || '.' === $part ) {
				continue;
			}
			$path .= '/' . $part;
			if ( is_link( $path ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Delete a stored ZIP backup and its metadata sidecar.
	 *
	 * @param string $filename ZIP filename.
	 * @return true|WP_Error
	 */
	public static function delete_archive( $filename ) {
		$archive = self::resolve_archive_path( $filename );
		if ( is_wp_error( $archive ) ) {
			return $archive;
		}

		$name = basename( $archive );
		$meta = self::get_meta_path( $name );
		if ( file_exists( $meta ) ) {
			@unlink( $meta ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
		}
		if ( ! @unlink( $archive ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
			return new WP_Error( 'backup_delete_failed', 'バックアップファイルを削除できませんでした。' );
		}
		return true;
	}

	/**
	 * Maximum size in bytes allowed for an uploaded replacement ZIP.
	 *
	 * @return int
	 */
	public static function max_upload_bytes() {
		$max = (int) apply_filters( 'kaihatsu_room_backup_upload_max_bytes', 104857600 );
		return $max > 0 ? $max : 104857600;
	}

	/**
	 * Build a local `zip` command that recreates the same archive layout.
	 *
	 * Run the command from the WordPress root directory.
	 *
	 * @param string   $filename Archive filename.
	 * @param string[] $dirs     Root-relative target directories.
	 * @return string Command, or '' when there is nothing to archive.
	 */
	public static function local_zip_command( $filename, $dirs = array() ) {
		$filename = basename( str_replace( '\\', '/', (string) $filename ) );
		$clean    = array();
		foreach ( (array) $dirs as $dir ) {
			$dir = trim( str_replace( '\\', '/', (string) $dir ), '/' );
			if ( '' !== $dir ) {
				$clean[] = $dir;
			}
		}
		if ( '' === $filename || empty( $clean ) ) {
			return '';
		}
		$out = 'out="$PWD"/' . escapeshellarg( $filename );

		if ( 1 === count( $clean ) ) {
			$dir = $clean[0];
			if ( '.' === $dir ) {
				return '';
			}
			$quoted_filename = str_replace(
				array( '\\', '"', '$', '`' ),
				array( '\\\\', '\\"', '\\$', '\\`' ),
				$filename
			);
			$command         = 'cd ' . escapeshellarg( $dir ) . ' && zip -r "$PWD/' . $quoted_filename . '" .';
			$excludes        = array();
			if ( 'wp-content' === $dir ) {
				$excludes[] = Storage::DATA_DIR . '/*';
			}
			$abs_dir = self::resolve_dir( $dir );
			if ( is_dir( $abs_dir ) ) {
				$ignore = new ZipIgnore( $abs_dir );
				$excludes = array_merge( $excludes, $ignore->get_exclude_patterns() );
			}
			if ( ! empty( $excludes ) ) {
				$command .= ' -x ' . implode( ' ', array_map( 'escapeshellarg', $excludes ) );
			}
			return $command;
		}

		$commands = array();
		foreach ( $clean as $dir ) {
			if ( '.' === $dir ) {
				continue;
			}
			$parent = dirname( $dir );
			$base   = basename( $dir );
			if ( '' === $base || '.' === $base ) {
				continue;
			}
			$command  = '(cd ' . escapeshellarg( '.' === $parent ? '.' : $parent ) . ' && zip -r "$out" ' . escapeshellarg( $base );
			$excludes = array();
			if ( 'wp-content' === $dir ) {
				$excludes[] = 'wp-content/' . Storage::DATA_DIR . '/*';
			}
			$abs_dir = self::resolve_dir( $dir );
			if ( is_dir( $abs_dir ) ) {
				$ignore = new ZipIgnore( $abs_dir );
				foreach ( $ignore->get_exclude_patterns() as $pattern ) {
					$excludes[] = $base . '/' . $pattern;
				}
			}
			if ( ! empty( $excludes ) ) {
				$command .= ' -x ' . implode( ' ', array_map( 'escapeshellarg', $excludes ) );
			}
			$command   .= ')';
			$commands[] = $command;
		}
		if ( empty( $commands ) ) {
			return '';
		}
		return $out . '; ' . implode( ' && ', $commands );
	}

	/**
	 * Build a local `unzip` command that restores the archive to its original directory.
	 *
	 * Run the command from the WordPress root directory. The archive is expected
	 * in the original target directory (the same location as the local zip command).
	 *
	 * @param string   $filename Archive filename.
	 * @param string[] $dirs     Root-relative target directories from metadata.
	 * @return string Command, or '' when no command can be built.
	 */
	public static function local_unzip_command( $filename, $dirs = array() ) {
		$filename = basename( str_replace( '\\', '/', (string) $filename ) );
		if ( '' === $filename ) {
			return '';
		}
		$clean = array();
		foreach ( (array) $dirs as $dir ) {
			$dir = trim( str_replace( '\\', '/', (string) $dir ), '/' );
			if ( '' !== $dir ) {
				$clean[] = $dir;
			}
		}
		$quoted_filename = str_replace(
			array( '\\', '"', '$', '`' ),
			array( '\\\\', '\\"', '\\$', '\\`' ),
			$filename
		);

		if ( 1 === count( $clean ) && '.' !== $clean[0] ) {
			return 'cd ' . escapeshellarg( $clean[0] ) . ' && unzip -o "$PWD/' . $quoted_filename . '"';
		}

		return 'unzip -o "$PWD/' . $quoted_filename . '"';
	}

	/**
	 * Replace a stored backup ZIP with an uploaded ZIP and update its metadata.
	 *
	 * The uploaded archive is fully validated (paths, target scope, symlinks,
	 * compression/CRC) before the existing backup is replaced.
	 *
	 * @param string $filename      Existing backup filename.
	 * @param string $upload_path   Uploaded temporary file path.
	 * @param string $original_name Original upload filename.
	 * @return array|WP_Error
	 */
	public static function replace_archive_from_upload( $filename, $upload_path, $original_name = '' ) {
		$archive = self::resolve_archive_path( $filename );
		if ( is_wp_error( $archive ) ) {
			return $archive;
		}
		$name = basename( $archive );
		if ( 'zip' !== strtolower( (string) pathinfo( (string) $original_name, PATHINFO_EXTENSION ) ) ) {
			return new WP_Error( 'backup_upload_type', 'アップロードできるのは .zip ファイルのみです。' );
		}
		$upload_path = (string) $upload_path;
		if ( '' === $upload_path || ! is_file( $upload_path ) || ! is_readable( $upload_path ) ) {
			return new WP_Error( 'backup_upload_missing', 'アップロードされた ZIP ファイルが見つかりません。' );
		}
		$upload_size = (int) filesize( $upload_path );
		if ( $upload_size <= 0 ) {
			return new WP_Error( 'backup_upload_empty', 'アップロードされた ZIP ファイルが空です。' );
		}
		if ( $upload_size > self::max_upload_bytes() ) {
			return new WP_Error( 'backup_upload_too_large', 'アップロードされた ZIP ファイルのサイズが上限を超えています。' );
		}

		$meta_path = self::get_meta_path( $name );
		$meta      = is_file( $meta_path ) ? json_decode( (string) file_get_contents( $meta_path ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! is_array( $meta ) || empty( $meta['dirs'] ) || ! is_array( $meta['dirs'] ) ) {
			return new WP_Error( 'backup_upload_meta', 'バックアップの対象ディレクトリ情報がないため上書きできません。' );
		}
		$dirs = array();
		foreach ( $meta['dirs'] as $dir ) {
			$normalized = self::normalize_dir( self::resolve_dir( (string) $dir ) );
			if ( is_wp_error( $normalized ) ) {
				return new WP_Error( 'backup_upload_meta', 'バックアップの対象ディレクトリ情報が不正です。' );
			}
			$dirs[] = $normalized;
		}
		$dirs = array_values( array_unique( $dirs ) );
		if ( empty( $dirs ) ) {
			return new WP_Error( 'backup_upload_meta', 'バックアップの対象ディレクトリ情報が不正です。' );
		}

		$new_map = array();
		foreach ( $dirs as $dir ) {
			$root = self::archive_root_name( $dir );
			if ( '' === $root || isset( $new_map[ $root ] ) ) {
				$new_map = array();
				break;
			}
			$new_map[ $root ] = $dir;
		}
		$excluded = 'wp-content/' . Storage::DATA_DIR;
		$files    = 0;
		$reader   = null;
		try {
			$reader  = new ZipReader( $upload_path );
			$entries = $reader->get_entries();
			foreach ( $entries as $entry ) {
				$entry_name = ltrim( self::normalize_entry_name( (string) $entry['name'] ), '/' );
				if ( '' === $entry_name || ! self::is_safe_entry_name( $entry_name ) ) {
					/* translators: %s: ZIP entry name. */
					return new WP_Error( 'backup_upload_unsafe', sprintf( '安全でないパスを含む ZIP のため上書きを中止しました: %s', (string) $entry['name'] ) );
				}
				if ( ! empty( $entry['is_symlink'] ) ) {
					/* translators: %s: ZIP entry name. */
					return new WP_Error( 'backup_upload_unsafe', sprintf( 'シンボリックリンクを含む ZIP のため上書きを中止しました: %s', $entry_name ) );
				}

				$mapped = null;
				foreach ( $dirs as $dir ) {
					if ( $entry_name === $dir || 0 === strpos( $entry_name, $dir . '/' ) ) {
						$mapped = $entry_name;
						break;
					}
				}
				if ( null === $mapped && ! empty( $new_map ) ) {
					$slash = strpos( $entry_name, '/' );
					$top   = false === $slash ? $entry_name : substr( $entry_name, 0, $slash );
					if ( isset( $new_map[ $top ] ) ) {
						$rest   = false === $slash ? '' : ltrim( substr( $entry_name, $slash + 1 ), '/' );
						$mapped = $new_map[ $top ] . ( '' !== $rest ? '/' . $rest : '' );
					}
				}
				if ( null === $mapped && 1 === count( $dirs ) ) {
					$mapped = $dirs[0] . '/' . ltrim( $entry_name, '/' );
				}
				if ( null === $mapped ) {
					/* translators: %s: ZIP entry name. */
					return new WP_Error( 'backup_upload_outside', sprintf( 'ZIP の内容がバックアップ対象ディレクトリ外です: %s', $entry_name ) );
				}
				if ( $mapped === $excluded || 0 === strpos( $mapped, $excluded . '/' ) ) {
					/* translators: %s: ZIP entry name. */
					return new WP_Error( 'backup_upload_unsafe', sprintf( 'バックアップデータディレクトリは含められません: %s', $entry_name ) );
				}

				$reader->copy_entry( $entry, null );
				if ( empty( $entry['is_dir'] ) && '/' !== substr( $entry_name, -1 ) ) {
					++$files;
				}
			}
		} catch ( RuntimeException $e ) {
			/* translators: %s: Error message. */
			return new WP_Error( 'backup_upload_invalid_zip', sprintf( 'ZIP を検証できませんでした: %s', $e->getMessage() ) );
		} finally {
			if ( $reader instanceof ZipReader ) {
				$reader->close();
			}
		}
		if ( $files < 1 ) {
			return new WP_Error( 'backup_upload_no_files', 'ZIP にバックアップ対象のファイルが含まれていません。' );
		}

		$backup_dir = self::get_backup_dir();
		if ( ! wp_is_writable( $backup_dir ) ) {
			return new WP_Error( 'backup_upload_unwritable', 'バックアップ保存先に書き込めません。' );
		}
		$tmp = tempnam( $backup_dir, 'ddk-upload-' );
		if ( false === $tmp || '' === $tmp ) {
			return new WP_Error( 'backup_upload_temp', '一時ファイルを作成できませんでした。' );
		}
		if ( ! @copy( $upload_path, $tmp ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
			return new WP_Error( 'backup_upload_copy', 'アップロードされた ZIP を保存できませんでした。' );
		}
		if ( ! @rename( $tmp, $archive ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
			return new WP_Error( 'backup_upload_replace', 'バックアップファイルを置き換えられませんでした。' );
		}
		$size = (int) filesize( $archive );
		$meta = array(
			'file'       => $name,
			'created_at' => current_time( 'mysql' ),
			'dirs'       => $dirs,
			'files'      => $files,
			'size'       => $size,
		);
		@file_put_contents( $meta_path, wp_json_encode( $meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.PHP.NoSilencedErrors.Discouraged
		return array(
			'file'  => $name,
			'path'  => $archive,
			'size'  => $size,
			'files' => $files,
			'dirs'  => $dirs,
		);
	}

	/**
	 * Run a backup job through a PHP CLI child process.
	 *
	 * ZIP creation and extraction are executed in a separate command-line
	 * process (bin/backup-worker.php) rather than directly in the web request.
	 *
	 * @param string $command 'create' or 'extract'.
	 * @param array  $payload Job payload.
	 * @return array|WP_Error
	 */
	public static function run_cli_worker( $command, $payload = array() ) {
		if ( ! function_exists( 'proc_open' ) ) {
			return new WP_Error( 'backup_no_proc_open', 'PHP の proc_open が利用できないため、CLI 経由で実行できません。' );
		}

		$worker = KAIHATSU_ROOM_DIR . 'bin/backup-worker.php';
		if ( ! is_file( $worker ) ) {
			return new WP_Error( 'backup_no_worker', 'CLI ワーカースクリプトが見つかりません。' );
		}

		$temp_dir    = get_temp_dir();
		$job_file    = tempnam( $temp_dir, 'ddk-backup-job-' );
		$result_file = tempnam( $temp_dir, 'ddk-backup-result-' );
		if ( false === $job_file || false === $result_file ) {
			if ( $job_file ) {
				@unlink( $job_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
			}
			if ( $result_file ) {
				@unlink( $result_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
			}
			return new WP_Error( 'backup_temp_failed', '一時ファイルを作成できませんでした。' );
		}

		$job = array_merge(
			$payload,
			array(
				'command' => $command,
				'abspath' => self::root_path(),
				'result'  => $result_file,
			)
		);
		file_put_contents( $job_file, wp_json_encode( $job ) );

		$php_binary = '';
		if ( defined( 'PHP_BINARY' ) && PHP_BINARY && is_executable( PHP_BINARY ) ) {
			$php_binary = PHP_BINARY;
		} elseif ( defined( 'PHP_BINDIR' ) && is_executable( PHP_BINDIR . '/php' ) ) {
			$php_binary = PHP_BINDIR . '/php';
		}
		if ( '' === $php_binary ) {
			$php_binary = 'php';
		}

		$descriptors = array(
			0 => array( 'pipe', 'r' ),
			1 => array( 'pipe', 'w' ),
			2 => array( 'pipe', 'w' ),
		);
		$proc        = proc_open( array( $php_binary, $worker, $job_file ), $descriptors, $pipes, self::root_path() );
		if ( ! is_resource( $proc ) ) {
			@unlink( $job_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
			@unlink( $result_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
			return new WP_Error( 'backup_proc_failed', 'CLI プロセスを起動できませんでした。' );
		}

		fclose( $pipes[0] );
		$stdout = stream_get_contents( $pipes[1] );
		$stderr = stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );
		$exit_code = proc_close( $proc );

		$raw = is_file( $result_file ) ? (string) file_get_contents( $result_file ) : '';
		@unlink( $job_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
		@unlink( $result_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink

		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			$detail = trim( $stderr . ' ' . $stdout );
			if ( '' === $detail ) {
				$detail = 'exit code ' . (int) $exit_code;
			}
			/* translators: %s: Process error detail. */
			return new WP_Error( 'backup_cli_failed', sprintf( 'CLI コマンドの実行に失敗しました: %s', $detail ) );
		}
		if ( empty( $decoded['success'] ) ) {
			$message = isset( $decoded['message'] ) ? (string) $decoded['message'] : 'CLI コマンドでエラーが発生しました。';
			return new WP_Error( 'backup_cli_error', $message );
		}

		return isset( $decoded['data'] ) && is_array( $decoded['data'] ) ? $decoded['data'] : array();
	}
}
