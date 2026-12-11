<?php
/*============================================
・wp-config.php 用。ログインキー（認証用のキーとソルト8つ）を private/wp-keys.php から読んで define する
・wp-config.php に秘密を書かずに済むので、wp-config.php をどのサイトでも同じひな形にできる

  使い方（wp-config.php の中で）: WpConfig::defineKeys();

  private/wp-keys.php
    - 無ければ初回アクセス時に自動で作る（英数字64文字のランダムなキー8つ）
    - あるのに中身が空・壊れている・短すぎるときは、作り直さずに止める
      （黙って作り直すと全員ログアウトされ、原因が分からなくなるため）
    - 既存サイトに入れるときは、今の wp-config.php のキーを手で書き写せば誰もログアウトされない（README 参照）
    - FTP で上げない・上書きしない（環境ごとに別のキーにするため）。サーバーを引っ越すときは一緒に持っていく

  ※ キーが変わると、その時点でログイン中の人は全員ログアウトされる（投稿などのデータは消えない）

・PHP のエラーログを private/log/YYYY-MM-php-error.log に貯める
  使い方（wp-config.php の中で、WP_DEBUG の define より後に）: WpConfig::errorLog();
  env: WP_ERROR_LOG（既定 1）/ WP_ERROR_LOG_MAX_MB（1か月分の上限。既定 50）
============================================*/

class WpConfig {
    /** WordPress が使うキーの名前 */
    const KEYS = [
        'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY',
        'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT',
    ];

    /** これより短いキーは弱いとみなして止める（自動生成は64文字、WordPress 公式のキーも64文字） */
    const MIN_LENGTH = 32;

    /** キーのファイル（web非公開の private/ の中） */
    public static function keyFile(): string {
        return PRIV_DIR . DIRECTORY_SEPARATOR . 'wp-keys.php';
    }

    /** wp-keys.php を読み（無ければ作り）、問題なければ8つとも define する */
    public static function defineKeys(): void {
        $file = self::keyFile();
        if (!is_file($file)) {
            self::generate($file);
        }

        $keys = include $file;
        if (!is_array($keys)) {
            self::stop("private/wp-keys.php の中身が壊れています（キーの一覧を返していません）。\n" .
                       '自動で作り直すには、このファイルを削除してください（全員ログアウトされます）。');
        }

        $bad = [];
        foreach (self::KEYS as $name) {
            $value = $keys[$name] ?? null;
            if (!is_string($value) || strlen(trim($value)) < self::MIN_LENGTH) {
                $bad[] = $name;
            }
        }
        if ($bad) {
            self::stop('private/wp-keys.php のキーが未設定か、短すぎます: ' . implode(', ', $bad) . "\n" .
                       '自動で作り直すには、このファイルを削除してください（全員ログアウトされます）。');
        }

        foreach (self::KEYS as $name) {
            if (!defined($name)) {
                define($name, $keys[$name]);
            }
        }
    }

    /**
     * キーを作って wp-keys.php に書く。
     * 同時に2つのアクセスが来ても作るのは1回だけ（一時ファイルに全部書いてから、
     * 「無いときだけ作れる」link() で置く。先を越されたら相手のファイルを使う）
     */
    private static function generate(string $file): void {
        $keys = [];
        foreach (self::KEYS as $name) {
            $keys[$name] = bin2hex(random_bytes(32));
        }

        $now = (new DateTimeImmutable('now', new DateTimeZone('Asia/Tokyo')))->format('Y-m-d H:i:s');
        $php = "<?php\n"
             . "// WordPress のログインキー（{$now} に自動生成。private/libs/WpConfig.php）\n"
             . "// ・FTP で上げない・上書きしない（環境ごとに別のキー）。サーバーを引っ越すときは一緒に持っていく\n"
             . "// ・キーが変わると全員ログアウトされる。作り直すときはこのファイルを削除する（次のアクセスで再生成）\n"
             . 'return ' . var_export($keys, true) . ";\n";

        $tmp = $file . '.tmp-' . bin2hex(random_bytes(6));
        if (@file_put_contents($tmp, $php, LOCK_EX) === false) {
            self::stop("private/wp-keys.php を作れませんでした（private/ に書き込めません）。\n" .
                       'private/ の書き込み権限を確認するか、README の手順で wp-keys.php を手で作ってください。');
        }
        @chmod($tmp, 0600);

        $placed = @link($tmp, $file);          // 既にあれば失敗する（＝先を越された）
        if (!$placed && !is_file($file)) {
            $placed = @rename($tmp, $file);    // link が使えない環境向けの予備
        }
        if (is_file($tmp)) {
            @unlink($tmp);
        }
        if (!is_file($file)) {
            self::stop("private/wp-keys.php を作れませんでした。\n" .
                       'private/ の書き込み権限を確認するか、README の手順で wp-keys.php を手で作ってください。');
        }
    }

    /**
     * PHP のエラーを private/log/YYYY-MM-php-error.log（Web 非公開・月ごと）に書くようにする。
     * wp-config.php から呼ぶので、プラグイン・テーマの読み込み中のエラーも拾える。
     *
     *   本番（WP_DEBUG = 0）… 致命的エラー・警告を記録（画面には出さない）。Notice / Deprecated は WordPress の設定で出ない
     *   開発（WP_DEBUG = 1）… Notice / Deprecated も含めて全部記録（WP_DEBUG_LOG にこのファイルを指定）
     *
     * ・WordPress 標準の wp-content/debug.log は公開ディレクトリ内で外から読めることがあるので使わない
     * ・WP_DEBUG_LOG を wp-config.php で自分で define しているときは、そちらに任せて何もしない
     * ・その月のファイルが WP_ERROR_LOG_MAX_MB を超えたら、月が替わるまで書かない（サーバー標準のログに戻る）
     * ・行頭の日時は UTC（WordPress が PHP の時刻を UTC にするため）。日本時間は +9 時間
     */
    public static function errorLog(): void {
        if (!Env::bool('WP_ERROR_LOG', true) || defined('WP_DEBUG_LOG')) {
            return;
        }

        $dir = PRIV_DIR . DIRECTORY_SEPARATOR . 'log';
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return;   // 書けないときはサーバー標準のログのまま（サイトは止めない）
        }
        $month = (new DateTimeImmutable('now', new DateTimeZone('Asia/Tokyo')))->format('Y-m');
        $file  = $dir . DIRECTORY_SEPARATOR . $month . '-php-error.log';

        $maxMb = (int) Env::get('WP_ERROR_LOG_MAX_MB', '50');
        if ($maxMb > 0 && is_file($file) && filesize($file) > $maxMb * 1024 * 1024) {
            return;
        }

        ini_set('log_errors', '1');
        ini_set('error_log', $file);
        if (defined('WP_DEBUG') && WP_DEBUG) {
            define('WP_DEBUG_LOG', $file);   // WordPress・プラグインにもこのファイルを使わせる
        }
    }

    /** WordPress を読み込む前なので wp_die() は使えない。画面と CLI の両方で読める形で止める */
    private static function stop(string $message): void {
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, $message . "\n");
            exit(1);
        }
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo "設定エラー\n\n", $message, "\n";
        exit;
    }
}
