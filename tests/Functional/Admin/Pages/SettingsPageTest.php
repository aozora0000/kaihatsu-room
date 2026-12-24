<?php
/**
 * SettingsPageTest.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Tests\Functional\Admin\Pages;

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

require_once __DIR__ . '/AdminPageTestCase.php';

class SettingsPageTest extends AdminPageTestCase {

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

	public function test_settings_page_shows_capture_on_badge() {
		MailCapture::set_enabled( true );
		$html = $this->render( array( SettingsPage::class, 'render_settings_page' ) );
		$this->assertStringContainsString( 'ON中', $html );
		$this->assertStringNotContainsString( 'OFF中', $html );
	}
}
