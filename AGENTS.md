# AGENTS.md

## プロジェクト概要

このリポジトリは **WordPress プラグイン開発プロジェクト** です。
`@wordpress/env`（wp-env）を使ったローカル開発環境で、WordPress のデバッグ・開発を支援するプラグイン **開発室 (kaihatsu-room)** を開発しています。

- プラグイン本体: リポジトリルート（`kaihatsu-room.php` / `uninstall.php` / `src/` / `assets/` / `bin/`）
- wp-env 設定: `.wp-env.json`（`plugins: ["."]` でリポジトリルートを `wp-content/plugins/kaihatsu-room` としてマウントし、プラグインを自動有効化）
- 実行環境: http://localhost:8888 （管理画面は `admin` / `password`）
- 開発・検証専用であり、本番環境での利用は想定していません。

## 低トークン・開発効率ルール

- 思考と出力の簡潔化: 前置き、謝罪、長文の解説は省略し、結論・調査結果・コード変更のみを簡潔に出力すること。
- 調査と実装の分離: 未知のWordPress関数を扱う際は、推測でコードを書かず、先に関数の公開APIを確認してから実装すること。
- 差分最小化: 既存ファイルを編集する際は、ファイル全体の書き換えを避け、変更が必要な関数・モジュール単位で最小限のパッチを適用すること。

## Git Commit Rules

AIエージェントは `git commit` を実行する際、以下のスコープ制限とメッセージ規約を厳守すること。

### 1. スコープの原則（1コミット = 1目的）
* **単一責任**：1つのコミットには1つの論理的な変更（機能追加・バグ修正・リファクタのいずれか1つ）のみを含める。
* **無関係な変更の混在禁止**：機能変更にフォーマット修正、無関係なリファクタ、依存更新を混ぜない。
* **分割基準**：要約を「〜と〜（and）」で繋ぎたくなった場合や、変更目的が複数ある場合は必ずコミットを分割する。
* **最小差分**：目的達成に必要な最小限のファイル・行のみを変更し、ビルドとテストが通る単位で確定する。

### 2. コミットメッセージの原則（WhatではなくWhy）
* **diffの言い換え禁止**：コードを見れば分かる変更内容（What）や実装手順（How）は書かない。
* **背景・動機（Why）の必須化**：なぜこの変更が必要だったのか（課題・制約・不具合の根本原因・仕様変更の経緯）を必ず記載する。
* **Why not の分離**：「なぜ別案を採らなかったか」は該当箇所のコードコメントに残し、コミットメッセージには変更の決定理由を書く。

### 3. フォーマット
```text
<type>(<scope>): <変更の要約（体言止め・50文字以内）>

Why:
- <変更が必要になった背景・課題・トリガー>
- <この変更によって解決すること>
```

* **type**：`feat` / `fix` / `refactor` / `perf` / `sec` / `test` / `docs` / `chore`
* **scope**：変更対象のモジュールや機能名（任意）

### 4. 記述例
* **NG**：`fix(auth): トークン検証の条件を修正`（diffを見れば分かる）
* **OK**：
  ```text
  fix(auth): 期限切れリフレッシュトークンの無限リトライを防止

  Why:
  - 期限切れ時に401ではなく500を返しており、クライアントが再試行ループに陥っていたため
  ```

### 5. エージェント実行手順（コミット前必須）
1. コミット前に必ず `git status` と `git diff --cached` を確認し、目的外のファイルや整形差分が混ざっていないか検証する。
2. 複数目的の変更がステージされている場合は、`git reset` と `git add -p`（またはファイル単位の `git add`）で論理単位ごとに分割して複数回コミットする。
3. 1行目と `Why:` だけを読んで、コードを見なくても変更の妥当性が説明できる状態になってから `git commit` を実行する。
4. コミット実行後、各markdownの更新が必要な場合更新をする事。

### 主な機能

