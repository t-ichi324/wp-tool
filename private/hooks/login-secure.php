<?php
/*
ホワイトリスト (whitelist.txt) の使い方
------------------------------------------

この仕組みでは、WordPressのログインアクセスを
ホワイトリストに記載されたIPアドレスに制限できます。

■ ファイルの場所
   本ファイル: private/hooks/login-secure.php（private/wp-boot.php が hooks/ を自動で読み込む。env の ON/OFF とは無関係に常に有効）
   許可リスト: private/whitelist.txt（web非公開）
   画面からの追加: add-white.php（public/kanri/ など。同じ whitelist.txt / log に書き込む）

■ ファイルの書式
   - 1行に1つのIPアドレスを記載します。
   - 空行や空白行は無視されます。

■ 記述例:
   123.45.67.89
   111.222.333.44

   ※上記の場合、この2つのIPのみログインが許可されます。

■ ホワイトリストが存在しない場合
   - 制限は行われません（すべてのIPが許可されます）。

■ ホワイトリストにないIPでログイン試行があった場合
   - ログファイルに記録されます。
   - ログインはブロックされ、エラーメッセージが表示されます。

■ ログファイルの保管場所
   private/log/YYYY-MM-access.log
   例: private/log/2025-07-access.log

   ※ 月単位でファイルが作成されます。書き出しは libs/LoginLog.php（add-white.php と共用）。

■ 注意
   - IPアドレスは正確に記載してください。
   - IPが変更になる場合はファイルを更新する必要があります。
   - 複数管理者がいる場合はすべてのIPをリストに追加してください。

■ ログ例（列は空白で揃える。新しいファイルの先頭に見出し行）
   # 日時                 結果      IP               ユーザー      内容
   2025-07-05 17:03:02  BLOCKED   111.222.333.44   admin         許可リストにないIPのため拒否
   2025-07-05 17:05:10  SUCCESS   123.45.67.89     admin         ログイン成功
   2025-07-05 17:06:55  FAIL      123.45.67.89     admin         ユーザー名またはパスワードが違う
*/

if (!function_exists('add_action')) { return; } // WordPress の外から読まれたときは何もしない

add_action('wp_login', function($user_login, $user) {
    LoginLog::write('success', $_SERVER['REMOTE_ADDR'] ?? '', (string) $user_login, 'ログイン成功');
}, 10, 2);

add_action('wp_login_failed', function($username, $error = null) {
    // IP で拒否した分は authenticate 側で BLOCKED として記録済みなので、二重に書かない
    if ($error instanceof WP_Error && $error->get_error_code() === 'ip_not_allowed') { return; }
    LoginLog::write('fail', $_SERVER['REMOTE_ADDR'] ?? '', (string) $username, 'ユーザー名またはパスワードが違う');
}, 10, 2);

add_filter('authenticate', function($user, $username, $password) {
    $ip = $_SERVER['REMOTE_ADDR'];
    $whitelist_file = PRIV_DIR . '/whitelist.txt'; // add-white.php と共用

    if (file_exists($whitelist_file)) {
        $allowed_ips = file($whitelist_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $allowed_ips = array_map('trim', $allowed_ips);

        if (!in_array($ip, $allowed_ips, true)) {
            LoginLog::write('blocked', $ip, (string) $username, '許可リストにないIPのため拒否');

            return new WP_Error(
                'ip_not_allowed',
                __('このIPアドレスからのログインは許可されていません。新しい接続環境をご利用の場合は、サーバー管理者までお問い合わせください。')
            );
        }
    }

    return $user;
}, 20, 3);
