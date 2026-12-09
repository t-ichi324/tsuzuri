# tsuzuri（綴り）

ファイル入出力の自分用ライブラリ。依存パッケージなしで、Washi でも素の PHP でも使う。

## CSV / TSV

```php
use Tsuzuri\Csv;

// 書き出し（UTF-8 BOM・CRLF・数式対策つき）。TSV は delimiter: "\t"
$text = Csv::build($rows, ['氏名', '電話番号']);
return Washi\Response::download($text, '一覧.csv', 'text/csv; charset=UTF-8');

// 読み込み（UTF-8 / Shift_JIS）。header: true で 1 行目がキー
$rows = Csv::read($r->file('csv')['tmp_name'], header: true);   // 読めなければ RuntimeException
```

- `=` `+` `-` `@`（全角も）やタブで始まるセルは、Excel に実行されないよう先頭に `'` を付ける。数値と 1 文字だけの値は除く。`guardFormula: false` で外せる
- 読み込みは全体をメモリに載せる。大きなファイルには向かない

## アプリに追加する

`composer.json` の `repositories` に `{ "type": "path", "url": "../tsuzuri", "options": { "symlink": true } }`、
`require` に `"creators/tsuzuri": "@dev"` を足して `composer update creators/tsuzuri`。
zip でまとめて配置するアプリは、`vendor/creators/tsuzuri` の実体が入ることを確認する。

## 方針

- 入れるのは「ファイルの中身を作る・読む・保存する」まで。画面や DB に関わる処理は入れない
- 必要になったものから足す
- 変更したら `php tests/run.php`
