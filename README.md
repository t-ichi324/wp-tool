# wp-tool

WordPress サイトで使い回す自分用の共通ツール。

- web非公開の `private/` に、設定（env.default.ini ＋ env.ini）・共通クラス・ログインIP制限を置く
- セキュリティ / 管理画面 / 表示の整理を、設定ファイルの ON/OFF で有効にできる
- テーマに依存しない（mu-plugin から読み込むので、テーマを替えても効き続ける）
- 管理用ツール（`kanri/`）：DB・テーマなどのバックアップ画面と、許可IPの追加画面

## 構成

フォルダ構成はサイトと同じ。`private/` を `public/`（公開ディレクトリ）と**同じ階層**に置く。

```
（サイトのルート）
├─ private/                         ← Web から見えない場所
│   ├─ .htaccess                    … 念のため全拒否（公開ディレクトリ内に置いてしまった場合の保険）
│   ├─ loader.php                   … 読み込み口。PRIV_DIR 定数とクラスの自動読み込み
│   ├─ wp-boot.php                  … WordPress 用。hooks/ と共通機能を有効にする
│   ├─ libs/{クラス名}.php           … 1ファイル1クラス。使った時点で自動で読み込まれる
│   ├─ hooks/*.php                  … 常に有効な処理（置くだけで有効。例: ログインIP制限）
│   ├─ env.default.ini              … サイト共通の設定（秘密なし。サイトの git に入れてよい）
│   ├─ env.ini                      … 環境ごとの設定（DB 情報・トークンなど。git管理外。こちらが優先）
│   ├─ env.default.ini.sample / env.ini.sample … それぞれのひな形
│   ├─ wp-keys.php                  … WordPress のログインキー（初回アクセス時に自動生成。git管理外）
│   ├─ whitelist.txt                … ログインIP制限の許可リスト（git管理外）
│   └─ log/                         … ログ（git管理外）。YYYY-MM-access.log＝ログイン、YYYY-MM-php-error.log＝PHP のエラー
└─ public/                          ← 公開ディレクトリ（WordPress 本体）
    ├─ wp-config.sample.php         … wp-config.php のひな形。秘密を含まず、DB 情報は env.ini・キーは wp-keys.php から読む
    ├─ wp-content/mu-plugins/private-boot.php  … private/wp-boot.php を読む
    └─ kanri/                       ← 管理用ツール（公開ディレクトリ内。それぞれパスワード・トークンで保護）
        ├─ .htaccess                … 一覧表示の禁止と、env.ini / .log への直接アクセス拒否
        ├─ backup.php               … DB・テーマ・アップロード・プラグインのバックアップ画面（CLI/cron 可）
        └─ add-white.php            … 許可リストに自分のIPを追加する画面
```

### 設定ファイル（2段構え）

WordPress・バックアップ・IP許可追加は、同じ設定を共用する。`env.default.ini` → `env.ini` の順に読み、同じキーは **env.ini が優先**。

| ファイル | 書くもの | git | サーバーへ |
|---|---|---|---|
| `env.default.ini` | どの環境でも同じ設定（共通機能の ON/OFF・アセットのフォルダ・サイト情報・バックアップ対象など） | サイトの git に入れる | ソースと一緒に上げてよい |
| `env.ini` | 環境ごとに違う値と秘密（`MODE`・DB 接続・`ACCESS_TOKEN`・`ALLOWED_IPS`・`WHITELIST_ADD_PASSWORD`・サーバー上のパス） | 入れない | **最初に1回置いたら上書きしない** |

- **`env.default.ini` に秘密を書かない**（git に入るため）。迷ったら env.ini に書く
- 環境ごとに変えたい共通設定は、同じキーを env.ini に書いて上書きする（例: 開発環境だけ `WP_DEBUG = 1`）
- env.ini に書いたキーは**値が空でも優先される**。使わないキーは env.ini に書かない
- `env.default.ini` は無くても動く（env.ini 1つに全部書く形でもよい）
- サイトの `.gitignore` で `private/*.ini` を除外しているなら、`!private/env.default.ini` を足して git に入れる
- どちらかの書式が壊れていると、そのファイルは読まれない（`backup.php` はエラーで止まる。`Env::errors()` で確認できる）

