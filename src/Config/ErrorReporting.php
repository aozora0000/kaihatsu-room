<?php
/**
 * Error reporting expression builder, option storage, and runtime application.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Config;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Stores error_reporting bitmasks in wp_options and applies them at runtime.
 */
class ErrorReporting {

	const OPTION = 'kaihatsu_room_error_reporting';

	/**
	 * Get the saved error_reporting bitmask, or null when not configured.
	 *
	 * @return int|null
	 */
	public static function get_mask() {
		$value = get_option( self::OPTION, null );
		if ( null === $value || '' === $value ) {
			return null;
		}
		$value = (string) $value;
		if ( ! preg_match( '/^[0-9]{1,10}$/', $value ) || (int) $value > 2147483647 ) {
			return null;
		}
		return (int) $value & self::all_errors_mask();
	}

	/**
	 * Current mask to display in the builder: saved option or runtime value.
	 *
	 * @return int
	 */
	public static function get_current_mask() {
		$saved = self::get_mask();
		return null !== $saved ? $saved : (int) ini_get( 'error_reporting' );
	}

	/**
	 * Save an evaluated error_reporting bitmask.
	 *
	 * @param int $mask Bitmask.
	 * @return bool
	 */
	public static function set_mask( $mask ) {
		return update_option( self::OPTION, (int) $mask, false );
	}

	/**
	 * Apply the saved error_reporting bitmask for the current request.
	 */
	public static function apply_runtime() {
		$mask = self::get_mask();
		if ( null === $mask ) {
			return;
		}
		error_reporting( $mask & self::all_errors_mask() );
	}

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
			return new WP_Error( 'error_reporting_empty', 'error_reporting を入力してください。' );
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
				'error_reporting_invalid',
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
					return new WP_Error( 'error_reporting_invalid', 'error_reporting の式が不正です。' );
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
						return new WP_Error( 'error_reporting_invalid', 'error_reporting の式が不正です。' );
					}
					++$j;
					while ( $j < $length && ( ' ' === $expression[ $j ] || "\t" === $expression[ $j ] ) ) {
						++$j;
					}
					if ( $j >= $length || ')' !== $expression[ $j ] ) {
						return new WP_Error( 'error_reporting_invalid', 'error_reporting の式が不正です。' );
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
				'error_reporting_invalid',
				'error_reporting は E_ALL や E_ALL & ~E_NOTICE のような定数・演算子の式、または整数で入力してください。'
			);
		}
		if ( empty( $tokens ) ) {
			return new WP_Error( 'error_reporting_empty', 'error_reporting を入力してください。' );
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
}
