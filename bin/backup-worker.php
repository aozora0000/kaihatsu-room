<?php
/**
 * PHP CLI worker for 開発室 (kaihatsu-room) directory backups.
 *
 * Usage: php backup-worker.php <job-json-file>
 *
 * @package KaihatsuRoom
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

$ddk_job_file = isset( $argv[1] ) ? (string) $argv[1] : '';
if ( '' === $ddk_job_file || ! is_file( $ddk_job_file ) ) {
	exit( 1 );
}

$ddk_job = json_decode( (string) file_get_contents( $ddk_job_file ), true );
if ( ! is_array( $ddk_job ) || empty( $ddk_job['command'] ) || empty( $ddk_job['abspath'] ) || empty( $ddk_job['result'] ) ) {
	exit( 1 );
}

$ddk_result_file = (string) $ddk_job['result'];
$ddk_result      = array(
	'success' => false,
	'message' => 'バックアップ処理を開始できませんでした。',
);

$ddk_write_result = static function ( $result ) use ( $ddk_result_file ) {
	file_put_contents( $ddk_result_file, json_encode( $result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), LOCK_EX );
};

try {
	define( 'WP_USE_THEMES', false );
	require_once rtrim( (string) $ddk_job['abspath'], '/\\' ) . '/wp-load.php';

	if ( ! class_exists( '\KaihatsuRoom\Backup\Backup' ) ) {
		$ddk_result['message'] = '開発室 (kaihatsu-room) のバックアップクラスが読み込まれていません。';
		$ddk_write_result( $ddk_result );
		exit( 1 );
	}

	$command = (string) $ddk_job['command'];
	if ( 'create' === $command ) {
		$dirs = isset( $ddk_job['dirs'] ) && is_array( $ddk_job['dirs'] ) ? $ddk_job['dirs'] : array();
		$name = isset( $ddk_job['name'] ) ? (string) $ddk_job['name'] : '';
		$data = \KaihatsuRoom\Backup\Backup::create_archive( $dirs, $name );
	} elseif ( 'create-individual' === $command ) {
		$dirs = isset( $ddk_job['dirs'] ) && is_array( $ddk_job['dirs'] ) ? $ddk_job['dirs'] : array();
		$name = isset( $ddk_job['name'] ) ? (string) $ddk_job['name'] : '';
		$data = \KaihatsuRoom\Backup\Backup::create_individual_archives( $dirs, $name );
	} elseif ( 'extract' === $command ) {
		$file      = isset( $ddk_job['file'] ) ? (string) $ddk_job['file'] : '';
		$dest      = isset( $ddk_job['destination'] ) ? (string) $ddk_job['destination'] : '';
		$overwrite = ! empty( $ddk_job['overwrite'] );
		$data      = \KaihatsuRoom\Backup\Backup::extract_archive( $file, $dest, $overwrite );
	} else {
		$data = new WP_Error( 'backup_unknown_command', '不明なバックアップコマンドです。' );
	}

	if ( is_wp_error( $data ) ) {
		$ddk_result['message'] = $data->get_error_message();
		$ddk_write_result( $ddk_result );
		exit( 1 );
	}

	$ddk_write_result(
		array(
			'success' => true,
			'data'    => $data,
		)
	);
	exit( 0 );
} catch ( Throwable $e ) {
	$ddk_result['message'] = $e->getMessage();
	$ddk_write_result( $ddk_result );
	exit( 1 );
}
