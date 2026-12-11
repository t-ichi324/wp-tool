<?php
/** CSS / JS / IMGなどの簡易定義アセット */
class Asset {

    public static function js(string $file, bool $timestamp = false): string {
        return self::_g($file, $timestamp, "DIR_ASSET_JS", "assets/js");
    }

    public static function css(string $file, bool $timestamp = false): string {
        return self::_g($file, $timestamp, "DIR_ASSET_CSS", "assets/css");
    }

    public static function img(string $file, bool $timestamp = false): string {
        return self::_g($file, $timestamp, "DIR_ASSET_IMG", "assets/img");
    }

    public static function upload(string $file): string{
        return Url::upload($file);
    }

    public static function tag_js(string $file, bool $timestamp = false): string {
        $url = self::_g($file, $timestamp, "DIR_ASSET_JS", "assets/js");
        $tag = '<script type="text/javascript" src="'.$url.'"></script>';
        return $tag;
    }
    public static function tag_css(string $file, bool $timestamp = false): string {
        $url = self::_g($file, $timestamp, "DIR_ASSET_CSS", "assets/css");
        $tag = '<link rel="stylesheet" type="text/css" href="'.$url.'" />';
        return $tag;
    }

    private static function _g($file, $timestamp, $env_name, $env_def){
        $base = Env::get($env_name, $env_def);
        $url =  Url::themes($base, $file);
        if($timestamp){
            return $url . "?v=" . filemtime(Path::themes($base, $file));
        }
        return $url;
    }

}