1. `wp-config.php` のデバッグ設定（`WP_DEBUG`, `WP_DEBUG_DISPLAY`, `display_errors`, `WP_DEBUG_LOG`, `SAVEQUERIES`）を管理画面から ON/OFF。設定画面から PHP 実行設定（`memory_limit`, `post_max_size`, `upload_max_filesize`, `max_execution_time`, `max_input_time`, `display_errors`, `display_startup_errors`, `log_errors`）も設定可能で、Apache mod_php は `.htaccess` の `php_value`、それ以外の SAPI（PHP-FPM・CGI など）は `.user.ini` へ自動で書き分ける。別ページ「エラー報告設定」で `error_reporting` をエラー定数・演算子・6プリセット・チェックボックスから設定し、`wp_options`（`kaihatsu_room_error_reporting`）へ整数ビットマスクで保存して WordPress 初期化後に実行時適用する。設定画面の「クリーン」セクションから `wp-config.php`（バックアップがあれば復元してバックアップ削除、無ければ管理ブロック削除）、`.htaccess`、`.user.ini`（管理ブロックのみ削除）の個別復旧、`wp-content/kaihatsu-room` 内の生成物のクリーン（`.htaccess` / `index.php` は保持）、および復旧とクリーンをまとめて実行する「復旧とクリーンのすべてを実行」が可能。設定画面の一番下に PHP バージョン / PHP SAPI / サーバーソフトウェア / OS / WordPress バージョン / DB サーバーバージョン / DB 名 / テーブルプレフィックス / 文字コード・照合順序 / 主要 PHP 実行設定を「環境情報」として表示
2. `pre_wp_mail` でメール送信を捕捉し、送信せず `wp-content/kaihatsu-room/email/` へ `.eml` ファイルとして保存（DB には保存しない）・管理画面で閲覧（一覧は古い順に逆順表示）・`.eml` ダウンロード。捕捉設定（`kaihatsu_room_mail_capture_enabled`）はデフォルト OFF で、開発室設定画面の「メールトラップ設定」スイッチから ON/OFF 可能（OFF 時は横取りせず、メールトラップ画面のテストメールボタンも無効）。設定画面のメールトラップ横に ON中 / OFF中 を表示
3. `WP_DEBUG_LOG`（保存先 `wp-content/kaihatsu-room/debug.log`）の内容を新しい順に表示し、AJAX で自動更新（既定 10 秒、5 / 10 / 30 / 60 秒）・ダウンロード・クリア・`テストログを出力` ボタン。ログ表示は横幅いっぱい
4. `SAVEQUERIES` のクエリログを JSONL で記録し、新しい順に表示・手動更新・クリア（自動更新なし）
5. 指定したディレクトリ（複数可）の ZIP バックアップ作成・ダウンロード・解凍・削除。作成と解凍は PHP CLI ワーカー（`bin/backup-worker.php`）をコマンド経由で実行。対象ディレクトリは **`wp-content` 以下のみ**（`wp-content/kaihatsu-room` は除外）で、検索可能なタグ形式（Select2 風）で選択でき、未設定時のデフォルトは現在適用中のテーマディレクトリ。バックアップ作成時は保存済みディレクトリをチェックボックスで個別選択し、**選択した各ディレクトリごとに個別の ZIP を作成（1 つの ZIP にまとめない）**。アーカイブ名が空欄なら各 ZIP は `backup-日時-ディレクトリ名`、複数選択時に名前を入力した場合は `名前-ディレクトリ名`。対象ディレクトリと各サブディレクトリの `.zipignore`（gitignore 風: コメント・否定 `!`・`/` アンカー・末尾 `/` ディレクトリ限定・`*`/`?`/`**`・後勝ち）に従って ZIP からファイルを除外し、ローカルの `zip` コマンドにも `-x` 引数として除外パターンを付与（`!` 否定はコマンドでは無視）。解凍先の既定値はメタ情報から判定した元ディレクトリ（複数ディレクトリなら WordPress ルート）で、元ディレクトリへ展開する場合は確認ダイアログ後に上書きを許可。保存済みバックアップ項目から ZIP をアップロードして上書き＋同じ解凍先へ展開可能。ZIP 内のパスは `wp-content` からの相対ではなく、対象ディレクトリの中身をそのままルートに格納（例: `wp-content/themes/ipsum` → `style.css`, `assets/...`、`ipsum/` は入らない）。ローカルで同じ構成のバックアップを取る `zip` コマンド（例: `cd 'wp-content/themes/ipsum' && zip -r "$PWD/backup.zip" .`）と、同じ展開をする `unzip` コマンド（例: `cd 'wp-content/themes/ipsum' && unzip -o "$PWD/backup.zip"`）も表示
6. DB ダンプ: テーブルごとに構造（`CREATE TABLE`）とデータ（`INSERT`）を別チェックで選択。`information_schema.TABLES` の推定行数・予想サイズを表示し、テーブル一覧は `<table>` で表示。SQL を `ZipStream` で `wp-content/kaihatsu-room/dbdump/` に ZIP 保存（`dump-{データベース名}-日時.zip` / `.sql`）し、保存済みダンプ一覧からダウンロード・削除・SQL チェックのみ（テーブル変更なし）・リストアが可能。作成ボタン横の「個人情報・メールアドレスを無害化」チェック（デフォルト OFF）で文字列データのメール・電話・IPv4・郵便番号を同じ長さの `x` / `0` に置換。DB画面の「無害化ルール設定」でフック名 / フックパターン / 置換パターン / 置換データ / ランダムを編集でき、ランダム ON 時は置換データ欄を無効化して数字・大文字・小文字の文字種と長さを保つランダム置換を行う（置換データは使用しない）。「無害化ルールをデフォルトに戻す」は開発室設定画面の「クリーン」欄に赤枠ボタンとして配置し、初期ルールに復元する
7. DB リストア: 保存済みダンプの「SQL をチェック（実行しない）」または「このダンプからリストア」、`.sql` / `.zip`（`.sql` 1 つ）のアップロードで、静的監査とスクラッチテーブルでの実行検証に合格した場合だけ、対象テーブルを削除してインポート。各リストア操作の確認チェック横に「個人情報・メールアドレスを無害化」チェック（デフォルト OFF）があり、ON なら SQL の文字列リテラルを無害化してから検証・インポートする。検証合格後、削除・インポート前に全テーブルのリストア前バックアップを `wp-content/kaihatsu-room/dbdump/pre-restore-日時.zip` として自動作成し、作成失敗時はリストアを中止する。チェックのみの操作はテーブルを変更しない。検証失敗時は元テーブルを変更せずバックアップも作成しない。プラグイン独自のファイルサイズ上限は設けず、PHP の `upload_max_filesize` / `post_max_size` に従う
8. テスト用パスワードログイン: 開発室設定画面の「テスト用パスワードログイン」で、ログインフィルターの動作（デフォルト OFF）、平文テスト用パスワード、テスト用パスワードでログイン可能なユーザーを設定。テスト用パスワードが空の場合はログインフィルターを ON にできない（サーバー・JS の両方で拒否）。`WP_DEBUG` が有効かつ動作設定 ON のときだけ `authenticate` フィルター（優先度 30）が動作し、選択ユーザーをログイン名またはメールアドレス + テスト用パスワードで認証して `WP_User` を返す。通常のパスワードログインは維持。動作中は管理画面の左メニューを赤色にし、右上ユーザー名横に「簡易ログインモード中」を表示。ログイン成功時は日時・ユーザー名・IP を `wp-content/kaihatsu-room/login.log` へ JSONL 記録し、専用ページ「ログイン」（`kaihatsu-room-test-login-log`）で閲覧・クリアできる。時間制限（秒数、デフォルト 3600 秒）と最終変更日時を保存し、経過後にアクセスすると自動で OFF になる

