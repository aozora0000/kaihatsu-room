<?php
/**
 * Test Login admin screen.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Admin\Pages;

use KaihatsuRoom\Admin\Admin;
use KaihatsuRoom\Auth\TestLogin;

defined( 'ABSPATH' ) || exit;

/**
 * Test Login admin screen.
 *
 * @package KaihatsuRoom
 */
class TestLoginPage extends Admin {

	const SLUG = 'kaihatsu-room-test-login';

	/**
	 * Save test login settings.
	 *
	 * @return mixed
	 */
	public static function handle_save_test_login() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_save_test_login', 'kaihatsu_room_test_login_nonce' );

		$enabled  = ! empty( $_POST['test_login_enabled'] );
		$password = isset( $_POST['test_login_password'] ) ? sanitize_text_field( wp_unslash( $_POST['test_login_password'] ) ) : '';
		$users    = isset( $_POST['test_login_users'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['test_login_users'] ) ) : array();
		$timeout  = isset( $_POST['test_login_timeout_seconds'] ) ? absint( wp_unslash( $_POST['test_login_timeout_seconds'] ) ) : TestLogin::get_timeout_seconds();
		if ( $timeout < 1 ) {
			$timeout = TestLogin::DEFAULT_TIMEOUT;
		}

		$result = TestLogin::save_settings( $enabled, $password, $users, $timeout );
		if ( is_wp_error( $result ) ) {
			self::store_error( $result->get_error_message() );
			self::redirect( self::SLUG, array( 'ddk_error' => 1 ) );
		}
		self::redirect( self::SLUG, array( 'ddk_notice' => 'test_login_saved' ) );
	}

	/**
	 * Render test login settings page.
	 *
	 * @return mixed
	 */
	public static function render_test_login_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$test_login_enabled    = TestLogin::is_enabled();
		$test_login_password   = TestLogin::get_password();
		$test_login_users      = TestLogin::get_user_ids();
		$test_login_timeout    = TestLogin::get_timeout_seconds();
		$test_login_changed_at = TestLogin::get_changed_at();
		$test_login_all_users  = get_users(
			array(
				'orderby' => 'login',
				'order'   => 'ASC',
				'fields'  => array( 'ID', 'user_login', 'display_name' ),
			)
		);

		self::render_notices();
		?>
		<div class="wrap ddk-wrap">
			<h1>テスト用パスワードログイン</h1>
			<div class="ddk-card">
				<h2 id="ddk-test-login-settings">テスト用パスワードログイン</h2>
				<p class="ddk-lead"><code>authenticate</code> フィルター（優先度 30）で、選択したユーザーだけが設定したテスト用パスワードでログインできるようにします。<br>通常のパスワードでのログインも引き続き利用できます。<br>デフォルトは OFF で、<code>WP_DEBUG</code> が有効かつ動作設定が ON のときだけフィルターが動作します。<br>動作中は管理画面の左メニューが赤色になり、右上のユーザー名横に「簡易ログインモード中」と表示されます。</p>
				<?php if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) : ?>
					<div class="notice notice-warning inline"><p><code>WP_DEBUG</code> が無効のため、動作設定を ON にしてもログインフィルターは動作しません。</p></div>
				<?php endif; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="kaihatsu_room_save_test_login">
					<?php wp_nonce_field( 'kaihatsu_room_save_test_login', 'kaihatsu_room_test_login_nonce' ); ?>

					<table class="form-table ddk-settings-table" role="presentation">
						<tbody>
							<tr>
								<th scope="row">
									<label for="ddk-test-login-enabled">ログインフィルター</label>
									<div class="ddk-setting-label">動作設定</div>
								</th>
								<td>
									<label class="ddk-switch">
										<input type="checkbox" id="ddk-test-login-enabled" name="test_login_enabled" value="1" <?php checked( $test_login_enabled ); ?>>
										<span class="ddk-switch__track" aria-hidden="true"></span>
										<span class="ddk-switch__state"><?php echo $test_login_enabled ? 'ON' : 'OFF'; ?></span>
									</label>
									<p class="description">ON にすると、<code>WP_DEBUG</code> が有効な環境で下で指定したユーザーがテスト用パスワードでログインできます。テスト用パスワードが空の場合は ON にできません。デフォルトは OFF です。</p>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="ddk-test-login-password">テスト用パスワード</label>
									<div class="ddk-setting-label">平文で保存</div>
								</th>
								<td>
									<input type="text" class="regular-text" id="ddk-test-login-password" name="test_login_password" value="<?php echo esc_attr( $test_login_password ); ?>" autocomplete="off" placeholder="temp_pass_123">
									<p class="description">平文で <code>wp_options</code> に保存されます。空の場合はテスト用パスワードでログインできず、ログインフィルターも ON にできません。</p>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="ddk-test-login-timeout">時間制限</label>
									<div class="ddk-setting-label">秒数</div>
								</th>
								<td>
									<input type="number" class="small-text" id="ddk-test-login-timeout" name="test_login_timeout_seconds" value="<?php echo esc_attr( (string) $test_login_timeout ); ?>" min="1" step="1">
									<p class="description">ログインフィルターを ON にしてからこの秒数が経過すると、次回アクセス時に自動で OFF になります（デフォルト <?php echo esc_html( (string) TestLogin::DEFAULT_TIMEOUT ); ?> 秒）。</p>
									<p class="description">最終変更日時: <code><?php echo esc_html( $test_login_changed_at > 0 ? wp_date( 'Y-m-d H:i:s', $test_login_changed_at ) : '未設定' ); ?></code></p>
								</td>
							</tr>
							<tr>
								<th scope="row">
									ログイン可能ユーザー
									<div class="ddk-setting-label">テスト用パスワード</div>
								</th>
								<td>
									<fieldset class="ddk-fieldset">
										<legend class="screen-reader-text">テスト用パスワードでログインできるユーザー</legend>
										<div class="ddk-checkbox-list">
											<?php if ( empty( $test_login_all_users ) ) : ?>
												<p class="description">ユーザーが見つかりません。</p>
											<?php else : ?>
												<?php foreach ( $test_login_all_users as $login_user ) : ?>
													<label class="ddk-check">
														<input type="checkbox" name="test_login_users[]" value="<?php echo esc_attr( (string) $login_user->ID ); ?>" <?php checked( in_array( (int) $login_user->ID, $test_login_users, true ) ); ?>>
														<span class="ddk-check__text"><?php echo esc_html( $login_user->user_login . '（' . $login_user->display_name . '）' ); ?></span>
													</label>
												<?php endforeach; ?>
											<?php endif; ?>
										</div>
									</fieldset>
									<p class="description">チェックしたユーザーだけがテスト用パスワードでログインできます。ユーザー名（ログイン名）またはメールアドレスでログインできます。</p>
								</td>
							</tr>
						</tbody>
					</table>

					<p class="submit ddk-submit">
						<button type="submit" class="button">設定を保存</button>
					</p>
				</form>
			</div>
		</div>
		<?php
	}
}
