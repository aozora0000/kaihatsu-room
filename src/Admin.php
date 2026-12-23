<?php
/**
 * Admin screens for 開発室 (kaihatsu-room).
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom;

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI, AJAX endpoints, and admin-post handlers.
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

		add_action( 'admin_post_kaihatsu_room_save_settings', array( __CLASS__, 'handle_save_settings' ) );
		add_action( 'admin_post_kaihatsu_room_save_php_ini', array( __CLASS__, 'handle_save_php_ini' ) );
		add_action( 'admin_post_kaihatsu_room_restore_wp_config', array( __CLASS__, 'handle_restore_wp_config' ) );
		add_action( 'admin_post_kaihatsu_room_restore_php_ini', array( __CLASS__, 'handle_restore_php_ini' ) );
		add_action( 'admin_post_kaihatsu_room_clean_data_dir', array( __CLASS__, 'handle_clean_data_dir' ) );
		add_action( 'admin_post_kaihatsu_room_run_all_cleanup', array( __CLASS__, 'handle_run_all_cleanup' ) );
		add_action( 'admin_post_kaihatsu_room_delete_mail', array( __CLASS__, 'handle_delete_mail' ) );
		add_action( 'admin_post_kaihatsu_room_clear_mails', array( __CLASS__, 'handle_clear_mails' ) );
		add_action( 'admin_post_kaihatsu_room_save_mail_capture', array( __CLASS__, 'handle_save_mail_capture' ) );
		add_action( 'admin_post_kaihatsu_room_save_test_login', array( __CLASS__, 'handle_save_test_login' ) );
		add_action( 'admin_post_kaihatsu_room_clear_test_login_log', array( __CLASS__, 'handle_clear_test_login_log' ) );
		add_action( 'admin_post_kaihatsu_room_send_test_mail', array( __CLASS__, 'handle_send_test_mail' ) );
		add_action( 'admin_post_kaihatsu_room_export_mail', array( __CLASS__, 'handle_export_mail' ) );
		add_action( 'admin_post_kaihatsu_room_download_debug_log', array( __CLASS__, 'handle_download_debug_log' ) );
		add_action( 'admin_post_kaihatsu_room_clear_debug_log', array( __CLASS__, 'handle_clear_debug_log' ) );
		add_action( 'admin_post_kaihatsu_room_write_test_log', array( __CLASS__, 'handle_write_test_log' ) );
		add_action( 'admin_post_kaihatsu_room_clear_query_log', array( __CLASS__, 'handle_clear_query_log' ) );
		add_action( 'admin_post_kaihatsu_room_save_backup_dirs', array( __CLASS__, 'handle_save_backup_dirs' ) );
		add_action( 'admin_post_kaihatsu_room_create_backup', array( __CLASS__, 'handle_create_backup' ) );
		add_action( 'admin_post_kaihatsu_room_download_backup', array( __CLASS__, 'handle_download_backup' ) );
		add_action( 'admin_post_kaihatsu_room_extract_backup', array( __CLASS__, 'handle_extract_backup' ) );
		add_action( 'admin_post_kaihatsu_room_upload_backup', array( __CLASS__, 'handle_upload_backup' ) );
		add_action( 'admin_post_kaihatsu_room_delete_backup', array( __CLASS__, 'handle_delete_backup' ) );
		add_action( 'admin_post_kaihatsu_room_create_db_dump', array( __CLASS__, 'handle_create_db_dump' ) );
		add_action( 'admin_post_kaihatsu_room_download_db_dump', array( __CLASS__, 'handle_download_db_dump' ) );
		add_action( 'admin_post_kaihatsu_room_delete_db_dump', array( __CLASS__, 'handle_delete_db_dump' ) );
		add_action( 'admin_post_kaihatsu_room_check_saved_db_dump', array( __CLASS__, 'handle_check_saved_db_dump' ) );
		add_action( 'admin_post_kaihatsu_room_restore_saved_db_dump', array( __CLASS__, 'handle_restore_saved_db_dump' ) );
		add_action( 'admin_post_kaihatsu_room_restore_db', array( __CLASS__, 'handle_restore_db' ) );
		add_action( 'admin_post_kaihatsu_room_save_anonymize_rules', array( __CLASS__, 'handle_save_anonymize_rules' ) );
		add_action( 'admin_post_kaihatsu_room_reset_anonymize_rules', array( __CLASS__, 'handle_reset_anonymize_rules' ) );

		add_action( 'wp_ajax_kaihatsu_room_get_debug_log', array( __CLASS__, 'ajax_debug_log' ) );
		add_action( 'wp_ajax_kaihatsu_room_get_query_log', array( __CLASS__, 'ajax_query_log' ) );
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
			array( __CLASS__, 'render_settings_page' ),
			'dashicons-admin-tools',
			80
		);
		if ( $top ) {
			self::$page_hooks[] = $top;
		}

		$submenus = array(
			array( '設定', '設定', 'kaihatsu-room', array( __CLASS__, 'render_settings_page' ) ),
			array( 'メールトラップ', 'メールトラップ', 'kaihatsu-room-mails', array( __CLASS__, 'render_mails_page' ) ),
			array( 'デバッグログ', 'デバッグログ', 'kaihatsu-room-debug-log', array( __CLASS__, 'render_debug_log_page' ) ),
			array( 'クエリログ', 'クエリログ', 'kaihatsu-room-query-log', array( __CLASS__, 'render_query_log_page' ) ),
			array( 'ログイン', 'ログイン', 'kaihatsu-room-test-login-log', array( __CLASS__, 'render_test_login_log_page' ) ),
			array( 'バックアップ', 'バックアップ', 'kaihatsu-room-backups', array( __CLASS__, 'render_backups_page' ) ),
			array( 'DBダンプ・リストア', 'DBダンプ・リストア', 'kaihatsu-room-db-dump', array( __CLASS__, 'render_db_dump_page' ) ),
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
	 * Enqueue admin CSS/JS on plugin pages only.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public static function enqueue_assets( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, self::$page_hooks, true ) ) {
			return;
		}

		wp_enqueue_style(
			'kaihatsu-room-admin',
			KAIHATSU_ROOM_URL . 'assets/admin.css',
			array(),
			KAIHATSU_ROOM_VERSION
		);

		wp_enqueue_script(
			'kaihatsu-room-admin',
			KAIHATSU_ROOM_URL . 'assets/admin.js',
			array(),
			KAIHATSU_ROOM_VERSION,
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
	 * Redirect to a plugin page with query args.
	 *
	 * @param string $slug Page slug.
	 * @param array  $args Extra query args.
	 */
	private static function redirect( $slug, $args = array() ) {
		$url = add_query_arg(
			array_merge( array( 'page' => $slug ), $args ),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Store an error message for the next request of the current user.
	 *
	 * @param string $message Error message.
	 */
	private static function store_error( $message ) {
		set_transient( 'kaihatsu_room_error_' . get_current_user_id(), (string) $message, 120 );
	}

	/**
	 * Store a detailed success message for the next request of the current user.
	 *
	 * @param string $message Success detail.
	 */
	private static function store_success( $message ) {
		set_transient( 'kaihatsu_room_success_' . get_current_user_id(), (string) $message, 120 );
	}

	/**
	 * Render admin notices coming from query args / transient.
	 */
	private static function render_notices() {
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
			'settings_saved'         => array( 'success', 'wp-config.php を更新しました。変更は次のリクエストから有効になります。' ),
			'php_ini_saved'          => array( 'success', 'PHP 実行設定を更新しました。変更は次のリクエストから有効になります。' ),
			'wp_config_restored'     => array( 'success', 'wp-config.php を復旧しました。' ),
			'php_ini_restored'       => array( 'success', 'PHP 実行設定を復旧しました。' ),
			'mail_capture_saved'     => array( 'success', 'テストメール捕捉設定を保存しました。' ),
			'test_login_saved'       => array( 'success', 'テスト用パスワードログイン設定を保存しました。' ),
			'mail_deleted'           => array( 'success', 'メールを削除しました。' ),
			'mails_cleared'          => array( 'success', '捕捉済みメールをすべて削除しました。' ),
			'test_mail_sent'         => array( 'success', 'テストメールを捕捉しました（実際の送信は行われていません）。' ),
			'test_mail_failed'       => array( 'error', 'テストメールの捕捉に失敗しました。' ),
			'debug_log_cleared'      => array( 'success', 'デバッグログをクリアしました。' ),
			'debug_log_test_written' => array( 'success', 'テストログを出力しました。' ),
			'query_log_cleared'      => array( 'success', 'クエリログをクリアしました。' ),
			'test_login_log_cleared' => array( 'success', 'ログイン履歴をクリアしました。' ),
			'backup_dirs_saved'      => array( 'success', 'バックアップ対象ディレクトリを保存しました。' ),
			'backup_created'         => array( 'success', 'ZIP バックアップを作成しました。' ),
			'backup_extracted'       => array( 'success', 'ZIP バックアップを展開しました。' ),
			'backup_uploaded'        => array( 'success', 'ZIP をアップロードしてバックアップを上書き・展開しました。' ),
			'backup_deleted'         => array( 'success', 'バックアップを削除しました。' ),
			'db_dump_created'        => array( 'success', 'DBダンプを作成しました。' ),
			'db_dump_deleted'        => array( 'success', 'DBダンプを削除しました。' ),
			'db_dump_checked'        => array( 'success', 'DBダンプの SQL をチェックしました（テーブルは変更していません）。' ),
			'db_restored'            => array( 'success', 'DBをリストアしました。' ),
			'anonymize_rules_saved'  => array( 'success', '無害化ルールを保存しました。' ),
			'anonymize_rules_reset'  => array( 'success', '無害化ルールをデフォルトに戻しました。' ),
			'data_dir_cleaned'       => array( 'success', 'wp-content/kaihatsu-room をクリーンにしました。' ),
			'all_cleanup_done'       => array( 'success', '復旧とクリーンをすべて実行しました。' ),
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
	 * Shorten a string for display.
	 *
	 * @param string $text   Text.
	 * @param int    $length Max characters.
	 * @return string
	 */
	private static function truncate( $text, $length ) {
		$text = (string) $text;
		if ( mb_strlen( $text ) <= $length ) {
			return $text;
		}
		return mb_substr( $text, 0, $length - 1 ) . '…';
	}

	/*
	 * ------------------------------------------------------------------
	 * Settings (wp-config.php)
	 * ------------------------------------------------------------------
	 */

	/**
	 * Handle settings form submission.
	 */
	public static function handle_save_settings() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_save_settings', 'kaihatsu_room_settings_nonce' );

		$values = array(
			'WP_DEBUG'         => ! empty( $_POST['wp_debug'] ),
			'WP_DEBUG_DISPLAY' => ! empty( $_POST['wp_debug_display'] ),
			'display_errors'   => ! empty( $_POST['display_errors'] ),
			'WP_DEBUG_LOG'     => ! empty( $_POST['wp_debug_log'] ),
			'SAVEQUERIES'      => ! empty( $_POST['savequeries'] ),
		);

		$result = WpConfig::update( $values );
		if ( is_wp_error( $result ) ) {
			self::store_error( $result->get_error_message() );
			self::redirect( 'kaihatsu-room', array( 'ddk_error' => 1 ) );
		}

		self::redirect( 'kaihatsu-room', array( 'ddk_notice' => 'settings_saved' ) );
	}

	/**
	 * Handle PHP runtime settings form submission.
	 */
	public static function handle_save_php_ini() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_save_php_ini', 'kaihatsu_room_php_ini_nonce' );

		$values = array();
		foreach ( array_keys( PhpIni::DIRECTIVES ) as $name ) {
			$values[ $name ] = isset( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : '';
		}

		$result = PhpIni::update( $values );
		if ( is_wp_error( $result ) ) {
			self::store_error( $result->get_error_message() );
			self::redirect( 'kaihatsu-room', array( 'ddk_error' => 1 ) );
		}

		$target_label = 'htaccess' === PhpIni::target() ? '.htaccess（php_value）' : '.user.ini';
		self::store_success( sprintf( '設定ファイル: %s（%s）', PhpIni::get_path(), $target_label ) );
		self::redirect( 'kaihatsu-room', array( 'ddk_notice' => 'php_ini_saved' ) );
	}

	/**
	 * Handle restoring wp-config.php from backup or removing managed blocks.
	 */
	public static function handle_restore_wp_config() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_restore_wp_config', 'kaihatsu_room_restore_wp_config_nonce' );

		$result = WpConfig::restore();
		if ( is_wp_error( $result ) ) {
			self::store_error( $result->get_error_message() );
			self::redirect( 'kaihatsu-room', array( 'ddk_error' => 1 ) );
		}

		$detail = 'backup' === $result['source']
			? 'バックアップから復元しました。' . ( $result['backup_deleted'] ? 'バックアップファイルを削除しました。' : 'バックアップファイルを削除できませんでした。' )
			: 'プラグインの管理ブロックを削除しました。';
		self::store_success( $detail );
		self::redirect( 'kaihatsu-room', array( 'ddk_notice' => 'wp_config_restored' ) );
	}

	/**
	 * Handle restoring .htaccess or .user.ini by removing managed blocks.
	 */
	public static function handle_restore_php_ini() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_restore_php_ini', 'kaihatsu_room_restore_php_ini_nonce' );

		$target = isset( $_POST['php_ini_target'] ) ? sanitize_key( wp_unslash( $_POST['php_ini_target'] ) ) : 'all';
		$result = PhpIni::restore( $target );
		if ( is_wp_error( $result ) ) {
			self::store_error( $result->get_error_message() );
			self::redirect( 'kaihatsu-room', array( 'ddk_error' => 1 ) );
		}

		self::store_success( empty( $result ) ? '復旧対象の管理ブロックはありませんでした。' : '復旧したファイル: ' . implode( ', ', $result ) );
		self::redirect( 'kaihatsu-room', array( 'ddk_notice' => 'php_ini_restored' ) );
	}

	/**
	 * Handle cleaning the plugin data directory from the settings screen.
	 */
	public static function handle_clean_data_dir() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_clean_data_dir', 'kaihatsu_room_clean_data_nonce' );

		$result = Storage::clean_dir();
		if ( is_wp_error( $result ) ) {
			self::store_error( $result->get_error_message() );
			self::redirect( 'kaihatsu-room', array( 'ddk_error' => '1' ) );
		}

		self::store_success(
			sprintf(
				'%1$s 内の %2$d ファイル（%3$s）を削除しました。保護ファイル（.htaccess / index.php）は残しています。',
				Storage::get_dir(),
				(int) $result['files'],
				size_format( (int) $result['bytes'] )
			)
		);
		self::redirect( 'kaihatsu-room', array( 'ddk_notice' => 'data_dir_cleaned' ) );
	}

	/**
	 * Run all restore actions and the data directory clean in one request.
	 */
	public static function handle_run_all_cleanup() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_run_all_cleanup', 'kaihatsu_room_all_cleanup_nonce' );

		$errors  = array();
		$details = array();

		$wp_result = WpConfig::restore();
		if ( is_wp_error( $wp_result ) ) {
			if ( 'ddk_config_noop' === $wp_result->get_error_code() ) {
				$details[] = 'wp-config.php: 復旧対象なし';
			} else {
				$errors[] = 'wp-config.php: ' . $wp_result->get_error_message();
			}
		} else {
			$detail = 'backup' === $wp_result['source'] ? 'バックアップから復元' : '管理ブロックを削除';
			if ( 'backup' === $wp_result['source'] ) {
				$detail .= $wp_result['backup_deleted'] ? '（バックアップ削除）' : '（バックアップ削除失敗）';
			}
			$details[] = 'wp-config.php: ' . $detail;
		}

		$ini_result = PhpIni::restore( 'all' );
		if ( is_wp_error( $ini_result ) ) {
			$errors[] = 'PHP 実行設定: ' . $ini_result->get_error_message();
		} elseif ( empty( $ini_result ) ) {
			$details[] = 'PHP 実行設定: 復旧対象なし';
		} else {
			$details[] = 'PHP 実行設定: ' . implode( ', ', $ini_result ) . ' を復旧';
		}

		$clean_result = Storage::clean_dir();
		if ( is_wp_error( $clean_result ) ) {
			$errors[] = 'データディレクトリ: ' . $clean_result->get_error_message();
		} else {
			$details[] = sprintf(
				'wp-content/kaihatsu-room: %1$d ファイル（%2$s）削除',
				(int) $clean_result['files'],
				size_format( (int) $clean_result['bytes'] )
			);
		}

		if ( ! empty( $errors ) ) {
			self::store_error( implode( ' / ', $errors ) );
			self::redirect( 'kaihatsu-room', array( 'ddk_error' => 1 ) );
		}

		self::store_success( implode( ' / ', $details ) );
		self::redirect( 'kaihatsu-room', array( 'ddk_notice' => 'all_cleanup_done' ) );
	}

	/**
	 * Render the settings page.
	 */
	public static function render_settings_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$state           = WpConfig::get_state();
		$config_path     = WpConfig::get_path();
		$backup_path     = Storage::get_config_backup_path();
		$writable        = '' !== $config_path && is_writable( $config_path );
		$php_ini_state        = PhpIni::get_state();
		$capture_enabled      = MailCapture::is_enabled();
		$test_login_enabled   = TestLogin::is_enabled();
		$test_login_password  = TestLogin::get_password();
		$test_login_users     = TestLogin::get_user_ids();
		$test_login_timeout   = TestLogin::get_timeout_seconds();
		$test_login_changed_at = TestLogin::get_changed_at();
		$test_login_all_users = get_users(
			array(
				'orderby' => 'login',
				'order'   => 'ASC',
				'fields'  => array( 'ID', 'user_login', 'display_name' ),
			)
		);
		$php_ini_target       = 'htaccess' === $php_ini_state['target'] ? '.htaccess（Apache mod_php / php_value）' : '.user.ini（PHP-FPM・CGI など）';
		$php_ini_fields  = array(
			'memory_limit'        => array(
				'label'       => 'メモリ上限',
				'placeholder' => '256M',
				'desc'        => 'PHP スクリプトが使用できるメモリの上限です。<code>256M</code> や <code>1G</code>、<code>-1</code>（無制限）を指定できます。',
			),
			'post_max_size'       => array(
				'label'       => 'POST 最大サイズ',
				'placeholder' => '64M',
				'desc'        => 'POST データ全体の最大サイズです。DB リストアのアップロード上限はこの設定に従います（プラグイン独自の上限はありません）。',
			),
			'upload_max_filesize' => array(
				'label'       => 'アップロードファイル最大サイズ',
				'placeholder' => '64M',
				'desc'        => '1 ファイルあたりの最大アップロードサイズです。<code>post_max_size</code> 以下にしてください。',
			),
			'max_execution_time'  => array(
				'label'       => '最大実行時間',
				'placeholder' => '300',
				'desc'        => 'スクリプトの最大実行時間（秒）です。<code>300</code> のように 0 以上の整数で指定します。',
			),
			'max_input_time'      => array(
				'label'       => '入力処理最大時間',
				'placeholder' => '300',
				'desc'        => '入力データの処理に使える最大時間（秒）です。<code>-1</code> で無制限、<code>300</code> のように 0 以上の整数で指定します。',
			),
		);

		$rows = array(
			array(
				'key'   => 'wp_debug',
				'name'  => 'WP_DEBUG',
				'value' => $state['WP_DEBUG'],
				'code'  => "define( 'WP_DEBUG', " . ( $state['WP_DEBUG'] ? 'true' : 'false' ) . ' );',
				'label' => 'デバッグモード',
				'desc'  => 'WordPress のデバッグ機能を有効にします。',
			),
			array(
				'key'   => 'wp_debug_display',
				'name'  => 'WP_DEBUG_DISPLAY',
				'value' => $state['WP_DEBUG_DISPLAY'],
				'code'  => "define( 'WP_DEBUG_DISPLAY', " . ( $state['WP_DEBUG_DISPLAY'] ? 'true' : 'false' ) . ' );',
				'label' => 'エラーを画面に表示',
				'desc'  => 'WP_DEBUG が有効なときに、エラーを画面へ表示します。未設定時の WordPress デフォルトは有効です。',
			),
			array(
				'key'   => 'display_errors',
				'name'  => 'display_errors',
				'value' => $state['display_errors'],
				'code'  => "ini_set( 'display_errors', '" . ( $state['display_errors'] ? '1' : '0' ) . "' );",
				'label' => 'PHP display_errors',
				'desc'  => 'wp-config.php 内の ini_set() で PHP のエラー表示を切り替えます。WP_DEBUG_DISPLAY の設定にも影響されます。',
			),
			array(
				'key'   => 'wp_debug_log',
				'name'  => 'WP_DEBUG_LOG',
				'value' => $state['WP_DEBUG_LOG'],
				'code'  => "define( 'WP_DEBUG_LOG', " . ( $state['WP_DEBUG_LOG'] ? "__DIR__ . '/wp-content/kaihatsu-room/debug.log'" : 'false' ) . ' );',
				'label' => 'デバッグログ出力',
				'desc'  => 'エラーログを wp-content/kaihatsu-room/debug.log へ出力します。デバッグログ画面で閲覧できます。',
			),
			array(
				'key'   => 'savequeries',
				'name'  => 'SAVEQUERIES',
				'value' => $state['SAVEQUERIES'],
				'code'  => "define( 'SAVEQUERIES', " . ( $state['SAVEQUERIES'] ? 'true' : 'false' ) . ' );',
				'label' => 'クエリ保存',
				'desc'  => '実行された DB クエリを保存します。クエリログ画面で新しい順に確認できます。',
			),
		);

		self::render_notices();
		?>
		<div class="wrap ddk-wrap">
			<h1>開発室 (kaihatsu-room) 設定</h1>
			<p class="ddk-lead">wp-config.php のデバッグ設定を ON / OFF します。保存した内容は次のリクエストから反映されます。</p>

			<div class="ddk-card ddk-info-card">
				<table class="ddk-info-list">
					<tbody>
						<tr>
							<th scope="row">設定ファイル</th>
							<td><code><?php echo esc_html( '' !== $config_path ? $config_path : '(見つかりません)' ); ?></code>
								<?php if ( '' !== $config_path ) : ?>
									<span class="ddk-badge <?php echo $writable ? 'ddk-badge--ok' : 'ddk-badge--ng'; ?>">
										<?php echo $writable ? '書き込み可' : '書き込み不可'; ?>
									</span>
								<?php endif; ?>
							</td>
						</tr>
						<tr>
							<th scope="row">バックアップ</th>
							<td><code><?php echo esc_html( $backup_path ); ?></code>
								<span class="ddk-muted">（初回保存時に自動作成・Web からアクセス不可）</span>
							</td>
						</tr>
						<tr>
							<th scope="row">PHP 実行設定</th>
							<td><code><?php echo esc_html( $php_ini_state['path'] ); ?></code>
								<span class="ddk-badge <?php echo $php_ini_state['writable'] ? 'ddk-badge--ok' : 'ddk-badge--ng'; ?>">
									<?php echo $php_ini_state['writable'] ? '書き込み可' : '書き込み不可'; ?>
								</span>
								<span class="ddk-muted"><?php echo esc_html( $php_ini_target ); ?> / PHP_SAPI: <code><?php echo esc_html( $php_ini_state['sapi'] ); ?></code></span>
							</td>
						</tr>
						<tr>
							<th scope="row">メールトラップ</th>
							<td><code><?php echo esc_html( MailCapture::get_mail_dir() ); ?></code>
								<span class="ddk-badge <?php echo $capture_enabled ? 'ddk-badge--ok' : 'ddk-badge--ng'; ?>">
									<?php echo $capture_enabled ? 'ON中' : 'OFF中'; ?>
								</span>
							</td>
						</tr>
						<tr>
							<th scope="row">デバッグログ</th>
							<td><code><?php echo esc_html( Storage::get_debug_log_path() ); ?></code></td>
						</tr>
						<tr>
							<th scope="row">クエリログ</th>
							<td><code><?php echo esc_html( Storage::get_query_log_path() ); ?></code></td>
						</tr>
					</tbody>
				</table>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-card">
				<input type="hidden" name="action" value="kaihatsu_room_save_settings">
				<?php wp_nonce_field( 'kaihatsu_room_save_settings', 'kaihatsu_room_settings_nonce' ); ?>

				<table class="form-table ddk-settings-table" role="presentation">
					<tbody>
					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<th scope="row">
								<label for="ddk-<?php echo esc_attr( $row['key'] ); ?>"><?php echo esc_html( $row['name'] ); ?></label>
								<div class="ddk-setting-label"><?php echo esc_html( $row['label'] ); ?></div>
							</th>
							<td>
								<label class="ddk-switch">
									<input type="checkbox" id="ddk-<?php echo esc_attr( $row['key'] ); ?>" name="<?php echo esc_attr( $row['key'] ); ?>" value="1" <?php checked( $row['value'] ); ?>>
									<span class="ddk-switch__track" aria-hidden="true"></span>
									<span class="ddk-switch__state"><?php echo $row['value'] ? 'ON' : 'OFF'; ?></span>
								</label>
								<p class="description"><?php echo esc_html( $row['desc'] ); ?></p>
								<code class="ddk-setting-code"><?php echo esc_html( $row['code'] ); ?></code>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>

				<p class="submit ddk-submit">
					<button type="submit" class="button">設定を保存</button>
				</p>
			</form>

			<div class="ddk-card">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-mail-capture-form">
					<input type="hidden" name="action" value="kaihatsu_room_save_mail_capture">
					<?php wp_nonce_field( 'kaihatsu_room_save_mail_capture', 'kaihatsu_room_mail_capture_nonce' ); ?>
					<h2>テストメール捕捉設定</h2>
					<label class="ddk-switch">
						<input type="checkbox" id="ddk-mail-capture-enabled" name="mail_capture_enabled" value="1" <?php checked( $capture_enabled ); ?>>
						<span class="ddk-switch__track" aria-hidden="true"></span>
						<span class="ddk-switch__state"><?php echo $capture_enabled ? 'ON' : 'OFF'; ?></span>
					</label>
					<button type="submit" class="button">設定を保存</button>
					<p class="description">ON にすると <code>wp_mail()</code> を横取りして <code>wp-content/kaihatsu-room/email</code> へ .eml ファイルとして保存します。OFF の間は <code>wp_mail()</code> を横取りしません。デフォルトは OFF です。</p>
				</form>
			</div>

			<span id="ddk-test-login-settings"></span>
			<div class="ddk-card">
				<h2>テスト用パスワードログイン</h2>
				<p class="ddk-lead"><code>authenticate</code> フィルター（優先度 30）で、選択したユーザーだけが設定したテスト用パスワードでログインできるようにします。通常のパスワードでのログインも引き続き利用できます。デフォルトは OFF で、<code>WP_DEBUG</code> が有効かつ動作設定が ON のときだけフィルターが動作します。動作中は管理画面の左メニューが赤色になり、右上のユーザー名横に「簡易ログインモード中」と表示されます。</p>
				<?php if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) : ?>
					<div class="notice notice-warning inline"><p><code>WP_DEBUG</code> が無効のため、動作設定を ON にしてもログインフィルターは動作しません。</p></div>
				<?php endif; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="kaihatsu_room_save_test_login">
					<?php wp_nonce_field( 'kaihatsu_room_save_test_login', 'kaihatsu_room_test_login_nonce' ); ?>

					<table class="form-table ddk-settings-table" role="presentation">
						<tbody>
							<tr>
								<th scope="row">
									<label for="ddk-test-login-enabled">ログインフィルター</label>
									<div class="ddk-setting-label">動作設定</div>
								</th>
								<td>
									<label class="ddk-switch">
										<input type="checkbox" id="ddk-test-login-enabled" name="test_login_enabled" value="1" <?php checked( $test_login_enabled ); ?>>
										<span class="ddk-switch__track" aria-hidden="true"></span>
										<span class="ddk-switch__state"><?php echo $test_login_enabled ? 'ON' : 'OFF'; ?></span>
									</label>
									<p class="description">ON にすると、<code>WP_DEBUG</code> が有効な環境で下で指定したユーザーがテスト用パスワードでログインできます。テスト用パスワードが空の場合は ON にできません。デフォルトは OFF です。</p>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="ddk-test-login-password">テスト用パスワード</label>
									<div class="ddk-setting-label">平文で保存</div>
								</th>
								<td>
									<input type="text" class="regular-text" id="ddk-test-login-password" name="test_login_password" value="<?php echo esc_attr( $test_login_password ); ?>" autocomplete="off" placeholder="temp_pass_123">
									<p class="description">平文で <code>wp_options</code> に保存されます。空の場合はテスト用パスワードでログインできず、ログインフィルターも ON にできません。</p>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="ddk-test-login-timeout">時間制限</label>
									<div class="ddk-setting-label">秒数</div>
								</th>
								<td>
									<input type="number" class="small-text" id="ddk-test-login-timeout" name="test_login_timeout_seconds" value="<?php echo esc_attr( (string) $test_login_timeout ); ?>" min="1" step="1">
									<p class="description">ログインフィルターを ON にしてからこの秒数が経過すると、次回アクセス時に自動で OFF になります（デフォルト <?php echo esc_html( (string) TestLogin::DEFAULT_TIMEOUT ); ?> 秒）。</p>
									<p class="description">最終変更日時: <code><?php echo esc_html( $test_login_changed_at > 0 ? wp_date( 'Y-m-d H:i:s', $test_login_changed_at ) : '未設定' ); ?></code></p>
								</td>
							</tr>
							<tr>
								<th scope="row">
									ログイン可能ユーザー
									<div class="ddk-setting-label">テスト用パスワード</div>
								</th>
								<td>
									<fieldset class="ddk-fieldset">
										<legend class="screen-reader-text">テスト用パスワードでログインできるユーザー</legend>
										<div class="ddk-checkbox-list">
											<?php if ( empty( $test_login_all_users ) ) : ?>
												<p class="description">ユーザーが見つかりません。</p>
											<?php else : ?>
												<?php foreach ( $test_login_all_users as $login_user ) : ?>
													<label class="ddk-check">
														<input type="checkbox" name="test_login_users[]" value="<?php echo esc_attr( (string) $login_user->ID ); ?>" <?php checked( in_array( (int) $login_user->ID, $test_login_users, true ) ); ?>>
														<span class="ddk-check__text"><?php echo esc_html( $login_user->user_login . '（' . $login_user->display_name . '）' ); ?></span>
													</label>
												<?php endforeach; ?>
											<?php endif; ?>
										</div>
									</fieldset>
									<p class="description">チェックしたユーザーだけがテスト用パスワードでログインできます。ユーザー名（ログイン名）またはメールアドレスでログインできます。</p>
								</td>
							</tr>
						</tbody>
					</table>

					<p class="submit ddk-submit">
						<button type="submit" class="button">設定を保存</button>
					</p>
				</form>
			</div>

			<span id="ddk-php-ini-settings"></span>
			<div class="ddk-card">
				<h2>PHP 実行設定（.htaccess / .user.ini）</h2>
				<p class="ddk-lead">現在の PHP SAPI（<code><?php echo esc_html( $php_ini_state['sapi'] ); ?></code>）を判定し、<code>php_value</code> が使える Apache mod_php ではルート <code>.htaccess</code>、それ以外（PHP-FPM・CGI など）ではルート <code>.user.ini</code> へ自動的に書き分けます。もう一方のファイルにある当プラグイン管理ブロックは自動的に削除します。既存の WordPress リライト設定などは保持します。</p>
				<p class="description">書き込み先: <code><?php echo esc_html( $php_ini_state['path'] ); ?></code>（<?php echo esc_html( $php_ini_target ); ?>）</p>
				<?php if ( ! $php_ini_state['writable'] ) : ?>
					<div class="notice notice-warning inline"><p><code><?php echo esc_html( $php_ini_state['path'] ); ?></code> に書き込み権限がありません。</p></div>
				<?php endif; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="kaihatsu_room_save_php_ini">
					<?php wp_nonce_field( 'kaihatsu_room_save_php_ini', 'kaihatsu_room_php_ini_nonce' ); ?>

					<table class="form-table ddk-settings-table" role="presentation">
						<tbody>
							<?php foreach ( $php_ini_fields as $name => $field ) : ?>
								<?php $php_ini_value = isset( $php_ini_state['values'][ $name ] ) ? $php_ini_state['values'][ $name ] : ''; ?>
								<tr>
									<th scope="row">
										<label for="ddk-<?php echo esc_attr( str_replace( '_', '-', $name ) ); ?>"><?php echo esc_html( $name ); ?></label>
										<div class="ddk-setting-label"><?php echo esc_html( $field['label'] ); ?></div>
									</th>
									<td>
										<input type="text" class="regular-text" id="ddk-<?php echo esc_attr( str_replace( '_', '-', $name ) ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $php_ini_value ); ?>" placeholder="<?php echo esc_attr( $field['placeholder'] ); ?>">
										<p class="description"><?php echo wp_kses_post( $field['desc'] ); ?></p>
										<code class="ddk-setting-code"><?php echo esc_html( PhpIni::directive_line( $name, $php_ini_value, $php_ini_state['target'] ) ); ?></code>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>

					<p class="description">
						現在の PHP 実行時設定:
						<?php
						$effective_parts = array();
						foreach ( $php_ini_state['effective'] as $name => $value ) {
							$effective_parts[] = '<code>' . esc_html( $name . ' = ' . $value ) . '</code>';
						}
						echo implode( ' / ', $effective_parts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
						?>
						。<code>.user.ini</code> の変更は <code>user_ini.cache_ttl</code>（既定 300 秒）後に反映される場合があります。
					</p>

					<p class="submit ddk-submit">
						<button type="submit" class="button">PHP 実行設定を保存</button>
					</p>
				</form>
			</div>

			<div class="ddk-card">
				<h2>クリーン</h2>
				<p class="ddk-lead">設定ファイルの復旧と <code>wp-content/kaihatsu-room</code> データディレクトリのクリーンを行います。<code>wp-config.php</code> は初回保存時のバックアップがあれば復元してバックアップファイルを削除し、バックアップが無い場合はプラグインの管理ブロックを削除します。<code>.htaccess</code> / <code>.user.ini</code> は当プラグインの管理ブロックのみを削除します（WordPress のリライト設定など他の記述は保持）。データディレクトリのクリーンは保護ファイル（<code>.htaccess</code> / <code>index.php</code>）を残し、ログ・メールトラップ・設定バックアップ・バックアップ・DBダンプを削除します。</p>
				<div class="ddk-revert-actions">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm('wp-config.php を復旧しますか？');">
						<input type="hidden" name="action" value="kaihatsu_room_restore_wp_config">
						<?php wp_nonce_field( 'kaihatsu_room_restore_wp_config', 'kaihatsu_room_restore_wp_config_nonce' ); ?>
						<button type="submit" class="button">wp-config.php を復旧</button>
					</form>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm('.htaccess の当プラグイン管理ブロックを削除して復旧しますか？');">
						<input type="hidden" name="action" value="kaihatsu_room_restore_php_ini">
						<input type="hidden" name="php_ini_target" value="htaccess">
						<?php wp_nonce_field( 'kaihatsu_room_restore_php_ini', 'kaihatsu_room_restore_php_ini_nonce' ); ?>
						<button type="submit" class="button">.htaccess を復旧</button>
					</form>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm('.user.ini の当プラグイン管理ブロックを削除して復旧しますか？');">
						<input type="hidden" name="action" value="kaihatsu_room_restore_php_ini">
						<input type="hidden" name="php_ini_target" value="user_ini">
						<?php wp_nonce_field( 'kaihatsu_room_restore_php_ini', 'kaihatsu_room_restore_php_ini_nonce' ); ?>
						<button type="submit" class="button">.user.ini を復旧</button>
					</form>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-clean-form" onsubmit="return window.confirm('wp-content/kaihatsu-room 内のログ・メールトラップ・設定バックアップ・バックアップ・DBダンプをすべて削除します。よろしいですか？');">
						<input type="hidden" name="action" value="kaihatsu_room_clean_data_dir">
						<?php wp_nonce_field( 'kaihatsu_room_clean_data_dir', 'kaihatsu_room_clean_data_nonce' ); ?>
						<button type="submit" class="button ddk-button-danger">wp-content/kaihatsu-room をクリーン</button>
					</form>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm('wp-config.php / .htaccess / .user.ini を復旧し、wp-content/kaihatsu-room 内のログ・メールトラップ・設定バックアップ・バックアップ・DBダンプをすべて削除します。よろしいですか？');">
						<input type="hidden" name="action" value="kaihatsu_room_run_all_cleanup">
						<?php wp_nonce_field( 'kaihatsu_room_run_all_cleanup', 'kaihatsu_room_all_cleanup_nonce' ); ?>
						<button type="submit" class="button ddk-button-danger">復旧とクリーンのすべてを実行</button>
					</form>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm('無害化ルールを現在のデフォルトに戻しますか？');">
						<input type="hidden" name="action" value="kaihatsu_room_reset_anonymize_rules">
						<?php wp_nonce_field( 'kaihatsu_room_reset_anonymize_rules', 'kaihatsu_room_anonymize_reset_nonce' ); ?>
						<button type="submit" class="button ddk-button-danger">無害化ルールをデフォルトに戻す</button>
					</form>
				</div>
			</div>

			<?php
			global $wpdb;
			$server_software   = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '';
			$db_server_version = method_exists( $wpdb, 'db_server_info' ) ? $wpdb->db_server_info() : $wpdb->db_version();
			if ( ! is_string( $db_server_version ) || '' === $db_server_version ) {
				$db_server_version = (string) $wpdb->db_version();
			}
			$environment_rows = array(
				'PHP バージョン'            => PHP_VERSION,
				'PHP SAPI'                  => PHP_SAPI,
				'サーバーソフトウェア'      => '' !== $server_software ? $server_software : '(不明)',
				'OS'                        => PHP_OS_FAMILY . ' (' . PHP_OS . ')',
				'WordPress バージョン'      => get_bloginfo( 'version' ),
				'DB サーバーバージョン'     => '' !== $db_server_version ? $db_server_version : '(不明)',
				'DB 名'                     => (string) $wpdb->dbname,
				'テーブルプレフィックス'    => (string) $wpdb->prefix,
				'DB 文字コード / 照合順序'  => (string) $wpdb->charset . ' / ' . (string) $wpdb->collate,
				'memory_limit'              => (string) ini_get( 'memory_limit' ),
				'post_max_size'             => (string) ini_get( 'post_max_size' ),
				'upload_max_filesize'       => (string) ini_get( 'upload_max_filesize' ),
				'max_execution_time'        => (string) ini_get( 'max_execution_time' ),
				'max_input_time'            => (string) ini_get( 'max_input_time' ),
			);
			?>
			<div class="ddk-card">
				<h2>環境情報</h2>
				<table class="ddk-info-list">
					<tbody>
						<?php foreach ( $environment_rows as $label => $value ) : ?>
							<tr>
								<th scope="row"><?php echo esc_html( $label ); ?></th>
								<td><code><?php echo esc_html( $value ); ?></code></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</div>
		<?php
	}

	/*
	 * ------------------------------------------------------------------
	 * Captured mails
	 * ------------------------------------------------------------------
	 */

	/**
	 * Decode a JSON string column into an array of strings.
	 *
	 * @param string $json Raw column value.
	 * @return string[]
	 */
	private static function decode_json_array( $json ) {
		$decoded = json_decode( (string) $json, true );
		if ( ! is_array( $decoded ) ) {
			return array();
		}
		return array_values( array_map( 'strval', $decoded ) );
	}

	/**
	 * Whether headers specify text/html content type.
	 *
	 * @param string[] $headers Decoded headers.
	 * @return bool
	 */
	private static function mail_is_html( $headers ) {
		foreach ( $headers as $header ) {
			if ( 0 === stripos( $header, 'content-type:' ) && false !== stripos( $header, 'text/html' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Handle saving the mail capture enabled setting.
	 */
	public static function handle_save_mail_capture() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_save_mail_capture', 'kaihatsu_room_mail_capture_nonce' );

		MailCapture::set_enabled( ! empty( $_POST['mail_capture_enabled'] ) );
		self::redirect( 'kaihatsu-room', array( 'ddk_notice' => 'mail_capture_saved' ) );
	}

	/**
	 * Handle saving test-password login settings.
	 */
	public static function handle_save_test_login() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_save_test_login', 'kaihatsu_room_test_login_nonce' );

		$enabled  = ! empty( $_POST['test_login_enabled'] );
		$password = isset( $_POST['test_login_password'] ) ? sanitize_text_field( wp_unslash( $_POST['test_login_password'] ) ) : '';
		$users    = isset( $_POST['test_login_users'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['test_login_users'] ) ) : array();
		$timeout  = isset( $_POST['test_login_timeout_seconds'] ) ? absint( wp_unslash( $_POST['test_login_timeout_seconds'] ) ) : TestLogin::get_timeout_seconds();
		if ( $timeout < 1 ) {
			$timeout = TestLogin::DEFAULT_TIMEOUT;
		}

		$result = TestLogin::save_settings( $enabled, $password, $users, $timeout );
		if ( is_wp_error( $result ) ) {
			self::store_error( $result->get_error_message() );
			self::redirect( 'kaihatsu-room', array( 'ddk_error' => 1 ) );
		}
		self::redirect( 'kaihatsu-room', array( 'ddk_notice' => 'test_login_saved' ) );
	}

	/**
	 * Handle test mail submission.
	 */
	public static function handle_send_test_mail() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_send_test_mail' );

		if ( ! MailCapture::is_enabled() ) {
			self::store_error( 'テストメール捕捉設定が OFF のため捕捉できません。開発室設定の「テストメール捕捉設定」を ON にしてください。' );
			self::redirect( 'kaihatsu-room-mails', array( 'ddk_error' => 1 ) );
		}

		$sent = wp_mail(
			'dev-debug@example.com',
			'開発室 (kaihatsu-room) テストメール',
			'<h2>テストメール</h2><p>このメールは wp_mail() から送信されましたが、実際の送信は行われず <code>wp-content/kaihatsu-room/email</code> に .eml ファイルとして保存されています。</p>',
			array( 'Content-Type: text/html; charset=UTF-8' )
		);

		self::redirect(
			'kaihatsu-room-mails',
			array( 'ddk_notice' => $sent ? 'test_mail_sent' : 'test_mail_failed' )
		);
	}

	/**
	 * Handle exporting a single captured mail as an .eml file.
	 */
	public static function handle_export_mail() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		$id = isset( $_GET['mail_id'] ) ? MailCapture::sanitize_id( wp_unslash( $_GET['mail_id'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		check_admin_referer( 'kaihatsu_room_export_mail_' . $id );

		$path = '' !== $id ? MailCapture::get_mail_path( $id ) : '';
		$eml  = '' !== $path ? @file_get_contents( $path ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $eml ) {
			wp_die( '指定されたメールが見つかりませんでした。', '', array( 'response' => 404 ) );
		}

		$name = $id;

		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: message/rfc822' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'Content-Length: ' . strlen( $eml ) );
		header( 'X-Content-Type-Options: nosniff' );
		echo $eml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Raw .eml download.
		exit;
	}

	/**
	 * Handle deleting a single mail.
	 */
	public static function handle_delete_mail() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		$id = isset( $_GET['mail_id'] ) ? MailCapture::sanitize_id( wp_unslash( $_GET['mail_id'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		check_admin_referer( 'kaihatsu_room_delete_mail_' . $id );

		if ( '' !== $id ) {
			MailCapture::delete_mail( $id );
		}

		self::redirect( 'kaihatsu-room-mails', array( 'ddk_notice' => 'mail_deleted' ) );
	}

	/**
	 * Handle clearing all mails.
	 */
	public static function handle_clear_mails() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_clear_mails' );

		MailCapture::clear_mails();
		self::redirect( 'kaihatsu-room-mails', array( 'ddk_notice' => 'mails_cleared' ) );
	}

	/**
	 * Render the mails page (list or detail).
	 */
	public static function render_mails_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$mail_id = isset( $_GET['mail_id'] ) ? MailCapture::sanitize_id( wp_unslash( $_GET['mail_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( '' !== $mail_id ) {
			self::render_mail_detail( $mail_id );
			return;
		}

		$mail_list       = MailCapture::get_mail_list( 100 );
		$mails           = array_reverse( $mail_list['mails'] );
		$count           = $mail_list['count'];
		$capture_enabled = MailCapture::is_enabled();

		self::render_notices();
		?>
		<div class="wrap ddk-wrap">
			<h1>メールトラップ <span class="ddk-count"><?php echo esc_html( number_format_i18n( $count ) ); ?> 件</span></h1>
			<p class="ddk-lead">テストメール捕捉設定が ON のとき、wp_mail() の送信は <code>pre_wp_mail</code> フィルターで横取りされ、実際には送信されずに <code>wp-content/kaihatsu-room/email</code> へ .eml ファイルとして保存されます。</p>

			<div class="ddk-card ddk-actions-card">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-inline-form">
					<input type="hidden" name="action" value="kaihatsu_room_send_test_mail">
					<?php wp_nonce_field( 'kaihatsu_room_send_test_mail' ); ?>
					<button type="submit" class="button" <?php disabled( ! $capture_enabled ); ?>>テストメールを捕捉</button>
				</form>
				<?php if ( ! $capture_enabled ) : ?>
					<p class="description">テストメールを捕捉するには、開発室設定の「テストメール捕捉設定」を ON にして保存してください。</p>
				<?php endif; ?>

				<?php if ( $count > 0 ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-inline-form" onsubmit="return confirm('捕捉済みのメールをすべて削除しますか？');">
						<input type="hidden" name="action" value="kaihatsu_room_clear_mails">
						<?php wp_nonce_field( 'kaihatsu_room_clear_mails' ); ?>
						<button type="submit" class="button ddk-button-danger">全件削除</button>
					</form>
				<?php endif; ?>
			</div>

			<div class="ddk-card ddk-table-card">
				<table class="widefat striped ddk-table">
					<thead>
						<tr>
							<th class="ddk-col-id">ファイル</th>
							<th class="ddk-col-date">日時</th>
							<th>宛先</th>
							<th>件名</th>
							<th class="ddk-col-actions">操作</th>
						</tr>
					</thead>
					<tbody>
					<?php if ( empty( $mails ) ) : ?>
						<tr>
							<td colspan="5" class="ddk-empty">捕捉されたメールはまだありません。開発室設定の「テストメール捕捉設定」を ON にして「テストメールを捕捉」から試せます。</td>
						</tr>
					<?php else : ?>
						<?php foreach ( $mails as $mail ) : ?>
							<?php
							$to     = self::decode_json_array( $mail->to_recipients );
							$detail = add_query_arg(
								array(
									'page'    => 'kaihatsu-room-mails',
									'mail_id' => (string) $mail->id,
								),
								admin_url( 'admin.php' )
							);
							$delete = wp_nonce_url(
								add_query_arg(
									array(
										'action'  => 'kaihatsu_room_delete_mail',
										'mail_id' => (string) $mail->id,
									),
									admin_url( 'admin-post.php' )
								),
								'kaihatsu_room_delete_mail_' . (string) $mail->id
							);
							$export = wp_nonce_url(
								add_query_arg(
									array(
										'action'  => 'kaihatsu_room_export_mail',
										'mail_id' => (string) $mail->id,
									),
									admin_url( 'admin-post.php' )
								),
								'kaihatsu_room_export_mail_' . (string) $mail->id
							);
							?>
							<tr>
								<td><code><?php echo esc_html( (string) $mail->id ); ?></code></td>
								<td class="ddk-nowrap"><?php echo esc_html( $mail->created_at ); ?></td>
								<td><?php echo esc_html( self::truncate( implode( ', ', $to ), 60 ) ); ?></td>
								<td><a href="<?php echo esc_url( $detail ); ?>"><?php echo esc_html( '' !== $mail->subject ? $mail->subject : '(件名なし)' ); ?></a></td>
								<td class="ddk-nowrap">
									<a href="<?php echo esc_url( $detail ); ?>">詳細</a>
									<span class="ddk-sep">|</span>
									<a href="<?php echo esc_url( $export ); ?>">EML</a>
									<span class="ddk-sep">|</span>
									<a class="ddk-link-danger" href="<?php echo esc_url( $delete ); ?>" onclick="return confirm('このメールを削除しますか？');">削除</a>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>
				<?php if ( $count > 100 ) : ?>
					<p class="ddk-muted">最新 100 件を表示しています（全 <?php echo esc_html( number_format_i18n( $count ) ); ?> 件）。</p>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render a single captured mail.
	 *
	 * @param string $mail_id Mail filename.
	 */
	private static function render_mail_detail( $mail_id ) {
		$mail = MailCapture::get_mail( $mail_id );
		if ( ! $mail ) {
			self::store_error( '指定されたメールが見つかりませんでした。' );
			self::redirect( 'kaihatsu-room-mails', array( 'ddk_error' => 1 ) );
		}

		$to          = self::decode_json_array( $mail->to_recipients );
		$headers     = self::decode_json_array( $mail->headers );
		$attachments = self::decode_json_array( $mail->attachments );
		$is_html     = ( ( isset( $mail->content_type ) && false !== stripos( (string) $mail->content_type, 'text/html' ) ) || self::mail_is_html( $headers ) );

		$list_url = add_query_arg( 'page', 'kaihatsu-room-mails', admin_url( 'admin.php' ) );
		$del_url  = wp_nonce_url(
			add_query_arg(
				array(
					'action'  => 'kaihatsu_room_delete_mail',
					'mail_id' => (string) $mail->id,
				),
				admin_url( 'admin-post.php' )
			),
			'kaihatsu_room_delete_mail_' . (string) $mail->id
		);
		$eml_url  = wp_nonce_url(
			add_query_arg(
				array(
					'action'  => 'kaihatsu_room_export_mail',
					'mail_id' => (string) $mail->id,
				),
				admin_url( 'admin-post.php' )
			),
			'kaihatsu_room_export_mail_' . (string) $mail->id
		);

		self::render_notices();
		?>
		<div class="wrap ddk-wrap">
			<h1 class="ddk-title-with-back">
				<a class="button" href="<?php echo esc_url( $list_url ); ?>">← 一覧へ戻る</a>
				<span><?php echo esc_html( '' !== $mail->subject ? $mail->subject : '(件名なし)' ); ?></span>
			</h1>

			<div class="ddk-card">
				<table class="ddk-info-list ddk-mail-meta">
					<tbody>
						<tr><th scope="row">ファイル</th><td><code><?php echo esc_html( (string) $mail->id ); ?></code></td></tr>
						<tr><th scope="row">日時</th><td><?php echo esc_html( $mail->created_at ); ?></td></tr>
						<tr><th scope="row">宛先</th><td><?php echo esc_html( implode( ', ', $to ) ); ?></td></tr>
						<tr><th scope="row">件名</th><td><?php echo esc_html( '' !== $mail->subject ? $mail->subject : '(件名なし)' ); ?></td></tr>
						<?php if ( ! empty( $headers ) ) : ?>
							<tr>
								<th scope="row">ヘッダー</th>
								<td>
									<ul class="ddk-plain-list">
										<?php foreach ( $headers as $header ) : ?>
											<li><code><?php echo esc_html( $header ); ?></code></li>
										<?php endforeach; ?>
									</ul>
								</td>
							</tr>
						<?php endif; ?>
						<?php if ( ! empty( $attachments ) ) : ?>
							<tr>
								<th scope="row">添付ファイル</th>
								<td>
									<ul class="ddk-plain-list">
										<?php foreach ( $attachments as $attachment ) : ?>
											<li><code><?php echo esc_html( $attachment ); ?></code></li>
										<?php endforeach; ?>
									</ul>
								</td>
							</tr>
						<?php endif; ?>
						<tr><th scope="row">本文サイズ</th><td><?php echo esc_html( size_format( strlen( (string) $mail->message ) ) ); ?></td></tr>
					</tbody>
				</table>
				<p class="ddk-mail-actions">
					<a class="button" href="<?php echo esc_url( $eml_url ); ?>">EML をダウンロード</a>
					<a class="button ddk-button-danger" href="<?php echo esc_url( $del_url ); ?>" onclick="return confirm('このメールを削除しますか？');">このメールを削除</a>
				</p>
			</div>

			<?php if ( $is_html ) : ?>
				<div class="ddk-card">
					<h2>HTML プレビュー</h2>
					<iframe class="ddk-mail-preview" sandbox="" srcdoc="<?php echo esc_attr( (string) $mail->message ); ?>" title="メール HTML プレビュー"></iframe>
				</div>
			<?php endif; ?>

			<div class="ddk-card">
				<h2>本文（ソース）</h2>
				<pre class="ddk-mail-source"><?php echo esc_html( (string) $mail->message ); ?></pre>
			</div>
		</div>
		<?php
	}

	/*
	 * ------------------------------------------------------------------
	 * Debug log
	 * ------------------------------------------------------------------
	 */

	/**
	 * Parse debug.log content into timestamp-based entries (chronological order).
	 *
	 * @param string $content Log file content.
	 * @return string[]
	 */
	private static function parse_debug_entries( $content ) {
		if ( '' === trim( (string) $content ) ) {
			return array();
		}

		$lines   = preg_split( '/\r\n|\n|\r/', (string) $content );
		$entries = array();
		$current = '';

		foreach ( $lines as $line ) {
			if ( preg_match( '/^\[[^\]]+\]/', $line ) ) {
				if ( '' !== trim( $current ) ) {
					$entries[] = trim( $current, "\n" );
				}
				$current = $line;
			} elseif ( '' !== trim( $line ) ) {
				$current .= ( '' === $current ? '' : "\n" ) . $line;
			}
		}

		if ( '' !== trim( $current ) ) {
			$entries[] = trim( $current, "\n" );
		}

		return $entries;
	}

	/**
	 * Determine CSS modifier and label for a log entry.
	 *
	 * @param string $text Entry text.
	 * @return array{0:string,1:string}
	 */
	private static function get_log_level( $text ) {
		$first_line = strtok( $text, "\n" );
		if ( is_string( $first_line ) && preg_match( '/\b(Fatal error|Parse error|Recoverable fatal error|Warning|Notice|Deprecated)\b/i', $first_line, $match ) ) {
			$label = $match[1];
			$lower = strtolower( $label );
			if ( false !== strpos( $lower, 'fatal' ) || false !== strpos( $lower, 'parse' ) ) {
				return array( 'fatal', $label );
			}
			if ( false !== strpos( $lower, 'warning' ) ) {
				return array( 'warning', $label );
			}
			return array( 'notice', $label );
		}
		return array( 'info', '' );
	}

	/**
	 * Render debug log entries newest-first.
	 *
	 * @param string[] $entries Reversed entries.
	 * @param bool     $exists  Whether the log file exists.
	 * @return string
	 */
	private static function render_debug_entries_html( $entries, $exists ) {
		if ( empty( $entries ) ) {
			$message = $exists
				? 'ログはまだありません。WP_DEBUG と WP_DEBUG_LOG を有効にしてエラーを発生させると記録されます。'
				: 'ログファイルはまだ存在しません。WP_DEBUG_LOG を有効にしてページを表示すると作成されます。';
			return '<div class="ddk-empty">' . esc_html( $message ) . '</div>';
		}

		$html = '';
		foreach ( $entries as $entry ) {
			$time = '';
			$body = $entry;
			if ( preg_match( '/^\[([^\]]+)\]\s*(.*)$/s', $entry, $match ) ) {
				$time = $match[1];
				$body = $match[2];
			}
			list( $level_class, $level_label ) = self::get_log_level( $entry );

			$html .= '<article class="ddk-log-entry ddk-log-entry--' . esc_attr( $level_class ) . '">';
			$html .= '<header class="ddk-log-entry__head">';
			if ( '' !== $time ) {
				$html .= '<span class="ddk-log-entry__time">[' . esc_html( $time ) . ']</span>';
			}
			if ( '' !== $level_label ) {
				$html .= '<span class="ddk-log-entry__level">' . esc_html( $level_label ) . '</span>';
			}
			$html .= '</header><pre class="ddk-log-entry__body">' . esc_html( $body ) . '</pre></article>';
		}
		return $html;
	}

	/**
	 * Build payload for the debug log viewer (initial render and AJAX).
	 *
	 * @return array
	 */
	private static function get_debug_log_payload() {
		$path   = Storage::get_debug_log_path();
		$reader = Storage::read_tail( $path, self::DEBUG_TAIL_SIZE );
		$all    = self::parse_debug_entries( $reader['content'] );
		$limit  = max( 1, (int) apply_filters( 'kaihatsu_room_log_entries_limit', 300 ) );
		$shown  = array_slice( array_reverse( $all ), 0, $limit );

		if ( $reader['exists'] ) {
			$meta = sprintf(
				'%1$s ・ %2$s ・ 更新: %3$s ・ 表示: 最新 %4$d 件',
				$path,
				size_format( $reader['size'] ),
				wp_date( 'Y-m-d H:i:s', $reader['mtime'] ),
				count( $shown )
			);
		} else {
			$meta = $path . ' はまだ存在しません。';
		}

		return array(
			'signature'  => $reader['signature'],
			'html'       => self::render_debug_entries_html( $shown, $reader['exists'] ),
			'meta'       => $meta,
			'checked_at' => wp_date( 'H:i:s' ),
		);
	}

	/**
	 * Render the debug log viewer page.
	 */
	public static function render_debug_log_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$enabled = defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG;
		$payload = self::get_debug_log_payload();

		self::render_notices();
		?>
		<div class="wrap ddk-wrap">
			<h1>デバッグログ</h1>
			<p class="ddk-lead">WP_DEBUG_LOG の内容を新しい順に表示します。自動更新を有効にすると一定間隔で最新状態を取得します。</p>

			<?php if ( ! $enabled ) : ?>
				<div class="notice notice-warning">
					<p>WP_DEBUG_LOG が無効です。<a href="<?php echo esc_url( admin_url( 'admin.php?page=kaihatsu-room' ) ); ?>">設定</a>から有効にしてください。</p>
				</div>
			<?php endif; ?>

			<div class="ddk-card ddk-viewer" data-ddk-viewer="debug" data-signature="<?php echo esc_attr( $payload['signature'] ); ?>">
				<div class="ddk-viewer__toolbar">
					<div class="ddk-viewer__controls">
						<label class="ddk-check"><input type="checkbox" class="ddk-auto-refresh" checked> 自動更新</label>
						<select class="ddk-interval" aria-label="更新間隔">
							<option value="5000">5 秒</option>
							<option value="10000" selected>10 秒</option>
							<option value="30000">30 秒</option>
							<option value="60000">60 秒</option>
						</select>
						<button type="button" class="button ddk-refresh">今すぐ更新</button>
					</div>
					<span class="ddk-viewer__status" aria-live="polite"></span>
				</div>
				<p class="ddk-viewer__meta"><?php echo esc_html( $payload['meta'] ); ?></p>
				<p class="ddk-viewer__checked">最終取得: <span class="ddk-checked-at"><?php echo esc_html( $payload['checked_at'] ); ?></span></p>
				<div class="ddk-viewer__list"><?php echo $payload['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped while building the HTML. ?></div>
			</div>

			<?php
			$download_url = wp_nonce_url(
				add_query_arg( 'action', 'kaihatsu_room_download_debug_log', admin_url( 'admin-post.php' ) ),
				'kaihatsu_room_download_debug_log'
			);
			?>
			<div class="ddk-card ddk-actions-card">
				<div class="ddk-debug-log-actions">
					<a class="button" href="<?php echo esc_url( $download_url ); ?>">デバッグログをダウンロード</a>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-inline-form">
						<input type="hidden" name="action" value="kaihatsu_room_write_test_log">
						<?php wp_nonce_field( 'kaihatsu_room_write_test_log', 'kaihatsu_room_test_log_nonce' ); ?>
						<button type="submit" class="button">テストログを出力</button>
					</form>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-inline-form" onsubmit="return confirm('デバッグログをクリアしますか？');">
						<input type="hidden" name="action" value="kaihatsu_room_clear_debug_log">
						<?php wp_nonce_field( 'kaihatsu_room_clear_debug_log' ); ?>
						<button type="submit" class="button ddk-button-danger">デバッグログをクリア</button>
					</form>
				</div>
				<p class="ddk-muted">ログファイル: <code><?php echo esc_html( Storage::get_debug_log_path() ); ?></code></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Handle downloading the debug log file.
	 */
	public static function handle_download_debug_log() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_download_debug_log' );

		$path = Storage::get_debug_log_path();
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			wp_die( 'デバッグログファイルが見つかりませんでした。', '', array( 'response' => 404 ) );
		}

		$download_name = basename( $path );
		$ascii_name    = preg_replace( '/[^\x20-\x7E]/', '_', $download_name );
		$size          = (int) filesize( $path );

		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: text/plain; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . str_replace( '"', '', (string) $ascii_name ) . '"; filename*=UTF-8\'\'' . rawurlencode( $download_name ) );
		header( 'Content-Length: ' . $size );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}

	/**
	 * Append a harmless test entry to the debug log.
	 */
	public static function handle_write_test_log() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_write_test_log', 'kaihatsu_room_test_log_nonce' );

		if ( false === Storage::ensure_dir() ) {
			self::store_error( 'デバッグログの保存先ディレクトリを作成できませんでした。' );
			self::redirect( 'kaihatsu-room-debug-log', array( 'ddk_error' => 1 ) );
		}

		$path    = Storage::get_debug_log_path();
		$message = sprintf(
			'[%s] 開発室 (kaihatsu-room): test log entry (%s)%s',
			gmdate( 'd-M-Y H:i:s' ) . ' UTC',
			wp_date( 'Y-m-d H:i:s' ),
			PHP_EOL
		);
		$written = @file_put_contents( $path, $message, FILE_APPEND | LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.PHP.NoSilencedErrors.Discouraged

		if ( false === $written ) {
			self::store_error( 'テストログを書き込めませんでした。ファイルの書き込み権限を確認してください。' );
			self::redirect( 'kaihatsu-room-debug-log', array( 'ddk_error' => 1 ) );
		}

		self::store_success( sprintf( '書き込み先: %s', $path ) );
		self::redirect( 'kaihatsu-room-debug-log', array( 'ddk_notice' => 'debug_log_test_written' ) );
	}

	/**
	 * Handle clearing the debug log file.
	 */
	public static function handle_clear_debug_log() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_clear_debug_log' );

		$path = Storage::get_debug_log_path();
		if ( is_file( $path ) ) {
			$cleared = is_writable( $path ) && false !== @file_put_contents( $path, '', LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.PHP.NoSilencedErrors.Discouraged
			if ( ! $cleared ) {
				self::store_error( 'デバッグログをクリアできませんでした。ファイルの書き込み権限を確認してください。' );
				self::redirect( 'kaihatsu-room-debug-log', array( 'ddk_error' => 1 ) );
			}
		}

		self::redirect( 'kaihatsu-room-debug-log', array( 'ddk_notice' => 'debug_log_cleared' ) );
	}

	/*
	 * ------------------------------------------------------------------
	 * Query log
	 * ------------------------------------------------------------------
	 */

	/**
	 * Render query rows HTML.
	 *
	 * @param array $data Result of QueryLogger::get_recent_queries().
	 * @return string
	 */
	private static function render_query_rows_html( $data ) {
		if ( empty( $data['rows'] ) ) {
			$message = ! empty( $data['exists'] )
				? 'クエリログはまだありません。SAVEQUERIES を有効にしてページを表示すると記録されます。'
				: 'クエリログファイルはまだ存在しません。SAVEQUERIES を有効にしてページを表示すると作成されます。';
			return '<div class="ddk-empty">' . esc_html( $message ) . '</div>';
		}

		$html  = '<div class="ddk-query-scroll"><table class="widefat ddk-query-table">';
		$html .= '<thead><tr><th class="ddk-q-time">時刻</th><th class="ddk-q-duration">実行時間</th><th>SQL</th><th>呼び出し元</th><th>リクエスト</th></tr></thead><tbody>';

		foreach ( $data['rows'] as $row ) {
			$ms           = $row['duration'] * 1000;
			$is_slow      = $ms >= 50;
			$time         = $row['request_time'] > 0 ? wp_date( 'm/d H:i:s', (int) $row['request_time'] ) : '-';
			$caller       = (string) $row['caller'];
			$caller_short = self::truncate( $caller, 180 );
			$request      = trim( $row['request_method'] . ' ' . $row['request_uri'] );

			$html .= '<tr class="ddk-query-row' . ( $is_slow ? ' ddk-query-row--slow' : '' ) . '">';
			$html .= '<td class="ddk-nowrap">' . esc_html( $time ) . '</td>';
			$html .= '<td class="ddk-nowrap"><span class="ddk-duration' . ( $is_slow ? ' ddk-duration--slow' : '' ) . '">' . esc_html( number_format_i18n( $ms, 2 ) ) . ' ms</span></td>';
			$html .= '<td class="ddk-q-sql"><code>' . esc_html( $row['sql'] ) . '</code></td>';
			$html .= '<td class="ddk-q-caller"><code' . ( $caller !== $caller_short ? ' title="' . esc_attr( $caller ) . '"' : '' ) . '>' . esc_html( $caller_short ) . '</code></td>';
			$html .= '<td class="ddk-q-request"><code>' . esc_html( self::truncate( $request, 120 ) ) . '</code></td>';
			$html .= '</tr>';
		}

		$html .= '</tbody></table></div>';
		return $html;
	}

	/**
	 * Build payload for the query log viewer.
	 *
	 * @return array
	 */
	private static function get_query_log_payload() {
		$data = QueryLogger::get_recent_queries();
		$rows = $data['rows'];

		if ( $data['exists'] ) {
			$meta = sprintf(
				'%1$s ・ %2$s ・ 更新: %3$s ・ 表示: 最新 %4$d クエリ',
				$data['path'],
				size_format( $data['size'] ),
				$data['mtime'] > 0 ? wp_date( 'Y-m-d H:i:s', $data['mtime'] ) : '-',
				count( $rows )
			);
			if ( ! empty( $data['latest_request'] ) ) {
				$latest = $data['latest_request'];
				$meta  .= sprintf(
					' ・ 最新リクエスト: %1$s %2$s（%3$d クエリ / %4$s ms）',
					$latest['method'],
					self::truncate( $latest['uri'], 80 ),
					$latest['count'],
					number_format_i18n( $latest['total'] * 1000, 2 )
				);
			}
		} else {
			$meta = $data['path'] . ' はまだ存在しません。SAVEQUERIES を有効にしてページを表示すると記録されます。';
		}

		return array(
			'signature'  => $data['signature'],
			'html'       => self::render_query_rows_html( $data ),
			'meta'       => $meta,
			'checked_at' => wp_date( 'H:i:s' ),
		);
	}

	/**
	 * Render the query log viewer page.
	 */
	public static function render_query_log_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$enabled = defined( 'SAVEQUERIES' ) && SAVEQUERIES;
		$payload = self::get_query_log_payload();

		self::render_notices();
		?>
		<div class="wrap ddk-wrap">
			<h1>クエリログ</h1>
			<p class="ddk-lead">SAVEQUERIES で記録された DB クエリを新しい順に表示します。各ページの表示時に <code>$wpdb->queries</code> の内容をログファイルへ追記しています。</p>

			<?php if ( ! $enabled ) : ?>
				<div class="notice notice-warning">
					<p>SAVEQUERIES が無効です。<a href="<?php echo esc_url( admin_url( 'admin.php?page=kaihatsu-room' ) ); ?>">設定</a>で有効にすると、次のリクエストからクエリが記録されます。</p>
				</div>
			<?php endif; ?>

			<div class="ddk-card ddk-viewer" data-ddk-viewer="query" data-signature="<?php echo esc_attr( $payload['signature'] ); ?>">
				<div class="ddk-viewer__toolbar">
					<div class="ddk-viewer__controls">
						<button type="button" class="button ddk-refresh">更新</button>
					</div>
					<span class="ddk-viewer__status" aria-live="polite"></span>
				</div>
				<p class="ddk-viewer__meta"><?php echo esc_html( $payload['meta'] ); ?></p>
				<p class="ddk-viewer__checked">最終取得: <span class="ddk-checked-at"><?php echo esc_html( $payload['checked_at'] ); ?></span></p>
				<div class="ddk-viewer__list"><?php echo $payload['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped while building the HTML. ?></div>
			</div>

			<div class="ddk-card ddk-actions-card">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-inline-form" onsubmit="return confirm('クエリログをクリアしますか？');">
					<input type="hidden" name="action" value="kaihatsu_room_clear_query_log">
					<?php wp_nonce_field( 'kaihatsu_room_clear_query_log' ); ?>
					<button type="submit" class="button ddk-button-danger">クエリログをクリア</button>
				</form>
				<p class="ddk-muted">ログファイル: <code><?php echo esc_html( Storage::get_query_log_path() ); ?></code></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Handle clearing the query log.
	 */
	public static function handle_clear_query_log() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_clear_query_log' );

		QueryLogger::clear_log();
		self::redirect( 'kaihatsu-room-query-log', array( 'ddk_notice' => 'query_log_cleared' ) );
	}

	/**
	 * Render the test-password login access log page.
	 */
	public static function render_test_login_log_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$path   = Storage::get_test_login_log_path();
		$reader = Storage::read_tail( $path, 1048576 );
		$limit  = (int) apply_filters( 'kaihatsu_room_test_login_log_entries_limit', 300 );
		$limit  = $limit > 0 ? $limit : 300;
		$rows   = array();
		if ( $reader['exists'] && '' !== $reader['content'] ) {
			$lines = preg_split( '/\r?\n/', $reader['content'] );
			if ( is_array( $lines ) ) {
				foreach ( array_reverse( $lines ) as $line ) {
					$line = trim( $line );
					if ( '' === $line ) {
						continue;
					}
					$entry = json_decode( $line, true );
					if ( ! is_array( $entry ) ) {
						continue;
					}
					$rows[] = array(
						'time'     => isset( $entry['time'] ) ? (string) $entry['time'] : '',
						'username' => isset( $entry['username'] ) ? (string) $entry['username'] : '',
						'ip'       => isset( $entry['ip'] ) ? (string) $entry['ip'] : '',
					);
					if ( count( $rows ) >= $limit ) {
						break;
					}
				}
			}
		}

		self::render_notices();
		?>
		<div class="wrap ddk-wrap">
			<h1>ログイン <span class="ddk-count"><?php echo esc_html( number_format_i18n( count( $rows ) ) ); ?> 件</span></h1>
			<p class="ddk-lead">テスト用パスワードログイン（簡易ログインモード）でログインしたアクセス履歴です。新しい順に表示します。</p>

			<div class="ddk-card ddk-table-card">
				<table class="widefat striped ddk-table">
					<thead>
						<tr>
							<th class="ddk-col-date">日時</th>
							<th>ユーザー名</th>
							<th>IP アドレス</th>
						</tr>
					</thead>
					<tbody>
					<?php if ( empty( $rows ) ) : ?>
						<tr>
							<td colspan="3" class="ddk-empty">テストパスワードのアクセスログはまだありません。</td>
						</tr>
					<?php else : ?>
						<?php foreach ( $rows as $row ) : ?>
							<tr>
								<td class="ddk-nowrap"><?php echo esc_html( $row['time'] ); ?></td>
								<td><?php echo esc_html( $row['username'] ); ?></td>
								<td><code><?php echo esc_html( $row['ip'] ); ?></code></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>
				<p class="ddk-muted">ログファイル: <code><?php echo esc_html( $path ); ?></code>
					<?php if ( $reader['exists'] ) : ?>
						（<?php echo esc_html( size_format( (int) $reader['size'] ) ); ?>）
					<?php endif; ?>
				</p>
			</div>

			<div class="ddk-card ddk-actions-card">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-inline-form" onsubmit="return confirm('ログイン履歴をクリアしますか？');">
					<input type="hidden" name="action" value="kaihatsu_room_clear_test_login_log">
					<?php wp_nonce_field( 'kaihatsu_room_clear_test_login_log' ); ?>
					<button type="submit" class="button ddk-button-danger">ログをクリア</button>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Clear the test-password login access log.
	 */
	public static function handle_clear_test_login_log() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_clear_test_login_log' );

		$path = Storage::get_test_login_log_path();
		if ( is_file( $path ) ) {
			@file_put_contents( $path, '', LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.PHP.NoSilencedErrors.Discouraged
		}
		self::redirect( 'kaihatsu-room-test-login-log', array( 'ddk_notice' => 'test_login_log_cleared' ) );
	}

	/*
	 * ------------------------------------------------------------------
	 * Directory backups
	 * ------------------------------------------------------------------
	 */

	/**
	 * Handle saving backup target directories.
	 */
	public static function handle_save_backup_dirs() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_save_backup_dirs', 'kaihatsu_room_backup_dirs_nonce' );

		$raw = isset( $_POST['backup_dirs'] ) ? wp_unslash( $_POST['backup_dirs'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated by normalize_dir_list().
		if ( is_array( $raw ) ) {
			$inputs = array_map( 'strval', $raw );
		} else {
			$lines  = preg_split( '/\r\n|\r|\n/', (string) $raw );
			$inputs = is_array( $lines ) ? $lines : array();
		}
		$result = Backup::normalize_dir_list( $inputs );
		if ( ! empty( $result['errors'] ) ) {
			self::store_error( implode( ' / ', $result['errors'] ) );
			self::redirect( 'kaihatsu-room-backups', array( 'ddk_error' => 1 ) );
		}

		update_option( Backup::OPTION_DIRS, $result['dirs'], false );
		self::redirect( 'kaihatsu-room-backups', array( 'ddk_notice' => 'backup_dirs_saved' ) );
	}

	/**
	 * Handle creating a ZIP backup through the CLI worker.
	 */
	public static function handle_create_backup() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_create_backup', 'kaihatsu_room_backup_create_nonce' );

		$selected_raw = isset( $_POST['backup_dirs'] ) ? (array) wp_unslash( $_POST['backup_dirs'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated by normalize_dir_list().
		$selected_raw = array_map( 'strval', $selected_raw );
		$normalized   = Backup::normalize_dir_list( $selected_raw );
		$saved_dirs   = Backup::get_saved_dirs();
		$selected     = array_values( array_intersect( $normalized['dirs'], $saved_dirs ) );

		if ( ! empty( $normalized['errors'] ) || empty( $selected ) ) {
			self::store_error( ! empty( $normalized['errors'] ) ? implode( ' / ', $normalized['errors'] ) : 'バックアップ対象のディレクトリを1つ以上選択してください。' );
			self::redirect( 'kaihatsu-room-backups', array( 'ddk_error' => 1 ) );
		}

		$name = isset( $_POST['backup_name'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['backup_name'] ) ) : '';
		@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$results = Backup::run_cli_worker(
			'create-individual',
			array(
				'dirs' => $selected,
				'name' => $name,
			)
		);
		if ( is_wp_error( $results ) ) {
			self::store_error( $results->get_error_message() );
			self::redirect( 'kaihatsu-room-backups', array( 'ddk_error' => 1 ) );
		}
		$results = is_array( $results ) ? $results : array();

		$details = array();
		foreach ( $results as $result ) {
			$details[] = sprintf(
				'%1$s（%2$s / %3$d ファイル）',
				$result['file'],
				size_format( $result['size'] ),
				$result['files']
			);
		}
		self::store_success( implode( ' / ', $details ) );
		self::redirect( 'kaihatsu-room-backups', array( 'ddk_notice' => 'backup_created' ) );
	}

	/**
	 * Handle downloading a ZIP backup.
	 */
	public static function handle_download_backup() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		$file = isset( $_GET['file'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['file'] ) ) : '';
		check_admin_referer( 'kaihatsu_room_download_backup_' . $file );

		$path = Backup::resolve_archive_path( $file );
		if ( is_wp_error( $path ) ) {
			wp_die( esc_html( $path->get_error_message() ), '', array( 'response' => 404 ) );
		}

		$download_name = basename( $path );
		$ascii_name    = preg_replace( '/[^\x20-\x7E]/', '_', $download_name );
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . str_replace( '"', '', (string) $ascii_name ) . '"; filename*=UTF-8\'\'' . rawurlencode( $download_name ) );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}

	/**
	 * Handle extracting a ZIP backup through the CLI worker.
	 */
	public static function handle_extract_backup() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_extract_backup', 'kaihatsu_room_extract_nonce' );

		$file        = isset( $_POST['backup_file'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['backup_file'] ) ) : '';
		$destination = isset( $_POST['backup_destination'] ) ? trim( (string) wp_unslash( $_POST['backup_destination'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated by prepare_destination().
		$overwrite   = ! empty( $_POST['backup_overwrite'] );

		@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$result = Backup::run_cli_worker(
			'extract',
			array(
				'file'        => $file,
				'destination' => $destination,
				'overwrite'   => $overwrite,
			)
		);
		if ( is_wp_error( $result ) ) {
			self::store_error( $result->get_error_message() );
			self::redirect( 'kaihatsu-room-backups', array( 'ddk_error' => 1 ) );
		}

		self::store_success(
			sprintf(
				'%1$d エントリを %2$s に展開しました。',
				$result['entries'],
				'.' === $result['relative'] ? 'WordPress ルート' : $result['relative']
			)
		);
		self::redirect( 'kaihatsu-room-backups', array( 'ddk_notice' => 'backup_extracted' ) );
	}

	/**
	 * Handle overwriting a stored backup ZIP with an uploaded ZIP and extracting it.
	 */
	public static function handle_upload_backup() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_upload_backup', 'kaihatsu_room_backup_upload_nonce' );

		$file        = isset( $_POST['backup_file'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['backup_file'] ) ) : '';
		$destination = isset( $_POST['backup_destination'] ) ? trim( (string) wp_unslash( $_POST['backup_destination'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated by Backup::prepare_destination().
		$overwrite   = ! empty( $_POST['backup_overwrite'] );

		if ( empty( $_FILES['backup_upload'] ) || ! is_array( $_FILES['backup_upload'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			self::store_error( 'アップロードする ZIP ファイルを選択してください。' );
			self::redirect( 'kaihatsu-room-backups', array( 'ddk_error' => 1 ) );
		}

		$upload = $_FILES['backup_upload']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$code   = isset( $upload['error'] ) ? (int) $upload['error'] : UPLOAD_ERR_NO_FILE;
		if ( UPLOAD_ERR_OK !== $code ) {
			$messages = array(
				UPLOAD_ERR_INI_SIZE   => 'アップロードファイルがサーバーの上限を超えています。',
				UPLOAD_ERR_FORM_SIZE  => 'アップロードファイルがフォームの上限を超えています。',
				UPLOAD_ERR_PARTIAL    => 'ファイルのアップロードが途中で中断されました。',
				UPLOAD_ERR_NO_FILE    => 'アップロードする ZIP ファイルを選択してください。',
				UPLOAD_ERR_NO_TMP_DIR => 'アップロード用の一時ディレクトリが利用できません。',
				UPLOAD_ERR_CANT_WRITE => 'アップロードファイルを一時保存できませんでした。',
				UPLOAD_ERR_EXTENSION  => 'PHP 拡張機能によりアップロードが中断されました。',
			);
			self::store_error( isset( $messages[ $code ] ) ? $messages[ $code ] : 'ファイルのアップロードに失敗しました。' );
			self::redirect( 'kaihatsu-room-backups', array( 'ddk_error' => 1 ) );
		}

		$tmp_name = isset( $upload['tmp_name'] ) ? (string) $upload['tmp_name'] : '';
		$name     = isset( $upload['name'] ) ? sanitize_file_name( (string) wp_unslash( $upload['name'] ) ) : '';
		if ( '' === $tmp_name || ! is_uploaded_file( $tmp_name ) ) {
			self::store_error( 'アップロードされたファイルを確認できませんでした。' );
			self::redirect( 'kaihatsu-room-backups', array( 'ddk_error' => 1 ) );
		}
		if ( isset( $upload['size'] ) && (int) $upload['size'] > Backup::max_upload_bytes() ) {
			self::store_error( 'ZIP ファイルがアップロードの上限サイズを超えています。' );
			self::redirect( 'kaihatsu-room-backups', array( 'ddk_error' => 1 ) );
		}

		@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		try {
			$replaced = Backup::replace_archive_from_upload( $file, $tmp_name, $name );
		} catch ( \Throwable $e ) {
			$replaced = new \WP_Error( 'backup_upload_exception', $e->getMessage() );
		}
		if ( is_wp_error( $replaced ) ) {
			self::store_error( $replaced->get_error_message() );
			self::redirect( 'kaihatsu-room-backups', array( 'ddk_error' => 1 ) );
		}

		$result = Backup::run_cli_worker(
			'extract',
			array(
				'file'        => $replaced['file'],
				'destination' => $destination,
				'overwrite'   => $overwrite,
			)
		);
		if ( is_wp_error( $result ) ) {
			self::store_error( 'ZIP の上書きは完了しましたが、展開に失敗しました: ' . $result->get_error_message() );
			self::redirect( 'kaihatsu-room-backups', array( 'ddk_error' => 1 ) );
		}

		self::store_success(
			sprintf(
				'%1$s を上書きしました（%2$s / %3$s ファイル）。%4$d エントリを %5$s に展開しました。',
				$replaced['file'],
				size_format( $replaced['size'] ),
				number_format_i18n( (int) $replaced['files'] ),
				$result['entries'],
				'.' === $result['relative'] ? 'WordPress ルート' : $result['relative']
			)
		);
		self::redirect( 'kaihatsu-room-backups', array( 'ddk_notice' => 'backup_uploaded' ) );
	}

	/**
	 * Handle deleting a ZIP backup.
	 */
	public static function handle_delete_backup() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		$file = isset( $_POST['backup_file'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['backup_file'] ) ) : '';
		check_admin_referer( 'kaihatsu_room_delete_backup_' . $file, 'kaihatsu_room_delete_nonce' );

		$result = Backup::delete_archive( $file );
		if ( is_wp_error( $result ) ) {
			self::store_error( $result->get_error_message() );
			self::redirect( 'kaihatsu-room-backups', array( 'ddk_error' => 1 ) );
		}

		self::redirect( 'kaihatsu-room-backups', array( 'ddk_notice' => 'backup_deleted' ) );
	}

	/**
	 * Render the directory backups page.
	 */
	public static function render_backups_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$saved_dirs  = Backup::get_saved_dirs();
		$backups     = Backup::list_backups();
		$backup_dir  = Backup::get_backup_dir();
		$dir_choices = Backup::list_directory_choices();
		foreach ( $saved_dirs as $saved_dir ) {
			if ( ! in_array( $saved_dir, $dir_choices, true ) ) {
				$dir_choices[] = $saved_dir;
			}
		}
		sort( $dir_choices, SORT_NATURAL | SORT_FLAG_CASE );

		self::render_notices();
		?>
		<div class="wrap ddk-wrap">
			<h1>バックアップ</h1>
			<p class="ddk-lead">wp-content 以下の指定したディレクトリ（複数可）をディレクトリごとに個別の ZIP に保存し、ダウンロード・解凍できます。ZIP の作成と解凍はコマンド（PHP CLI ワーカー）経由で実行されます。解凍先の初期値はバックアップ元のディレクトリです。</p>

			<div class="ddk-card">
				<h2>バックアップ対象ディレクトリ（wp-content 以下）</h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="kaihatsu_room_save_backup_dirs">
					<?php wp_nonce_field( 'kaihatsu_room_save_backup_dirs', 'kaihatsu_room_backup_dirs_nonce' ); ?>
					<div class="ddk-select2" data-ddk-select2 data-ddk-name="backup_dirs[]" data-ddk-allow-custom="1" data-ddk-placeholder="ディレクトリを検索、またはパスを入力して Enter" data-ddk-options="<?php echo esc_attr( wp_json_encode( $dir_choices, JSON_UNESCAPED_UNICODE ) ); ?>">
						<div class="ddk-select2__control">
							<div class="ddk-select2__tags"></div>
							<input type="search" class="ddk-select2__search" autocomplete="off" aria-label="バックアップ対象ディレクトリを検索">
						</div>
						<div class="ddk-select2__dropdown" hidden></div>
						<div class="ddk-select2__values">
							<?php foreach ( $saved_dirs as $saved_dir ) : ?>
								<input type="hidden" name="backup_dirs[]" value="<?php echo esc_attr( $saved_dir ); ?>">
							<?php endforeach; ?>
						</div>
					</div>
					<p class="description">候補を検索して選択するか、パスを入力して Enter で追加できます（複数可）。WordPress ルートからの相対パス、または絶対パスで指定します。存在するディレクトリのみ保存されます。バックアップ対象は <code>wp-content</code> 以下のみ指定でき、<code>wp-content/kaihatsu-room</code> 配下は自動的に除外されます。未設定時のデフォルトは現在適用中のテーマディレクトリです。</p>
					<p class="submit ddk-submit"><button type="submit" class="button">対象ディレクトリを保存</button></p>
				</form>
			</div>

			<div class="ddk-card">
				<h2>ZIP バックアップを作成</h2>
				<p class="description">各ディレクトリ内の <code>.zipignore</code>（gitignore 形式: <code>*.log</code>、<code>cache/</code>、<code>!important.log</code>、<code>**</code> など）に従って不要なファイルを除外します。サブディレクトリの <code>.zipignore</code> も評価され、後から書かれたルールが優先されます。</p>
				<?php if ( empty( $saved_dirs ) ) : ?>
					<p class="ddk-muted">先にバックアップ対象ディレクトリを保存してください。</p>
				<?php else : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="kaihatsu_room_create_backup">
						<?php wp_nonce_field( 'kaihatsu_room_create_backup', 'kaihatsu_room_backup_create_nonce' ); ?>
						<fieldset class="ddk-fieldset">
							<legend>個別に ZIP 化するディレクトリ</legend>
							<div class="ddk-checkbox-list">
								<?php foreach ( $saved_dirs as $dir ) : ?>
									<label class="ddk-check">
										<input type="checkbox" name="backup_dirs[]" value="<?php echo esc_attr( $dir ); ?>" checked>
										<code class="ddk-check__text"><?php echo esc_html( $dir ); ?></code>
									</label>
								<?php endforeach; ?>
							</div>
							<p class="description">チェックしたディレクトリごとに個別の ZIP ファイルを作成します（複数選択しても 1 つの ZIP にはまとめません）。</p>
						</fieldset>
						<p class="ddk-field-row">
							<label for="ddk-backup-name"><strong>アーカイブ名</strong></label>
							<input type="text" id="ddk-backup-name" name="backup_name" class="regular-text code" placeholder="backup-YYYYMMDD-HHMMSS-ディレクトリ名">
							<span class="description">空欄なら各 ZIP は <code>backup-日時-ディレクトリ名</code> になります。複数選択時に名前を入力した場合は <code>名前-ディレクトリ名</code> になります。</span>
						</p>
						<p class="description">各 ZIP は対象ディレクトリの中身をそのまま ZIP のルートに格納します（先頭に対象ディレクトリ名は入りません）。同名アーカイブがある場合は自動で連番を付けます。</p>
						<p class="submit ddk-submit"><button type="submit" class="button">ZIP バックアップを作成（コマンド経由）</button></p>
					</form>
				<?php endif; ?>
			</div>

			<div class="ddk-card">
				<h2>保存済みバックアップ <span class="ddk-count"><?php echo esc_html( number_format_i18n( count( $backups ) ) ); ?> 件</span></h2>
				<p class="ddk-muted">保存先: <code><?php echo esc_html( $backup_dir ); ?></code>（Web からアクセス不可）</p>

				<?php if ( empty( $backups ) ) : ?>
					<div class="ddk-empty">バックアップはまだありません。</div>
				<?php else : ?>
					<div class="ddk-backup-list">
						<?php foreach ( $backups as $backup ) : ?>
							<?php
							$download_url          = wp_nonce_url(
								add_query_arg(
									array(
										'action' => 'kaihatsu_room_download_backup',
										'file'   => rawurlencode( $backup['file'] ),
									),
									admin_url( 'admin-post.php' )
								),
								'kaihatsu_room_download_backup_' . $backup['file']
							);
							$original_destination  = Backup::get_original_destination( $backup['file'] );
							$suggested_destination = Backup::suggest_destination( $backup['file'], $original_destination );
							$zip_command           = Backup::local_zip_command( $backup['file'], isset( $backup['dirs'] ) ? (array) $backup['dirs'] : array() );
							$unzip_command         = Backup::local_unzip_command( $backup['file'], isset( $backup['dirs'] ) ? (array) $backup['dirs'] : array() );
							?>
							<div class="ddk-backup-item">
								<div class="ddk-backup-item__head">
									<div>
										<strong class="ddk-backup-item__name"><code><?php echo esc_html( $backup['file'] ); ?></code></strong>
										<div class="ddk-backup-item__meta">
											<?php echo esc_html( size_format( $backup['size'] ) ); ?>
											<span class="ddk-sep">・</span>
											<?php echo esc_html( number_format_i18n( $backup['files'] ) ); ?> ファイル
											<span class="ddk-sep">・</span>
											<?php echo esc_html( wp_date( 'Y-m-d H:i:s', $backup['mtime'] ) ); ?>
											<?php if ( ! empty( $backup['dirs'] ) ) : ?>
												<br>対象: <code><?php echo esc_html( implode( ', ', $backup['dirs'] ) ); ?></code>
											<?php endif; ?>
										</div>
									</div>
									<div class="ddk-backup-item__actions">
										<a class="button" href="<?php echo esc_url( $download_url ); ?>">ZIP をダウンロード</a>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-inline-form" onsubmit="return confirm('このバックアップを削除しますか？');">
											<input type="hidden" name="action" value="kaihatsu_room_delete_backup">
											<input type="hidden" name="backup_file" value="<?php echo esc_attr( $backup['file'] ); ?>">
											<?php wp_nonce_field( 'kaihatsu_room_delete_backup_' . $backup['file'], 'kaihatsu_room_delete_nonce' ); ?>
											<button type="submit" class="button ddk-button-danger">削除</button>
										</form>
									</div>
								</div>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-extract-form" data-ddk-original="<?php echo esc_attr( $original_destination ); ?>">
									<input type="hidden" name="action" value="kaihatsu_room_extract_backup">
									<input type="hidden" name="backup_file" value="<?php echo esc_attr( $backup['file'] ); ?>">
									<?php wp_nonce_field( 'kaihatsu_room_extract_backup', 'kaihatsu_room_extract_nonce' ); ?>
									<label class="ddk-extract-field">
										<span>解凍先</span>
										<input type="text" name="backup_destination" class="regular-text code" data-ddk-backup-destination value="<?php echo esc_attr( $suggested_destination ); ?>">
									</label>
									<label class="ddk-check"><input type="checkbox" name="backup_overwrite" value="1"> 上書きを許可</label>
									<button type="submit" class="button">解凍（コマンド経由）</button>
								</form>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="ddk-extract-form ddk-backup-upload-form" data-ddk-original="<?php echo esc_attr( $original_destination ); ?>" data-ddk-upload="1">
									<input type="hidden" name="action" value="kaihatsu_room_upload_backup">
									<input type="hidden" name="backup_file" value="<?php echo esc_attr( $backup['file'] ); ?>">
									<?php wp_nonce_field( 'kaihatsu_room_upload_backup', 'kaihatsu_room_backup_upload_nonce' ); ?>
									<label class="ddk-extract-field">
										<span>ZIP ファイル</span>
										<input type="file" name="backup_upload" accept=".zip" required>
									</label>
									<label class="ddk-extract-field">
										<span>解凍先</span>
										<input type="text" name="backup_destination" class="regular-text code" data-ddk-backup-destination value="<?php echo esc_attr( $suggested_destination ); ?>">
									</label>
									<label class="ddk-check"><input type="checkbox" name="backup_overwrite" value="1"> 上書きを許可</label>
									<button type="submit" class="button">アップロードして上書き・解凍</button>
								</form>
								<?php if ( '' !== $zip_command ) : ?>
									<details class="ddk-backup-command">
										<summary>ローカルで同じバックアップを取る zip コマンド</summary>
										<pre><code><?php echo esc_html( $zip_command ); ?></code></pre>
										<p class="description">WordPress ルートディレクトリで実行します。ZIP 内のパス構成はプラグインのバックアップと同じで、<code>wp-content/kaihatsu-room</code> は除外されます。</p>
									</details>
								<?php endif; ?>
								<?php if ( '' !== $unzip_command ) : ?>
									<details class="ddk-backup-command">
										<summary>ローカルで同じバックアップを展開する unzip コマンド</summary>
										<pre><code><?php echo esc_html( $unzip_command ); ?></code></pre>
										<p class="description">WordPress ルートディレクトリで実行します。<code>zip</code> コマンドで作成した ZIP を対象ディレクトリに置いた状態で、元のディレクトリへ上書き展開します。</p>
									</details>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Handle creating a ZIP database dump file in the dbdump directory.
	 */
	public static function handle_create_db_dump() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_create_db_dump', 'kaihatsu_room_db_dump_nonce' );

		$structure_raw = isset( $_POST['structure_tables'] ) ? (array) wp_unslash( $_POST['structure_tables'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$data_raw      = isset( $_POST['data_tables'] ) ? (array) wp_unslash( $_POST['data_tables'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$structure = array();
		foreach ( $structure_raw as $raw_table ) {
			if ( is_scalar( $raw_table ) ) {
				$structure[] = sanitize_text_field( (string) $raw_table );
			}
		}
		$data = array();
		foreach ( $data_raw as $raw_table ) {
			if ( is_scalar( $raw_table ) ) {
				$data[] = sanitize_text_field( (string) $raw_table );
			}
		}

		$structure_tables = DbDump::filter_tables( $structure );
		$data_tables      = DbDump::filter_tables( $data );

		if ( empty( $structure_tables ) && empty( $data_tables ) ) {
			self::store_error( 'ダンプするテーブル（構造またはデータ）を1つ以上選択してください。' );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}
		if ( ! DbDump::is_supported() ) {
			self::store_error( 'この環境では DB ダンプに必要な mysqli 機能を利用できません。' );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}

		$anonymize = ! empty( $_POST['dump_anonymize'] );
		@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$filenames = DbDump::suggest_filenames();

		try {
			$result = DbDump::create_archive( $structure_tables, $filenames['zip'], $data_tables, $anonymize );
		} catch ( \Throwable $e ) {
			self::store_error( $e->getMessage() );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}

		self::store_success(
			sprintf(
				'%1$s を保存しました（%2$s / %3$s テーブル%4$s）。',
				$result['file'],
				size_format( (int) $result['size'] ),
				number_format_i18n( count( $result['tables'] ) ),
				$anonymize ? '・個人情報/Email を無害化' : ''
			)
		);
		self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_notice' => 'db_dump_created' ) );
	}

	/**
	 * Handle downloading a stored database dump ZIP file.
	 */
	public static function handle_download_db_dump() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		$file = isset( $_GET['file'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['file'] ) ) : '';
		check_admin_referer( 'kaihatsu_room_download_db_dump_' . $file );

		$path = DbDump::resolve_dump_path( $file );
		if ( is_wp_error( $path ) ) {
			wp_die( esc_html( $path->get_error_message() ), '', array( 'response' => 404 ) );
		}

		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		nocache_headers();
		$filename = basename( $path );
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . str_replace( '"', '', $filename ) . '"' );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}

	/**
	 * Handle deleting a stored database dump ZIP file.
	 */
	public static function handle_delete_db_dump() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		$file = isset( $_POST['dump_file'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['dump_file'] ) ) : '';
		check_admin_referer( 'kaihatsu_room_delete_db_dump_' . $file, 'kaihatsu_room_db_dump_delete_nonce' );

		$result = DbDump::delete_dump( $file );
		if ( is_wp_error( $result ) ) {
			self::store_error( $result->get_error_message() );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}

		self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_notice' => 'db_dump_deleted' ) );
	}

	/**
	 * Validate the SQL in a stored database dump ZIP without importing it.
	 */
	public static function handle_check_saved_db_dump() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_check_saved_db_dump', 'kaihatsu_room_check_saved_db_dump_nonce' );

		$file = isset( $_POST['dump_file'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['dump_file'] ) ) : '';
		if ( ! DbRestore::is_supported() ) {
			self::store_error( 'この環境では DB リストアに必要な mysqli 機能を利用できません。' );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}

		$path = DbDump::resolve_dump_path( $file );
		if ( is_wp_error( $path ) ) {
			self::store_error( $path->get_error_message() );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}

		@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		try {
			$result = DbRestore::validate_upload( $path, basename( $path ) );
		} catch ( \Throwable $e ) {
			$result = new \WP_Error( 'restore_exception', $e->getMessage() );
		}

		if ( is_wp_error( $result ) ) {
			self::store_error( $result->get_error_message() );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}

		self::store_success(
			sprintf(
				'%1$s: SQL にエラーはありません（CREATE %2$d テーブル / INSERT %3$d テーブル / %4$s ステートメント）。テーブルは変更していません。',
				basename( $path ),
				count( $result['tables'] ),
				count( $result['insert_tables'] ),
				number_format_i18n( (int) $result['statements'] )
			)
		);
		self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_notice' => 'db_dump_checked' ) );
	}

	/**
	 * Handle restoring the database from a stored database dump ZIP file.
	 */
	public static function handle_restore_saved_db_dump() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_restore_saved_db_dump', 'kaihatsu_room_restore_saved_db_dump_nonce' );

		$file = isset( $_POST['dump_file'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['dump_file'] ) ) : '';
		if ( empty( $_POST['restore_saved_confirm'] ) ) {
			self::store_error( 'テーブルを削除してリストアすることにチェックを入れてください。' );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}
		if ( ! DbRestore::is_supported() ) {
			self::store_error( 'この環境では DB リストアに必要な mysqli 機能を利用できません。' );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}

		$path = DbDump::resolve_dump_path( $file );
		if ( is_wp_error( $path ) ) {
			self::store_error( $path->get_error_message() );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}

		$anonymize = ! empty( $_POST['restore_saved_anonymize'] );
		@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		try {
			$result = DbRestore::restore_upload(
				$path,
				basename( $path ),
				array(
					'anonymize' => $anonymize,
					'backup'    => true,
				)
			);
		} catch ( \Throwable $e ) {
			$result = new \WP_Error( 'restore_exception', $e->getMessage() );
		}

		if ( is_wp_error( $result ) ) {
			self::store_error( $result->get_error_message() );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}

		$backup_file = isset( $result['backup']['file'] ) ? (string) $result['backup']['file'] : '';
		self::store_success(
			sprintf(
				'%1$s から %2$d テーブルを削除・再作成し、%3$s 行をインポートしました（%4$s ステートメント）。%5$s%6$s',
				basename( $path ),
				count( $result['tables'] ),
				number_format_i18n( (int) $result['inserted'] ),
				number_format_i18n( (int) $result['statements'] ),
				'' !== $backup_file ? ' リストア前バックアップ: ' . $backup_file . '。' : '',
				! empty( $result['anonymized'] ) ? ' 個人情報/Email を無害化しました。' : ''
			)
		);
		self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_notice' => 'db_restored' ) );
	}

	/**
	 * Handle restoring the database from an uploaded SQL or ZIP file.
	 */
	public static function handle_restore_db() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_restore_db', 'kaihatsu_room_db_restore_nonce' );

		if ( empty( $_POST['restore_confirm'] ) ) {
			self::store_error( 'テーブルを削除してリストアすることにチェックを入れてください。' );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}
		if ( ! DbRestore::is_supported() ) {
			self::store_error( 'この環境では DB リストアに必要な mysqli 機能を利用できません。' );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}
		if ( empty( $_FILES['restore_file'] ) || ! is_array( $_FILES['restore_file'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			self::store_error( 'リストア用のファイルを選択してください。' );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}

		$file = $_FILES['restore_file']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$code = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
		if ( UPLOAD_ERR_OK !== $code ) {
			$messages = array(
				UPLOAD_ERR_INI_SIZE   => 'アップロードファイルがサーバーの上限を超えています。',
				UPLOAD_ERR_FORM_SIZE  => 'アップロードファイルがフォームの上限を超えています。',
				UPLOAD_ERR_PARTIAL    => 'ファイルのアップロードが途中で中断されました。',
				UPLOAD_ERR_NO_FILE    => 'リストア用のファイルを選択してください。',
				UPLOAD_ERR_NO_TMP_DIR => 'アップロード用の一時ディレクトリが利用できません。',
				UPLOAD_ERR_CANT_WRITE => 'アップロードファイルを一時保存できませんでした。',
				UPLOAD_ERR_EXTENSION  => 'PHP 拡張機能によりアップロードが中断されました。',
			);
			self::store_error( isset( $messages[ $code ] ) ? $messages[ $code ] : 'ファイルのアップロードに失敗しました。' );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}

		$tmp_name = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		$name     = isset( $file['name'] ) ? sanitize_file_name( (string) wp_unslash( $file['name'] ) ) : '';
		if ( '' === $tmp_name || ! is_uploaded_file( $tmp_name ) ) {
			self::store_error( 'アップロードされたファイルを確認できませんでした。' );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}
		$anonymize = ! empty( $_POST['restore_anonymize'] );
		@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		try {
			$result = DbRestore::restore_upload(
				$tmp_name,
				$name,
				array(
					'anonymize' => $anonymize,
					'backup'    => true,
				)
			);
		} catch ( \Throwable $e ) {
			$result = new \WP_Error( 'restore_exception', $e->getMessage() );
		}

		if ( is_wp_error( $result ) ) {
			self::store_error( $result->get_error_message() );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}

		$backup_file = isset( $result['backup']['file'] ) ? (string) $result['backup']['file'] : '';
		self::store_success(
			sprintf(
				'%1$d テーブルを削除・再作成し、%2$s 行をインポートしました（%3$s ステートメント）。%4$s%5$s',
				count( $result['tables'] ),
				number_format_i18n( (int) $result['inserted'] ),
				number_format_i18n( (int) $result['statements'] ),
				'' !== $backup_file ? ' リストア前バックアップ: ' . $backup_file . '。' : '',
				! empty( $result['anonymized'] ) ? ' 個人情報/Email を無害化しました。' : ''
			)
		);
		self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_notice' => 'db_restored' ) );
	}

	/**
	 * Save DB anonymization rules.
	 */
	public static function handle_save_anonymize_rules() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_save_anonymize_rules', 'kaihatsu_room_anonymize_rules_nonce' );

		$raw    = isset( $_POST['anonymize_rules'] ) ? wp_unslash( $_POST['anonymize_rules'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated by DbAnonymizer::save_rules().
		$result = DbAnonymizer::save_rules( is_array( $raw ) ? $raw : array() );
		if ( is_wp_error( $result ) ) {
			self::store_error( $result->get_error_message() );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}
		self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_notice' => 'anonymize_rules_saved' ) );
	}

	/**
	 * Reset DB anonymization rules to defaults.
	 */
	public static function handle_reset_anonymize_rules() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_reset_anonymize_rules', 'kaihatsu_room_anonymize_reset_nonce' );

		DbAnonymizer::reset_defaults();
		self::redirect( 'kaihatsu-room', array( 'ddk_notice' => 'anonymize_rules_reset' ) );
	}

	/**
	 * Render the database dump and restore page.
	 */
	public static function render_db_dump_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$tables    = DbDump::get_tables();
		$supported = DbDump::is_supported();
		$stats     = $supported ? DbDump::get_table_stats() : array();
		$dumps     = DbDump::list_dumps();
		$dump_dir  = DbDump::get_dump_dir();

		self::render_notices();
		?>
		<div class="wrap ddk-wrap">
			<h1>DBダンプ・リストア</h1>
			<p class="ddk-lead">データベースのテーブルを SQL ダンプ（<code>CREATE TABLE</code> / <code>INSERT</code>）として生成し、<code>wp-content/kaihatsu-room/dbdump</code> に ZIP で保存します。保存済みダンプごとにダウンロード・リストアでき、アップロードした SQL / ZIP からのリストアもできます。ダンプ・リストア時に個人情報やメールアドレスを無害化でき、リストア時はテーブル削除前に現在のDBバックアップを自動作成します。</p>

			<?php if ( ! $supported ) : ?>
				<div class="notice notice-error"><p>この環境では DB ダンプ・リストアに必要な mysqli 機能を利用できません。</p></div>
			<?php endif; ?>

			<?php if ( empty( $tables ) ) : ?>
				<div class="ddk-card"><div class="ddk-empty">ダンプできるテーブルが見つかりませんでした。</div></div>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-card" id="ddk-db-dump-form">
					<input type="hidden" name="action" value="kaihatsu_room_create_db_dump">
					<?php wp_nonce_field( 'kaihatsu_room_create_db_dump', 'kaihatsu_room_db_dump_nonce' ); ?>

					<h2>ダンプするテーブル <span class="ddk-count"><?php echo esc_html( number_format_i18n( count( $tables ) ) ); ?> テーブル</span></h2>
					<p class="description">テーブルごとに「構造」（<code>DROP TABLE IF EXISTS</code> と <code>CREATE TABLE</code>）と「データ」（<code>INSERT</code>）を個別に選択できます。データが不要な場合は構造だけ、構造定義が既にある場合はデータだけをチェックしてください。構造のみのテーブルには <code>INSERT</code> を出力しません。</p>
					<p class="description">件数と予想サイズは <code>information_schema</code> の統計値です。InnoDB の件数は概算値になります。予想サイズはデータとインデックスの合計です。</p>

					<div class="ddk-db-table-tools">
						<span class="ddk-db-tool-group">
							<strong>構造</strong>
							<button type="button" class="button" id="ddk-db-structure-all">すべて選択</button>
							<button type="button" class="button" id="ddk-db-structure-none">すべて解除</button>
						</span>
						<span class="ddk-db-tool-group">
							<strong>データ</strong>
							<button type="button" class="button" id="ddk-db-data-all">すべて選択</button>
							<button type="button" class="button" id="ddk-db-data-none">すべて解除</button>
						</span>
					</div>

					<div class="ddk-db-table-list">
						<table class="widefat striped ddk-db-table">
							<thead>
								<tr>
									<th scope="col">テーブル</th>
									<th scope="col" class="ddk-db-table-count">件数</th>
									<th scope="col" class="ddk-db-table-size">予想サイズ</th>
									<th scope="col" class="ddk-db-table-flag">構造</th>
									<th scope="col" class="ddk-db-table-flag">データ</th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $tables as $index => $table ) : ?>
									<?php
									$table_id   = 'ddk-db-table-' . $index;
									$table_stat = isset( $stats[ $table ] ) ? $stats[ $table ] : null;
									?>
									<tr>
										<td><code><?php echo esc_html( $table ); ?></code></td>
										<td class="ddk-db-table-count">
											<?php echo esc_html( is_array( $table_stat ) ? sprintf( '約 %s 行', number_format_i18n( $table_stat['rows'] ) ) : '—' ); ?>
										</td>
										<td class="ddk-db-table-size">
											<?php echo esc_html( is_array( $table_stat ) ? size_format( (int) $table_stat['total_bytes'], 1 ) : '—' ); ?>
										</td>
										<td class="ddk-db-table-flag">
											<label class="ddk-db-check" for="<?php echo esc_attr( $table_id . '-structure' ); ?>">
												<input type="checkbox" id="<?php echo esc_attr( $table_id . '-structure' ); ?>" name="structure_tables[]" value="<?php echo esc_attr( $table ); ?>" checked>
												<span class="screen-reader-text"><?php echo esc_html( $table ); ?> の構造</span>
											</label>
										</td>
										<td class="ddk-db-table-flag">
											<label class="ddk-db-check" for="<?php echo esc_attr( $table_id . '-data' ); ?>">
												<input type="checkbox" id="<?php echo esc_attr( $table_id . '-data' ); ?>" name="data_tables[]" value="<?php echo esc_attr( $table ); ?>" checked>
												<span class="screen-reader-text"><?php echo esc_html( $table ); ?> のデータ</span>
											</label>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>

					<p class="submit ddk-submit ddk-db-action-row">
						<label class="ddk-check"><input type="checkbox" name="dump_anonymize" value="1"> 個人情報・メールアドレスを無害化</label>
						<button type="submit" class="button" <?php disabled( ! $supported ); ?>>DBダンプを作成（ZIP 保存）</button>
					</p>
				</form>
			<?php endif; ?>

			<div class="ddk-card" id="ddk-db-dump-list">
				<h2>保存済みDBダンプ <span class="ddk-count"><?php echo esc_html( number_format_i18n( count( $dumps ) ) ); ?> 件</span></h2>
				<p class="ddk-muted">保存先: <code><?php echo esc_html( $dump_dir ); ?></code>（Web からアクセス不可）</p>

				<?php if ( empty( $dumps ) ) : ?>
					<div class="ddk-empty">保存済みのDBダンプはまだありません。</div>
				<?php else : ?>
					<div class="ddk-backup-list">
						<?php foreach ( $dumps as $dump ) : ?>
							<?php
							$download_url = wp_nonce_url(
								add_query_arg(
									array(
										'action' => 'kaihatsu_room_download_db_dump',
										'file'   => rawurlencode( $dump['file'] ),
									),
									admin_url( 'admin-post.php' )
								),
								'kaihatsu_room_download_db_dump_' . $dump['file']
							);
							?>
							<div class="ddk-backup-item">
								<div class="ddk-backup-item__head">
									<div>
										<strong class="ddk-backup-item__name"><code><?php echo esc_html( $dump['file'] ); ?></code></strong>
										<div class="ddk-backup-item__meta">
											<?php echo esc_html( size_format( $dump['size'] ) ); ?>
											<span class="ddk-sep">・</span>
											<?php echo esc_html( wp_date( 'Y-m-d H:i:s', $dump['mtime'] ) ); ?>
										</div>
									</div>
									<div class="ddk-backup-item__actions">
										<a class="button" href="<?php echo esc_url( $download_url ); ?>">ZIP をダウンロード</a>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-inline-form">
											<input type="hidden" name="action" value="kaihatsu_room_check_saved_db_dump">
											<input type="hidden" name="dump_file" value="<?php echo esc_attr( $dump['file'] ); ?>">
											<?php wp_nonce_field( 'kaihatsu_room_check_saved_db_dump', 'kaihatsu_room_check_saved_db_dump_nonce' ); ?>
											<button type="submit" class="button" <?php disabled( ! $supported ); ?>>SQL をチェック（実行しない）</button>
										</form>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-inline-form" onsubmit="return confirm('このDBダンプを削除しますか？');">
											<input type="hidden" name="action" value="kaihatsu_room_delete_db_dump">
											<input type="hidden" name="dump_file" value="<?php echo esc_attr( $dump['file'] ); ?>">
											<?php wp_nonce_field( 'kaihatsu_room_delete_db_dump_' . $dump['file'], 'kaihatsu_room_db_dump_delete_nonce' ); ?>
											<button type="submit" class="button ddk-button-danger">削除</button>
										</form>
									</div>
								</div>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-extract-form ddk-db-restore-saved-form" data-ddk-file="<?php echo esc_attr( $dump['file'] ); ?>">
									<input type="hidden" name="action" value="kaihatsu_room_restore_saved_db_dump">
									<input type="hidden" name="dump_file" value="<?php echo esc_attr( $dump['file'] ); ?>">
									<?php wp_nonce_field( 'kaihatsu_room_restore_saved_db_dump', 'kaihatsu_room_restore_saved_db_dump_nonce' ); ?>
									<div class="ddk-db-action-row">
										<label class="ddk-check"><input type="checkbox" name="restore_saved_confirm" value="1"> テーブルを削除してこのダンプからリストアすることを確認しました</label>
										<label class="ddk-check"><input type="checkbox" name="restore_saved_anonymize" value="1"> 個人情報・Email を無害化してリストア</label>
										<button type="submit" class="button" <?php disabled( ! $supported ); ?>>このダンプからリストア</button>
									</div>
								</form>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>

			<div class="ddk-card" id="ddk-db-restore-card">
				<h2>DBリストア（ファイルアップロード）</h2>
				<p>バックアップした <code>.sql</code> または <code>.zip</code>（ZIP 内に <code>.sql</code> ファイルが 1 つ）をアップロードして復元します。</p>
				<p class="description">実行前に、SQL の構文・許可されたステートメント・対象テーブル、および一時テーブルへの実行結果を検証します。検証でエラーが見つかった場合、既存のテーブルは変更しません。検証に成功した場合のみ、現在のDBバックアップを <code>wp-content/kaihatsu-room/dbdump</code> に自動作成してから、ダンプに含まれる <code>CREATE TABLE</code> の対象テーブルを <code>DROP TABLE</code> して再作成・インポートします（データのみのテーブルは削除せず追記します）。</p>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="ddk-restore-form" id="ddk-db-restore-form">
					<input type="hidden" name="action" value="kaihatsu_room_restore_db">
					<?php wp_nonce_field( 'kaihatsu_room_restore_db', 'kaihatsu_room_db_restore_nonce' ); ?>

					<div class="ddk-field-row">
						<label for="ddk-restore-file">SQL / ZIP ファイル</label>
						<input type="file" id="ddk-restore-file" name="restore_file" accept=".sql,.zip" required>
					</div>
					<div class="ddk-db-action-row">
						<label class="ddk-check">
							<input type="checkbox" name="restore_confirm" value="1">
							テーブルを削除してリストアすることを確認しました
						</label>
						<label class="ddk-check">
							<input type="checkbox" name="restore_anonymize" value="1">
							個人情報・Email を無害化してリストア
						</label>
						<p class="submit ddk-submit">
							<button type="submit" class="button" <?php disabled( ! $supported ); ?>>DBをリストア</button>
						</p>
					</div>
				</form>
			</div>

			<?php $anonymize_rules = DbAnonymizer::get_rules(); ?>
			<div class="ddk-card" id="ddk-db-anonymize-rules-card">
				<h2>無害化ルール設定</h2>
				<p class="description">DBダンプ・リストア時に「個人情報・メールアドレスを無害化」を ON にしたとき適用するルールです。フック名はルールの識別名、フックパターンは対象にマッチする正規表現、置換パターンはマッチ内で置換する正規表現（空ならマッチ全体を置換データに置換）、置換データは置換文字列です。ランダムを有効にすると置換データは使用せず、数字・大文字・小文字の文字種と長さを保ったランダム文字列に置換します（置換データ欄は無効化されます）。デフォルトに戻すボタンは開発室設定の「クリーン」欄にあります。</p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="ddk-db-anonymize-rules-form">
					<input type="hidden" name="action" value="kaihatsu_room_save_anonymize_rules">
					<?php wp_nonce_field( 'kaihatsu_room_save_anonymize_rules', 'kaihatsu_room_anonymize_rules_nonce' ); ?>
					<div class="ddk-db-anonymize-rules-wrap">
						<table class="widefat striped ddk-db-anonymize-rules-table">
							<thead>
								<tr>
									<th scope="col">フック名</th>
									<th scope="col">フックパターン</th>
									<th scope="col">置換パターン</th>
									<th scope="col">置換データ</th>
									<th scope="col">ランダム</th>
									<th scope="col">操作</th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $anonymize_rules as $rule_index => $rule ) : ?>
									<tr class="ddk-anonymize-rule-row">
										<td><input type="text" name="anonymize_rules[<?php echo esc_attr( (string) $rule_index ); ?>][hook]" value="<?php echo esc_attr( $rule['hook'] ); ?>" aria-label="フック名"></td>
										<td><input type="text" name="anonymize_rules[<?php echo esc_attr( (string) $rule_index ); ?>][pattern]" value="<?php echo esc_attr( $rule['pattern'] ); ?>" aria-label="フックパターン"></td>
										<td><input type="text" name="anonymize_rules[<?php echo esc_attr( (string) $rule_index ); ?>][replace_pattern]" value="<?php echo esc_attr( $rule['replace_pattern'] ); ?>" aria-label="置換パターン"></td>
										<td><input type="text" name="anonymize_rules[<?php echo esc_attr( (string) $rule_index ); ?>][replace_data]" value="<?php echo esc_attr( $rule['replace_data'] ); ?>" aria-label="置換データ"<?php disabled( ! empty( $rule['random'] ) ); ?>></td>
										<td><label class="ddk-check"><input type="checkbox" name="anonymize_rules[<?php echo esc_attr( (string) $rule_index ); ?>][random]" value="1" <?php checked( ! empty( $rule['random'] ) ); ?>><span class="screen-reader-text">ランダム</span></label></td>
										<td><button type="button" class="button ddk-remove-anonymize-rule">削除</button></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
					<div class="ddk-db-action-row">
						<button type="button" class="button" id="ddk-add-anonymize-rule">ルールを追加</button>
						<button type="submit" class="button">無害化ルールを保存</button>
					</div>
				</form>
				<template id="ddk-anonymize-rule-template">
					<tr class="ddk-anonymize-rule-row">
						<td><input type="text" name="anonymize_rules[__INDEX__][hook]" value="" aria-label="フック名"></td>
						<td><input type="text" name="anonymize_rules[__INDEX__][pattern]" value="" aria-label="フックパターン"></td>
						<td><input type="text" name="anonymize_rules[__INDEX__][replace_pattern]" value="" aria-label="置換パターン"></td>
						<td><input type="text" name="anonymize_rules[__INDEX__][replace_data]" value="" aria-label="置換データ"></td>
						<td><label class="ddk-check"><input type="checkbox" name="anonymize_rules[__INDEX__][random]" value="1"><span class="screen-reader-text">ランダム</span></label></td>
						<td><button type="button" class="button ddk-remove-anonymize-rule">削除</button></td>
					</tr>
				</template>
			</div>
		</div>
		<?php
	}

	/*
	 * ------------------------------------------------------------------
	 * AJAX
	 * ------------------------------------------------------------------
	 */

	/**
	 * AJAX: debug log payload.
	 */
	public static function ajax_debug_log() {
		check_ajax_referer( self::AJAX_NONCE, 'nonce' );
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => '権限がありません。' ), 403 );
		}
		wp_send_json_success( self::get_debug_log_payload() );
	}

	/**
	 * AJAX: query log payload.
	 */
	public static function ajax_query_log() {
		check_ajax_referer( self::AJAX_NONCE, 'nonce' );
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => '権限がありません。' ), 403 );
		}
		wp_send_json_success( self::get_query_log_payload() );
	}
}
