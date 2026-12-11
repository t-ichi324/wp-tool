<?php
/*============================================
・ログインIP制限のログ（hooks/login-secure.php / add-white.php で共用）

  private/log/YYYY-MM-access.log に1行1件で追記（月ごとにファイルが分かれる。自動削除はしない）
  列は空白で揃える。新しいファイルの先頭には見出し行（# で始まる）を書く。

    # 日時                 結果      IP               ユーザー      内容
    2026-12-11 11:48:36  BLOCKED   203.0.113.10     admin         許可リストにないIPのため拒否
    2026-12-11 11:50:02  SUCCESS   198.51.100.7     admin         ログイン成功

  結果の種類
    SUCCESS  … ログイン成功
    FAIL     … ユーザー名またはパスワードが違う（許可リスト内のIPから）
    BLOCKED  … 許可リストにないIPからのログインを拒否
    ADD-OK / ADD-SKIP / ADD-NG … add-white.php での許可リスト追加（成功 / 登録済み / パスワード誤り）

  ※ 日時は日本時間。date_default_timezone_set() は使わない（WordPress 全体の日時がずれるため）
  ※ ユーザー名は攻撃者が自由に入力できるので、改行などの制御文字は空白に置き換える（偽のログ行を作らせない）
============================================*/
class LoginLog{
    const TIMEZONE = 'Asia/Tokyo';
    /** 列の幅（見た目の文字数）。これより長い値はそのまま出す（列がずれるだけで欠けない） */
    const W_DATE   = 19;
    const W_RESULT = 8;
    const W_IP     = 15;
    const W_USER   = 12;

    public static function write(string $result, string $ip, string $user, string $message): void{
        $dir = PRIV_DIR . DIRECTORY_SEPARATOR . 'log';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $now  = new DateTimeImmutable('now', new DateTimeZone(self::TIMEZONE));
        $file = $dir . DIRECTORY_SEPARATOR . $now->format('Y-m') . '-access.log';

        $line = self::row(
            $now->format('Y-m-d H:i:s'),
            strtoupper($result),
            $ip,
            $user === '' ? '-' : $user,
            $message
        );
        $head = is_file($file) ? '' : self::row('# 日時', '結果', 'IP', 'ユーザー', '内容');
        file_put_contents($file, $head . $line, FILE_APPEND | LOCK_EX);
    }

    /** 1行分を組み立てる */
    private static function row(string $date, string $result, string $ip, string $user, string $message): string{
        $cols = [
            self::pad($date, self::W_DATE),
            self::pad(self::clean($result), self::W_RESULT),
            self::pad(self::clean($ip), self::W_IP),
            self::pad(self::clean($user, 40), self::W_USER),
            self::clean($message),
        ];
        return rtrim(implode('  ', $cols)) . "\n";
    }

    /** 制御文字（改行・タブ等）を空白に。長すぎる値は切り詰める */
    private static function clean(string $s, int $max = 200): string{
        $s = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $s) ?? '';
        return mb_strimwidth($s, 0, $max, '…', 'UTF-8');
    }

    /** 見た目の幅（全角=2）で右側を空白で埋める */
    private static function pad(string $s, int $width): string{
        $w = mb_strwidth($s, 'UTF-8');
        return $w >= $width ? $s : $s . str_repeat(' ', $width - $w);
    }
}
