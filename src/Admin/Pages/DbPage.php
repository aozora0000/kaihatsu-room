<?php
/**
 * Db Page admin screen.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Admin\Pages;

use KaihatsuRoom\Admin\Admin;
use KaihatsuRoom\Database\DbAnonymizer;
use KaihatsuRoom\Database\DbDump;
use KaihatsuRoom\Database\DbRestore;

defined( 'ABSPATH' ) || exit;

/**
 * Db Page admin screen.
 *
 * @package KaihatsuRoom
 */
class DbPage extends Admin {

	/**
	 * Handle create db dump.
	 *
	 * @return mixed
	 */
	public static function handle_create_db_dump() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_create_db_dump', 'kaihatsu_room_db_dump_nonce' );

		$structure_raw = isset( $_POST['structure_tables'] ) ? (array) wp_unslash( $_POST['structure_tables'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$data_raw      = isset( $_POST['data_tables'] ) ? (array) wp_unslash( $_POST['data_tables'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$structure = array();
		foreach ( $structure_raw as $raw_table ) {
			if ( is_scalar( $raw_table ) ) {
				$structure[] = sanitize_text_field( (string) $raw_table );
			}
		}
		$data = array();
		foreach ( $data_raw as $raw_table ) {
			if ( is_scalar( $raw_table ) ) {
				$data[] = sanitize_text_field( (string) $raw_table );
			}
		}

		$structure_tables = DbDump::filter_tables( $structure );
		$data_tables      = DbDump::filter_tables( $data );

		if ( empty( $structure_tables ) && empty( $data_tables ) ) {
			self::store_error( 'ダンプするテーブル（構造またはデータ）を1つ以上選択してください。' );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}
		if ( ! DbDump::is_supported() ) {
			self::store_error( 'この環境では DB ダンプに必要な mysqli 機能を利用できません。' );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}

		$anonymize = ! empty( $_POST['dump_anonymize'] );
		@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$filenames = DbDump::suggest_filenames();

		try {
			$result = DbDump::create_archive( $structure_tables, $filenames['zip'], $data_tables, $anonymize );
		} catch ( \Throwable $e ) {
			self::store_error( $e->getMessage() );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}

		self::store_success(
			sprintf(
				'%1$s を保存しました（%2$s / %3$s テーブル%4$s）。',
				$result['file'],
				size_format( (int) $result['size'] ),
				number_format_i18n( count( $result['tables'] ) ),
				$anonymize ? '・個人情報/Email を無害化' : ''
			)
		);
		self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_notice' => 'db_dump_created' ) );
	}

	/**
	 * Handle download db dump.
	 *
	 * @return mixed
	 */
	public static function handle_download_db_dump() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		$file = isset( $_GET['file'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['file'] ) ) : '';
		check_admin_referer( 'kaihatsu_room_download_db_dump_' . $file );

		$path = DbDump::resolve_dump_path( $file );
		if ( is_wp_error( $path ) ) {
			wp_die( esc_html( $path->get_error_message() ), '', array( 'response' => 404 ) );
		}

		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		nocache_headers();
		$filename = basename( $path );
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . str_replace( '"', '', $filename ) . '"' );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}

	/**
	 * Handle delete db dump.
	 *
	 * @return mixed
	 */
	public static function handle_delete_db_dump() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		$file = isset( $_POST['dump_file'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['dump_file'] ) ) : '';
		check_admin_referer( 'kaihatsu_room_delete_db_dump_' . $file, 'kaihatsu_room_db_dump_delete_nonce' );

		$result = DbDump::delete_dump( $file );
		if ( is_wp_error( $result ) ) {
			self::store_error( $result->get_error_message() );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}

		self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_notice' => 'db_dump_deleted' ) );
	}

	/**
	 * Handle check saved db dump.
	 *
	 * @return mixed
	 */
	public static function handle_check_saved_db_dump() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_check_saved_db_dump', 'kaihatsu_room_check_saved_db_dump_nonce' );

		$file = isset( $_POST['dump_file'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['dump_file'] ) ) : '';
		if ( ! DbRestore::is_supported() ) {
			self::store_error( 'この環境では DB リストアに必要な mysqli 機能を利用できません。' );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}

		$path = DbDump::resolve_dump_path( $file );
		if ( is_wp_error( $path ) ) {
			self::store_error( $path->get_error_message() );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}

