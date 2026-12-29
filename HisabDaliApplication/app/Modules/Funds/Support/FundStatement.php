<?php

namespace App\Modules\Funds\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Modules\CommunityPeople\Models\CommunityPerson;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Funds\Models\Fund;
use App\Modules\Parties\Models\Party;

/**
 * M51.04 The statement of one fund between two days: what it had, what came
 * by heading and giver, what was spent by project and heading, what was
 * moved, what is left. Read from the ledger (FundReport). A giver is named
 * only to whoever may see givers (Funds::seesGivers); a gift without a name
 * and one whose giver nobody may see stand together. Added by hand (batch 32).
 */
final class FundStatement
{
    /**
     * @return array{opening: int, closing: int, in: list<array{name: string, paisa: int, parts: list<array{name: string, paisa: int}>}>, out: list<array{name: string, paisa: int, parts: list<array{name: string, paisa: int}>}>, in_total: int, out_total: int, moved_in: int, moved_out: int}
     */
    public static function of(Business $business, Fund $fund, string $from, string $until, bool $givers): array
    {
        $id = (string) $business->getKey();
        $split = FundReport::split($business, (string) $fund->getKey(), $from, $until);
        $heads = FundReport::names($id, [['in' => $split['in'], 'out' => $split['out']]]);
        $names = $givers ? self::givers($split['in']) : [];
        $works = Operation::query()->withoutGlobalScope('business')->where('business_id', $id)->whereIn('id', self::ids($split['out']))->pluck('title', 'id')->all();
        $month = collect(FundReport::month($business, $from, $until))->firstWhere('fund_id', $fund->getKey());
        $in = $out = [];

        foreach ($split['in'] as $head => $by) {
            $parts = [];

            foreach ($givers ? $by : [] as $party => $paisa) {
                $name = $names[$party] ?? (string) Funds::say('statement.nameless');
                $parts[$name] = ($parts[$name] ?? 0) + $paisa;
            }

            $in[] = ['name' => $heads[$head]['in'] ?? $head, 'paisa' => array_sum($by), 'parts' => self::list(array_keys($parts) === [(string) Funds::say('statement.nameless')] ? [] : $parts)];
        }

        // Spent: first the project, then its headings.
        $projects = [];

        foreach ($split['out'] as $head => $by) {
            foreach ($by as $work => $paisa) {
                $projects[$work][$heads[$head]['out'] ?? $head] = ($projects[$work][$heads[$head]['out'] ?? $head] ?? 0) + $paisa;
            }
        }

        foreach ($projects as $work => $parts) {
            $out[] = ['name' => $work === '' ? (string) Funds::say('statement.no_work') : (string) ($works[$work] ?? Funds::say('statement.no_work')), 'paisa' => array_sum($parts), 'parts' => self::list($parts)];
        }

        $sort = fn (array $rows) => collect($rows)->filter(fn (array $r) => $r['paisa'] !== 0 || $r['parts'] !== [])->sortByDesc('paisa')->values()->all();

        return ['opening' => $month['opening'] ?? 0, 'closing' => $month['closing'] ?? 0, 'in' => $sort($in), 'out' => $sort($out), 'in_total' => (int) array_sum(array_column($in, 'paisa')), 'out_total' => (int) array_sum(array_column($out, 'paisa')),
            'moved_in' => $month['moved_in'] ?? 0, 'moved_out' => $month['moved_out'] ?? 0];
    }

    /** For paper and Excel. @param array<string, mixed> $s @return array{columns: list<array<string, mixed>>, rows: list<array<string, string>>, totals: array<string, string>} */
    public static function sheet(array $s): array
    {
        $line = fn (string $what, string $detail = '', ?int $in = null, ?int $out = null, ?int $left = null) => ['what' => $what, 'detail' => $detail, 'in' => $in === null ? '' : Fmt::money($in), 'out' => $out === null ? '' : Fmt::money($out), 'left' => $left === null ? '' : Fmt::money($left)];
        $rows = [$line((string) Funds::say('report.opening'), '', null, null, $s['opening'])];

        foreach (['in', 'out'] as $side) {
            foreach ($s[$side] as $row) {
                // A part carries the sum, its head only the name, so that a column adds up in Excel.
                $rows[] = $row['parts'] === [] ? $line($row['name'], '', $side === 'in' ? $row['paisa'] : null, $side === 'out' ? $row['paisa'] : null) : $line($row['name']);

                foreach ($row['parts'] as $part) {
                    $rows[] = $line('', $part['name'], $side === 'in' ? $part['paisa'] : null, $side === 'out' ? $part['paisa'] : null);
                }
            }

            $s['moved_'.$side] === 0 || $rows[] = $line((string) Funds::say('report.moved_'.$side), '', $side === 'in' ? $s['moved_in'] : null, $side === 'out' ? $s['moved_out'] : null);
        }

        return [
            'columns' => array_map(fn (string $k) => ['key' => $k, 'label' => (string) Funds::say('statement.columns.'.$k)] + (in_array($k, ['in', 'out', 'left'], true) ? ['money' => true, 'align' => 'right'] : []), ['what', 'detail', 'in', 'out', 'left']),
            'rows' => $rows, 'totals' => $line((string) Funds::say('report.closing'), '', $s['in_total'] + $s['moved_in'], $s['out_total'] + $s['moved_out'], $s['closing']),
        ];
    }

    /** Names of givers, but for the one that stands for gifts without a name. @param array<string, array<string, int>> $sums @return array<string, string> */
    private static function givers(array $sums): array
    {
        $ids = self::ids($sums);
        $nameless = CommunityPerson::query()->withoutGlobalScope('business')->whereIn('party_id', $ids)->where('nameless', true)->pluck('party_id')->all();

        return Party::query()->withoutGlobalScope('business')->whereIn('id', array_diff($ids, $nameless))->pluck('name', 'id')->all();
    }

    /** @param array<string, array<string, int>> $sums @return list<string> */
    private static function ids(array $sums): array
    {
        return array_values(array_unique(array_filter(array_map(strval(...), array_merge([], ...array_map(array_keys(...), array_values($sums)))))));
    }

    /** @param array<string, int> $parts @return list<array{name: string, paisa: int}> */
    private static function list(array $parts): array
    {
        $parts = array_filter($parts);
        arsort($parts);

        return array_map(fn (string|int $name, int $paisa) => ['name' => (string) $name, 'paisa' => $paisa], array_keys($parts), array_values($parts));
    }
}
