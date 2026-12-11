<?php
/*============================================
・ログインIP制限の許可リスト（private/whitelist.txt）に、今アクセスしているIPを追加する画面
・ログインを止められた人に、このURLを開いてパスワードを入れてもらう運用を想定

  パスワードは private/env.ini の WHITELIST_ADD_PASSWORD（未設定・空ならこの画面は使えない）
    {Ymd} は今日の日付（日本時間）に置き換わる。日ごとに変わるパスワードにできる
    例: WHITELIST_ADD_PASSWORD = "site-{Ymd}!"   → 2026-12-11 なら site-20261211!
    ※ 記号を含むので値は必ず "" で囲む

  許可リスト・ログは hooks/login-secure.php と共用（ログは private/log/YYYY-MM-access.log、ADD-OK などの行）
============================================*/

// web非公開の private/ を読む（kanri → public → プロジェクトルート の2階層上）
require_once dirname(__DIR__, 2) . '/private/loader.php'; // PRIV_DIR を定義

$WHITELIST_FILE = PRIV_DIR . '/whitelist.txt';

$today    = (new DateTimeImmutable('now', new DateTimeZone('Asia/Tokyo')))->format('Ymd');
$template = (string) Env::get('WHITELIST_ADD_PASSWORD', '');
$PASSWORD = str_replace('{Ymd}', $today, $template);

$ip      = $_SERVER['REMOTE_ADDR'] ?? '';
$message = '';
$status  = '';

if ($PASSWORD === '') {
    http_response_code(403);
    $message = 'この画面は無効です（private/env.ini の WHITELIST_ADD_PASSWORD が未設定）。';
    $status  = 'error';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pass = (string) ($_POST['password'] ?? '');

    if (!hash_equals($PASSWORD, $pass)) {
        LoginLog::write('add-ng', $ip, '', '許可リスト追加: パスワード誤り（add-white.php）');
        $message = 'パスワードが正しくありません。';
        $status  = 'error';
    } elseif (filter_var($ip, FILTER_VALIDATE_IP) === false) {
        $message = '接続元IPを判定できませんでした。';
        $status  = 'error';
    } else {
        $ips = [];
        if (is_file($WHITELIST_FILE)) {
            $ips = array_map('trim', file($WHITELIST_FILE, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
        }

        if (!in_array($ip, $ips, true)) {
            file_put_contents($WHITELIST_FILE, $ip . PHP_EOL, FILE_APPEND | LOCK_EX);
            LoginLog::write('add-ok', $ip, '', '許可リストに追加（add-white.php）');
            $message = "IP {$ip} を許可リストに追加しました。";
            $status  = 'success';
        } else {
            LoginLog::write('add-skip', $ip, '', '許可リスト追加: 登録済み（add-white.php）');
            $message = "IP {$ip} は既に登録されています。";
            $status  = 'info';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="utf-8">
<meta name="robots" content="noindex, nofollow">
<title>IP許可リスト追加</title>
</head>
<body>

<h1>IP許可リスト追加</h1>

<?php if ($message): ?>
    <p style="color:<?= $status === 'error' ? 'red' : 'green' ?>">
        <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
    </p>
<?php endif; ?>

<?php if ($PASSWORD !== ''): ?>
<p>現在の接続元IP: <strong><?= htmlspecialchars($ip, ENT_QUOTES, 'UTF-8') ?></strong></p>

<form method="post">
    <label>
        追加用パスワード<br>
        <input type="password" name="password" required>
    </label>
    <br><br>
    <button type="submit">このIPを追加</button>
</form>
<?php endif; ?>

</body>
</html>
