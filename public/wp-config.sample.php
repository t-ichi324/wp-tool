<?php
/*============================================
・wp-config.php のひな形（wp-tool）。このファイルを wp-config.php にコピーするだけで使える（編集不要）
・秘密（DB 情報・ログインキー）は1つも書かない。web非公開の private/ から読む
  （DB 情報は private/env.ini、ログインキーは private/wp-keys.php。wp-keys.php は無ければ自動で作られる）
  → wp-config.php はどのサイトでも同じ中身になり、git に入れても安全

  設定の手順は README の「新しいサイトの設定手順」を参照
============================================*/

/** web非公開の private/（public の親）を読む。PRIV_DIR 定数とクラスの自動読み込み */
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . "private" . DIRECTORY_SEPARATOR . "loader.php";

// ** データベース（env.ini の DB_*） ** //
define( 'DB_NAME',     Env::get("DB_NAME"));
define( 'DB_USER',     Env::get("DB_USER"));
define( 'DB_PASSWORD', Env::get("DB_PASSWORD"));
define( 'DB_HOST',     Env::get("DB_HOST", 'localhost'));
define( 'DB_CHARSET',  Env::get("DB_CHARSET", 'utf8mb4'));
define( 'DB_COLLATE',  Env::get("DB_COLLATE", ''));

// ** ログインキー（private/wp-keys.php。無ければ自動生成、壊れていればここで止まる） ** //
WpConfig::defineKeys();

/** テーブル接頭辞（env.ini の DB_TABLE_PFX）。インストール後に変えるとサイトが未インストール扱いになる */
$table_prefix = Env::get("DB_TABLE_PFX", "wp_");

/** デバッグ表示（env.ini の WP_DEBUG。本番は 0、開発環境だけ 1） */
define( 'WP_DEBUG', Env::bool("WP_DEBUG"));

/** PHP のエラーログを private/log/YYYY-MM-php-error.log に貯める（env の WP_ERROR_LOG。既定で有効） */
WpConfig::errorLog();

/* 独自の設定はこの間に書く */



/* 編集はここまで */

/** WordPress のディレクトリの絶対パス */
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

/** WordPress の読み込み */
require_once ABSPATH . 'wp-settings.php';

// ※ ここより下には何も書かない（WP-CLI が読めなくなる）。
//    ログインIP制限などの追加処理は private/hooks/ に置く（mu-plugins/private-boot.php → private/wp-boot.php が読み込む）
