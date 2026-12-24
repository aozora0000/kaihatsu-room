<?php
/**
 * MailsPageTest.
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

class MailsPageTest extends AdminPageTestCase {

	public function test_mails_page_has_no_capture_form_and_disables_test_when_off() {
		$html = $this->render( array( MailsPage::class, 'render_mails_page' ) );

		$this->assertStringNotContainsString( 'ddk-mail-capture-form', $html );
		$this->assertStringNotContainsString( 'kaihatsu_room_save_mail_capture', $html );
		$this->assertStringContainsString( 'kaihatsu_room_send_test_mail', $html );
		$this->assertStringContainsString( "disabled='disabled'", $html );
		$this->assertStringContainsString( '開発室設定の「メールトラップ設定」', $html );
	}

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
}
