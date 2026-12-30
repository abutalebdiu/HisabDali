<?php

namespace App\Modules\Reports\Support;

use App\Models\Business;
use App\Models\User;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;
use ZipArchive;

/**
 * FR-M23.06-09 / -10 One export of a registry report: CSV, XLSX or a print
 * page (PDF through the browser's print). Added by hand.
 *
 * Refused (back to the report page with the reason, nothing written):
 *  - the person may not open the report or export it (403);
 *  - a format the entry does not list (MSG-M23.06-11);
 *  - more rows than report.export_max_rows (MSG-M23.06-04, no audit);
 *  - more than report.export_per_user_hour exports in an hour.
 *
 * Money columns are dropped when the person lacks the entry's
 * money_permission, whatever the caller passed (the server refuses, it does
 * not only hide; FR-M23.06-07). Each export writes the audit event
 * "<key>.exported" (or the entry's 'audit_event') with the filters, format,
 * period and row count and no amounts (BR-M23.06-04 rule 10).
 *
 * R1 web stand-ins: the file is sent straight back instead of a signed link
 * to object storage (export_url_minutes, export_retention_hours not used);
 * PDF is the print page reports::print.
 */
final class ReportExport
{
    /**
     * @param  list<array{key: string, label: string, money?: bool, align?: string, numeric?: bool}>  $columns
     * @param  iterable<array<string, mixed>>  $rows  display-ready strings
     * @param  array<string, mixed>|null  $totals  same keys as the columns
     * @param  array<string, string>  $filters  label => value in words, for the file header and the audit event
     */
    public static function respond(Business $b, User $u, array $entry, ReportPeriod $p, array $columns, iterable $rows, ?array $totals, string $format, bool $money, array $filters = []): Response
    {
        abort_unless(ReportAccess::canView($b, $u, $entry), 403, __('reports.msg.forbidden'));

        if (! in_array($format, ReportAccess::formats($entry), true)) {
            return self::refuse(__('reports.export.format_not_allowed', ['format' => strtoupper($format)]));
        }

        abort_unless(ReportAccess::canExport($b, $u, $entry, $format), 403, __('reports.msg.forbidden'));

        $money = $money && ReportAccess::canSeeMoney($b, $u, $entry);
        $columns = array_values(array_filter($columns, fn (array $c) => $money || ! ($c['money'] ?? false)));
        $keys = array_column($columns, 'key');
        $rows = array_map(fn ($r) => array_intersect_key((array) $r, array_flip($keys)), is_array($rows) ? $rows : iterator_to_array($rows, false));
        $totals = $totals === null ? null : array_intersect_key($totals, array_flip($keys));

        $max = (int) ReportSettings::get('report.export_max_rows');

        if (count($rows) > $max) {
            return self::refuse(__('reports.export.too_many_rows', ['max' => Display::number(number_format($max)), 'rows' => Display::number(number_format(count($rows)))]));
        }

        $limitKey = 'report-export:'.$u->getKey();
        $perHour = (int) ReportSettings::get('report.export_per_user_hour');

        if (RateLimiter::tooManyAttempts($limitKey, $perHour)) {
            return self::refuse(__('reports.export.rate_limited', ['count' => Display::number($perHour)]));
        }

        RateLimiter::hit($limitKey, 3600);

        $doc = [
            'business' => $b,
            'user' => $u,
            'entry' => $entry,
            'title' => (string) (app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']),
            'period' => $p,
            'columns' => $columns,
            'rows' => $rows,
            'totals' => $totals,
            'money' => $money,
            'filters' => $filters,
        ];
        $name = str_replace('.', '-', (string) $entry['key']).'-'.$p->from->toDateString().'-'.$p->to->toDateString();

        $response = match ($format) {
            'csv' => self::csv($doc, $name.'.csv'),
            'xlsx' => self::xlsx($doc, $name.'.xlsx'),
            default => response()->view('reports::print', $doc)->header('Content-Type', 'text/html; charset=UTF-8'),
        };

        Audit::record(
            (string) ($entry['audit_event'] ?? $entry['key'].'.exported'),
            summary: __('reports.export.audit_summary', ['title' => $doc['title'], 'format' => strtoupper($format)]),
            meta: [
                'report' => $entry['key'],
                'format' => $format,
                'period' => $p->query(),
                // Batch 39: words with a sum in them stand on the paper, never in the change log.
                'filters' => array_filter($filters, fn ($said) => ! str_contains((string) $said, '৳')),
                'rows' => count($rows),
                'money_visible' => $money,
            ],
            business: ($entry['scope'] ?? 'business') === 'platform' ? false : $b,
            actor: $u,
        );

        return $response;
    }

    /**
     * The same Excel file for a page that is no report of the registry (batch 26, zakat). Who may have it and what goes into the audit log is the caller's work.
     *
     * @param  array{business: object, user: User, title: string, period: ReportPeriod, columns: list<array<string, mixed>>, rows: list<array<string, mixed>>, totals: ?array<string, mixed>, filters: array<string, string>}  $doc
     */
    public static function excel(array $doc, string $file): Response
    {
        return self::xlsx($doc, $file);
    }

    /** Back to the report page (same filters, no export) with the reason. */
    private static function refuse(string $message): RedirectResponse
    {
        $request = request();
        $query = $request->except('export');
        $url = $request->url().($query ? '?'.http_build_query($query) : '');

        return redirect()->to($url)->with('report_error', $message);
    }

    /** UTF-8 with BOM, ASCII digits, plain numbers (FR-M23.06-10). */
    private static function csv(array $doc, string $file): Response
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");

        foreach (self::headerLines($doc) as $line) {
            \App\Support\Csv::put($out, [self::safeCell(self::ascii($line))]);
        }
        \App\Support\Csv::put($out, []);
        \App\Support\Csv::put($out, array_map(fn ($c) => $c['label'], $doc['columns']));

        foreach ($doc['rows'] as $row) {
            \App\Support\Csv::put($out, self::plainRow($doc['columns'], $row));
        }

        if ($doc['totals']) {
            \App\Support\Csv::put($out, self::plainRow($doc['columns'], $doc['totals'], __('reports.export.total')));
        }

        \App\Support\Csv::put($out, []);
        \App\Support\Csv::put($out, [__('reports.export.footer')]);
        rewind($out);
        $body = stream_get_contents($out);
        fclose($out);

        return response($body, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$file.'"',
        ]);
    }

    /** One plain sheet in a minimal XLSX package (ZipArchive). Numbers as numeric cells. */
    private static function xlsx(array $doc, string $file): Response
    {
        abort_unless(class_exists(ZipArchive::class), 500, __('reports.export.failed', ['trace' => 'zip']));

        $sheetRows = [];
        $r = 0;

        foreach (self::headerLines($doc) as $i => $line) {
            $sheetRows[] = self::xRow(++$r, [[self::ascii($line), $i === 1 ? 2 : 0, false]]);
        }
        $r++;
        $sheetRows[] = self::xRow(++$r, array_map(fn ($c) => [$c['label'], 2, false], $doc['columns']));

        foreach ($doc['rows'] as $row) {
            $sheetRows[] = self::xRow(++$r, self::xCells($doc['columns'], $row));
        }

        if ($doc['totals']) {
            $sheetRows[] = self::xRow(++$r, self::xCells($doc['columns'], $doc['totals'], __('reports.export.total'), true));
        }
        $r++;
        $sheetRows[] = self::xRow(++$r, [[__('reports.export.footer'), 0, false]]);

        $cols = '';
        foreach ($doc['columns'] as $i => $c) {
            $width = ($c['money'] ?? false) || ($c['numeric'] ?? false) ? 16 : 24;
            $cols .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.$width.'" customWidth="1"/>';
        }

        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .($cols !== '' ? '<cols>'.$cols.'</cols>' : '')
            .'<sheetData>'.implode('', $sheetRows).'</sheetData></worksheet>';

        $sheetName = self::xml(mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/u', ' ', $doc['title']) ?: 'Report', 0, 31));

        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                .'</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                .'</Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                .'<sheets><sheet name="'.$sheetName.'" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
                .'</Relationships>',
            // Styles: 0 plain, 1 number with 2 decimals and grouping, 2 bold, 3 bold number.
            'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
                .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
                .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
                .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                .'<cellXfs count="4">'
                .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
                .'<xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
                .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
                .'<xf numFmtId="4" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyNumberFormat="1"/>'
                .'</cellXfs></styleSheet>',
            'xl/worksheets/sheet1.xml' => $sheet,
        ];

        $path = tempnam(sys_get_temp_dir(), 'hdx');
        $zip = new ZipArchive;
        abort_unless($zip->open($path, ZipArchive::OVERWRITE) === true, 500, __('reports.export.failed', ['trace' => 'zip']));

        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        $body = (string) file_get_contents($path);
        @unlink($path);

        return response($body, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$file.'"',
        ]);
    }

    /** Business, title, filters and period, as_of, made by (FR-M23.06-10). @return list<string> */
    public static function headerLines(array $doc): array
    {
        /** @var ReportPeriod $p */
        $p = $doc['period'];
        $lines = [
            (string) $doc['business']->name,
            $doc['title'],
            __('reports.export.period').': '.$p->label(),
        ];

        foreach ($doc['filters'] as $label => $value) {
            $lines[] = $label.': '.$value;
        }

        $lines[] = __('reports.as_of', ['time' => Display::digits($p->asOf->format('d-m-Y H:i'))]);
        $lines[] = __('reports.export.made_by', ['name' => (string) $doc['user']->name]);

        return $lines;
    }

    /** "৳১২,৫০০.৫০" → "12500.50" and "−৳৫০০" → "-500" (the pages write the long minus sign, a spreadsheet reads only the short one); null when it is not a plain number. */
    public static function plain(mixed $value): ?string
    {
        $v = self::ascii((string) $value);
        $v = str_replace(['৳', ',', ' ', "\u{00A0}", "\u{2212}"], ['', '', '', '', '-'], $v);

        return preg_match('/^-?\d+(\.\d+)?$/', $v) ? $v : null;
    }

    public static function ascii(string $value): string
    {
        return strtr($value, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
    }

    private static function numericColumn(array $c): bool
    {
        return ($c['money'] ?? false) || ($c['numeric'] ?? false) || ($c['align'] ?? 'left') === 'right';
    }

    /** @return list<string> */
    private static function plainRow(array $columns, array $row, ?string $firstLabel = null): array
    {
        $out = [];

        foreach ($columns as $i => $c) {
            $v = (string) ($row[$c['key']] ?? '');

            if ($i === 0 && $firstLabel !== null && $v === '') {
                $v = $firstLabel;
            }

            $out[] = self::numericColumn($c) && self::plain($v) !== null ? self::plain($v) : self::safeCell(self::ascii($v));
        }

        return $out;
    }

    /** A name that begins like a formula must stay a text in a spreadsheet (M26.05, batch 18). */
    public static function safeCell(string $value): string
    {
        return (string) \App\Support\Csv::cell($value);
    }

    /** @return list<array{0: string, 1: int, 2: bool}> value, style, numeric */
    private static function xCells(array $columns, array $row, ?string $firstLabel = null, bool $bold = false): array
    {
        $cells = [];

        foreach ($columns as $i => $c) {
            $v = (string) ($row[$c['key']] ?? '');

            if ($i === 0 && $firstLabel !== null && $v === '') {
                $v = $firstLabel;
            }

            $plain = self::numericColumn($c) ? self::plain($v) : null;

            $cells[] = $plain !== null
                ? [$plain, (($c['money'] ?? false) ? 1 : 0) + ($bold ? 2 : 0), true]
                : [self::ascii($v), $bold ? 2 : 0, false];
        }

        return $cells;
    }

    private static function xRow(int $r, array $cells): string
    {
        $xml = '<row r="'.$r.'">';

        foreach ($cells as $i => [$value, $style, $numeric]) {
            $ref = self::column($i).$r;
            $s = $style ? ' s="'.$style.'"' : '';
            $xml .= $numeric
                ? '<c r="'.$ref.'"'.$s.'><v>'.$value.'</v></c>'
                : '<c r="'.$ref.'"'.$s.' t="inlineStr"><is><t xml:space="preserve">'.self::xml($value).'</t></is></c>';
        }

        return $xml.'</row>';
    }

    private static function column(int $i): string
    {
        $s = '';

        for ($n = $i + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $s = chr(65 + ($n - 1) % 26).$s;
        }

        return $s;
    }

    private static function xml(string $v): string
    {
        $v = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $v) ?? '';

        return htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
