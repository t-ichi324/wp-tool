<?php
/*============================================
・WordPress 共通機能の土台（WpSecurity / WpAdmin / WpTidy が継承）

  env.ini のキーで ON/OFF する:
    {CATEGORY}         … カテゴリ全体のスイッチ。1 でそのカテゴリを有効（未記載・0 は無効）
    {CATEGORY}_{ITEM}  … 個別のスイッチ。未記載なら ITEMS の既定値に従う
  例: WP_SECURITY = 1 / WP_SECURITY_REST_LOGIN_ONLY = 0
      → セキュリティ機能を有効にし、REST API の制限だけ止める

  子クラスは CATEGORY と ITEMS（機能名 => 既定値）を定義し、apply() で on() を見て有効化する。
============================================*/
abstract class WpFeature{
    /** env.ini のカテゴリキー（例: WP_SECURITY） */
    const CATEGORY = '';
    /** 機能名 => カテゴリ有効時の既定値（true = 既定で有効 / false = 個別に 1 を書いたときだけ有効） */
    const ITEMS = [];

    /** env.ini を見て有効化（private/wp-boot.php から呼ぶ） */
    public static function boot(): void{
        if (static::CATEGORY === '' || !Env::bool(static::CATEGORY)) { return; }
        static::apply();
    }

    /** カテゴリが有効なときに呼ばれる。子クラスで on() を見て各機能を登録する */
    abstract protected static function apply(): void;

    /** 個別の機能が有効か */
    protected static function on(string $item): bool{
        $default = static::ITEMS[$item] ?? false;
        return Env::bool(static::CATEGORY . '_' . $item, $default);
    }

    /** 有効になっている機能名の一覧（確認用） */
    public static function enabled(): array{
        if (static::CATEGORY === '' || !Env::bool(static::CATEGORY)) { return []; }
        return array_values(array_filter(array_keys(static::ITEMS), fn($i) => static::on($i)));
    }
}
