<?php
/**
 * Admin bootstrap, menus, assets, and shared helpers.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Admin;

use KaihatsuRoom\Admin\Ajax\DebugLogAjax;
use KaihatsuRoom\Admin\Ajax\QueryLogAjax;
use KaihatsuRoom\Admin\Pages\BackupsPage;
use KaihatsuRoom\Admin\Pages\DbPage;
use KaihatsuRoom\Admin\Pages\DebugLogPage;
use KaihatsuRoom\Admin\Pages\ErrorReportingPage;
use KaihatsuRoom\Admin\Pages\LoginLogPage;
use KaihatsuRoom\Admin\Pages\MailsPage;
use KaihatsuRoom\Admin\Pages\QueryLogPage;
use KaihatsuRoom\Admin\Pages\SettingsPage;
use KaihatsuRoom\Admin\Pages\TestLoginPage;

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI bootstrap, menu registration, assets, and shared helpers.
 */
class Admin {

	const CAPABILITY      = 'manage_options';
	const AJAX_NONCE      = 'kaihatsu_room_viewer';
	const DEBUG_TAIL_SIZE = 1048576;

	/**
	 * Hook suffixes of plugin admin pages.
	 *
	 * @var string[]
	 */
	private static $page_hooks = array();

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menus' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );

		add_action( 'admin_post_kaihatsu_room_save_settings', array( SettingsPage::class, 'handle_save_settings' ) );
		add_action( 'admin_post_kaihatsu_room_save_php_ini', array( SettingsPage::class, 'handle_save_php_ini' ) );
		add_action( 'admin_post_kaihatsu_room_save_error_reporting', array( ErrorReportingPage::class, 'handle_save_error_reporting' ) );
		add_action( 'admin_post_kaihatsu_room_restore_wp_config', array( SettingsPage::class, 'handle_restore_wp_config' ) );
		add_action( 'admin_post_kaihatsu_room_restore_php_ini', array( SettingsPage::class, 'handle_restore_php_ini' ) );
		add_action( 'admin_post_kaihatsu_room_clean_data_dir', array( SettingsPage::class, 'handle_clean_data_dir' ) );
		add_action( 'admin_post_kaihatsu_room_run_all_cleanup', array( SettingsPage::class, 'handle_run_all_cleanup' ) );
		add_action( 'admin_post_kaihatsu_room_delete_mail', array( MailsPage::class, 'handle_delete_mail' ) );
		add_action( 'admin_post_kaihatsu_room_clear_mails', array( MailsPage::class, 'handle_clear_mails' ) );
		add_action( 'admin_post_kaihatsu_room_save_mail_capture', array( SettingsPage::class, 'handle_save_mail_capture' ) );
		add_action( 'admin_post_kaihatsu_room_save_test_login', array( TestLoginPage::class, 'handle_save_test_login' ) );
		add_action( 'admin_post_kaihatsu_room_clear_test_login_log', array( LoginLogPage::class, 'handle_clear_test_login_log' ) );
		add_action( 'admin_post_kaihatsu_room_send_test_mail', array( MailsPage::class, 'handle_send_test_mail' ) );
		add_action( 'admin_post_kaihatsu_room_export_mail', array( MailsPage::class, 'handle_export_mail' ) );
		add_action( 'admin_post_kaihatsu_room_download_debug_log', array( DebugLogPage::class, 'handle_download_debug_log' ) );
		add_action( 'admin_post_kaihatsu_room_clear_debug_log', array( DebugLogPage::class, 'handle_clear_debug_log' ) );
		add_action( 'admin_post_kaihatsu_room_write_test_log', array( DebugLogPage::class, 'handle_write_test_log' ) );
		add_action( 'admin_post_kaihatsu_room_clear_query_log', array( QueryLogPage::class, 'handle_clear_query_log' ) );
		add_action( 'admin_post_kaihatsu_room_save_backup_dirs', array( BackupsPage::class, 'handle_save_backup_dirs' ) );
		add_action( 'admin_post_kaihatsu_room_create_backup', array( BackupsPage::class, 'handle_create_backup' ) );
		add_action( 'admin_post_kaihatsu_room_download_backup', array( BackupsPage::class, 'handle_download_backup' ) );
		add_action( 'admin_post_kaihatsu_room_extract_backup', array( BackupsPage::class, 'handle_extract_backup' ) );
		add_action( 'admin_post_kaihatsu_room_upload_backup', array( BackupsPage::class, 'handle_upload_backup' ) );
		add_action( 'admin_post_kaihatsu_room_delete_backup', array( BackupsPage::class, 'handle_delete_backup' ) );
		add_action( 'admin_post_kaihatsu_room_create_db_dump', array( DbPage::class, 'handle_create_db_dump' ) );
		add_action( 'admin_post_kaihatsu_room_download_db_dump', array( DbPage::class, 'handle_download_db_dump' ) );
		add_action( 'admin_post_kaihatsu_room_delete_db_dump', array( DbPage::class, 'handle_delete_db_dump' ) );
		add_action( 'admin_post_kaihatsu_room_check_saved_db_dump', array( DbPage::class, 'handle_check_saved_db_dump' ) );
		add_action( 'admin_post_kaihatsu_room_restore_saved_db_dump', array( DbPage::class, 'handle_restore_saved_db_dump' ) );
		add_action( 'admin_post_kaihatsu_room_restore_db', array( DbPage::class, 'handle_restore_db' ) );
		add_action( 'admin_post_kaihatsu_room_save_anonymize_rules', array( DbPage::class, 'handle_save_anonymize_rules' ) );
		add_action( 'admin_post_kaihatsu_room_reset_anonymize_rules', array( DbPage::class, 'handle_reset_anonymize_rules' ) );
		add_action( 'admin_post_kaihatsu_room_check_version', array( SettingsPage::class, 'handle_check_version' ) );

