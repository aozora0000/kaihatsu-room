<?php
/**
 * PHPUnit bootstrap for 開発室 (kaihatsu-room).
 *
 * Run inside the isolated wp-env test environment:
 * `wp-env --config=.wp-env.test.json run cli --env-cwd=wp-content/plugins/kaihatsu-room vendor/bin/phpunit`
 *
 * @package KaihatsuRoom
 */

$ddk_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $ddk_tests_dir ) {
	$ddk_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}
if ( ! file_exists( $ddk_tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "Could not find WordPress test suite at {$ddk_tests_dir}.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
	exit( 1 );
}

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

require_once $ddk_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require_once dirname( __DIR__ ) . '/kaihatsu-room.php';
	}
);

require $ddk_tests_dir . '/includes/bootstrap.php';