### libs/ のクラス

| クラス | 役割 |
|---|---|
| `Env` | 設定を読む（env.default.ini ＋ env.ini）。`Env::get("KEY", 既定値)` / `Env::echo()` / `Env::isMode("real")` / `Env::bool()` / `Env::all()` / `Env::errors()` |
| `Path` | サーバー上のパス。`Path::root()` / `Path::themes()` / `Path::upload()` / `Path::priv()` |
| `Url` | URL。`Url::root()` / `Url::themes()` / `Url::upload()` |
| `Asset` | テーマの js / css / img の URL（`?v=更新日時` 付きも可）。フォルダは env の `DIR_ASSET_*` |
| `LoginLog` | ログインIP制限のログ（日本時間・列揃え・制御文字除去） |
| `WpConfig` | wp-config.php 用。ログインキー8つを `wp-keys.php` から読んで define（無ければ自動生成、壊れていれば停止）。`errorLog()` で PHP のエラーログを `private/log/` へ |
| `WpFeature` | 共通機能の基底クラス（env の ON/OFF の仕組み） |
| `WpSecurity` / `WpAdmin` / `WpTidy` | 共通機能（下表） |

### 共通機能（設定ファイルで ON/OFF。ふつうは env.default.ini に書く）

カテゴリのキーを `1` にすると、そのカテゴリの機能が既定値でまとめて有効になる。
個別に止めるときは `カテゴリ_機能名 = 0`、既定で無効のものは `= 1`。

| キー | 機能 | 既定 |
|---|---|---|
| `WP_SECURITY` | **セキュリティ向上** | |
| `WP_SECURITY_XMLRPC_OFF` | XML-RPC を止める（Pingback ヘッダーも削除） | ON |
| `WP_SECURITY_REST_LOGIN_ONLY` | REST API をログイン中のみに | ON |
| `WP_SECURITY_REST_USERS_HIDE` | 未ログイン時に REST のユーザー一覧を隠す | ON |
| `WP_SECURITY_AUTHOR_SCAN` | `?author=1` でのユーザー名探りをトップへ転送 | ON |
| `WP_SECURITY_HIDE_VERSION` | WordPress のバージョン表示を消す | ON |
| `WP_SECURITY_FILE_EDIT_OFF` | 管理画面のテーマ・プラグイン編集を禁止 | ON |
| `WP_ADMIN_UI` | **管理画面の便利機能** | |
| `WP_ADMIN_UI_COL_SLUG` | 固定ページ一覧に「URLスラッグ」列 | ON |
| `WP_ADMIN_UI_COL_TEMPLATE` | 固定ページ一覧に「テンプレートPHP」列 | ON |
| `WP_ADMIN_UI_COL_CATEGORY_ID` | 投稿一覧に「カテゴリID」列 | ON |
| `WP_TIDY` | **表示まわりの整理** | |
| `WP_TIDY_HEAD_CLEAN` | head の不要なリンク（RSD・wlwmanifest・shortlink など）を削除 | ON |
| `WP_TIDY_EMOJI_OFF` | 絵文字用のスクリプト・CSS を止める | ON |
| `WP_TIDY_BLOCK_CSS_OFF` | ブロックエディタ用の CSS を読み込まない（クラシック運用のサイト向け） | OFF |
| `WP_TIDY_AUTOP_OFF` | 本文の自動 `<p>` 挿入（wpautop）を止める | OFF |

## 新しいサイトの設定手順

1. **`private/` を置く**：このリポジトリの `private/` を、サイトの `public/` と同じ階層にコピー
2. **設定ファイルを作る**（上の「設定ファイル（2段構え）」）
   - `private/env.default.ini.sample` → `private/env.default.ini`：サイト共通の設定（共通機能・サイト情報・テーブル接頭辞など）
   - `private/env.ini.sample` → `private/env.ini`：環境ごとの設定。DB 情報（`DB_HOST` / `DB_NAME` / `DB_USER` / `DB_PASSWORD`）、
     開発環境なら `WP_DEBUG = 1`。本番用・開発用で別々に作る
