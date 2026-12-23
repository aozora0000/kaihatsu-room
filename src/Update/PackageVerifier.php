<?php
/**
 * Package URL, checksum, and ZIP integrity verification for plugin updates.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Update;

use KaihatsuRoom\Support\ZipReader;

use RuntimeException;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Verifies trusted GitHub release packages before installation.
 */
class PackageVerifier {

	/**
	 * Whether a URL is a trusted release package URL.
	 *
	 * @param mixed $url Package URL.
	 * @return bool
	 */
	public static function is_trusted_package_url( $url ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return false;
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) ) {
			return false;
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return false;
		}
		if ( isset( $parts['port'] ) && 443 !== (int) $parts['port'] ) {
			return false;
		}
		if ( 'https' !== strtolower( isset( $parts['scheme'] ) ? (string) $parts['scheme'] : '' ) ) {
			return false;
		}
		if ( 'github.com' !== strtolower( isset( $parts['host'] ) ? (string) $parts['host'] : '' ) ) {
			return false;
		}
		$path = isset( $parts['path'] ) ? (string) $parts['path'] : '';
		return 1 === preg_match( '#^/aozora0000/kaihatsu-room/releases/download/[A-Za-z0-9._-]+/kaihatsu-room\.zip$#', $path );
	}

	/**
	 * Verify checksum, ZIP paths, main plugin file, and version.
	 *
	 * @param string $path             Local package path.
	 * @param string $expected_sha256  Expected SHA-256.
	 * @param string $expected_version Expected plugin version.
	 * @return true|WP_Error
	 */
	public static function verify_zip( $path, $expected_sha256, $expected_version ) {
		if ( ! is_string( $path ) || ! is_file( $path ) || ! is_readable( $path ) ) {
			return new WP_Error( 'package_missing', '更新パッケージが見つかりません。' );
		}
		$expected_sha256 = strtolower( trim( (string) $expected_sha256 ) );
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $expected_sha256 ) ) {
			return new WP_Error( 'package_checksum_invalid', '更新パッケージのチェックサム指定が不正です。' );
		}
		$actual = hash_file( 'sha256', $path );
		if ( ! is_string( $actual ) || ! hash_equals( $expected_sha256, strtolower( $actual ) ) ) {
			return new WP_Error( 'package_checksum_mismatch', '更新パッケージのチェックサムが一致しません。' );
		}

		try {
			$reader = new ZipReader( $path );
		} catch ( RuntimeException $e ) {
			return new WP_Error( 'package_zip_invalid', '更新パッケージの ZIP を読み込めませんでした。' );
		}

		try {
			$entries        = $reader->get_entries();
			$main_entry     = null;
			$main_name      = '';
			$wrapper        = '';
			$normalized_all = array();
			foreach ( $entries as $entry ) {
				$name = isset( $entry['name'] ) ? (string) $entry['name'] : '';
				$name = str_replace( '\\', '/', $name );
				while ( 0 === strpos( $name, './' ) ) {
					$name = substr( $name, 2 );
				}
				if ( '' === $name || ! self::is_safe_entry_name( $name ) ) {
					return new WP_Error( 'package_zip_unsafe', '安全でないパスを含む更新パッケージです。' );
				}
				if ( ! empty( $entry['is_symlink'] ) ) {
					return new WP_Error( 'package_zip_unsafe', 'シンボリックリンクを含む更新パッケージです。' );
				}
				if ( ! empty( $entry['flags'] ) && ( (int) $entry['flags'] & 1 ) ) {
					return new WP_Error( 'package_zip_encrypted', '暗号化された更新パッケージには対応していません。' );
				}
				$normalized_all[] = $name;
				if ( 'kaihatsu-room.php' === $name || 'kaihatsu-room/kaihatsu-room.php' === $name ) {
					if ( null !== $main_entry ) {
						return new WP_Error( 'package_main_file_duplicate', 'メインプラグインファイルが複数含まれています。' );
					}
					$main_entry = $entry;
					$main_name  = $name;
				}
			}
			if ( null === $main_entry ) {
				return new WP_Error( 'package_main_file_missing', 'メインプラグインファイルが含まれていません。' );
			}
			if ( false !== strpos( $main_name, '/' ) ) {
				$wrapper = substr( $main_name, 0, strpos( $main_name, '/' ) );
				foreach ( $normalized_all as $name ) {
					if ( $name !== $wrapper && 0 !== strpos( $name, $wrapper . '/' ) ) {
						return new WP_Error( 'package_zip_layout', '更新パッケージのディレクトリ構成が不正です。' );
					}
				}
			}

			$main_contents = $reader->get_entry_contents( $main_entry );
			if ( ! preg_match( '/Plugin Name:\s*\S+/u', $main_contents ) ) {
				return new WP_Error( 'package_main_file_invalid', 'メインプラグインファイルのヘッダーが不正です。' );
			}
			$version_pattern = '/Version:\s*' . preg_quote( (string) $expected_version, '/' ) . '\s*$/m';
			if ( ! preg_match( $version_pattern, $main_contents ) ) {
				return new WP_Error( 'package_version_mismatch', '更新パッケージのバージョンが一致しません。' );
			}
			return true;
		} catch ( RuntimeException $e ) {
			return new WP_Error( 'package_zip_invalid', '更新パッケージの検証に失敗しました。' );
		} finally {
			$reader->close();
		}
	}

	/**
	 * Download a trusted package, verify it, and return its temporary path.
	 *
	 * @param string $package          Package URL.
	 * @param string $expected_sha256  Expected SHA-256.
	 * @param string $expected_version Expected version.
	 * @return string|WP_Error
	 */
	public static function download_verified( $package, $expected_sha256, $expected_version ) {
		if ( ! self::is_trusted_package_url( $package ) ) {
			return new WP_Error( 'package_url_untrusted', '信頼できない更新パッケージ URL です。' );
		}
		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$tmp = download_url( $package, 300, false );
		if ( is_wp_error( $tmp ) ) {
			return new WP_Error( 'package_download_failed', '更新パッケージをダウンロードできませんでした: ' . $tmp->get_error_message() );
		}
		$verified = self::verify_zip( $tmp, $expected_sha256, $expected_version );
		if ( is_wp_error( $verified ) ) {
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
			return $verified;
		}
		return $tmp;
	}

	/**
	 * Whether a ZIP entry name is relative and has no parent traversal.
	 *
	 * @param string $name Entry name.
	 * @return bool
	 */
	private static function is_safe_entry_name( $name ) {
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
}
