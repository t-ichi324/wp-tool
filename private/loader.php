<?php
/*============================================
・共通ライブラリの読み込み口（public/wp-config.php から読み込む）

  private/
    loader.php      … 本ファイル
    libs/{クラス名}.php … 1ファイル1クラス（Env / Path / Url / Asset / Wp*）
    wp-boot.php     … WordPress 用の自動有効化（mu-plugins/private-boot.php から読む）
    hooks/*.php     … WordPress に処理を足すファイル（wp-boot.php が全部読む。例: ログインIP制限）
    env.ini         … 設定（git管理外。ひな形は env.ini.sample）
    whitelist.txt / log/ … ログインIP制限の許可リスト・ログ（git管理外）

  クラスは使われた時点で libs/ から自動で読み込む。
  新しいクラスは libs/ に「クラス名.php」で置くだけでよい。

============================================*/

/** web非公開の private/ の絶対パス（末尾スラッシュなし）。WP_CONTENT_DIR と同じ流儀 */
if (!defined('PRIV_DIR')) {
    define('PRIV_DIR', __DIR__);
}

spl_autoload_register(function (string $class) {
    $file = PRIV_DIR . DIRECTORY_SEPARATOR . 'libs' . DIRECTORY_SEPARATOR . $class . '.php';
    if (is_file($file)) {
        require $file;
    }
});
