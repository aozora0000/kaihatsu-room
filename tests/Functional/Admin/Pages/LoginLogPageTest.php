<?php
/**
 * LoginLogPageTest.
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

class LoginLogPageTest extends AdminPageTestCase {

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
