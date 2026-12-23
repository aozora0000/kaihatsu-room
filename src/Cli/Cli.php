<?php
/**
 * WP-CLI commands for 開発室 (kaihatsu-room) directory backups.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Cli;

use KaihatsuRoom\Backup\Backup;

use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Manage 開発室 (kaihatsu-room) directory backups.
 */
/**
 * WP-CLI commands for kaihatsu-room.
 */
class Cli {

	/**
	 * Create individual ZIP backups for each directory.
	 *
	 * ## OPTIONS
	 *
	 * [<dir>...]
	 * : Directories to back up (relative to WordPress root or absolute).
	 *   Defaults to the saved target directories. Each directory is archived
	 *   into its own ZIP file.
	 *
	 * [--name=<name>]
	 * : Optional archive name base without extension. When multiple
	 *   directories are given, "-<directory name>" is appended to each.
	 *
	 * ## EXAMPLES
	 *
	 *     wp kaihatsu-room backup wp-content/uploads wp-content/themes --name=snapshot
	 *     wp kaihatsu-room backup
	 *
	 * @param string[] $args       Directory arguments.
	 * @param string[] $assoc_args Associative arguments.
	 */
	public function backup( $args, $assoc_args ) {
		$dirs = ! empty( $args ) ? $args : Backup::get_saved_dirs();
		if ( empty( $dirs ) ) {
			WP_CLI::error( 'バックアップ対象のディレクトリが指定されていません。引数で指定するか、管理画面で保存してください。' );
		}

		$name     = isset( $assoc_args['name'] ) ? (string) $assoc_args['name'] : '';
		$archives = Backup::create_individual_archives( $dirs, $name );
		if ( is_wp_error( $archives ) ) {
			WP_CLI::error( $archives->get_error_message() );
		}

		foreach ( $archives as $result ) {
			WP_CLI::success(
				sprintf(
					'バックアップを作成しました: %s（%d ファイル / %s）',
					$result['path'],
					$result['files'],
					size_format( $result['size'] )
				)
			);
		}
	}

	/**
	 * List stored ZIP backups.
	 *
	 * ## EXAMPLES
	 *
	 *     wp kaihatsu-room backups
	 *
	 * @param string[] $args       Unused.
	 * @param string[] $assoc_args Unused.
	 */
	public function backups( $args, $assoc_args ) {
		$items = array();
		foreach ( Backup::list_backups() as $backup ) {
			$items[] = array(
				'file'  => $backup['file'],
				'size'  => size_format( $backup['size'] ),
				'files' => $backup['files'],
				'date'  => wp_date( 'Y-m-d H:i:s', $backup['mtime'] ),
				'dirs'  => implode( ', ', $backup['dirs'] ),
			);
		}

		if ( empty( $items ) ) {
			WP_CLI::line( 'バックアップはありません。' );
			return;
		}

		\WP_CLI\Utils\format_items( 'table', $items, array( 'file', 'size', 'files', 'date', 'dirs' ) );
	}

	/**
	 * Extract a stored ZIP backup.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : ZIP filename inside the backup directory.
	 *
	 * [--dest=<path>]
	 * : Extraction destination (relative to WordPress root or absolute).
	 *
	 * [--overwrite]
	 * : Allow extracting into a non-empty directory.
	 *
	 * ## EXAMPLES
	 *
	 *     wp kaihatsu-room extract backup-20260101-120000.zip --dest=wp-content/restore/test
	 *
	 * @param string[] $args       Positional arguments.
	 * @param string[] $assoc_args Associative arguments.
	 */
	public function extract( $args, $assoc_args ) {
		if ( empty( $args[0] ) ) {
			WP_CLI::error( 'ZIP ファイル名を指定してください。' );
		}

		$dest      = isset( $assoc_args['dest'] ) ? (string) $assoc_args['dest'] : '';
		$overwrite = ! empty( $assoc_args['overwrite'] );
		$result    = Backup::extract_archive( $args[0], $dest, $overwrite );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}

		WP_CLI::success(
			sprintf(
				'%d エントリを展開しました: %s',
				$result['entries'],
				$result['destination']
			)
		);
	}
}
