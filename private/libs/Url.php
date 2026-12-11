<?php
/** <p>URLパス関連</p> */
class Url{
    /** <p> [ site_url() ] からのURLを返す</p> */
    public static function get(... $add_path):string{ return self::_g(site_url(), $add_path); }
    public static function root(... $add_path):string{ return self::_g(site_url(), $add_path); }

    /** <p> 子テーマ[ get_stylesheet_directory_uri() ] からのURLを返す</p> */
    public static function themes(... $add_path):string{ return self::_g(get_stylesheet_directory_uri(), $add_path); }

    /** <p> アップロード[ wp_upload_dir() ] からのURLを返す</p> */
    public static function upload(... $add_path):string{ return self::_g(wp_upload_dir()["url"], $add_path); }

    
    /** <p>Pathの結合</p> */
    public static function combine(... $paths):string{
        $ret = '';
        $flg = false;
        foreach($paths as $p){
            $p = trim($p, '/');
            if ($p === '') { continue; }
            if($flg){ $ret .= '/'; }else{ $flg = true; }
            $ret .= $p;
        }
        //正規化
        return self::normalize($ret);
    }
    /** URLを正規化する。/../や/./などを削除 */
    public static function normalize(string $url):string{
        if(strpos($url, '/../') === false && strpos($url,'/./') === false){
            return $url;
        }else{
            $parts = explode('/', $url);
            $resolvedParts = array();
            foreach ($parts as $part) {
                if ($part === '..') {
                    array_pop($resolvedParts);
                } elseif ($part !== '.') {
                    $resolvedParts[] = $part;
                }
            }
            return implode('/', $resolvedParts);
        }
    }
    private static function _g($base,  $add_path):string{
        if(empty($add_path)){ return self::normalize($base); }
        $params = $add_path;
        array_unshift($params, $base);
        return self::combine( ... $params );
    }
}
