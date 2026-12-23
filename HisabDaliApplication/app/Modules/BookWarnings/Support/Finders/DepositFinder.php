<?php

namespace App\Modules\BookWarnings\Support\Finders;

use App\Models\Business;
use App\Modules\BookWarnings\Support\Found;
use App\Modules\BookWarnings\Support\WarningSettings;
use App\Modules\DailyDeposits\Models\DailyDay;
use App\Modules\DailyDeposits\Support\DriverMoney;
use App\Modules\Vehicles\Support\Vehicles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M36.06 The daily deposit (only with M38): a driver whose deposit stays
 * short on several of the last days, and a vehicle that brings clearly less
 * a day than others of its kind.
 *
 *  - Days the vehicle stood, days without a deposit and what was let off
 *    never count as short.
 *  - With a fixed target a day is short when less came in on it than was
 *    due AND the driver still owes that much (DriverMoney): money ahead, or
 *    handed in later, settles the oldest short day first; an old debt alone
 *    makes no day short.
 *  - Who brings "what there is" is held against the own usual day.
 *  - The last day is left out until noon: many write it the next morning.
 *
 * Added by hand (batch 24).
 */
final class DepositFinder implements Finder
{
    public function find(Business $business, array $n, CarbonImmutable $since): array
    {
        $now = CarbonImmutable::now('Asia/Dhaka');
        $to = $now->startOfDay()->subDays($now->hour >= (int) WarningSettings::get('deposit_ready_hour') ? 1 : 2);
        $rows = $this->rows($business, $to->subDays(max((int) WarningSettings::get('own_days') + (int) WarningSettings::get('deposit_window'), (int) WarningSettings::get('vehicle_days')) - 1), $to);

        return $rows->isEmpty() ? [] : [...$this->short($business, $rows, $n, $to), ...$this->low($business, $rows, $n, $to)];
    }

    /** @return list<Found> */
    private function short(Business $business, Collection $rows, array $n, CarbonImmutable $to): array
    {
        $window = (int) WarningSettings::get('deposit_window');
        $from = $to->subDays($window - 1)->toDateString();
        $asked = $rows->filter(fn ($r) => $r->mode === DailyDay::VARIABLE || $r->due - $r->let_off > 0);
        $near = $asked->where('day', '>=', $from);
        $owed = DriverMoney::dues((string) $business->getKey(), $near->pluck('party_id')->unique()->values()->all());
        $out = [];

        foreach ($near->groupBy('party_id') as $partyId => $days) {
            $usual = $this->usualOf($asked->where('party_id', $partyId)->where('day', '<', $from)->where('mode', DailyDay::VARIABLE));
            $sums = ['asked' => 0, 'paid' => 0, 'missing' => 0, 'short' => 0, 'counted' => 0, 'own' => 0];
            $fixed = $days->where('mode', DailyDay::FIXED);
            // What can still be missing of these days, given to the newest first.
            $open = max(0, min($owed[$partyId] ?? 0, (int) $fixed->sum('due') - (int) $fixed->sum('let_off') - (int) $fixed->sum('paid')));

            foreach ($days->reverse() as $r) {
                $own = $r->mode === DailyDay::VARIABLE;
                $want = $own ? $usual : $r->due - $r->let_off;

                if ($want === null) {
                    continue; // too new to know what is usual
                }

                $sums['counted']++;
                $missing = max(0, $own ? $want - $r->paid : min($want - $r->paid, $open));
                $open -= $own ? 0 : $missing;

                if ($missing > 0 && ($want - $missing) * 100 < $want * $n[$own ? 'own_percent' : 'short_percent']) {
                    $sums['short']++;
                    $sums['own'] += $own ? 1 : 0;
                    $sums['asked'] += $want;
                    $sums['paid'] += $want - $missing;
                    $sums['missing'] += $missing;
                }
            }

            if ($sums['short'] >= $n['short_days']) {
                $out[] = new Found('deposit_short', 'short:'.$partyId, $to->toDateString(), $sums['missing'], ['party_id' => (string) $partyId],
                    ['window' => $window, 'from' => $from, 'days' => $sums['counted'], 'short' => $sums['short'], 'asked' => $sums['asked'], 'paid' => $sums['paid'], 'own' => $sums['own'] === $sums['short'], 'usual' => $usual]);
            }
        }

        return $out;
    }