詳細な仕様・セットアップ手順は `README.md` を参照してください。

## よく使うコマンド

```bash
npm install            # 依存関係のインストール
npm start              # wp-env 起動
npm run stop           # wp-env 停止
npm run destroy        # wp-env 環境の破棄
npm run zip            # .zipignore を反映した配布用 kaihatsu-room.zip を作成
npm run version:sync   # package.json の version を正として全バージョン表記を同期
npm run version:check  # バージョン表記の一致を検証

# WP-CLI の実行例
npx wp-env run cli wp plugin list
npx wp-env run cli wp eval 'wp_mail( "test@example.com", "Test", "Body" );'

# バックアップ（CLI）
npx wp-env run cli wp kaihatsu-room backup wp-content/uploads --name=uploads-backup
npx wp-env run cli wp kaihatsu-room backups
npx wp-env run cli wp kaihatsu-room extract uploads-backup.zip --overwrite
npx wp-env run cli wp kaihatsu-room extract uploads-backup.zip --dest=wp-content/restore/uploads-backup

# 静的解析・バージョン互換チェック
composer install
composer lint
composer lint:strict
composer lint:compat

# PHPUnit（隔離テスト環境 port 8889）
npm run test
npm run test:unit
npm run test:functional
npm run test:env:start
npm run test:env:stop
npm run test:env:destroy
```

## ファイル構成

