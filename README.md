# 開発室 (kaihatsu-room)（wp-env 開発用デバッグプラグイン）

`@wordpress/env`（wp-env）を使った、WordPress の開発・デバッグ支援プラグインです。開発・検証専用であり、本番環境での利用は想定していません。

## セットアップ

```bash
npm install
npm start
```

- サイト: http://localhost:8888
- 管理画面: http://localhost:8888/wp-admin
  - ユーザー名: `admin` / パスワード: `password`
- プラグイン「開発室 (kaihatsu-room)」は自動で有効化されます。
- 停止: `npm run stop` / 破棄: `npm run destroy`

管理画面の左メニュー **開発室** から各画面を開けます。

## GitHub Releases（配布用 ZIP）

`.github/workflows/release.yml` が GitHub Actions 上で `.zipignore` に従った配布用 `kaihatsu-room.zip` を作成します。

- `v<version>` のような `v*` タグを push すると自動実行されます。
- Actions の Artifacts から `kaihatsu-room-<タグ>` を取得できます。
- タグ実行時は同じ `kaihatsu-room.zip` が GitHub Release の asset として添付されます（Release の公開イベントからも実行可能）。
- Actions 画面の `Release` ワークフローから手動実行もできます（artifact のみ作成、Release 添付はタグ実行時）。
- ローカルでは `npm run zip` で同じ ZIP を作成できます。`.zipignore` により `.github/` / `tests/` / `vendor/` / `.git/` / `scripts/` などは ZIP に含まれません。

### GitHub Releases からのプラグイン自動更新

プラグインに `Update URI: https://github.com/aozora0000/kaihatsu-room` を設定し、外部ライブラリなしで GitHub Releases の更新を WordPress 標準の更新機構へ統合しています。

- リポジトリ直下の `releases.json` を `https://raw.githubusercontent.com/aozora0000/kaihatsu-room/master/releases.json` から取得し、インストール済みバージョンより新しく、PHP / WordPress の下限・上限（`requires_php`, `requires_wp`, `max_php`, `max_wp`）を満たす安定版（`prerelease` / `withdrawn` を除外）のうち最新を選択します。
- マニフェストは `schema_version`, `slug`, `releases[]`（`version`, `requires_php`, `requires_wp`, `tested_wp`, `prerelease`, `published_at`, `package`, `sha256`, `changelog_url` と任意の `max_php`, `max_wp`, `withdrawn`）で構成します。
- 取得結果は12時間キャッシュ（site transient）し、ETag / `If-None-Match` による304対応、失敗時の正常キャッシュ保持、短時間の負のキャッシュ、`force-check=1` やフィルター `kaihatsu_room_force_update_check` による強制再取得に対応します。
- 配布 ZIP は HTTPS の固定 GitHub Releases URL のみ許可し、SHA-256 検証、ZIP 内パスの安全性・シンボリックリンク/暗号化・メイン `kaihatsu-room.php` の存在とバージョン一致を確認してから展開します。ルート直下型 ZIP も `kaihatsu-room/` フォルダへ正規化します。
- 更新完了時にキャッシュをクリアします。`plugins_api` にも対応し、プラグイン情報画面にバージョン・要件・変更履歴リンクを表示します。
- 開発室設定画面の「バージョン」欄の `バージョンをチェック` ボタンから、GitHub Releases の `releases.json` を強制再取得して現在のバージョン・互換性を確認できます（更新可能 / 最新 / 環境非互換を通知）。
- `v*` タグのリリースワークフローはテスト・ビルド・SHA-256 計算・Release asset 公開の後、`scripts/update-releases.mjs` で `releases.json` を更新してコミットします（履歴を保持し、重複・上書きを防止）。

### `releases.json` の更新

```bash
# 例: リリース後にローカルで手動更新する場合
node scripts/update-releases.mjs --version 1.0.1 --tag v1.0.1 --zip kaihatsu-room.zip --tested-wp 7.2
```

