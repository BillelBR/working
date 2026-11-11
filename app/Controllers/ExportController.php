<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\I18n;
use App\Core\Settings;
use App\Services\XlsxWriter;

/**
 * Real Excel (.xlsx) and PDF files of the list that is on screen. The page sends what it shows (headers and rows, with a type for dates, times and
 * numbers it recognised) and the server builds the file: nothing is read from the database here, so a person can only export what they can already see.
 * PDF is printed by the browser installed on this computer (Edge or Chrome, headless) from a small page made here, which is also why Arabic comes out joined and right to left.
 */
final class ExportController
{
    private const MAX_ROWS = 5000;
    private const MAX_COLS = 40;

    /** @return array{0: list<string>, 1: list<list<mixed>>}|null */
    private static function payload(): ?array
    {
        $j = json_decode(post('payload'), true);
        if (!is_array($j) || !isset($j['headers'], $j['rows']) || !is_array($j['headers']) || !is_array($j['rows'])) {
            return null;
        }
        if (count($j['headers']) < 1 || count($j['headers']) > self::MAX_COLS || count($j['rows']) > self::MAX_ROWS) {
            return null;
        }
        $headers = array_map(static fn ($h): string => mb_substr(is_scalar($h) ? (string) $h : '', 0, 120), array_values($j['headers']));
        $rows = [];
        foreach ($j['rows'] as $r) {
            if (!is_array($r)) {
                continue;
            }
            $line = [];
            foreach (array_slice(array_values($r), 0, count($headers)) as $c) {
                if (is_array($c)) {
                    $type = in_array($c[0] ?? '', ['n', 'd', 't', 's'], true) ? $c[0] : 's';
                    $line[] = ['t' => $type, 'v' => is_scalar($c[1] ?? '') ? (string) $c[1] : '', 'f' => isset($c[2]) && is_string($c[2]) ? mb_substr($c[2], 0, 8) : ''];
                } else {
                    $line[] = ['t' => 's', 'v' => is_scalar($c) ? mb_substr((string) $c, 0, 500) : '', 'f' => ''];
                }
            }
            $rows[] = $line;
        }
        return [$headers, $rows];
    }

    private static function fileName(string $title, string $ext): string
    {
        $base = trim((string) preg_replace('/[^\p{L}\p{N}]+/u', '_', mb_substr($title, 0, 60)), '_') ?: 'list';
        return $base . '-' . date('Y-m-d') . '.' . $ext;
    }

    private static function download(string $body, string $mime, string $name): never
    {
        $ascii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name) ?: 'export';
        header('Content-Type: ' . $mime);
        header('Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('Content-Length: ' . strlen($body));
        header('Cache-Control: no-store');
        echo $body;
        exit;
    }

