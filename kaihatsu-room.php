<?php
/**
 * Plugin Name: 開発室 (kaihatsu-room)
 * Description: wp-env を使った開発向けのデバッグ支援プラグイン。wp-config.php のデバッグ設定の切り替えと復旧、.htaccess / .user.ini への PHP 実行設定（memory_limit, post_max_size, upload_max_filesize, max_execution_time, max_input_time）の自動書き分けと復旧、wp_mail() の捕捉と EML ファイル保存（捕捉設定はデフォルト OFF・開発室設定画面で切替）、選択ユーザーを平文テスト用パスワードでログインさせるログインフィルター（デフォルト OFF）、デバッグログ・クエリログの閲覧、ディレクトリの ZIP バックアップ（.zipignore・アップロード上書き・解凍・ローカル zip コマンド表示）、テーブル構造／データを個別選択できる DB ダンプと情報スキーマ統計、個人情報・Email の無害化とリストア前バックアップ付き DB リストア、設定ファイル復旧とデータディレクトリのクリーン（一括実行を含む）を提供します。
 * Version: 1.1.2
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: aozora0000<aozora0000@gmail.com>
 * Text Domain: kaihatsu-room
 * Update URI: https://github.com/aozora0000/kaihatsu-room
 *
 * @package KaihatsuRoom
 */

use KaihatsuRoom\Autoloader;
use KaihatsuRoom\Admin\Admin;
use KaihatsuRoom\Mail\MailCapture;
use KaihatsuRoom\Config\PhpIni;
use KaihatsuRoom\Log\QueryLogger;
use KaihatsuRoom\Support\Storage;
use KaihatsuRoom\Auth\TestLogin;
use KaihatsuRoom\Update\Updater;
use KaihatsuRoom\Config\WpConfig;

defined( 'ABSPATH' ) || exit;

define( 'KAIHATSU_ROOM_VERSION', '1.1.2' );
define( 'KAIHATSU_ROOM_FILE', __FILE__ );
define( 'KAIHATSU_ROOM_DIR', plugin_dir_path( __FILE__ ) );
define( 'KAIHATSU_ROOM_URL', plugin_dir_url( __FILE__ ) );

require_once KAIHATSU_ROOM_DIR . 'src/Autoloader.php';
Autoloader::register();

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command( 'kaihatsu-room', 'KaihatsuRoom\\Cli\\Cli' );
}

register_activation_hook(
	__FILE__,
	static function () {
		Storage::ensure_dir();
		MailCapture::ensure_mail_dir();
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		WpConfig::restore();
		PhpIni::restore( 'all' );
		TestLogin::disable();
	}
);

add_filter(
	'enable_wp_debug_mode_checks',
	static function () {
		if ( defined( 'KAIHATSU_ROOM_ENABLE_WP_DEBUG_MODE_CHECKS' ) ) {
			return (bool) KAIHATSU_ROOM_ENABLE_WP_DEBUG_MODE_CHECKS;
		}
		return ! ( defined( 'WP_DEBUG' ) && WP_DEBUG );
	}
);

MailCapture::init();
QueryLogger::init();
TestLogin::init();
Updater::init();

if ( is_admin() ) {
	Admin::init();
}