`releases.json` は配布 ZIP には含めず（`.zipignore` で除外）、GitHub リポジトリ上でのみ管理します。

## バージョン更新

`package.json` の `version` をバージョンの正とします。バージョンを上げるときは次の手順で統一できます。

```bash
# 1. package.json の version を書き換える（手動編集、または npm version X.Y.Z --no-git-tag-version）
# 2. 関連ファイルのバージョン表記を同期する
npm run version:sync
# 3. 統一されているか確認する
npm run version:check
# 4. コミットしてタグを push（GitHub Actions が配布 ZIP を作成）
git add -A
git commit -m "chore(release): vX.Y.Z"
git tag vX.Y.Z
git push origin HEAD
git push origin vX.Y.Z
```

`npm run version:sync` は `package.json` の `version` を読み取り、`package-lock.json`（ルートと `packages[""]`）および `kaihatsu-room.php` の `Version:` ヘッダー・`KAIHATSU_ROOM_VERSION` 定数を自動で書き換えます。

## 機能

### 1. 設定（wp-config.php の ON/OFF・PHP 実行設定）

画面: `wp-admin/admin.php?page=kaihatsu-room`

`WP_DEBUG` / `WP_DEBUG_DISPLAY` / `display_errors` / `WP_DEBUG_LOG` / `SAVEQUERIES` を管理画面から切り替えます。

