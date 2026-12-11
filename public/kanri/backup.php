<?php
/*============================================
・シンプルバックアップスクリプト（DB / テーマ / uploads / プラグイン）

【概要】
  private/env.default.ini ＋ private/env.ini（WordPress と共用の設定ファイル。同じキーは env.ini が優先）
  から設定を読み込み、以下を保存する。以下「env.ini」と書いているキーは、どちらに書いてもよい。
    DB      → mysqldump で .sql
    テーマ  → 使用中テーマ（子テーマなら親も）をテーマごとに .zip
    uploads → wp-content/uploads を .zip
    プラグイン → wp-content/plugins を .zip
  それぞれ env.ini の BACKUP_DB / BACKUP_THEME / BACKUP_UPLOADS / BACKUP_PLUGINS で
  有効(1) / 無効(0) を切り替えられる（未記載なら有効）。無効にした対象は画面に出ず実行もされない。
  WordPress を起動せず単体で動くため、WP以外の環境でも DB バックアップに流用できる。

【フォルダ構成】
  public/kanri/
    backup.php      … 本スクリプト
    .htaccess       … ディレクトリ一覧を禁止し、env.ini / .log への直接アクセスを拒否（保険）
  private/          … web非公開（public の親）。WordPress と共用
    env.default.ini … サイト共通の設定（バックアップ対象など。秘密は書かない。無くてもよい）
    env.ini         … 環境ごとの設定（DB接続情報・トークン等。git管理外。必須）
    *.sample        … それぞれのひな形
  保存先（デフォルト）: プロジェクトルート（public の親 = web非公開）
    -backup/database/YYYYMMDD_HHMMSS.sql
    -backup/theme/{テーマ名}_YYYYMMDD_HHMMSS.zip
    -backup/uploads/uploads_YYYYMMDD_HHMMSS.zip
    -backup/plugins/plugins_YYYYMMDD_HHMMSS.zip
  ※ 自動削除はしないので、古いものは手動で削除する。
  ※ -backup/ と各サブフォルダには、作成時にアクセス拒否の .htaccess を自動で置く
    （保存先を誤って公開領域にした場合の保険。既にあれば上書きしない。nginx では効かない）。

【使い方】
  画面: https://example.com/kanri/backup.php
        トークンを入力し、データベース / テーマ / uploads / プラグイン / すべて のボタンで実行。
        種類ごとに新しい順で5件の履歴を表示。
  CLI : php backup.php [db|theme|uploads|plugins|all]   ※ 省略時は all（有効な対象のみ）
  cron: CLI で実行する（URL からの実行は廃止）。例（さくら）:
        /usr/local/bin/php /home/xxx/www/kanri/backup.php db

【実行ログ】
  -backup/backup.log に1行1件で追記する（env.ini の LOG_FILE で変更可）。形式はタブ区切りで
    日時  IP（CLIは "CLI"）  対象  結果(OK / NG / DENY)  内容
  記録するのは、バックアップの実行・トークン誤り・許可外IPからのアクセス。画面を開いただけでは記録しない。
  ログは自動では削除・分割しないので、大きくなったら手動で消す。

【セキュリティ】
  ・画面からの実行には env.ini の ACCESS_TOKEN が必須（未設定なら画面は使えない）。
  ・env.ini の ALLOWED_IPS を設定すると、画面へのアクセスをそのIPに限定できる。
    カンマ区切り・範囲指定（203.0.113.0/24）・IPv6 に対応。空なら制限なし。
    判定は接続元IP（REMOTE_ADDR）のみ。偽装可能な X-Forwarded-For は見ない。
    許可外からは「Forbidden (your IP: x.x.x.x)」と表示されるので、自分のIP確認にも使える。
    固定IPでない回線ではIPが変わると締め出されるので、その場合はサーバー上で env.ini を直す。
  ・CLI / cron はサーバーにログインできる人しか実行できないため、トークン・IP制限の対象外。
  ・DBパスワードはコマンドライン引数ではなく環境変数 MYSQL_PWD で mysqldump に渡す。

【他環境への流用】
  1. public/kanri/ フォルダをそのままコピー
  2. private/env.ini.sample を private/env.ini にコピーし、DB接続情報・ACCESS_TOKEN・ALLOWED_IPS を設定
     （private/ は public と同じ階層に置く。WordPress 以外ならバックアップ設定の部分だけでよい）
  3. 配置の階層が違う場合は env.ini の BACKUP_DIR / WP_DIR を指定

【注意・ハマりどころ】
  ・env.ini のコメントは「;」で書く。「#」行に括弧などがあると parse_ini_file が失敗する。
  ・mysqldump は --no-tablespaces 付きで実行（共用サーバーで PROCESS 権限が無い警告を回避）。
  ・日時は env.ini の TIMEZONE（デフォルト Asia/Tokyo）。サーバーがUTCでもずれない。
  ・zip は画像・動画・PDF 等を無圧縮で格納して処理を軽くしている。
    Thumbs.db / .DS_Store / desktop.ini は含めない。
  ・uploads が数GBになると Web 経由ではサーバーの実行時間制限で切れることがある。
    その場合は CLI（php backup.php uploads）で実行する。
  ・PHP 7.4 以上、zip 拡張（テーマ/uploads/プラグイン）、mysqli 拡張（テーマ自動判定）が必要。

---
・Created: t.ichikawa / 2026-10-21
============================================*/

