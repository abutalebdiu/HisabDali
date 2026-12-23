<?php

namespace App\Modules\MarketPrices\Support;

use App\Models\Business;
use App\Models\District;
use App\Models\Upazila;
use App\Modules\MarketPrices\Models\MarketPrice;
use App\Modules\MarketPrices\Models\PriceMarket;
use App\Modules\MarketPrices\Models\PriceSubject;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M29.01 The only way the pages (M29.02 and others) read prices. Nothing here
 * tells who told a price.
 *
 *  - Sums are "milli" = thousandths of a paisa for one kg, piece or litre:
 *    show them with PriceUnits::money($milli, 'maund') or ::range().
 *  - Only prices that count: checked, or told by people and not waiting; of
 *    the usual grade; not corrected or refused.
 *  - The middle of a market's day is the middle of its checked prices when
 *    there is one, else of those told by people. The middle of an area is
 *    the middle of its markets, so a market with many tellers weighs no more.
 *  - $kind: wholesale, farm or retail; null = the first of these (in this
 *    order) that is known near the place.
 *
 * Added by hand (batch 25).
 */
final class PriceBook
{
    /** Near to far. */
    public const AREAS = ['upazila', 'district', 'division', 'country'];

    /** Subjects people see, in list order (with crop). @param list<string>|null $ids @return Collection<int, PriceSubject> */
    public static function subjects(?array $ids = null): Collection
    {
        return PriceSubject::query()->active()->with('crop')->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->get();
    }

    /** Subjects of these crops (for the running crop cycles and the stock of a farm). @param list<string> $cropIds @return Collection<int, PriceSubject> */
    public static function subjectsOfCrops(array $cropIds): Collection
    {
        return $cropIds === [] ? collect() : PriceSubject::query()->active()->whereIn('crop_id', $cropIds)->get();
    }

    /** Where a business lies, as ids of the place tables; a place that is not found is null. @return array{upazila_id: ?string, district_id: ?string, division_id: ?string} */
    public static function placeOf(Business $business): array
    {
        $district = District::byKey($business->district)?->current();

        return ['upazila_id' => $district === null ? null : Upazila::findByDistrictKey($business->district, $business->upazila)?->getKey(), 'district_id' => $district?->getKey(), 'division_id' => $district?->division_id];
    }

    /**
     * What a thing costs near a place as told last: in the upazila, else the
     * district, else the division, else the country. Null = nobody told
     * anything in the last days (setting lookback_days).
     */
    public static function now(string $subjectId, ?string $districtId, ?string $upazilaId, ?string $kind = null, ?string $asOf = null): ?PriceNow
    {
        return self::nowMany([$subjectId], $districtId, $upazilaId, $kind, $asOf)[$subjectId] ?? null;
    }

    /**
     * The same for many subjects with one or two queries. Without a district
     * the whole country counts. Subjects with no price are left out.
     *
     * @param  list<string>  $subjectIds
     * @return array<string, PriceNow> subject id => price
     */
    public static function nowMany(array $subjectIds, ?string $districtId, ?string $upazilaId, ?string $kind = null, ?string $asOf = null): array
    {
        $today = self::today();
        $asOf ??= $today;
        $divisionId = self::divisionOf($districtId);
        $out = [];

        foreach (array_filter([$divisionId, 'country']) as $reach) {
            $missing = array_values(array_diff($subjectIds, array_keys($out)));

            if ($missing === []) {
                break;
            }

            $rows = self::newest($missing, $kind, $asOf, $reach === 'country' ? null : $reach)->groupBy('price_subject_id');

            foreach ($rows as $subjectId => $of) {
                $found = self::nearest($of, $districtId, $upazilaId, $divisionId);

                if ($found !== null) {
                    $out[$subjectId] = self::make((string) $subjectId, $found[0], $found[1], $today);
                }
            }
        }

        // In the order asked for.
        return array_replace(array_intersect_key(array_fill_keys($subjectIds, null), $out), $out);
    }

