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
		'error_reporting'     => array(
			'type' => 'error_reporting',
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
	 * PHP error level constants with Japanese descriptions.
	 *
	 * E_STRICT is defined as a literal to avoid PHP 8.4+ constant deprecations.
	 *
	 * @return array<string,array{value:int,desc:string}>
	 */
	public static function error_constants() {
		return array(
			'E_ERROR'             => array(
				'value' => 1,
				'desc'  => '致命的な実行時エラー（スクリプト実行停止）',
			),
			'E_WARNING'           => array(
				'value' => 2,
				'desc'  => '実行時の警告（処理は継続）',
			),
			'E_PARSE'             => array(
				'value' => 4,
				'desc'  => 'コンパイル時の構文エラー',
			),
			'E_NOTICE'            => array(
				'value' => 8,
				'desc'  => '実行時の注意（未定義変数など）',
			),
			'E_CORE_ERROR'        => array(
				'value' => 16,
				'desc'  => 'PHP 起動時の致命的エラー',
			),
			'E_CORE_WARNING'      => array(
				'value' => 32,
				'desc'  => 'PHP 起動時の警告',
			),
			'E_COMPILE_ERROR'     => array(
				'value' => 64,
				'desc'  => 'コンパイル時の致命的エラー',
			),
			'E_COMPILE_WARNING'   => array(
				'value' => 128,
				'desc'  => 'コンパイル時の警告',
			),
			'E_USER_ERROR'        => array(
				'value' => 256,
				'desc'  => 'ユーザー定義の致命的エラー',
			),
			'E_USER_WARNING'      => array(
				'value' => 512,
				'desc'  => 'ユーザー定義の警告',
			),
			'E_USER_NOTICE'       => array(
				'value' => 1024,
				'desc'  => 'ユーザー定義の注意',
			),
			'E_STRICT'            => array(
				'value' => 2048,
				'desc'  => 'PHP 8.4 で非推奨・削除（E_ALL に含まれない環境あり）',
			),
			'E_RECOVERABLE_ERROR' => array(
				'value' => 4096,
				'desc'  => '捕捉可能な致命的エラー',
			),
			'E_DEPRECATED'        => array(
				'value' => 8192,
				'desc'  => '非推奨機能の警告',
			),
			'E_USER_DEPRECATED'   => array(
				'value' => 16384,
				'desc'  => 'ユーザー定義の非推奨警告',
			),
		);
	}

	/**
	 * Runtime E_ALL mask.
	 *
	 * @return int
	 */
	public static function all_errors_mask() {
		return defined( 'E_ALL' ) ? (int) E_ALL : 32767;
	}

	/**
	 * Preset expressions for the error_reporting builder.
	 *
	 * @return array<string,array{label:string,expression:string}>
	 */
	public static function error_reporting_presets() {
		return array(
			'all'                    => array(
				'label'      => '開発環境：すべて出力（PHP 8.0以降のデフォルト）',
				'expression' => 'E_ALL',
			),
			'production'             => array(
				'label'      => '本番環境（従来型）：Notice と非推奨警告だけ除外',
				'expression' => 'E_ALL & ~E_NOTICE & ~E_DEPRECATED',
			),
			'compatibility'          => array(
				'label'      => '互換性チェック用：Warning と Deprecated だけ拾う',
				'expression' => 'E_WARNING | E_DEPRECATED',
			),
			'fatal'                  => array(
				'label'      => '致命的エラー系のみ抽出（Fatal / Parse / Core / Compile）',
				'expression' => 'E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR',
			),
			'toggle_notice'          => array(
				'label'      => 'XOR（^）で特定のレベルだけトグル（反転）',
				'expression' => 'E_ALL ^ E_NOTICE',
			),
			'exclude_warning'        => array(
				'label'      => '現在の設定から特定の警告だけを追加で除外',
				'expression' => 'error_reporting() & ~E_WARNING',
			),
		);
	}

	/**
	 * Build a readable expression from an error_reporting bitmask.
	 *
	 * @param int $mask Error reporting bitmask.
	 * @return string
	 */
	public static function error_reporting_expression( $mask ) {
		$all_mask = self::all_errors_mask();
		$mask     = ( (int) $mask ) & $all_mask;
		if ( $mask === $all_mask ) {
			return 'E_ALL';
		}
		$checked   = array();
		$unchecked = array();
		foreach ( self::error_constants() as $name => $constant ) {
			$value = (int) $constant['value'];
			if ( ( $value & $all_mask ) !== $value ) {
				continue;
			}
			if ( ( $mask & $value ) === $value ) {
				$checked[] = $name;
			} else {
				$unchecked[] = $name;
			}
		}
		if ( empty( $checked ) ) {
			return '0';
		}
		if ( count( $checked ) > count( $unchecked ) ) {
			$parts = array();
			foreach ( $unchecked as $name ) {
				$parts[] = '~' . $name;
			}
			return 'E_ALL & ' . implode( ' & ', $parts );
		}
		return implode( ' | ', $checked );
	}

	/**
	 * Safely evaluate an error_reporting expression with constants/operators.
	 *
	 * @param string   $expression Expression.
	 * @param int|null $base_mask  Value returned by error_reporting(). Null uses ini_get().
	 * @return string|WP_Error Integer bitmask string or WP_Error.
	 */
	public static function evaluate_error_reporting_expression( $expression, $base_mask = null ) {
		$expression = trim( (string) $expression );
		if ( '' === $expression ) {
			return new WP_Error( 'php_ini_empty', 'error_reporting を入力してください。' );
		}
		$tokens = self::tokenize_error_reporting( $expression );
		if ( is_wp_error( $tokens ) ) {
			return $tokens;
		}
		$base  = null === $base_mask ? (int) ini_get( 'error_reporting' ) : (int) $base_mask;
		$index = 0;
		$error = false;
		$value = self::parse_error_reporting_or( $tokens, $index, $error, $base );
		if ( $error || null === $value || count( $tokens ) !== $index ) {
			return new WP_Error(
				'php_ini_invalid_error_reporting',
				'error_reporting は E_ALL や E_ALL & ~E_NOTICE のような定数・演算子の式、または整数で入力してください。'
			);
		}
		return (string) ( $value & self::all_errors_mask() );
	}

	/**
	 * Tokenize an error_reporting expression.
	 *
	 * @param string $expression Expression.
	 * @return array<int,array{type:string,value:string|int}>|WP_Error
	 */
	private static function tokenize_error_reporting( $expression ) {
		$tokens = array();
		$length = strlen( $expression );
		$i      = 0;
		while ( $i < $length ) {
			$char = $expression[ $i ];
			if ( ' ' === $char || "\t" === $char || "\n" === $char || "\r" === $char ) {
				++$i;
				continue;
			}
			if ( preg_match( '/[0-9]/', $char ) ) {
				$start = $i;
				while ( $i < $length && preg_match( '/[0-9]/', $expression[ $i ] ) ) {
					++$i;
				}
				$number = substr( $expression, $start, $i - $start );
				if ( strlen( $number ) > 10 || (int) $number > 2147483647 ) {
					return new WP_Error( 'php_ini_invalid_error_reporting', 'error_reporting の式が不正です。' );
				}
				$tokens[] = array(
					'type'  => 'num',
					'value' => (int) $number,
				);
				continue;
			}
			if ( preg_match( '/[A-Za-z_]/', $char ) ) {
				$start = $i;
				while ( $i < $length && preg_match( '/[A-Za-z0-9_]/', $expression[ $i ] ) ) {
					++$i;
				}
				$word = strtoupper( substr( $expression, $start, $i - $start ) );
				if ( 'ERROR_REPORTING' === $word ) {
					$j = $i;
					while ( $j < $length && ( ' ' === $expression[ $j ] || "\t" === $expression[ $j ] ) ) {
						++$j;
					}
					if ( $j >= $length || '(' !== $expression[ $j ] ) {
						return new WP_Error( 'php_ini_invalid_error_reporting', 'error_reporting の式が不正です。' );
					}
					++$j;
					while ( $j < $length && ( ' ' === $expression[ $j ] || "\t" === $expression[ $j ] ) ) {
						++$j;
					}
					if ( $j >= $length || ')' !== $expression[ $j ] ) {
						return new WP_Error( 'php_ini_invalid_error_reporting', 'error_reporting の式が不正です。' );
					}
					$i        = $j + 1;
					$tokens[] = array(
						'type'  => 'base',
						'value' => '',
					);
					continue;
				}
				$tokens[] = array(
					'type'  => 'const',
					'value' => $word,
				);
				continue;
			}
			if ( false !== strpos( '&|^~()', $char ) ) {
				$tokens[] = array(
					'type'  => 'op',
					'value' => $char,
				);
				++$i;
				continue;
			}
			return new WP_Error(
				'php_ini_invalid_error_reporting',
				'error_reporting は E_ALL や E_ALL & ~E_NOTICE のような定数・演算子の式、または整数で入力してください。'
			);
		}
		if ( empty( $tokens ) ) {
			return new WP_Error( 'php_ini_empty', 'error_reporting を入力してください。' );
		}
		return $tokens;
	}

	/**
	 * Parse an OR expression.
	 *
	 * @param array<int,array{type:string,value:string|int}> $tokens Tokens.
	 * @param int                                            $index  Token index.
	 * @param bool                                           $error  Error flag.
	 * @param int                                            $base   Base mask for error_reporting().
	 * @return int|null
	 */
	private static function parse_error_reporting_or( $tokens, &$index, &$error, $base ) {
		$left = self::parse_error_reporting_xor( $tokens, $index, $error, $base );
		if ( null === $left || $error ) {
			return null;
		}
		while ( isset( $tokens[ $index ] ) && 'op' === $tokens[ $index ]['type'] && '|' === $tokens[ $index ]['value'] ) {
			++$index;
			$right = self::parse_error_reporting_xor( $tokens, $index, $error, $base );
			if ( null === $right || $error ) {
				return null;
			}
			$left |= $right;
		}
		return $left;
	}

	/**
	 * Parse a XOR expression.
	 *
	 * @param array<int,array{type:string,value:string|int}> $tokens Tokens.
	 * @param int                                            $index  Token index.
	 * @param bool                                           $error  Error flag.
	 * @param int                                            $base   Base mask for error_reporting().
	 * @return int|null
	 */
	private static function parse_error_reporting_xor( $tokens, &$index, &$error, $base ) {
		$left = self::parse_error_reporting_and( $tokens, $index, $error, $base );
		if ( null === $left || $error ) {
			return null;
		}
		while ( isset( $tokens[ $index ] ) && 'op' === $tokens[ $index ]['type'] && '^' === $tokens[ $index ]['value'] ) {
			++$index;
			$right = self::parse_error_reporting_and( $tokens, $index, $error, $base );
			if ( null === $right || $error ) {
				return null;
			}
			$left ^= $right;
		}
		return $left;
	}

	/**
	 * Parse an AND expression.
	 *
	 * @param array<int,array{type:string,value:string|int}> $tokens Tokens.
	 * @param int                                            $index  Token index.
	 * @param bool                                           $error  Error flag.
	 * @param int                                            $base   Base mask for error_reporting().
	 * @return int|null
	 */
	private static function parse_error_reporting_and( $tokens, &$index, &$error, $base ) {
		$left = self::parse_error_reporting_unary( $tokens, $index, $error, $base );
		if ( null === $left || $error ) {
			return null;
		}
		while ( isset( $tokens[ $index ] ) && 'op' === $tokens[ $index ]['type'] && '&' === $tokens[ $index ]['value'] ) {
			++$index;
			$right = self::parse_error_reporting_unary( $tokens, $index, $error, $base );
			if ( null === $right || $error ) {
				return null;
			}
			$left &= $right;
		}
		return $left;
	}

	/**
	 * Parse a unary NOT expression.
	 *
	 * @param array<int,array{type:string,value:string|int}> $tokens Tokens.
	 * @param int                                            $index  Token index.
	 * @param bool                                           $error  Error flag.
	 * @param int                                            $base   Base mask for error_reporting().
	 * @return int|null
	 */
	private static function parse_error_reporting_unary( $tokens, &$index, &$error, $base ) {
		if ( isset( $tokens[ $index ] ) && 'op' === $tokens[ $index ]['type'] && '~' === $tokens[ $index ]['value'] ) {
			++$index;
			$value = self::parse_error_reporting_unary( $tokens, $index, $error, $base );
			if ( null === $value || $error ) {
				return null;
			}
			return ~$value;
		}
		return self::parse_error_reporting_primary( $tokens, $index, $error, $base );
	}

	/**
	 * Parse a number, constant, base call, or parenthesized expression.
	 *
	 * @param array<int,array{type:string,value:string|int}> $tokens Tokens.
	 * @param int                                            $index  Token index.
	 * @param bool                                           $error  Error flag.
	 * @param int                                            $base   Base mask for error_reporting().
	 * @return int|null
	 */
	private static function parse_error_reporting_primary( $tokens, &$index, &$error, $base ) {
		if ( ! isset( $tokens[ $index ] ) ) {
			$error = true;
			return null;
		}
		$token = $tokens[ $index ];
		if ( 'num' === $token['type'] ) {
			++$index;
			return (int) $token['value'];
		}
		if ( 'base' === $token['type'] ) {
			++$index;
			return $base;
		}
		if ( 'const' === $token['type'] ) {
			++$index;
			if ( 'E_ALL' === $token['value'] ) {
				return self::all_errors_mask();
			}
			$constants = self::error_constants();
			if ( isset( $constants[ $token['value'] ] ) ) {
				return (int) $constants[ $token['value'] ]['value'];
			}
			$error = true;
			return null;
		}
		if ( 'op' === $token['type'] && '(' === $token['value'] ) {
			++$index;
			$value = self::parse_error_reporting_or( $tokens, $index, $error, $base );
			if ( null === $value || $error || ! isset( $tokens[ $index ] ) || 'op' !== $tokens[ $index ]['type'] || ')' !== $tokens[ $index ]['value'] ) {
				$error = true;
				return null;
			}
			++$index;
			return $value;
		}
		$error = true;
		return null;
	}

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

		if ( 'error_reporting' === $rule['type'] ) {
			return self::evaluate_error_reporting_expression( $value );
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
