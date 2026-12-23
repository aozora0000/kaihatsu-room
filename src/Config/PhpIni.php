<?php
/**
 * Safe editor for PHP runtime settings in .htaccess or .user.ini.
 *
 * Apache module (mod_php) uses php_value in .htaccess. PHP-FPM / CGI and
 * other SAPIs where php_value is unavailable use .user.ini instead.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Config;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and safely updates managed PHP runtime settings.
 */
class PhpIni {

	const MARKER_BEGIN = 'BEGIN 開発室 (kaihatsu-room)';
	const MARKER_END   = 'END 開発室 (kaihatsu-room)';

	/**
	 * Managed directives and their validation rules.
	 *
	 * @var array<string,array<string,bool|string>>
	 */
	const DIRECTIVES = array(
		'memory_limit'        => array(
			'type'            => 'size',
			'allow_unlimited' => true,
		),
		'post_max_size'       => array(
			'type'            => 'size',
			'allow_unlimited' => false,
		),
		'upload_max_filesize' => array(
			'type'            => 'size',
			'allow_unlimited' => false,
		),
		'max_execution_time'  => array(
			'type'           => 'seconds',
			'allow_negative' => false,
		),
		'max_input_time'      => array(
			'type'           => 'seconds',
			'allow_negative' => true,
		),
		'display_errors'      => array(
			'type' => 'bool',
		),
		'display_startup_errors' => array(
			'type' => 'bool',
		),
		'log_errors'          => array(
			'type' => 'bool',
		),
	);

	/**
	 * Whether php_value can be used in .htaccess on this server.
	 *
	 * @return bool
	 */
	public static function supports_htaccess() {
		$sapi      = strtolower( (string) PHP_SAPI );
		$supported = in_array( $sapi, array( 'apache', 'apache2handler', 'apache2filter' ), true );
		return (bool) apply_filters( 'kaihatsu_room_php_ini_use_htaccess', $supported );
	}

	/**
	 * Selected target format for the current server.
	 *
	 * @return string 'htaccess' or 'user_ini'.
	 */
	public static function target() {
		return self::supports_htaccess() ? 'htaccess' : 'user_ini';
	}

	/**
	 * Path of the settings file for a target.
	 *
	 * @param string $target Optional target ('htaccess' or 'user_ini').
	 * @return string Path.
	 */
	public static function get_path( $target = '' ) {
		$target = '' === $target ? self::target() : $target;
		return ABSPATH . ( 'htaccess' === $target ? '.htaccess' : '.user.ini' );
	}

	/**
	 * Marker lines for a target.
	 *
	 * @param string $target Target.
	 * @return string[] Begin and end markers.
	 */
	private static function markers( $target ) {
		$prefix = 'htaccess' === $target ? '#' : ';';
		return array(
			$prefix . ' ' . self::MARKER_BEGIN,
			$prefix . ' ' . self::MARKER_END,
		);
	}

	/**
	 * Format a single directive line for a target.
	 *
	 * @param string $name   Directive name.
	 * @param string $value  Directive value.
	 * @param string $target Optional target.
	 * @return string Directive line.
	 */
	public static function directive_line( $name, $value, $target = '' ) {
		$target = '' === $target ? self::target() : $target;
		if ( 'htaccess' === $target ) {
			return 'php_value ' . $name . ' ' . $value;
		}
		return $name . ' = ' . $value;
	}

	/**
	 * Whether the target file can be written.
	 *
	 * @param string $path File path.
	 * @return bool
	 */
	private static function is_writable_path( $path ) {
		if ( file_exists( $path ) ) {
			return is_writable( $path );
		}
		return is_writable( dirname( $path ) );
	}

