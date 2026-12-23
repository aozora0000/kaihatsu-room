<?php
/**
 * Backups Page admin screen.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Admin\Pages;

use KaihatsuRoom\Admin\Admin;
use KaihatsuRoom\Backup\Backup;

defined( 'ABSPATH' ) || exit;

/**
 * Backups Page admin screen.
 *
 * @package KaihatsuRoom
 */
class BackupsPage extends Admin {

	/**
	 * Handle save backup dirs.
	 *
	 * @return mixed
	 */
	public static function handle_save_backup_dirs() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_save_backup_dirs', 'kaihatsu_room_backup_dirs_nonce' );

		$raw = isset( $_POST['backup_dirs'] ) ? wp_unslash( $_POST['backup_dirs'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated by normalize_dir_list().
		if ( is_array( $raw ) ) {
			$inputs = array_map( 'strval', $raw );
		} else {
			$lines  = preg_split( '/\r\n|\r|\n/', (string) $raw );
			$inputs = is_array( $lines ) ? $lines : array();
		}
		$result = Backup::normalize_dir_list( $inputs );
		if ( ! empty( $result['errors'] ) ) {
			self::store_error( implode( ' / ', $result['errors'] ) );
			self::redirect( 'kaihatsu-room-backups', array( 'ddk_error' => 1 ) );
		}

		update_option( Backup::OPTION_DIRS, $result['dirs'], false );
		self::redirect( 'kaihatsu-room-backups', array( 'ddk_notice' => 'backup_dirs_saved' ) );
	}

	/**
	 * Handle create backup.
	 *
	 * @return mixed
	 */
	public static function handle_create_backup() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_create_backup', 'kaihatsu_room_backup_create_nonce' );

		$selected_raw = isset( $_POST['backup_dirs'] ) ? (array) wp_unslash( $_POST['backup_dirs'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated by normalize_dir_list().
		$selected_raw = array_map( 'strval', $selected_raw );
		$normalized   = Backup::normalize_dir_list( $selected_raw );
		$saved_dirs   = Backup::get_saved_dirs();
		$selected     = array_values( array_intersect( $normalized['dirs'], $saved_dirs ) );

		if ( ! empty( $normalized['errors'] ) || empty( $selected ) ) {
			self::store_error( ! empty( $normalized['errors'] ) ? implode( ' / ', $normalized['errors'] ) : 'バックアップ対象のディレクトリを1つ以上選択してください。' );
			self::redirect( 'kaihatsu-room-backups', array( 'ddk_error' => 1 ) );
		}

		$name = isset( $_POST['backup_name'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['backup_name'] ) ) : '';
		@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$results = Backup::run_cli_worker(
			'create-individual',
			array(
				'dirs' => $selected,
				'name' => $name,
			)
		);
		if ( is_wp_error( $results ) ) {
			self::store_error( $results->get_error_message() );
			self::redirect( 'kaihatsu-room-backups', array( 'ddk_error' => 1 ) );
		}
		$results = is_array( $results ) ? $results : array();

		$details = array();
		foreach ( $results as $result ) {
			$details[] = sprintf(
				'%1$s（%2$s / %3$d ファイル）',
				$result['file'],
				size_format( $result['size'] ),
				$result['files']
			);
		}
		self::store_success( implode( ' / ', $details ) );
		self::redirect( 'kaihatsu-room-backups', array( 'ddk_notice' => 'backup_created' ) );
	}

	/**
	 * Handle download backup.
	 *
	 * @return mixed
	 */
	public static function handle_download_backup() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		$file = isset( $_GET['file'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['file'] ) ) : '';
		check_admin_referer( 'kaihatsu_room_download_backup_' . $file );

		$path = Backup::resolve_archive_path( $file );
		if ( is_wp_error( $path ) ) {
			wp_die( esc_html( $path->get_error_message() ), '', array( 'response' => 404 ) );
		}

		$download_name = basename( $path );
		$ascii_name    = preg_replace( '/[^\x20-\x7E]/', '_', $download_name );
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . str_replace( '"', '', (string) $ascii_name ) . '"; filename*=UTF-8\'\'' . rawurlencode( $download_name ) );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}

	/**
	 * Handle extract backup.
	 *
	 * @return mixed
	 */
	public static function handle_extract_backup() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_extract_backup', 'kaihatsu_room_extract_nonce' );

