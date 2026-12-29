<?php

namespace App\Modules\Funds\Support;

use App\Modules\CoreReports\Support\Fmt;

/** M48.05 The accounts by fund as rows of a table, for paper and Excel. Added by hand (batch 30). */
final class FundSheet
{
    /** @param list<array<string, mixed>> $funds what FundReport::month() gives @return array{columns: list<array<string, mixed>>, rows: list<array<string, string>>, totals: array<string, string>} */
    public static function of(array $funds): array
    {
        $rows = [];
        $line = fn (string $fund, string $what, ?int $in, ?int $out, ?int $left = null) => ['fund' => $fund, 'what' => $what, 'in' => $in === null ? '' : Fmt::money($in), 'out' => $out === null ? '' : Fmt::money($out), 'left' => $left === null ? '' : Fmt::money($left)];

        foreach ($funds as $f) {
            $rows[] = $line($f['name'], (string) Funds::say('report.opening'), null, null, $f['opening']);

            foreach ($f['in'] as $head) {
                $rows[] = $line('', $head['name'], $head['paisa'], null);
            }

            foreach ($f['out'] as $head) {
                $rows[] = $line('', $head['name'], null, $head['paisa']);
            }

            $f['moved_in'] === 0 || $rows[] = $line('', (string) Funds::say('report.moved_in'), $f['moved_in'], null);
            $f['moved_out'] === 0 || $rows[] = $line('', (string) Funds::say('report.moved_out'), null, $f['moved_out']);
            $rows[] = $line('', (string) Funds::say('report.closing'), null, null, $f['closing']);
        }

        $whole = FundReport::whole($funds);

        return [
            'columns' => array_map(fn (string $k) => ['key' => $k, 'label' => (string) Funds::say('report.columns.'.$k)] + (in_array($k, ['in', 'out', 'left'], true) ? ['money' => true, 'align' => 'right'] : []), ['fund', 'what', 'in', 'out', 'left']),
            'rows' => $rows, 'totals' => $line((string) Funds::say('report.whole'), '', $whole['in_total'], $whole['out_total'], $whole['closing']),
        ];
    }
}
