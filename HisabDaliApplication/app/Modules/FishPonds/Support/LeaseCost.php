<?php

namespace App\Modules\FishPonds\Support;

use App\Modules\FishPonds\Models\FishLease;
use App\Modules\FishPonds\Models\FishLeasePond;
use App\Modules\Livestock\Models\LivestockUnit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * M85.01 What the lease of a pond comes to between two days, whoever was paid
 * and when: the money of each period spread evenly over its days. Days that
 * follow each other add up to the paisa, so a year cut into two cycles is the
 * year. For the profit by cycle (M85.06). It only reads. Added by hand (batch 47).
 */
final class LeaseCost
{
    /**
     * @param  Collection<int, FishLeasePond>|null  $rows  of this pond with their lease, when they are read already (batch 48)
     * @return array{paisa: int, days: int} money, and how many of the days a lease covers
     */
    public static function perDay(LivestockUnit $pond, string $from, string $to, ?Collection $rows = null): array
    {
        $out = ['paisa' => 0, 'days' => 0];
        $rows = $rows?->filter(fn (FishLeasePond $p) => $p->lease->state !== FishLease::CANCELLED) ?? FishLeasePond::query()->withoutGlobalScope('business')->where('livestock_unit_id', $pond->getKey())->whereHas('lease', fn ($q) => $q->withoutGlobalScope('business')->where('state', '!=', FishLease::CANCELLED))->with('lease')->get();

        foreach ($rows as $row) {
            $lease = $row->lease;
            $months = match ((string) $lease->freq) {
                'whole_term' => 0, 'half_yearly' => 6, 'monthly' => 1, default => 12
            };
            $start = CarbonImmutable::parse($lease->from_on->toDateString());
            $first = max($from, $start->toDateString());
            $last = min($to, $lease->lastDay() ?? $to);

            for ($n = 0; $first <= $last && $n < 1200; $n++) {
                $begins = $months === 0 ? $start : $start->addMonthsNoOverflow($months * $n);
                $next = $months === 0 ? CarbonImmutable::parse(($lease->to_on ?? $start)->toDateString())->addDay() : $start->addMonthsNoOverflow($months * ($n + 1));

                if ($begins->toDateString() > $last) {
                    break;
                }

                $long = max(1, (int) $begins->diffInDays($next));
                $a = max($first, $begins->toDateString());
                $b = min($last, $next->subDay()->toDateString());

                if ($a <= $b) {
                    $until = fn (int $day): int => intdiv((int) $row->amount_paisa * $day, $long);
                    $before = (int) $begins->diffInDays(CarbonImmutable::parse($a));
                    $days = (int) CarbonImmutable::parse($a)->diffInDays(CarbonImmutable::parse($b)) + 1;
                    $out['paisa'] += $until($before + $days) - $until($before);
                    $out['days'] += $days;
                }
                if ($months === 0) {
                    break;
                }
            }
        }

        return $out;
    }
}
