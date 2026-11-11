<?php
declare(strict_types=1);

namespace App\Services;

/**
 * A real Excel file (.xlsx) written by hand: no library, no Composer. One sheet, a coloured header row that stays in view, a filter on every column,
 * real numbers, real dates and real times (so that Excel can sum, sort and filter them), widths that fit the content, a sheet that reads
 * right to left for Arabic, and a landscape page that prints at the width of the paper.
 *
 * A cell is a string, or ['t' => 'n'|'d'|'t'|'s', 'v' => value, 'f' => 'DZD']: n = number (f = unit shown after it), d = date 'YYYY-MM-DD',
 * t = time as minutes since midnight, s = text.
 */
final class XlsxWriter
{
    private static function esc(string $s): string
    {
        $s = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $s) ?? '';
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function col(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26) . $s;
        }
        return $s;
    }

    /**
     * @param list<string> $headers
     * @param list<list<mixed>> $rows
     */
    public static function build(string $sheetName, array $headers, array $rows, bool $rtl): string
    {
        $ncol = count($headers);
        // one number format per unit used in the data (85 000.00 DZD stays a number, shown with its unit)
        $units = [];
        foreach ($rows as $r) {
            foreach ($r as $c) {
                if (is_array($c) && ($c['t'] ?? '') === 'n' && !empty($c['f']) && !isset($units[$c['f']])) {
                    $units[$c['f']] = count($units);
                }
            }
        }
        $numFmts = '<numFmt numFmtId="164" formatCode="dd/mm/yyyy"/><numFmt numFmtId="165" formatCode="hh:mm"/>';
        $xfs = '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'                                             // 0 text / general
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'   // 1 header
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyAlignment="1"><alignment horizontal="center"/></xf>'  // 2 date
            . '<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyAlignment="1"><alignment horizontal="center"/></xf>'  // 3 time
            . '<xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'                                          // 4 number #,##0.00
            . '<xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>';                                         // 5 integer #,##0
        foreach ($units as $u => $i) {
            $numFmts .= '<numFmt numFmtId="' . (166 + $i) . '" formatCode="' . self::esc('#,##0.00 "' . $u . '"') . '"/>';
            $xfs .= '<xf numFmtId="' . (166 + $i) . '" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>';           // 6 + i
        }
        $nx = 6 + count($units);
        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="' . (2 + count($units)) . '">' . $numFmts . '</numFmts>'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/><family val="2"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF5B45F0"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border><left/><right/><top/><bottom style="thin"><color rgb="FF3A2AB0"/></bottom><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="' . $nx . '">' . $xfs . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';

        $widths = array_map(static fn (string $h): int => mb_strlen($h), $headers);
        $sheetRows = '<row r="1" ht="24" customHeight="1">';
        foreach ($headers as $i => $h) {
            $sheetRows .= '<c r="' . self::col($i) . '1" s="1" t="inlineStr"><is><t xml:space="preserve">' . self::esc($h) . '</t></is></c>';
        }
        $sheetRows .= '</row>';
        foreach ($rows as $ri => $r) {
            $n = $ri + 2;
            $sheetRows .= '<row r="' . $n . '">';
            for ($i = 0; $i < $ncol; $i++) {
                $c = $r[$i] ?? '';
                $ref = self::col($i) . $n;
                if (!is_array($c)) {
                    $c = ['t' => 's', 'v' => (string) $c];
                }
                $t = $c['t'] ?? 's';
                $v = $c['v'] ?? '';
                if ($t === 'n' && is_numeric($v)) {
                    $style = !empty($c['f']) && isset($units[$c['f']]) ? 6 + $units[$c['f']] : (floor((float) $v) == (float) $v && abs((float) $v) < 1e15 ? 5 : 4);
                    $sheetRows .= '<c r="' . $ref . '" s="' . $style . '"><v>' . (0 + $v) . '</v></c>';
                    $widths[$i] = max($widths[$i], strlen(number_format((float) $v, 2)) + (!empty($c['f']) ? strlen((string) $c['f']) + 1 : 0));
                } elseif ($t === 'd' && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                    $serial = (int) floor((gmmktime(0, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]) - gmmktime(0, 0, 0, 12, 30, 1899)) / 86400);
                    $sheetRows .= '<c r="' . $ref . '" s="2"><v>' . $serial . '</v></c>';
                    $widths[$i] = max($widths[$i], 11);
                } elseif ($t === 't' && is_numeric($v) && $v >= 0 && $v < 1440 * 31) {
                    $sheetRows .= '<c r="' . $ref . '" s="3"><v>' . round(((float) $v) / 1440, 8) . '</v></c>';
                    $widths[$i] = max($widths[$i], 7);
                } else {
                    $text = (string) $v;
                    if ($text === '') {
                        continue;
                    }
                    $sheetRows .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">' . self::esc($text) . '</t></is></c>';
                    $widths[$i] = max($widths[$i], min(60, mb_strlen($text)));
                }
            }
            $sheetRows .= '</row>';
        }
        $cols = '<cols>';
        foreach ($widths as $i => $w) {
            $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . min(50, max(8, round($w * 1.15 + 2, 1))) . '" customWidth="1"/>';
        }
        $cols .= '</cols>';
        $last = self::col(max(0, $ncol - 1)) . (count($rows) + 1);
        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            . '<dimension ref="A1:' . $last . '"/>'
            . '<sheetViews><sheetView workbookViewId="0"' . ($rtl ? ' rightToLeft="1"' : '') . ' tabSelected="1"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft"/></sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="15"/>' . $cols
            . '<sheetData>' . $sheetRows . '</sheetData>'
            . '<autoFilter ref="A1:' . $last . '"/>'
            . '<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/>'
            . '<pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/>'
            . '</worksheet>';
        $name = mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/u', ' ', $sheetName) ?? 'Sheet', 0, 31) ?: 'Sheet';
        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><bookViews><workbookView xWindow="0" yWindow="0" windowWidth="28800" windowHeight="15000"/></bookViews><sheets><sheet name="' . self::esc($name) . '" sheetId="1" r:id="rId1"/></sheets><definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">\'' . str_replace("'", "''", self::esc($name)) . '\'!$A$1:$' . self::col(max(0, $ncol - 1)) . '$' . (count($rows) + 1) . '</definedName></definedNames></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => $styles,
            'xl/worksheets/sheet1.xml' => $sheet,
        ];
        return self::zip($files);
    }

    /** @param array<string, string> $files */
    private static function zip(array $files): string
    {
        $out = '';
        $central = '';
        $n = 0;
        $t = getdate();
        $dosTime = ($t['hours'] << 11) | ($t['minutes'] << 5) | intdiv($t['seconds'], 2);
        $dosDate = ((max(1980, $t['year']) - 1980) << 9) | ($t['mon'] << 5) | $t['mday'];
        foreach ($files as $name => $data) {
            $crc = crc32($data) & 0xFFFFFFFF;
            $size = strlen($data);
            $packed = function_exists('gzdeflate') ? gzdeflate($data, 6) : false;
            $method = 0;
            if ($packed !== false && strlen($packed) < $size) {
                $method = 8;
            } else {
                $packed = $data;
            }
            $csize = strlen($packed);
            $offset = strlen($out);
            $out .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, $method, $dosTime, $dosDate, $crc, $csize, $size, strlen($name), 0) . $name . $packed;
            $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, $method, $dosTime, $dosDate, $crc, $csize, $size, strlen($name), 0, 0, 0, 0, 0, $offset) . $name;
            $n++;
        }
        return $out . $central . pack('VvvvvVVv', 0x06054b50, 0, 0, $n, $n, strlen($central), strlen($out), 0);
    }
}