- 書き換えは PHP トークナイザー方式で、コメントや既存の設定を壊しません。
- 保存前に構文検証し、一時ファイル経由で atomic に書き換えます。
- 初回書き換え時に `wp-content/kaihatsu-room/wp-config.backup.php` へバックアップします。設定画面の「クリーン」から `wp-config.php` を復旧すると、バックアップがあれば復元してバックアップファイルを削除し、無ければプラグインの管理ブロックを削除します。
- 設定は `/* BEGIN 開発室 (kaihatsu-room) */` ブロックにまとめます（旧 `Dev Debug Kit` マーカーも読み込み互換あり）。`.htaccess` / `.user.ini` も「クリーン」からプラグインの管理ブロックのみを削除して復旧できます（他の記述は保持）。
- 設定画面の「PHP 実行設定（.htaccess / .user.ini）」から、`memory_limit` / `post_max_size` / `upload_max_filesize` / `max_execution_time` / `max_input_time` / `error_reporting` / `display_errors` / `display_startup_errors` / `log_errors` を保存できます。PHP SAPI を判定し、`php_value` が使える Apache mod_php ではルート `.htaccess` に `php_value`、それ以外（PHP-FPM・CGI など）ではルート `.user.ini` に `name = value` を自動で書き分けます。もう一方のファイルにある管理ブロックは自動的に削除し、既存の WordPress リライト設定などは保持します。サイズは `256M` / `1G`、秒数は整数、`error_reporting` は `E_ERROR`〜`E_USER_DEPRECATED` のエラー定数と `&` / `|` / `^` / `~` / `( )` 演算子を使った式（`error_reporting()` で現在値を参照可能。各定数横に説明を表示）で入力し、安全に評価した整数ビットマスクとして保存します。既定値は現在の `error_reporting` 設定から生成し、次の 6 プリセットと連動します: `E_ALL`（開発環境：すべて出力）、`E_ALL & ~E_NOTICE & ~E_DEPRECATED`（本番環境：Notice と非推奨警告だけ除外）、`E_WARNING | E_DEPRECATED`（互換性チェック：Warning と Deprecated だけ拾う）、`E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR`（致命的エラー系のみ）、`E_ALL ^ E_NOTICE`（XOR で Notice を反転）、`error_reporting() & ~E_WARNING`（現在の設定から Warning だけ除外）。`display_errors` / `display_startup_errors` / `log_errors` は `On` / `Off` で検証し、`upload_max_filesize <= post_max_size` を確認します（`memory_limit = -1`、`max_input_time = -1` 可）。`error_reporting` で deprecated を除外すると表示・ログ対象から外せますが、`wp-config.php` の「PHP display_errors」が設定されている場合は wp-config.php 読み込み時の `ini_set` が優先されます。`.user.ini` の変更は `user_ini.cache_ttl`（既定 300 秒）後に反映される場合があります。
- 変更は次のリクエストから有効になります。
- 設定画面の「クリーン」セクションから、`wp-config.php` / `.htaccess` / `.user.ini` の個別復旧、`wp-content/kaihatsu-room をクリーン`（データディレクトリ内のログ・メールトラップ・設定バックアップ・バックアップ・DBダンプなどを一括削除。`.htaccess` と `index.php` は残します）、および復旧とクリーンをまとめて実行する `復旧とクリーンのすべてを実行` ができます（実行前に確認ダイアログあり）。
- 設定画面の「テスト用パスワードログイン」で、ログインフィルターの動作設定（デフォルト OFF）、平文のテスト用パスワード、テスト用パスワードでログイン可能なユーザー、時間制限（秒数、デフォルト 3600 秒）を指定できます。設定を保存すると最終変更日時を記録し、時間制限を経過した後にアクセスするとログインフィルターは自動的に OFF になります。テスト用パスワードが空の場合はログインフィルターを ON にできません。`WP_DEBUG` が有効かつ動作設定が ON のときだけ `authenticate` フィルター（優先度 30）が動作し、選択したユーザーがログイン名またはメールアドレス + テスト用パスワードで認証されるとその `WP_User` を返します（通常のパスワードログインも維持）。動作中は管理画面の左メニューが赤色になり、右上のユーザー名横に「簡易ログインモード中」と表示されます。
- テスト用パスワードでログインに成功すると、日時・ユーザー名・IP アドレスを `wp-content/kaihatsu-room/login.log`（JSONL）へ記録します。管理画面「ログイン」（`page=kaihatsu-room-test-login-log`）で新しい順に確認でき、`ログをクリア` で空にできます。
- 設定画面の一番下には、PHP バージョン / PHP SAPI / サーバーソフトウェア / OS / WordPress バージョン / DB サーバーバージョン / DB 名 / テーブルプレフィックス / 文字コード・照合順序 / 主要な PHP 実行設定（`memory_limit`, `post_max_size`, `upload_max_filesize`, `max_execution_time`, `max_input_time`, `error_reporting`, `display_errors`, `display_startup_errors`, `log_errors`）を「環境情報」として表示します。設定ファイル情報・環境情報・メール詳細の情報一覧は `<table class="ddk-info-list">` で表示します。
- プラグイン無効化時は `wp-config.php` / `.htaccess` / `.user.ini` を復旧し、テスト用パスワードログインを OFF（パスワード・許可ユーザー設定を削除）にします。アンインストール時も同様に復旧・テストログイン OFF の後にオプションと `wp-content/kaihatsu-room` を削除します。

### 2. メールトラップ

画面: `wp-admin/admin.php?page=kaihatsu-room-mails`

開発室設定画面の「テストメール捕捉設定」を ON にすると、`pre_wp_mail` フィルターで `wp_mail()` を横取りし、実際には送信せず `.eml` ファイル（RFC 5322 / MIME、添付ファイルは multipart/mixed）として `wp-content/kaihatsu-room/email/` に保存します。DB には保存しません。設定はデフォルト OFF で、OFF の間は `wp_mail()` を横取りしません。

- 開発室設定画面の「テストメール捕捉設定」スイッチ（ON/OFF）はデフォルト OFF。ON のときだけ捕捉し、OFF の間はメールトラップ画面のテストメール送信ボタンも無効です（設定画面のメールトラップ横にも ON中 / OFF中 を表示）。
- 一覧・本文プレビュー（HTML は sandbox iframe）・ヘッダー/添付ファイル表示・削除・全件削除・テストメール送信。
- 一覧は最新 100 件を古い順（逆順表示）で表示します。各メールのファイル名は `mail-日時-ランダム.eml` です。
- 保存済み `.eml` ファイルをそのままダウンロード可能です。
- 捕捉を無効にするフィルター: `kaihatsu_room_capture_mail`（設定 ON 時にも適用）。

