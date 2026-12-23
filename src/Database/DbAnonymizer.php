<?php
/**
 * Anonymizes personal information and email addresses in database dumps.
 *
 * Replacements preserve string length so serialized PHP data remains valid.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Text and SQL anonymizer for DB dump/restore.
 */
class DbAnonymizer {

	const OPTION_RULES = 'kaihatsu_room_anonymize_rules';

	/**
	 * Static cache for resolved rules.
	 *
	 * @var array<int,array{hook:string,pattern:string,replace_pattern:string,replace_data:string,random:bool}>|null
	 */
	private static $rules_cache = null;

	/**
	 * Default anonymization rules (same behavior as the original sanitizer).
	 *
	 * @return array<int,array{hook:string,pattern:string,replace_pattern:string,replace_data:string,random:bool}>
	 */
	public static function default_rules() {
		return array(
			array(
				'hook'            => 'email',
				'pattern'         => '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/',
				'replace_pattern' => '/[A-Za-z0-9_%+\-]/',
				'replace_data'    => 'x',
				'random'          => false,
			),
			array(
				'hook'            => 'phone',
				'pattern'         => '/(?<![0-9A-Za-z])0\d{1,4}-\d{1,4}-\d{3,4}(?![0-9A-Za-z])/',
				'replace_pattern' => '/\d/',
				'replace_data'    => '0',
				'random'          => false,
			),
			array(
				'hook'            => 'mobile',
				'pattern'         => '/(?<![0-9A-Za-z])0\d{9,10}(?![0-9A-Za-z])/',
				'replace_pattern' => '/\d/',
				'replace_data'    => '0',
				'random'          => false,
			),
			array(
				'hook'            => 'ipv4',
				'pattern'         => '/(?<![0-9A-Za-z])(?:\d{1,3}\.){3}\d{1,3}(?![0-9A-Za-z])/',
				'replace_pattern' => '/\d/',
				'replace_data'    => '0',
				'random'          => false,
			),
			array(
				'hook'            => 'postal',
				'pattern'         => '/\d{3}-\d{4}/',
				'replace_pattern' => '/\d/',
				'replace_data'    => '0',
				'random'          => false,
			),
		);
	}

