<?php

namespace App\Modules\RentProfit\Support;

use App\Modules\Properties\Models\RentUnit;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\Tenants\Models\RentTenancy;
use Carbon\CarbonImmutable;

/**
 * M55.06 On how many days of a time nobody rented a unit, and what that would
 * have brought at the rent the owner asks now (an estimate, not in the
 * books). Counted from the first day HisabDali knows of the unit until today;
 * days on which the owner uses it himself are not empty. Added by hand
 * (batch 34).
 */
final class EmptyDays
{
    /** Needs $unit->tenancies. @return array{days: int, lost: ?int} lost in paisa, whole taka; null when no rent is asked for */
    public static function of(RentUnit $unit, string $from, string $until): array
    {
        $until = min($until, RentSettings::today(), $unit->archived_at === null ? '9999-12-31' : $unit->archived_at->copy()->timezone('Asia/Dhaka')->toDateString());
        $from = max($from, self::known($unit));
        $gaps = self::gaps($unit, $from, $until);
        $rent = $unit->content()['rent'];
        $days = 0;
        $lost = 0.0;

        foreach ($gaps as [$a, $b]) {
            // Month by month, since a month has 28 to 31 days.
            for ($day = CarbonImmutable::parse($a); $day->toDateString() <= $b; $day = $day->endOfMonth()->addDay()->startOfDay()) {
                $n = (int) $day->diffInDays(CarbonImmutable::parse(min($b, $day->endOfMonth()->toDateString()))) + 1;
                $days += $n;
                $lost += (int) $rent * $n / $day->daysInMonth;
            }
        }

        return ['days' => $days, 'lost' => $rent === null || $days === 0 ? null : (int) round($lost / 100) * 100];
    }

    /** The first day HisabDali knows of it: written, let or said to be empty. */
    private static function known(RentUnit $unit): string
    {
        return min(array_filter([$unit->created_at?->copy()->timezone('Asia/Dhaka')->toDateString() ?? RentSettings::today(), $unit->use_on?->toDateString(), $unit->tenancies->min(fn (RentTenancy $t) => $t->from_on->toDateString())]));
    }

    /** @return list<array{0: string, 1: string}> first and last day of each time without a tenant */
    private static function gaps(RentUnit $unit, string $from, string $until): array
    {
        $taken = $unit->tenancies->map(fn (RentTenancy $t) => [$t->from_on->toDateString(), $t->until_on?->toDateString() ?? '9999-12-31']);

        if ($unit->use === RentUnit::OWN) {
            $last = $unit->tenancies->max(fn (RentTenancy $t) => $t->until_on?->toDateString());
            $taken = $taken->push([$unit->use_on?->toDateString() ?? ($last === null ? '0000-01-01' : CarbonImmutable::parse($last)->addDay()->toDateString()), '9999-12-31']);
        }

        $out = [];
        $at = $from;

        foreach ($taken->sortBy(fn (array $t) => $t[0])->values() as [$first, $last]) {
            if ($at > $until) {
                break;
            }
            if ($first > $at) {
                $out[] = [$at, min($until, CarbonImmutable::parse($first)->subDay()->toDateString())];
            }

            $at = $last >= $until ? '9999-12-31' : max($at, CarbonImmutable::parse($last)->addDay()->toDateString());
        }

        $at <= $until && $out[] = [$at, $until];

        return $out;
    }
}
