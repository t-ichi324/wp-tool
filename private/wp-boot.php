<?php
/*============================================
・WordPress 共通機能の自動有効化
・public/wp-content/mu-plugins/private-boot.php から読み込む（テーマに依存しないので、テーマを替えても効き続ける）

  env.ini のカテゴリキーを 1 にすると、そのカテゴリの機能が有効になる（未記載・0 は無効）
    WP_SECURITY … セキュリティ向上   （libs/WpSecurity.php）
    WP_ADMIN_UI … 管理画面の便利機能 （libs/WpAdmin.php）
    WP_TIDY     … 表示まわりの整理   （libs/WpTidy.php）
  個別の機能と既定値は各クラスの冒頭を参照。新しいカテゴリは WpFeature を継承して下に1行足す。

  hooks/*.php … env とは無関係に常に読み込む（ログインIP制限など、止まると困るもの）。置くだけで有効
============================================*/

if (!function_exists('add_action')) { return; } // WordPress の外から読まれたときは何もしない

// 常に有効なフック（ファイル名順）
foreach (glob(PRIV_DIR . '/hooks/*.php') ?: [] as $hook) {
    require_once $hook;
}

// env.ini で ON/OFF する共通機能
WpSecurity::boot();
WpAdmin::boot();
WpTidy::boot();
