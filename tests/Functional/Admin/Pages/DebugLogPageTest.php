<?php
/**
 * DebugLogPageTest.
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

class DebugLogPageTest extends AdminPageTestCase {

	public function test_debug_log_page_contains_expected_controls() {
		$html = $this->render( array( DebugLogPage::class, 'render_debug_log_page' ) );

		$this->assertStringContainsString( 'data-ddk-viewer="debug"', $html );
		$this->assertStringContainsString( 'ddk-auto-refresh', $html );
		$this->assertStringNotContainsString( 'class="ddk-auto-refresh" checked', $html );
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
}
