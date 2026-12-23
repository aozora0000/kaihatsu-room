<?php
/**
 * Self-hosted GitHub Releases update integration for 開発室 (kaihatsu-room).
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Update;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Integrates releases.json with WordPress plugin update APIs.
 */
class Updater {

	const UPDATE_URI  = 'https://github.com/aozora0000/kaihatsu-room';
	const PLUGIN_SLUG = 'kaihatsu-room';
	const HOSTNAME    = 'github.com';

	/**
	 * Register update hooks.
	 */
	public static function init() {
		add_filter( 'update_plugins_' . self::HOSTNAME, array( __CLASS__, 'filter_update_response' ), 10, 4 );
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'filter_update_transient' ), 20, 2 );
		add_filter( 'plugins_api', array( __CLASS__, 'filter_plugins_api' ), 20, 3 );
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'filter_pre_download' ), 10, 4 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'filter_source_selection' ), 20, 4 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'action_process_complete' ), 10, 2 );
	}

	/**
	 * Plugin basename relative to plugins directory.
	 *
	 * @return string
	 */
	public static function plugin_file() {
		return plugin_basename( KAIHATSU_ROOM_FILE );
	}

	/**
	 * Current installed plugin version.
	 *
	 * @return string
	 */
	private static function current_version() {
		return defined( 'KAIHATSU_ROOM_VERSION' ) ? (string) KAIHATSU_ROOM_VERSION : '';
	}

	/**
	 * Current WordPress version.
	 *
	 * @return string
	 */
	private static function wp_version() {
		if ( function_exists( 'get_bloginfo' ) ) {
			$version = get_bloginfo( 'version' );
			return is_string( $version ) ? $version : '';
		}
		return '';
	}

	/**
	 * Whether this is a WordPress forced update check.
	 *
	 * @return bool
	 */
	private static function is_force_check() {
		$force = false;
		if ( isset( $_GET['force-check'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['force-check'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$force = true;
		}
		return (bool) apply_filters( 'kaihatsu_room_force_update_check', $force );
	}

	/**
	 * Build the update payload WordPress expects.
	 *
	 * @param array  $release     Release entry.
	 * @param string $plugin_file Plugin basename.
	 * @return array<string,mixed>
	 */
	private static function build_payload( $release, $plugin_file ) {
		return array(
			'id'             => self::UPDATE_URI,
			'slug'           => self::PLUGIN_SLUG,
			'plugin'         => $plugin_file,
			'version'        => (string) $release['version'],
			'new_version'    => (string) $release['version'],
			'url'            => 'https://github.com/aozora0000/kaihatsu-room',
			'package'        => (string) $release['package'],
			'tested'         => (string) $release['tested_wp'],
			'requires'       => (string) $release['requires_wp'],
			'requires_php'   => (string) $release['requires_php'],
			'changelog_url'  => (string) $release['changelog_url'],
		);
	}

	/**
	 * Resolve the latest compatible release for this plugin.
	 *
	 * @param string $installed_version Installed version.
	 * @param bool   $include_current   Allow a release equal to installed.
	 * @return array|WP_Error|null
	 */
	private static function resolve_release( $installed_version, $include_current = false ) {
		$releases = ReleaseRepository::get_releases( self::is_force_check() );
		if ( is_wp_error( $releases ) ) {
			return $releases;
		}
		$base = $include_current ? '0.0.0' : (string) $installed_version;
		return ReleaseResolver::resolve_latest( $releases, $base, PHP_VERSION, self::wp_version() );
	}

	/**
	 * Filter core Update URI response for github.com.
	 *
	 * @param array|false $update      Existing update payload.
	 * @param array       $plugin_data Plugin headers.
	 * @param string      $plugin_file Plugin basename.
	 * @param string[]    $locales     Locales.
	 * @return array|false
	 */
	public static function filter_update_response( $update, $plugin_data, $plugin_file, $locales = array() ) {
		unset( $locales );
		if ( self::plugin_file() !== (string) $plugin_file ) {
			return $update;
		}
		if ( isset( $plugin_data['UpdateURI'] ) && '' !== (string) $plugin_data['UpdateURI'] ) {
			$host = wp_parse_url( sanitize_url( (string) $plugin_data['UpdateURI'] ), PHP_URL_HOST );
			if ( self::HOSTNAME !== strtolower( (string) $host ) ) {
				return $update;
			}
		}
		$installed = isset( $plugin_data['Version'] ) && '' !== (string) $plugin_data['Version'] ? (string) $plugin_data['Version'] : self::current_version();
		$release   = self::resolve_release( $installed );
		if ( ! is_array( $release ) ) {
			return false;
		}
		return self::build_payload( $release, (string) $plugin_file );
	}

	/**
	 * Fallback injection when saving the update_plugins transient.
	 *
	 * @param mixed $value      Transient value.
	 * @param int   $expiration Expiration.
	 * @return mixed
	 */
	public static function filter_update_transient( $value, $expiration = 0 ) {
		unset( $expiration );
		if ( ! is_object( $value ) || empty( $value->checked ) || ! is_array( $value->checked ) ) {
			return $value;
		}
		$plugin_file = self::plugin_file();
		if ( ! array_key_exists( $plugin_file, $value->checked ) ) {
			return $value;
		}
		if ( ! isset( $value->response ) || ! is_array( $value->response ) ) {
			$value->response = array();
		}
		if ( isset( $value->response[ $plugin_file ] ) ) {
			return $value;
		}
		$installed = (string) $value->checked[ $plugin_file ];
		$release   = self::resolve_release( $installed );
		if ( is_array( $release ) ) {
			$value->response[ $plugin_file ] = (object) self::build_payload( $release, $plugin_file );
		}
		return $value;
	}

	/**
	 * Provide plugin information modal data.
	 *
	 * @param mixed  $result Existing result.
	 * @param string $action API action.
	 * @param mixed  $args   API arguments.
	 * @return mixed
	 */
	public static function filter_plugins_api( $result, $action, $args ) {
		if ( 'plugin_information' !== $action ) {
			return $result;
		}
		$slug = '';
		if ( is_object( $args ) && isset( $args->slug ) ) {
			$slug = (string) $args->slug;
		} elseif ( is_array( $args ) && isset( $args['slug'] ) ) {
			$slug = (string) $args['slug'];
		}
		if ( self::PLUGIN_SLUG !== $slug ) {
			return $result;
		}
		$releases = ReleaseRepository::get_releases( self::is_force_check() );
		if ( is_wp_error( $releases ) ) {
			return $result;
		}
		$release = ReleaseResolver::resolve_latest( $releases, '0.0.0', PHP_VERSION, self::wp_version() );
		if ( ! is_array( $release ) ) {
			return $result;
		}
		return (object) array(
			'name'          => '開発室 (kaihatsu-room)',
			'slug'          => self::PLUGIN_SLUG,
			'version'       => (string) $release['version'],
			'author'        => 'aozora0000',
			'homepage'      => 'https://github.com/aozora0000/kaihatsu-room',
			'requires'      => (string) $release['requires_wp'],
			'tested'        => (string) $release['tested_wp'],
			'requires_php'  => (string) $release['requires_php'],
			'download_link' => (string) $release['package'],
			'last_updated'  => (string) $release['published_at'],
			'sections'      => array(
				'description' => 'wp-env を使った開発向けのデバッグ支援プラグインです。',
				'changelog'   => '<a href="' . esc_url( (string) $release['changelog_url'] ) . '" target="_blank" rel="noopener noreferrer">変更履歴を見る</a>',
			),
		);
	}

	/**
	 * Whether hook_extra targets this plugin's update.
	 *
	 * @param mixed $hook_extra Extra hook args.
	 * @return bool
	 */
	private static function is_our_plugin_update( $hook_extra ) {
		if ( ! is_array( $hook_extra ) ) {
			return false;
		}
		if ( isset( $hook_extra['plugin'] ) && self::plugin_file() === (string) $hook_extra['plugin'] ) {
			return true;
		}
		return false;
	}

	/**
	 * Verify and download this plugin's update package.
	 *
	 * @param false|string|WP_Error $reply      Existing reply.
	 * @param string                $package    Package URL.
	 * @param object                $upgrader   Upgrader instance.
	 * @param array                 $hook_extra Extra args.
	 * @return false|string|WP_Error
	 */
	public static function filter_pre_download( $reply, $package, $upgrader, $hook_extra ) {
		unset( $upgrader );
		if ( false !== $reply || ! self::is_our_plugin_update( $hook_extra ) ) {
			return $reply;
		}
		if ( ! PackageVerifier::is_trusted_package_url( $package ) ) {
			return new WP_Error( 'package_url_untrusted', '信頼できない更新パッケージ URL です。' );
		}
		$release = ReleaseRepository::get_release_by_package( (string) $package );
		if ( ! is_array( $release ) ) {
			return new WP_Error( 'package_unknown', 'リリース情報に存在しない更新パッケージです。' );
		}
		return PackageVerifier::download_verified( (string) $package, (string) $release['sha256'], (string) $release['version'] );
	}

	/**
	 * Normalize extracted plugin source directory to the plugin slug.
	 *
	 * @param string|WP_Error $source        Extracted source path.
	 * @param string          $remote_source Remote working directory.
	 * @param object          $upgrader      Upgrader instance.
	 * @param array           $hook_extra    Extra args.
	 * @return string|WP_Error
	 */
	public static function filter_source_selection( $source, $remote_source, $upgrader, $hook_extra ) {
		unset( $upgrader );
		if ( is_wp_error( $source ) || ! self::is_our_plugin_update( $hook_extra ) ) {
			return $source;
		}
		$remote = rtrim( str_replace( '\\', '/', (string) $remote_source ), '/' );
		$src    = rtrim( str_replace( '\\', '/', (string) $source ), '/' );
		if ( '' === $remote || ! is_dir( $remote ) ) {
			return new WP_Error( 'update_source_invalid', '更新元ディレクトリが不正です。' );
		}
		if ( '' !== $src && $src !== $remote && 0 !== strpos( $src, $remote . '/' ) ) {
			return new WP_Error( 'update_source_invalid', '更新元ディレクトリが作業領域外です。' );
		}
		if ( '' === $src ) {
			$src = $remote;
		}

		$target = $remote . '/' . self::PLUGIN_SLUG;
		if ( is_file( $src . '/kaihatsu-room.php' ) ) {
			if ( basename( $src ) === self::PLUGIN_SLUG ) {
				return $src;
			}
			if ( $src === $remote ) {
				if ( is_file( $target . '/kaihatsu-room.php' ) ) {
					return $target;
				}
				if ( ! is_dir( $target ) && ! @mkdir( $target, 0755, true ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					return new WP_Error( 'update_source_invalid', '更新先ディレクトリを作成できませんでした。' );
				}
				$entries = @scandir( $remote ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( ! is_array( $entries ) ) {
					return new WP_Error( 'update_source_invalid', '更新元ディレクトリを読み込めませんでした。' );
				}
				foreach ( $entries as $entry ) {
					if ( '.' === $entry || '..' === $entry || self::PLUGIN_SLUG === $entry ) {
						continue;
					}
					if ( ! @rename( $remote . '/' . $entry, $target . '/' . $entry ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.rename_rename
						return new WP_Error( 'update_source_invalid', '更新元ディレクトリを移動できませんでした。' );
					}
				}
				return $target;
			}
			if ( ! @rename( $src, $target ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.rename_rename
				return new WP_Error( 'update_source_invalid', '更新元ディレクトリの名前を変更できませんでした。' );
			}
			return $target;
		}
		if ( is_file( $src . '/' . self::PLUGIN_SLUG . '/kaihatsu-room.php' ) ) {
			return $src . '/' . self::PLUGIN_SLUG;
		}
		return new WP_Error( 'update_source_invalid', '更新パッケージにメインプラグインファイルがありません。' );
	}

	/**
	 * Check installed version against compatible GitHub releases.
	 *
	 * @param bool $force Whether to bypass the release cache.
	 * @return array{status:string,current:string,release?:array}|WP_Error
	 */
	public static function check_version_status( $force = true ) {
		$releases = ReleaseRepository::get_releases( (bool) $force );
		if ( is_wp_error( $releases ) ) {
			return $releases;
		}
		$current    = self::current_version();
		$wp_version = self::wp_version();
		$release    = ReleaseResolver::resolve_latest( $releases, $current, PHP_VERSION, $wp_version );
		if ( is_array( $release ) ) {
			return array(
				'status'  => 'available',
				'current' => $current,
				'release' => $release,
			);
		}

		$latest = null;
		foreach ( $releases as $candidate ) {
			if ( ! is_array( $candidate ) || ! empty( $candidate['prerelease'] ) || ! empty( $candidate['withdrawn'] ) ) {
				continue;
			}
			$version = isset( $candidate['version'] ) ? (string) $candidate['version'] : '';
			if ( '' === $version || ! ReleaseResolver::is_valid_version( $version ) || version_compare( $version, $current, '<=' ) ) {
				continue;
			}
			if ( null === $latest || version_compare( $version, (string) $latest['version'], '>' ) ) {
				$latest = $candidate;
			}
		}

		if ( is_array( $latest ) ) {
			return array(
				'status'  => 'incompatible',
				'current' => $current,
				'release' => $latest,
			);
		}
		return array(
			'status'  => 'uptodate',
			'current' => $current,
		);
	}

	/**
	 * Clear release cache after plugin update.
	 *
	 * @param object $upgrader   Upgrader instance.
	 * @param array  $hook_extra Extra args.
	 */
	public static function action_process_complete( $upgrader, $hook_extra ) {
		unset( $upgrader );
		if ( self::is_our_plugin_update( $hook_extra ) ) {
			ReleaseRepository::clear_cache();
		}
	}
}
