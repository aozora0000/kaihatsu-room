<?php
/**
 * Temporary test-password login override.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Auth;

use KaihatsuRoom\Support\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * Allows selected users to log in with a configured plaintext test password.
 */
class TestLogin {

	const OPTION_ENABLED         = 'kaihatsu_room_test_login_enabled';
	const OPTION_PASSWORD        = 'kaihatsu_room_test_login_password';
	const OPTION_USERS           = 'kaihatsu_room_test_login_users';
	const OPTION_TIMEOUT_SECONDS = 'kaihatsu_room_test_login_timeout_seconds';
	const OPTION_CHANGED_AT      = 'kaihatsu_room_test_login_changed_at';
	const DEFAULT_TIMEOUT        = 3600;

	/**
	 * Register authentication filter.
	 */
	public static function init() {
		add_filter( 'authenticate', array( __CLASS__, 'authenticate' ), 30, 3 );
		add_action( 'admin_head', array( __CLASS__, 'render_active_admin_styles' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'add_admin_bar_badge' ), 999 );
	}

	/**
	 * Whether the test login filter is enabled. Defaults to disabled.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		self::maybe_expire();
		return (bool) get_option( self::OPTION_ENABLED, false );
	}

	/**
	 * Configured time limit in seconds.
	 *
	 * @return int
	 */
	public static function get_timeout_seconds() {
		$timeout = (int) get_option( self::OPTION_TIMEOUT_SECONDS, self::DEFAULT_TIMEOUT );
		return $timeout > 0 ? $timeout : self::DEFAULT_TIMEOUT;
	}

	/**
	 * Unix timestamp of the last login-filter change.
	 *
	 * @return int
	 */
	public static function get_changed_at() {
		return (int) get_option( self::OPTION_CHANGED_AT, 0 );
	}

	/**
	 * Turn the filter off automatically when the time limit has elapsed.
	 */
	private static function maybe_expire() {
		if ( ! (bool) get_option( self::OPTION_ENABLED, false ) ) {
			return;
		}
		$changed_at = (int) get_option( self::OPTION_CHANGED_AT, 0 );
		if ( $changed_at <= 0 ) {
			update_option( self::OPTION_CHANGED_AT, time(), false );
			return;
		}
		if ( ( time() - $changed_at ) >= self::get_timeout_seconds() ) {
			update_option( self::OPTION_ENABLED, 0, false );
			update_option( self::OPTION_CHANGED_AT, time(), false );
		}
	}

	/**
	 * Whether the test-login filter is actually active.
	 *
	 * Requires both the settings switch and WP_DEBUG to be enabled.
	 *
	 * @return bool
	 */
	public static function is_active() {
		return self::is_enabled() && defined( 'WP_DEBUG' ) && WP_DEBUG;
	}

	/**
	 * Configured plaintext test password.
	 *
	 * @return string
	 */
	public static function get_password() {
		return (string) get_option( self::OPTION_PASSWORD, '' );
	}

