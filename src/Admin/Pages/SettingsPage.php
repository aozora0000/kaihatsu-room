<?php
/**
 * Settings Page admin screen.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Admin\Pages;

use KaihatsuRoom\Admin\Admin;
use KaihatsuRoom\Mail\MailCapture;
use KaihatsuRoom\Config\PhpIni;
use KaihatsuRoom\Support\Storage;
use KaihatsuRoom\Auth\TestLogin;
use KaihatsuRoom\Update\Updater;
use KaihatsuRoom\Config\WpConfig;

defined( 'ABSPATH' ) || exit;

/**
 * Settings Page admin screen.
 *
 * @package KaihatsuRoom
 */
class SettingsPage extends Admin {

	/**
	 * Handle save settings.
	 *
	 * @return mixed
	 */
	public static function handle_save_settings() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_save_settings', 'kaihatsu_room_settings_nonce' );

		$values = array(
			'WP_DEBUG'         => ! empty( $_POST['wp_debug'] ),
			'WP_DEBUG_DISPLAY' => ! empty( $_POST['wp_debug_display'] ),
			'display_errors'   => ! empty( $_POST['display_errors'] ),
			'WP_DEBUG_LOG'     => ! empty( $_POST['wp_debug_log'] ),
			'SAVEQUERIES'      => ! empty( $_POST['savequeries'] ),
			'KAIHATSU_ROOM_ENABLE_WP_DEBUG_MODE_CHECKS' => ! empty( $_POST['kaihatsu_room_enable_wp_debug_mode_checks'] ),
		);

		$result = WpConfig::update( $values );
		if ( is_wp_error( $result ) ) {
			self::store_error( $result->get_error_message() );
			self::redirect( 'kaihatsu-room', array( 'ddk_error' => 1 ) );
		}

