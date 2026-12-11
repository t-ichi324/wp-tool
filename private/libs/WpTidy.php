<?php
/*============================================
・WordPress 表示まわりの整理・その他（env.ini: WP_TIDY = 1 で有効）

  機能（WP_TIDY_{機能名}。既定で有効のものは 0 で停止、既定で無効のものは 1 で有効）
    HEAD_CLEAN     [既定 有効] … head の不要なリンクを削除（RSD / wlwmanifest / shortlink / 前後の記事 / wp-json / oEmbed / フィード）
    EMOJI_OFF      [既定 有効] … 絵文字用のスクリプト・CSS を読み込まない
    BLOCK_CSS_OFF  [既定 無効] … ブロックエディタ用の CSS を読み込まない（ブロックで本文を書くサイトでは崩れるので注意）
    AUTOP_OFF      [既定 無効] … 本文の自動 <p> 挿入（wpautop）を止める（既存の本文の見た目が変わるので注意）
============================================*/
class WpTidy extends WpFeature{
    const CATEGORY = 'WP_TIDY';
    const ITEMS = [
        'HEAD_CLEAN'    => true,
        'EMOJI_OFF'     => true,
        'BLOCK_CSS_OFF' => false,
        'AUTOP_OFF'     => false,
    ];

    protected static function apply(): void{
        if (static::on('HEAD_CLEAN')) {
            remove_action('wp_head', 'rsd_link');
            remove_action('wp_head', 'wlwmanifest_link');
            remove_action('wp_head', 'wp_shortlink_wp_head', 10);
            remove_action('wp_head', 'adjacent_posts_rel_link_wp_head', 10);
            remove_action('wp_head', 'rest_output_link_wp_head', 10);
            remove_action('wp_head', 'wp_oembed_add_discovery_links');
            remove_action('wp_head', 'wp_oembed_add_host_js');
            remove_action('wp_head', 'feed_links', 2);
            remove_action('wp_head', 'feed_links_extra', 3);
        }

        if (static::on('EMOJI_OFF')) {
            remove_action('wp_head', 'print_emoji_detection_script', 7);
            remove_action('wp_print_styles', 'print_emoji_styles');
            remove_action('wp_enqueue_scripts', 'wp_enqueue_emoji_styles');
            remove_action('admin_print_scripts', 'print_emoji_detection_script');
            remove_action('admin_print_styles', 'print_emoji_styles');
            add_filter('emoji_svg_url', '__return_false');
        }

        if (static::on('BLOCK_CSS_OFF')) {
            add_action('wp_enqueue_scripts', function () {
                foreach (['wp-block-library', 'wp-block-library-theme', 'classic-theme-styles', 'global-styles'] as $handle) {
                    wp_dequeue_style($handle);
                }
            }, 200);
        }

        if (static::on('AUTOP_OFF')) {
            remove_filter('the_content', 'wpautop');
        }
    }
}
