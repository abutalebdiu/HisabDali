<?php

namespace App\Modules\ClubYear\Support;

use App\Models\Business;
use App\Modules\ClubYear\Models\ClubYear;
use App\Modules\DataExports\Support\XlsxWriter;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Support\Display;
use Closure;

/** M51.05 The annual report as an Excel file with a sheet for each part, and what the file for the audit shares with it. Rows go to disk as they come (XlsxWriter). Added by hand (batch 32). */
final class YearExcel
{
    /** The most rows of one sheet; what is over goes on in a further one. */
    public const MAX = 500000;

    public static function writer(): XlsxWriter
    {
        return new XlsxWriter(fn (int $n) => ' ('.Display::number($n).')', self::MAX);
    }

    /** Written to a file of its own that the answer deletes; nothing stays behind when it fails. @param Closure(XlsxWriter): void $fill */
    public static function file(Closure $fill): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'hdy');
        $x = self::writer();

        try {
            $fill($x);
            $x->save($path);
        } catch (\Throwable $e) {
            $x->cleanup();
            @unlink($path);

            throw $e;
        }

        return $path;
    }

    /** One part of the report as a sheet. @param array<string, mixed> $part */
    public static function part(XlsxWriter $x, array $part): void
    {
        $x->sheet($part['title'], $part['head']);

        foreach ($part['rows'] as $row) {
            $x->row(array_map(self::cell(...), $row));
        }
    }

    /** A sum is a number to add up, a text never a formula; English digits, as in every other file (ReportExport). */
    public static function cell(mixed $cell): mixed
    {
        return match (true) {
            is_array($cell) && array_key_exists('m', $cell) => XlsxWriter::money(Money::toTaka((int) $cell['m'])),
            is_string($cell) => ReportExport::safeCell(ReportExport::ascii($cell)),
            default => $cell,
        };
    }

    /** The annual report. @param array<string, array<string, mixed>> $parts @param array<string, mixed> $figures */
    public static function report(Business $business, array $year, ?ClubYear $row, array $figures, array $parts): string
    {
        return self::file(function (XlsxWriter $x) use ($business, $year, $row, $figures, $parts) {
            $w = fn (string $k, array $v = []) => (string) __('club_years.'.$k, $v);
            $x->sheet($w('title'), [$w('columns.what'), $w('columns.words')]);
            $x->row([$w('org'), ReportExport::safeCell((string) $business->name)]);
            $x->row([$w('year'), Display::digits($year['name'])]);
            $x->row([$w('state'), $w($row?->isFinal() ? 'states.final' : 'states.draft')]);
            $x->row([$w('about_audit'), $w('no_audit')]);
            ($figures['closed'] ?? false) || $x->row([$w('about_books'), $w('not_closed')]);

            foreach (['registration', 'did', 'plans', 'thanks'] as $key) {
                filled($row?->$key) && $x->row([$w('fields.'.$key), ReportExport::safeCell((string) $row->$key)]);
            }

            foreach ((array) ($figures['meetings']['words'] ?? []) as $d) {
                isset($parts['meetings']) && $x->row([$w('decision', ['number' => Display::digits($d['number'])]), ReportExport::safeCell($d['words'])]);
            }

            foreach ($parts as $part) {
                self::part($x, $part);
                $part['note'] === null || $x->line([$part['note']]);
            }
        });
    }
}
