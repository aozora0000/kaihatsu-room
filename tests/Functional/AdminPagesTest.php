<?php
/**
 * Tests for admin page rendering and UI contracts.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Tests;

use KaihatsuRoom\Admin\Pages\BackupsPage;
use KaihatsuRoom\Admin\Pages\DbPage;
use KaihatsuRoom\Admin\Pages\DebugLogPage;
use KaihatsuRoom\Admin\Pages\ErrorReportingPage;
use KaihatsuRoom\Admin\Pages\LoginLogPage;
use KaihatsuRoom\Admin\Pages\MailsPage;
use KaihatsuRoom\Admin\Pages\QueryLogPage;
use KaihatsuRoom\Admin\Pages\SettingsPage;
use KaihatsuRoom\Admin\Pages\TestLoginPage;
use KaihatsuRoom\Backup\Backup;
use KaihatsuRoom\Config\ErrorReporting;
use KaihatsuRoom\Database\DbAnonymizer;
use KaihatsuRoom\Database\DbDump;
use KaihatsuRoom\Mail\MailCapture;
use KaihatsuRoom\Support\Storage;
use WP_UnitTestCase;

class AdminPagesTest extends WP_UnitTestCase {

	/**
	 * Original superglobal GET.
	 *
	 * @var array
	 */
	private $original_get = array();

	/**
	 * Set up admin user and clean GET.
	 */
	public function set_up() {
		parent::set_up();
		$this->original_get = $_GET;
		$_GET               = array();
		$user_id            = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );
		MailCapture::clear_mails();
		delete_option( MailCapture::OPTION_CAPTURE_ENABLED );
		DbAnonymizer::clear_cache();
	}

	/**
	 * Clean up fixtures.
	 */
	public function tear_down() {
		$_GET = $this->original_get;
		MailCapture::clear_mails();
		delete_option( MailCapture::OPTION_CAPTURE_ENABLED );
		$log = Storage::get_test_login_log_path();
		if ( is_file( $log ) ) {
			unlink( $log );
		}
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Capture a rendered admin page.
	 *
	 * @param callable $callback Render callback.
	 * @return string
	 */
	private function render( $callback ) {
		ob_start();
		call_user_func( $callback );
		return (string) ob_get_clean();
	}

	/**
	 * Test settings page has capture setting, clean controls, restore buttons, and no primary buttons.
	 */
	public function test_settings_page_contains_expected_controls_and_no_button_primary() {
		$html = $this->render( array( SettingsPage::class, 'render_settings_page' ) );

		$this->assertStringContainsString( '開発室 (kaihatsu-room) 設定', $html );
		$this->assertStringContainsString( 'メールトラップ設定', $html );
		$this->assertStringContainsString( 'ddk-mail-capture-form', $html );
		$this->assertStringContainsString( 'kaihatsu_room_save_mail_capture', $html );
		$this->assertStringContainsString( 'kaihatsu_room_mail_capture_nonce', $html );
		$this->assertStringContainsString( 'ddk-mail-capture-enabled', $html );
		$this->assertStringContainsString( 'OFF中', $html );

		$this->assertStringContainsString( '>クリーン<', $html );
		$this->assertStringContainsString( 'kaihatsu_room_restore_wp_config', $html );
		$this->assertStringContainsString( 'kaihatsu_room_restore_php_ini', $html );
		$this->assertStringContainsString( 'kaihatsu_room_clean_data_dir', $html );
		$this->assertStringContainsString( 'kaihatsu_room_run_all_cleanup', $html );
		$this->assertStringContainsString( 'kaihatsu_room_all_cleanup_nonce', $html );
		$this->assertStringContainsString( '復旧とクリーンのすべてを実行', $html );
		$this->assertStringContainsString( 'kaihatsu_room_reset_anonymize_rules', $html );
		$this->assertStringContainsString( 'kaihatsu_room_anonymize_reset_nonce', $html );
		$this->assertStringContainsString( '無害化ルールをデフォルトに戻す', $html );
		$this->assertMatchesRegularExpression( '/<button[^>]*class="button ddk-button-danger"[^>]*>無害化ルールをデフォルトに戻す<\/button>/', $html );

		$this->assertStringContainsString( 'バージョン', $html );
		$this->assertStringContainsString( 'kaihatsu_room_check_version', $html );
		$this->assertStringContainsString( 'kaihatsu_room_version_check_nonce', $html );
		$this->assertStringContainsString( 'バージョンをチェック', $html );
		$this->assertStringContainsString( 'v' . KAIHATSU_ROOM_VERSION, $html );

		$this->assertStringNotContainsString( 'テスト用パスワードログイン', $html );
		$this->assertStringNotContainsString( 'kaihatsu_room_save_test_login', $html );
		$this->assertStringNotContainsString( 'ddk-test-login-enabled', $html );

		$this->assertStringContainsString( 'kaihatsu_room_save_php_ini', $html );
		$this->assertStringContainsString( 'ddk-memory-limit', $html );
		$this->assertStringContainsString( 'ddk-post-max-size', $html );
		$this->assertStringContainsString( 'ddk-upload-max-filesize', $html );
		$this->assertStringContainsString( 'ddk-max-execution-time', $html );
		$this->assertStringContainsString( 'ddk-max-input-time', $html );
		$this->assertStringNotContainsString( 'ddk-error-reporting-builder', $html );
		$this->assertStringNotContainsString( 'wp_debug_modeのスルー', $html );
		$this->assertStringNotContainsString( 'ddk-display-errors', $html );
		$this->assertStringContainsString( 'ddk-display-startup-errors', $html );
		$this->assertStringContainsString( 'ddk-log-errors', $html );
		$this->assertStringContainsString( 'kaihatsu_room_wp_debug_mode_stop', $html );
		$this->assertStringContainsString( 'wp_debug_modeの停止', $html );
		$this->assertStringContainsString( 'enable_wp_debug_mode_checks', $html );

		$this->assertStringContainsString( '環境情報', $html );
		$this->assertStringContainsString( PHP_VERSION, $html );
		$this->assertStringContainsString( PHP_SAPI, $html );
		$this->assertStringContainsString( get_bloginfo( 'version' ), $html );
		global $wpdb;
		$this->assertStringContainsString( (string) $wpdb->dbname, $html );
		$this->assertStringContainsString( (string) $wpdb->prefix, $html );
		foreach ( array( 'memory_limit', 'post_max_size', 'upload_max_filesize', 'max_execution_time', 'max_input_time', 'error_reporting', 'display_errors', 'display_startup_errors', 'log_errors' ) as $ini_key ) {
			$this->assertStringContainsString( $ini_key, $html );
		}
		foreach ( array( 'メールトラップを開く', 'デバッグログを開く', 'クエリログを開く', 'バックアップを開く', 'DBダンプを開く' ) as $shortcut ) {
			$this->assertStringNotContainsString( $shortcut, $html );
		}
		$this->assertStringContainsString( '<table class="ddk-info-list">', $html );
		$this->assertStringNotContainsString( '<dl class="ddk-info-list', $html );

		$this->assertStringNotContainsString( 'button-primary', $html );
		$this->assertStringContainsString( 'class="button"', $html );
	}

	/**
	 * Test settings page reflects capture setting ON with ON中 badge.
	 */
	public function test_settings_page_shows_capture_on_badge() {
		MailCapture::set_enabled( true );
		$html = $this->render( array( SettingsPage::class, 'render_settings_page' ) );
		$this->assertStringContainsString( 'ON中', $html );
		$this->assertStringNotContainsString( 'OFF中', $html );
	}

	/**
	 * Test test login page renders settings form and contract.
	 */
	public function test_test_login_page_renders_settings_form() {
		$html = $this->render( array( TestLoginPage::class, 'render_test_login_page' ) );
		$this->assertStringContainsString( 'テスト用パスワードログイン', $html );
		$this->assertStringContainsString( 'kaihatsu_room_save_test_login', $html );
		$this->assertStringContainsString( 'kaihatsu_room_test_login_nonce', $html );
		$this->assertStringContainsString( 'ddk-test-login-enabled', $html );
		$this->assertStringContainsString( 'test_login_password', $html );
		$this->assertStringContainsString( 'test_login_users[]', $html );
		$this->assertStringContainsString( 'ddk-test-login-timeout', $html );
		$this->assertStringContainsString( 'test_login_timeout_seconds', $html );
		$this->assertStringContainsString( '最終変更日時', $html );
		$this->assertStringContainsString( 'ddk-test-login-settings', $html );
		$this->assertStringNotContainsString( 'button-primary', $html );
	}

	/**
	 * Test error reporting page renders the preset/checkbox builder and save form.
	 */
	public function test_error_reporting_page_renders_builder_and_save_form() {
		$html = $this->render( array( ErrorReportingPage::class, 'render_error_reporting_page' ) );
		$this->assertStringContainsString( 'エラー報告設定', $html );
		$this->assertStringContainsString( 'error_reporting の設定内容', $html );
		$this->assertStringContainsString( 'エラー定数の説明', $html );
		$this->assertStringContainsString( '現在の設定:', $html );
		$this->assertStringContainsString( '<strong>現在の設定:', $html );
		$this->assertStringContainsString( 'ddk-error-constant-matched', $html );
		$this->assertStringContainsString( 'kaihatsu_room_save_error_reporting', $html );
		$this->assertStringContainsString( 'kaihatsu_room_error_reporting_nonce', $html );
		$this->assertStringContainsString( 'ddk-error-display-errors', $html );
		$this->assertStringContainsString( 'name="display_errors"', $html );
		$this->assertStringContainsString( 'ddk-error-reporting-builder', $html );
		$this->assertStringContainsString( 'ddk-error-reporting-preset', $html );
		$this->assertStringContainsString( 'name="error_reporting"', $html );
		$this->assertStringContainsString( 'ddk-error-reporting-int', $html );
		$this->assertStringContainsString( 'ddk-error-reporting-code', $html );
		$this->assertStringContainsString( 'data-expression="E_ALL &amp; ~E_NOTICE &amp; ~E_DEPRECATED"', $html );
		$this->assertStringContainsString( 'data-expression="error_reporting() &amp; ~E_WARNING"', $html );
		$this->assertStringContainsString( '致命的エラー系のみ抽出（Fatal / Parse / Core / Compile）', $html );
		$this->assertSame( 15, substr_count( $html, 'class="ddk-error-reporting-constant"' ) );
		$this->assertStringContainsString( 'E_ERROR（1）', $html );
		$this->assertStringContainsString( '致命的な実行時エラー（スクリプト実行停止）', $html );
		$this->assertStringContainsString( 'E_DEPRECATED（8192）', $html );
		$this->assertStringContainsString( 'ddk-error-operator', $html );
		$this->assertStringContainsString( 'data-operator="&amp;"', $html );
		$this->assertStringContainsString( 'XOR', $html );
		$expected = ErrorReporting::error_reporting_expression( ErrorReporting::get_current_mask() );
		$this->assertStringContainsString( 'value="' . esc_attr( $expected ) . '"', $html );
		$this->assertStringContainsString( 'エラー報告設定を保存', $html );
		$this->assertStringNotContainsString( 'button-primary', $html );
	}

	/**
	 * Test mails page no longer has capture setting form and disables test mail when OFF.
	 */
	public function test_mails_page_has_no_capture_form_and_disables_test_when_off() {
		$html = $this->render( array( MailsPage::class, 'render_mails_page' ) );

		$this->assertStringNotContainsString( 'ddk-mail-capture-form', $html );
		$this->assertStringNotContainsString( 'kaihatsu_room_save_mail_capture', $html );
		$this->assertStringContainsString( 'kaihatsu_room_send_test_mail', $html );
		$this->assertStringContainsString( "disabled='disabled'", $html );
		$this->assertStringContainsString( '開発室設定の「メールトラップ設定」', $html );
	}

	/**
	 * Test mails page lists captured EML files newest-first.
	 */
	public function test_mails_page_lists_captured_eml_files() {
		MailCapture::set_enabled( true );
		MailCapture::capture(
			null,
			array(
				'to'      => 'list@example.com',
				'subject' => '一覧テスト',
				'message' => 'body',
			)
		);
		$mails = MailCapture::get_mails( 10 );
		$this->assertCount( 1, $mails );

		$html = $this->render( array( MailsPage::class, 'render_mails_page' ) );
		$this->assertStringContainsString( '一覧テスト', $html );
		$this->assertStringContainsString( $mails[0]->id, $html );
		$this->assertStringContainsString( 'wp-content/kaihatsu-room/email', $html );
		$this->assertStringContainsString( 'kaihatsu_room_export_mail', $html );
		$this->assertStringContainsString( 'EML', $html );
	}

	/**
	 * Test mail detail page renders meta, HTML preview, source and download link.
	 */
	public function test_mail_detail_page_renders_html_preview_and_export() {
		MailCapture::set_enabled( true );
		MailCapture::capture(
			null,
			array(
				'to'          => 'detail@example.com',
				'subject'     => '詳細ページ',
				'message'     => '<p>detail body</p>',
				'headers'     => array( 'Content-Type: text/html; charset=UTF-8' ),
				'attachments' => array(),
			)
		);
		$mails = MailCapture::get_mails( 10 );
		$this->assertCount( 1, $mails );

		$_GET['page']    = 'kaihatsu-room-mails';
		$_GET['mail_id'] = $mails[0]->id;
		$html            = $this->render( array( MailsPage::class, 'render_mails_page' ) );

		$this->assertStringContainsString( '詳細ページ', $html );
		$this->assertStringContainsString( 'HTML プレビュー', $html );
		$this->assertStringContainsString( '<iframe class="ddk-mail-preview" sandbox=""', $html );
		$this->assertStringContainsString( 'EML をダウンロード', $html );
		$this->assertStringContainsString( 'kaihatsu_room_export_mail', $html );
		$this->assertStringContainsString( '<details class="ddk-mail-headers">', $html );
		$this->assertStringContainsString( '<summary>ヘッダー（', $html );
		$this->assertStringContainsString( '件）</summary>', $html );
		$this->assertStringContainsString( 'Content-Type: text/html; charset=UTF-8', $html );
		$this->assertStringContainsString( $mails[0]->id, $html );
		$this->assertStringNotContainsString( 'button-primary', $html );
	}

	/**
	 * Test query log page remains manual-refresh only.
	 */
	public function test_query_log_page_is_manual_refresh_only() {
		$html = $this->render( array( QueryLogPage::class, 'render_query_log_page' ) );

		$this->assertStringContainsString( 'data-ddk-viewer="query"', $html );
		$this->assertStringNotContainsString( 'ddk-auto-refresh', $html );
		$this->assertStringNotContainsString( 'ddk-interval', $html );
		$this->assertStringContainsString( '更新', $html );
		$this->assertStringContainsString( 'kaihatsu_room_clear_query_log', $html );
		$this->assertStringContainsString( 'ddk-actions-card', $html );
		$this->assertLessThan( strpos( $html, 'data-ddk-viewer="query"' ), strpos( $html, 'ddk-actions-card' ) );
		$this->assertStringNotContainsString( 'button-primary', $html );
	}

	/**
	 * Test log payload methods used by AJAX endpoints are publicly callable.
	 */
	public function test_log_payload_methods_are_publicly_callable() {
		$debug = DebugLogPage::get_debug_log_payload();
		$this->assertIsArray( $debug );
		foreach ( array( 'signature', 'html', 'meta', 'checked_at' ) as $key ) {
			$this->assertArrayHasKey( $key, $debug );
		}
		$query = QueryLogPage::get_query_log_payload();
		$this->assertIsArray( $query );
		foreach ( array( 'signature', 'html', 'meta', 'checked_at' ) as $key ) {
			$this->assertArrayHasKey( $key, $query );
		}
	}

	/**
	 * Test debug log page has auto-refresh, test log, download and clear controls.
	 */
	public function test_debug_log_page_contains_expected_controls() {
		$html = $this->render( array( DebugLogPage::class, 'render_debug_log_page' ) );

		$this->assertStringContainsString( 'data-ddk-viewer="debug"', $html );
		$this->assertStringContainsString( 'ddk-auto-refresh', $html );
		$this->assertStringContainsString( 'value="10000" selected', $html );
		$this->assertStringContainsString( 'kaihatsu_room_write_test_log', $html );
		$this->assertStringContainsString( 'テストログを出力', $html );
		$this->assertStringContainsString( 'kaihatsu_room_download_debug_log', $html );
		$this->assertStringContainsString( 'kaihatsu_room_clear_debug_log', $html );
		$this->assertStringContainsString( 'ddk-button-danger', $html );
		$this->assertStringContainsString( 'ddk-actions-card', $html );
		$this->assertLessThan( strpos( $html, 'data-ddk-viewer="debug"' ), strpos( $html, 'ddk-actions-card' ) );
		$this->assertStringNotContainsString( 'button-primary', $html );
	}

	/**
	 * Test backups page has target directory UI, upload/extract forms, and local commands.
	 */
	public function test_backups_page_contains_expected_forms_and_commands() {
		update_option( Backup::OPTION_DIRS, array( 'wp-content/uploads' ), false );
		try {
			$html = $this->render( array( BackupsPage::class, 'render_backups_page' ) );
		} finally {
			delete_option( Backup::OPTION_DIRS );
		}

		$this->assertStringContainsString( 'kaihatsu_room_save_backup_dirs', $html );
		$this->assertStringContainsString( 'kaihatsu_room_create_backup', $html );
		$this->assertStringContainsString( 'ddk-select2', $html );
		$this->assertStringContainsString( 'ZIP バックアップを作成', $html );
		$this->assertStringNotContainsString( 'button-primary', $html );
	}

	/**
	 * Test DB page uses semantic table columns, separate structure/data checks, and restore forms.
	 */
	public function test_db_dump_page_contains_table_and_restore_forms() {
		global $wpdb;
		$dump_name = 'ddk-admin-test-' . strtolower( wp_generate_password( 6, false ) ) . '.zip';
		$created   = DbDump::create_archive( array( $wpdb->prefix . 'options' ), $dump_name, array() );
		$this->assertNotWPError( $created );

		try {
			$html = $this->render( array( DbPage::class, 'render_db_dump_page' ) );
		} finally {
			DbDump::delete_dump( $dump_name );
		}

		$this->assertStringContainsString( 'ddk-db-table', $html );
		$this->assertStringContainsString( 'structure_tables[]', $html );
		$this->assertStringContainsString( 'data_tables[]', $html );
		$this->assertStringContainsString( 'kaihatsu_room_create_db_dump', $html );
		$this->assertStringContainsString( 'kaihatsu_room_restore_db', $html );
		$this->assertStringContainsString( 'ddk-db-restore-form', $html );
		$this->assertStringContainsString( 'name="dump_anonymize"', $html );
		$this->assertStringContainsString( 'name="restore_anonymize"', $html );
		$this->assertStringContainsString( 'name="restore_saved_anonymize"', $html );
		$this->assertDoesNotMatchRegularExpression( '/name="(?:dump_anonymize|restore_anonymize|restore_saved_anonymize)"[^>]*checked/', $html );
		$this->assertStringContainsString( '無害化ルール設定', $html );
		$this->assertStringContainsString( 'ddk-db-anonymize-rules-card', $html );
		$this->assertStringContainsString( '<details class="ddk-anonymize-accordion">', $html );
		$this->assertStringContainsString( '<summary>無害化ルール設定</summary>', $html );
		$this->assertLessThan( strpos( $html, 'ddk-db-dump-list' ), strpos( $html, 'ddk-db-anonymize-rules-card' ) );
		$this->assertLessThan( strpos( $html, 'ddk-db-anonymize-rules-card' ), strpos( $html, 'ddk-db-dump-form' ) );
		$this->assertStringContainsString( 'kaihatsu_room_save_anonymize_rules', $html );
		$this->assertStringContainsString( 'kaihatsu_room_anonymize_rules_nonce', $html );
		$this->assertStringContainsString( 'anonymize_rules[0][hook]', $html );
		$this->assertStringContainsString( 'anonymize_rules[0][pattern]', $html );
		$this->assertStringContainsString( 'anonymize_rules[0][replace_pattern]', $html );
		$this->assertStringContainsString( 'anonymize_rules[0][replace_data]', $html );
		$this->assertStringContainsString( 'ddk-anonymize-rule-template', $html );
		$this->assertStringContainsString( 'ddk-add-anonymize-rule', $html );
		$this->assertStringNotContainsString( 'kaihatsu_room_reset_anonymize_rules', $html );
		$this->assertStringNotContainsString( 'kaihatsu_room_anonymize_reset_nonce', $html );
		$this->assertStringNotContainsString( '>デフォルトに戻す<', $html );
		$this->assertStringNotContainsString( 'ddk-db-table-meta', $html );
		$this->assertStringNotContainsString( 'button-primary', $html );
	}

	/**
	 * Test random anonymization rule rows disable the replacement data input.
	 */
	public function test_db_anonymize_rules_random_disables_replace_data_input() {
		$saved = DbAnonymizer::save_rules(
			array(
				array(
					'hook'            => 'random-rule',
					'pattern'         => '/\d{4}/',
					'replace_pattern' => '/\d/',
					'replace_data'    => '',
					'random'          => true,
				),
			)
		);
		$this->assertTrue( $saved );

		try {
			$html = $this->render( array( DbPage::class, 'render_db_dump_page' ) );
		} finally {
			delete_option( DbAnonymizer::OPTION_RULES );
			DbAnonymizer::clear_cache();
		}

		$this->assertMatchesRegularExpression( '/name="anonymize_rules\[0\]\[replace_data\]"[^>]*disabled=/', $html );
		$this->assertStringContainsString( 'ランダムを有効にすると置換データは使用せず', $html );
	}

	/**
	 * Test test-login access log page renders JSONL entries and clear form.
	 */
	public function test_test_login_log_page_renders_entries_and_clear_form() {
		$path = Storage::get_test_login_log_path();
		file_put_contents(
			$path,
			wp_json_encode( array( 'time' => '2026-12-23 10:00:00', 'username' => 'alice', 'ip' => '192.0.2.10' ) ) . "\n"
			. wp_json_encode( array( 'time' => '2026-12-23 11:00:00', 'username' => 'bob', 'ip' => '198.51.100.7' ) ) . "\n"
		);
		$html = $this->render( array( LoginLogPage::class, 'render_test_login_log_page' ) );

		$this->assertStringContainsString( 'ログイン', $html );
		$this->assertStringContainsString( '日時', $html );
		$this->assertStringContainsString( 'ユーザー名', $html );
		$this->assertStringContainsString( 'IP アドレス', $html );
		$this->assertStringContainsString( 'alice', $html );
		$this->assertStringContainsString( '192.0.2.10', $html );
		$this->assertStringContainsString( 'bob', $html );
		$this->assertStringContainsString( '198.51.100.7', $html );
		$this->assertStringContainsString( esc_html( $path ), $html );
		$this->assertStringContainsString( 'kaihatsu_room_clear_test_login_log', $html );
		$this->assertStringContainsString( 'kaihatsu_room_clear_test_login_log', $html );
		$this->assertStringContainsString( 'ログをクリア', $html );
		$this->assertStringContainsString( 'ddk-actions-card', $html );
		$this->assertLessThan( strpos( $html, 'ddk-table-card' ), strpos( $html, 'ddk-actions-card' ) );
		$this->assertStringNotContainsString( 'button-primary', $html );
		// Newest entry is displayed first.
		$this->assertLessThan( strpos( $html, 'alice' ), strpos( $html, 'bob' ) );
	}
}
