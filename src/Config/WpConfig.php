<?php
/**
 * Safe editor for debug related settings in wp-config.php.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Config;

use KaihatsuRoom\Support\Storage;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and safely updates wp-config.php debug settings.
 */
class WpConfig {

	const MARKER_BEGIN        = '/* BEGIN 開発室 (kaihatsu-room) */';
	const MARKER_END          = '/* END 開発室 (kaihatsu-room) */';
	const LEGACY_MARKER_BEGIN = '/* BEGIN Dev Debug Kit */';
	const LEGACY_MARKER_END   = '/* END Dev Debug Kit */';

	/**
	 * Boolean define constants managed by the plugin, in display order.
	 */
	const CONSTANTS = array(
		'WP_DEBUG',
		'WP_DEBUG_DISPLAY',
		'WP_DEBUG_LOG',
		'SAVEQUERIES',
	);

	/**
	 * Locate wp-config.php.
	 *
	 * @return string Path or empty string.
	 */
	public static function get_path() {
		$candidates = array(
			ABSPATH . 'wp-config.php',
			dirname( ABSPATH ) . '/wp-config.php',
		);
		foreach ( $candidates as $path ) {
			if ( is_file( $path ) ) {
				return $path;
			}
		}
		return '';
	}

	/**
	 * Current effective values for the settings form.
	 *
	 * @return array<string,bool>
	 */
	public static function get_state() {
		return array(
			'WP_DEBUG'         => defined( 'WP_DEBUG' ) ? (bool) WP_DEBUG : false,
			'WP_DEBUG_DISPLAY' => defined( 'WP_DEBUG_DISPLAY' ) ? (bool) WP_DEBUG_DISPLAY : true,
			'WP_DEBUG_LOG'     => defined( 'WP_DEBUG_LOG' ) ? (bool) WP_DEBUG_LOG : false,
			'SAVEQUERIES'      => defined( 'SAVEQUERIES' ) ? (bool) SAVEQUERIES : false,
			'enable_wp_debug_mode_checks' => self::get_enable_wp_debug_mode_checks_state(),
		);
	}

	/**
	 * Read the wp_debug_mode ON/OFF setting from wp-config.php.
	 *
	 * @return bool True when wp_debug_mode() runs normally.
	 */
	private static function get_enable_wp_debug_mode_checks_state() {
		$path = self::get_path();
		if ( '' !== $path ) {
			$content = @file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged
			if ( is_string( $content ) && preg_match( '/\/\* BEGIN kaihatsu-room enable_wp_debug_mode_checks \*\/.*?return\s+(true|false)\s*;.*?\/\* END kaihatsu-room enable_wp_debug_mode_checks \*\//s', $content, $match ) ) {
				return 'true' === strtolower( $match[1] );
			}
		}
		return true;
	}

	/**
	 * Persist values into wp-config.php.
	 *
	 * @param array<string,bool> $values Values keyed by setting name.
	 * @return true|WP_Error
	 */
	public static function update( $values ) {
		$path = self::get_path();
		if ( '' === $path ) {
			return new WP_Error( 'ddk_config_missing', 'wp-config.php が見つかりませんでした。' );
		}
		if ( ! is_writable( $path ) ) {
			return new WP_Error(
				'ddk_config_unwritable',
				sprintf( '%s に書き込み権限がありません。ファイルのパーミッションを確認してください。', $path )
			);
		}

		$content = @file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $content ) {
			return new WP_Error( 'ddk_config_read', 'wp-config.php を読み込めませんでした。' );
		}

		$normalized = array();
		foreach ( array_merge( self::CONSTANTS, array( 'enable_wp_debug_mode_checks' ) ) as $key ) {
			$normalized[ $key ] = ! empty( $values[ $key ] );
		}
		// Stop wp_debug_mode() automatically when WP_DEBUG is enabled.
		$normalized['enable_wp_debug_mode_checks'] = empty( $normalized['WP_DEBUG'] );

		$new_content = self::apply_values( $content, $normalized );