    /**
     * How prices moved: for each PriceNow, the same markets a day, a week and
     * a month before. Only markets with a price then and now are compared, so
     * another market coming in does not look like a change. Null = no price then.
     *
     * @param  array<string, PriceNow>  $nows  what nowMany() gave
     * @param  list<int>  $daysBack
     * @return array<string, array<int, ?array{day: string, was: int, now: int, diff: int, percent: float}>> subject id => days back => ...; day = the day the older price is of
     */
    public static function changes(array $nows, array $daysBack = [1, 7, 30]): array
    {
        $ranges = [];
        $markets = [];

        foreach ($nows as $now) {
            $markets = array_merge($markets, $now->marketIds);

            foreach ($daysBack as $back) {
                $ranges[$now->day.'|'.$back] = self::before($now->day, $back);
            }
        }

        $rows = $nows === [] ? collect() : self::base()
            ->whereIn('p.price_subject_id', array_map(fn (PriceNow $n) => $n->subjectId, array_values($nows)))
            ->whereIn('p.price_market_id', array_values(array_unique($markets)))
            ->where(function ($q) use ($ranges) {
                foreach ($ranges as [$from, $to]) {
                    $q->orWhereBetween('p.day', [$from, $to]);
                }
            })
            ->get()->groupBy('price_subject_id');

        // What the same markets say now.
        $present = $nows === [] ? collect() : self::base()
            ->whereIn('p.price_subject_id', array_map(fn (PriceNow $n) => $n->subjectId, array_values($nows)))
            ->whereIn('p.price_market_id', array_values(array_unique($markets)))
            ->whereBetween('p.day', [min(array_map(fn (PriceNow $n) => $n->fromDay, $nows)), max(array_map(fn (PriceNow $n) => $n->day, $nows))])
            ->get()->groupBy('price_subject_id');

        $out = [];

        foreach ($nows as $key => $now) {
            $of = ($rows[$now->subjectId] ?? collect())->where('kind', $now->kind)->whereIn('price_market_id', $now->marketIds);
            $here = self::byMarket(($present[$now->subjectId] ?? collect())->where('kind', $now->kind)->whereIn('price_market_id', $now->marketIds)->whereBetween('day', [$now->fromDay, $now->day]));

            foreach ($daysBack as $back) {
                [$from, $to] = $ranges[$now->day.'|'.$back];
                $then = self::byMarket($of->whereBetween('day', [$from, $to]));
                $both = array_intersect_key($then, $here);
                // The older price has to be of a day before the newer one of that market.
                $both = array_filter($both, fn (array $m, string $id) => $m['day'] < $here[$id]['day'], ARRAY_FILTER_USE_BOTH);

                if ($both === []) {
                    $out[$key][$back] = null;

                    continue;
                }

                $was = self::middle(array_column($both, 'middle'));
                $is = self::middle(array_column(array_intersect_key($here, $both), 'middle'));
                $out[$key][$back] = ['day' => max(array_column($both, 'day')), 'was' => $was, 'now' => $is, 'diff' => $is - $was, 'percent' => round(($is - $was) * 100 / $was, 1)];
            }
        }

        return $out;
    }

    /**
     * Day by day, oldest first; a day on which nothing was told is not in the
     * list (leave the gap open). $placeId is the id of a market, or of an
     * upazila, district or division when $place says so; null = the country.
     *
     * @param  string  $place  market, upazila, district or division
     * @return list<array{day: string, low: int, high: int, middle: int, markets: int, checked: bool}>
     */
    public static function series(string $subjectId, ?string $placeId, string $from, string $to, string $place = 'market', ?string $kind = null): array
    {
        $column = ['market' => 'p.price_market_id', 'upazila' => 'm.upazila_id', 'district' => 'm.district_id', 'division' => 'm.division_id'][$place];

        $rows = self::base(['active', 'closed'])->where('p.price_subject_id', $subjectId)->whereBetween('p.day', [$from, $to])
            ->when($placeId !== null, fn ($q) => $q->where($column, $placeId))
            ->when($kind !== null, fn ($q) => $q->where('p.kind', $kind))
            ->orderBy('p.day')->get();

        if ($kind === null) {
            $rows = self::firstKind($rows);
        }

        $out = [];

        foreach ($rows->groupBy('day') as $day => $of) {
            $markets = self::byMarket($of);
            $out[] = ['day' => (string) $day, 'low' => min(array_column($markets, 'low')), 'high' => max(array_column($markets, 'high')), 'middle' => self::middle(array_column($markets, 'middle')),
                'markets' => count($markets), 'checked' => ! in_array(false, array_column($markets, 'checked'), true)];
        }

        return $out;
    }

