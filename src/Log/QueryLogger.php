<?php
/**
 * Persists $wpdb->queries (SAVEQUERIES) to a JSON-lines log file.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Log;

use KaihatsuRoom\Support\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * Records and reads SAVEQUERIES query logs.
 */
class QueryLogger {

	const TAIL_BYTES = 2097152;
	const MAX_BYTES  = 2097152;
	const MAX_ROWS   = 300;

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'shutdown', array( __CLASS__, 'record' ), 999 );
	}

	/**
	 * Whether the current request belongs to this plugin's own admin actions/AJAX.
	 *
	 * @return bool
	 */
	private static function is_own_request() {
		if ( ! isset( $_REQUEST['action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return false;
		}
		$action = sanitize_key( wp_unslash( $_REQUEST['action'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return 0 === strpos( $action, 'kaihatsu_room_' );
	}

	/**
	 * Append the queries of the current request to the query log at shutdown.
	 */
	public static function record() {
		if ( ! defined( 'SAVEQUERIES' ) || ! SAVEQUERIES ) {
			return;
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return;
		}
		if ( self::is_own_request() ) {
			return;
		}

		global $wpdb;
		$raw_queries = isset( $wpdb->queries ) ? $wpdb->queries : array();
		if ( empty( $raw_queries ) || ! is_array( $raw_queries ) ) {
			return;
		}

		$queries = array();
		$total   = 0.0;
		foreach ( $raw_queries as $query ) {
			if ( ! is_array( $query ) || ! isset( $query[0] ) ) {
				continue;
			}
			$duration  = isset( $query[1] ) ? (float) $query[1] : 0.0;
			$total    += $duration;
			$queries[] = array(
				'sql'    => (string) $query[0],
				'time'   => $duration,
				'caller' => isset( $query[2] ) ? (string) $query[2] : '',
				'start'  => isset( $query[3] ) ? (float) $query[3] : 0.0,
			);
		}

		if ( empty( $queries ) ) {
			return;
		}

		$uri = '';
		if ( isset( $_SERVER['REQUEST_URI'] ) ) {
			$uri = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );
		}

		$entry = array(
			'time'    => microtime( true ),
			'method'  => isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '',
			'uri'     => $uri,
			'total'   => $total,
			'count'   => count( $queries ),
			'queries' => $queries,
		);

		$line = wp_json_encode( $entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( false === $line ) {
			return;
		}

		if ( false === Storage::ensure_dir() ) {
			return;
		}

		$path = Storage::get_query_log_path();
		$max  = (int) apply_filters( 'kaihatsu_room_query_log_max_bytes', self::MAX_BYTES );

		clearstatcache( true, $path );
		if ( is_file( $path ) && filesize( $path ) > $max ) {
			self::trim_log( $path, $max );
		}

		@file_put_contents( $path, $line . "\n", FILE_APPEND | LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.PHP.NoSilencedErrors.Discouraged
	}

	/**
	 * Keep the latter half of the log when it exceeds the size limit.
	 *
	 * @param string $path File path.
	 * @param int    $max  Maximum bytes.
	 */
	private static function trim_log( $path, $max ) {
		$keep = max( 4096, (int) floor( $max / 2 ) );
		$tail = Storage::read_tail( $path, $keep );
		if ( ! $tail['exists'] ) {
			return;
		}
		@file_put_contents( $path, $tail['content'], LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.PHP.NoSilencedErrors.Discouraged
	}

	/**
	 * Read recent queries newest-first.
	 *
	 * @param int $limit Maximum number of query rows.
	 * @return array
	 */
	public static function get_recent_queries( $limit = self::MAX_ROWS ) {
		$path   = Storage::get_query_log_path();
		$reader = Storage::read_tail( $path, self::TAIL_BYTES );

		$rows           = array();
		$request_count  = 0;
		$latest_request = null;

		if ( $reader['exists'] && '' !== $reader['content'] ) {
			$lines = preg_split( '/\r?\n/', $reader['content'] );
			foreach ( array_reverse( $lines ) as $line ) {
				$line = trim( $line );
				if ( '' === $line ) {
					continue;
				}
				$request = json_decode( $line, true );
				if ( ! is_array( $request ) || empty( $request['queries'] ) || ! is_array( $request['queries'] ) ) {
					continue;
				}
				++$request_count;
				if ( null === $latest_request ) {
					$latest_request = array(
						'time'   => isset( $request['time'] ) ? (float) $request['time'] : 0,
						'method' => isset( $request['method'] ) ? (string) $request['method'] : '',
						'uri'    => isset( $request['uri'] ) ? (string) $request['uri'] : '',
						'total'  => isset( $request['total'] ) ? (float) $request['total'] : 0,
						'count'  => isset( $request['count'] ) ? (int) $request['count'] : count( $request['queries'] ),
					);
				}

				foreach ( array_reverse( $request['queries'] ) as $query ) {
					if ( ! is_array( $query ) || ! isset( $query['sql'] ) ) {
						continue;
					}
					$rows[] = array(
						'sql'            => (string) $query['sql'],
						'duration'       => isset( $query['time'] ) ? (float) $query['time'] : 0.0,
						'caller'         => isset( $query['caller'] ) ? (string) $query['caller'] : '',
						'start'          => isset( $query['start'] ) ? (float) $query['start'] : 0.0,
						'request_time'   => isset( $request['time'] ) ? (float) $request['time'] : 0.0,
						'request_method' => isset( $request['method'] ) ? (string) $request['method'] : '',
						'request_uri'    => isset( $request['uri'] ) ? (string) $request['uri'] : '',
					);
					if ( count( $rows ) >= $limit ) {
						break 2;
					}
				}
			}
		}

		return array(
			'exists'         => $reader['exists'],
			'path'           => $path,
			'size'           => $reader['size'],
			'mtime'          => $reader['mtime'],
			'signature'      => $reader['signature'],
			'rows'           => $rows,
			'request_count'  => $request_count,
			'latest_request' => $latest_request,
		);
	}

	/**
	 * Empty the query log file.
	 *
	 * @return bool
	 */
	public static function clear_log() {
		$path = Storage::get_query_log_path();
		if ( ! is_file( $path ) ) {
			return true;
		}
		return false !== @file_put_contents( $path, '', LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.PHP.NoSilencedErrors.Discouraged
	}
}