declare(strict_types=1);

const LIST_LIMIT = 5;
const TARGETS = ['db' => 'データベース', 'theme' => 'テーマ', 'uploads' => 'uploads', 'plugins' => 'プラグイン'];
const SUBDIRS = ['db' => 'database', 'theme' => 'theme', 'uploads' => 'uploads', 'plugins' => 'plugins'];
const EXTS = ['db' => 'sql', 'theme' => 'zip', 'uploads' => 'zip', 'plugins' => 'zip'];
const ENABLE_KEYS = ['db' => 'BACKUP_DB', 'theme' => 'BACKUP_THEME', 'uploads' => 'BACKUP_UPLOADS', 'plugins' => 'BACKUP_PLUGINS'];
const ZIP_SKIP_FILES = ['Thumbs.db', '.DS_Store', 'desktop.ini'];
// 既に圧縮済みの形式は無圧縮で格納して処理時間を抑える
const ZIP_STORE_EXT = '/\.(jpe?g|png|gif|webp|avif|heic|mp4|m4v|mov|webm|mp3|m4a|pdf|zip|gz|rar|7z)$/i';

$isCli = (PHP_SAPI === 'cli');

function fail(string $message, int $status = 500): void {
    global $isCli;
    if ($isCli) {
        fwrite(STDERR, $message . "\n");
        exit(1);
    }
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    exit($message);
}

// web非公開の private/（kanri→public→ルート の2階層上）。loader.php が PRIV_DIR を定義する（WordPress には依存しない）
$loader = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'loader.php';
if (!is_file($loader)) {
    fail('private/loader.php が見つかりません。private/ を public と同じ階層に置いてください。');
}
require_once $loader;

// 設定は private/env.default.ini（サイト共通）＋ private/env.ini（環境ごと。こちらが優先）。WordPress と共用
if (!is_file(PRIV_DIR . DIRECTORY_SEPARATOR . 'env.ini')) {
    fail('private/env.ini が見つかりません。private/env.ini.sample を参考に作成してください。');
}
$ini = Env::all();
if ($errors = Env::errors()) {
    fail('private/' . implode('・private/', $errors) . ' の読み込みに失敗しました。コメントは「;」で記述してください。');
}

function env(array $ini, string $key, string $default = ''): string {
    return isset($ini[$key]) && $ini[$key] !== '' ? (string)$ini[$key] : $default;
}

function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

/** 絶対パスはそのまま、相対パスはこのスクリプトのフォルダ基準 */
function resolvePath(string $path): string {
    return substr($path, 0, 1) === '/' ? $path : __DIR__ . DIRECTORY_SEPARATOR . $path;
}

date_default_timezone_set(env($ini, 'TIMEZONE', 'Asia/Tokyo'));