    /**
     * Month by month out of series(): the middle of the days' middles.
     *
     * @param  list<array{day: string, low: int, high: int, middle: int}>  $series
     * @return array<string, array{low: int, high: int, middle: int, days: int}> "2026-12" => ...
     */
    public static function months(array $series): array
    {
        $out = [];

        foreach (collect($series)->groupBy(fn (array $d) => substr($d['day'], 0, 7)) as $month => $days) {
            $out[(string) $month] = ['low' => $days->min('low'), 'high' => $days->max('high'), 'middle' => self::middle($days->pluck('middle')->all()), 'days' => $days->count()];
        }

        return $out;
    }

    /**
     * The newest price of a thing at each market around a place: nearest
     * first (same upazila, district, division), in an area the dearest first.
     * Without a district the whole country.
     *
     * @return list<MarketNow>
     */
    public static function markets(string $subjectId, ?string $districtId, ?string $upazilaId, ?string $kind = null, ?string $asOf = null): array
    {
        $divisionId = self::divisionOf($districtId);
        $rows = self::newest([$subjectId], $kind, $asOf ?? self::today(), $divisionId);

        if ($kind === null) {
            $rows = self::firstKind($rows);
        }

        $out = self::marketRows($rows, $districtId, $upazilaId, $divisionId);
        usort($out, fn (MarketNow $a, MarketNow $b) => [array_search($a->near, self::AREAS, true), -$a->middle, $a->market->name_bn] <=> [array_search($b->near, self::AREAS, true), -$b->middle, $b->market->name_bn]);

        return $out;
    }

    /**
     * The newest price of some things at some markets, for people who follow
     * them.
     *
     * @param  list<string>  $subjectIds
     * @param  list<string>  $marketIds
     * @return array<string, MarketNow> "subject id|market id|kind" => price
     */
    public static function atMarkets(array $subjectIds, array $marketIds, ?string $asOf = null): array
    {
        $out = [];

        foreach (self::newest($subjectIds, null, $asOf ?? self::today(), null, $marketIds)->groupBy('price_subject_id') as $subjectId => $rows) {
            foreach ($rows->groupBy('kind') as $kind => $of) {
                foreach (self::marketRows($of, null, null, null) as $row) {
                    $out[$subjectId.'|'.$row->market->getKey().'|'.$kind] = $row;
                }
            }
        }

        return $out;
    }

    /** The middle of whole numbers: the one in the middle, or halfway between the two there. @param list<int> $values */
    public static function middle(array $values): int
    {
        sort($values);
        $n = count($values);

        return $n % 2 === 1 ? $values[intdiv($n, 2)] : intdiv($values[$n / 2 - 1] + $values[$n / 2] + 1, 2);
    }