		$file        = isset( $_POST['backup_file'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['backup_file'] ) ) : '';
		$destination = isset( $_POST['backup_destination'] ) ? trim( (string) wp_unslash( $_POST['backup_destination'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated by prepare_destination().
		$overwrite   = ! empty( $_POST['backup_overwrite'] );

		@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$result = Backup::run_cli_worker(
			'extract',
			array(
				'file'        => $file,
				'destination' => $destination,
				'overwrite'   => $overwrite,
			)
		);
		if ( is_wp_error( $result ) ) {
			self::store_error( $result->get_error_message() );
			self::redirect( 'kaihatsu-room-backups', array( 'ddk_error' => 1 ) );
		}

		self::store_success(
			sprintf(
				'%1$d エントリを %2$s に展開しました。',
				$result['entries'],
				'.' === $result['relative'] ? 'WordPress ルート' : $result['relative']
			)
		);
		self::redirect( 'kaihatsu-room-backups', array( 'ddk_notice' => 'backup_extracted' ) );
	}

	/**
	 * Handle upload backup.
	 *
	 * @return mixed
	 */
	public static function handle_upload_backup() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_upload_backup', 'kaihatsu_room_backup_upload_nonce' );

		$file        = isset( $_POST['backup_file'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['backup_file'] ) ) : '';
		$destination = isset( $_POST['backup_destination'] ) ? trim( (string) wp_unslash( $_POST['backup_destination'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated by Backup::prepare_destination().
		$overwrite   = ! empty( $_POST['backup_overwrite'] );

		if ( empty( $_FILES['backup_upload'] ) || ! is_array( $_FILES['backup_upload'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			self::store_error( 'アップロードする ZIP ファイルを選択してください。' );
			self::redirect( 'kaihatsu-room-backups', array( 'ddk_error' => 1 ) );
		}

		$upload = $_FILES['backup_upload']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$code   = isset( $upload['error'] ) ? (int) $upload['error'] : UPLOAD_ERR_NO_FILE;
		if ( UPLOAD_ERR_OK !== $code ) {
			$messages = array(
				UPLOAD_ERR_INI_SIZE   => 'アップロードファイルがサーバーの上限を超えています。',
				UPLOAD_ERR_FORM_SIZE  => 'アップロードファイルがフォームの上限を超えています。',
				UPLOAD_ERR_PARTIAL    => 'ファイルのアップロードが途中で中断されました。',
				UPLOAD_ERR_NO_FILE    => 'アップロードする ZIP ファイルを選択してください。',
				UPLOAD_ERR_NO_TMP_DIR => 'アップロード用の一時ディレクトリが利用できません。',
				UPLOAD_ERR_CANT_WRITE => 'アップロードファイルを一時保存できませんでした。',
				UPLOAD_ERR_EXTENSION  => 'PHP 拡張機能によりアップロードが中断されました。',
			);
			self::store_error( isset( $messages[ $code ] ) ? $messages[ $code ] : 'ファイルのアップロードに失敗しました。' );
			self::redirect( 'kaihatsu-room-backups', array( 'ddk_error' => 1 ) );
		}

		$tmp_name = isset( $upload['tmp_name'] ) ? (string) $upload['tmp_name'] : '';
		$name     = isset( $upload['name'] ) ? sanitize_file_name( (string) wp_unslash( $upload['name'] ) ) : '';
		if ( '' === $tmp_name || ! is_uploaded_file( $tmp_name ) ) {
			self::store_error( 'アップロードされたファイルを確認できませんでした。' );
			self::redirect( 'kaihatsu-room-backups', array( 'ddk_error' => 1 ) );
		}
		if ( isset( $upload['size'] ) && (int) $upload['size'] > Backup::max_upload_bytes() ) {
			self::store_error( 'ZIP ファイルがアップロードの上限サイズを超えています。' );
			self::redirect( 'kaihatsu-room-backups', array( 'ddk_error' => 1 ) );
		}

		@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		try {
			$replaced = Backup::replace_archive_from_upload( $file, $tmp_name, $name );
		} catch ( \Throwable $e ) {
			$replaced = new \WP_Error( 'backup_upload_exception', $e->getMessage() );
		}
		if ( is_wp_error( $replaced ) ) {
			self::store_error( $replaced->get_error_message() );
			self::redirect( 'kaihatsu-room-backups', array( 'ddk_error' => 1 ) );
		}

		$result = Backup::run_cli_worker(
			'extract',
			array(
				'file'        => $replaced['file'],
				'destination' => $destination,
				'overwrite'   => $overwrite,
			)
		);
		if ( is_wp_error( $result ) ) {
			self::store_error( 'ZIP の上書きは完了しましたが、展開に失敗しました: ' . $result->get_error_message() );
			self::redirect( 'kaihatsu-room-backups', array( 'ddk_error' => 1 ) );
		}

		self::store_success(
			sprintf(
				'%1$s を上書きしました（%2$s / %3$s ファイル）。%4$d エントリを %5$s に展開しました。',
				$replaced['file'],
				size_format( $replaced['size'] ),
				number_format_i18n( (int) $replaced['files'] ),
				$result['entries'],
				'.' === $result['relative'] ? 'WordPress ルート' : $result['relative']
			)
		);
		self::redirect( 'kaihatsu-room-backups', array( 'ddk_notice' => 'backup_uploaded' ) );
	}

	/**
	 * Handle delete backup.
	 *
	 * @return mixed
	 */
	public static function handle_delete_backup() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		$file = isset( $_POST['backup_file'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['backup_file'] ) ) : '';
		check_admin_referer( 'kaihatsu_room_delete_backup_' . $file, 'kaihatsu_room_delete_nonce' );

		$result = Backup::delete_archive( $file );
		if ( is_wp_error( $result ) ) {
			self::store_error( $result->get_error_message() );
			self::redirect( 'kaihatsu-room-backups', array( 'ddk_error' => 1 ) );
		}

		self::redirect( 'kaihatsu-room-backups', array( 'ddk_notice' => 'backup_deleted' ) );
	}

	/**
	 * Render backups page.
	 *
	 * @return mixed
	 */
	public static function render_backups_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$saved_dirs  = Backup::get_saved_dirs();
		$backups     = Backup::list_backups();
		$backup_dir  = Backup::get_backup_dir();
		$dir_choices = Backup::list_directory_choices();
		foreach ( $saved_dirs as $saved_dir ) {
			if ( ! in_array( $saved_dir, $dir_choices, true ) ) {
				$dir_choices[] = $saved_dir;
			}
		}
		sort( $dir_choices, SORT_NATURAL | SORT_FLAG_CASE );

		self::render_notices();
		?>
		<div class="wrap ddk-wrap">
			<h1>バックアップ</h1>
			<p class="ddk-lead">wp-content 以下の指定したディレクトリ（複数可）をディレクトリごとに個別の ZIP に保存し、ダウンロード・解凍できます。<br>ZIP の作成と解凍はコマンド（PHP CLI ワーカー）経由で実行されます。<br>解凍先の初期値はバックアップ元のディレクトリです。</p>

			<div class="ddk-card">
				<h2>バックアップ対象ディレクトリ（wp-content 以下）</h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="kaihatsu_room_save_backup_dirs">
					<?php wp_nonce_field( 'kaihatsu_room_save_backup_dirs', 'kaihatsu_room_backup_dirs_nonce' ); ?>
					<div class="ddk-select2" data-ddk-select2 data-ddk-name="backup_dirs[]" data-ddk-allow-custom="1" data-ddk-placeholder="ディレクトリを検索、またはパスを入力して Enter" data-ddk-options="<?php echo esc_attr( wp_json_encode( $dir_choices, JSON_UNESCAPED_UNICODE ) ); ?>">
						<div class="ddk-select2__control">
							<div class="ddk-select2__tags"></div>
							<input type="search" class="ddk-select2__search" autocomplete="off" aria-label="バックアップ対象ディレクトリを検索">
						</div>
						<div class="ddk-select2__dropdown" hidden></div>
						<div class="ddk-select2__values">
							<?php foreach ( $saved_dirs as $saved_dir ) : ?>
								<input type="hidden" name="backup_dirs[]" value="<?php echo esc_attr( $saved_dir ); ?>">
							<?php endforeach; ?>
						</div>
					</div>
					<p class="description">候補を検索して選択するか、パスを入力して Enter で追加できます（複数可）。WordPress ルートからの相対パス、または絶対パスで指定します。存在するディレクトリのみ保存されます。バックアップ対象は <code>wp-content</code> 以下のみ指定でき、<code>wp-content/kaihatsu-room</code> 配下は自動的に除外されます。未設定時のデフォルトは現在適用中のテーマディレクトリです。</p>
					<p class="submit ddk-submit"><button type="submit" class="button">対象ディレクトリを保存</button></p>
				</form>
			</div>

			<div class="ddk-card">
				<h2>ZIP バックアップを作成</h2>
				<p class="description">各ディレクトリ内の <code>.zipignore</code>（gitignore 形式: <code>*.log</code>、<code>cache/</code>、<code>!important.log</code>、<code>**</code> など）に従って不要なファイルを除外します。サブディレクトリの <code>.zipignore</code> も評価され、後から書かれたルールが優先されます。</p>
				<?php if ( empty( $saved_dirs ) ) : ?>
					<p class="ddk-muted">先にバックアップ対象ディレクトリを保存してください。</p>
				<?php else : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="kaihatsu_room_create_backup">
						<?php wp_nonce_field( 'kaihatsu_room_create_backup', 'kaihatsu_room_backup_create_nonce' ); ?>
						<fieldset class="ddk-fieldset">
							<legend>個別に ZIP 化するディレクトリ</legend>
							<div class="ddk-checkbox-list">
								<?php foreach ( $saved_dirs as $dir ) : ?>
									<label class="ddk-check">
										<input type="checkbox" name="backup_dirs[]" value="<?php echo esc_attr( $dir ); ?>" checked>
										<code class="ddk-check__text"><?php echo esc_html( $dir ); ?></code>
									</label>
								<?php endforeach; ?>
							</div>
							<p class="description">チェックしたディレクトリごとに個別の ZIP ファイルを作成します（複数選択しても 1 つの ZIP にはまとめません）。</p>
						</fieldset>
						<p class="ddk-field-row">
							<label for="ddk-backup-name"><strong>アーカイブ名</strong></label>
							<input type="text" id="ddk-backup-name" name="backup_name" class="regular-text code" placeholder="backup-YYYYMMDD-HHMMSS-ディレクトリ名">
							<span class="description">空欄なら各 ZIP は <code>backup-日時-ディレクトリ名</code> になります。複数選択時に名前を入力した場合は <code>名前-ディレクトリ名</code> になります。</span>
						</p>
						<p class="description">各 ZIP は対象ディレクトリの中身をそのまま ZIP のルートに格納します（先頭に対象ディレクトリ名は入りません）。同名アーカイブがある場合は自動で連番を付けます。</p>
						<p class="submit ddk-submit"><button type="submit" class="button">ZIP バックアップを作成（コマンド経由）</button></p>
					</form>
				<?php endif; ?>
			</div>

			<div class="ddk-card">
				<h2>保存済みバックアップ <span class="ddk-count"><?php echo esc_html( number_format_i18n( count( $backups ) ) ); ?> 件</span></h2>
				<p class="ddk-muted">保存先: <code><?php echo esc_html( $backup_dir ); ?></code>（Web からアクセス不可）</p>

				<?php if ( empty( $backups ) ) : ?>
					<div class="ddk-empty">バックアップはまだありません。</div>
				<?php else : ?>
					<div class="ddk-backup-list">
						<?php foreach ( $backups as $backup ) : ?>
							<?php
							$download_url          = wp_nonce_url(
								add_query_arg(
									array(
										'action' => 'kaihatsu_room_download_backup',
										'file'   => rawurlencode( $backup['file'] ),
									),
									admin_url( 'admin-post.php' )
								),
								'kaihatsu_room_download_backup_' . $backup['file']
							);
							$original_destination  = Backup::get_original_destination( $backup['file'] );
							$suggested_destination = Backup::suggest_destination( $backup['file'], $original_destination );
							$zip_command           = Backup::local_zip_command( $backup['file'], isset( $backup['dirs'] ) ? (array) $backup['dirs'] : array() );
							$unzip_command         = Backup::local_unzip_command( $backup['file'], isset( $backup['dirs'] ) ? (array) $backup['dirs'] : array() );
							?>
							<div class="ddk-backup-item">
								<div class="ddk-backup-item__head">
									<div>
										<strong class="ddk-backup-item__name"><code><?php echo esc_html( $backup['file'] ); ?></code></strong>
										<div class="ddk-backup-item__meta">
											<?php echo esc_html( size_format( $backup['size'] ) ); ?>
											<span class="ddk-sep">・</span>
											<?php echo esc_html( number_format_i18n( $backup['files'] ) ); ?> ファイル
											<span class="ddk-sep">・</span>
											<?php echo esc_html( wp_date( 'Y-m-d H:i:s', $backup['mtime'] ) ); ?>
											<?php if ( ! empty( $backup['dirs'] ) ) : ?>
												<br>対象: <code><?php echo esc_html( implode( ', ', $backup['dirs'] ) ); ?></code>
											<?php endif; ?>
										</div>
									</div>
									<div class="ddk-backup-item__actions">
										<a class="button" href="<?php echo esc_url( $download_url ); ?>">ZIP をダウンロード</a>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-inline-form" onsubmit="return confirm('このバックアップを削除しますか？');">
											<input type="hidden" name="action" value="kaihatsu_room_delete_backup">
											<input type="hidden" name="backup_file" value="<?php echo esc_attr( $backup['file'] ); ?>">
											<?php wp_nonce_field( 'kaihatsu_room_delete_backup_' . $backup['file'], 'kaihatsu_room_delete_nonce' ); ?>
											<button type="submit" class="button ddk-button-danger">削除</button>
										</form>
									</div>
								</div>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-extract-form" data-ddk-original="<?php echo esc_attr( $original_destination ); ?>">
									<input type="hidden" name="action" value="kaihatsu_room_extract_backup">
									<input type="hidden" name="backup_file" value="<?php echo esc_attr( $backup['file'] ); ?>">
									<?php wp_nonce_field( 'kaihatsu_room_extract_backup', 'kaihatsu_room_extract_nonce' ); ?>
									<label class="ddk-extract-field">
										<span>解凍先</span>
										<input type="text" name="backup_destination" class="regular-text code" data-ddk-backup-destination value="<?php echo esc_attr( $suggested_destination ); ?>">
									</label>
									<label class="ddk-check"><input type="checkbox" name="backup_overwrite" value="1"> 上書きを許可</label>
									<button type="submit" class="button">解凍（コマンド経由）</button>
								</form>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="ddk-extract-form ddk-backup-upload-form" data-ddk-original="<?php echo esc_attr( $original_destination ); ?>" data-ddk-upload="1">
									<input type="hidden" name="action" value="kaihatsu_room_upload_backup">
									<input type="hidden" name="backup_file" value="<?php echo esc_attr( $backup['file'] ); ?>">
									<?php wp_nonce_field( 'kaihatsu_room_upload_backup', 'kaihatsu_room_backup_upload_nonce' ); ?>
									<label class="ddk-extract-field">
										<span>ZIP ファイル</span>
										<input type="file" name="backup_upload" accept=".zip" required>
									</label>
									<label class="ddk-extract-field">
										<span>解凍先</span>
										<input type="text" name="backup_destination" class="regular-text code" data-ddk-backup-destination value="<?php echo esc_attr( $suggested_destination ); ?>">
									</label>
									<label class="ddk-check"><input type="checkbox" name="backup_overwrite" value="1"> 上書きを許可</label>
									<button type="submit" class="button">アップロードして上書き・解凍</button>
								</form>
								<?php if ( '' !== $zip_command ) : ?>
									<details class="ddk-backup-command">
										<summary>ローカルで同じバックアップを取る zip コマンド</summary>
										<pre><code><?php echo esc_html( $zip_command ); ?></code></pre>
										<p class="description">WordPress ルートディレクトリで実行します。ZIP 内のパス構成はプラグインのバックアップと同じで、<code>wp-content/kaihatsu-room</code> は除外されます。</p>
									</details>
								<?php endif; ?>
								<?php if ( '' !== $unzip_command ) : ?>
									<details class="ddk-backup-command">
										<summary>ローカルで同じバックアップを展開する unzip コマンド</summary>
										<pre><code><?php echo esc_html( $unzip_command ); ?></code></pre>
										<p class="description">WordPress ルートディレクトリで実行します。<code>zip</code> コマンドで作成した ZIP を対象ディレクトリに置いた状態で、元のディレクトリへ上書き展開します。</p>
									</details>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
