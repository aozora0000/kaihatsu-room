<?php
/**
 * TestLoginPageTest.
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

class TestLoginPageTest extends AdminPageTestCase {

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
}