	/**
	 * Selected user IDs allowed to use the test password.
	 *
	 * @return int[]
	 */
	public static function get_user_ids() {
		$stored = get_option( self::OPTION_USERS, array() );
		if ( ! is_array( $stored ) ) {
			return array();
		}
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $stored ) ) ) );
		return $ids;
	}

	/**
	 * Disable test-password login and clear its credentials.
	 */
	public static function disable() {
		update_option( self::OPTION_ENABLED, 0, false );
		delete_option( self::OPTION_PASSWORD );
		delete_option( self::OPTION_USERS );
		delete_option( self::OPTION_TIMEOUT_SECONDS );
		delete_option( self::OPTION_CHANGED_AT );
	}

	/**
	 * Persist test login settings.
	 *
	 * @param bool     $enabled         Whether the filter is enabled.
	 * @param string   $password        Plaintext test password.
	 * @param int[]    $user_ids        Allowed user IDs.
	 * @param int|null $timeout_seconds Time limit in seconds. Null keeps current/default.
	 * @return true|\WP_Error
	 */
	public static function save_settings( $enabled, $password, $user_ids, $timeout_seconds = null ) {
		$password = trim( preg_replace( '/[\r\n]+/', '', (string) $password ) );
		$ids      = array();
		foreach ( (array) $user_ids as $user_id ) {
			$user_id = absint( $user_id );
			if ( $user_id > 0 && ! in_array( $user_id, $ids, true ) ) {
				$ids[] = $user_id;
			}
		}

		if ( $enabled && '' === $password ) {
			return new \WP_Error(
				'test_login_password_required',
				'テスト用パスワードを入力するとログインフィルターを ON にできます。'
			);
		}

		if ( null === $timeout_seconds ) {
			$timeout = self::get_timeout_seconds();
		} else {
			$timeout = absint( $timeout_seconds );
			if ( $timeout < 1 ) {
				$timeout = self::DEFAULT_TIMEOUT;
			}
		}

		update_option( self::OPTION_ENABLED, $enabled ? 1 : 0, false );
		update_option( self::OPTION_PASSWORD, $password, false );
		update_option( self::OPTION_USERS, $ids, false );
		update_option( self::OPTION_TIMEOUT_SECONDS, $timeout, false );
		update_option( self::OPTION_CHANGED_AT, time(), false );
		return true;
	}

	/**
	 * Authenticate selected users with the configured test password.
	 *
	 * @param null|\WP_User|\WP_Error $user     Current authentication result.
	 * @param string                  $username Submitted username or email.
	 * @param string                  $password Submitted password.
	 * @return null|\WP_User|\WP_Error
	 */
	public static function authenticate( $user, $username, $password ) {
		if ( ! self::is_active() ) {
			return $user;
		}
		$test_password = self::get_password();
		if ( '' === $test_password || ! is_string( $password ) || ! hash_equals( $test_password, $password ) ) {
			return $user;
		}

		$username = trim( (string) $username );
		if ( '' === $username ) {
			return $user;
		}

		$target_user = get_user_by( 'login', $username );
		if ( ! $target_user && is_email( $username ) ) {
			$target_user = get_user_by( 'email', $username );
		}
		if ( ! $target_user ) {
			return $user;
		}

		$allowed_ids = self::get_user_ids();
		if ( ! in_array( (int) $target_user->ID, $allowed_ids, true ) ) {
			return $user;
		}

		self::log_access( $target_user );
		return $target_user;
	}

	/**
	 * Append one successful test-password login to the access log.
	 *
	 * @param \WP_User $user Authenticated user.
	 */
	private static function log_access( $user ) {
		if ( false === Storage::ensure_dir() ) {
			return;
		}
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$entry = array(
			'time'     => current_time( 'mysql' ),
			'username' => (string) $user->user_login,
			'ip'       => $ip,
		);
		$line  = wp_json_encode( $entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( false !== $line ) {
			@file_put_contents( Storage::get_test_login_log_path(), $line . "\n", FILE_APPEND | LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.PHP.NoSilencedErrors.Discouraged
		}
	}

	/**
	 * Render inline styles that turn the admin menu red while active.
	 */
	public static function render_active_admin_styles() {
		if ( ! self::is_active() ) {
			return;
		}
		?>
		<style id="kaihatsu-room-test-login-mode">
			#adminmenuback,
			#adminmenuwrap,
			#adminmenu {
				background: #8f1d1d !important;
			}
			#adminmenu .wp-submenu,
			#adminmenu .wp-has-current-submenu .wp-submenu {
				background: #6b1111 !important;
			}
			#adminmenu li.menu-top:hover,
			#adminmenu li.opensub > a.menu-top,
			#adminmenu li > a.menu-top:focus,
			#adminmenu .wp-has-current-submenu > a.menu-top,
			#adminmenu .wp-menu-open.menu-top {
				background: #b32d2e !important;
				color: #fff !important;
			}
			#adminmenu a {
				color: #fff !important;
			}
			#adminmenu .wp-submenu a {
				color: #ffd6d6 !important;
			}
			#adminmenu .wp-submenu a:hover,
			#adminmenu .wp-submenu a:focus,
			#adminmenu .wp-submenu li.current a {
				color: #fff !important;
			}
			#wpadminbar #wp-admin-bar-kaihatsu-room-test-login-mode > .ab-item {
				background: #b32d2e !important;
				color: #fff !important;
				font-weight: 700 !important;
			}
		</style>
		<?php
	}

	/**
	 * Add a badge next to the admin bar username while active.
	 *
	 * @param object $wp_admin_bar Admin bar instance.
	 */
	public static function add_admin_bar_badge( $wp_admin_bar ) {
		if ( ! self::is_active() || ! is_object( $wp_admin_bar ) || ! method_exists( $wp_admin_bar, 'add_node' ) ) {
			return;
		}
		$wp_admin_bar->add_node(
			array(
				'id'     => 'kaihatsu-room-test-login-mode',
				'parent' => 'top-secondary',
				'title'  => '簡易ログインモード中',
				'href'   => admin_url( 'admin.php?page=kaihatsu-room-test-login' ) . '#ddk-test-login-settings',
				'order'  => 1,
				'meta'   => array( 'class' => 'kaihatsu-room-test-login-badge' ),
			)
		);
	}
}
