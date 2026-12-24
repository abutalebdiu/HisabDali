<?php

namespace App\Modules\FlatCharges\Support;

use App\Models\Business;
use App\Modules\Flats\Models\Flat;
use App\Modules\Flats\Support\Flats;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** M50.02 What flats paid by month, flat or kind, read from the ledger: what was taken back is not in it. Added by hand (batch 31). */
final class ChargeReport
{
    public const BY = ['month', 'flat', 'kind'];

    /** @return list<array{label: string, charge: int, reserve: int, extra: int, fine: int, total: int, owed: int}> owed: now, by flat only; by kind there is only total */
    public static function rows(Business $business, string $from, string $to, string $by): array
    {
        $id = (string) $business->getKey();

        if ($by === 'kind') {
            return array_values(array_map(fn (string $kind, int $sum) => ['label' => Charges::kind($kind), 'total' => $sum], array_keys($f = Charges::figures($business, $from, $to)), $f));
        }

        $key = $by === 'month' ? "to_char(l.entry_date, 'YYYY-MM')" : "coalesce(l.asset_id::text, '')";
        $codes = array_flip(Charges::ACCOUNTS);
        $empty = array_map(fn () => 0, Charges::ACCOUNTS);
        $sums = [];

        foreach (DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $id)->where('l.is_closing', false)->whereIn('a.code', array_keys($codes))->whereBetween('l.entry_date', [$from, $to])
            ->groupByRaw($key.', a.code')->selectRaw($key.' as key, a.code, sum(l.credit) - sum(l.debit) as n')->get() as $r) {
            $sums[(string) $r->key] ??= $empty;
            $sums[(string) $r->key][$codes[(string) $r->code]] = (int) $r->n;
        }

        if ($by === 'month') {
            ksort($sums);

            return array_map(fn (string $k, array $s) => ['label' => Rates::month($k)] + $s + ['total' => array_sum($s)], array_keys($sums), $sums);
        }

        $flats = Flat::query()->withoutGlobalScope('business')->where('business_id', $id)->get()->filter(fn (Flat $f) => $f->isActive() || isset($sums[(string) $f->getKey()]));
        $states = Charges::states($business, $flats->map(fn (Flat $f) => (string) $f->getKey())->values()->all());
        $rows = Flats::sorted($flats)->map(fn (Flat $f) => ['label' => $f->label()] + ($sums[(string) $f->getKey()] ?? $empty) + ['total' => array_sum($sums[(string) $f->getKey()] ?? []), 'owed' => $states[(string) $f->getKey()]['owed']])->all();

        // A fine or the like that was posted without a flat.
        return isset($sums['']) && array_filter($sums['']) !== [] ? [...$rows, ['label' => (string) __('flat_charges.report.no_flat')] + $sums[''] + ['total' => array_sum($sums['']), 'owed' => 0]] : $rows;
    }

    /** The months a bill can be printed for: from the first agreement to the next month. @return array<string, string> YYYY-MM => words, the newest first */
    public static function months(string $today, int $back = 11): array
    {
        $next = CarbonImmutable::parse($today)->startOfMonth()->addMonth();
        $out = [];

        for ($i = 0; $i <= $back + 1; $i++) {
            $month = $next->subMonths($i)->format('Y-m');
            $out[$month] = Rates::month($month);
        }

        return $out;
    }
}
