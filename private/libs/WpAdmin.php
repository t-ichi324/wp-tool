<?php
/*============================================
・WordPress 管理画面の便利機能（env.ini: WP_ADMIN_UI = 1 で有効）

  機能（WP_ADMIN_UI_{機能名} = 0 で個別に停止）
    COL_SLUG         … 固定ページ一覧に「URLスラッグ」列
    COL_TEMPLATE     … 固定ページ一覧に「テンプレートPHP」列
    COL_CATEGORY_ID  … 投稿一覧に「カテゴリID」列
============================================*/
class WpAdmin extends WpFeature{
    const CATEGORY = 'WP_ADMIN_UI';
    const ITEMS = [
        'COL_SLUG'        => true,
        'COL_TEMPLATE'    => true,
        'COL_CATEGORY_ID' => true,
    ];

    protected static function apply(): void{
        if (!is_admin()) { return; }

        if (static::on('COL_SLUG')) {
            static::column('pages', 'priv_slug', 'URLスラッグ', function ($post_id) {
                echo esc_html('/' . urldecode((string) get_post_field('post_name', $post_id)));
            });
        }

        if (static::on('COL_TEMPLATE')) {
            static::column('pages', 'priv_template', 'テンプレートPHP', function ($post_id) {
                $template = get_post_meta($post_id, '_wp_page_template', true);
                echo ($template === 'default' || $template === '') ? '' : esc_html($template);
            });
        }

        if (static::on('COL_CATEGORY_ID')) {
            static::column('posts', 'priv_category_id', 'カテゴリID', function ($post_id) {
                $ids = wp_list_pluck(get_the_category($post_id), 'term_id');
                echo $ids ? esc_html(implode(', ', $ids)) : '—';
            });
        }
    }

    /** 一覧に列を追加する（$screen: pages / posts） */
    protected static function column(string $screen, string $key, string $label, callable $render): void{
        add_filter("manage_{$screen}_columns", function ($columns) use ($key, $label) {
            $columns[$key] = $label;
            return $columns;
        });
        add_action("manage_{$screen}_custom_column", function ($column, $post_id) use ($key, $render) {
            if ($column === $key) { $render($post_id); }
        }, 10, 2);
    }
}
