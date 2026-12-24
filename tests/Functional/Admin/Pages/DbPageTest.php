<?php
/**
 * DbPageTest.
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

class DbPageTest extends AdminPageTestCase {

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
}
