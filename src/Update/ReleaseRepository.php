<?php
/**
 * Fetches and caches release metadata from the trusted GitHub repository.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Update;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Remote releases.json repository with transients and ETag support.
 */
class ReleaseRepository {

	const SCHEMA_VERSION = 1;
	const PLUGIN_SLUG    = 'kaihatsu-room';
	const RELEASES_URL   = 'https://raw.githubusercontent.com/aozora0000/kaihatsu-room/master/releases.json';
	const CACHE_KEY      = 'kaihatsu_room_releases_cache_v1';
	const NEGATIVE_KEY   = 'kaihatsu_room_releases_negative_v1';
	const CACHE_TTL      = 43200;
	const NEGATIVE_TTL   = 900;
	const MAX_BYTES      = 1048576;

	/**
	 * Fetch releases, using the 12-hour site transient cache.
	 *
	 * @param bool $force Force a conditional network refresh.
	 * @return array|WP_Error
	 */
	public static function get_releases( $force = false ) {
		$cached = get_site_transient( self::CACHE_KEY );
		$has    = is_array( $cached ) && isset( $cached['releases'] ) && is_array( $cached['releases'] );
		if ( $has && ! $force ) {
			return $cached['releases'];
		}

		$negative = get_site_transient( self::NEGATIVE_KEY );
		if ( ! $force && is_array( $negative ) && isset( $negative['message'] ) ) {
			return new WP_Error( 'release_fetch_failed', (string) $negative['message'] );
		}

		$headers = array( 'Accept' => 'application/json' );
		if ( $has && ! empty( $cached['etag'] ) && is_string( $cached['etag'] ) ) {
			$headers['If-None-Match'] = $cached['etag'];
		}

		$response = wp_safe_remote_get(
			self::RELEASES_URL,
			array(
				'timeout'             => 10,
				'redirection'         => 0,
				'sslverify'           => true,
				'headers'             => $headers,
				'limit_response_size' => self::MAX_BYTES,
			)
		);

		if ( is_wp_error( $response ) ) {
			return self::failure( $response->get_error_message(), $has ? $cached : null );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 304 === $code && $has ) {
			$cached['fetched_at'] = time();
			set_site_transient( self::CACHE_KEY, $cached, self::CACHE_TTL );
			delete_site_transient( self::NEGATIVE_KEY );
			return $cached['releases'];
		}
		if ( 200 !== $code ) {
			return self::failure( sprintf( 'Unexpected HTTP status: %d', $code ), $has ? $cached : null );
		}

		$body = (string) wp_remote_retrieve_body( $response );
		if ( strlen( $body ) > self::MAX_BYTES ) {
			return self::failure( 'Release metadata is too large.', $has ? $cached : null );
		}

		$data = json_decode( $body, true );
		if ( ! is_array( $data ) ) {
			return self::failure( 'Release metadata is not valid JSON.', $has ? $cached : null );
		}

		$validated = self::validate_manifest( $data );
		if ( is_wp_error( $validated ) ) {
			return self::failure( $validated->get_error_message(), $has ? $cached : null );
		}

		$etag = wp_remote_retrieve_header( $response, 'etag' );
		if ( is_array( $etag ) ) {
			$etag = reset( $etag );
		}
		$etag = is_string( $etag ) ? trim( $etag ) : '';

		$cache = array(
			'schema_version' => self::SCHEMA_VERSION,
			'fetched_at'     => time(),
			'etag'           => $etag,
			'releases'       => $validated,
		);
		set_site_transient( self::CACHE_KEY, $cache, self::CACHE_TTL );
		delete_site_transient( self::NEGATIVE_KEY );
		return $validated;
	}