### 3. デバッグログ

画面: `wp-admin/admin.php?page=kaihatsu-room-debug-log`

- デバッグログの保存先は `wp-content/kaihatsu-room/debug.log` です（設定画面から `WP_DEBUG_LOG` を有効にすると `wp-config.php` にこのパスが書き込まれます）。
- `WP_DEBUG_LOG` の内容を新しい順に表示し、AJAX で自動更新（既定 10 秒、5 / 10 / 30 / 60 秒）。
- ログ表示エリアは管理画面の横幅いっぱいに表示します。
- `テストログを出力` ボタンでログへ 1 行追記できます。
- `デバッグログをダウンロード` で `debug.log` を取得、`デバッグログをクリア` で空にできます。
- 表示は末尾 1MB まで、既定 300 エントリ（フィルター: `kaihatsu_room_log_entries_limit`）。

### 4. クエリログ

画面: `wp-admin/admin.php?page=kaihatsu-room-query-log`

- `SAVEQUERIES` 有効時、リクエスト終了時に `wp-content/kaihatsu-room/queries.log` へ JSONL で記録します。
- 新しい順に表示し、**自動更新はなし**（手動の更新ボタンのみ）。
- クエリ実行時間、呼び出し元、リクエスト情報を表示し、クリアできます。
- 2MB を超えると古い半分を切り詰めます（フィルター: `kaihatsu_room_query_log_max_bytes`）。
- プラグイン自身の管理 AJAX / admin-post リクエストは記録しません。

### 5. バックアップ

画面: `wp-admin/admin.php?page=kaihatsu-room-backups`

`wp-content` 以下の指定したディレクトリ（複数可）をディレクトリごとに個別の ZIP にバックアップします。`wp-content/kaihatsu-room` データディレクトリは対象外・自動除外です。

- 対象ディレクトリは Select2 風の検索可能なタグ UI で保存（候補検索・カスタムパス入力）。未設定時のデフォルトは現在適用中のテーマディレクトリ。
- 保存済みの対象ディレクトリをチェックボックスで個別選択して ZIP を作成します。選択した各ディレクトリは 1 つの ZIP にまとめず、それぞれ別の ZIP ファイルとして作成されます。アーカイブ名が空欄なら各 ZIP は `backup-日時-ディレクトリ名`、複数選択時に名前を入力した場合は `名前-ディレクトリ名` になります。
- 作成と解凍は PHP CLI ワーカー `bin/backup-worker.php` を `proc_open` 経由で実行します。
- 保存先は `wp-content/kaihatsu-room/backups/`（Web からアクセス不可）。
- 保存済みバックアップごとに、ダウンロード・削除・解凍・ZIP アップロード上書きに対応。
  - 解凍先の初期値はメタ情報（`.json`）から判定した元ディレクトリ（複数ディレクトリなら WordPress ルート）。
  - 元ディレクトリへ展開する場合は確認ダイアログを表示し、OK で上書きを許可します。
  - ZIP アップロードは既存バックアップのメタ情報にある対象ディレクトリ配下のみ許可し、Zip Slip・シンボリックリンク・CRC・解凍エラーを事前検証してから既存 ZIP を atomic に置き換え、同じ解凍先へ展開します。
  - ZIP 内のパスは `wp-content` からの相対ではなく、対象ディレクトリの中身をそのままルートに格納します（例: `wp-content/themes/ipsum` → `style.css`, `assets/...`。`ipsum/` は入りません）。作成される ZIP は常に単一ディレクトリのバックアップです。
