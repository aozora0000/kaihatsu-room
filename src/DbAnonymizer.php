<?php
/**
 * Anonymizes personal information and email addresses in database dumps.
 *
 * Replacements preserve string length so serialized PHP data remains valid.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom;

defined( 'ABSPATH' ) || exit;

/**
 * Text and SQL anonymizer for DB dump/restore.
 */
class DbAnonymizer {

	/**
	 * Anonymize a string value.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	public static function sanitize_value( $value ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return $value;
		}
		$value = (string) preg_replace_callback(
			'/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/',
			static function ( $matches ) {
				return (string) preg_replace_callback(
					'/[A-Za-z0-9_%+\-]/',
					static function () {
						return 'x';
					},
					$matches[0]
				);
			},
			$value
		);
		$value = (string) preg_replace_callback(
			'/(?<![0-9A-Za-z])0\d{1,4}-\d{1,4}-\d{3,4}(?![0-9A-Za-z])/',
			static function ( $matches ) {
				return (string) preg_replace( '/\d/', '0', $matches[0] );
			},
			$value
		);
		$value = (string) preg_replace_callback(
			'/(?<![0-9A-Za-z])0\d{9,10}(?![0-9A-Za-z])/',
			static function ( $matches ) {
				return (string) preg_replace( '/\d/', '0', $matches[0] );
			},
			$value
		);
		$value = (string) preg_replace_callback(
			'/(?<![0-9A-Za-z])(?:\d{1,3}\.){3}\d{1,3}(?![0-9A-Za-z])/',
			static function ( $matches ) {
				return (string) preg_replace( '/\d/', '0', $matches[0] );
			},
			$value
		);
		$value = (string) preg_replace_callback(
			'/(〒?\s?)\d{3}-\d{4}/u',
			static function ( $matches ) {
				return $matches[1] . '000-0000';
			},
			$value
		);
		return $value;
	}

	/**
	 * Anonymize string literals in a SQL statement.
	 *
	 * @param string $sql SQL statement.
	 * @return string
	 */
	public static function anonymize_sql( $sql ) {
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
			$out  .= $quote . self::sanitize_value( $inner ) . $quote;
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
		$out = fopen( $tmp, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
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
						fwrite( $out, self::anonymize_sql( $statement . ';' ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
						$statement = '';
						continue;
					}
					$statement .= $char;
				}
			}
			if ( '' !== trim( $statement ) ) {
				fwrite( $out, self::anonymize_sql( $statement ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
			}
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		} finally {
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
		return $tmp;
	}
}