    public static function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }

    private static function divisionOf(?string $districtId): ?string
    {
        return $districtId === null ? null : District::query()->whereKey($districtId)->value('division_id');
    }

    /** Rows that count, with the place of their market. @param list<string> $states states of the market */
    private static function base(array $states = ['active']): Builder
    {
        return DB::table('market_prices as p')->join('price_markets as m', 'm.id', '=', 'p.price_market_id')
            ->whereNull('p.replaced_at')->whereIn('p.state', [MarketPrice::NEW, MarketPrice::CHECKED])->where('p.grade', '')->whereIn('m.state', $states)
            ->select('p.price_subject_id', 'p.price_market_id', 'p.kind', 'p.day', 'p.low_milli', 'p.high_milli', 'p.middle_milli', 'p.state', 'm.upazila_id', 'm.district_id', 'm.division_id');
    }

    /** The rows of the newest day of each subject, market and kind. */
    private static function newest(array $subjectIds, ?string $kind, string $asOf, ?string $divisionId, ?array $marketIds = null): Collection
    {
        $from = Carbon::parse($asOf)->subDays((int) PriceSettings::get('lookback_days'))->toDateString();

        $inner = self::base()->whereIn('p.price_subject_id', $subjectIds)->whereBetween('p.day', [$from, $asOf])
            ->when($kind !== null, fn ($q) => $q->where('p.kind', $kind))
            ->when($divisionId !== null, fn ($q) => $q->where('m.division_id', $divisionId))
            ->when($marketIds !== null, fn ($q) => $q->whereIn('p.price_market_id', $marketIds))
            ->selectRaw('max(p.day) over (partition by p.price_subject_id, p.price_market_id, p.kind) as newest');

        return DB::query()->fromSub($inner, 't')->whereColumn('day', 'newest')->get();
    }

    /** Which area and kind to show for a subject: [area, rows], or null. */
    private static function nearest(Collection $rows, ?string $districtId, ?string $upazilaId, ?string $divisionId): ?array
    {
        $ids = ['upazila' => $upazilaId, 'district' => $districtId, 'division' => $divisionId];

        // A wholesale price in the own district says more to a farmer than a retail price next door, one in another division does not.
        foreach ([['upazila', 'district'], ['division'], ['country']] as $step) {
            foreach (MarketPrice::KINDS as $kind) {
                foreach ($step as $area) {
                    $of = $area === 'country' ? $rows->where('kind', $kind) : ($ids[$area] === null ? collect() : $rows->where('kind', $kind)->where($area.'_id', $ids[$area]));

                    if ($of->isNotEmpty()) {
                        return [$area, $of];
                    }
                }
            }
        }

        return null;
    }

    private static function make(string $subjectId, string $area, Collection $rows, string $today): PriceNow
    {
        $day = $rows->max('day');
        $oldest = Carbon::parse($day)->subDays((int) PriceSettings::get('window_days'))->toDateString();
        $rows = $rows->where('day', '>=', $oldest);
        $markets = self::byMarket($rows);

        return new PriceNow($subjectId, $rows->first()->kind, $area, $day, self::age($day, $today), min(array_column($markets, 'day')),
            min(array_column($markets, 'low')), max(array_column($markets, 'high')), self::middle(array_column($markets, 'middle')),
            count($markets), array_sum(array_column($markets, 'reports')), ! in_array(false, array_column($markets, 'checked'), true), array_map(strval(...), array_keys($markets)));
    }

    /** @return list<MarketNow> */
    private static function marketRows(Collection $rows, ?string $districtId, ?string $upazilaId, ?string $divisionId): array
    {
        $today = self::today();
        $figures = self::byMarket($rows);
        $markets = PriceMarket::query()->with(['upazila', 'district'])->whereIn('id', array_keys($figures))->get()->keyBy('id');
        $out = [];

        foreach ($figures as $id => $f) {
            $market = $markets[$id];
            $near = match (true) {
                $upazilaId !== null && $market->upazila_id === $upazilaId => 'upazila',
                $districtId !== null && $market->district_id === $districtId => 'district',
                $divisionId !== null && $market->division_id === $divisionId => 'division',
                default => 'country',
            };
            $out[] = new MarketNow($market, $f['kind'], $f['day'], self::age($f['day'], $today), $f['low'], $f['high'], $f['middle'], $f['reports'], $f['checked'], $near);
        }

        return $out;
    }

    /**
     * The newest day of each market in the rows: checked prices first, else those of people.
     *
     * @return array<string, array{kind: string, day: string, low: int, high: int, middle: int, reports: int, checked: bool}> market id => ...
     */
    private static function byMarket(Collection $rows): array
    {
        $out = [];

        foreach ($rows->groupBy('price_market_id') as $marketId => $of) {
            $day = $of->max('day');
            $of = $of->where('day', $day);
            $checked = $of->where('state', MarketPrice::CHECKED);
            $use = $checked->isNotEmpty() ? $checked : $of;
            $out[(string) $marketId] = ['kind' => $use->first()->kind, 'day' => (string) $day, 'low' => (int) $use->min('low_milli'), 'high' => (int) $use->max('high_milli'),
                'middle' => self::middle($use->map(fn ($r) => (int) $r->middle_milli)->values()->all()), 'reports' => $use->count(), 'checked' => $checked->isNotEmpty()];
        }

        return $out;
    }

    private static function firstKind(Collection $rows): Collection
    {
        foreach (MarketPrice::KINDS as $kind) {
            if (($of = $rows->where('kind', $kind))->isNotEmpty()) {
                return $of;
            }
        }

        return collect();
    }

    /** The days in which "so many days before" is looked for: that day, or a little earlier (a haat sits once or twice a week). @return array{0: string, 1: string} */
    private static function before(string $day, int $back): array
    {
        $to = Carbon::parse($day)->subDays($back);

        return [$to->copy()->subDays($back < 7 ? 2 : ($back < 30 ? 3 : 7))->toDateString(), $to->toDateString()];
    }

    private static function age(string $day, string $today): int
    {
        return max(0, (int) Carbon::parse($day)->diffInDays(Carbon::parse($today)));
    }
}
