<?php
/**
 * Resolves the latest compatible plugin release from manifest data.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Update;

defined( 'ABSPATH' ) || exit;

/**
 * Selects a compatible, newer, stable release.
 */
class ReleaseResolver {

	/**
	 * Whether a string is a semantic version with three numeric parts.
	 *
	 * @param mixed $version Version value.
	 * @return bool
	 */
	public static function is_valid_version( $version ) {
		return is_string( $version ) && 1 === preg_match( '/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/', $version );
	}

	/**
	 * Whether a requirement version string is syntactically valid.
	 *
	 * @param mixed $version Version requirement value.
	 * @return bool
	 */
	public static function is_valid_requirement( $version ) {
		return is_string( $version ) && 1 === preg_match( '/^\d+(?:\.\d+){0,2}(?:-[0-9A-Za-z.-]+)?$/', $version );
	}

	/**
	 * Resolve the latest stable compatible release newer than installed.
	 *
	 * @param array       $releases          Release entries.
	 * @param string      $installed_version Installed plugin version.
	 * @param string|null $php_version       Current PHP version.
	 * @param string|null $wp_version        Current WordPress version.
	 * @return array|null
	 */
	public static function resolve_latest( $releases, $installed_version, $php_version = null, $wp_version = null ) {
		if ( ! is_array( $releases ) ) {
			return null;
		}
		$php = is_string( $php_version ) && '' !== $php_version ? $php_version : PHP_VERSION;
		if ( is_string( $wp_version ) && '' !== $wp_version ) {
			$wp = $wp_version;
		} elseif ( function_exists( 'get_bloginfo' ) ) {
			$wp = (string) get_bloginfo( 'version' );
		} else {
			$wp = '';
		}

		$best = null;
		foreach ( $releases as $release ) {
			if ( ! is_array( $release ) ) {
				continue;
			}
			if ( ! empty( $release['prerelease'] ) || ! empty( $release['withdrawn'] ) ) {
				continue;
			}
			$version = isset( $release['version'] ) && is_string( $release['version'] ) ? $release['version'] : '';
			if ( ! self::is_valid_version( $version ) ) {
				continue;
			}
			if ( '' !== (string) $installed_version && version_compare( $version, (string) $installed_version, '<=' ) ) {
				continue;
			}
			if ( ! self::is_compatible( $release, $php, $wp ) ) {
				continue;
			}
			if ( null === $best || version_compare( $version, (string) $best['version'], '>' ) ) {
				$best = $release;
			}
		}
		return $best;
	}

	/**
	 * Whether a release is compatible with the given PHP and WordPress versions.
	 *
	 * @param array  $release    Release entry.
	 * @param string $php_version PHP version.
	 * @param string $wp_version  WordPress version.
	 * @return bool
	 */
	public static function is_compatible( $release, $php_version, $wp_version ) {
		if ( ! is_array( $release ) ) {
			return false;
		}
		$requires_php = isset( $release['requires_php'] ) ? trim( (string) $release['requires_php'] ) : '';
		$requires_wp  = isset( $release['requires_wp'] ) ? trim( (string) $release['requires_wp'] ) : '';
		if ( '' === $requires_php || '' === $requires_wp ) {
			return false;
		}
		if ( version_compare( (string) $php_version, $requires_php, '<' ) ) {
			return false;
		}
		if ( version_compare( (string) $wp_version, $requires_wp, '<' ) ) {
			return false;
		}
		$max_php = isset( $release['max_php'] ) ? trim( (string) $release['max_php'] ) : '';
		if ( '' !== $max_php && ! self::version_within_upper_bound( (string) $php_version, $max_php ) ) {
			return false;
		}
		$max_wp = isset( $release['max_wp'] ) ? trim( (string) $release['max_wp'] ) : '';
		if ( '' !== $max_wp && ! self::version_within_upper_bound( (string) $wp_version, $max_wp ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Check whether a version is within an inclusive upper-bound version.
	 *
	 * Upper bounds with fewer segments cover the whole series, e.g. max_php
	 * "8.3" allows "8.3.9" but rejects "8.4.0".
	 *
	 * @param string $version Current version.
	 * @param string $bound   Upper bound.
	 * @return bool
	 */
	private static function version_within_upper_bound( $version, $bound ) {
		$bound_parts = preg_split( '/[.-]/', $bound );
		$numeric     = array();
		foreach ( (array) $bound_parts as $part ) {
			if ( ! ctype_digit( (string) $part ) ) {
				break;
			}
			$numeric[] = (string) $part;
		}
		if ( empty( $numeric ) ) {
			return false;
		}
		$precision      = count( $numeric );
		$version_parts  = preg_split( '/[.-]/', $version );
		$version_numeric = array();
		foreach ( (array) $version_parts as $part ) {
			if ( ! ctype_digit( (string) $part ) ) {
				break;
			}
			$version_numeric[] = (string) $part;
		}
		if ( empty( $version_numeric ) ) {
			return false;
		}
		$version_numeric = array_pad( $version_numeric, $precision, '0' );
		$version_trimmed = implode( '.', array_slice( $version_numeric, 0, $precision ) );
		return ! version_compare( $version_trimmed, implode( '.', $numeric ), '>' );
	}
}
