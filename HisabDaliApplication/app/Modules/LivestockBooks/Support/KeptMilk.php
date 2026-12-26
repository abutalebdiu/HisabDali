<?php

namespace App\Modules\LivestockBooks\Support;

use App\Models\Business;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M30.02, M58.05 The only writer of livestock_milk_kept: the milk of an animal
 * at one time of a day that was kept apart and not sold, because the days
 * after a medicine were not over. The litres are always read from the records,
 * so a milking put right later counts right. Shares leaves this milk out;
 * the sheet of the day shows it as not sold. Added by hand (batch 36).
 */
final class KeptMilk
{
    private const TIMES = ['morning', 'evening'];

    /** Litres of a row "r" of livestock_records that were kept apart, in SQL. */
    public const LITRES = "coalesce((select sum(case when r.details->>'at' = k.time then r.qty when r.details->>'at' is null then coalesce((r.details->>k.time)::numeric, 0) else 0 end) "
        .'from livestock_milk_kept k where r.livestock_batch_id is null and k.livestock_unit_id = r.livestock_unit_id and k.day = r.done_on), 0)';

    /**
     * The milk of these animals was kept apart. Said again it stays once; said
     * on the round it no longer hangs on a sale.
     *
     * @param  list<string>  $unitIds
     * @param  list<string>  $times
     */
    public static function mark(Business $b, array $unitIds, string $day, array $times, ?string $userId, ?LivestockTrade $trade = null): void
    {
        $rows = [];

        foreach (array_unique($unitIds) as $id) {
            foreach (array_intersect(self::TIMES, $times) as $time) {
                $rows[] = ['id' => (string) Str::uuid7(), 'business_id' => $b->getKey(), 'livestock_unit_id' => $id, 'day' => $day, 'time' => $time, 'livestock_trade_id' => $trade?->getKey(), 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()];
            }
        }

        if ($rows === []) {
            return;
        }

        $trade === null
            ? DB::table('livestock_milk_kept')->upsert($rows, ['livestock_unit_id', 'day', 'time'], ['livestock_trade_id', 'updated_at'])
            : DB::table('livestock_milk_kept')->insertOrIgnore($rows);
    }

    /** A round says it anew: all marks of that time go, or only of animals that are not in $but. @param list<string> $but */
    public static function clear(Business $b, string $day, string $time, array $but = []): void
    {
        DB::table('livestock_milk_kept')->where('business_id', $b->getKey())->where('day', $day)->where('time', $time)->when($but !== [], fn ($q) => $q->whereNotIn('livestock_unit_id', $but))->delete();
    }

    /** A sale is taken back: what was said with it goes. For Trades::release(). */
    public static function release(LivestockTrade $trade): void
    {
        DB::table('livestock_milk_kept')->where('livestock_trade_id', $trade->getKey())->delete();
    }

    /** Litres kept apart by day, only days with some. @return array<string, float> */
    public static function litres(Business $b, string $from, string $to): array
    {
        return DB::table('livestock_records as r')->where('r.business_id', $b->getKey())->where('r.kind', 'milk')->whereNull('r.cancelled_at')->whereBetween('r.done_on', [$from, $to])
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('livestock_milk_kept as w')->whereColumn('w.livestock_unit_id', 'r.livestock_unit_id')->whereColumn('w.day', 'r.done_on'))
            ->groupBy('r.done_on')->orderBy('r.done_on')->selectRaw('r.done_on as day, sum('.self::LITRES.') as litre')->get()
            ->filter(fn (object $r) => (float) $r->litre > 0)->mapWithKeys(fn (object $r) => [substr((string) $r->day, 0, 10) => (float) $r->litre])->all();
    }
}