3. **wp-config.php を作る**：`public/wp-config.sample.php` を `public/wp-config.php` にコピー（**中身の編集は不要**）
   - ログインキーは、初回アクセス時に `private/wp-keys.php` が自動で作られる（下の「ログインキー」）
   - **既存サイト**に入れるときは、先に今のキーを `wp-keys.php` に書き写しておく（誰もログアウトされない）
4. **mu-plugin を置く**：`public/wp-content/mu-plugins/private-boot.php` を同じ場所に（`mu-plugins` が無ければ作る）
5. **共通機能を選ぶ**：env.default.ini の `WP_SECURITY` / `WP_ADMIN_UI` / `WP_TIDY` を必要に応じて `1` に
6. **ログインIP制限を使う場合**：
   - `private/whitelist.txt` に許可するIPを1行1つで書く
   - 画面から追加したいときは `public/kanri/add-white.php` を置き、env.ini の `WHITELIST_ADD_PASSWORD` を設定
7. **バックアップを使う場合**：
   - `public/kanri/backup.php` と `.htaccess` を置く
   - env.ini の「バックアップ画面」欄で `ACCESS_TOKEN` を設定。必要なら `ALLOWED_IPS` も
     （バックアップ対象の ON/OFF は env.default.ini）
     （長いランダム文字列を作るコマンド: `php -r 'echo bin2hex(random_bytes(32)), "\n";'`）
   - 画面からは、開いてアクセストークンを入力して実行。cron からは CLI で実行（`php backup.php db` など。トークン不要）
   - 詳しくは `backup.php` の先頭のコメントを参照
   - 保存先は既定で `public` の親の `-backup/`（Web 非公開）

### ログインキー（private/wp-keys.php）

WordPress のログインキー（`AUTH_KEY` 〜 `NONCE_SALT` の8つ）は `private/wp-keys.php` に置く。env.ini には書かない。

- **無ければ自動で作られる**：初回アクセス時に、英数字64文字のランダムなキー8つで作られる（手作業は不要）
- **あるのに壊れていれば止まる**：中身が空・足りない・短すぎるときは作り直さず「設定エラー」で止まる
  （黙って作り直すと全員ログアウトされ、原因が分からなくなるため）
- `private/` に書き込めないと作れない（そのときも止まって知らせる）。さくらは通常そのままで書ける

**守ること**

- **FTP で上げない・上書きしない**。ローカルのものを本番に上げると、本番のキーが置き換わって全員ログアウトされ、
  本番と開発で同じキーになってしまう（キーは環境ごとに別にする）
- **サーバーを引っ越すときは一緒に持っていく**。忘れると新しいキーが作られ、全員ログアウトされる
- 一部のプラグインはこのキーで設定を暗号化保存している。キーが変わると、そのプラグインの設定
  （SMTP のパスワードなど）を入れ直す必要が出ることがある

**既存サイトに入れるとき（今のキーを引き継ぐ）**

今の `wp-config.php` にある8つのキーを、次の形で `private/wp-keys.php` に書き写してから wp-config.php を差し替える。
キーが変わらないので、誰もログアウトされない（WordPress 公式の記号入りのキーもそのまま書ける）。

```php
<?php
return [
    'AUTH_KEY'         => '（今の wp-config.php の値をそのまま）',
    'SECURE_AUTH_KEY'  => '…',
    'LOGGED_IN_KEY'    => '…',
    'NONCE_KEY'        => '…',
    'AUTH_SALT'        => '…',
    'SECURE_AUTH_SALT' => '…',
    'LOGGED_IN_SALT'   => '…',
    'NONCE_SALT'       => '…',
];
```