	/**
	 * Validate a decoded releases.json manifest.
	 *
	 * @param array $data Decoded JSON.
	 * @return array<int,array<string,mixed>>|WP_Error Normalized releases.
	 */
	public static function validate_manifest( $data ) {
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'invalid_releases_schema', 'Release metadata schema is invalid.' );
		}
		if ( ! isset( $data['schema_version'] ) || self::SCHEMA_VERSION !== (int) $data['schema_version'] ) {
			return new WP_Error( 'invalid_releases_schema', 'Unsupported release metadata schema version.' );
		}
		if ( ! isset( $data['slug'] ) || self::PLUGIN_SLUG !== (string) $data['slug'] ) {
			return new WP_Error( 'invalid_releases_schema', 'Release metadata slug is invalid.' );
		}
		if ( ! isset( $data['releases'] ) || ! is_array( $data['releases'] ) ) {
			return new WP_Error( 'invalid_releases_schema', 'Release list is missing.' );
		}

		$releases = array();
		$versions = array();
		foreach ( $data['releases'] as $entry ) {
			if ( ! is_array( $entry ) ) {
				return new WP_Error( 'invalid_releases_schema', 'Release entry is invalid.' );
			}
			$required = array( 'version', 'requires_php', 'requires_wp', 'tested_wp', 'prerelease', 'published_at', 'package', 'sha256', 'changelog_url' );
			foreach ( $required as $key ) {
				if ( ! array_key_exists( $key, $entry ) ) {
					return new WP_Error( 'invalid_releases_schema', sprintf( 'Release entry is missing %s.', $key ) );
				}
			}
			$version = is_string( $entry['version'] ) ? $entry['version'] : '';
			if ( ! ReleaseResolver::is_valid_version( $version ) ) {
				return new WP_Error( 'invalid_releases_schema', 'Release version is invalid.' );
			}
			if ( isset( $versions[ $version ] ) ) {
				return new WP_Error( 'invalid_releases_schema', 'Duplicate release version.' );
			}
			$versions[ $version ] = true;

			foreach ( array( 'requires_php', 'requires_wp', 'max_php', 'max_wp' ) as $req_key ) {
				if ( ! array_key_exists( $req_key, $entry ) ) {
					continue;
				}
				if ( ! ReleaseResolver::is_valid_requirement( $entry[ $req_key ] ) ) {
					return new WP_Error( 'invalid_releases_schema', sprintf( 'Release %s is invalid.', $req_key ) );
				}
			}
			if ( ! ReleaseResolver::is_valid_requirement( $entry['requires_php'] ) || ! ReleaseResolver::is_valid_requirement( $entry['requires_wp'] ) ) {
				return new WP_Error( 'invalid_releases_schema', 'Release requirements are invalid.' );
			}
			if ( ! is_string( $entry['tested_wp'] ) || '' === trim( $entry['tested_wp'] ) ) {
				return new WP_Error( 'invalid_releases_schema', 'Release tested_wp is invalid.' );
			}
			if ( ! is_bool( $entry['prerelease'] ) ) {
				return new WP_Error( 'invalid_releases_schema', 'Release prerelease flag is invalid.' );
			}
			if ( array_key_exists( 'withdrawn', $entry ) && ! is_bool( $entry['withdrawn'] ) ) {
				return new WP_Error( 'invalid_releases_schema', 'Release withdrawn flag is invalid.' );
			}
			if ( ! is_string( $entry['published_at'] ) || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/', $entry['published_at'] ) ) {
				return new WP_Error( 'invalid_releases_schema', 'Release published_at is invalid.' );
			}
			if ( ! PackageVerifier::is_trusted_package_url( $entry['package'] ) ) {
				return new WP_Error( 'invalid_releases_schema', 'Release package URL is not trusted.' );
			}
			if ( ! is_string( $entry['sha256'] ) || 1 !== preg_match( '/^[a-f0-9]{64}$/i', $entry['sha256'] ) ) {
				return new WP_Error( 'invalid_releases_schema', 'Release sha256 is invalid.' );
			}
			$changelog = is_string( $entry['changelog_url'] ) ? wp_parse_url( $entry['changelog_url'] ) : false;
			if ( ! is_array( $changelog ) || 'https' !== strtolower( isset( $changelog['scheme'] ) ? (string) $changelog['scheme'] : '' ) || empty( $changelog['host'] ) ) {
				return new WP_Error( 'invalid_releases_schema', 'Release changelog_url is invalid.' );
			}

			$normalized = array(
				'version'       => $version,
				'requires_php'  => (string) $entry['requires_php'],
				'requires_wp'   => (string) $entry['requires_wp'],
				'tested_wp'     => trim( (string) $entry['tested_wp'] ),
				'prerelease'    => $entry['prerelease'],
				'published_at'  => (string) $entry['published_at'],
				'package'       => (string) $entry['package'],
				'sha256'        => strtolower( (string) $entry['sha256'] ),
				'changelog_url' => (string) $entry['changelog_url'],
			);
			foreach ( array( 'max_php', 'max_wp' ) as $opt_key ) {
				if ( isset( $entry[ $opt_key ] ) && '' !== (string) $entry[ $opt_key ] ) {
					$normalized[ $opt_key ] = (string) $entry[ $opt_key ];
				}
			}
			if ( isset( $entry['withdrawn'] ) ) {
				$normalized['withdrawn'] = (bool) $entry['withdrawn'];
			}
			$releases[] = $normalized;
		}
		return $releases;
	}

	/**
	 * Find a release by its exact trusted package URL.
	 *
	 * @param string $package Package URL.
	 * @param bool   $force   Force refresh.
	 * @return array|null
	 */
	public static function get_release_by_package( $package, $force = false ) {
		$releases = self::get_releases( $force );
		if ( is_wp_error( $releases ) ) {
			return null;
		}
		foreach ( $releases as $release ) {
			if ( isset( $release['package'] ) && $release['package'] === $package ) {
				return $release;
			}
		}
		return null;
	}

	/**
	 * Clear cached release metadata and negative cache.
	 */
	public static function clear_cache() {
		delete_site_transient( self::CACHE_KEY );
		delete_site_transient( self::NEGATIVE_KEY );
	}

	/**
	 * Record failure while preserving a valid cache if available.
	 *
	 * @param string     $message Error message.
	 * @param array|null $cached  Existing cache.
	 * @return array|WP_Error
	 */
	private static function failure( $message, $cached ) {
		set_site_transient( self::NEGATIVE_KEY, array( 'message' => $message ), self::NEGATIVE_TTL );
		if ( is_array( $cached ) && isset( $cached['releases'] ) && is_array( $cached['releases'] ) ) {
			return $cached['releases'];
		}
		return new WP_Error( 'release_fetch_failed', $message );
	}
}
