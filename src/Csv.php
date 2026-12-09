<?php

namespace Tsuzuri;

/**
 * CSV / TSV の書き出しと読み込み。
 *
 *   $text = Csv::build($rows, ['氏名', '電話番号']);          // TSV は delimiter: "\t"
 *   $rows = Csv::read($path, header: true);                  // [['氏名' => '山田', '電話番号' => '03…'], …]
 */
class Csv
{
    private const BOM = "\xEF\xBB\xBF";

    /**
     * @param iterable<array<mixed>> $rows   1 行 = 配列。キーは使わず、並び順に出力する
     * @param list<string>           $header 見出し行。空なら出さない
     * @param bool $bom          UTF-8 BOM を付ける（Excel の文字化け対策）
     * @param bool $guardFormula Excel が数式とみなすセルの先頭に ' を付ける。プログラムで読み込む CSV なら false
     */
    public static function build(iterable $rows, array $header = [], string $delimiter = ',', bool $bom = true, bool $guardFormula = true): string
    {
        $fh = fopen('php://temp', 'r+');
        if ($bom) fwrite($fh, self::BOM);

        $put = function (array $row) use ($fh, $delimiter, $guardFormula): void {
            $cells = array_map(fn($v) => (string)($v ?? ''), array_values($row));
            if ($guardFormula) $cells = array_map(self::guard(...), $cells);
            // escape は '' にする（既定の "\" だと \" を含むセルで列が崩れる）
            fputcsv($fh, $cells, $delimiter, '"', '', "\r\n");
        };
        if ($header) $put($header);
        foreach ($rows as $row) $put($row);

        rewind($fh);
        $text = stream_get_contents($fh);
        fclose($fh);
        return $text;
    }

    /**
     * ファイルを読む。引数と戻り値は parse() と同じ。
     *
     * @return list<array<string>>
     */
    public static function read(string $path, string $delimiter = ',', bool $header = false): array
    {
        $text = is_file($path) ? file_get_contents($path) : false;
        if ($text === false) throw new \RuntimeException("ファイルを読めません: $path");
        return self::parse($text, $delimiter, $header);
    }

    /**
     * 文字列を行の配列にする。UTF-8（BOM 有無）と Shift_JIS（CP932）を受け付けて UTF-8 で返す。空の行は飛ばす。
     * header: true なら 1 行目をキーにする。足りない列は ''。見出しの重複や、見出しより右に値がある行は例外。
     * build() が数式対策で付けた ' は、そのまま残る。
     *
     * @return list<array<string>>
     * @throws \RuntimeException 文字コードや列がおかしいとき
     */
    public static function parse(string $text, string $delimiter = ',', bool $header = false): array
    {
        if (str_starts_with($text, self::BOM)) $text = substr($text, 3);
        if (!mb_check_encoding($text, 'UTF-8')) {
            if (!mb_check_encoding($text, 'SJIS-win')) throw new \RuntimeException('文字コードは UTF-8 か Shift_JIS にしてください。');
            $text = mb_convert_encoding($text, 'UTF-8', 'SJIS-win');
        }

        $fh = fopen('php://temp', 'r+');
        fwrite($fh, $text);
        rewind($fh);
        $rows = [];
        $keys = null;
        for ($line = 1; ($row = fgetcsv($fh, null, $delimiter, '"', '')) !== false; $line++) {
            $row = array_map(fn($v) => (string)$v, $row);
            if (implode('', $row) === '') continue;
            if (!$header) {
                $rows[] = $row;
            } elseif ($keys === null) {
                while (end($row) === '') array_pop($row);   // Excel が残す右端の空列
                if (count(array_unique($row)) !== count($row)) throw new \RuntimeException('見出しが重複しています。');
                $keys = $row;
            } else {
                if (implode('', array_slice($row, count($keys))) !== '') throw new \RuntimeException("{$line}行目の列が見出しより多いです。");
                $rows[] = array_combine($keys, array_slice(array_pad($row, count($keys), ''), 0, count($keys)));
            }
        }
        fclose($fh);
        return $rows;
    }

    /** 数値（-5 など）と 1 文字だけの値（「-」など）は数式にならないのでそのまま */
    private static function guard(string $cell): string
    {
        $risky = preg_match('/^(?:[=+\-@\t\r]|＝|＋|－|＠)./s', $cell) === 1 && !is_numeric($cell);
        return $risky ? "'" . $cell : $cell;
    }
}
