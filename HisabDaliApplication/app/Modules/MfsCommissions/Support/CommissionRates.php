<?php

namespace App\Modules\MfsCommissions\Support;

use App\Models\Business;
use App\Modules\MfsCommissions\Models\MfsCommissionRate;
use App\Modules\MfsCommissions\Models\MfsFloatRule;
use App\Modules\MfsFloats\Models\MfsFloat;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M65.03 The commission of an agent, reckoned by his own rates: the newest
 * rate that has begun on the day counts. Every entry is reckoned for itself
 * and rounded down to the paisa; the total of many is reckoned on its sum.
 * Reads only. Added by hand (batch 39).
 */
final class CommissionRates
{
    private const MILLION = 1_000_000;

    /** What comes at once with this entry; 0 when there is no rate or it does not come at once. $kind: in | out | recharge. */
    public static function atOnce(Business $business, MfsFloat $float, string $kind, int $paisa, string $day): int
    {
        $comes = MfsFloatRule::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('float_id', $float->getKey())->where('way', MfsFloatRule::AT_ONCE)->exists();

        return $comes ? self::of(self::ppm($float, $kind, $day) ?? 0, $paisa) : 0;
    }

    /** The rate of a day in parts of a million; null = none was written. */
    public static function ppm(MfsFloat $float, string $kind, string $day): ?int
    {
        $ppm = MfsCommissionRate::query()->withoutGlobalScope('business')->where('float_id', $float->getKey())->where('kind', $kind)->where('starts_on', '<=', $day)->orderByDesc('starts_on')->value('rate_ppm');

        return $ppm === null ? null : (int) $ppm;
    }

    public static function of(int $ppm, int $paisa): int
    {
        return intdiv($paisa * $ppm, self::MILLION);
    }

    /**
     * What was done between two days, by company and kind, with what should
     * have come by the rates. A taken back entry is not in it.
     *
     * @return list<array{float_id: string, kind: string, day: ?string, n: int, amount: int, should: int, unrated: int, at_once: int, extra: int}> extra: what customers paid above what left the balance; unrated: how many had no rate
     */
    public static function expected(Business $business, string $from, string $to, bool $byDay = false, ?string $kind = null): array
    {
        $rate = fn (Builder $q) => $q->from('mfs_commission_rates as c')->whereColumn('c.float_id', 'e.float_id')->whereColumn('c.kind', 'e.kind')->whereColumn('c.starts_on', '<=', 'e.day')->orderByDesc('c.starts_on')->limit(1)->select('c.rate_ppm');

        return DB::table('mfs_entries as e')->leftJoinLateral($rate(DB::query()), 'r')->where('e.business_id', $business->getKey())->whereNull('e.undone_at')->whereBetween('e.day', [$from, $to])->when($kind !== null, fn ($q) => $q->where('e.kind', $kind))
            ->groupBy('e.float_id', 'e.kind')->when($byDay, fn ($q) => $q->groupBy('e.day')->orderBy('e.day'))->orderBy('e.kind')
            ->selectRaw('e.float_id::text as float_id, e.kind, '.($byDay ? 'e.day::text' : 'null').' as day, sum(e.n) as n, sum(e.amount_paisa) as amount, coalesce(sum(div(e.amount_paisa::numeric * r.rate_ppm, '.self::MILLION.')), 0) as should, coalesce(sum(e.n) filter (where r.rate_ppm is null), 0) as unrated, sum(e.commission_paisa - (coalesce(e.taken_paisa, e.amount_paisa) - e.amount_paisa)) as at_once, sum(coalesce(e.taken_paisa, e.amount_paisa) - e.amount_paisa) as extra')
            ->get()->map(fn ($r) => ['float_id' => $r->float_id, 'kind' => $r->kind, 'day' => $r->day, 'n' => (int) $r->n, 'amount' => (int) $r->amount, 'should' => (int) $r->should, 'unrated' => (int) $r->unrated, 'at_once' => (int) $r->at_once, 'extra' => (int) $r->extra])->all();
    }
}
