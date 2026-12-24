<?php
/**
 * ErrorReportingPageTest.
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

class ErrorReportingPageTest extends AdminPageTestCase {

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
}