	/**
	 * Current anonymization rules (stored settings or defaults).
	 *
	 * @return array<int,array{hook:string,pattern:string,replace_pattern:string,replace_data:string,random:bool}>
	 */
	public static function get_rules() {
		if ( null !== self::$rules_cache ) {
			return self::$rules_cache;
		}
		$stored = get_option( self::OPTION_RULES, null );
		if ( null === $stored ) {
			$rules = self::default_rules();
		} elseif ( is_array( $stored ) ) {
			$rules = array();
			foreach ( $stored as $rule ) {
				$normalized = self::normalize_rule( $rule );
				if ( null !== $normalized ) {
					$rules[] = $normalized;
				}
			}
			if ( ! empty( $stored ) && empty( $rules ) ) {
				$rules = self::default_rules();
			}
		} else {
			$rules = self::default_rules();
		}
		$filtered = apply_filters( 'kaihatsu_room_anonymize_rules', $rules );
		if ( ! is_array( $filtered ) ) {
			$filtered = self::default_rules();
		}
		$compiled = array();
		foreach ( $filtered as $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}
			$rule = apply_filters( 'kaihatsu_room_anonymize_rule', $rule );
			if ( ! empty( $rule['hook'] ) ) {
				$rule = apply_filters( 'kaihatsu_room_anonymize_rule_' . sanitize_key( (string) $rule['hook'] ), $rule );
			}
			$normalized = self::normalize_rule( $rule );
			if ( null !== $normalized ) {
				$compiled[] = $normalized;
			}
		}
		self::$rules_cache = $compiled;
		return self::$rules_cache;
	}

	/**
	 * Clear the resolved rules cache.
	 */
	public static function clear_cache() {
		self::$rules_cache = null;
	}

	/**
	 * Validate raw rule rows and return normalized rules.
	 *
	 * @param array $raw Raw rule rows.
	 * @return array<int,array{hook:string,pattern:string,replace_pattern:string,replace_data:string,random:bool}>|\WP_Error
	 */
	public static function validate_rules( $raw ) {
		if ( ! is_array( $raw ) ) {
			return new \WP_Error( 'invalid_anonymize_rule', '無害化ルールの形式が不正です。' );
		}
		$rules = array();
		$seen  = array();
		$row   = 0;
		foreach ( $raw as $entry ) {
			++$row;
			if ( ! is_array( $entry ) ) {
				continue;
			}
			$hook            = isset( $entry['hook'] ) ? (string) $entry['hook'] : '';
			$pattern         = isset( $entry['pattern'] ) ? (string) $entry['pattern'] : '';
			$replace_pattern = isset( $entry['replace_pattern'] ) ? (string) $entry['replace_pattern'] : '';
			$replace_data    = isset( $entry['replace_data'] ) ? (string) $entry['replace_data'] : '';
			$random          = ! empty( $entry['random'] );
			if ( '' === trim( $hook ) && '' === trim( $pattern ) && '' === trim( $replace_pattern ) && '' === trim( $replace_data ) && ! $random ) {
				continue;
			}
			$normalized = self::normalize_rule( $entry );
			if ( null === $normalized ) {
				return new \WP_Error(
					'invalid_anonymize_rule',
					sprintf( '無害化ルール %d 行目の入力が不正です。フック名と正規表現を確認してください。', $row )
				);
			}
			if ( isset( $seen[ $normalized['hook'] ] ) ) {
				return new \WP_Error(
					'invalid_anonymize_rule',
					sprintf( '無害化ルールのフック名「%s」が重複しています。', $normalized['hook'] )
				);
			}
			$seen[ $normalized['hook'] ] = true;
			$rules[]                     = $normalized;
		}
		return $rules;
	}

	/**
	 * Normalize and validate one rule.
	 *
	 * @param mixed $rule Raw rule.
	 * @return array{hook:string,pattern:string,replace_pattern:string,replace_data:string,random:bool}|null
	 */
	private static function normalize_rule( $rule ) {
		if ( ! is_array( $rule ) ) {
			return null;
		}
		$hook            = isset( $rule['hook'] ) ? sanitize_key( (string) $rule['hook'] ) : '';
		$pattern         = isset( $rule['pattern'] ) ? trim( (string) $rule['pattern'] ) : '';
		$replace_pattern = isset( $rule['replace_pattern'] ) ? trim( (string) $rule['replace_pattern'] ) : '';
		$replace_data    = isset( $rule['replace_data'] ) ? (string) $rule['replace_data'] : '';
		$random          = ! empty( $rule['random'] );
		if ( '' === $hook || '' === $pattern || ! self::is_valid_regex( $pattern ) ) {
			return null;
		}
		if ( '' !== $replace_pattern && ! self::is_valid_regex( $replace_pattern ) ) {
			return null;
		}
		return array(
			'hook'            => $hook,
			'pattern'         => $pattern,
			'replace_pattern' => $replace_pattern,
			'replace_data'    => $replace_data,
			'random'          => $random,
		);
	}

	/**
	 * Whether a PCRE pattern is valid.
	 *
	 * @param string $pattern Pattern including delimiters.
	 * @return bool
	 */
	private static function is_valid_regex( $pattern ) {
		if ( '' === $pattern ) {
			return false;
		}
		return false !== @preg_match( $pattern, '' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	/**
	 * Save anonymization rules.
	 *
	 * @param array $raw Raw rule rows.
	 * @return true|\WP_Error
	 */
	public static function save_rules( $raw ) {
		$rules = self::validate_rules( $raw );
		if ( is_wp_error( $rules ) ) {
			return $rules;
		}
		update_option( self::OPTION_RULES, $rules, false );
		self::clear_cache();
		return true;
	}

	/**
	 * Delete custom rules and restore defaults.
	 */
	public static function reset_defaults() {
		delete_option( self::OPTION_RULES );
		self::clear_cache();
	}

	/**
	 * Anonymize a string value.
	 *
	 * @param mixed      $value Value.
	 * @param array|null $rules Optional preloaded rules.
	 * @return mixed
	 */
	public static function sanitize_value( $value, $rules = null ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return $value;
		}
		if ( null === $rules ) {
			$rules = self::get_rules();
		}
		foreach ( (array) $rules as $rule ) {
			if ( empty( $rule['pattern'] ) || ! is_string( $rule['pattern'] ) ) {
				continue;
			}
			$replaced = preg_replace_callback(
				$rule['pattern'],
				static function ( $matches ) use ( $rule ) {
					return self::replace_match( $matches[0], $rule );
				},
				$value
			);
			if ( null !== $replaced ) {
				$value = $replaced;
			}
		}
		return $value;
	}

	/**
	 * Apply one rule to a matched value.
	 *
	 * @param string $match Matched text.
	 * @param array  $rule  Rule.
	 * @return string
	 */
	private static function replace_match( $match, $rule ) {
		$replace_pattern = isset( $rule['replace_pattern'] ) ? (string) $rule['replace_pattern'] : '';
		$replace_data    = isset( $rule['replace_data'] ) ? (string) $rule['replace_data'] : '';
		$random          = ! empty( $rule['random'] );

		if ( '' !== $replace_pattern ) {
			if ( $random ) {
				$replaced = preg_replace_callback(
					$replace_pattern,
					static function ( $matches ) {
						return self::random_string( $matches[0] );
					},
					$match
				);
			} else {
				$replaced = preg_replace( $replace_pattern, $replace_data, $match );
			}
			return null === $replaced ? $match : $replaced;
		}
		if ( $random ) {
			return self::random_string( $match );
		}
		return $replace_data;
	}

	/**
	 * Replace alphabetic and numeric characters with same-class random characters.
	 *
	 * Non-alphanumeric characters (punctuation, symbols, whitespace) are kept so
	 * length and basic formatting are preserved.
	 *
	 * @param string $text Source text.
	 * @return string
	 */
	private static function random_string( $text ) {
		$text   = (string) $text;
		$length = strlen( $text );
		$out    = '';
		for ( $i = 0; $i < $length; $i++ ) {
			$char = $text[ $i ];
			if ( ctype_digit( $char ) ) {
				$pool = '0123456789';
			} elseif ( ctype_upper( $char ) ) {
				$pool = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
			} elseif ( ctype_lower( $char ) ) {
				$pool = 'abcdefghijklmnopqrstuvwxyz';
			} else {
				$out .= $char;
				continue;
			}
			$out .= $pool[ random_int( 0, strlen( $pool ) - 1 ) ];
		}
		return $out;
	}

	/**
	 * Anonymize string literals in a SQL statement.
	 *
	 * @param string     $sql   SQL statement.
	 * @param array|null $rules Optional preloaded rules.
	 * @return string
	 */
	public static function anonymize_sql( $sql, $rules = null ) {
		$sql    = (string) $sql;
		$length = strlen( $sql );
		$out    = '';
		$i      = 0;
		while ( $i < $length ) {
			$char = $sql[ $i ];
			if ( "'" !== $char && '"' !== $char ) {
				$out .= $char;
				++$i;
				continue;
			}
			$quote = $char;
			$start = $i;
			++$i;
			while ( $i < $length ) {
				$current = $sql[ $i ];
				if ( '\\' === $current ) {
					$i += 2;
					continue;
				}
				if ( $current === $quote ) {
					if ( $i + 1 < $length && $sql[ $i + 1 ] === $quote ) {
						$i += 2;
						continue;
					}
					++$i;
					break;
				}
				++$i;
			}
			$literal = substr( $sql, $start, $i - $start );
			if ( strlen( $literal ) < 2 || substr( $literal, -1 ) !== $quote ) {
				$out .= $literal;
				continue;
			}
			$inner = substr( $literal, 1, -1 );
			$out  .= $quote . self::sanitize_value( $inner, $rules ) . $quote;
		}
		return $out;
	}

	/**
	 * Write a sanitized copy of a SQL file.
	 *
	 * @param string $source Source SQL file.
	 * @return string|WP_Error Temporary sanitized file path.
	 */
	public static function sanitize_sql_file( $source ) {
		$tmp = tempnam( get_temp_dir(), 'ddk-anon-' );
		if ( false === $tmp || '' === $tmp ) {
			return new \WP_Error( 'db_anonymize_temp', '無害化用の一時ファイルを作成できませんでした。' );
		}
		$rules = self::get_rules();
		$out   = fopen( $tmp, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! is_resource( $out ) ) {
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
			return new \WP_Error( 'db_anonymize_temp', '無害化用の一時ファイルを作成できませんでした。' );
		}
		try {
			$handle = fopen( $source, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
			if ( ! is_resource( $handle ) ) {
				return new \WP_Error( 'db_anonymize_read', 'SQL ファイルを読み込めませんでした。' );
			}
			$in_string = '';
			$statement = '';
			while ( ! feof( $handle ) ) {
				$chunk = fread( $handle, 65536 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
				if ( false === $chunk ) {
					break;
				}
				$chunk_len = strlen( $chunk );
				for ( $i = 0; $i < $chunk_len; $i++ ) {
					$char = $chunk[ $i ];
					if ( '' !== $in_string ) {
						$statement .= $char;
						if ( '\\' === $char && $i + 1 < $chunk_len ) {
							$statement .= $chunk[ ++$i ];
						} elseif ( $char === $in_string ) {
							if ( $i + 1 < $chunk_len && $chunk[ $i + 1 ] === $in_string ) {
								$statement .= $chunk[ ++$i ];
							} else {
								$in_string = '';
							}
						}
						continue;
					}
					if ( "'" === $char || '"' === $char ) {
						$in_string = $char;
					}
					if ( ';' === $char ) {
						fwrite( $out, self::anonymize_sql( $statement . ';', $rules ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
						$statement = '';
						continue;
					}
					$statement .= $char;
				}
			}
			if ( '' !== trim( $statement ) ) {
				fwrite( $out, self::anonymize_sql( $statement, $rules ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
			}
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		} finally {
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
		return $tmp;
	}
}
