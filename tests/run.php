<?php
/** `php tests/run.php`。最後に "failed: 0" が出れば成功。composer install は要らない。 */
require __DIR__ . '/../src/Csv.php';

use Tsuzuri\Csv;

$pass = $fail = 0;
$check = function (string $desc, bool $cond) use (&$pass, &$fail) {
    $cond ? $pass++ : $fail++;
    echo ($cond ? '  ok   ' : '  FAIL '), $desc, "\n";
};
$throws = function (callable $f): bool {
    try { $f(); return false; } catch (RuntimeException) { return true; }
};
$one = fn(mixed $v) => rtrim(Csv::build([[$v]], bom: false), "\r\n");

echo "== build\n";
$check('BOM + header + CRLF',     Csv::build([['k' => 'a', 'n' => 1]], ['名前', '数']) === "\xEF\xBB\xBF名前,数\r\na,1\r\n");
$check('generator rows',          Csv::build((function () { yield ['a']; yield ['b']; })(), bom: false) === "a\r\nb\r\n");
$check('TSV',                     Csv::build([['a,b', "c\td"]], delimiter: "\t", bom: false) === "a,b\t\"c\td\"\r\n");
$check('quote, comma, newline',   $one("a,\"b\"\nc") === "\"a,\"\"b\"\"\nc\"");
$check('null and false → empty',  Csv::build([[null, false, 'z']], bom: false) === ",,z\r\n");
foreach (['=1+1', '+a', '-1+1', '@SUM(A1)', "\tx", '＝1+1'] as $v) {
    $check('guard: ' . addcslashes($v, "\t"), str_starts_with(ltrim($one($v), '"'), "'"));
}
$check('guard: numbers untouched',   $one('-5') === '-5' && $one(-5.5) === '-5.5' && $one('+819012345678') === '+819012345678');
$check('guard: lone sign untouched', $one('-') === '-' && $one('－') === '－');
$check('guard: can be turned off',   rtrim(Csv::build([['=1']], bom: false, guardFormula: false)) === '=1');

echo "== parse / read\n";
$data = [['山田', "a,\"b\"\r\nc", 'x\\",y'], ['①髙﨑', '', '0']];
$check('round trip (BOM)',        Csv::parse(Csv::build($data)) === $data);
$check('round trip (TSV)',        Csv::parse(Csv::build($data, delimiter: "\t"), "\t") === $data);
$check('Shift_JIS (CP932)',       Csv::parse(mb_convert_encoding("氏名\r\n①髙﨑\r\n", 'SJIS-win', 'UTF-8'), header: true) === [['氏名' => '①髙﨑']]);
$check('blank rows skipped',      Csv::parse("a\n\n,,\nb\n") === [['a'], ['b']]);
$check('header: pad + trailing',  Csv::parse("a,b,,\n1\n2,3,,\n", header: true) === [['a' => '1', 'b' => ''], ['a' => '2', 'b' => '3']]);
$check('header: extra value',     $throws(fn() => Csv::parse("a\n1,2\n", header: true)));
$check('header: duplicate',       $throws(fn() => Csv::parse("a,a\n1,2\n", header: true)));
$check('UTF-16 rejected',         $throws(fn() => Csv::parse("\xFF\xFE" . mb_convert_encoding("氏名\t値", 'UTF-16LE', 'UTF-8'))));
$tmp = tempnam(sys_get_temp_dir(), 'tsuzuri');
file_put_contents($tmp, "a\n1\n");
$check('read file',               Csv::read($tmp, header: true) === [['a' => '1']]);
unlink($tmp);
$check('read: missing file',      $throws(fn() => Csv::read($tmp)));

echo "\npassed: $pass  failed: $fail\n";
exit($fail ? 1 : 0);