		@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		try {
			$result = DbRestore::validate_upload( $path, basename( $path ) );
		} catch ( \Throwable $e ) {
			$result = new \WP_Error( 'restore_exception', $e->getMessage() );
		}

		if ( is_wp_error( $result ) ) {
			self::store_error( $result->get_error_message() );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}

		self::store_success(
			sprintf(
				'%1$s: SQL にエラーはありません（CREATE %2$d テーブル / INSERT %3$d テーブル / %4$s ステートメント）。テーブルは変更していません。',
				basename( $path ),
				count( $result['tables'] ),
				count( $result['insert_tables'] ),
				number_format_i18n( (int) $result['statements'] )
			)
		);
		self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_notice' => 'db_dump_checked' ) );
	}

	/**
	 * Handle restore saved db dump.
	 *
	 * @return mixed
	 */
	public static function handle_restore_saved_db_dump() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_restore_saved_db_dump', 'kaihatsu_room_restore_saved_db_dump_nonce' );

		$file = isset( $_POST['dump_file'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['dump_file'] ) ) : '';
		if ( empty( $_POST['restore_saved_confirm'] ) ) {
			self::store_error( 'テーブルを削除してリストアすることにチェックを入れてください。' );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}
		if ( ! DbRestore::is_supported() ) {
			self::store_error( 'この環境では DB リストアに必要な mysqli 機能を利用できません。' );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}

		$path = DbDump::resolve_dump_path( $file );
		if ( is_wp_error( $path ) ) {
			self::store_error( $path->get_error_message() );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}

		$anonymize = ! empty( $_POST['restore_saved_anonymize'] );
		@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		try {
			$result = DbRestore::restore_upload(
				$path,
				basename( $path ),
				array(
					'anonymize' => $anonymize,
					'backup'    => true,
				)
			);
		} catch ( \Throwable $e ) {
			$result = new \WP_Error( 'restore_exception', $e->getMessage() );
		}

		if ( is_wp_error( $result ) ) {
			self::store_error( $result->get_error_message() );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}

		$backup_file = isset( $result['backup']['file'] ) ? (string) $result['backup']['file'] : '';
		self::store_success(
			sprintf(
				'%1$s から %2$d テーブルを削除・再作成し、%3$s 行をインポートしました（%4$s ステートメント）。%5$s%6$s',
				basename( $path ),
				count( $result['tables'] ),
				number_format_i18n( (int) $result['inserted'] ),
				number_format_i18n( (int) $result['statements'] ),
				'' !== $backup_file ? ' リストア前バックアップ: ' . $backup_file . '。' : '',
				! empty( $result['anonymized'] ) ? ' 個人情報/Email を無害化しました。' : ''
			)
		);
		self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_notice' => 'db_restored' ) );
	}

	/**
	 * Handle restore db.
	 *
	 * @return mixed
	 */
	public static function handle_restore_db() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_restore_db', 'kaihatsu_room_db_restore_nonce' );

		if ( empty( $_POST['restore_confirm'] ) ) {
			self::store_error( 'テーブルを削除してリストアすることにチェックを入れてください。' );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}
		if ( ! DbRestore::is_supported() ) {
			self::store_error( 'この環境では DB リストアに必要な mysqli 機能を利用できません。' );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}
		if ( empty( $_FILES['restore_file'] ) || ! is_array( $_FILES['restore_file'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			self::store_error( 'リストア用のファイルを選択してください。' );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}

		$file = $_FILES['restore_file']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$code = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
		if ( UPLOAD_ERR_OK !== $code ) {
			$messages = array(
				UPLOAD_ERR_INI_SIZE   => 'アップロードファイルがサーバーの上限を超えています。',
				UPLOAD_ERR_FORM_SIZE  => 'アップロードファイルがフォームの上限を超えています。',
				UPLOAD_ERR_PARTIAL    => 'ファイルのアップロードが途中で中断されました。',
				UPLOAD_ERR_NO_FILE    => 'リストア用のファイルを選択してください。',
				UPLOAD_ERR_NO_TMP_DIR => 'アップロード用の一時ディレクトリが利用できません。',
				UPLOAD_ERR_CANT_WRITE => 'アップロードファイルを一時保存できませんでした。',
				UPLOAD_ERR_EXTENSION  => 'PHP 拡張機能によりアップロードが中断されました。',
			);
			self::store_error( isset( $messages[ $code ] ) ? $messages[ $code ] : 'ファイルのアップロードに失敗しました。' );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}

		$tmp_name = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		$name     = isset( $file['name'] ) ? sanitize_file_name( (string) wp_unslash( $file['name'] ) ) : '';
		if ( '' === $tmp_name || ! is_uploaded_file( $tmp_name ) ) {
			self::store_error( 'アップロードされたファイルを確認できませんでした。' );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}
		$anonymize = ! empty( $_POST['restore_anonymize'] );
		@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		try {
			$result = DbRestore::restore_upload(
				$tmp_name,
				$name,
				array(
					'anonymize' => $anonymize,
					'backup'    => true,
				)
			);
		} catch ( \Throwable $e ) {
			$result = new \WP_Error( 'restore_exception', $e->getMessage() );
		}

		if ( is_wp_error( $result ) ) {
			self::store_error( $result->get_error_message() );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}

		$backup_file = isset( $result['backup']['file'] ) ? (string) $result['backup']['file'] : '';
		self::store_success(
			sprintf(
				'%1$d テーブルを削除・再作成し、%2$s 行をインポートしました（%3$s ステートメント）。%4$s%5$s',
				count( $result['tables'] ),
				number_format_i18n( (int) $result['inserted'] ),
				number_format_i18n( (int) $result['statements'] ),
				'' !== $backup_file ? ' リストア前バックアップ: ' . $backup_file . '。' : '',
				! empty( $result['anonymized'] ) ? ' 個人情報/Email を無害化しました。' : ''
			)
		);
		self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_notice' => 'db_restored' ) );
	}

	/**
	 * Handle save anonymize rules.
	 *
	 * @return mixed
	 */
	public static function handle_save_anonymize_rules() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_save_anonymize_rules', 'kaihatsu_room_anonymize_rules_nonce' );

		$raw    = isset( $_POST['anonymize_rules'] ) ? wp_unslash( $_POST['anonymize_rules'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated by DbAnonymizer::save_rules().
		$result = DbAnonymizer::save_rules( is_array( $raw ) ? $raw : array() );
		if ( is_wp_error( $result ) ) {
			self::store_error( $result->get_error_message() );
			self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_error' => 1 ) );
		}
		self::redirect( 'kaihatsu-room-db-dump', array( 'ddk_notice' => 'anonymize_rules_saved' ) );
	}

	/**
	 * Handle reset anonymize rules.
	 *
	 * @return mixed
	 */
	public static function handle_reset_anonymize_rules() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_reset_anonymize_rules', 'kaihatsu_room_anonymize_reset_nonce' );

		DbAnonymizer::reset_defaults();
		self::redirect( 'kaihatsu-room', array( 'ddk_notice' => 'anonymize_rules_reset' ) );
	}

	/**
	 * Render db dump page.
	 *
	 * @return mixed
	 */
	public static function render_db_dump_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$tables    = DbDump::get_tables();
		$supported = DbDump::is_supported();
		$stats     = $supported ? DbDump::get_table_stats() : array();
		$dumps     = DbDump::list_dumps();
		$dump_dir  = DbDump::get_dump_dir();

		self::render_notices();
		?>
		<div class="wrap ddk-wrap">
			<h1>DBダンプ・リストア</h1>
			<p class="ddk-lead">データベースのテーブルを SQL ダンプ（<code>CREATE TABLE</code> / <code>INSERT</code>）として生成し、<code>wp-content/kaihatsu-room/dbdump</code> に ZIP で保存します。<br>保存済みダンプごとにダウンロード・リストアでき、アップロードした SQL / ZIP からのリストアもできます。<br>ダンプ・リストア時に個人情報やメールアドレスを無害化でき、リストア時はテーブル削除前に現在のDBバックアップを自動作成します。</p>

			<?php if ( ! $supported ) : ?>
				<div class="notice notice-error"><p>この環境では DB ダンプ・リストアに必要な mysqli 機能を利用できません。</p></div>
			<?php endif; ?>

			<?php if ( empty( $tables ) ) : ?>
				<div class="ddk-card"><div class="ddk-empty">ダンプできるテーブルが見つかりませんでした。</div></div>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-card" id="ddk-db-dump-form">
					<input type="hidden" name="action" value="kaihatsu_room_create_db_dump">
					<?php wp_nonce_field( 'kaihatsu_room_create_db_dump', 'kaihatsu_room_db_dump_nonce' ); ?>

					<h2>ダンプするテーブル <span class="ddk-count"><?php echo esc_html( number_format_i18n( count( $tables ) ) ); ?> テーブル</span></h2>
					<p class="description">テーブルごとに「構造」（<code>DROP TABLE IF EXISTS</code> と <code>CREATE TABLE</code>）と「データ」（<code>INSERT</code>）を個別に選択できます。データが不要な場合は構造だけ、構造定義が既にある場合はデータだけをチェックしてください。構造のみのテーブルには <code>INSERT</code> を出力しません。</p>
					<p class="description">件数と予想サイズは <code>information_schema</code> の統計値です。InnoDB の件数は概算値になります。予想サイズはデータとインデックスの合計です。</p>

					<div class="ddk-db-table-tools">
						<span class="ddk-db-tool-group">
							<strong>構造</strong>
							<button type="button" class="button" id="ddk-db-structure-all">すべて選択</button>
							<button type="button" class="button" id="ddk-db-structure-none">すべて解除</button>
						</span>
						<span class="ddk-db-tool-group">
							<strong>データ</strong>
							<button type="button" class="button" id="ddk-db-data-all">すべて選択</button>
							<button type="button" class="button" id="ddk-db-data-none">すべて解除</button>
						</span>
					</div>

					<div class="ddk-db-table-list">
						<table class="widefat striped ddk-db-table">
							<thead>
								<tr>
									<th scope="col">テーブル</th>
									<th scope="col" class="ddk-db-table-count">件数</th>
									<th scope="col" class="ddk-db-table-size">予想サイズ</th>
									<th scope="col" class="ddk-db-table-flag">構造</th>
									<th scope="col" class="ddk-db-table-flag">データ</th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $tables as $index => $table ) : ?>
									<?php
									$table_id   = 'ddk-db-table-' . $index;
									$table_stat = isset( $stats[ $table ] ) ? $stats[ $table ] : null;
									?>
									<tr>
										<td><code><?php echo esc_html( $table ); ?></code></td>
										<td class="ddk-db-table-count">
											<?php echo esc_html( is_array( $table_stat ) ? sprintf( '約 %s 行', number_format_i18n( $table_stat['rows'] ) ) : '—' ); ?>
										</td>
										<td class="ddk-db-table-size">
											<?php echo esc_html( is_array( $table_stat ) ? size_format( (int) $table_stat['total_bytes'], 1 ) : '—' ); ?>
										</td>
										<td class="ddk-db-table-flag">
											<label class="ddk-db-check" for="<?php echo esc_attr( $table_id . '-structure' ); ?>">
												<input type="checkbox" id="<?php echo esc_attr( $table_id . '-structure' ); ?>" name="structure_tables[]" value="<?php echo esc_attr( $table ); ?>" checked>
												<span class="screen-reader-text"><?php echo esc_html( $table ); ?> の構造</span>
											</label>
										</td>
										<td class="ddk-db-table-flag">
											<label class="ddk-db-check" for="<?php echo esc_attr( $table_id . '-data' ); ?>">
												<input type="checkbox" id="<?php echo esc_attr( $table_id . '-data' ); ?>" name="data_tables[]" value="<?php echo esc_attr( $table ); ?>" checked>
												<span class="screen-reader-text"><?php echo esc_html( $table ); ?> のデータ</span>
											</label>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>

					<p class="submit ddk-submit ddk-db-action-row">
						<label class="ddk-check"><input type="checkbox" name="dump_anonymize" value="1"> 個人情報・メールアドレスを無害化</label>
						<button type="submit" class="button" <?php disabled( ! $supported ); ?>>DBダンプを作成（ZIP 保存）</button>
					</p>
				</form>
			<?php endif; ?>

			<?php $anonymize_rules = DbAnonymizer::get_rules(); ?>
			<div class="ddk-card" id="ddk-db-anonymize-rules-card">
				<details class="ddk-anonymize-accordion">
				<summary>無害化ルール設定</summary>
				<p class="description">DBダンプ・リストア時に「個人情報・メールアドレスを無害化」を ON にしたとき適用するルールです。フック名はルールの識別名、フックパターンは対象にマッチする正規表現、置換パターンはマッチ内で置換する正規表現（空ならマッチ全体を置換データに置換）、置換データは置換文字列です。ランダムを有効にすると置換データは使用せず、数字・大文字・小文字の文字種と長さを保ったランダム文字列に置換します（置換データ欄は無効化されます）。デフォルトに戻すボタンは開発室設定の「クリーン」欄にあります。</p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="ddk-db-anonymize-rules-form">
					<input type="hidden" name="action" value="kaihatsu_room_save_anonymize_rules">
					<?php wp_nonce_field( 'kaihatsu_room_save_anonymize_rules', 'kaihatsu_room_anonymize_rules_nonce' ); ?>
					<div class="ddk-db-anonymize-rules-wrap">
						<table class="widefat striped ddk-db-anonymize-rules-table">
							<thead>
								<tr>
									<th scope="col">フック名</th>
									<th scope="col">フックパターン</th>
									<th scope="col">置換パターン</th>
									<th scope="col">置換データ</th>
									<th scope="col">ランダム</th>
									<th scope="col">操作</th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $anonymize_rules as $rule_index => $rule ) : ?>
									<tr class="ddk-anonymize-rule-row">
										<td><input type="text" name="anonymize_rules[<?php echo esc_attr( (string) $rule_index ); ?>][hook]" value="<?php echo esc_attr( $rule['hook'] ); ?>" aria-label="フック名"></td>
										<td><input type="text" name="anonymize_rules[<?php echo esc_attr( (string) $rule_index ); ?>][pattern]" value="<?php echo esc_attr( $rule['pattern'] ); ?>" aria-label="フックパターン"></td>
										<td><input type="text" name="anonymize_rules[<?php echo esc_attr( (string) $rule_index ); ?>][replace_pattern]" value="<?php echo esc_attr( $rule['replace_pattern'] ); ?>" aria-label="置換パターン"></td>
										<td><input type="text" name="anonymize_rules[<?php echo esc_attr( (string) $rule_index ); ?>][replace_data]" value="<?php echo esc_attr( $rule['replace_data'] ); ?>" aria-label="置換データ"<?php disabled( ! empty( $rule['random'] ) ); ?>></td>
										<td><label class="ddk-check"><input type="checkbox" name="anonymize_rules[<?php echo esc_attr( (string) $rule_index ); ?>][random]" value="1" <?php checked( ! empty( $rule['random'] ) ); ?>><span class="screen-reader-text">ランダム</span></label></td>
										<td><button type="button" class="button ddk-remove-anonymize-rule">削除</button></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
					<div class="ddk-db-action-row">
						<button type="button" class="button" id="ddk-add-anonymize-rule">ルールを追加</button>
						<button type="submit" class="button">無害化ルールを保存</button>
					</div>
				</form>
				<template id="ddk-anonymize-rule-template">
					<tr class="ddk-anonymize-rule-row">
						<td><input type="text" name="anonymize_rules[__INDEX__][hook]" value="" aria-label="フック名"></td>
						<td><input type="text" name="anonymize_rules[__INDEX__][pattern]" value="" aria-label="フックパターン"></td>
						<td><input type="text" name="anonymize_rules[__INDEX__][replace_pattern]" value="" aria-label="置換パターン"></td>
						<td><input type="text" name="anonymize_rules[__INDEX__][replace_data]" value="" aria-label="置換データ"></td>
						<td><label class="ddk-check"><input type="checkbox" name="anonymize_rules[__INDEX__][random]" value="1"><span class="screen-reader-text">ランダム</span></label></td>
						<td><button type="button" class="button ddk-remove-anonymize-rule">削除</button></td>
					</tr>
				</template>
				</details>
			</div>

			<div class="ddk-card" id="ddk-db-dump-list">
				<h2>保存済みDBダンプ <span class="ddk-count"><?php echo esc_html( number_format_i18n( count( $dumps ) ) ); ?> 件</span></h2>
				<p class="ddk-muted">保存先: <code><?php echo esc_html( $dump_dir ); ?></code>（Web からアクセス不可）</p>

				<?php if ( empty( $dumps ) ) : ?>
					<div class="ddk-empty">保存済みのDBダンプはまだありません。</div>
				<?php else : ?>
					<div class="ddk-backup-list">
						<?php foreach ( $dumps as $dump ) : ?>
							<?php
							$download_url = wp_nonce_url(
								add_query_arg(
									array(
										'action' => 'kaihatsu_room_download_db_dump',
										'file'   => rawurlencode( $dump['file'] ),
									),
									admin_url( 'admin-post.php' )
								),
								'kaihatsu_room_download_db_dump_' . $dump['file']
							);
							?>
							<div class="ddk-backup-item">
								<div class="ddk-backup-item__head">
									<div>
										<strong class="ddk-backup-item__name"><code><?php echo esc_html( $dump['file'] ); ?></code></strong>
										<div class="ddk-backup-item__meta">
											<?php echo esc_html( size_format( $dump['size'] ) ); ?>
											<span class="ddk-sep">・</span>
											<?php echo esc_html( wp_date( 'Y-m-d H:i:s', $dump['mtime'] ) ); ?>
										</div>
									</div>
									<div class="ddk-backup-item__actions">
										<a class="button" href="<?php echo esc_url( $download_url ); ?>">ZIP をダウンロード</a>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-inline-form">
											<input type="hidden" name="action" value="kaihatsu_room_check_saved_db_dump">
											<input type="hidden" name="dump_file" value="<?php echo esc_attr( $dump['file'] ); ?>">
											<?php wp_nonce_field( 'kaihatsu_room_check_saved_db_dump', 'kaihatsu_room_check_saved_db_dump_nonce' ); ?>
											<button type="submit" class="button" <?php disabled( ! $supported ); ?>>SQL をチェック（実行しない）</button>
										</form>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-inline-form" onsubmit="return confirm('このDBダンプを削除しますか？');">
											<input type="hidden" name="action" value="kaihatsu_room_delete_db_dump">
											<input type="hidden" name="dump_file" value="<?php echo esc_attr( $dump['file'] ); ?>">
											<?php wp_nonce_field( 'kaihatsu_room_delete_db_dump_' . $dump['file'], 'kaihatsu_room_db_dump_delete_nonce' ); ?>
											<button type="submit" class="button ddk-button-danger">削除</button>
										</form>
									</div>
								</div>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-extract-form ddk-db-restore-saved-form" data-ddk-file="<?php echo esc_attr( $dump['file'] ); ?>">
									<input type="hidden" name="action" value="kaihatsu_room_restore_saved_db_dump">
									<input type="hidden" name="dump_file" value="<?php echo esc_attr( $dump['file'] ); ?>">
									<?php wp_nonce_field( 'kaihatsu_room_restore_saved_db_dump', 'kaihatsu_room_restore_saved_db_dump_nonce' ); ?>
									<div class="ddk-db-action-row">
										<label class="ddk-check"><input type="checkbox" name="restore_saved_confirm" value="1"> テーブルを削除してこのダンプからリストアすることを確認しました</label>
										<label class="ddk-check"><input type="checkbox" name="restore_saved_anonymize" value="1"> 個人情報・Email を無害化してリストア</label>
										<button type="submit" class="button" <?php disabled( ! $supported ); ?>>このダンプからリストア</button>
									</div>
								</form>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>

			<div class="ddk-card" id="ddk-db-restore-card">
				<h2>DBリストア（ファイルアップロード）</h2>
				<p>バックアップした <code>.sql</code> または <code>.zip</code>（ZIP 内に <code>.sql</code> ファイルが 1 つ）をアップロードして復元します。</p>
				<p class="description">実行前に、SQL の構文・許可されたステートメント・対象テーブル、および一時テーブルへの実行結果を検証します。検証でエラーが見つかった場合、既存のテーブルは変更しません。検証に成功した場合のみ、現在のDBバックアップを <code>wp-content/kaihatsu-room/dbdump</code> に自動作成してから、ダンプに含まれる <code>CREATE TABLE</code> の対象テーブルを <code>DROP TABLE</code> して再作成・インポートします（データのみのテーブルは削除せず追記します）。</p>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="ddk-restore-form" id="ddk-db-restore-form">
					<input type="hidden" name="action" value="kaihatsu_room_restore_db">
					<?php wp_nonce_field( 'kaihatsu_room_restore_db', 'kaihatsu_room_db_restore_nonce' ); ?>

					<div class="ddk-field-row">
						<label for="ddk-restore-file">SQL / ZIP ファイル</label>
						<input type="file" id="ddk-restore-file" name="restore_file" accept=".sql,.zip" required>
					</div>
					<div class="ddk-db-action-row">
						<label class="ddk-check">
							<input type="checkbox" name="restore_confirm" value="1">
							テーブルを削除してリストアすることを確認しました
						</label>
						<label class="ddk-check">
							<input type="checkbox" name="restore_anonymize" value="1">
							個人情報・Email を無害化してリストア
						</label>
						<p class="submit ddk-submit">
							<button type="submit" class="button" <?php disabled( ! $supported ); ?>>DBをリストア</button>
						</p>
					</div>
				</form>
			</div>

		</div>
		<?php
	}
}