値に `'` や `\` が入っている場合は、その前に `\` を付ける（WordPress 公式のキーには通常含まれない）。

**作り直すとき（漏えいの疑い・担当者の交代など）**

1. サーバーの `private/wp-keys.php` を削除する
2. 次のアクセスで新しいキーが自動で作られる
3. その時点でログイン中の人は**全員ログアウト**される（投稿などのデータは消えない）。人の少ない時間に行う

### PHP のエラーログ（private/log/YYYY-MM-php-error.log）

wp-config.php の `WpConfig::errorLog();` で、PHP のエラーを Web 非公開の `private/log/` に月ごとに貯める。
env の `WP_ERROR_LOG`（既定 1）で ON/OFF。

| 環境 | 記録されるもの |
|---|---|
| 本番（`WP_DEBUG = 0`） | 致命的エラー（画面が真っ白・「重大なエラー」になる原因）と警告。画面には出さない |
| 開発（`WP_DEBUG = 1`） | 上に加えて Notice / Deprecated も全部（`WP_DEBUG_LOG` にこのファイルが指定される） |

- WordPress 標準の `wp-content/debug.log` は使わない（公開ディレクトリ内なので、外から読まれることがある）
- 行頭の日時は **UTC**（日本時間は +9 時間）。WordPress が PHP の時刻を UTC にするため
- 1か月分が `WP_ERROR_LOG_MAX_MB`（既定 50MB）を超えたら、その月はもう書かない（同じ警告が毎回出続けてディスクを埋めないように）。
  自動削除はしないので、古い月のファイルはときどき消す
- wp-config.php で `WP_DEBUG_LOG` を自分で define しているときは、そちらが優先（`errorLog()` は何もしない）
- **既存サイトの wp-config.php には、`define( 'WP_DEBUG', … );` の下に `WpConfig::errorLog();` の1行を足す**
  （wp-config.sample.php をコピーし直してもよい）

### 本番（FTP）に上げるとき

- `wp-config.sample.php` は**サーバーに上げない**（ひな形なので不要）
- `private/wp-keys.php` も**上げない**（サーバー上で自動生成されたものを使う。既存サイトの引き継ぎ時だけ例外）
- `private/env.ini` は最初に1回置いたら**上書きしない**（ローカルの env.ini を上げると DB 情報が開発用になる）。
  `private/env.default.ini` はソースと一緒に上げてよい
- 先に `private/` 一式と mu-plugin を置き、**最後に `wp-config.php`** を上げて切り替える
  （古い wp-config.php のままなら mu-plugin は何もしないので、置くだけなら安全）
- `whitelist.txt` は切り替えより**先に**置く（ファイルが無いと制限なし＝全員ログインできる状態になる）
- `.htaccess` は隠しファイルなので、FTP ソフトで表示されているか確認して上げる
- 切り替え後に外から確認するなら、XML-RPC の `system.listMethods` が3件になっていれば `WP_SECURITY` まで動いている

## 注意

- **`wp-config.php` の `require_once ABSPATH . 'wp-settings.php';` より下には何も書かない**。
  WP-CLI が wp-config.php を読めなくなる。処理を足すときは `private/hooks/` に置く
- **`date_default_timezone_set()` を使わない**。WordPress は PHP の既定タイムゾーンが UTC 前提で、
  変えると日時がずれる（サイトヘルスでも警告される）。日本時間が要るときは
  `new DateTimeImmutable('now', new DateTimeZone('Asia/Tokyo'))` のように明示する
- env.ini のコメントは `;`。`#` で書くと、括弧などを含む行で読み込みに失敗する
- ログインIP制限は `whitelist.txt` が無いと**エラーも出さずに全許可**になる

## 拡張のしかた

- **クラスを足す**：`private/libs/クラス名.php` に1ファイル1クラスで置くだけ（自動で読み込まれる）
- **常に有効な処理を足す**：`private/hooks/` に PHP を置くだけ（ファイル名順に読み込まれる）。
  先頭に `if (!function_exists('add_action')) { return; }` を書いておく
- **ON/OFF できる機能を足す**：
  - 既存カテゴリに足すなら、そのクラスの `ITEMS` に `機能名 => 既定値` を足して `boot()` に処理を書く
  - 新しいカテゴリなら `WpFeature` を継承したクラスを作り、`wp-boot.php` の末尾に `クラス名::boot();` を1行足す

## 関連

- **wp-kanri-backup**：`backup.php` の元になったリポジトリ（設定を `kanri/env.ini` から読む単体版）。
  こちらの `kanri/backup.php` は、設定を `private/`（env.default.ini ＋ env.ini）から読むように直した版
  （違いは設定ファイルの場所と、テーブル接頭辞に `DB_TABLE_PFX` も使える点だけ）