// 保存先: デフォルトはドキュメントルート外（kanri→public→ルート、2階層上）の -backup/
$backupRoot = resolvePath(env($ini, 'BACKUP_DIR', dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . '-backup'));
// WordPress のルート（wp-content のある場所）: デフォルトは kanri の親
$wpDir = resolvePath(env($ini, 'WP_DIR', dirname(__DIR__)));
// 実行ログ: デフォルトは保存先ルートの backup.log（そのフォルダには .htaccess を置く）
$logFile = resolvePath(env($ini, 'LOG_FILE', $backupRoot . DIRECTORY_SEPARATOR . 'backup.log'));
$clientIp = $isCli ? 'CLI' : (string)($_SERVER['REMOTE_ADDR'] ?? '');
$log = function (string $action, string $status, string $detail = '') use ($logFile, $backupRoot, $clientIp): void {
    writeLog($logFile, dirname($logFile) === $backupRoot, $clientIp, $action, $status, $detail);
};

function targetDir(string $backupRoot, string $target): string {
    return $backupRoot . DIRECTORY_SEPARATOR . SUBDIRS[$target];
}

// 保存先が誤って公開領域に置かれても中身を取得されないよう、各フォルダに置く
const DENY_HTACCESS = <<<'HTACCESS'
<IfModule mod_authz_core.c>
    Require all denied
</IfModule>
<IfModule !mod_authz_core.c>
    Order Deny,Allow
    Deny from all
</IfModule>

HTACCESS;

/** フォルダにアクセス拒否の .htaccess を置く（既にあれば何もしない） */
function protectDir(string $dir): ?string {
    $htaccess = $dir . DIRECTORY_SEPARATOR . '.htaccess';
    if (!file_exists($htaccess) && @file_put_contents($htaccess, DENY_HTACCESS) === false) {
        return '保護用の .htaccess を作成できません: ' . $htaccess;
    }
    return null;
}

/** 保存先（$dir とその親 = バックアップのルート）を作成し、無ければ .htaccess を置く */
function ensureDir(string $dir): ?string {
    if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
        return '保存先ディレクトリを作成できません: ' . $dir;
    }
    return protectDir(dirname($dir)) ?? protectDir($dir);
}

/** ログ1行分の値から改行・タブ等を除く（行やカラムを偽造されないように） */
function logValue(string $s, int $maxLen = 2000): string {
    $s = preg_replace('/\s*[\r\n]+\s*/', ' / ', $s);
    $s = preg_replace('/[\x00-\x1F\x7F]/', ' ', $s);
    $s = trim($s);
    return function_exists('mb_strcut') ? mb_strcut($s, 0, $maxLen, 'UTF-8') : substr($s, 0, $maxLen);
}

/** 実行ログを1行追記する。ログの失敗でバックアップ自体は止めない */
function writeLog(string $logFile, bool $protect, string $ip, string $action, string $status, string $detail = ''): void {
    $dir = dirname($logFile);
    if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
        return;
    }
    if ($protect) {
        protectDir($dir);
    }
    $line = implode("\t", [date('Y-m-d H:i:s'), logValue($ip, 64), logValue($action, 32), $status, logValue($detail)]);
    @file_put_contents($logFile, $line . "\n", FILE_APPEND | LOCK_EX);
}

/** 同じ秒に実行して名前が重なった場合は _2, _3 … を付ける */
function uniquePath(string $dir, string $base, string $ext): string {
    $path = $dir . DIRECTORY_SEPARATOR . "{$base}.{$ext}";
    for ($i = 2; file_exists($path); $i++) {
        $path = $dir . DIRECTORY_SEPARATOR . "{$base}_{$i}.{$ext}";
    }
    return $path;
}

function formatSize(int $bytes): string {
    if ($bytes >= 1073741824) {
        return round($bytes / 1073741824, 2) . ' GB';
    }
    if ($bytes >= 1048576) {
        return round($bytes / 1048576, 1) . ' MB';
    }
    return round($bytes / 1024, 1) . ' KB';
}

