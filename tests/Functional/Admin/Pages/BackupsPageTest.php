<?php
/**
 * BackupsPageTest.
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

class BackupsPageTest extends AdminPageTestCase {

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
}
