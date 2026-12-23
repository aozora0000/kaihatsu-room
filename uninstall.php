<?php
/**
 * Uninstall routine: removes legacy mail table, options and plugin data.
 *
 * @package KaihatsuRoom
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$kaihatsu_room_autoloader = __DIR__ . '/src/Autoloader.php';
if ( is_file( $kaihatsu_room_autoloader ) ) {
	require_once $kaihatsu_room_autoloader;
	\KaihatsuRoom\Autoloader::register();
	\KaihatsuRoom\Config\WpConfig::restore();
	\KaihatsuRoom\Config\PhpIni::restore( 'all' );
	\KaihatsuRoom\Config\ErrorReporting::remove();
}

delete_option( 'kaihatsu_room_db_version' );
delete_option( 'kaihatsu_room_backup_dirs' );
delete_option( 'kaihatsu_room_error_reporting' );
delete_option( 'kaihatsu_room_mail_capture_enabled' );
delete_option( 'kaihatsu_room_test_login_enabled' );
delete_option( 'kaihatsu_room_test_login_password' );
delete_option( 'kaihatsu_room_test_login_users' );
delete_option( 'kaihatsu_room_test_login_timeout_seconds' );
delete_option( 'kaihatsu_room_test_login_changed_at' );

/**
 * Recursively delete a directory.
 *
 * @param string $dir Directory path.
 */
$kaihatsu_room_remove_dir = static function ( $dir ) use ( &$kaihatsu_room_remove_dir ) {
	if ( ! is_dir( $dir ) ) {
		return;
	}
	$files = scandir( $dir );
	if ( is_array( $files ) ) {
		foreach ( $files as $file ) {
			if ( '.' === $file || '..' === $file ) {
				continue;
			}
			$path = $dir . '/' . $file;
			if ( is_dir( $path ) && ! is_link( $path ) ) {
				$kaihatsu_room_remove_dir( $path );
			} else {
				@unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink,WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}
	}
	@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
};

$kaihatsu_room_dir = trailingslashit( WP_CONTENT_DIR ) . 'kaihatsu-room';
if ( is_dir( $kaihatsu_room_dir ) ) {
	$kaihatsu_room_remove_dir( $kaihatsu_room_dir );
}