```text
.
├── kaihatsu-room.php              # プラグイン本体・初期化・フック登録
├── uninstall.php                  # アンインストール時の後始末
├── .github/
│   └── workflows/
│       └── release.yml            # GitHub Actions: .zipignore 反映 ZIP の artifact / Release 添付
├── .wp-env.json                   # 開発用 wp-env 設定（ルートをプラグインとしてマウント）
├── .wp-env.test.json              # テスト用 wp-env 設定（port 8889・隔離 DB）
├── composer.json / composer.lock  # phpcs / WPCS / PHPCompatibilityWP / PHPUnit
├── phpcs.xml.dist                 # WPCS + PHPCompatibilityWP 設定
├── phpcs-compat.xml.dist          # バージョン互換チェック専用設定
├── phpunit.xml.dist               # PHPUnit 設定（unit / functional スイート）
├── package.json
├── releases.json                  # GitHub Releases 自動更新用マニフェスト
├── LICENSE                        # GPL-2.0-or-later
├── AGENTS.md
├── README.md
├── bin/
│   └── backup-worker.php          # ZIP 作成・解凍用の PHP CLI ワーカー
├── scripts/
│   ├── sync-version.mjs           # package.json の version を正として各バージョン表記を同期
│   └── update-releases.mjs        # releases.json の検証・更新
├── src/
│   ├── Autoloader.php             # PSR-4 オートローダー（KaihatsuRoom\）
│   ├── Admin/
│   │   ├── Admin.php              # メニュー・フック登録・共通ヘルパー
│   │   ├── Pages/
│   │   │   ├── SettingsPage.php   # 設定画面・設定/復旧/バージョンチェック処理
│   │   │   ├── MailsPage.php      # メールトラップ画面・処理
│   │   │   ├── DebugLogPage.php   # デバッグログ画面・処理
│   │   │   ├── QueryLogPage.php   # クエリログ画面・処理
│   │   │   ├── LoginLogPage.php   # ログイン履歴画面・処理
│   │   │   ├── BackupsPage.php    # バックアップ画面・処理
│   │   │   └── DbPage.php         # DBダンプ・リストア画面・処理
│   │   └── Ajax/
│   │       ├── DebugLogAjax.php   # デバッグログ AJAX
│   │       └── QueryLogAjax.php   # クエリログ AJAX
│   ├── Auth/
│   │   └── TestLogin.php          # テスト用パスワードによるログイン上書きフィルター
│   ├── Backup/
│   │   └── Backup.php             # ZIP バックアップ作成・一覧・解凍・アップロード上書き・削除
│   ├── Cli/
│   │   └── Cli.php                # WP-CLI コマンド（wp kaihatsu-room）
│   ├── Config/
│   │   ├── PhpIni.php             # .htaccess / .user.ini の PHP 実行設定を SAPI で書き分け
│   │   └── WpConfig.php           # wp-config.php のトークン解析・安全な書き換え・復旧
│   ├── Database/
│   │   ├── DbAnonymizer.php       # DB ダンプ・リストア用の個人情報・Email 無害化
│   │   ├── DbDump.php             # DB ダンプ生成・統計取得・dbdump 保存・一覧・ダウンロード
│   │   └── DbRestore.php          # DB リストアの SQL 監査・スクラッチ検証・事前バックアップ・インポート
│   ├── Log/
│   │   └── QueryLogger.php        # クエリログの記録・読み取り
│   ├── Mail/
│   │   └── MailCapture.php        # メール捕捉（EML ファイル保存・解析）
│   ├── Support/
│   │   ├── Storage.php            # 保護ディレクトリ、ログ・メールパス、tail 読み込み
│   │   ├── ZipIgnore.php          # .zipignore（gitignore 風）マッチャー
│   │   ├── ZipReader.php          # 純 PHP の ZIP リーダー（ZipArchive/Phar 不要）
│   │   └── ZipStream.php          # 一時ファイルなしのストリーミング ZIP ライター
│   └── Update/
│       ├── PackageVerifier.php    # 配布 ZIP の URL/チェックサム/内容検証
│       ├── ReleaseRepository.php  # releases.json 取得・キャッシュ・スキーマ検証
│       ├── ReleaseResolver.php    # PHP/WordPress 互換性を考慮した最新版選択
│       └── Updater.php            # WordPress 更新フック・ダウンロード・展開統合
├── assets/
│   ├── admin.css
│   └── admin.js                   # 自動更新、スイッチ表示、Select2 風 UI、解凍/アップロード確認
└── tests/
    ├── bootstrap.php              # WordPress テストスイート用ブートストラップ
    ├── Unit/ReleaseResolverTest.php
    ├── Unit/ZipIgnoreTest.php     # .zipignore マッチングの Unit テスト
    ├── Unit/ZipStreamTest.php     # WordPress 非依存の Unit テスト
    └── Functional/                # WordPress 統合の Functional テスト
        ├── AdminPagesTest.php
        ├── BackupTest.php
        ├── DatabaseDumpTest.php
        ├── DbAnonymizerTest.php
        ├── DbRestoreTest.php
        ├── MailCaptureTest.php
        ├── PackageVerifierTest.php
        ├── PhpIniTest.php
        ├── PluginTest.php
        ├── QueryLoggerTest.php
        ├── ReleaseRepositoryTest.php
        ├── StorageTest.php
        ├── TestLoginTest.php
        ├── UpdaterTest.php
        └── WpConfigTest.php
```

## 開発時のルール