/** @return array{ok:bool, message:string} */
function backupDb(array $ini, string $dir): array {
    $dbName = env($ini, 'DB_NAME');
    $dbUser = env($ini, 'DB_USER');
    if ($dbName === '' || $dbUser === '') {
        return ['ok' => false, 'message' => '[DB] env.ini に DB_NAME / DB_USER を設定してください。'];
    }
    if ($err = ensureDir($dir)) {
        return ['ok' => false, 'message' => '[DB] ' . $err];
    }

    $outputFile = uniquePath($dir, date('Ymd_His'), 'sql');

    // --no-tablespaces: 共用サーバー等で PROCESS 権限が無い場合の警告を回避
    $cmd = sprintf(
        '%s --host=%s --port=%s --user=%s --single-transaction --quick --no-tablespaces --routines --events %s > %s',
        escapeshellcmd(env($ini, 'MYSQLDUMP_PATH', 'mysqldump')),
        escapeshellarg(env($ini, 'DB_HOST', 'localhost')),
        escapeshellarg(env($ini, 'DB_PORT', '3306')),
        escapeshellarg($dbUser),
        escapeshellarg($dbName),
        escapeshellarg($outputFile)
    );

    // パスワードはコマンドラインに出さず環境変数で渡す
    $procEnv = array_merge(getenv(), ['MYSQL_PWD' => env($ini, 'DB_PASSWORD')]);
    $process = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $procEnv);
    if (!is_resource($process)) {
        return ['ok' => false, 'message' => '[DB] mysqldump プロセスの起動に失敗しました。'];
    }
    stream_get_contents($pipes[1]);
    $stderr = trim((string)stream_get_contents($pipes[2]));
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);

    if ($exitCode !== 0 || !file_exists($outputFile) || filesize($outputFile) === 0) {
        if (file_exists($outputFile)) {
            unlink($outputFile);
        }
        $msg = "[DB] バックアップに失敗しました (exit code: {$exitCode})";
        if ($stderr !== '') {
            $msg .= "\n" . $stderr;
        }
        return ['ok' => false, 'message' => $msg];
    }

    $msg = '[DB] 完了: ' . basename($outputFile) . ' (' . formatSize(filesize($outputFile)) . ')';
    if ($stderr !== '') {
        $msg .= "\n警告: " . $stderr;
    }
    return ['ok' => true, 'message' => $msg];
}