- 各項目にローカルで同じバックアップを取得する `zip` コマンドと、同じ展開を行う `unzip` コマンドを表示します（WordPress ルートで実行）。例: `cd 'wp-content/themes/ipsum' && zip -r "$PWD/backup.zip" .` / `cd 'wp-content/themes/ipsum' && unzip -o "$PWD/backup.zip"`。`wp-content` 自体を対象にする場合は zip 側に `-x 'kaihatsu-room/*'` を付けます。unzip は `zip` コマンドで作成した ZIP を対象ディレクトリに置いた状態で、元のディレクトリへ上書き展開します。
- 対象ディレクトリ（および各サブディレクトリ）に置いた `.zipignore` に従って不要なファイルを ZIP から除外します（gitignore 風: 空行・`#` コメント、`*` / `?` / `**`、`!` による再包含、末尾 `/` はディレクトリのみ、先頭や内部に `/` があるパターンはその `.zipignore` のディレクトリ基準でアンカー、それ以外は任意の階層のファイル名に一致、後から書かれたルールが優先）。`.zipignore` 自体は明示的に除外されない限り ZIP に含まれます。ローカルの `zip` コマンドには `.zipignore` の除外パターンを `-x` 引数として自動で付与します（`!` 否定ルールは `zip -x` で表現できないためコマンドでは無視されます）。
- 旧形式（`wp-content/...` をルートとする既存 ZIP、複数ディレクトリをまとめた ZIP、以前の `ipsum/...` 形式）も展開・アップロード検証で互換対応します。
- ZIP の作成・読み込みは純 PHP 実装（`ZipStream` / `ZipReader`）で、`ZipArchive` 拡張や `Phar` は不要です。書き込みは zlib が無い場合 store 方式にフォールバックし、deflate エントリの解凍には zlib が必要です。

#### WP-CLI

```bash
npx wp-env run cli wp kaihatsu-room backup wp-content/uploads --name=uploads-backup
npx wp-env run cli wp kaihatsu-room backup wp-content/uploads wp-content/themes/ipsum --name=snapshot
npx wp-env run cli wp kaihatsu-room backup
npx wp-env run cli wp kaihatsu-room backups
npx wp-env run cli wp kaihatsu-room extract uploads-backup.zip --overwrite
npx wp-env run cli wp kaihatsu-room extract uploads-backup.zip --dest=wp-content/restore/uploads-backup
```

### 6. DBダンプ・リストア

画面: `wp-admin/admin.php?page=kaihatsu-room-db-dump`

#### DBダンプ

- テーブルごとに **構造**（`DROP TABLE IF EXISTS` + `CREATE TABLE`）と **データ**（`INSERT`）を別々のチェックボックスで選択できます。
- テーブル一覧は `<table>` で表示し、テーブル・件数・予想サイズ・構造・データをそれぞれ別の列で表示します。推定行数と予想サイズ（データ + インデックス）は `information_schema.TABLES` から取得します。InnoDB の行数は概算です。
- ダンプは `ZipStream` で `wp-content/kaihatsu-room/dbdump/` に保存します。メモリに全体をバッファせず、mysqli の unbuffered クエリで順次書き出します（Web からアクセス不可）。
- ファイル名は `dump-{データベース名}-日時.zip`（中身は `dump-{データベース名}-日時.sql`）。構造のみのテーブルには `INSERT` を含めません。
- 保存済み DB ダンプの一覧から、各ファイルのダウンロード・削除・SQL チェック（実行なし）・そのダンプからのリストアができます。
- 「SQL をチェック（実行しない）」では、保存済みダンプに対してリストアと同じ静的監査とスクラッチテーブル検証だけを行い、対象テーブルは変更しません。エラーがあれば内容を表示します。
- 作成ボタンの横に「個人情報・メールアドレスを無害化」チェックボックスがあります（デフォルト OFF）。ON の場合、ダンプ内の文字列データのメールアドレス（ローカル部・ドメインを同じ長さの `x` に置換）、電話番号、IPv4 アドレス、郵便番号の数字（同じ長さの `0` に置換）を無害化し、SQL に `-- Anonymized:` ヘッダーを付けます。
- DBダンプ・リストア画面の「無害化ルール設定」で、ルールごとに **フック名** / **フックパターン（正規表現）** / **置換パターン（任意の正規表現）** / **置換データ** / **ランダム** を編集できます。置換パターンが空ならマッチ全体を置換データに置き換え、ランダム ON の場合は置換データ欄を無効化し、数字・大文字・小文字の文字種と長さを保ったランダム文字列に置き換えます（シリアライズ長を保つため既定は長さ保持）。初期値は従来の無害化内容で、開発室設定画面の「クリーン」欄にある赤枠ボタン `無害化ルールをデフォルトに戻す` で初期ルールに復元できます。