- クラスは PSR-4（ルート名前空間 `KaihatsuRoom\` を `src/` に対応させ、目的ごとのサブ名前空間 `KaihatsuRoom\Admin` / `KaihatsuRoom\Admin\Pages` / `KaihatsuRoom\Admin\Ajax` / `KaihatsuRoom\Auth` / `KaihatsuRoom\Backup` / `KaihatsuRoom\Cli` / `KaihatsuRoom\Config` / `KaihatsuRoom\Database` / `KaihatsuRoom\Log` / `KaihatsuRoom\Mail` / `KaihatsuRoom\Support` / `KaihatsuRoom\Update` に配置する。クラス名に `DevDebug` プレフィックスは付けない）に従い、`src/Autoloader.php` で読み込む。新しいクラスも同じ規則で追加する。
- **必須**: PHP は 7.4〜8.5 のすべてのバージョンで動作し、Deprecated / Warning / Notice / Strict Standards を一切出さないコードで作る。PHP 7.4 未満または 8.5 超の構文・API を使わず、非正規キャスト `(integer)` 等、暗黙 nullable、`str_getcsv()` の `$escape` 省略、非推奨 mysqli/SPL/Reflection 関数なども禁止する。`phpcs.xml.dist` / `phpcs-compat.xml.dist` の `testVersion` は `7.4-8.5` を維持し、`composer lint:compat`、利用可能な PHP バージョンでの `php -l`、PHP 8.5 の `error_reporting(E_ALL)` での実行確認を必須とする。テストや実行時に Deprecated / Warning を許容する実装・抑制でごまかさない。
- 定数は `KAIHATSU_ROOM_*`、メインファイルは `kaihatsu-room.php`、テキストドメイン・スラッグ・オプション・フック・nonce は `kaihatsu-room` / `kaihatsu_room` を使う。
- WordPress のコーディング規約に従い、出力はエスケープ、DB 操作は `$wpdb` のプレースホルダーを使う。
- 管理画面の操作には capability（`manage_options`）と nonce チェックを必ず入れる。
- `wp-config.php` の書き換えはコメントを壊さないよう PHP トークナイザー方式を維持し、保存前に構文検証する。旧 `Dev Debug Kit` マーカーは互換のため読み込みのみ対応する。
- ログ・メールトラップ・バックアップを置く `wp-content/kaihatsu-room/` は Web からアクセス不可（`.htaccess`）を維持する。バックアップ対象は `wp-content` 以下のみに限定し（`normalize_dir()` で検証）、候補一覧も `wp-content` 以下のみ列挙する。`wp-content/kaihatsu-room` は対象外・自動除外する。
- メールトラップは DB テーブルへ保存せず、`wp-content/kaihatsu-room/email/` に `mail-日時-ランダム.eml` として保存する。管理画面表示・一覧・ダウンロードは `.eml` を解析して行い、ファイル名は `MailCapture::sanitize_id()` / `get_mail_path()` でメールディレクトリ内に限定する。旧 DB テーブルは作成しない（uninstall.php では旧テーブルを掃除する）。捕捉はデフォルト OFF（オプション `kaihatsu_room_mail_capture_enabled`）で、開発室設定画面の設定フォーム（`manage_options` + nonce）から ON/OFF し、OFF 時は `pre_wp_mail` で横取りせずテストメール送信も拒否する。設定画面のメールトラップ横に ON中 / OFF中 を表示する。
- ログディレクトリや `wp-config.php` へアクセスする処理では、パスや権限チェックを省略しない。
- データディレクトリのクリーン処理（`Storage::clean_dir()`）は `wp-content/kaihatsu-room` 直下の `.htaccess` と `index.php` を残し、それ以外のログ・`email/`・設定バックアップ・`backups/`・`dbdump/` を再帰削除する。管理画面のボタンは確認ダイアログ付き・POST・capability と nonce 検証を必須にする。
- 設定ファイルの復旧（設定画面の「クリーン」セクション）: `WpConfig::restore()` は `wp-config.backup.php` があれば復元してバックアップを削除し、無ければ新旧管理ブロックを削除する。`PhpIni::restore()` は `.htaccess` / `.user.ini` の管理ブロックのみを削除し、空になったファイルは削除する。いずれも atomic 書き換えと capability + nonce 検証を行う。「復旧とクリーンのすべてを実行」（`handle_run_all_cleanup`、nonce `kaihatsu_room_run_all_cleanup`）は `WpConfig::restore()` → `PhpIni::restore('all')` → `Storage::clean_dir()` の順で実行し、`ddk_config_noop` は復旧対象なしとして続行、その他のエラーは収集して報告する。
- ZIP バックアップの解凍先は WordPress ルート内かつデータディレクトリ外に限定し、ZIP 内の `..` や絶対パスなどの危険なエントリを拒否する。ZIP の作成・解凍は `bin/backup-worker.php` を `proc_open` で呼び出す経路を維持する（Web コンテナでは `PHP_BINARY` が空のため `PHP_BINDIR/php` へフォールバックする）。
- ZIP の作成・読み込みは純 PHP の `ZipStream` / `ZipReader` で行い、`ZipArchive` や `Phar` に依存しない。読み込みでは CRC・展開後サイズ・暗号化・シンボリックリンク・未対応圧縮方式を検証する。
- ZIP 作成時は各対象ディレクトリの `ZipIgnore` を使い、ルート・サブディレクトリの `.zipignore` を gitignore 風（コメント、`!` 否定、末尾 `/` ディレクトリ限定、先頭/内部 `/` アンカー、任意階層の basename 一致、`*`/`?`/`**`、後勝ち）で評価して対象外ファイルを除外する。`.zipignore` 自体は明示的に除外されない限り含める。ローカルの `zip` コマンドには `ZipIgnore::get_exclude_patterns()` から `-x` 引数を自動付与する（`!` 否定ルールは `zip -x` で表現できないため除外パターンに含めない）。
- 管理画面と WP-CLI のバックアップ作成は選択されたディレクトリごとに個別の ZIP を作成する（`Backup::create_individual_archives()` / `archive_name_for_directory()`。複数選択時も 1 つの ZIP にまとめない）。各 ZIP のエントリは対象ディレクトリの中身をルートに置く（`wp-content/themes/ipsum` → `style.css`, `assets/...`）。低レベルの `Backup::create_archive()` は複数ディレクトリの結合アーカイブも生成可能だが、画面・CLI からは単一ディレクトリずつ作成する。旧形式（ルート相対 `wp-content/...`、複数結合、以前の basename 形式）の既存バックアップは展開・アップロード検証で互換対応を維持する。ローカル実行用 `zip` コマンドは `cd <対象ディレクトリ> && zip -r "$PWD/<archive>" .`、`unzip` コマンドは `cd <対象ディレクトリ> && unzip -o "$PWD/<archive>"` を表示する（複数対象・ルートは WordPress ルートで `unzip -o "$PWD/<archive>"`）。
- バックアップのメタ情報（`.json` の `dirs`）から元ディレクトリを判定し（`Backup::get_original_destination()`）、単一ディレクトリならそのディレクトリへ、複数またはルートなら WordPress ルートへ既定で展開する。元ディレクトリへ展開する場合は管理画面で確認ダイアログを出し、OK 時に上書きを許可する。ZIP アップロード上書き時も対象ディレクトリ配下・安全なエントリ・CRC を検証してから atomic に置き換える。
- テストは `tests/Unit`（WordPress 非依存の Unit テスト）と `tests/Functional`（WordPress 統合の機能テスト）に分ける。テスト環境は `.wp-env.test.json`（port 8889）を使い、開発 DB に対して PHPUnit を実行しない。
- DB ダンプは全体バッファを作らず `ZipStream` で `wp-content/kaihatsu-room/dbdump/` のファイルへ書き出す（バックアップは `wp-content/kaihatsu-room/backups/`）。テーブル名は `SHOW FULL TABLES` の結果と照合してから識別子としてクォートし、データ行は mysqli の unbuffered クエリで順次取得する。作成・ダウンロード・削除・SQL チェック・保存済みダンプからのリストアの各ハンドラーでは capability と nonce を検証し、ファイル名は `resolve_dump_path()` で dbdump ディレクトリ内に限定する。構造とデータは独立して選択でき、統計は `information_schema.TABLES` から取得する。保存済みダンプの SQL チェックは `DbRestore::validate_upload()` を使い、静的監査とスクラッチ検証のみ行って実テーブルを変更しない。ダンプ／リストアの「個人情報・メールアドレスを無害化」チェックはデフォルト OFF で、`DbAnonymizer` が文字列リテラルのみを長さを保って無害化する（シリアライズ長を壊さない）。無害化ルールは `kaihatsu_room_anonymize_rules` オプションに保存し、`DbAnonymizer::default_rules()` の初期ルール（メール・電話・携帯・IPv4・郵便番号）をデフォルトとする。`DbAnonymizer::get_rules()` は解決済みルールを static キャッシュし、`save_rules()` / `reset_defaults()` / `clear_cache()` でキャッシュを無効化する。各ルールはフック名・フックパターン（正規表現）・置換パターン・置換データ・ランダムフラグを持ち、不正な正規表現や重複フック名は保存を拒否する。管理画面の設定フォームは `manage_options` + nonce を検証し、ランダム ON 時は置換データ入力を無効化して JS と PHP の両方で扱い、ランダム置換は置換データを使わず文字種と長さを保つ。リセット操作（開発室設定「クリーン」欄の赤枠ボタン、`handle_reset_anonymize_rules`）でオプションを削除してデフォルトに戻し、設定画面へ戻す。unbuffered クエリ中にオプション取得を行わないよう、`stream_sql()` でルールを事前取得して `format_value()` に渡す。
- DB リストアは静的監査（許可された `SET` / `DROP TABLE` / `CREATE TABLE` / `INSERT` のみ）と、スクラッチテーブルに対する実行検証を両方通過してから、対象テーブルを削除・再作成してインポートする。検証失敗時は元のテーブルを変更しない。スクラッチテーブルとセッション設定は必ず後始末する。検証合格後、削除・インポート前に `DbDump::create_archive()` で全テーブルのリストア前バックアップ（`pre-restore-日時.zip`）を自動作成し、失敗時は `restore_backup_failed` で中止する。DB リストアにプラグイン独自のサイズ上限は付けず、アップロード上限は PHP の `upload_max_filesize` / `post_max_size` に委ねる。
- PHP 実行設定の編集（`PhpIni`）は `PHP_SAPI` により Apache mod_php 系（`apache`, `apache2handler`, `apache2filter`）はルート `.htaccess` に `php_value <name> <value>`、それ以外は `.user.ini` に `<name> = <value>` を管理マーカーブロックで書き込む（フィルター `kaihatsu_room_php_ini_use_htaccess` で上書き可）。管理対象は `memory_limit`, `post_max_size`, `upload_max_filesize`, `max_execution_time`, `max_input_time`, `display_errors`, `display_startup_errors`, `log_errors` の 9 つ。`.htaccess` に `php_value` を書けない SAPI では `.htaccess` を使わない。もう一方のファイルの管理ブロックは自動削除し、WordPress のリライト設定など他ブロックは保持する。サイズ（`-1` 可は memory_limit のみ）と秒数（`max_input_time` のみ `-1` 可）、`display_errors` / `display_startup_errors` / `log_errors` の真偽値（On/Off 正規化）を検証し、`upload_max_filesize <= post_max_size` をチェック、atomic に書き換え、管理画面では capability と nonce を検証する。`wp-config.php` の display_errors ini_set が優先される旨を UI に明記する。
- `error_reporting` は `ErrorReporting` が `wp_options`（`kaihatsu_room_error_reporting`）へ整数ビットマスクを保存・取得し、管理画面の「エラー報告設定」ページ（`Admin\Pages\ErrorReportingPage`）でエラー定数・`error_reporting()`・`&` / `|` / `^` / `~` / `( )` を再帰下降パーサーで安全に評価して設定する。`E_ALL` でマスクし、6 プリセットと定数説明を表示する。`E_STRICT` は PHP 8.4+ の定数参照 deprecated を避けるためリテラル値、`E_ALL` は実行時の `defined('E_ALL')` 値を使う。`plugins_loaded` で保存値を `error_reporting()` に適用する。
- GitHub Releases 自動更新（`Updater` / `ReleaseRepository` / `ReleaseResolver` / `PackageVerifier`）は `Update URI: https://github.com/aozora0000/kaihatsu-room` を基底に、開発室設定の「バージョン」欄に `バージョンをチェック` ボタン（`admin_post_kaihatsu_room_check_version`、`manage_options` + nonce）を配置し、`Updater::check_version_status( true )` で更新可能・最新・環境非互換を判定して通知する。`releases.json`（`schema_version` / `slug` / `releases[]`、PHP/WordPress の下限・上限・prerelease・withdrawn 対応）を取得して互換性のある最新安定版のみを選択する。標準フック `update_plugins_github.com` / `pre_set_site_transient_update_plugins` / `plugins_api` / `upgrader_pre_download` / `upgrader_source_selection` / `upgrader_process_complete` を使い、12時間の site transient キャッシュ（ETag 304 対応、失敗時の正常キャッシュ保持、短時間の負のキャッシュ、`force-check` 対応）を行う。配布 ZIP は信頼済み HTTPS GitHub Releases URL のみ許可し、SHA-256、ZIP パス安全性、シンボリックリンク/暗号化、メイン `kaihatsu-room.php` の Plugin Name/Version を検証する。ルート直下型 ZIP は `kaihatsu-room/` へ正規化し、他プラグインの更新には干渉しない。PHPUnit では HTTP をモックして実 GitHub へ接続しない。
- テスト用パスワードログイン（`TestLogin`）はデフォルト OFF。オプション `kaihatsu_room_test_login_enabled` / `kaihatsu_room_test_login_password`（平文） / `kaihatsu_room_test_login_users`（許可ユーザー ID 配列） / `kaihatsu_room_test_login_timeout_seconds`（デフォルト 3600） / `kaihatsu_room_test_login_changed_at`（最終変更 Unix 時刻）を管理し、`TestLogin::is_active()`（設定 ON かつ `WP_DEBUG` 有効）のときのみ `authenticate` フィルター（優先度 30・3 引数）が動作する。`is_enabled()` 等のアクセス時に最終変更から時間制限を経過していれば `OPTION_ENABLED` を 0 にして自動 OFF にし、`changed_at` を更新する。`TestLogin::save_settings()` はパスワードが空のまま ON にしようとすると `WP_Error`（`test_login_password_required`）を返して保存を拒否し、管理画面ハンドラーもエラー表示する。4 引数目で時間制限秒数を受け取り（<1 はデフォルト 3600）、保存時に `changed_at = time()` を記録する。`hash_equals()` によるパスワード一致と許可ユーザー ID を確認して対象 `WP_User` を返し、ログイン名に加えメールアドレスも受け付ける。無効時・不一致時は元の `$user` を返す。動作中は `admin_head` で左管理メニューを赤色にし、`admin_bar_menu` で右上ユーザー名横に「簡易ログインモード中」ノードを追加する。管理画面フォームは `manage_options` + nonce を検証する。テスト用パスワードログインの専用アクセスログ画面は `Storage::get_test_login_log_path()` の JSONL を新しい順に表示し、`manage_options` + nonce 付きクリアボタンで空にする。プラグイン無効化フックとアンインストール時は `WpConfig::restore()` / `PhpIni::restore('all')` で設定ファイルを復旧し、`TestLogin::disable()` でログイン OFF・パスワード/ユーザー/時間制限/最終変更の各設定削除を行う（アンインストールはデータディレクトリ削除前に復旧を実行し、5 オプションも削除する）。
- プラグイン自身の管理 AJAX / admin-post リクエストをクエリログに記録しないこと（無限増殖防止）。
- クエリログ画面は自動更新なし（手動更新のみ）。デバッグログ画面は自動更新あり（既定 10 秒、5 / 10 / 30 / 60 秒）で、表示エリアは横幅いっぱいに使う。
- バージョンの正は `package.json` の `version`。バージョンを上げる際は AI の指示で `package.json` の `version` を書き換え（手動編集または `npm version X.Y.Z --no-git-tag-version`）→ `npm run version:sync` で `package-lock.json`（ルート / `packages[""]`）と `kaihatsu-room.php`（`Version:` ヘッダー / `KAIHATSU_ROOM_VERSION`）を同期→ `npm run version:check`→ commit→ `git tag vX.Y.Z` の順で行う。`scripts/sync-version.mjs` は `package.json` の version を読み取り、引数なし実行で同期、`--check` で検証のみ行う。
- GitHub Releases 用の配布 ZIP は `.github/workflows/release.yml` が `npm run version:check` の後に `zip -r kaihatsu-room.zip . -x@.zipignore` で作成し、Actions の artifact（`kaihatsu-room-<ref>`）と `v*` タグ実行時の GitHub Release asset（`kaihatsu-room.zip`）としてアップロードする。`.github/workflows/release.yml` 自体は `.zipignore` の `.github` で配布 ZIP から除外される。ローカルでは `npm run zip` を使う（`scripts/` も除外）。
- `tests/` は PHPCS lint の対象外（`phpcs.xml.dist` / `phpcs-compat.xml.dist` に含めない）。テストは PHPUnit で検証する。
- 変更後は PHP 構文チェック、JavaScript 構文チェック、phpcs（WPCS + PHPCompatibilityWP、`tests/` を除く）、PHPUnit を実行する:

  ```bash
  find . -path ./node_modules -prune -o -path ./vendor -prune -o -name '*.php' -print0 | xargs -0 -n1 php -l
  node --check assets/admin.js
  composer lint
  composer lint:compat
  npm run test:phpunit   # テスト環境が起動していること（未起動なら npm run test:env:start）
  ```

- 動作確認後は、テストで作成したメールデータやログを可能な範囲でクリーンアップする。
- プラグイン無効化・アンインストール時は `WpConfig::restore()` / `PhpIni::restore('all')` / `TestLogin::disable()` を実行して管理設定を復旧・ログイン OFF にする。手動で追加された無関係な設定は保持する。デバッグログは `wp-content/kaihatsu-room/debug.log`、ログインログは `wp-content/kaihatsu-room/login.log` に保存する。
