<?php
/** <p>物理パス関連</p> */
class Path{

    /** <p> [ ABSPATH ] からのPathを返す</p> */
    public static function root(... $add_path):string{ return self::_g(ABSPATH, $add_path); }

    /** <p> 子テーマ[ get_template_directory() ] からのPathを返す</p> */
    public static function themes(... $add_path):string{ return self::_g(get_stylesheet_directory(), $add_path); }

    /** <p> アップロード[ wp_upload_dir() ] からのPathを返す</p> */
    public static function upload(... $add_path):string{ return self::_g(wp_upload_dir()["path"], $add_path); }

    /** <p> web非公開の private/ [ PRIV_DIR ] からのPathを返す</p> */
    public static function priv(... $add_path):string{ return self::_g(PRIV_DIR, $add_path); }

    /** <p>Pathの結合</p> */
    public static function combine(...$paths):string{
        $ret = ''; $flg = false;
        $fst = null;
        foreach($paths as $p){
            if(is_array($p)){
                $p = self::combine(...$p);
            }
            $rep = str_replace('\\', '/', trim($p));
            if($fst === null){
                $fst = $rep;
            }

            $p =  trim($rep, '/');
            if ($p === '') { continue; }
            if($flg){ $ret .= '/'; }else{ $flg = true; }
            $ret .= $p;
        }

        if($fst !== null && $fst !== "" && $fst[0] === '/'){
            $ret = '/'.$ret;
        }
        return self::normalize($ret);
    }


    /** 正規化する。/../や/./などを削除 */
    public static function normalize(string $path):string{
        $url = str_replace('\\', '/', $path);

        if(strpos($url, '/../') === false && strpos($url,'/./') === false){
            $r = $url;
        }else{
            $parts = explode('/', $url);
            $resolvedParts = array();
            foreach ($parts as $part) {
                if($part === ''){ continue; }
                if ($part === '..') {
                    array_pop($resolvedParts);
                } elseif ($part !== '.') {
                    $resolvedParts[] = $part;
                }
            }
            $r = implode('/', $resolvedParts);
        }
        if(DIRECTORY_SEPARATOR !== '/'){
            $r = str_replace('/', DIRECTORY_SEPARATOR, $r);
        }
        return $r;
    }
    private static function _g($base,  $add_path):string{
        if(empty($add_path)){ return self::normalize($base); }
        $params = $add_path;
        array_unshift($params, $base);
        return self::combine( ... $params );
    }
}
