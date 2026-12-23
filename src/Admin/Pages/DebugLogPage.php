<?php
/**
 * Debug Log Page admin screen.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Admin\Pages;

use KaihatsuRoom\Admin\Admin;
use KaihatsuRoom\Support\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * Debug Log Page admin screen.
 *
 * @package KaihatsuRoom
 */
class DebugLogPage extends Admin {

	/**
	 * Parse debug entries.
	 *
	 * @param mixed $content Parameter.
	 * @return mixed
	 */
	private static function parse_debug_entries( $content ) {
		if ( '' === trim( (string) $content ) ) {
			return array();
		}

		$lines   = preg_split( '/\r\n|\n|\r/', (string) $content );
		$entries = array();
		$current = '';

		foreach ( $lines as $line ) {
			if ( preg_match( '/^\[[^\]]+\]/', $line ) ) {
				if ( '' !== trim( $current ) ) {
					$entries[] = trim( $current, "\n" );
				}
				$current = $line;
			} elseif ( '' !== trim( $line ) ) {
				$current .= ( '' === $current ? '' : "\n" ) . $line;
			}
		}

		if ( '' !== trim( $current ) ) {
			$entries[] = trim( $current, "\n" );
		}

		return $entries;
	}

	/**
	 * Get log level.
	 *
	 * @param mixed $text Parameter.
	 * @return mixed
	 */
	private static function get_log_level( $text ) {
		$first_line = strtok( $text, "\n" );
		if ( is_string( $first_line ) && preg_match( '/\b(Fatal error|Parse error|Recoverable fatal error|Warning|Notice|Deprecated)\b/i', $first_line, $match ) ) {
			$label = $match[1];
			$lower = strtolower( $label );
			if ( false !== strpos( $lower, 'fatal' ) || false !== strpos( $lower, 'parse' ) ) {
				return array( 'fatal', $label );
			}
			if ( false !== strpos( $lower, 'warning' ) ) {
				return array( 'warning', $label );
			}
			return array( 'notice', $label );
		}
		return array( 'info', '' );
	}

	/**
	 * Render debug entries html.
	 *
	 * @param mixed $entries Parameter.
	 * @param mixed $exists Parameter.
	 * @return mixed
	 */
	private static function render_debug_entries_html( $entries, $exists ) {
		if ( empty( $entries ) ) {
			$message = $exists
				? 'ログはまだありません。WP_DEBUG と WP_DEBUG_LOG を有効にしてエラーを発生させると記録されます。'
				: 'ログファイルはまだ存在しません。WP_DEBUG_LOG を有効にしてページを表示すると作成されます。';
			return '<div class="ddk-empty">' . esc_html( $message ) . '</div>';
		}

		$html = '';
		foreach ( $entries as $entry ) {
			$time = '';
			$body = $entry;
			if ( preg_match( '/^\[([^\]]+)\]\s*(.*)$/s', $entry, $match ) ) {
				$time = $match[1];
				$body = $match[2];
			}
			list( $level_class, $level_label ) = self::get_log_level( $entry );

			$html .= '<article class="ddk-log-entry ddk-log-entry--' . esc_attr( $level_class ) . '">';
			$html .= '<header class="ddk-log-entry__head">';
			if ( '' !== $time ) {
				$html .= '<span class="ddk-log-entry__time">[' . esc_html( $time ) . ']</span>';
			}
			if ( '' !== $level_label ) {
				$html .= '<span class="ddk-log-entry__level">' . esc_html( $level_label ) . '</span>';
			}
			$html .= '</header><pre class="ddk-log-entry__body">' . esc_html( $body ) . '</pre></article>';
		}
		return $html;
	}

	/**
	 * Get debug log payload.
	 *
	 * @return mixed
	 */
	private static function get_debug_log_payload() {
		$path   = Storage::get_debug_log_path();
		$reader = Storage::read_tail( $path, self::DEBUG_TAIL_SIZE );
		$all    = self::parse_debug_entries( $reader['content'] );
		$limit  = max( 1, (int) apply_filters( 'kaihatsu_room_log_entries_limit', 300 ) );
		$shown  = array_slice( array_reverse( $all ), 0, $limit );

		if ( $reader['exists'] ) {
			$meta = sprintf(
				'%1$s ・ %2$s ・ 更新: %3$s ・ 表示: 最新 %4$d 件',
				$path,
				size_format( $reader['size'] ),
				wp_date( 'Y-m-d H:i:s', $reader['mtime'] ),
				count( $shown )
			);
		} else {
			$meta = $path . ' はまだ存在しません。';
		}

		return array(
			'signature'  => $reader['signature'],
			'html'       => self::render_debug_entries_html( $shown, $reader['exists'] ),
			'meta'       => $meta,
			'checked_at' => wp_date( 'H:i:s' ),
		);
	}

	/**
	 * Render debug log page.
	 *
	 * @return mixed
	 */
	public static function render_debug_log_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$enabled = defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG;
		$payload = self::get_debug_log_payload();

		self::render_notices();
		?>
		<div class="wrap ddk-wrap">
			<h1>デバッグログ</h1>
			<p class="ddk-lead">WP_DEBUG_LOG の内容を新しい順に表示します。<br>自動更新を有効にすると一定間隔で最新状態を取得します。</p>