		// Validate PHP syntax before writing.
		try {
			token_get_all( $new_content, TOKEN_PARSE );
		} catch ( \ParseError $e ) {
			return new WP_Error(
				'ddk_config_parse',
				'生成された wp-config.php の構文にエラーがあるため書き込みを中止しました: ' . $e->getMessage()
			);
		}

		// Keep the very first backup in the protected plugin data directory.
		Storage::ensure_dir();
		$backup = Storage::get_config_backup_path();
		if ( ! file_exists( $backup ) ) {
			@copy( $path, $backup ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		return self::write_atomic( $path, $new_content );
	}

	/**
	 * Restore wp-config.php from the first-save backup, or remove managed blocks.
	 *
	 * @return array{file:string,source:string,backup_deleted:bool}|WP_Error
	 */
	public static function restore() {
		$path = self::get_path();
		if ( '' === $path ) {
			return new WP_Error( 'ddk_config_missing', 'wp-config.php が見つかりませんでした。' );
		}
		if ( ! is_writable( $path ) ) {
			return new WP_Error(
				'ddk_config_unwritable',
				sprintf( '%s に書き込み権限がありません。ファイルのパーミッションを確認してください。', $path )
			);
		}

		$backup = Storage::get_config_backup_path();
		if ( is_file( $backup ) && is_readable( $backup ) ) {
			$content = @file_get_contents( $backup ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( false === $content ) {
				return new WP_Error( 'ddk_config_read', 'バックアップファイルを読み込めませんでした。' );
			}
			try {
				token_get_all( $content, TOKEN_PARSE );
			} catch ( \ParseError $e ) {
				return new WP_Error(
					'ddk_config_parse',
					'バックアップされた wp-config.php の構文にエラーがあるため復旧を中止しました: ' . $e->getMessage()
				);
			}
			$written = self::write_atomic( $path, $content );
			if ( is_wp_error( $written ) ) {
				return $written;
			}
			$deleted = @unlink( $backup ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
			Storage::ensure_dir();
			return array(
				'file'           => $path,
				'source'         => 'backup',
				'backup_deleted' => $deleted,
			);
		}

		$content = @file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $content ) {
			return new WP_Error( 'ddk_config_read', 'wp-config.php を読み込めませんでした。' );
		}
		$cleaned = self::remove_managed_blocks( $content );
		if ( $cleaned === $content ) {
			return new WP_Error( 'ddk_config_noop', '復旧対象のバックアップまたは管理ブロックが見つかりませんでした。' );
		}
		try {
			token_get_all( $cleaned, TOKEN_PARSE );
		} catch ( \ParseError $e ) {
			return new WP_Error(
				'ddk_config_parse',
				'復旧後の wp-config.php の構文にエラーがあるため書き込みを中止しました: ' . $e->getMessage()
			);
		}
		$written = self::write_atomic( $path, $cleaned );
		if ( is_wp_error( $written ) ) {
			return $written;
		}
		return array(
			'file'           => $path,
			'source'         => 'block',
			'backup_deleted' => false,
		);
	}

	/**
	 * Atomically write wp-config.php.
	 *
	 * @param string $path    Path.
	 * @param string $content New content.
	 * @return true|WP_Error
	 */
	private static function write_atomic( $path, $content ) {
		$tmp  = $path . '.dev-debug.tmp';
		$mode = is_file( $path ) ? ( fileperms( $path ) & 0777 ) : 0644;
		if ( false === @file_put_contents( $tmp, $content, LOCK_EX ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return new WP_Error( 'ddk_config_write', '一時ファイルへの書き込みに失敗しました。' );
		}
		@chmod( $tmp, $mode ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! @rename( $tmp, $path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
			return new WP_Error( 'ddk_config_write', 'wp-config.php の更新に失敗しました。' );
		}
		if ( function_exists( 'opcache_invalidate' ) ) {
			@opcache_invalidate( $path, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		return true;
	}

	/**
	 * Remove plugin-managed marker blocks (current and legacy).
	 *
	 * @param string $content wp-config.php content.
	 * @return string
	 */
	private static function remove_managed_blocks( $content ) {
		$pairs = array(
			array( self::MARKER_BEGIN, self::MARKER_END ),
			array( self::LEGACY_MARKER_BEGIN, self::LEGACY_MARKER_END ),
		);
		foreach ( $pairs as $pair ) {
			while ( false !== ( $start = strpos( $content, $pair[0] ) ) ) {
				$end = strpos( $content, $pair[1], $start );
				if ( false === $end ) {
					break;
				}
				$end += strlen( $pair[1] );
				if ( "\r\n" === substr( $content, $end, 2 ) ) {
					$end += 2;
				} elseif ( "\n" === substr( $content, $end, 1 ) ) {
					++$end;
				}
				$before = substr( $content, 0, $start );
				$after  = substr( $content, $end );
				if ( "\n" === substr( $before, -1 ) && "\n" === substr( $after, 0, 1 ) ) {
					$after = substr( $after, 1 );
				}
				$content = $before . $after;
			}
		}
		return $content;
	}

	/**
	 * Rewrite managed settings in the given wp-config.php content.
	 *
	 * @param string             $content Config file contents.
	 * @param array<string,bool> $values  Normalized values.
	 * @return string
	 */
	private static function apply_values( $content, $values ) {
		$found        = array_fill_keys( self::CONSTANTS, false );
		$replacements = array();

		// Handle define( 'CONSTANT', value ); statements.
		foreach ( self::scan_calls( $content, 'define' ) as $call ) {
			if ( count( $call['args'] ) < 2 || empty( $call['args'][0] ) || empty( $call['args'][1] ) ) {
				continue;
			}
			$name = self::decode_string_literal( $call['args'][0]['text'] );
			if ( ! in_array( $name, self::CONSTANTS, true ) ) {
				continue;
			}
			$found[ $name ] = true;

			$new_value = $values[ $name ] ? 'true' : 'false';
			if ( 'WP_DEBUG_LOG' === $name && $values[ $name ] ) {
				$new_value = self::debug_log_expression();
			}

			$replacements[] = array(
				'start' => $call['args'][1]['start'],
				'end'   => $call['args'][1]['end'],
				'text'  => $new_value,
			);
		}

		// Sync ini_set( 'log_errors', '1' ) and ini_set( 'error_log', path ) when WP_DEBUG_LOG is enabled.
		if ( ! empty( $values['WP_DEBUG_LOG'] ) ) {
			foreach ( self::scan_calls( $content, 'ini_set' ) as $call ) {
				if ( count( $call['args'] ) < 2 || empty( $call['args'][0] ) || empty( $call['args'][1] ) ) {
					continue;
				}
				$name = self::decode_string_literal( $call['args'][0]['text'] );
				if ( 'error_log' === $name ) {
					$found['error_log'] = true;
					$replacements[]     = array(
						'start' => $call['args'][1]['start'],
						'end'   => $call['args'][1]['end'],
						'text'  => self::debug_log_expression(),
					);
				} elseif ( 'log_errors' === $name ) {
					$found['log_errors'] = true;
					$replacements[]      = array(
						'start' => $call['args'][1]['start'],
						'end'   => $call['args'][1]['end'],
						'text'  => "'1'",
					);
				}
			}
		}

		// Apply replacements from the end so offsets remain valid.
		usort(
			$replacements,
			static function ( $a, $b ) {
				return $b['start'] <=> $a['start'];
			}
		);
		foreach ( $replacements as $replacement ) {
			$content = substr( $content, 0, $replacement['start'] )
				. $replacement['text']
				. substr( $content, $replacement['end'] );
		}

		$content = self::remove_legacy_display_errors( $content );
		if ( empty( $values['WP_DEBUG_LOG'] ) ) {
			$content = self::remove_managed_log_settings( $content );
		}
		$content = self::remove_legacy_debug_mode_checks( $content );

		// Add missing settings in a managed block.
		$missing = array();
		foreach ( self::get_order() as $key ) {
			if ( empty( $found[ $key ] ) ) {
				$missing[] = self::format_line( $key, $values[ $key ] );
			}
		}
		if ( ! empty( $values['WP_DEBUG_LOG'] ) ) {
			if ( empty( $found['log_errors'] ) ) {
				$missing[] = "ini_set( 'log_errors', '1' );";
			}
			if ( empty( $found['error_log'] ) ) {
				$missing[] = "ini_set( 'error_log', " . self::debug_log_expression() . ' );';
			}
		}
		$missing = array_merge( $missing, self::debug_mode_checks_filter_code( ! empty( $values['enable_wp_debug_mode_checks'] ) ) );

		if ( ! empty( $missing ) ) {
			$content = self::insert_block_lines( $content, $missing );
		}

		return $content;
	}

	/**
	 * Setting keys in the order they are written.
	 *
	 * @return string[]
	 */
	private static function get_order() {
		return array( 'WP_DEBUG', 'WP_DEBUG_DISPLAY', 'WP_DEBUG_LOG', 'SAVEQUERIES' );
	}

	/**
	 * Code lines controlling wp_debug_mode() before WordPress loads.
	 *
	 * @param bool $enabled Whether wp_debug_mode() runs normally.
	 * @return string[]
	 */
	private static function debug_mode_checks_filter_code( $enabled ) {
		$return = $enabled ? 'return true;' : 'return false; // 標準の wp_debug_mode() の上書きをスキップ';
		return array(
			'/* BEGIN kaihatsu-room enable_wp_debug_mode_checks */',
			"\t\$GLOBALS['wp_filter']['enable_wp_debug_mode_checks'][10][] = array(",
			"\t\t'accepted_args' => 0,",
			"\t\t'function'      => function () {",
			"\t\t\t" . $return,
			"\t\t},",
			"\t);",
			'/* END kaihatsu-room enable_wp_debug_mode_checks */',
		);
	}

	/**
	 * Remove plugin-managed error_log and log_errors ini_set statements.
	 *
	 * @param string $content wp-config.php content.
	 * @return string
	 */
	private static function remove_managed_log_settings( $content ) {
		$content = preg_replace(
			"/^[ \t]*ini_set\(\s*['\"]error_log['\"]\s*,\s*__DIR__\s*\.\s*['\"]\/wp-content\/kaihatsu-room\/debug\.log['\"]\s*\);[ \t]*\r?\n?/mi",
			'',
			$content
		);
		$content = preg_replace(
			"/^[ \t]*ini_set\(\s*['\"]log_errors['\"]\s*,\s*['\"]1['\"]\s*\);[ \t]*\r?\n?/mi",
			'',
			$content
		);
		return is_string( $content ) ? $content : '';
	}

	/**
	 * Remove legacy display_errors ini_set statements managed in older versions.
	 *
	 * @param string $content wp-config.php content.
	 * @return string
	 */
	private static function remove_legacy_display_errors( $content ) {
		$cleaned = preg_replace(
			"/^[ \t]*ini_set\(\s*['\"]display_errors['\"]\s*,[^;]*\);[ \t]*\r?\n?/mi",
			'',
			$content
		);
		return is_string( $cleaned ) ? $cleaned : $content;
	}

	/**
	 * Remove previous enable_wp_debug_mode_checks code and legacy constant.
	 *
	 * @param string $content wp-config.php content.
	 * @return string
	 */
	private static function remove_legacy_debug_mode_checks( $content ) {
		$content = preg_replace(
			'/\/\* BEGIN kaihatsu-room enable_wp_debug_mode_checks \*\/.*?\/\* END kaihatsu-room enable_wp_debug_mode_checks \*\/\r?\n?/s',
			'',
			$content
		);
		$content = preg_replace(
			"/^[ \t]*if \( defined\( 'KAIHATSU_ROOM_ENABLE_WP_DEBUG_MODE_CHECKS' \) \) \{\R.*?^[ \t]*\}\s*\R?/ms",
			'',
			$content
		);
		$content = preg_replace(
			"/^[ \t]*define\(\s*['\"]KAIHATSU_ROOM_ENABLE_WP_DEBUG_MODE_CHECKS['\"]\s*,[^;]*\);[ \t]*\R?/mi",
			'',
			$content
		);
		return is_string( $content ) ? $content : '';
	}

	/**
	 * Format a wp-config.php code line for a setting.
	 *
	 * @param string $key   Setting key.
	 * @param bool   $value Value.
	 * @return string
	 */
	private static function format_line( $key, $value ) {
		if ( 'WP_DEBUG_LOG' === $key && $value ) {
			return "define( 'WP_DEBUG_LOG', " . self::debug_log_expression() . ' );';
		}
		return "define( '" . $key . "', " . ( $value ? 'true' : 'false' ) . ' );';
	}

	/**
	 * PHP expression used for the WP_DEBUG_LOG path inside wp-config.php.
	 *
	 * @return string
	 */
	private static function debug_log_expression() {
		return "__DIR__ . '/wp-content/kaihatsu-room/debug.log'";
	}

	/**
	 * Insert lines into the managed block, or create the block at a safe location.
	 *
	 * @param string   $content Config contents.
	 * @param string[] $lines   Code lines to insert.
	 * @return string
	 */
	private static function insert_block_lines( $content, $lines ) {
		$end_pos = false;
		foreach ( array( self::MARKER_BEGIN, self::LEGACY_MARKER_BEGIN ) as $begin_marker ) {
			if ( false !== strpos( $content, $begin_marker ) ) {
				$marker_end = self::MARKER_BEGIN === $begin_marker ? self::MARKER_END : self::LEGACY_MARKER_END;
				$found      = strpos( $content, $marker_end );
				if ( false !== $found ) {
					$end_pos = $found;
					break;
				}
			}
		}

		if ( false !== $end_pos ) {
			$before = substr( $content, 0, $end_pos );
			if ( '' !== $before && "\n" !== substr( $before, -1 ) ) {
				$before .= "\n";
			}
			return $before . implode( "\n", $lines ) . "\n" . substr( $content, $end_pos );
		}

		$block = self::MARKER_BEGIN . "\n" . implode( "\n", $lines ) . "\n" . self::MARKER_END . "\n";

		$insert_at = null;
		$close_pos = strpos( $content, '?>' );
		if ( preg_match( "/^[ \t]*\/\*[^\n]*That's all, stop editing/im", $content, $match, PREG_OFFSET_CAPTURE ) ) {
			$insert_at = $match[0][1];
		} elseif ( preg_match( '/^[^\n]*wp-settings\.php[^\n]*$/m', $content, $match, PREG_OFFSET_CAPTURE ) ) {
			$insert_at = $match[0][1];
		} elseif ( false !== $close_pos ) {
			$insert_at = $close_pos;
		}

		if ( null === $insert_at ) {
			return rtrim( $content, "\n" ) . "\n\n" . $block;
		}

		$before = rtrim( substr( $content, 0, $insert_at ), "\n" );
		$after  = substr( $content, $insert_at );
		return $before . "\n\n" . $block . "\n" . $after;
	}

	/**
	 * Find calls to a global function in PHP source and return argument byte spans.
	 *
	 * Comments are ignored by the PHP tokenizer, so commented-out code is untouched.
	 *
	 * @param string $content       PHP source.
	 * @param string $function_name Function name (case-insensitive).
	 * @return array<int,array{args:array<int,array{start:int,end:int,text:string}|null>}>
	 */
	private static function scan_calls( $content, $function_name ) {
		$tokens = @token_get_all( $content ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! is_array( $tokens ) ) {
			return array();
		}

		$offsets = array();
		$pos     = 0;
		foreach ( $tokens as $i => $token ) {
			$offsets[ $i ] = $pos;
			$pos          += strlen( is_array( $token ) ? $token[1] : $token );
		}

		$ignored_prev = array( T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW );
		if ( defined( 'T_NULLSAFE_OBJECT_OPERATOR' ) ) {
			$ignored_prev[] = T_NULLSAFE_OBJECT_OPERATOR;
		}
		$count = count( $tokens );
		$calls = array();

		for ( $i = 0; $i < $count; $i++ ) {
			$token = $tokens[ $i ];
			if ( ! is_array( $token ) || T_STRING !== $token[0] || 0 !== strcasecmp( $token[1], $function_name ) ) {
				continue;
			}

			$prev = self::prev_significant( $tokens, $i - 1 );
			if ( null !== $prev && is_array( $tokens[ $prev ] ) && in_array( $tokens[ $prev ][0], $ignored_prev, true ) ) {
				continue;
			}

			$open = self::next_significant( $tokens, $i + 1 );
			if ( null === $open || '(' !== $tokens[ $open ] ) {
				continue;
			}

			$args    = array();
			$current = array();
			$depth   = 0;
			$close   = null;

			for ( $j = $open + 1; $j < $count; $j++ ) {
				$tk   = $tokens[ $j ];
				$text = is_array( $tk ) ? $tk[1] : $tk;

				if ( '(' === $text || '[' === $text || '{' === $text ) {
					++$depth;
					$current[] = $j;
				} elseif ( ')' === $text || ']' === $text || '}' === $text ) {
					if ( ')' === $text && 0 === $depth ) {
						$args[] = $current;
						$close  = $j;
						break;
					}
					--$depth;
					$current[] = $j;
				} elseif ( ',' === $text && 0 === $depth ) {
					$args[]  = $current;
					$current = array();
				} else {
					$current[] = $j;
				}
			}

			if ( null === $close ) {
				continue;
			}

			$semi = self::next_significant( $tokens, $close + 1 );
			if ( null === $semi || ';' !== $tokens[ $semi ] ) {
				continue;
			}

			$arg_spans = array();
			foreach ( $args as $arg_tokens ) {
				$first = null;
				$last  = null;
				foreach ( $arg_tokens as $idx ) {
					if ( self::is_significant( $tokens[ $idx ] ) ) {
						if ( null === $first ) {
							$first = $idx;
						}
						$last = $idx;
					}
				}
				if ( null === $first || null === $last ) {
					$arg_spans[] = null;
					continue;
				}
				$start       = $offsets[ $first ];
				$end         = $offsets[ $last ] + strlen( is_array( $tokens[ $last ] ) ? $tokens[ $last ][1] : $tokens[ $last ] );
				$arg_spans[] = array(
					'start' => $start,
					'end'   => $end,
					'text'  => substr( $content, $start, $end - $start ),
				);
			}

			$calls[] = array( 'args' => $arg_spans );
			$i       = $semi;
		}

		return $calls;
	}

	/**
	 * Whether a token is significant (not whitespace or comment).
	 *
	 * @param array|string $token Token.
	 * @return bool
	 */
	private static function is_significant( $token ) {
		if ( ! is_array( $token ) ) {
			return true;
		}
		return ! in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true );
	}

	/**
	 * Find the next significant token index.
	 *
	 * @param array $tokens Tokens.
	 * @param int   $start  Start index.
	 * @return int|null
	 */
	private static function next_significant( $tokens, $start ) {
		$count = count( $tokens );
		for ( $i = $start; $i < $count; $i++ ) {
			if ( self::is_significant( $tokens[ $i ] ) ) {
				return $i;
			}
		}
		return null;
	}

	/**
	 * Find the previous significant token index.
	 *
	 * @param array $tokens Tokens.
	 * @param int   $start  Start index.
	 * @return int|null
	 */
	private static function prev_significant( $tokens, $start ) {
		for ( $i = $start; $i >= 0; $i-- ) {
			if ( self::is_significant( $tokens[ $i ] ) ) {
				return $i;
			}
		}
		return null;
	}

	/**
	 * Decode a simple PHP string literal.
	 *
	 * @param string $text Raw expression.
	 * @return string
	 */
	private static function decode_string_literal( $text ) {
		$text = trim( $text );
		if ( strlen( $text ) >= 2 ) {
			$first = $text[0];
			$last  = substr( $text, -1 );
			if ( ( "'" === $first && "'" === $last ) || ( '"' === $first && '"' === $last ) ) {
				return substr( $text, 1, -1 );
			}
		}
		return '';
	}

	/**
	 * Whether an expression is a quoted custom path (for WP_DEBUG_LOG).
	 *
	 * @param string $text Raw expression.
	 * @return bool
	 */
	private static function is_custom_path_literal( $text ) {
		$text = trim( $text );
		if ( ! preg_match( '/^([\'"]).+\1$/s', $text ) ) {
			return false;
		}
		$inner = strtolower( self::decode_string_literal( $text ) );
		return ! in_array( $inner, array( '', '0', '1', 'true', 'false' ), true );
	}
}