#### DBリストア

- 保存済み DB ダンプ一覧の「このダンプからリストア」、または `.sql` / `.zip`（中に `.sql` が 1 つだけ）のアップロードで、対象テーブルを削除してからインポートします。
- 各リストア操作の確認チェック横に「個人情報・メールアドレスを無害化」チェックボックスがあります（デフォルト OFF）。ON の場合、取り込む SQL の文字列リテラルをダンプ時と同じ規則で無害化してから検証・インポートします。
- 破壊的な処理の前に以下の 2 段階で検証します。
  1. SQL の静的監査（許可するステートメントは `SET` の限定変数、単一テーブルの `DROP TABLE`、`CREATE TABLE`、`INSERT INTO` のみ。条件付きコメントや未対応ステートメントは拒否）
  2. 実際の SQL を一時的なスクラッチテーブルに対して実行し、構文・型・制約・INSERT の不整合などを検証
- 検証に失敗した場合、元のテーブルは一切変更しません（リストア前バックアップも作成されません）。スクラッチテーブルは必ず削除し、セッション設定も復元します。
- 検証合格後、テーブル削除・インポートの前に現在の DB 全テーブルのバックアップを自動作成します。バックアップは `wp-content/kaihatsu-room/dbdump/` に `pre-restore-日時.zip` として保存され、作成に失敗した場合はリストアを中止します。
- `CREATE TABLE` を含むテーブルは対象として削除・再作成、`INSERT` のみのテーブルは既存テーブルへ追記します。
- プラグイン独自のリストアファイルサイズ上限はありません。アップロード時の上限は PHP の `upload_max_filesize` / `post_max_size`（設定画面の PHP 実行設定で変更可能）に従います。

## 静的解析・バージョン互換チェック・テスト

### phpcs / WPCS / PHPCompatibilityWP

```bash
composer install
composer lint          # WordPress Coding Standards（警告は終了コードに影響させない）
composer lint:strict   # 警告も含めて厳格にチェック
composer lint:compat   # PHP 7.4〜8.5 / WordPress 6.0+ の互換・非推奨チェック
composer lint:fix      # phpcbf で自動修正可能な箇所を修正
```

- `phpcs.xml.dist`: WordPress 標準 + PHPCompatibilityWP（`testVersion=7.4-8.5`, `minimum_wp_version=6.0`）。`tests/` は lint 対象外です。
- `phpcs-compat.xml.dist`: バージョン互換チェック専用（PHP 7.4〜8.5 / WordPress 6.0+、PHPCompatibilityWP + WordPress の非推奨関数/クラス/パラメータチェック）
- コードは PHP 7.4 を最低要件としつつ、PHP 8.5 まで非推奨（deprecated）となる構文・API を使わない方針です（PHP 8.5.9 での構文チェックおよび互換チェックを実施）。

### PHPUnit

テスト環境は開発環境と分離した `.wp-env.test.json`（port 8889・専用 DB）を使用します。開発 DB に対して PHPUnit を実行しないでください。

```bash
npm run test:env:start   # テスト環境を起動
npm run test             # 全テスト（テスト環境を起動して実行）
npm run test:unit        # WordPress 非依存の Unit テスト
npm run test:functional  # WordPress 統合の Functional テスト
npm run test:phpunit     # 起動済みテスト環境で全テスト
npm run test:env:stop
npm run test:env:destroy
```

