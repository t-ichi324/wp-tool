<?php
/*============================================
・WordPress セキュリティ向上（env.ini: WP_SECURITY = 1 で有効）

  機能（WP_SECURITY_{機能名} = 0 で個別に停止）
    XMLRPC_OFF       … XML-RPC を停止（総当たり・ピンバック悪用の入口を閉じる）
    REST_LOGIN_ONLY  … 未ログインは REST API 不可（REST を使うフォーム系プラグインと相性注意）
    REST_USERS_HIDE  … REST API のユーザー一覧・個別ユーザーを非公開
    AUTHOR_SCAN      … /?author=N でのユーザー名の列挙をトップへリダイレクト
    HIDE_VERSION     … WP バージョン表記（head の generator・フィード）を消す
    FILE_EDIT_OFF    … 管理画面のテーマ/プラグイン編集を禁止（管理者アカウントを奪われたときの被害を抑える）

  確認方法
    /wp-json/wp/v2/users … 未ログインで 401 / 404 ならOK
    /xmlrpc.php          … POST しても「XML-RPC サービスは無効」等ならOK
    /?author=1           … トップへリダイレクトされればOK
============================================*/
class WpSecurity extends WpFeature{
    const CATEGORY = 'WP_SECURITY';
    const ITEMS = [
        'XMLRPC_OFF'      => true,
        'REST_LOGIN_ONLY' => true,
        'REST_USERS_HIDE' => true,
        'AUTHOR_SCAN'     => true,
        'HIDE_VERSION'    => true,
        'FILE_EDIT_OFF'   => true,
    ];

    protected static function apply(): void{
        if (static::on('XMLRPC_OFF')) {
            add_filter('xmlrpc_enabled', '__return_false');
            add_filter('xmlrpc_methods', fn() => []);   // ピンバック等の認証不要メソッドも止める
            add_filter('wp_headers', function ($headers) { unset($headers['X-Pingback']); return $headers; });
        }

        if (static::on('REST_LOGIN_ONLY')) {
            add_filter('rest_authentication_errors', function ($result) {
                if (!empty($result)) { return $result; }
                if (!is_user_logged_in()) {
                    return new WP_Error('rest_cannot_access', 'REST API restricted.', ['status' => rest_authorization_required_code()]);
                }
                return $result;
            });
        }

        if (static::on('REST_USERS_HIDE')) {
            add_filter('rest_endpoints', function ($endpoints) {
                if (is_user_logged_in()) { return $endpoints; }
                foreach (array_keys($endpoints) as $route) {
                    if (str_starts_with($route, '/wp/v2/users')) { unset($endpoints[$route]); }
                }
                return $endpoints;
            });
        }

        if (static::on('AUTHOR_SCAN')) {
            add_action('init', function () {
                if (!is_admin() && isset($_GET['author'])) {
                    wp_safe_redirect(home_url('/'));
                    exit;
                }
            });
        }

        if (static::on('HIDE_VERSION')) {
            remove_action('wp_head', 'wp_generator');
            add_filter('the_generator', '__return_empty_string');   // フィードの <generator> も消す
        }

        if (static::on('FILE_EDIT_OFF') && !defined('DISALLOW_FILE_EDIT')) {
            define('DISALLOW_FILE_EDIT', true);
        }
    }
}
