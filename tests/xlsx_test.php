<?php
declare(strict_types=1);

// php tests/xlsx_test.php: the Excel writer makes a valid package (zip + XML), real dates / times / numbers, and never a formula from text.
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Services\XlsxWriter;

$fail = 0;
$check = static function (string $name, bool $ok, string $extra = '') use (&$fail): void {
    echo ($ok ? 'ok   ' : 'FAIL ') . $name . ($ok || $extra === '' ? '' : '  ' . $extra) . "\n";
    $fail += $ok ? 0 : 1;
};

$bin = XlsxWriter::build('Test: list/1', ['Name', 'Date', 'In', 'Pay'], [
    ['Ali <b> & "Co"', ['t' => 'd', 'v' => '2026-11-10'], ['t' => 't', 'v' => '485'], ['t' => 'n', 'v' => '85000', 'f' => 'DZD']],
    ['=HYPERLINK("http://x")', ['t' => 'd', 'v' => '2026-02-30'], ['t' => 't', 'v' => 'zz'], ['t' => 'n', 'v' => '12.5']],
    ["line\x01with control", '', ['t' => 'n', 'v' => 'abc'], ['t' => 's', 'v' => '007']],
], true);
/** Minimal zip reader (no extension needed): walks the central directory, inflates, and checks every CRC and size. @return array<string,string>|null */
$unzip = static function (string $bin): ?array {
    $eocd = strrpos($bin, "PK");
    if ($eocd === false) {
        return null;
    }
    $e = unpack('vdisk/vcd/ventries/vtotal/Vsize/Voffset', substr($bin, $eocd + 4, 18));
    $out = [];
    $p = $e['offset'];
    for ($i = 0; $i < $e['entries']; $i++) {
        $c = unpack('Vsig/vmade/vneed/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vsize/vnlen/vxlen/vclen/vdisk/viattr/Veattr/Voff', substr($bin, $p, 46));
        if ($c['sig'] !== 0x02014b50) {
            return null;
        }
        $name = substr($bin, $p + 46, $c['nlen']);
        $p += 46 + $c['nlen'] + $c['xlen'] + $c['clen'];
        $l = unpack('Vsig/vneed/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vsize/vnlen/vxlen', substr($bin, $c['off'], 30));
        $raw = substr($bin, $c['off'] + 30 + $l['nlen'] + $l['xlen'], $c['csize']);
        $data = $c['method'] === 8 ? gzinflate($raw) : $raw;
        if ($data === false || strlen($data) !== $c['size'] || (crc32($data) & 0xFFFFFFFF) !== $c['crc']) {
            return null;
        }
        $out[$name] = $data;
    }
    return $out;
};
$parts = $unzip($bin);
$check('the zip reads back: every part inflates and passes its CRC and size', $parts !== null);
$parts ??= [];
$names = array_keys($parts);
$check('has the parts Excel needs', array_diff(['[Content_Types].xml', '_rels/.rels', 'xl/workbook.xml', 'xl/_rels/workbook.xml.rels', 'xl/styles.xml', 'xl/worksheets/sheet1.xml'], $names) === [], implode(',', $names));
$wellFormed = true;
foreach ($parts as $n => $data) {
    libxml_use_internal_errors(true);
    if (simplexml_load_string($data) === false) {
        $wellFormed = false;
        echo '   not well formed: ' . $n . ' ' . (libxml_get_errors()[0]->message ?? '') . "
";
    }
    libxml_clear_errors();
}
$check('every part is well-formed XML', $wellFormed);
$sheet = $parts['xl/worksheets/sheet1.xml'] ?? '';
$check('date 2026-11-10 is the Excel serial 46336', str_contains($sheet, '<c r="B2" s="2"><v>46336</v></c>'));
$check('485 minutes is 08:05 as a day fraction', str_contains($sheet, '<v>' . round(485 / 1440, 8) . '</v>'));
$check('an amount with a unit is a number with its own format', str_contains($sheet, '<c r="D2" s="6"><v>85000</v></c>') && str_contains(($parts['xl/styles.xml'] ?? ''), '#,##0.00 &quot;DZD&quot;'));
$check('a text starting with = stays text (inline string, no <f>)', str_contains($sheet, 't="inlineStr"><is><t xml:space="preserve">=HYPERLINK') && !str_contains($sheet, '<f>'));
$check('an impossible date and a bad time fall back to text, not to a wrong number', str_contains($sheet, '2026-02-30') && str_contains($sheet, '>zz<'));
$check('control characters are dropped, the cell is kept', str_contains($sheet, 'linewith control'));
$check('leading zeros stay (text)', str_contains($sheet, '>007<'));
$check('sheet is right to left, frozen under the header, filtered, landscape', str_contains($sheet, 'rightToLeft="1"') && str_contains($sheet, 'state="frozen"') && str_contains($sheet, '<autoFilter ref="A1:D4"/>') && str_contains($sheet, 'orientation="landscape"'));
$check('the name of the sheet is cleaned (no : or /)', str_contains(($parts['xl/workbook.xml'] ?? ''), 'name="Test  list 1"'));
$check('HTML in a cell is escaped', str_contains($sheet, 'Ali &lt;b&gt; &amp; &quot;Co&quot;'));
echo $fail === 0 ? "xlsx_test: all checks passed\n" : "xlsx_test: $fail FAILED\n";
exit($fail === 0 ? 0 : 1);