/** $srcDir を $rootName/ 以下に格納した zip を作る。失敗時はエラーメッセージを返す */
function zipDirectory(string $srcDir, string $outputFile, string $rootName): ?string {
    $zip = new ZipArchive();
    if ($zip->open($outputFile, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
        return 'zip ファイルを作成できません: ' . $outputFile;
    }
    $baseLen = strlen(rtrim($srcDir, '/\\')) + 1;
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($srcDir, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($files as $file) {
        if (!$file->isFile() || in_array($file->getFilename(), ZIP_SKIP_FILES, true)) {
            continue;
        }
        $local = $rootName . '/' . str_replace('\\', '/', substr($file->getPathname(), $baseLen));
        $zip->addFile($file->getPathname(), $local);
        if (preg_match(ZIP_STORE_EXT, $local)) {
            $zip->setCompressionName($local, ZipArchive::CM_STORE);
        }
    }
    if (!$zip->close()) {
        if (file_exists($outputFile)) {
            unlink($outputFile);
        }
        return 'zip の書き込みに失敗しました: ' . $zip->getStatusString();
    }
    return null;
}

/** DB の options から使用中テーマ（子テーマ・親テーマ）を取得 */
function detectThemes(array $ini): array {
    if (!class_exists(mysqli::class)) {
        return [];
    }
    // WordPress 用の DB_TABLE_PFX を共用（DB_TABLE_PREFIX があればそちらを優先）
    $prefix = env($ini, 'DB_TABLE_PREFIX', env($ini, 'DB_TABLE_PFX', 'wp_'));
    if (!preg_match('/^\w+$/', $prefix)) {
        return [];
    }
    mysqli_report(MYSQLI_REPORT_OFF);
    $db = @new mysqli(
        env($ini, 'DB_HOST', 'localhost'),
        env($ini, 'DB_USER'),
        env($ini, 'DB_PASSWORD'),
        env($ini, 'DB_NAME'),
        (int)env($ini, 'DB_PORT', '3306')
    );
    if ($db->connect_errno) {
        return [];
    }
    $themes = [];
    $res = $db->query("SELECT option_value FROM `{$prefix}options` WHERE option_name IN ('stylesheet', 'template')");
    if ($res) {
        while ($row = $res->fetch_row()) {
            $themes[] = (string)$row[0];
        }
    }
    $db->close();
    return array_values(array_unique($themes));
}

/** @return array{ok:bool, message:string} */
function backupThemes(array $ini, string $dir, string $wpDir): array {
    $setting = env($ini, 'THEMES');
    $themes = $setting !== ''
        ? array_values(array_filter(array_map('trim', explode(',', $setting))))
        : detectThemes($ini);
    if ($themes === []) {
        return ['ok' => false, 'message' => '[テーマ] 対象テーマを特定できません。env.ini の THEMES にテーマ名を指定してください。'];
    }
    if ($err = ensureDir($dir)) {
        return ['ok' => false, 'message' => '[テーマ] ' . $err];
    }

    $ok = true;
    $lines = [];
    $timestamp = date('Ymd_His');
    foreach ($themes as $theme) {
        $src = $wpDir . DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'themes' . DIRECTORY_SEPARATOR . $theme;
        if (!preg_match('/^[\w.-]+$/', $theme) || !is_dir($src)) {
            $ok = false;
            $lines[] = "[テーマ] {$theme}: テーマフォルダが見つかりません";
            continue;
        }
        $out = uniquePath($dir, "{$theme}_{$timestamp}", 'zip');
        if ($err = zipDirectory($src, $out, $theme)) {
            $ok = false;
            $lines[] = "[テーマ] {$theme}: {$err}";
            continue;
        }
        $lines[] = '[テーマ] 完了: ' . basename($out) . ' (' . formatSize(filesize($out)) . ')';
    }
    return ['ok' => $ok, 'message' => implode("\n", $lines)];
}

/** wp-content 直下のフォルダ（uploads / plugins）を丸ごと zip にする */
function backupWpContentFolder(string $folder, string $label, string $dir, string $wpDir): array {
    $src = $wpDir . DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . $folder;
    if (!is_dir($src)) {
        return ['ok' => false, 'message' => "[{$label}] フォルダが見つかりません: " . $src];
    }
    if ($err = ensureDir($dir)) {
        return ['ok' => false, 'message' => "[{$label}] " . $err];
    }
    $out = uniquePath($dir, $folder . '_' . date('Ymd_His'), 'zip');
    if ($err = zipDirectory($src, $out, $folder)) {
        return ['ok' => false, 'message' => "[{$label}] " . $err];
    }
    return ['ok' => true, 'message' => "[{$label}] 完了: " . basename($out) . ' (' . formatSize(filesize($out)) . ')'];
}

/** env.ini で有効になっている対象。未記載は有効、0 / off / false / 空 は無効 */
function enabledTargets(array $ini): array {
    $enabled = [];
    foreach (ENABLE_KEYS as $t => $key) {
        if (!array_key_exists($key, $ini) || !in_array(trim((string)$ini[$key]), ['', '0'], true)) {
            $enabled[] = $t;
        }
    }
    return $enabled;
}

/** @return array{ok:bool, message:string} */
function runBackup(string $target, array $ini, string $backupRoot, string $wpDir): array {
    $targets = $target === 'all' ? enabledTargets($ini) : [$target];
    if (!class_exists(ZipArchive::class) && array_diff($targets, ['db']) !== []) {
        return ['ok' => false, 'message' => 'PHP の zip 拡張が無効なため zip を作成できません。'];
    }
    set_time_limit(0);
    ignore_user_abort(true);

    $ok = true;
    $messages = [];
    foreach ($targets as $t) {
        $dir = targetDir($backupRoot, $t);
        if ($t === 'db') {
            $r = backupDb($ini, $dir);
        } elseif ($t === 'theme') {
            $r = backupThemes($ini, $dir, $wpDir);
        } else {
            $r = backupWpContentFolder($t, TARGETS[$t], $dir, $wpDir);
        }
        $ok = $ok && $r['ok'];
        $messages[] = $r['message'];
    }
    return ['ok' => $ok, 'message' => implode("\n", $messages)];
}

/** @return list<array{name:string, mtime:int, size:int}> */
function listBackups(string $dir, string $ext, int $limit): array {
    $files = glob($dir . DIRECTORY_SEPARATOR . '*.' . $ext) ?: [];
    $items = array_map(fn($f) => [
        'name' => basename($f),
        'mtime' => (int)filemtime($f),
        'size' => (int)filesize($f),
    ], $files);
    usort($items, fn($a, $b) => [$b['mtime'], $b['name']] <=> [$a['mtime'], $a['name']]);
    return array_slice($items, 0, $limit);
}

/** $ip が "1.2.3.4" / "1.2.3.0/24" / IPv6 形式の $rule に含まれるか */
function ipInRange(string $ip, string $rule): bool {
    [$net, $bits] = array_pad(explode('/', $rule, 2), 2, null);
    $ipBin = @inet_pton($ip);
    $netBin = @inet_pton($net);
    if ($ipBin === false || $netBin === false || strlen($ipBin) !== strlen($netBin)) {
        return false;
    }
    $maxBits = strlen($ipBin) * 8;
    if ($bits === null) {
        $bits = $maxBits;
    } elseif (preg_match('/^\d+$/', $bits) && (int)$bits <= $maxBits) {
        $bits = (int)$bits;
    } else {
        return false;
    }
    $bytes = intdiv($bits, 8);
    if (substr($ipBin, 0, $bytes) !== substr($netBin, 0, $bytes)) {
        return false;
    }
    $rem = $bits % 8;
    if ($rem === 0) {
        return true;
    }
    $mask = chr((0xFF << (8 - $rem)) & 0xFF);
    return ($ipBin[$bytes] & $mask) === ($netBin[$bytes] & $mask);
}

function ipAllowed(string $ip, string $list): bool {
    foreach (array_filter(array_map('trim', explode(',', $list))) as $rule) {
        if (ipInRange($ip, $rule)) {
            return true;
        }
    }
    return false;
}

$enabled = enabledTargets($ini);
if ($enabled === []) {
    fail('env.ini ですべてのバックアップ対象が無効になっています（BACKUP_DB 等）。');
}
$validTarget = fn($t) => is_string($t) && ($t === 'all' || in_array($t, $enabled, true));

// ===== CLI =====
if ($isCli) {
    $target = $argv[1] ?? 'all';
    if (!$validTarget($target)) {
        fail('使い方: php backup.php [' . implode('|', $enabled) . '|all]（env.ini で有効な対象のみ）');
    }
    $r = runBackup($target, $ini, $backupRoot, $wpDir);
    $log($target, $r['ok'] ? 'OK' : 'NG', $r['message']);
    $r['ok'] ? print($r['message'] . "\n") : fail($r['message']);
    exit;
}

// ===== Web =====
// X-Forwarded-For は偽装できるため REMOTE_ADDR のみで判定する
$allowedIps = env($ini, 'ALLOWED_IPS');
if ($allowedIps !== '' && !ipAllowed($clientIp, $allowedIps)) {
    $log((string)($_POST['target'] ?? 'access'), 'DENY', '許可されていないIP');
    fail('Forbidden (your IP: ' . $clientIp . ')', 403);
}

$accessToken = env($ini, 'ACCESS_TOKEN');
if ($accessToken === '') {
    fail('env.ini に ACCESS_TOKEN を設定してください（Web実行には必須です）。', 403);
}
$tokenOk = fn($given) => is_string($given) && $given !== '' && hash_equals($accessToken, $given);

// 画面からの実行（POST）
$result = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedTarget = is_string($_POST['target'] ?? null) ? $_POST['target'] : '';
    if (!$tokenOk($_POST['token'] ?? null)) {
        http_response_code(403);
        $result = ['ok' => false, 'message' => 'トークンが正しくありません。'];
        $log($postedTarget, 'DENY', 'トークン誤り');
    } elseif (!$validTarget($postedTarget)) {
        http_response_code(400);
        $result = ['ok' => false, 'message' => '対象が正しくないか、env.ini で無効になっています。'];
        $log($postedTarget, 'NG', '対象が不正、または env.ini で無効');
    } else {
        $result = runBackup($postedTarget, $ini, $backupRoot, $wpDir);
        $log($postedTarget, $result['ok'] ? 'OK' : 'NG', $result['message']);
        if (!$result['ok']) {
            http_response_code(500);
        }
    }
}

$lists = [];
foreach ($enabled as $t) {
    $lists[$t] = listBackups(targetDir($backupRoot, $t), EXTS[$t], LIST_LIMIT);
}
header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
?>
<!doctype html>
<html lang="ja">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>バックアップ</title>
<style>
    body { font-family: system-ui, -apple-system, "Hiragino Sans", "Yu Gothic UI", sans-serif; background: #f4f5f7; color: #222; margin: 0; padding: 24px 16px; }
    .wrap { max-width: 680px; margin: 0 auto; }
    h1 { font-size: 1.3rem; margin: 0 0 16px; }
    h2 { font-size: 1rem; margin: 0 0 12px; }
    .card { background: #fff; border-radius: 8px; padding: 20px; margin-bottom: 16px; box-shadow: 0 1px 3px rgba(0,0,0,.08); }
    .meta { font-size: .85rem; color: #666; margin: 0 0 16px; }
    input[type=password] { width: 100%; box-sizing: border-box; padding: 10px; border: 1px solid #ccc; border-radius: 6px; font-size: 1rem; margin-bottom: 12px; }
    .buttons { display: flex; gap: 8px; flex-wrap: wrap; }
    button { padding: 10px 16px; border: 0; border-radius: 6px; background: #2563eb; color: #fff; font-size: .95rem; cursor: pointer; }
    button.all { background: #0f766e; }
    button:disabled { background: #94a3b8; cursor: wait; }
    .note { font-size: .8rem; color: #888; margin: 10px 0 0; }
    .msg { padding: 12px; border-radius: 6px; margin-bottom: 16px; white-space: pre-wrap; font-size: .9rem; }
    .ok { background: #e7f6ec; color: #17603a; }
    .ng { background: #fdecec; color: #9b1c1c; }
    table { width: 100%; border-collapse: collapse; font-size: .9rem; }
    th, td { text-align: left; padding: 8px 6px; border-bottom: 1px solid #eee; }
    th { color: #666; font-weight: normal; }
    td.num { text-align: right; white-space: nowrap; }
    td.name { word-break: break-all; }
    .empty { color: #888; font-size: .9rem; margin: 0; }
</style>
</head>
<body>
<div class="wrap">
    <h1>バックアップ</h1>

    <?php if ($result !== null): ?>
        <div class="msg <?= $result['ok'] ? 'ok' : 'ng' ?>"><?= h($result['message']) ?></div>
    <?php endif; ?>

    <div class="card">
        <p class="meta">DB: <?= h(env($ini, 'DB_NAME')) ?> @ <?= h(env($ini, 'DB_HOST', 'localhost')) ?></p>
        <form method="post" id="backup-form">
            <input type="password" name="token" placeholder="アクセストークン" autocomplete="current-password" required>
            <div class="buttons">
                <?php foreach ($enabled as $t): ?>
                    <button type="submit" name="target" value="<?= h($t) ?>"><?= h(TARGETS[$t]) ?></button>
                <?php endforeach; ?>
                <?php if (count($enabled) > 1): ?>
                    <button type="submit" name="target" value="all" class="all">すべて</button>
                <?php endif; ?>
            </div>
            <?php if (in_array('uploads', $enabled, true)): ?>
                <p class="note">uploads は容量によって数分かかることがあります。完了まで画面を閉じずにお待ちください。</p>
            <?php endif; ?>
        </form>
    </div>

    <?php foreach ($enabled as $t): ?>
        <div class="card">
            <h2><?= h(TARGETS[$t]) ?>（新しい順 <?= LIST_LIMIT ?>件）</h2>
            <?php if ($lists[$t] === []): ?>
                <p class="empty">バックアップはまだありません。</p>
            <?php else: ?>
                <table>
                    <thead><tr><th>日時</th><th>ファイル</th><th class="num">サイズ</th></tr></thead>
                    <tbody>
                    <?php foreach ($lists[$t] as $b): ?>
                        <tr>
                            <td><?= h(date('Y/m/d H:i:s', $b['mtime'])) ?></td>
                            <td class="name"><?= h($b['name']) ?></td>
                            <td class="num"><?= h(formatSize($b['size'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>
<script>
// 押されたボタンの値を送信しつつ、二重送信を防ぐ
document.getElementById('backup-form').addEventListener('submit', function (e) {
    var clicked = e.submitter;
    if (clicked) {
        var hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = 'target';
        hidden.value = clicked.value;
        this.appendChild(hidden);
        clicked.textContent = '実行中...';
    }
    this.querySelectorAll('button').forEach(function (b) { b.disabled = true; });
});
</script>
</body>
</html>
