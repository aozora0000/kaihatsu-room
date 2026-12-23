<?php
/**
 * Query Log Page admin screen.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Admin\Pages;

use KaihatsuRoom\Admin\Admin;
use KaihatsuRoom\Log\QueryLogger;
use KaihatsuRoom\Support\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * Query Log Page admin screen.
 *
 * @package KaihatsuRoom
 */
class QueryLogPage extends Admin {

	/**
	 * Render query rows html.
	 *
	 * @param mixed $data Parameter.
	 * @return mixed
	 */
	private static function render_query_rows_html( $data ) {
		if ( empty( $data['rows'] ) ) {
			$message = ! empty( $data['exists'] )
				? 'クエリログはまだありません。SAVEQUERIES を有効にしてページを表示すると記録されます。'
				: 'クエリログファイルはまだ存在しません。SAVEQUERIES を有効にしてページを表示すると作成されます。';
			return '<div class="ddk-empty">' . esc_html( $message ) . '</div>';
		}

		$html  = '<div class="ddk-query-scroll"><table class="widefat ddk-query-table">';
		$html .= '<thead><tr><th class="ddk-q-time">時刻</th><th class="ddk-q-duration">実行時間</th><th>SQL</th><th>呼び出し元</th><th>リクエスト</th></tr></thead><tbody>';

		foreach ( $data['rows'] as $row ) {
			$ms           = $row['duration'] * 1000;
			$is_slow      = $ms >= 50;
			$time         = $row['request_time'] > 0 ? wp_date( 'm/d H:i:s', (int) $row['request_time'] ) : '-';
			$caller       = (string) $row['caller'];
			$caller_short = self::truncate( $caller, 180 );
			$request      = trim( $row['request_method'] . ' ' . $row['request_uri'] );

			$html .= '<tr class="ddk-query-row' . ( $is_slow ? ' ddk-query-row--slow' : '' ) . '">';
			$html .= '<td class="ddk-nowrap">' . esc_html( $time ) . '</td>';
			$html .= '<td class="ddk-nowrap"><span class="ddk-duration' . ( $is_slow ? ' ddk-duration--slow' : '' ) . '">' . esc_html( number_format_i18n( $ms, 2 ) ) . ' ms</span></td>';
			$html .= '<td class="ddk-q-sql"><code>' . esc_html( $row['sql'] ) . '</code></td>';
			$html .= '<td class="ddk-q-caller"><code' . ( $caller !== $caller_short ? ' title="' . esc_attr( $caller ) . '"' : '' ) . '>' . esc_html( $caller_short ) . '</code></td>';
			$html .= '<td class="ddk-q-request"><code>' . esc_html( self::truncate( $request, 120 ) ) . '</code></td>';
			$html .= '</tr>';
		}

		$html .= '</tbody></table></div>';
		return $html;
	}

	/**
	 * Get query log payload.
	 *
	 * @return mixed
	 */
	private static function get_query_log_payload() {
		$data = QueryLogger::get_recent_queries();
		$rows = $data['rows'];

		if ( $data['exists'] ) {
			$meta = sprintf(
				'%1$s ・ %2$s ・ 更新: %3$s ・ 表示: 最新 %4$d クエリ',
				$data['path'],
				size_format( $data['size'] ),
				$data['mtime'] > 0 ? wp_date( 'Y-m-d H:i:s', $data['mtime'] ) : '-',
				count( $rows )
			);
			if ( ! empty( $data['latest_request'] ) ) {
				$latest = $data['latest_request'];
				$meta  .= sprintf(
					' ・ 最新リクエスト: %1$s %2$s（%3$d クエリ / %4$s ms）',
					$latest['method'],
					self::truncate( $latest['uri'], 80 ),
					$latest['count'],
					number_format_i18n( $latest['total'] * 1000, 2 )
				);
			}
		} else {
			$meta = $data['path'] . ' はまだ存在しません。SAVEQUERIES を有効にしてページを表示すると記録されます。';
		}

		return array(
			'signature'  => $data['signature'],
			'html'       => self::render_query_rows_html( $data ),
			'meta'       => $meta,
			'checked_at' => wp_date( 'H:i:s' ),
		);
	}

	/**
	 * Render query log page.
	 *
	 * @return mixed
	 */
	public static function render_query_log_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$enabled = defined( 'SAVEQUERIES' ) && SAVEQUERIES;
		$payload = self::get_query_log_payload();

		self::render_notices();
		?>
		<div class="wrap ddk-wrap">
			<h1>クエリログ</h1>
			<p class="ddk-lead">SAVEQUERIES で記録された DB クエリを新しい順に表示します。<br>各ページの表示時に <code>$wpdb->queries</code> の内容をログファイルへ追記しています。</p>

			<?php if ( ! $enabled ) : ?>
				<div class="notice notice-warning">
					<p>SAVEQUERIES が無効です。<a href="<?php echo esc_url( admin_url( 'admin.php?page=kaihatsu-room' ) ); ?>">設定</a>で有効にすると、次のリクエストからクエリが記録されます。</p>
				</div>
			<?php endif; ?>

			<div class="ddk-card ddk-viewer" data-ddk-viewer="query" data-signature="<?php echo esc_attr( $payload['signature'] ); ?>">
				<div class="ddk-viewer__toolbar">
					<div class="ddk-viewer__controls">
						<button type="button" class="button ddk-refresh">更新</button>
					</div>
					<span class="ddk-viewer__status" aria-live="polite"></span>
				</div>
				<p class="ddk-viewer__meta"><?php echo esc_html( $payload['meta'] ); ?></p>
				<p class="ddk-viewer__checked">最終取得: <span class="ddk-checked-at"><?php echo esc_html( $payload['checked_at'] ); ?></span></p>
				<div class="ddk-viewer__list"><?php echo $payload['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped while building the HTML. ?></div>
			</div>

			<div class="ddk-card ddk-actions-card">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-inline-form" onsubmit="return confirm('クエリログをクリアしますか？');">
					<input type="hidden" name="action" value="kaihatsu_room_clear_query_log">
					<?php wp_nonce_field( 'kaihatsu_room_clear_query_log' ); ?>
					<button type="submit" class="button ddk-button-danger">クエリログをクリア</button>
				</form>
				<p class="ddk-muted">ログファイル: <code><?php echo esc_html( Storage::get_query_log_path() ); ?></code></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Handle clear query log.
	 *
	 * @return mixed
	 */
	public static function handle_clear_query_log() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_clear_query_log' );

		QueryLogger::clear_log();
		self::redirect( 'kaihatsu-room-query-log', array( 'ddk_notice' => 'query_log_cleared' ) );
	}
}