		add_action( 'wp_ajax_kaihatsu_room_get_debug_log', array( DebugLogAjax::class, 'ajax_debug_log' ) );
		add_action( 'wp_ajax_kaihatsu_room_get_query_log', array( QueryLogAjax::class, 'ajax_query_log' ) );
	}

	/**
	 * Register admin menu and submenus.
	 */
	public static function register_menus() {
		$top = add_menu_page(
			'開発室 (kaihatsu-room)',
			'開発室',
			self::CAPABILITY,
			'kaihatsu-room',
			array( SettingsPage::class, 'render_settings_page' ),
			'dashicons-admin-tools',
			80
		);
		if ( $top ) {
			self::$page_hooks[] = $top;
		}

		$submenus = array(
			array( '設定', '設定', 'kaihatsu-room', array( SettingsPage::class, 'render_settings_page' ) ),
			array( 'エラー報告設定', 'エラー報告設定', ErrorReportingPage::SLUG, array( ErrorReportingPage::class, 'render_error_reporting_page' ) ),
			array( 'テスト用パスワードログイン', 'テスト用パスワードログイン', TestLoginPage::SLUG, array( TestLoginPage::class, 'render_test_login_page' ) ),
			array( 'メールトラップ', 'メールトラップ', 'kaihatsu-room-mails', array( MailsPage::class, 'render_mails_page' ) ),
			array( 'デバッグログ', 'デバッグログ', 'kaihatsu-room-debug-log', array( DebugLogPage::class, 'render_debug_log_page' ) ),
			array( 'クエリログ', 'クエリログ', 'kaihatsu-room-query-log', array( QueryLogPage::class, 'render_query_log_page' ) ),
			array( 'ログイン', 'ログイン', 'kaihatsu-room-test-login-log', array( LoginLogPage::class, 'render_test_login_log_page' ) ),
			array( 'バックアップ', 'バックアップ', 'kaihatsu-room-backups', array( BackupsPage::class, 'render_backups_page' ) ),
			array( 'DBダンプ・リストア', 'DBダンプ・リストア', 'kaihatsu-room-db-dump', array( DbPage::class, 'render_db_dump_page' ) ),
		);

		foreach ( $submenus as $submenu ) {
			$hook = add_submenu_page(
				'kaihatsu-room',
				$submenu[0],
				$submenu[1],
				self::CAPABILITY,
				$submenu[2],
				$submenu[3]
			);
			if ( $hook ) {
				self::$page_hooks[] = $hook;
			}
		}
	}

	/**
	 * Enqueue assets.
	 *
	 * @param mixed $hook_suffix Parameter.
	 * @return mixed
	 */
	public static function enqueue_assets( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, self::$page_hooks, true ) ) {
			return;
		}

		wp_enqueue_style(
			'kaihatsu-room-admin',
			KAIHATSU_ROOM_URL . 'assets/admin.css',
			array(),
			self::asset_version( 'assets/admin.css' )
		);

		wp_enqueue_script(
			'kaihatsu-room-admin',
			KAIHATSU_ROOM_URL . 'assets/admin.js',
			array(),
			self::asset_version( 'assets/admin.js' ),
			true
		);

		wp_localize_script(
			'kaihatsu-room-admin',
			'devDebugKitViewer',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::AJAX_NONCE ),
			)
		);
	}

	/**
	 * Asset version.
	 *
	 * @param mixed $relative_path Parameter.
	 * @return mixed
	 */
	private static function asset_version( $relative_path ) {
		$path = KAIHATSU_ROOM_DIR . ltrim( (string) $relative_path, '/' );
		if ( is_file( $path ) ) {
			$mtime = @filemtime( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( $mtime ) {
				return KAIHATSU_ROOM_VERSION . '.' . $mtime;
			}
		}
		return KAIHATSU_ROOM_VERSION;
	}

	/**
	 * Redirect.
	 *
	 * @param mixed $slug Parameter.
	 * @param mixed $args Parameter.
	 * @return mixed
	 */
	protected static function redirect( $slug, $args = array() ) {
		$url = add_query_arg(
			array_merge( array( 'page' => $slug ), $args ),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Store error.
	 *
	 * @param mixed $message Parameter.
	 * @return mixed
	 */
	protected static function store_error( $message ) {
		set_transient( 'kaihatsu_room_error_' . get_current_user_id(), (string) $message, 120 );
	}

	/**
	 * Store success.
	 *
	 * @param mixed $message Parameter.
	 * @return mixed
	 */
	protected static function store_success( $message ) {
		set_transient( 'kaihatsu_room_success_' . get_current_user_id(), (string) $message, 120 );
	}

	/**
	 * Render notices.
	 *
	 * @return mixed
	 */
	protected static function render_notices() {
		if ( ! empty( $_GET['ddk_error'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$key     = 'kaihatsu_room_error_' . get_current_user_id();
			$message = get_transient( $key );
			if ( $message ) {
				delete_transient( $key );
				echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
			}
		}

		if ( empty( $_GET['ddk_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		$code = sanitize_key( wp_unslash( $_GET['ddk_notice'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$map  = array(
			'settings_saved'             => array( 'success', 'wp-config.php を更新しました。変更は次のリクエストから有効になります。' ),
			'error_reporting_saved'      => array( 'success', 'エラー報告設定を保存しました。' ),
			'version_check_available'    => array( 'success', '新しいバージョンが利用可能です。' ),
			'version_check_uptodate'     => array( 'success', '最新バージョンを使用しています。' ),
			'version_check_incompatible' => array( 'warning', '最新バージョンはこの環境と互換性がありません。' ),
			'php_ini_saved'              => array( 'success', 'PHP 実行設定を更新しました。変更は次のリクエストから有効になります。' ),
			'wp_config_restored'         => array( 'success', 'wp-config.php を復旧しました。' ),
			'php_ini_restored'           => array( 'success', 'PHP 実行設定を復旧しました。' ),
			'mail_capture_saved'         => array( 'success', 'メールトラップ設定を保存しました。' ),
			'test_login_saved'           => array( 'success', 'テスト用パスワードログイン設定を保存しました。' ),
			'mail_deleted'               => array( 'success', 'メールを削除しました。' ),
			'mails_cleared'              => array( 'success', '捕捉済みメールをすべて削除しました。' ),
			'test_mail_sent'             => array( 'success', 'テストメールを送信しました（実際の送信は行われていません）。' ),
			'test_mail_failed'           => array( 'error', 'テストメールの捕捉に失敗しました。' ),
			'debug_log_cleared'          => array( 'success', 'デバッグログをクリアしました。' ),
			'debug_log_test_written'     => array( 'success', 'テストログを出力しました。' ),
			'query_log_cleared'          => array( 'success', 'クエリログをクリアしました。' ),
			'test_login_log_cleared'     => array( 'success', 'ログイン履歴をクリアしました。' ),
			'backup_dirs_saved'          => array( 'success', 'バックアップ対象ディレクトリを保存しました。' ),
			'backup_created'             => array( 'success', 'ZIP バックアップを作成しました。' ),
			'backup_extracted'           => array( 'success', 'ZIP バックアップを展開しました。' ),
			'backup_uploaded'            => array( 'success', 'ZIP をアップロードしてバックアップを上書き・展開しました。' ),
			'backup_deleted'             => array( 'success', 'バックアップを削除しました。' ),
			'db_dump_created'            => array( 'success', 'DBダンプを作成しました。' ),
			'db_dump_deleted'            => array( 'success', 'DBダンプを削除しました。' ),
			'db_dump_checked'            => array( 'success', 'DBダンプの SQL をチェックしました（テーブルは変更していません）。' ),
			'db_restored'                => array( 'success', 'DBをリストアしました。' ),
			'anonymize_rules_saved'      => array( 'success', '無害化ルールを保存しました。' ),
			'anonymize_rules_reset'      => array( 'success', '無害化ルールをデフォルトに戻しました。' ),
			'data_dir_cleaned'           => array( 'success', 'wp-content/kaihatsu-room をクリーンにしました。' ),
			'all_cleanup_done'           => array( 'success', '復旧とクリーンをすべて実行しました。' ),
		);

		if ( isset( $map[ $code ] ) ) {
			$detail_key = 'kaihatsu_room_success_' . get_current_user_id();
			$detail     = get_transient( $detail_key );
			if ( $detail ) {
				delete_transient( $detail_key );
			}
			$extra = $detail ? '<br>' . esc_html( $detail ) : '';
			printf(
				'<div class="notice notice-%1$s is-dismissible"><p>%2$s%3$s</p></div>',
				esc_attr( $map[ $code ][0] ),
				esc_html( $map[ $code ][1] ),
				$extra // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
			);
		}
	}

	/**
	 * Truncate.
	 *
	 * @param mixed $text Parameter.
	 * @param mixed $length Parameter.
	 * @return mixed
	 */
	protected static function truncate( $text, $length ) {
		$text = (string) $text;
		if ( mb_strlen( $text ) <= $length ) {
			return $text;
		}
		return mb_substr( $text, 0, $length - 1 ) . '…';
	}
}
