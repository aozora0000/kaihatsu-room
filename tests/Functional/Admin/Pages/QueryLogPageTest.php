<?php
/**
 * QueryLogPageTest.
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

class QueryLogPageTest extends AdminPageTestCase {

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
}
