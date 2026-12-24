<?php
/**
 * Tests for temporary test-password login override.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Tests\Functional\Auth;

use KaihatsuRoom\Support\Storage;
use KaihatsuRoom\Auth\TestLogin;
use WP_Error;
use WP_UnitTestCase;
use WP_User;

class TestLoginTest extends WP_UnitTestCase {

	/**
	 * Reset test login options.
	 */
	public function set_up() {
		parent::set_up();
		$this->delete_settings();
	}

	/**
	 * Reset test login options.
	 */
	public function tear_down() {
		$this->delete_settings();
		$log = Storage::get_test_login_log_path();
		if ( is_file( $log ) ) {
			unlink( $log );
		}
		parent::tear_down();
	}

	/**
	 * Delete plugin settings options.
	 */
	private function delete_settings() {
		delete_option( TestLogin::OPTION_ENABLED );
		delete_option( TestLogin::OPTION_PASSWORD );
		delete_option( TestLogin::OPTION_USERS );
		delete_option( TestLogin::OPTION_TIMEOUT_SECONDS );
		delete_option( TestLogin::OPTION_CHANGED_AT );
	}

	/**
	 * Test the authenticate filter is registered with priority 30 and 3 args.
	 */
	public function test_filter_is_registered_with_priority_30() {
		global $wp_filter;
		$this->assertArrayHasKey( 'authenticate', $wp_filter );
		$found = false;
		foreach ( $wp_filter['authenticate']->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $callback ) {
				if ( array( TestLogin::class, 'authenticate' ) === $callback['function'] ) {
					$this->assertSame( 30, $priority );
					$this->assertSame( 3, $callback['accepted_args'] );
					$found = true;
				}
			}
		}
		$this->assertTrue( $found );
	}

	/**
	 * Test defaults are disabled and settings sanitize values.
	 */
	public function test_defaults_disabled_and_settings_are_sanitized() {
		$this->assertFalse( TestLogin::is_enabled() );
		$this->assertSame( '', TestLogin::get_password() );
		$this->assertSame( array(), TestLogin::get_user_ids() );

		TestLogin::save_settings( true, " temp_pass_123\n", array( '5', '5', 'abc', '0', 7 ) );
		$this->assertTrue( TestLogin::is_enabled() );
		$this->assertSame( 'temp_pass_123', TestLogin::get_password() );
		$this->assertSame( array( 5, 7 ), TestLogin::get_user_ids() );
	}

	/**
	 * Test selected user can authenticate with the test password, including by email.
	 */
	public function test_authenticate_returns_selected_user_with_test_password() {
		$allowed_id = self::factory()->user->create(
			array(
				'role'     => 'subscriber',
				'user_pass' => 'normal-password',
			)
		);
		$other_id   = self::factory()->user->create(
			array(
				'role'     => 'subscriber',
				'user_pass' => 'normal-password',
			)
		);
		$allowed    = get_userdata( $allowed_id );
		$other      = get_userdata( $other_id );

		TestLogin::save_settings( true, 'temp_pass_123', array( $allowed_id ) );

		$by_login = apply_filters( 'authenticate', null, $allowed->user_login, 'temp_pass_123' );
		$this->assertInstanceOf( WP_User::class, $by_login );
		$this->assertSame( $allowed_id, $by_login->ID );

		$by_email = apply_filters( 'authenticate', null, $allowed->user_email, 'temp_pass_123' );
		$this->assertInstanceOf( WP_User::class, $by_email );
		$this->assertSame( $allowed_id, $by_email->ID );

		$original_error = new WP_Error( 'wrong_password', 'Wrong password.' );
		$this->assertSame( $original_error, TestLogin::authenticate( $original_error, $allowed->user_login, 'wrong-password' ) );
		$this->assertInstanceOf( WP_Error::class, apply_filters( 'authenticate', $original_error, $allowed->user_login, 'wrong-password' ) );
		$this->assertNull( TestLogin::authenticate( null, $other->user_login, 'temp_pass_123' ) );
		$this->assertNotInstanceOf( WP_User::class, apply_filters( 'authenticate', null, $other->user_login, 'temp_pass_123' ) );

		TestLogin::save_settings( false, 'temp_pass_123', array( $allowed_id ) );
		$this->assertNull( TestLogin::authenticate( null, $allowed->user_login, 'temp_pass_123' ) );
		$this->assertNotInstanceOf( WP_User::class, apply_filters( 'authenticate', null, $allowed->user_login, 'temp_pass_123' ) );
	}

	/**
	 * Test is_active requires both the setting and WP_DEBUG.
	 */
	public function test_is_active_requires_setting_and_wp_debug() {
		$this->assertFalse( TestLogin::is_active() );
		TestLogin::save_settings( true, 'temp_pass_123', array( 1 ) );
		$this->assertTrue( TestLogin::is_active() );
		TestLogin::save_settings( false, 'temp_pass_123', array( 1 ) );
		$this->assertFalse( TestLogin::is_active() );
	}

	/**
	 * Test active admin styles are only rendered while active.
	 */
	public function test_render_active_admin_styles_only_when_active() {
		TestLogin::save_settings( true, 'temp_pass_123', array( 1 ) );
		ob_start();
		TestLogin::render_active_admin_styles();
		$active_css = (string) ob_get_clean();
		$this->assertStringContainsString( 'kaihatsu-room-test-login-mode', $active_css );
		$this->assertStringContainsString( '#adminmenu', $active_css );
		$this->assertStringContainsString( '#8f1d1d', $active_css );

		TestLogin::save_settings( false, 'temp_pass_123', array( 1 ) );
		ob_start();
		TestLogin::render_active_admin_styles();
		$inactive_css = (string) ob_get_clean();
		$this->assertSame( '', $inactive_css );
	}

	/**
	 * Test admin bar badge is added next to the username only while active.
	 */
	public function test_admin_bar_badge_added_only_when_active() {
		if ( ! class_exists( 'WP_Admin_Bar' ) ) {
			require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
		}
		$bar = new \WP_Admin_Bar();

		TestLogin::save_settings( true, 'temp_pass_123', array( 1 ) );
		TestLogin::add_admin_bar_badge( $bar );
		$node = $bar->get_node( 'kaihatsu-room-test-login-mode' );
		$this->assertIsObject( $node );
		$this->assertSame( '簡易ログインモード中', $node->title );
		$this->assertSame( 'top-secondary', $node->parent );
		$this->assertStringContainsString( 'page=kaihatsu-room-test-login', $node->href );
		$this->assertStringContainsString( '#ddk-test-login-settings', $node->href );
		$this->assertStringContainsString( 'kaihatsu-room-test-login-badge', $node->meta['class'] );

		$inactive = new \WP_Admin_Bar();
		TestLogin::save_settings( false, 'temp_pass_123', array( 1 ) );
		TestLogin::add_admin_bar_badge( $inactive );
		$this->assertNull( $inactive->get_node( 'kaihatsu-room-test-login-mode' ) );
	}

	/**
	 * Test empty password never matches even when enabled.
	 */
	public function test_empty_password_does_not_authenticate() {
		$allowed_id = self::factory()->user->create(
			array(
				'role'     => 'subscriber',
				'user_pass' => 'normal-password',
			)
		);
		$allowed    = get_userdata( $allowed_id );
		$result     = TestLogin::save_settings( true, '', array( $allowed_id ) );

		$this->assertWPError( $result );
		$this->assertSame( 'test_login_password_required', $result->get_error_code() );
		$this->assertFalse( TestLogin::is_enabled() );
		$this->assertSame( '', TestLogin::get_password() );
		$this->assertNull( TestLogin::authenticate( null, $allowed->user_login, '' ) );
		$this->assertNotInstanceOf( WP_User::class, apply_filters( 'authenticate', null, $allowed->user_login, '' ) );
	}

	/**
	 * Test saving disabled with an empty password is allowed.
	 */
	public function test_disabled_with_empty_password_is_allowed() {
		$allowed_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$result     = TestLogin::save_settings( false, '', array( $allowed_id ) );

		$this->assertTrue( $result );
		$this->assertFalse( TestLogin::is_enabled() );
		$this->assertSame( '', TestLogin::get_password() );
		$this->assertSame( array( $allowed_id ), TestLogin::get_user_ids() );
	}

	/**
	 * Test disable() turns the filter off and removes password/users.
	 */
	public function test_disable_turns_off_and_clears_settings() {
		$allowed_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->assertTrue( TestLogin::save_settings( true, 'temp_pass_123', array( $allowed_id ), 120 ) );
		$this->assertTrue( TestLogin::is_enabled() );
		$this->assertSame( 120, TestLogin::get_timeout_seconds() );
		$this->assertGreaterThan( 0, TestLogin::get_changed_at() );

		TestLogin::disable();

		$this->assertFalse( TestLogin::is_enabled() );
		$this->assertSame( '', TestLogin::get_password() );
		$this->assertSame( array(), TestLogin::get_user_ids() );
		$this->assertSame( TestLogin::DEFAULT_TIMEOUT, TestLogin::get_timeout_seconds() );
		$this->assertSame( 0, TestLogin::get_changed_at() );
	}

	/**
	 * Test timeout seconds and last-changed timestamp are stored and sanitized.
	 */
	public function test_timeout_seconds_and_changed_at_are_saved() {
		$this->assertSame( TestLogin::DEFAULT_TIMEOUT, TestLogin::get_timeout_seconds() );
		$this->assertSame( 0, TestLogin::get_changed_at() );

		$before = time();
		$this->assertTrue( TestLogin::save_settings( true, 'temp_pass_123', array( 1 ), ' 90 ' ) );
		$this->assertSame( 90, TestLogin::get_timeout_seconds() );
		$this->assertGreaterThanOrEqual( $before, TestLogin::get_changed_at() );

		$this->assertTrue( TestLogin::save_settings( true, 'temp_pass_123', array( 1 ), 0 ) );
		$this->assertSame( TestLogin::DEFAULT_TIMEOUT, TestLogin::get_timeout_seconds() );
	}

	/**
	 * Test the filter turns off automatically after the configured timeout.
	 */
	public function test_expired_filter_turns_off_on_access() {
		$allowed_id = self::factory()->user->create( array( 'role' => 'subscriber', 'user_pass' => 'normal-password' ) );
		$allowed    = get_userdata( $allowed_id );
		$this->assertTrue( TestLogin::save_settings( true, 'temp_pass_123', array( $allowed_id ), 60 ) );

		update_option( TestLogin::OPTION_CHANGED_AT, time() - 61, false );
		$this->assertFalse( TestLogin::is_enabled() );
		$this->assertSame( 0, (int) get_option( TestLogin::OPTION_ENABLED ) );
		$this->assertFalse( TestLogin::is_active() );
		$this->assertNull( TestLogin::authenticate( null, $allowed->user_login, 'temp_pass_123' ) );
		$this->assertNotInstanceOf( WP_User::class, apply_filters( 'authenticate', null, $allowed->user_login, 'temp_pass_123' ) );
		$this->assertGreaterThan( time() - 5, TestLogin::get_changed_at() );
	}

	/**
	 * Test the filter stays enabled before the timeout elapses.
	 */
	public function test_unexpired_filter_stays_enabled() {
		$this->assertTrue( TestLogin::save_settings( true, 'temp_pass_123', array( 1 ), 60 ) );
		update_option( TestLogin::OPTION_CHANGED_AT, time() - 59, false );
		$this->assertTrue( TestLogin::is_enabled() );
		$this->assertTrue( TestLogin::is_active() );
	}

	/**
	 * Test successful test-password login writes time, username, and IP to the access log.
	 */
	public function test_successful_login_writes_access_log() {
		$allowed_id               = self::factory()->user->create( array( 'role' => 'subscriber', 'user_login' => 'log-target' ) );
		$allowed                  = get_userdata( $allowed_id );
		$original_remote          = isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : null;
		$_SERVER['REMOTE_ADDR']   = '203.0.113.9';
		$this->assertTrue( TestLogin::save_settings( true, 'temp_pass_123', array( $allowed_id ) ) );
		$result = TestLogin::authenticate( null, $allowed->user_login, 'temp_pass_123' );
		$this->assertInstanceOf( WP_User::class, $result );

		$log = Storage::get_test_login_log_path();
		$this->assertFileExists( $log );
		$lines = file( $log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
		$this->assertCount( 1, $lines );
		$entry = json_decode( $lines[0], true );
		$this->assertIsArray( $entry );
		$this->assertNotEmpty( $entry['time'] );
		$this->assertSame( 'log-target', $entry['username'] );
		$this->assertSame( '203.0.113.9', $entry['ip'] );

		if ( null === $original_remote ) {
			unset( $_SERVER['REMOTE_ADDR'] );
		} else {
			$_SERVER['REMOTE_ADDR'] = $original_remote;
		}
	}
}
