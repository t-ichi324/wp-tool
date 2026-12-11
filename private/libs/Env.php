<?php
/** Env
 * private/ の設定ファイルを読み取り、下記のような形で使う
 *   echo Env::get("sitename");
 *   Env::echo("sitename");
 *
 * 読む順（同じキーは後のファイルが優先）
 *   1. env.default.ini … サイト共通の設定（秘密を書かない。サイトの git に入れてよい。無くてもよい）
 *   2. env.ini         … 環境ごとの設定（DB 情報・トークンなど。git管理外。サーバーごとに置く）
 *   env.ini に書いたキーは、値が空でも env.default.ini より優先される（既定値を消したいときにも使える）
 */
class Env{
    /** 読む順（後のファイルが優先） */
    const FILES = ["env.default.ini", "env.ini"];

    private static ?array $ini = null;
    private static array $errors = [];

    /** 設定ファイルを読んでまとめる（1回だけ） */
    private static function load(): array{
        if (self::$ini !== null) { return self::$ini; }
        $ini = [];
        foreach (self::FILES as $name) {
            $file = PRIV_DIR . DIRECTORY_SEPARATOR . $name;
            if (!is_file($file)) { continue; }
            $dat = parse_ini_file($file);
            if ($dat === false) {
                self::$errors[] = $name;   // 読めなかったファイルは飛ばす（Env::errors() で確認できる）
                continue;
            }
            $ini = array_replace($ini, $dat);
        }
        return self::$ini = $ini;
    }

    /** まとめた後の全設定（キー => 値） */
    public static function all(): array{ return self::load(); }

    /** 読み込みに失敗したファイル名の一覧（書式の誤りなど。空なら問題なし） */
    public static function errors(): array{ self::load(); return self::$errors; }

    /** 設定のキーに記載されている文字列を返す */
    public static function get(string $key, string|null $defaultVal = null):?string{
        $ini = self::load();
        return isset($ini[$key]) ? $ini[$key] : $defaultVal;
    }

    /** env.iniのキーに記載されている文字列をechoする */
    public static function echo(string $key, string|null $defaultVal = null){
        $v = self::get($key, $defaultVal);
        echo htmlspecialchars($v, ENT_QUOTES, get_bloginfo('charset'));
    }

    /* env.iniの[ MODE ]判定 */
    public static function isMode(string $mode_name):bool{
        $m = strtolower(trim(self::get("MODE","")));
        $c = strtolower(trim($mode_name));
        return ($m === $c);
    }

    /**
     * env.iniの値を ON/OFF として返す。未記載なら $default
     * ON: 1 / true / on / yes　OFF: それ以外（0 / 空 / off / no / false など）
     */
    public static function bool(string $key, bool $default = false): bool{
        $v = self::get($key);
        if ($v === null) { return $default; }
        return in_array(strtolower(trim($v)), ['1', 'true', 'on', 'yes'], true);
    }

    /** タイムゾーン名を取得 */
    public static function timezone():string{ return date_default_timezone_get(); }
    /** OS名を取得 */
    public static function OS():string{return php_uname('s');}

    /** SSL判定 */
    public static function is_ssl(): bool { return is_ssl(); }

    /** WPのメタ情報をコメントとして出力 */
    public static function print_wp_debug(){
        global $post, $template;
        
        echo '<!-- ★★★★★★★★★★★ デバッグ用 ★★★★★★★★★★★ -->'."\n";
        // $post が使えるときだけ取得
        if (isset($post)) {

            $ptype = get_post_type($post);
            //説明追加
            if($ptype === 'post'){
                $ptype.= " ( 投稿 / single )";
            }else if($ptype === 'page'){
                $ptype.= " ( 固定ページ / page )";
            }else{
                $ptype.= " ( その他)";
            }

            echo '<!-- 投稿ID: ' . $post->ID . ' -->'."\n";
            echo '<!-- 投稿タイプ: ' . $ptype . ' -->'."\n";
            echo '<!-- サムネイルID: ' . get_post_thumbnail_id($post) . ' -->'."\n";
            // echo '<!-- スラッグ: ' . $post->post_name . ' -->'."\n";
            // echo '<!-- タイトル: ' . get_the_title($post) . '  -->'."\n";
            // echo '<!-- パーマリンク: ' . get_permalink($post) . ' -->'."\n";
            // echo '<!-- 投稿日: ' . get_the_date('', $post) . ' -->'."\n";
        }
        $categories = get_the_category();
        if ( !empty($categories) ) {
            $cat_id = $categories[0]->term_id;
            echo '<!-- カテゴリID: ' . $cat_id. ' -->'."\n";
        }
        // 使用中テンプレート
        echo '<!-- 使用テンプレートファイル: ' . basename($template) . ' -->'."\n";
    }
}
