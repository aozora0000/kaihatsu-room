<?php
/**
 * Shared base test case for admin page rendering tests.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Tests\Functional\Admin\Pages;

use KaihatsuRoom\Database\DbAnonymizer;
use KaihatsuRoom\Mail\MailCapture;
use KaihatsuRoom\Support\Storage;
use WP_UnitTestCase;

abstract class AdminPageTestCase extends WP_UnitTestCase {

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
	protected function render( $callback ) {
		ob_start();
		call_user_func( $callback );
		return (string) ob_get_clean();
	}
}