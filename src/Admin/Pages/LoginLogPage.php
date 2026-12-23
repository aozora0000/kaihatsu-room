<?php
/**
 * Login Log Page admin screen.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Admin\Pages;

use KaihatsuRoom\Admin\Admin;
use KaihatsuRoom\Support\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * Login Log Page admin screen.
 *
 * @package KaihatsuRoom
 */
class LoginLogPage extends Admin {

	/**
	 * Render test login log page.
	 *
	 * @return mixed
	 */
	public static function render_test_login_log_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$path   = Storage::get_test_login_log_path();
		$reader = Storage::read_tail( $path, 1048576 );
		$limit  = (int) apply_filters( 'kaihatsu_room_test_login_log_entries_limit', 300 );
		$limit  = $limit > 0 ? $limit : 300;
		$rows   = array();
		if ( $reader['exists'] && '' !== $reader['content'] ) {
			$lines = preg_split( '/\r?\n/', $reader['content'] );
			if ( is_array( $lines ) ) {
				foreach ( array_reverse( $lines ) as $line ) {
					$line = trim( $line );
					if ( '' === $line ) {
						continue;
					}
					$entry = json_decode( $line, true );
					if ( ! is_array( $entry ) ) {
						continue;
					}
					$rows[] = array(
						'time'     => isset( $entry['time'] ) ? (string) $entry['time'] : '',
						'username' => isset( $entry['username'] ) ? (string) $entry['username'] : '',
						'ip'       => isset( $entry['ip'] ) ? (string) $entry['ip'] : '',
					);
					if ( count( $rows ) >= $limit ) {
						break;
					}
				}
			}
		}

		self::render_notices();
		?>
		<div class="wrap ddk-wrap">
			<h1>ログイン <span class="ddk-count"><?php echo esc_html( number_format_i18n( count( $rows ) ) ); ?> 件</span></h1>
			<p class="ddk-lead">テスト用パスワードログイン（簡易ログインモード）でログインしたアクセス履歴です。<br>新しい順に表示します。</p>

			<div class="ddk-card ddk-actions-card">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-inline-form" onsubmit="return confirm('ログイン履歴をクリアしますか？');">
					<input type="hidden" name="action" value="kaihatsu_room_clear_test_login_log">
					<?php wp_nonce_field( 'kaihatsu_room_clear_test_login_log' ); ?>
					<button type="submit" class="button ddk-button-danger">ログをクリア</button>
				</form>
			</div>

			<div class="ddk-card ddk-table-card">
				<table class="widefat striped ddk-table">
					<thead>
						<tr>
							<th class="ddk-col-date">日時</th>
							<th>ユーザー名</th>
							<th>IP アドレス</th>
						</tr>
					</thead>
					<tbody>
					<?php if ( empty( $rows ) ) : ?>
						<tr>
							<td colspan="3" class="ddk-empty">テストパスワードのアクセスログはまだありません。</td>
						</tr>
					<?php else : ?>
						<?php foreach ( $rows as $row ) : ?>
							<tr>
								<td class="ddk-nowrap"><?php echo esc_html( $row['time'] ); ?></td>
								<td><?php echo esc_html( $row['username'] ); ?></td>
								<td><code><?php echo esc_html( $row['ip'] ); ?></code></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>
				<p class="ddk-muted">ログファイル: <code><?php echo esc_html( $path ); ?></code>
					<?php if ( $reader['exists'] ) : ?>
						（<?php echo esc_html( size_format( (int) $reader['size'] ) ); ?>）
					<?php endif; ?>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Handle clear test login log.
	 *
	 * @return mixed
	 */
	public static function handle_clear_test_login_log() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_clear_test_login_log' );

		$path = Storage::get_test_login_log_path();
		if ( is_file( $path ) ) {
			@file_put_contents( $path, '', LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.PHP.NoSilencedErrors.Discouraged
		}
		self::redirect( 'kaihatsu-room-test-login-log', array( 'ddk_notice' => 'test_login_log_cleared' ) );
	}
}
