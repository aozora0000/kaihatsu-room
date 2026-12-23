<?php
/**
 * Mails Page admin screen.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Admin\Pages;

use KaihatsuRoom\Admin\Admin;
use KaihatsuRoom\Mail\MailCapture;

defined( 'ABSPATH' ) || exit;

/**
 * Mails Page admin screen.
 *
 * @package KaihatsuRoom
 */
class MailsPage extends Admin {

	/**
	 * Decode json array.
	 *
	 * @param mixed $json Parameter.
	 * @return mixed
	 */
	private static function decode_json_array( $json ) {
		$decoded = json_decode( (string) $json, true );
		if ( ! is_array( $decoded ) ) {
			return array();
		}
		return array_values( array_map( 'strval', $decoded ) );
	}

	/**
	 * Mail is html.
	 *
	 * @param mixed $headers Parameter.
	 * @return mixed
	 */
	private static function mail_is_html( $headers ) {
		foreach ( $headers as $header ) {
			if ( 0 === stripos( $header, 'content-type:' ) && false !== stripos( $header, 'text/html' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Handle send test mail.
	 *
	 * @return mixed
	 */
	public static function handle_send_test_mail() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_send_test_mail' );

		if ( ! MailCapture::is_enabled() ) {
			self::store_error( 'メールトラップ設定が OFF のため捕捉できません。開発室設定の「メールトラップ設定」を ON にしてください。' );
			self::redirect( 'kaihatsu-room-mails', array( 'ddk_error' => 1 ) );
		}

		$sent = wp_mail(
			'dev-debug@example.com',
			'開発室 (kaihatsu-room) テストメール',
			'<h2>テストメール</h2><p>このメールは wp_mail() から送信されましたが、実際の送信は行われず <code>wp-content/kaihatsu-room/email</code> に .eml ファイルとして保存されています。</p>',
			array( 'Content-Type: text/html; charset=UTF-8' )
		);

		self::redirect(
			'kaihatsu-room-mails',
			array( 'ddk_notice' => $sent ? 'test_mail_sent' : 'test_mail_failed' )
		);
	}

	/**
	 * Handle export mail.
	 *
	 * @return mixed
	 */
	public static function handle_export_mail() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		$id = isset( $_GET['mail_id'] ) ? MailCapture::sanitize_id( wp_unslash( $_GET['mail_id'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		check_admin_referer( 'kaihatsu_room_export_mail_' . $id );

		$path = '' !== $id ? MailCapture::get_mail_path( $id ) : '';
		$eml  = '' !== $path ? @file_get_contents( $path ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $eml ) {
			wp_die( '指定されたメールが見つかりませんでした。', '', array( 'response' => 404 ) );
		}

		$name = $id;

		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: message/rfc822' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'Content-Length: ' . strlen( $eml ) );
		header( 'X-Content-Type-Options: nosniff' );
		echo $eml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Raw .eml download.
		exit;
	}

	/**
	 * Handle delete mail.
	 *
	 * @return mixed
	 */
	public static function handle_delete_mail() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		$id = isset( $_GET['mail_id'] ) ? MailCapture::sanitize_id( wp_unslash( $_GET['mail_id'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		check_admin_referer( 'kaihatsu_room_delete_mail_' . $id );

		if ( '' !== $id ) {
			MailCapture::delete_mail( $id );
		}

		self::redirect( 'kaihatsu-room-mails', array( 'ddk_notice' => 'mail_deleted' ) );
	}

	/**
	 * Handle clear mails.
	 *
	 * @return mixed
	 */
	public static function handle_clear_mails() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_clear_mails' );

		MailCapture::clear_mails();
		self::redirect( 'kaihatsu-room-mails', array( 'ddk_notice' => 'mails_cleared' ) );
	}

	/**
	 * Render mails page.
	 *
	 * @return mixed
	 */
	public static function render_mails_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$mail_id = isset( $_GET['mail_id'] ) ? MailCapture::sanitize_id( wp_unslash( $_GET['mail_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( '' !== $mail_id ) {
			self::render_mail_detail( $mail_id );
			return;
		}

		$mail_list       = MailCapture::get_mail_list( 100 );
		$mails           = array_reverse( $mail_list['mails'] );
		$count           = $mail_list['count'];
		$capture_enabled = MailCapture::is_enabled();

		self::render_notices();
		?>
		<div class="wrap ddk-wrap">
			<h1>メールトラップ <span class="ddk-count"><?php echo esc_html( number_format_i18n( $count ) ); ?> 件</span></h1>
			<p class="ddk-lead">メールトラップ設定が ON のとき、wp_mail() の送信は <code>pre_wp_mail</code> フィルターで横取りされ、実際には送信されずに <code>wp-content/kaihatsu-room/email</code> へ .eml ファイルとして保存されます。</p>

			<div class="ddk-card ddk-actions-card">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-inline-form">
					<input type="hidden" name="action" value="kaihatsu_room_send_test_mail">
					<?php wp_nonce_field( 'kaihatsu_room_send_test_mail' ); ?>
					<button type="submit" class="button" <?php disabled( ! $capture_enabled ); ?>>テストメールを送信</button>
				</form>
				<?php if ( ! $capture_enabled ) : ?>
					<p class="description">テストメールを送信するには、開発室設定の「メールトラップ設定」を ON にして保存してください。</p>
				<?php endif; ?>

				<?php if ( $count > 0 ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-inline-form" onsubmit="return confirm('捕捉済みのメールをすべて削除しますか？');">
						<input type="hidden" name="action" value="kaihatsu_room_clear_mails">
						<?php wp_nonce_field( 'kaihatsu_room_clear_mails' ); ?>
						<button type="submit" class="button ddk-button-danger">全件削除</button>
					</form>
				<?php endif; ?>
			</div>

			<div class="ddk-card ddk-table-card">
				<table class="widefat striped ddk-table">
					<thead>
						<tr>
							<th class="ddk-col-id">ファイル</th>
							<th class="ddk-col-date">日時</th>
							<th>宛先</th>
							<th>件名</th>
							<th class="ddk-col-actions">操作</th>
						</tr>
					</thead>
					<tbody>
					<?php if ( empty( $mails ) ) : ?>
						<tr>
							<td colspan="5" class="ddk-empty">捕捉されたメールはまだありません。開発室設定の「メールトラップ設定」を ON にして「テストメールを送信」から試せます。</td>
						</tr>
					<?php else : ?>
						<?php foreach ( $mails as $mail ) : ?>
							<?php
							$to     = self::decode_json_array( $mail->to_recipients );
							$detail = add_query_arg(
								array(
									'page'    => 'kaihatsu-room-mails',
									'mail_id' => (string) $mail->id,
								),
								admin_url( 'admin.php' )
							);
							$delete = wp_nonce_url(
								add_query_arg(
									array(
										'action'  => 'kaihatsu_room_delete_mail',
										'mail_id' => (string) $mail->id,
									),
									admin_url( 'admin-post.php' )
								),
								'kaihatsu_room_delete_mail_' . (string) $mail->id
							);
							$export = wp_nonce_url(
								add_query_arg(
									array(
										'action'  => 'kaihatsu_room_export_mail',
										'mail_id' => (string) $mail->id,
									),
									admin_url( 'admin-post.php' )
								),
								'kaihatsu_room_export_mail_' . (string) $mail->id
							);
							?>
							<tr>
								<td><code><?php echo esc_html( (string) $mail->id ); ?></code></td>
								<td class="ddk-nowrap"><?php echo esc_html( $mail->created_at ); ?></td>
								<td><?php echo esc_html( self::truncate( implode( ', ', $to ), 60 ) ); ?></td>
								<td><a href="<?php echo esc_url( $detail ); ?>"><?php echo esc_html( '' !== $mail->subject ? $mail->subject : '(件名なし)' ); ?></a></td>
								<td class="ddk-nowrap">
									<a href="<?php echo esc_url( $detail ); ?>">詳細</a>
									<span class="ddk-sep">|</span>
									<a href="<?php echo esc_url( $export ); ?>">EML</a>
									<span class="ddk-sep">|</span>
									<a class="ddk-link-danger" href="<?php echo esc_url( $delete ); ?>" onclick="return confirm('このメールを削除しますか？');">削除</a>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>
				<?php if ( $count > 100 ) : ?>
					<p class="ddk-muted">最新 100 件を表示しています（全 <?php echo esc_html( number_format_i18n( $count ) ); ?> 件）。</p>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render mail detail.
	 *
	 * @param mixed $mail_id Parameter.
	 * @return mixed
	 */
	private static function render_mail_detail( $mail_id ) {
		$mail = MailCapture::get_mail( $mail_id );
		if ( ! $mail ) {
			self::store_error( '指定されたメールが見つかりませんでした。' );
			self::redirect( 'kaihatsu-room-mails', array( 'ddk_error' => 1 ) );
		}

		$to          = self::decode_json_array( $mail->to_recipients );
		$headers     = self::decode_json_array( $mail->headers );
		$attachments = self::decode_json_array( $mail->attachments );
		$is_html     = ( ( isset( $mail->content_type ) && false !== stripos( (string) $mail->content_type, 'text/html' ) ) || self::mail_is_html( $headers ) );

		$list_url = add_query_arg( 'page', 'kaihatsu-room-mails', admin_url( 'admin.php' ) );
		$del_url  = wp_nonce_url(
			add_query_arg(
				array(
					'action'  => 'kaihatsu_room_delete_mail',
					'mail_id' => (string) $mail->id,
				),
				admin_url( 'admin-post.php' )
			),
			'kaihatsu_room_delete_mail_' . (string) $mail->id
		);
		$eml_url  = wp_nonce_url(
			add_query_arg(
				array(
					'action'  => 'kaihatsu_room_export_mail',
					'mail_id' => (string) $mail->id,
				),
				admin_url( 'admin-post.php' )
			),
			'kaihatsu_room_export_mail_' . (string) $mail->id
		);

		self::render_notices();
		?>
		<div class="wrap ddk-wrap">
			<h1 class="ddk-title-with-back">
				<a class="button" href="<?php echo esc_url( $list_url ); ?>">← 一覧へ戻る</a>
				<span><?php echo esc_html( '' !== $mail->subject ? $mail->subject : '(件名なし)' ); ?></span>
			</h1>

			<div class="ddk-card">
				<table class="ddk-info-list ddk-mail-meta">
					<tbody>
						<tr><th scope="row">ファイル</th><td><code><?php echo esc_html( (string) $mail->id ); ?></code></td></tr>
						<tr><th scope="row">日時</th><td><?php echo esc_html( $mail->created_at ); ?></td></tr>
						<tr><th scope="row">宛先</th><td><?php echo esc_html( implode( ', ', $to ) ); ?></td></tr>
						<tr><th scope="row">件名</th><td><?php echo esc_html( '' !== $mail->subject ? $mail->subject : '(件名なし)' ); ?></td></tr>
						<?php if ( ! empty( $attachments ) ) : ?>
							<tr>
								<th scope="row">添付ファイル</th>
								<td>
									<ul class="ddk-plain-list">
										<?php foreach ( $attachments as $attachment ) : ?>
											<li><code><?php echo esc_html( $attachment ); ?></code></li>
										<?php endforeach; ?>
									</ul>
								</td>
							</tr>
						<?php endif; ?>
						<tr><th scope="row">本文サイズ</th><td><?php echo esc_html( size_format( strlen( (string) $mail->message ) ) ); ?></td></tr>
					</tbody>
				</table>
				<?php if ( ! empty( $headers ) ) : ?>
					<details class="ddk-mail-headers">
						<summary>ヘッダー（<?php echo esc_html( (string) count( $headers ) ); ?>件）</summary>
						<ul class="ddk-plain-list">
							<?php foreach ( $headers as $header ) : ?>
								<li><code><?php echo esc_html( $header ); ?></code></li>
							<?php endforeach; ?>
						</ul>
					</details>
				<?php endif; ?>
				<p class="ddk-mail-actions">
					<a class="button" href="<?php echo esc_url( $eml_url ); ?>">EML をダウンロード</a>
					<a class="button ddk-button-danger" href="<?php echo esc_url( $del_url ); ?>" onclick="return confirm('このメールを削除しますか？');">このメールを削除</a>
				</p>
			</div>

			<?php if ( $is_html ) : ?>
				<div class="ddk-card">
					<h2>HTML プレビュー</h2>
					<iframe class="ddk-mail-preview" sandbox="" srcdoc="<?php echo esc_attr( (string) $mail->message ); ?>" title="メール HTML プレビュー"></iframe>
				</div>
			<?php endif; ?>

			<div class="ddk-card">
				<h2>本文（ソース）</h2>
				<pre class="ddk-mail-source"><?php echo esc_html( (string) $mail->message ); ?></pre>
			</div>
		</div>
		<?php
	}
}
