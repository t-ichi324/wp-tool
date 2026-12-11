<?php
/*
Plugin Name: private boot
Description: web非公開の private/wp-boot.php を読み込み、env.ini で有効にした共通機能（セキュリティ / 管理画面 / 表示の整理）を適用する。
*/
if (defined('PRIV_DIR') && is_file(PRIV_DIR . '/wp-boot.php')) {
    require_once PRIV_DIR . '/wp-boot.php';
}