    /** @return list<Found> */
    private function low(Business $business, Collection $rows, array $n, CarbonImmutable $to): array
    {
        $days = (int) WarningSettings::get('vehicle_days');
        $from = $to->subDays($days - 1)->toDateString();
        $by = $rows->where('day', '>=', $from)->groupBy('asset_id')->map(fn (Collection $r) => ['ran' => $r->pluck('day')->unique()->count(), 'in' => (int) $r->sum('paid')])
            ->filter(fn (array $v) => $v['ran'] >= (int) WarningSettings::get('vehicle_ran'));
        $others = (int) WarningSettings::get('vehicle_others');

        if ($by->count() <= $others) {
            return [];
        }

        $kinds = Vehicles::query($business)->whereKey($by->keys()->all())->get()->groupBy(fn ($a) => Vehicles::kindOf($a));
        $out = [];

        foreach ($kinds as $vehicles) {
            $day = $vehicles->mapWithKeys(fn ($a) => [(string) $a->getKey() => intdiv($by[(string) $a->getKey()]['in'], $by[(string) $a->getKey()]['ran'])]);

            if ($day->count() <= $others) {
                continue;
            }

            foreach ($day as $id => $average) {
                $usual = $this->middle($day->except($id)->values()->all());

                if ($usual > 0 && $average * 100 < $usual * $n['vehicle_percent']) {
                    $out[] = new Found('vehicle_low', 'low:'.$id, $to->toDateString(), ($usual - $average) * $by[$id]['ran'], ['asset_id' => (string) $id],
                        ['window' => $days, 'ran' => $by[$id]['ran'], 'average' => $average, 'usual' => $usual, 'others' => $day->count() - 1]);
                }
            }
        }

        return $out;
    }

    /** Rows of days the vehicle ran, with the due that stands, what came in and what was let off. */
    private function rows(Business $business, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return collect(DB::select(<<<'SQL'
            SELECT d.id, d.day::text AS day, d.asset_id, d.party_id, d.mode, COALESCE(v.total_paisa, 0) AS due,
                COALESCE((SELECT SUM(p.amount_paisa) FROM daily_deposits p JOIN vouchers pv ON pv.id = p.voucher_id AND pv.status = 'posted' WHERE p.daily_deposit_day_id = d.id), 0) AS paid,
                COALESCE((SELECT SUM(l.amount_paisa) FROM daily_let_offs l JOIN vouchers lv ON lv.id = l.voucher_id AND lv.status = 'posted' WHERE l.daily_deposit_day_id = d.id), 0) AS let_off
            FROM daily_deposit_days d LEFT JOIN vouchers v ON v.id = d.due_voucher_id AND v.status = 'posted'
            WHERE d.business_id = ? AND d.day BETWEEN ? AND ? AND d.state = 'ran' AND d.mode IN ('fixed', 'variable') ORDER BY d.day
            SQL, [(string) $business->getKey(), $from->toDateString(), $to->toDateString()]))
            ->each(function (object $r) {
                $r->due = (int) $r->due;
                $r->paid = (int) $r->paid;
                $r->let_off = (int) $r->let_off;
            });
    }

    /** What the driver brings on a usual day, when there are enough days with money to say so. */
    private function usualOf(Collection $days): ?int
    {
        $paid = $days->pluck('paid')->filter(fn (int $p) => $p > 0)->values()->all();

        return count($paid) >= (int) WarningSettings::get('own_entries') ? $this->middle($paid) : null;
    }

    /** @param list<int> $values not empty */
    private function middle(array $values): int
    {
        sort($values);

        return $values[intdiv(count($values) - 1, 2)];
    }
}