    private static function back(string $key): never
    {
        flash('err', t($key));
        $p = parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''));
        $to = '';
        if (is_array($p) && isset($p['host']) && strcasecmp($p['host'] . (isset($p['port']) ? ':' . $p['port'] : ''), (string) ($_SERVER['HTTP_HOST'] ?? '')) === 0) {
            $to = ltrim(substr((string) ($p['path'] ?? ''), strlen(base_path())), '/') . (isset($p['query']) ? '?' . $p['query'] : '');
        }
        redirect($to);
    }

    public static function table(): void
    {
        $fmt = post('fmt');
        $title = mb_substr(post('title'), 0, 100) ?: t('export.list');
        $data = self::payload();
        if ($data === null || !in_array($fmt, ['xlsx', 'pdf'], true)) {
            self::back('export.err_data');
        }
        [$headers, $rows] = $data;
        Audit::log('export.' . $fmt, null, null, ['title' => $title, 'rows' => count($rows)]);
        if ($fmt === 'xlsx') {
            self::download(XlsxWriter::build($title, $headers, $rows, I18n::dir() === 'rtl'), 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', self::fileName($title, 'xlsx'));
        }
        $pdf = self::pdf($title, $headers, $rows);
        if ($pdf === null) {
            self::back('export.err_pdf');
        }
        self::download($pdf, 'application/pdf', self::fileName($title, 'pdf'));
    }

    /** The cell as it was on screen (the date as dd/mm/yyyy, the time as hh:mm, the number with its unit). */
    private static function show(array $c): string
    {
        $v = (string) $c['v'];
        if ($c['t'] === 'd' && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)) {
            return $m[3] . '/' . $m[2] . '/' . $m[1];
        }
        if ($c['t'] === 't' && is_numeric($v)) {
            return sprintf('%02d:%02d', intdiv((int) $v, 60), (int) $v % 60);
        }
        if ($c['t'] === 'n' && is_numeric($v)) {
            return number_format((float) $v, floor((float) $v) == (float) $v && $c['f'] === '' ? 0 : 2, '.', ' ') . ($c['f'] !== '' ? ' ' . $c['f'] : '');
        }
        return $v;
    }

    /** @return string|null the PDF, or null when no browser is installed or it failed */
    private static function pdf(string $title, array $headers, array $rows): ?string
    {
        $browser = self::browser();
        if ($browser === null) {
            return null;
        }
        $rtl = I18n::dir() === 'rtl';
        $wide = count($headers) > 6;
        $h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '<!doctype html><html lang="' . $h(I18n::lang()) . '" dir="' . ($rtl ? 'rtl' : 'ltr') . '"><head><meta charset="utf-8">'
            . '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'">'
            . '<title>' . $h($title) . '</title><style>'
            . '@page { size: A4 ' . ($wide ? 'landscape' : 'portrait') . '; margin: 14mm 10mm 16mm; @bottom-center { content: counter(page) " / " counter(pages); font: 9pt Segoe UI, Tahoma, Arial, sans-serif; color: #777; } }'
            . 'body { margin: 0; font: ' . ($wide ? '8.5pt' : '10pt') . ' "Segoe UI", Tahoma, Arial, sans-serif; color: #1c1b2e; }'
            . '.head { display: flex; justify-content: space-between; align-items: flex-end; border-bottom: 3px solid #5b45f0; padding-bottom: 8px; margin-bottom: 12px; }'
            . 'h1 { margin: 0; font-size: 17pt; color: #3a2ab0; } .co { font-weight: 700; } .meta { color: #666; font-size: 9pt; text-align: ' . ($rtl ? 'left' : 'right') . '; }'
            . 'table { width: 100%; border-collapse: collapse; } thead { display: table-header-group; } tr { page-break-inside: avoid; }'
            . 'th { background: #5b45f0; color: #fff; padding: 6px 8px; text-align: ' . ($rtl ? 'right' : 'left') . '; font-weight: 700; -webkit-print-color-adjust: exact; print-color-adjust: exact; }'
            . 'td { padding: 5px 8px; border-bottom: 1px solid #e3e1f3; vertical-align: top; } tbody tr:nth-child(even) td { background: #f6f5fd; -webkit-print-color-adjust: exact; print-color-adjust: exact; }'
            . 'td.n { text-align: ' . ($rtl ? 'left' : 'right') . '; font-variant-numeric: tabular-nums; white-space: nowrap; direction: ltr; unicode-bidi: plaintext; } td.c { white-space: nowrap; }'
            . '</style></head><body><div class="head"><div><div class="co">' . $h((string) Settings::get('company_name')) . '</div><h1>' . $h($title) . '</h1></div>'
            . '<div class="meta">' . $h(fmt_dt(date('Y-m-d H:i:s'))) . '<br>' . count($rows) . ' ' . $h(t('export.rows')) . '</div></div><table><thead><tr>';
        foreach ($headers as $x) {
            $html .= '<th>' . $h($x) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($rows as $r) {
            $html .= '<tr>';
            foreach ($headers as $i => $_) {
                $c = $r[$i] ?? ['t' => 's', 'v' => '', 'f' => ''];
                $html .= '<td' . ($c['t'] === 'n' ? ' class="n"' : (in_array($c['t'], ['d', 't'], true) ? ' class="c"' : '')) . '>' . $h(self::show($c)) . '</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</tbody></table></body></html>';

        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'wk-pdf-' . bin2hex(random_bytes(8));
        if (!@mkdir($dir, 0700)) {
            return null;
        }
        $page = $dir . DIRECTORY_SEPARATOR . 'list.html';
        $out = $dir . DIRECTORY_SEPARATOR . 'list.pdf';
        try {
            file_put_contents($page, $html);
            $cmd = [$browser, '--headless', '--disable-gpu', '--no-first-run', '--disable-extensions', '--no-pdf-header-footer', '--user-data-dir=' . $dir . DIRECTORY_SEPARATOR . 'profile',
                '--print-to-pdf=' . $out, 'file:///' . ltrim(str_replace('\\', '/', $page), '/')];
            $proc = @proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $dir, null, ['bypass_shell' => true]);
            if (!is_resource($proc)) {
                return null;
            }
            fclose($pipes[0]);
            stream_set_blocking($pipes[1], false);
            stream_set_blocking($pipes[2], false);
            $deadline = microtime(true) + 45;
            while (microtime(true) < $deadline) {
                $st = proc_get_status($proc);
                stream_get_contents($pipes[1]);
                stream_get_contents($pipes[2]);
                if (!$st['running']) {
                    break;
                }
                usleep(100000);
            }
            if (proc_get_status($proc)['running']) {
                proc_terminate($proc);
            }
            proc_close($proc);
            $pdf = is_file($out) ? (string) file_get_contents($out) : '';
            return str_starts_with($pdf, '%PDF') ? $pdf : null;
        } finally {
            self::rmdir($dir);
        }
    }

    private static function rmdir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $f) {
            $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($dir);
    }

    /** Edge or Chrome of this computer. */
    public static function browser(): ?string
    {
        $c = [];
        $pf = [getenv('ProgramFiles(x86)') ?: 'C:\\Program Files (x86)', getenv('ProgramFiles') ?: 'C:\\Program Files', getenv('LOCALAPPDATA') ?: ''];
        foreach ($pf as $p) {
            if ($p !== '') {
                $c[] = $p . '\\Microsoft\\Edge\\Application\\msedge.exe';
                $c[] = $p . '\\Google\\Chrome\\Application\\chrome.exe';
            }
        }
        array_push($c, '/usr/bin/chromium', '/usr/bin/chromium-browser', '/usr/bin/google-chrome', '/usr/bin/microsoft-edge', '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome');
        foreach ($c as $f) {
            if ($f !== '' && is_file($f)) {
                return $f;
            }
        }
        return null;
    }
}