- `tests/Unit/`: WordPress に依存しない Unit テスト（`ReleaseResolverTest`, `ZipIgnoreTest`, `ZipStreamTest`）
- `tests/Functional/`: WordPress 統合の Functional テスト（`AdminPagesTest`, `BackupTest`, `DatabaseDumpTest`, `DbAnonymizerTest`, `DbRestoreTest`, `MailCaptureTest`, `PackageVerifierTest`, `PhpIniTest`, `PluginTest`, `QueryLoggerTest`, `ReleaseRepositoryTest`, `StorageTest`, `TestLoginTest`, `UpdaterTest`, `WpConfigTest`）

## ファイル構成

```text
.
├── kaihatsu-room.php              # プラグイン本体・初期化・フック登録
├── uninstall.php                  # アンインストール時の後始末
├── .wp-env.json                   # 開発用 wp-env 設定（ルートをプラグインとしてマウント）
├── .wp-env.test.json              # テスト用 wp-env 設定（port 8889・隔離 DB）
├── composer.json / composer.lock  # phpcs / WPCS / PHPCompatibilityWP / PHPUnit
├── phpcs.xml.dist                 # WPCS + PHPCompatibilityWP 設定（tests/ 対象外）
├── phpcs-compat.xml.dist          # バージョン互換チェック専用設定
├── phpunit.xml.dist               # PHPUnit 設定（unit / functional スイーツ）
├── package.json
├── AGENTS.md
├── README.md
├── releases.json                  # GitHub Releases 自動更新用マニフェスト
├── LICENSE                        # GPL-2.0-or-later
├── bin/
│   └── backup-worker.php          # ZIP 作成・解凍用の PHP CLI ワーカー
├── scripts/
│   ├── sync-version.mjs           # package.json の version を正として各バージョン表記を同期
│   └── update-releases.mjs        # releases.json を検証・更新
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

## 注意事項

- ログ・メールトラップ（`email/`）・バックアップ・wp-config バックアップは `wp-content/kaihatsu-room/` に保存され、`.htaccess` により Web からアクセスできません。
- プラグインの無効化・アンインストール時は `wp-config.php` / `.htaccess` / `.user.ini` を復旧し、テスト用パスワードログインを OFF にします。アンインストール時はさらに旧メールテーブル・オプション・データディレクトリ（ログ・メール・バックアップ・DBダンプを含む）を削除します。
- DB ダンプ生成と DB リストアには mysqli 拡張が必要です（ダンプは `wp-content/kaihatsu-room/dbdump/` に保存）。
- ZIP バックアップと DB ダンプは `ZipArchive` / `Phar` を使わず、純 PHP の `ZipReader` / `ZipStream` で処理します。deflate 圧縮・解凍には zlib を使用し、書き込み時は zlib が無い場合 store にフォールバックします。
- 最大アップロードサイズは PHP の `upload_max_filesize` / `post_max_size` にも依存します。
- プラグイン無効化・アンインストール時に `wp-config.php` のプラグイン管理設定は元に戻ります（手動で追加した無関係な設定は保持されます）。

## 使用時の責任・免責事項

- 本プラグインは開発・検証環境向けの補助ツールであり、動作保証・特定目的への適合性・データの完全性を保証しません。
- 本プラグインの利用・設定変更・バックアップの作成／解凍／上書き・DBダンプ／リストア・テスト用パスワードログイン等により発生したデータの消失・破損・漏洩・サービス停止その他一切の損害について、作者および配布者は責任を負いません。
- DBリストアやZIPの上書き・解凍など破壊的な操作を行う前に、必ず利用者自身でバックアップを取得し、検証環境でテストしてください。
- テスト用パスワード（平文保存）やログインログ等の機密情報の管理は利用者の責任で行い、本番環境では使用しないでください。