	/**
	 * Current values for the settings form.
	 *
	 * @return array<string,mixed>
	 */
	public static function get_state() {
		$target       = self::target();
		$other_target = 'htaccess' === $target ? 'user_ini' : 'htaccess';
		$path         = self::get_path( $target );
		$stored       = self::get_block_values( $path, $target );
		$values       = array();
		$effective    = array();

		foreach ( array_keys( self::DIRECTIVES ) as $name ) {
			$effective[ $name ] = (string) ini_get( $name );
			if ( 'bool' === self::DIRECTIVES[ $name ]['type'] ) {
				$values[ $name ] = isset( $stored[ $name ] ) ? self::normalize_bool_label( $stored[ $name ] ) : self::normalize_bool_label( $effective[ $name ] );
			} else {
				$values[ $name ] = isset( $stored[ $name ] ) ? $stored[ $name ] : $effective[ $name ];
			}
		}

		return array(
			'target'     => $target,
			'sapi'       => (string) PHP_SAPI,
			'path'       => $path,
			'other_path' => self::get_path( $other_target ),
			'writable'   => self::is_writable_path( $path ),
			'values'     => $values,
			'effective'  => $effective,
		);
	}

	/**
	 * Read values from the managed block.
	 *
	 * @param string $path   File path.
	 * @param string $target Target format.
	 * @return array<string,string>
	 */
	private static function get_block_values( $path, $target ) {
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return array();
		}
		$content = @file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $content ) {
			return array();
		}
		$block = self::extract_block( $content, $target );
		if ( '' === $block ) {
			return array();
		}

		$values = array();
		$names  = implode( '|', array_map( 'preg_quote', array_keys( self::DIRECTIVES ) ) );
		if ( 'htaccess' === $target ) {
			$pattern = '/^\s*php_value\s+(' . $names . ')\s+(\S+)\s*$/mi';
		} else {
			$pattern = '/^\s*(' . $names . ')\s*=\s*([^\s;]+)\s*$/mi';
		}
		if ( preg_match_all( $pattern, $block, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$name = strtolower( $match[1] );
				if ( isset( self::DIRECTIVES[ $name ] ) ) {
					$values[ $name ] = $match[2];
				}
			}
		}
		return $values;
	}

	/**
	 * Extract the managed block from file content.
	 *
	 * @param string $content File content.
	 * @param string $target  Target format.
	 * @return string Block or empty string.
	 */
	private static function extract_block( $content, $target ) {
		$markers = self::markers( $target );
		$start   = strpos( $content, $markers[0] );
		if ( false === $start ) {
			return '';
		}
		$end = strpos( $content, $markers[1], $start );
		if ( false === $end ) {
			return '';
		}
		return substr( $content, $start, $end + strlen( $markers[1] ) - $start );
	}

	/**
	 * Remove an existing managed block from file content.
	 *
	 * @param string $content File content.
	 * @param string $target  Target format.
	 * @return string Content without the managed block.
	 */
	private static function remove_block( $content, $target ) {
		$markers = self::markers( $target );
		$start   = strpos( $content, $markers[0] );
		if ( false === $start ) {
			return $content;
		}
		$end = strpos( $content, $markers[1], $start );
		if ( false === $end ) {
			return $content;
		}
		$end += strlen( $markers[1] );
		if ( "\r\n" === substr( $content, $end, 2 ) ) {
			$end += 2;
		} elseif ( "\n" === substr( $content, $end, 1 ) ) {
			++$end;
		}
		return substr( $content, 0, $start ) . substr( $content, $end );
	}

	/**
	 * Persist all managed directives into the server-appropriate file.
	 *
	 * @param array<string,string> $values Values keyed by directive name.
	 * @return true|WP_Error
	 */
	public static function update( $values ) {
		$normalized = array();
		foreach ( array_keys( self::DIRECTIVES ) as $name ) {
			$raw   = isset( $values[ $name ] ) ? $values[ $name ] : '';
			$value = self::normalize_value( $name, $raw );
			if ( is_wp_error( $value ) ) {
				return $value;
			}
			$normalized[ $name ] = $value;
		}

		if ( self::to_bytes( $normalized['upload_max_filesize'] ) > self::to_bytes( $normalized['post_max_size'] ) ) {
			return new WP_Error(
				'php_ini_upload_exceeds_post',
				'upload_max_filesize は post_max_size 以下にしてください。'
			);
		}

		$target = self::target();
		$path   = self::get_path( $target );
		if ( ! self::is_writable_path( $path ) ) {
			return new WP_Error(
				'php_ini_unwritable',
				sprintf( '%s に書き込み権限がありません。ファイルまたはディレクトリのパーミッションを確認してください。', $path )
			);
		}

		$content = is_file( $path ) ? @file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $content ) {
			return new WP_Error( 'php_ini_read', sprintf( '%s を読み込めませんでした。', basename( $path ) ) );
		}

		$markers = self::markers( $target );
		$lines   = array( $markers[0] );
		foreach ( $normalized as $name => $value ) {
			$lines[] = self::directive_line( $name, $value, $target );
		}
		$lines[] = $markers[1];
		$block   = implode( "\n", $lines ) . "\n";

		$new = rtrim( self::remove_block( $content, $target ) );
		$new = '' !== $new ? $new . "\n\n" . $block : $block;

		$written = self::write_atomic( $path, $new );
		if ( is_wp_error( $written ) ) {
			return $written;
		}

		// Remove our managed block from the file for the other SAPI format.
		$other_target = 'htaccess' === $target ? 'user_ini' : 'htaccess';
		$other_path   = self::get_path( $other_target );
		if ( is_file( $other_path ) && is_writable( $other_path ) ) {
			$other_content = @file_get_contents( $other_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( false !== $other_content ) {
				$cleaned = self::remove_block( $other_content, $other_target );
				if ( $cleaned !== $other_content ) {
					self::write_atomic( $other_path, rtrim( $cleaned ) . ( '' !== rtrim( $cleaned ) ? "\n" : '' ) );
				}
			}
		}

		return true;
	}

	/**
	 * Remove plugin-managed blocks from .htaccess and/or .user.ini.
	 *
	 * @param string $target 'all', 'htaccess', or 'user_ini'.
	 * @return string[]|WP_Error Restored file basenames, or WP_Error on failure.
	 */
	public static function restore( $target = 'all' ) {
		$targets = array( 'htaccess', 'user_ini' );
		if ( 'all' !== $target ) {
			if ( ! in_array( $target, $targets, true ) ) {
				return new WP_Error( 'php_ini_invalid_target', '復旧対象の指定が不正です。' );
			}
			$targets = array( $target );
		}

		$restored = array();
		foreach ( $targets as $target_name ) {
			$path = self::get_path( $target_name );
			if ( ! is_file( $path ) ) {
				continue;
			}
			if ( ! is_writable( $path ) ) {
				return new WP_Error(
					'php_ini_unwritable',
					sprintf( '%s に書き込み権限がありません。', basename( $path ) )
				);
			}
			$content = @file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( false === $content ) {
				return new WP_Error( 'php_ini_read', sprintf( '%s を読み込めませんでした。', basename( $path ) ) );
			}
			$cleaned = self::remove_block( $content, $target_name );
			if ( $cleaned === $content ) {
				continue;
			}
			$trimmed = rtrim( $cleaned );
			if ( '' === $trimmed ) {
				if ( ! @unlink( $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
					return new WP_Error( 'php_ini_write', sprintf( '%s の復旧に失敗しました。', basename( $path ) ) );
				}
			} else {
				$written = self::write_atomic( $path, $trimmed . "\n" );
				if ( is_wp_error( $written ) ) {
					return $written;
				}
			}
			$restored[] = basename( $path );
		}
		return $restored;
	}

	/**
	 * Atomically replace a file preserving its mode.
	 *
	 * @param string $path    File path.
	 * @param string $content New content.
	 * @return true|WP_Error
	 */
	private static function write_atomic( $path, $content ) {
		$tmp  = $path . '.kaihatsu-room.tmp';
		$mode = is_file( $path ) ? ( fileperms( $path ) & 0777 ) : 0644;
		if ( false === @file_put_contents( $tmp, $content, LOCK_EX ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return new WP_Error( 'php_ini_write', sprintf( '%s への書き込みに失敗しました。', basename( $path ) ) );
		}
		@chmod( $tmp, $mode ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! @rename( $tmp, $path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
			return new WP_Error( 'php_ini_write', sprintf( '%s の更新に失敗しました。', basename( $path ) ) );
		}
		return true;
	}

	/**
	 * Validate and normalize a directive value.
	 *
	 * @param string $name  Directive name.
	 * @param string $value Raw value from the form.
	 * @return string|WP_Error
	 */
	private static function normalize_value( $name, $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return new WP_Error( 'php_ini_empty', sprintf( '%s を入力してください。', $name ) );
		}

		$rule = self::DIRECTIVES[ $name ];
		if ( 'size' === $rule['type'] ) {
			if ( ! empty( $rule['allow_unlimited'] ) && '-1' === $value ) {
				return '-1';
			}
			if ( ! preg_match( '/^([1-9][0-9]{0,11})([KMG]?)$/i', $value, $matches ) ) {
				return new WP_Error(
					'php_ini_invalid_size',
					sprintf( '%s は 256M や 1G のような形式で入力してください。', $name )
				);
			}
			return $matches[1] . strtoupper( $matches[2] );
		}

		if ( 'bool' === $rule['type'] ) {
			$lower = strtolower( $value );
			if ( in_array( $lower, array( 'on', '1', 'true', 'yes' ), true ) ) {
				return 'On';
			}
			if ( in_array( $lower, array( 'off', '0', 'false', 'no' ), true ) ) {
				return 'Off';
			}
			return new WP_Error(
				'php_ini_invalid_bool',
				sprintf( '%s は On または Off で入力してください。', $name )
			);
		}

		if ( 'int' === $rule['type'] ) {
			if ( ! preg_match( '/^[0-9]{1,10}$/', $value ) || (int) $value > 2147483647 ) {
				return new WP_Error(
					'php_ini_invalid_int',
					sprintf( '%s は 0〜2147483647 の整数で入力してください。', $name )
				);
			}
			return (string) (int) $value;
		}

		if ( '-1' === $value && ! empty( $rule['allow_negative'] ) ) {
			return '-1';
		}
		if ( ! preg_match( '/^[0-9]{1,9}$/', $value ) ) {
			return new WP_Error(
				'php_ini_invalid_seconds',
				sprintf( '%s は 0 以上の整数（秒）で入力してください。', $name )
			);
		}
		return (string) (int) $value;
	}

	/**
	 * Normalize a truthy/falsy PHP ini value to On or Off.
	 *
	 * @param string $value Raw ini value.
	 * @return string On or Off.
	 */
	private static function normalize_bool_label( $value ) {
		$lower = strtolower( trim( (string) $value ) );
		return in_array( $lower, array( '1', 'on', 'true', 'yes' ), true ) ? 'On' : 'Off';
	}

	/**
	 * Convert a normalized PHP size value to bytes.
	 *
	 * @param string $value Normalized size value.
	 * @return float Bytes.
	 */
	private static function to_bytes( $value ) {
		if ( ! preg_match( '/^([0-9]+)([KMG]?)$/i', (string) $value, $matches ) ) {
			return 0.0;
		}
		$multipliers = array(
			''  => 1,
			'K' => 1024,
			'M' => 1048576,
			'G' => 1073741824,
		);
		$unit        = strtoupper( $matches[2] );
		return (float) $matches[1] * ( isset( $multipliers[ $unit ] ) ? $multipliers[ $unit ] : 1 );
	}
}