			<?php if ( ! $enabled ) : ?>
				<div class="notice notice-warning">
					<p>WP_DEBUG_LOG が無効です。<a href="<?php echo esc_url( admin_url( 'admin.php?page=kaihatsu-room' ) ); ?>">設定</a>から有効にしてください。</p>
				</div>
			<?php endif; ?>

			<div class="ddk-card ddk-viewer" data-ddk-viewer="debug" data-signature="<?php echo esc_attr( $payload['signature'] ); ?>">
				<div class="ddk-viewer__toolbar">
					<div class="ddk-viewer__controls">
						<label class="ddk-check"><input type="checkbox" class="ddk-auto-refresh" checked> 自動更新</label>
						<select class="ddk-interval" aria-label="更新間隔">
							<option value="5000">5 秒</option>
							<option value="10000" selected>10 秒</option>
							<option value="30000">30 秒</option>
							<option value="60000">60 秒</option>
						</select>
						<button type="button" class="button ddk-refresh">今すぐ更新</button>
					</div>
					<span class="ddk-viewer__status" aria-live="polite"></span>
				</div>
				<p class="ddk-viewer__meta"><?php echo esc_html( $payload['meta'] ); ?></p>
				<p class="ddk-viewer__checked">最終取得: <span class="ddk-checked-at"><?php echo esc_html( $payload['checked_at'] ); ?></span></p>
				<div class="ddk-viewer__list"><?php echo $payload['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped while building the HTML. ?></div>
			</div>

			<?php
			$download_url = wp_nonce_url(
				add_query_arg( 'action', 'kaihatsu_room_download_debug_log', admin_url( 'admin-post.php' ) ),
				'kaihatsu_room_download_debug_log'
			);
			?>
			<div class="ddk-card ddk-actions-card">
				<div class="ddk-debug-log-actions">
					<a class="button" href="<?php echo esc_url( $download_url ); ?>">デバッグログをダウンロード</a>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-inline-form">
						<input type="hidden" name="action" value="kaihatsu_room_write_test_log">
						<?php wp_nonce_field( 'kaihatsu_room_write_test_log', 'kaihatsu_room_test_log_nonce' ); ?>
						<button type="submit" class="button">テストログを出力</button>
					</form>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-inline-form" onsubmit="return confirm('デバッグログをクリアしますか？');">
						<input type="hidden" name="action" value="kaihatsu_room_clear_debug_log">
						<?php wp_nonce_field( 'kaihatsu_room_clear_debug_log' ); ?>
						<button type="submit" class="button ddk-button-danger">デバッグログをクリア</button>
					</form>
				</div>
				<p class="ddk-muted">ログファイル: <code><?php echo esc_html( Storage::get_debug_log_path() ); ?></code></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Handle download debug log.
	 *
	 * @return mixed
	 */
	public static function handle_download_debug_log() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_download_debug_log' );

		$path = Storage::get_debug_log_path();
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			wp_die( 'デバッグログファイルが見つかりませんでした。', '', array( 'response' => 404 ) );
		}

		$download_name = basename( $path );
		$ascii_name    = preg_replace( '/[^\x20-\x7E]/', '_', $download_name );
		$size          = (int) filesize( $path );

		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: text/plain; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . str_replace( '"', '', (string) $ascii_name ) . '"; filename*=UTF-8\'\'' . rawurlencode( $download_name ) );
		header( 'Content-Length: ' . $size );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}

	/**
	 * Handle write test log.
	 *
	 * @return mixed
	 */
	public static function handle_write_test_log() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_write_test_log', 'kaihatsu_room_test_log_nonce' );

		if ( false === Storage::ensure_dir() ) {
			self::store_error( 'デバッグログの保存先ディレクトリを作成できませんでした。' );
			self::redirect( 'kaihatsu-room-debug-log', array( 'ddk_error' => 1 ) );
		}

		$path    = Storage::get_debug_log_path();
		$message = sprintf(
			'[%s] 開発室 (kaihatsu-room): test log entry (%s)%s',
			gmdate( 'd-M-Y H:i:s' ) . ' UTC',
			wp_date( 'Y-m-d H:i:s' ),
			PHP_EOL
		);
		$written = @file_put_contents( $path, $message, FILE_APPEND | LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.PHP.NoSilencedErrors.Discouraged

		if ( false === $written ) {
			self::store_error( 'テストログを書き込めませんでした。ファイルの書き込み権限を確認してください。' );
			self::redirect( 'kaihatsu-room-debug-log', array( 'ddk_error' => 1 ) );
		}

		self::store_success( sprintf( '書き込み先: %s', $path ) );
		self::redirect( 'kaihatsu-room-debug-log', array( 'ddk_notice' => 'debug_log_test_written' ) );
	}

	/**
	 * Handle clear debug log.
	 *
	 * @return mixed
	 */
	public static function handle_clear_debug_log() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_clear_debug_log' );

		$path = Storage::get_debug_log_path();
		if ( is_file( $path ) ) {
			$cleared = is_writable( $path ) && false !== @file_put_contents( $path, '', LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.PHP.NoSilencedErrors.Discouraged
			if ( ! $cleared ) {
				self::store_error( 'デバッグログをクリアできませんでした。ファイルの書き込み権限を確認してください。' );
				self::redirect( 'kaihatsu-room-debug-log', array( 'ddk_error' => 1 ) );
			}
		}

		self::redirect( 'kaihatsu-room-debug-log', array( 'ddk_notice' => 'debug_log_cleared' ) );
	}
}