		self::redirect( 'kaihatsu-room', array( 'ddk_notice' => 'settings_saved' ) );
	}

	/**
	 * Handle save php ini.
	 *
	 * @return mixed
	 */
	public static function handle_save_php_ini() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_save_php_ini', 'kaihatsu_room_php_ini_nonce' );

		$values = array();
		foreach ( array_keys( PhpIni::DIRECTIVES ) as $name ) {
			$values[ $name ] = isset( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : '';
		}

		$result = PhpIni::update( $values );
		if ( is_wp_error( $result ) ) {
			self::store_error( $result->get_error_message() );
			self::redirect( 'kaihatsu-room', array( 'ddk_error' => 1 ) );
		}

		$target_label = 'htaccess' === PhpIni::target() ? '.htaccess（php_value）' : '.user.ini';
		self::store_success( sprintf( '設定ファイル: %s（%s）', PhpIni::get_path(), $target_label ) );
		self::redirect( 'kaihatsu-room', array( 'ddk_notice' => 'php_ini_saved' ) );
	}

	/**
	 * Handle check version.
	 *
	 * @return mixed
	 */
	public static function handle_check_version() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_check_version', 'kaihatsu_room_version_check_nonce' );

		$result = Updater::check_version_status( true );
		if ( is_wp_error( $result ) ) {
			self::store_error( $result->get_error_message() );
			self::redirect( 'kaihatsu-room', array( 'ddk_error' => 1 ) );
		}

		$wp_version = get_bloginfo( 'version' );
		if ( 'available' === $result['status'] ) {
			$release = $result['release'];
			self::store_success(
				sprintf(
					'現在 v%1$s / 最新 v%2$s（PHP %3$s / WordPress %4$s）。プラグイン更新画面から更新できます。',
					$result['current'],
					$release['version'],
					PHP_VERSION,
					$wp_version
				)
			);
			delete_site_transient( 'update_plugins' );
			self::redirect( 'kaihatsu-room', array( 'ddk_notice' => 'version_check_available' ) );
		}
		if ( 'incompatible' === $result['status'] ) {
			$release = $result['release'];
			self::store_success(
				sprintf(
					'最新 v%1$s は動作環境（PHP %2$s / WordPress %3$s）の要件を満たしていません（必要 PHP %4$s 以上 / WordPress %5$s 以上）。',
					$release['version'],
					PHP_VERSION,
					$wp_version,
					$release['requires_php'],
					$release['requires_wp']
				)
			);
			self::redirect( 'kaihatsu-room', array( 'ddk_notice' => 'version_check_incompatible' ) );
		}

		self::store_success( sprintf( '現在のバージョン v%s は最新です。', $result['current'] ) );
		self::redirect( 'kaihatsu-room', array( 'ddk_notice' => 'version_check_uptodate' ) );
	}

	/**
	 * Handle restore wp config.
	 *
	 * @return mixed
	 */
	public static function handle_restore_wp_config() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_restore_wp_config', 'kaihatsu_room_restore_wp_config_nonce' );

		$result = WpConfig::restore();
		if ( is_wp_error( $result ) ) {
			self::store_error( $result->get_error_message() );
			self::redirect( 'kaihatsu-room', array( 'ddk_error' => 1 ) );
		}

		$detail = 'backup' === $result['source']
			? 'バックアップから復元しました。' . ( $result['backup_deleted'] ? 'バックアップファイルを削除しました。' : 'バックアップファイルを削除できませんでした。' )
			: 'プラグインの管理ブロックを削除しました。';
		self::store_success( $detail );
		self::redirect( 'kaihatsu-room', array( 'ddk_notice' => 'wp_config_restored' ) );
	}

	/**
	 * Handle restore php ini.
	 *
	 * @return mixed
	 */
	public static function handle_restore_php_ini() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_restore_php_ini', 'kaihatsu_room_restore_php_ini_nonce' );

		$target = isset( $_POST['php_ini_target'] ) ? sanitize_key( wp_unslash( $_POST['php_ini_target'] ) ) : 'all';
		$result = PhpIni::restore( $target );
		if ( is_wp_error( $result ) ) {
			self::store_error( $result->get_error_message() );
			self::redirect( 'kaihatsu-room', array( 'ddk_error' => 1 ) );
		}

		self::store_success( empty( $result ) ? '復旧対象の管理ブロックはありませんでした。' : '復旧したファイル: ' . implode( ', ', $result ) );
		self::redirect( 'kaihatsu-room', array( 'ddk_notice' => 'php_ini_restored' ) );
	}

	/**
	 * Handle clean data dir.
	 *
	 * @return mixed
	 */
	public static function handle_clean_data_dir() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_clean_data_dir', 'kaihatsu_room_clean_data_nonce' );

		$result = Storage::clean_dir();
		if ( is_wp_error( $result ) ) {
			self::store_error( $result->get_error_message() );
			self::redirect( 'kaihatsu-room', array( 'ddk_error' => '1' ) );
		}

		self::store_success(
			sprintf(
				'%1$s 内の %2$d ファイル（%3$s）を削除しました。保護ファイル（.htaccess / index.php）は残しています。',
				Storage::get_dir(),
				(int) $result['files'],
				size_format( (int) $result['bytes'] )
			)
		);
		self::redirect( 'kaihatsu-room', array( 'ddk_notice' => 'data_dir_cleaned' ) );
	}

	/**
	 * Handle run all cleanup.
	 *
	 * @return mixed
	 */
	public static function handle_run_all_cleanup() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_run_all_cleanup', 'kaihatsu_room_all_cleanup_nonce' );

		$errors  = array();
		$details = array();

		$wp_result = WpConfig::restore();
		if ( is_wp_error( $wp_result ) ) {
			if ( 'ddk_config_noop' === $wp_result->get_error_code() ) {
				$details[] = 'wp-config.php: 復旧対象なし';
			} else {
				$errors[] = 'wp-config.php: ' . $wp_result->get_error_message();
			}
		} else {
			$detail = 'backup' === $wp_result['source'] ? 'バックアップから復元' : '管理ブロックを削除';
			if ( 'backup' === $wp_result['source'] ) {
				$detail .= $wp_result['backup_deleted'] ? '（バックアップ削除）' : '（バックアップ削除失敗）';
			}
			$details[] = 'wp-config.php: ' . $detail;
		}

		$ini_result = PhpIni::restore( 'all' );
		if ( is_wp_error( $ini_result ) ) {
			$errors[] = 'PHP 実行設定: ' . $ini_result->get_error_message();
		} elseif ( empty( $ini_result ) ) {
			$details[] = 'PHP 実行設定: 復旧対象なし';
		} else {
			$details[] = 'PHP 実行設定: ' . implode( ', ', $ini_result ) . ' を復旧';
		}

		$clean_result = Storage::clean_dir();
		if ( is_wp_error( $clean_result ) ) {
			$errors[] = 'データディレクトリ: ' . $clean_result->get_error_message();
		} else {
			$details[] = sprintf(
				'wp-content/kaihatsu-room: %1$d ファイル（%2$s）削除',
				(int) $clean_result['files'],
				size_format( (int) $clean_result['bytes'] )
			);
		}

		if ( ! empty( $errors ) ) {
			self::store_error( implode( ' / ', $errors ) );
			self::redirect( 'kaihatsu-room', array( 'ddk_error' => 1 ) );
		}

		self::store_success( implode( ' / ', $details ) );
		self::redirect( 'kaihatsu-room', array( 'ddk_notice' => 'all_cleanup_done' ) );
	}

	/**
	 * Render settings page.
	 *
	 * @return mixed
	 */
	public static function render_settings_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$state                      = WpConfig::get_state();
		$config_path                = WpConfig::get_path();
		$backup_path                = Storage::get_config_backup_path();
		$writable                   = '' !== $config_path && is_writable( $config_path );
		$php_ini_state              = PhpIni::get_state();
		$capture_enabled            = MailCapture::is_enabled();
		$test_login_enabled         = TestLogin::is_enabled();
		$test_login_password        = TestLogin::get_password();
		$test_login_users           = TestLogin::get_user_ids();
		$test_login_timeout         = TestLogin::get_timeout_seconds();
		$test_login_changed_at      = TestLogin::get_changed_at();
		$test_login_all_users       = get_users(
			array(
				'orderby' => 'login',
				'order'   => 'ASC',
				'fields'  => array( 'ID', 'user_login', 'display_name' ),
			)
		);
		$php_ini_target             = 'htaccess' === $php_ini_state['target'] ? '.htaccess（Apache mod_php / php_value）' : '.user.ini（PHP-FPM・CGI など）';
		$error_reporting_constants  = PhpIni::error_constants();
		$error_reporting_presets    = PhpIni::error_reporting_presets();
		$error_reporting_all        = PhpIni::all_errors_mask();
		$error_reporting_base       = (int) ini_get( 'error_reporting' );
		$error_reporting_mask       = isset( $php_ini_state['values']['error_reporting'] ) ? (int) $php_ini_state['values']['error_reporting'] : $error_reporting_base;
		$error_reporting_expression = PhpIni::error_reporting_expression( $error_reporting_mask );
		$error_reporting_preset_key = 'custom';
		foreach ( $error_reporting_presets as $preset_key => $preset_data ) {
			if ( false !== strpos( $preset_data['expression'], 'error_reporting()' ) ) {
				continue;
			}
			$evaluated = PhpIni::evaluate_error_reporting_expression( $preset_data['expression'], $error_reporting_base );
			if ( ! is_wp_error( $evaluated ) && (int) $evaluated === $error_reporting_mask ) {
				$error_reporting_preset_key = $preset_key;
				break;
			}
		}
		$php_ini_fields = array(
			'memory_limit'           => array(
				'label'       => 'メモリ上限',
				'placeholder' => '256M',
				'desc'        => 'PHP スクリプトが使用できるメモリの上限です。<code>256M</code> や <code>1G</code>、<code>-1</code>（無制限）を指定できます。',
			),
			'post_max_size'          => array(
				'label'       => 'POST 最大サイズ',
				'placeholder' => '64M',
				'desc'        => 'POST データ全体の最大サイズです。DB リストアのアップロード上限はこの設定に従います（プラグイン独自の上限はありません）。',
			),
			'upload_max_filesize'    => array(
				'label'       => 'アップロードファイル最大サイズ',
				'placeholder' => '64M',
				'desc'        => '1 ファイルあたりの最大アップロードサイズです。<code>post_max_size</code> 以下にしてください。',
			),
			'max_execution_time'     => array(
				'label'       => '最大実行時間',
				'placeholder' => '300',
				'desc'        => 'スクリプトの最大実行時間（秒）です。<code>300</code> のように 0 以上の整数で指定します。',
			),
			'max_input_time'         => array(
				'label'       => '入力処理最大時間',
				'placeholder' => '300',
				'desc'        => '入力データの処理に使える最大時間（秒）です。<code>-1</code> で無制限、<code>300</code> のように 0 以上の整数で指定します。',
			),
			'error_reporting'        => array(
				'type'  => 'error_reporting',
				'label' => 'エラー報告レベル',
				'desc'  => 'エラー定数と演算子（<code>&amp;</code> / <code>|</code> / <code>^</code> / <code>~</code> / <code>( )</code>）で式を指定できます。プリセット・チェックボックス・演算子ボタンで作成し、保存時は式を評価した整数ビットマスクを書き込みます。<code>error_reporting()</code> は現在の設定値を参照します。',
			),
			'display_errors'         => array(
				'type'    => 'select',
				'label'   => 'エラーを画面に表示',
				'options' => array(
					'On'  => 'On',
					'Off' => 'Off',
				),
				'desc'    => 'PHP のエラーを画面に表示するか設定します。<code>wp-config.php</code> の「PHP display_errors」が設定されている場合は、wp-config.php 読み込み時の ini_set が優先されます。',
			),
			'display_startup_errors' => array(
				'type'    => 'select',
				'label'   => '起動時エラー表示',
				'options' => array(
					'On'  => 'On',
					'Off' => 'Off',
				),
				'desc'    => 'PHP 起動時のエラーを画面に表示するか設定します。',
			),
			'log_errors'             => array(
				'type'    => 'select',
				'label'   => 'エラーログ出力',
				'options' => array(
					'On'  => 'On',
					'Off' => 'Off',
				),
				'desc'    => 'エラーをエラーログへ出力するか設定します。',
			),
		);

		$rows = array(
			array(
				'key'   => 'wp_debug',
				'name'  => 'WP_DEBUG',
				'value' => $state['WP_DEBUG'],
				'code'  => "define( 'WP_DEBUG', " . ( $state['WP_DEBUG'] ? 'true' : 'false' ) . ' );',
				'label' => 'デバッグモード',
				'desc'  => 'WordPress のデバッグ機能を有効にします。',
			),
			array(
				'key'   => 'wp_debug_display',
				'name'  => 'WP_DEBUG_DISPLAY',
				'value' => $state['WP_DEBUG_DISPLAY'],
				'code'  => "define( 'WP_DEBUG_DISPLAY', " . ( $state['WP_DEBUG_DISPLAY'] ? 'true' : 'false' ) . ' );',
				'label' => 'エラーを画面に表示',
				'desc'  => 'WP_DEBUG が有効なときに、エラーを画面へ表示します。未設定時の WordPress デフォルトは有効です。',
			),
			array(
				'key'   => 'display_errors',
				'name'  => 'display_errors',
				'value' => $state['display_errors'],
				'code'  => "ini_set( 'display_errors', '" . ( $state['display_errors'] ? '1' : '0' ) . "' );",
				'label' => 'PHP display_errors',
				'desc'  => 'wp-config.php 内の ini_set() で PHP のエラー表示を切り替えます。WP_DEBUG_DISPLAY の設定にも影響されます。',
			),
			array(
				'key'   => 'wp_debug_log',
				'name'  => 'WP_DEBUG_LOG',
				'value' => $state['WP_DEBUG_LOG'],
				'code'  => "define( 'WP_DEBUG_LOG', " . ( $state['WP_DEBUG_LOG'] ? "__DIR__ . '/wp-content/kaihatsu-room/debug.log'" : 'false' ) . ' );',
				'label' => 'デバッグログ出力',
				'desc'  => 'エラーログを wp-content/kaihatsu-room/debug.log へ出力します。デバッグログ画面で閲覧できます。',
			),
			array(
				'key'   => 'savequeries',
				'name'  => 'SAVEQUERIES',
				'value' => $state['SAVEQUERIES'],
				'code'  => "define( 'SAVEQUERIES', " . ( $state['SAVEQUERIES'] ? 'true' : 'false' ) . ' );',
				'label' => 'クエリ保存',
				'desc'  => '実行された DB クエリを保存します。クエリログ画面で新しい順に確認できます。',
			),
			array(
				'key'   => 'kaihatsu_room_enable_wp_debug_mode_checks',
				'name'  => 'KAIHATSU_ROOM_ENABLE_WP_DEBUG_MODE_CHECKS',
				'value' => $state['KAIHATSU_ROOM_ENABLE_WP_DEBUG_MODE_CHECKS'],
				'code'  => "define( 'KAIHATSU_ROOM_ENABLE_WP_DEBUG_MODE_CHECKS', " . ( $state['KAIHATSU_ROOM_ENABLE_WP_DEBUG_MODE_CHECKS'] ? 'true' : 'false' ) . ' );',
				'label' => 'enable_wp_debug_mode_checks',
				'desc'  => 'WordPress のデバッグモードチェックを有効にするか設定します。OFF の場合は enable_wp_debug_mode_checks フィルターが false を返します。未定義時は WP_DEBUG が ON のときだけ false になります。',
			),
		);

		self::render_notices();
		?>
		<div class="wrap ddk-wrap">
			<h1>開発室 (kaihatsu-room) 設定</h1>
			<p class="ddk-lead">wp-config.php のデバッグ設定を ON / OFF します。<br>保存した内容は次のリクエストから反映されます。</p>

			<div class="ddk-card ddk-info-card">
				<table class="ddk-info-list">
					<tbody>
						<tr>
							<th scope="row">設定ファイル</th>
							<td><code><?php echo esc_html( '' !== $config_path ? $config_path : '(見つかりません)' ); ?></code>
								<?php if ( '' !== $config_path ) : ?>
									<span class="ddk-badge <?php echo $writable ? 'ddk-badge--ok' : 'ddk-badge--ng'; ?>">
										<?php echo $writable ? '書き込み可' : '書き込み不可'; ?>
									</span>
								<?php endif; ?>
							</td>
						</tr>
						<tr>
							<th scope="row">バックアップ</th>
							<td><code><?php echo esc_html( $backup_path ); ?></code>
								<span class="ddk-muted">（初回保存時に自動作成・Web からアクセス不可）</span>
							</td>
						</tr>
						<tr>
							<th scope="row">PHP 実行設定</th>
							<td><code><?php echo esc_html( $php_ini_state['path'] ); ?></code>
								<span class="ddk-badge <?php echo $php_ini_state['writable'] ? 'ddk-badge--ok' : 'ddk-badge--ng'; ?>">
									<?php echo $php_ini_state['writable'] ? '書き込み可' : '書き込み不可'; ?>
								</span>
								<span class="ddk-muted"><?php echo esc_html( $php_ini_target ); ?> / PHP_SAPI: <code><?php echo esc_html( $php_ini_state['sapi'] ); ?></code></span>
							</td>
						</tr>
						<tr>
							<th scope="row">メールトラップ</th>
							<td><code><?php echo esc_html( MailCapture::get_mail_dir() ); ?></code>
								<span class="ddk-badge <?php echo $capture_enabled ? 'ddk-badge--ok' : 'ddk-badge--ng'; ?>">
									<?php echo $capture_enabled ? 'ON中' : 'OFF中'; ?>
								</span>
							</td>
						</tr>
						<tr>
							<th scope="row">デバッグログ</th>
							<td><code><?php echo esc_html( Storage::get_debug_log_path() ); ?></code></td>
						</tr>
						<tr>
							<th scope="row">クエリログ</th>
							<td><code><?php echo esc_html( Storage::get_query_log_path() ); ?></code></td>
						</tr>
					</tbody>
				</table>
			</div>

			<div class="ddk-card ddk-version-card">
				<h2>バージョン</h2>
				<p>現在のバージョン: <code>v<?php echo esc_html( defined( 'KAIHATSU_ROOM_VERSION' ) ? KAIHATSU_ROOM_VERSION : '' ); ?></code></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-inline-form">
					<input type="hidden" name="action" value="kaihatsu_room_check_version">
					<?php wp_nonce_field( 'kaihatsu_room_check_version', 'kaihatsu_room_version_check_nonce' ); ?>
					<button type="submit" class="button">バージョンをチェック</button>
				</form>
				<p class="description">GitHub Releases の releases.json と互換性を確認します。</p>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-card">
				<input type="hidden" name="action" value="kaihatsu_room_save_settings">
				<?php wp_nonce_field( 'kaihatsu_room_save_settings', 'kaihatsu_room_settings_nonce' ); ?>
				<h2>WordPress設定ファイル</h2>

				<table class="form-table ddk-settings-table" role="presentation">
					<tbody>
					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<th scope="row">
								<label for="ddk-<?php echo esc_attr( $row['key'] ); ?>"><?php echo esc_html( $row['name'] ); ?></label>
								<div class="ddk-setting-label"><?php echo esc_html( $row['label'] ); ?></div>
							</th>
							<td>
								<label class="ddk-switch">
									<input type="checkbox" id="ddk-<?php echo esc_attr( $row['key'] ); ?>" name="<?php echo esc_attr( $row['key'] ); ?>" value="1" <?php checked( $row['value'] ); ?>>
									<span class="ddk-switch__track" aria-hidden="true"></span>
									<span class="ddk-switch__state"><?php echo $row['value'] ? 'ON' : 'OFF'; ?></span>
								</label>
								<p class="description"><?php echo esc_html( $row['desc'] ); ?></p>
								<code class="ddk-setting-code"><?php echo esc_html( $row['code'] ); ?></code>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>

				<p class="submit ddk-submit">
					<button type="submit" class="button">設定を保存</button>
				</p>
			</form>

			<div class="ddk-card">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-mail-capture-form">
					<input type="hidden" name="action" value="kaihatsu_room_save_mail_capture">
					<?php wp_nonce_field( 'kaihatsu_room_save_mail_capture', 'kaihatsu_room_mail_capture_nonce' ); ?>
					<h2>テストメール捕捉設定</h2>
					<label class="ddk-switch">
						<input type="checkbox" id="ddk-mail-capture-enabled" name="mail_capture_enabled" value="1" <?php checked( $capture_enabled ); ?>>
						<span class="ddk-switch__track" aria-hidden="true"></span>
						<span class="ddk-switch__state"><?php echo $capture_enabled ? 'ON' : 'OFF'; ?></span>
					</label>
					<button type="submit" class="button">設定を保存</button>
					<p class="description">ON にすると <code>wp_mail()</code> を横取りして <code>wp-content/kaihatsu-room/email</code> へ .eml ファイルとして保存します。OFF の間は <code>wp_mail()</code> を横取りしません。デフォルトは OFF です。</p>
				</form>
			</div>

			<span id="ddk-test-login-settings"></span>
			<div class="ddk-card">
				<h2>テスト用パスワードログイン</h2>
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

			<span id="ddk-php-ini-settings"></span>
			<div class="ddk-card">
				<h2>PHP 実行設定（.htaccess / .user.ini）</h2>
				<p class="ddk-lead">現在の PHP SAPI（<code><?php echo esc_html( $php_ini_state['sapi'] ); ?></code>）を判定し、<code>php_value</code> が使える Apache mod_php ではルート <code>.htaccess</code>、それ以外（PHP-FPM・CGI など）ではルート <code>.user.ini</code> へ自動的に書き分けます。<br>もう一方のファイルにある当プラグイン管理ブロックは自動的に削除します。<br>既存の WordPress リライト設定などは保持します。</p>
				<p class="description">書き込み先: <code><?php echo esc_html( $php_ini_state['path'] ); ?></code>（<?php echo esc_html( $php_ini_target ); ?>）</p>
				<?php if ( ! $php_ini_state['writable'] ) : ?>
					<div class="notice notice-warning inline"><p><code><?php echo esc_html( $php_ini_state['path'] ); ?></code> に書き込み権限がありません。</p></div>
				<?php endif; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="kaihatsu_room_save_php_ini">
					<?php wp_nonce_field( 'kaihatsu_room_save_php_ini', 'kaihatsu_room_php_ini_nonce' ); ?>

					<table class="form-table ddk-settings-table" role="presentation">
						<tbody>
							<?php foreach ( $php_ini_fields as $name => $field ) : ?>
								<?php
								$php_ini_value = isset( $php_ini_state['values'][ $name ] ) ? $php_ini_state['values'][ $name ] : '';
								$php_ini_type  = isset( $field['type'] ) ? $field['type'] : 'text';
								?>
								<tr>
									<th scope="row">
										<label for="ddk-<?php echo esc_attr( str_replace( '_', '-', $name ) ); ?>"><?php echo esc_html( $name ); ?></label>
										<div class="ddk-setting-label"><?php echo esc_html( $field['label'] ); ?></div>
									</th>
									<td>
										<?php if ( 'select' === $php_ini_type ) : ?>
											<?php
											$php_ini_options = isset( $field['options'] ) ? $field['options'] : array();
											if ( ! isset( $php_ini_options[ $php_ini_value ] ) ) {
												$php_ini_options[ $php_ini_value ] = '現在の値: ' . $php_ini_value;
											}
											?>
											<select class="regular-text" id="ddk-<?php echo esc_attr( str_replace( '_', '-', $name ) ); ?>" name="<?php echo esc_attr( $name ); ?>">
												<?php foreach ( $php_ini_options as $option_value => $option_label ) : ?>
													<option value="<?php echo esc_attr( (string) $option_value ); ?>" <?php selected( $php_ini_value, (string) $option_value ); ?>><?php echo esc_html( $option_label ); ?></option>
												<?php endforeach; ?>
											</select>
										<?php elseif ( 'error_reporting' === $php_ini_type ) : ?>
											<div
												class="ddk-error-reporting-builder"
												id="ddk-error-reporting-builder"
												data-all-mask="<?php echo esc_attr( (string) $error_reporting_all ); ?>"
												data-base-mask="<?php echo esc_attr( (string) $error_reporting_base ); ?>"
											>
												<div class="ddk-error-reporting-row">
													<label for="ddk-error-reporting-preset">プリセット</label>
													<select id="ddk-error-reporting-preset" class="regular-text">
														<?php foreach ( $error_reporting_presets as $preset_key => $preset_data ) : ?>
															<option value="<?php echo esc_attr( $preset_key ); ?>" data-expression="<?php echo esc_attr( $preset_data['expression'] ); ?>" <?php selected( $error_reporting_preset_key, $preset_key ); ?>><?php echo esc_html( $preset_data['label'] ); ?></option>
														<?php endforeach; ?>
														<option value="custom" data-expression="" <?php selected( $error_reporting_preset_key, 'custom' ); ?>>カスタム（式を直接編集）</option>
													</select>
												</div>
												<div class="ddk-error-reporting-row">
													<label for="ddk-error-reporting">式</label>
													<input type="text" class="large-text code" id="ddk-error-reporting" name="error_reporting" value="<?php echo esc_attr( $error_reporting_expression ); ?>" aria-describedby="ddk-error-reporting-error">
												</div>
												<p class="ddk-error-reporting-computed">
													計算結果: <code id="ddk-error-reporting-int"><?php echo esc_html( (string) ( $error_reporting_mask & $error_reporting_all ) ); ?></code>
													PHPコード: <code id="ddk-error-reporting-code"><?php echo esc_html( 'error_reporting(' . $error_reporting_expression . ');' ); ?></code>
												</p>
												<p class="ddk-error-reporting-error" id="ddk-error-reporting-error" role="alert"></p>
												<fieldset class="ddk-fieldset ddk-error-reporting-constants">
													<legend>エラー定数（チェックで式を自動作成）</legend>
													<div class="ddk-error-constants-grid">
														<?php foreach ( $error_reporting_constants as $constant_name => $constant_data ) : ?>
															<?php
															$constant_value     = (int) $constant_data['value'];
															$constant_available = ( ( $constant_value & $error_reporting_all ) === $constant_value );
															$constant_checked   = $constant_available && ( ( $error_reporting_mask & $constant_value ) === $constant_value );
															?>
															<label class="ddk-error-constant<?php echo $constant_available ? '' : ' is-disabled'; ?>">
																<input type="checkbox" class="ddk-error-reporting-constant" data-name="<?php echo esc_attr( $constant_name ); ?>" value="<?php echo esc_attr( (string) $constant_value ); ?>" <?php checked( $constant_checked ); ?> <?php disabled( ! $constant_available ); ?>>
																<span class="ddk-error-constant__name"><?php echo esc_html( $constant_name . '（' . $constant_value . '）' ); ?></span>
																<span class="ddk-error-constant__desc" title="<?php echo esc_attr( $constant_data['desc'] ); ?>"><?php echo esc_html( $constant_data['desc'] ); ?></span>
															</label>
														<?php endforeach; ?>
													</div>
												</fieldset>
												<div class="ddk-error-operators" role="group" aria-label="演算子">
													<span class="ddk-error-operators__label">演算子:</span>
													<?php
													$error_reporting_operators = array(
														'&' => 'AND',
														'|' => 'OR',
														'^' => 'XOR',
														'~' => 'NOT',
														'(' => '開き括弧',
														')' => '閉じ括弧',
													);
													?>
													<?php foreach ( $error_reporting_operators as $operator => $operator_label ) : ?>
														<button type="button" class="button ddk-error-operator" data-operator="<?php echo esc_attr( $operator ); ?>" title="<?php echo esc_attr( $operator_label ); ?>"><?php echo esc_html( $operator . ' ' . $operator_label ); ?></button>
													<?php endforeach; ?>
												</div>
											</div>
										<?php else : ?>
											<input type="text" class="regular-text" id="ddk-<?php echo esc_attr( str_replace( '_', '-', $name ) ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $php_ini_value ); ?>" placeholder="<?php echo esc_attr( isset( $field['placeholder'] ) ? $field['placeholder'] : '' ); ?>">
										<?php endif; ?>
										<p class="description"><?php echo wp_kses_post( $field['desc'] ); ?></p>
										<code class="ddk-setting-code"><?php echo esc_html( PhpIni::directive_line( $name, $php_ini_value, $php_ini_state['target'] ) ); ?></code>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>

					<p class="description">
						現在の PHP 実行時設定:
						<?php
						$effective_parts = array();
						foreach ( $php_ini_state['effective'] as $name => $value ) {
							$effective_parts[] = '<code>' . esc_html( $name . ' = ' . $value ) . '</code>';
						}
						echo implode( ' / ', $effective_parts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
						?>
						。<code>.user.ini</code> の変更は <code>user_ini.cache_ttl</code>（既定 300 秒）後に反映される場合があります。
					</p>

					<p class="submit ddk-submit">
						<button type="submit" class="button">PHP 実行設定を保存</button>
					</p>
				</form>
			</div>

			<div class="ddk-card">
				<h2>クリーン</h2>
				<p class="ddk-lead">設定ファイルの復旧と <code>wp-content/kaihatsu-room</code> データディレクトリのクリーンを行います。<br><code>wp-config.php</code> は初回保存時のバックアップがあれば復元してバックアップファイルを削除し、バックアップが無い場合はプラグインの管理ブロックを削除します。<br><code>.htaccess</code> / <code>.user.ini</code> は当プラグインの管理ブロックのみを削除します（WordPress のリライト設定など他の記述は保持）。<br>データディレクトリのクリーンは保護ファイル（<code>.htaccess</code> / <code>index.php</code>）を残し、ログ・メールトラップ・設定バックアップ・バックアップ・DBダンプを削除します。</p>
				<div class="ddk-revert-actions">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm('wp-config.php を復旧しますか？');">
						<input type="hidden" name="action" value="kaihatsu_room_restore_wp_config">
						<?php wp_nonce_field( 'kaihatsu_room_restore_wp_config', 'kaihatsu_room_restore_wp_config_nonce' ); ?>
						<button type="submit" class="button">wp-config.php を復旧</button>
					</form>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm('.htaccess の当プラグイン管理ブロックを削除して復旧しますか？');">
						<input type="hidden" name="action" value="kaihatsu_room_restore_php_ini">
						<input type="hidden" name="php_ini_target" value="htaccess">
						<?php wp_nonce_field( 'kaihatsu_room_restore_php_ini', 'kaihatsu_room_restore_php_ini_nonce' ); ?>
						<button type="submit" class="button">.htaccess を復旧</button>
					</form>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm('.user.ini の当プラグイン管理ブロックを削除して復旧しますか？');">
						<input type="hidden" name="action" value="kaihatsu_room_restore_php_ini">
						<input type="hidden" name="php_ini_target" value="user_ini">
						<?php wp_nonce_field( 'kaihatsu_room_restore_php_ini', 'kaihatsu_room_restore_php_ini_nonce' ); ?>
						<button type="submit" class="button">.user.ini を復旧</button>
					</form>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-clean-form" onsubmit="return window.confirm('wp-content/kaihatsu-room 内のログ・メールトラップ・設定バックアップ・バックアップ・DBダンプをすべて削除します。よろしいですか？');">
						<input type="hidden" name="action" value="kaihatsu_room_clean_data_dir">
						<?php wp_nonce_field( 'kaihatsu_room_clean_data_dir', 'kaihatsu_room_clean_data_nonce' ); ?>
						<button type="submit" class="button ddk-button-danger">wp-content/kaihatsu-room をクリーン</button>
					</form>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm('wp-config.php / .htaccess / .user.ini を復旧し、wp-content/kaihatsu-room 内のログ・メールトラップ・設定バックアップ・バックアップ・DBダンプをすべて削除します。よろしいですか？');">
						<input type="hidden" name="action" value="kaihatsu_room_run_all_cleanup">
						<?php wp_nonce_field( 'kaihatsu_room_run_all_cleanup', 'kaihatsu_room_all_cleanup_nonce' ); ?>
						<button type="submit" class="button ddk-button-danger">復旧とクリーンのすべてを実行</button>
					</form>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm('無害化ルールを現在のデフォルトに戻しますか？');">
						<input type="hidden" name="action" value="kaihatsu_room_reset_anonymize_rules">
						<?php wp_nonce_field( 'kaihatsu_room_reset_anonymize_rules', 'kaihatsu_room_anonymize_reset_nonce' ); ?>
						<button type="submit" class="button ddk-button-danger">無害化ルールをデフォルトに戻す</button>
					</form>
				</div>
			</div>

			<?php
			global $wpdb;
			$server_software   = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '';
			$db_server_version = method_exists( $wpdb, 'db_server_info' ) ? $wpdb->db_server_info() : $wpdb->db_version();
			if ( ! is_string( $db_server_version ) || '' === $db_server_version ) {
				$db_server_version = (string) $wpdb->db_version();
			}
			$environment_rows = array(
				'PHP バージョン'              => PHP_VERSION,
				'PHP SAPI'               => PHP_SAPI,
				'サーバーソフトウェア'             => '' !== $server_software ? $server_software : '(不明)',
				'OS'                     => PHP_OS_FAMILY . ' (' . PHP_OS . ')',
				'WordPress バージョン'        => get_bloginfo( 'version' ),
				'DB サーバーバージョン'           => '' !== $db_server_version ? $db_server_version : '(不明)',
				'DB 名'                   => (string) $wpdb->dbname,
				'テーブルプレフィックス'            => (string) $wpdb->prefix,
				'DB 文字コード / 照合順序'        => (string) $wpdb->charset . ' / ' . (string) $wpdb->collate,
				'memory_limit'           => (string) ini_get( 'memory_limit' ),
				'post_max_size'          => (string) ini_get( 'post_max_size' ),
				'upload_max_filesize'    => (string) ini_get( 'upload_max_filesize' ),
				'max_execution_time'     => (string) ini_get( 'max_execution_time' ),
				'max_input_time'         => (string) ini_get( 'max_input_time' ),
				'error_reporting'        => (string) ini_get( 'error_reporting' ),
				'display_errors'         => (string) ini_get( 'display_errors' ),
				'display_startup_errors' => (string) ini_get( 'display_startup_errors' ),
				'log_errors'             => (string) ini_get( 'log_errors' ),
			);
			?>
			<div class="ddk-card">
				<h2>環境情報</h2>
				<table class="ddk-info-list">
					<tbody>
						<?php foreach ( $environment_rows as $label => $value ) : ?>
							<tr>
								<th scope="row"><?php echo esc_html( $label ); ?></th>
								<td><code><?php echo esc_html( $value ); ?></code></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</div>
		<?php
	}

	/**
	 * Handle save mail capture.
	 *
	 * @return mixed
	 */
	public static function handle_save_mail_capture() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_save_mail_capture', 'kaihatsu_room_mail_capture_nonce' );

		MailCapture::set_enabled( ! empty( $_POST['mail_capture_enabled'] ) );
		self::redirect( 'kaihatsu-room', array( 'ddk_notice' => 'mail_capture_saved' ) );
	}

	/**
	 * Handle save test login.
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
			self::redirect( 'kaihatsu-room', array( 'ddk_error' => 1 ) );
		}
		self::redirect( 'kaihatsu-room', array( 'ddk_notice' => 'test_login_saved' ) );
	}
}
