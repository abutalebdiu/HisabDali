<?php

namespace App\Modules\FuelLogs\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\Drivers\Models\Driver;
use App\Modules\FuelLogs\Models\FuelFill;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * M40.02 The fuel book added up: a month of all vehicles, by driver, by
 * pump. Money "in the books" is what stands in a voucher; the rest was paid
 * by the driver himself, or is road money that is not settled yet. Reads
 * only. Added by hand (batch 25).
 */
final class FuelSheets
{
    /** SQL: the voucher of the fill stands. */
    private const BOOKED = "exists (select 1 from vouchers bv where bv.id = fuel_fills.voucher_id and bv.status = 'posted')";

    /**
     * @param  array{vehicle?: ?string, driver?: ?string, kind?: ?string, paid?: ?string, pump?: ?string, from?: ?string, to?: ?string}  $filters
     * @return Builder<FuelFill>
     */
    public static function query(Business $business, array $filters): Builder
    {
        return FuelFill::query()->withoutGlobalScope('business')->standing()->where('fuel_fills.business_id', $business->getKey())
            ->when($filters['from'] ?? null, fn (Builder $q, string $d) => $q->where('fuel_fills.filled_on', '>=', $d))
            ->when($filters['to'] ?? null, fn (Builder $q, string $d) => $q->where('fuel_fills.filled_on', '<=', $d))
            ->when($filters['vehicle'] ?? null, fn (Builder $q, string $id) => $q->where('fuel_fills.asset_id', $id))
            ->when($filters['driver'] ?? null, fn (Builder $q, string $id) => $q->where('fuel_fills.driver_id', $id))
            ->when($filters['kind'] ?? null, fn (Builder $q, string $k) => $q->where('fuel_fills.kind', $k))
            ->when($filters['paid'] ?? null, fn (Builder $q, string $p) => $q->where('fuel_fills.paid_by', $p))
            ->when($filters['pump'] ?? null, fn (Builder $q, string $p) => str_starts_with($p, 'p-') ? $q->where('fuel_fills.party_id', substr($p, 2)) : $q->whereNull('fuel_fills.party_id')->where('fuel_fills.pump_key', $p));
    }

    /** Sums of a list. @return array{count: int, paisa: int, booked: int, driver: int, open: int, qty: array<string, float>} qty by unit */
    public static function sums(Builder $query): array
    {
        $out = ['count' => 0, 'paisa' => 0, 'booked' => 0, 'driver' => 0, 'open' => 0, 'qty' => []];

        foreach ((clone $query)->toBase()->groupBy('fuel_fills.tank')->selectRaw('fuel_fills.tank, count(*) as n, sum(qty) as qty, '.self::money())->get() as $r) {
            self::add($out, $r);
        }

        return $out;
    }

    /**
     * Each vehicle in a month, by its name; km and km a litre are of the
     * rounds that ended in it.
     *
     * @return array{rows: list<array{vehicle: Asset, sums: array<string, mixed>, km: float, per: array<string, ?float>, per_km: ?int, watch: int}>, sums: array<string, mixed>}
     */
    public static function month(Business $business, string $from, string $to): array
    {
        $by = self::query($business, ['from' => $from, 'to' => $to])->toBase()->groupBy('fuel_fills.asset_id', 'fuel_fills.tank')->selectRaw('fuel_fills.asset_id, fuel_fills.tank, count(*) as n, sum(qty) as qty, '.self::money())->get()->groupBy('asset_id');
        $ids = $by->keys()->map(fn ($id) => (string) $id)->all();
        $vehicles = Asset::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', $ids)->orderBy('name')->orderBy('code')->get();
        $fills = Rounds::fills($ids, $from, $to);
        $rounds = Rounds::of($fills);
        $watch = FuelWatch::of($business, $fills, $rounds);
        $ended = collect($rounds)->filter(fn (array $r) => $r['to'] >= $from)->groupBy('asset_id');
        $of = $fills->groupBy('asset_id');
        $all = ['count' => 0, 'paisa' => 0, 'booked' => 0, 'driver' => 0, 'open' => 0, 'qty' => []];
        $rows = [];

        foreach ($vehicles as $vehicle) {
            $id = (string) $vehicle->getKey();
            $sums = ['count' => 0, 'paisa' => 0, 'booked' => 0, 'driver' => 0, 'open' => 0, 'qty' => []];

            foreach ($by[$id] as $r) {
                self::add($sums, $r);
                self::add($all, $r);
            }

            $mine = $ended[$id] ?? collect();
            $rows[] = ['vehicle' => $vehicle, 'sums' => $sums, 'per' => $mine->groupBy('tank')->map(fn (Collection $r) => Rounds::average($r))->filter()->all(), 'per_km' => Rounds::perKm($of[$id] ?? collect(), $from, $to),
                'watch' => ($of[$id] ?? collect())->filter(fn (object $f) => $f->day >= $from && ! $f->checked && isset($watch[$f->id]))->count()];
        }

        return ['rows' => $rows, 'sums' => $all];
    }

    /**
     * How far every vehicle went on a litre, next to all of its kind.
     *
     * @return list<array{vehicle: Asset, tank: string, km: float, per: ?float, set: ?float, kind_per: ?float}> per is null when there were only mixed rounds
     */
    public static function rounds(Business $business, string $from, string $to): array
    {
        $ids = Rounds::vehicles($business, $from, $to);
        $rounds = collect(Rounds::of(Rounds::fills($ids, $from, $to)))->filter(fn (array $r) => $r['to'] >= $from);
        $vehicles = Asset::query()->withoutGlobalScope('business')->whereIn('id', $ids)->orderBy('name')->orderBy('code')->get()->keyBy(fn (Asset $a) => (string) $a->getKey());
        $ofKind = $rounds->groupBy(fn (array $r) => Vehicles::kindOf($vehicles[$r['asset_id']]).'|'.$r['tank']);
        $set = Tanks::of($ids);
        $out = [];

        foreach ($vehicles as $id => $vehicle) {
            foreach ($rounds->where('asset_id', $id)->groupBy('tank') as $tank => $own) {
                $all = $ofKind[Vehicles::kindOf($vehicle).'|'.$tank];
                $out[] = ['vehicle' => $vehicle, 'tank' => $tank, 'km' => (float) $own->where('mixed', false)->sum('km'), 'per' => Rounds::average($own), 'set' => $set[$id][$tank]?->expected ?? null,
                    'kind_per' => $all->pluck('asset_id')->unique()->count() > 1 ? Rounds::average($all) : null];
            }
        }

        return $out;
    }

    /**
     * Each driver with each kind of vehicle and fuel. Km a litre only over
     * rounds that were wholly his, next to all of that kind.
     *
     * @return list<array{driver: ?Driver, vehicle_kind: string, tank: string, count: int, qty: float, paisa: int, km: float, per: ?float, kind_per: ?float}>
     */
    public static function drivers(Business $business, string $from, string $to): array
    {
        $by = self::query($business, ['from' => $from, 'to' => $to])->toBase()->groupBy('fuel_fills.driver_id', 'fuel_fills.asset_id', 'fuel_fills.tank')
            ->selectRaw('fuel_fills.driver_id, fuel_fills.asset_id, fuel_fills.tank, count(*) as n, sum(qty) as qty, sum(amount_paisa) as paisa')->get();
        $ids = $by->pluck('asset_id')->unique()->map(fn ($id) => (string) $id)->values()->all();
        $kinds = self::kinds($ids);
        $drivers = Driver::query()->withoutGlobalScope('business')->whereIn('id', $by->pluck('driver_id')->filter()->unique()->all())->with('party')->get()->keyBy(fn (Driver $d) => (string) $d->getKey());
        $rounds = collect(Rounds::of(Rounds::fills($ids, $from, $to)))->filter(fn (array $r) => $r['to'] >= $from);
        $ofKind = $rounds->groupBy(fn (array $r) => $kinds[$r['asset_id']].'|'.$r['tank'])->map(fn (Collection $r) => Rounds::average($r));
        $own = $rounds->filter(fn (array $r) => $r['driver_id'] !== null)->groupBy(fn (array $r) => $r['driver_id'].'|'.$kinds[$r['asset_id']].'|'.$r['tank']);
        $out = [];

        foreach ($by as $r) {
            $key = $r->driver_id.'|'.($kind = $kinds[(string) $r->asset_id]).'|'.$r->tank;
            $mine = $own[$key] ?? collect();
            $out[$key] ??= ['driver' => $drivers[(string) $r->driver_id] ?? null, 'vehicle_kind' => $kind, 'tank' => $r->tank, 'count' => 0, 'qty' => 0.0, 'paisa' => 0,
                'km' => (float) $mine->where('mixed', false)->sum('km'), 'per' => Rounds::average($mine), 'kind_per' => $ofKind[$kind.'|'.$r->tank] ?? null];
            $out[$key]['count'] += (int) $r->n;
            $out[$key]['qty'] += (float) $r->qty;
            $out[$key]['paisa'] += (int) $r->paisa;
        }

        // Those without a driver last.
        usort($out, fn (array $a, array $b) => [$a['driver'] === null, $a['driver']?->displayName(), -$a['paisa']] <=> [$b['driver'] === null, $b['driver']?->displayName(), -$b['paisa']]);

        return $out;
    }

    /**
     * Each pump: how much came from it, and what is owed to it today in all
     * (2010, also for other things). Fuel out of the own stock is not here.
     *
     * @return list<array{key: ?string, name: ?string, party: ?Party, count: int, qty: array<string, float>, paisa: int, credit: int, owed: ?int}>
     */
    public static function pumps(Business $business, string $from, string $to): array
    {
        $by = self::query($business, ['from' => $from, 'to' => $to])->where('paid_by', '!=', FuelFill::STOCK)->toBase()->groupBy('fuel_fills.party_id', 'fuel_fills.pump_key', 'fuel_fills.tank')
            ->selectRaw("fuel_fills.party_id, fuel_fills.pump_key, fuel_fills.tank, (array_agg(pump_name order by filled_at desc))[1] as name, count(*) as n, sum(qty) as qty, sum(amount_paisa) as paisa, coalesce(sum(amount_paisa) filter (where paid_by = 'credit'), 0) as credit")->get();
        $owed = array_filter(Suppliers::owedAll($business));
        // A pump that is still owed something stands here in a month without fuel too.
        $earlier = $owed === [] ? [] : FuelFill::query()->withoutGlobalScope('business')->standing()->where('business_id', $business->getKey())->where('paid_by', FuelFill::CREDIT)->whereIn('party_id', array_keys($owed))->distinct()->pluck('party_id')->map(fn ($id) => (string) $id)->all();
        $parties = Party::query()->withoutGlobalScope('business')->whereIn('id', $by->pluck('party_id')->filter()->merge($earlier)->unique()->values()->all())->get()->keyBy(fn (Party $p) => (string) $p->getKey());
        $blank = fn (?string $party, ?string $key, ?string $name) => ['key' => $party !== null ? 'p-'.$party : $key, 'name' => $party !== null ? $parties[$party]?->name : $name, 'party' => $party === null ? null : $parties[$party], 'count' => 0, 'qty' => [], 'paisa' => 0, 'credit' => 0, 'owed' => $party === null ? null : ($owed[$party] ?? 0)];
        $out = [];

        foreach ($by as $r) {
            $key = $r->party_id !== null ? 'p-'.$r->party_id : 'n-'.$r->pump_key;
            $out[$key] ??= $blank($r->party_id === null ? null : (string) $r->party_id, $r->pump_key, $r->name);
            $out[$key]['count'] += (int) $r->n;
            $out[$key]['paisa'] += (int) $r->paisa;
            $out[$key]['credit'] += (int) $r->credit;
            $unit = FuelSettings::UNITS[$r->tank];
            $out[$key]['qty'][$unit] = ($out[$key]['qty'][$unit] ?? 0) + (float) $r->qty;
        }

        foreach ($earlier as $id) {
            $out['p-'.$id] ??= $blank($id, null, null);
        }

        usort($out, fn (array $a, array $b) => [$a['key'] === null, -$a['paisa'], $a['name']] <=> [$b['key'] === null, -$b['paisa'], $b['name']]);

        return $out;
    }

    /** Km a litre of all vehicles of the same kind, for comparing one of them. @return ?float */
    public static function ofKind(Business $business, Asset $vehicle, string $tank, string $from): ?float
    {
        $kind = Vehicles::kindOf($vehicle);
        $ids = Vehicles::query($business)->whereKeyNot($vehicle->getKey())->get()->filter(fn (Asset $a) => Vehicles::kindOf($a) === $kind)->map(fn (Asset $a) => (string) $a->getKey())->values()->all();

        return Rounds::average(array_filter(Rounds::of(Rounds::fills($ids, $from)), fn (array $r) => $r['tank'] === $tank && $r['to'] >= $from));
    }

    /** "২০ লিটার, ১২ ঘনমিটার" @param array<string, float> $qty by unit */
    public static function quantities(array $qty): string
    {
        return implode(', ', array_map(fn (string $unit, float $n) => Display::quantity(round($n, 2)).' '.__('fuel_logs.units.'.$unit), array_keys($qty), $qty));
    }

    private static function money(): string
    {
        return 'sum(amount_paisa) as paisa, coalesce(sum(amount_paisa) filter (where '.self::BOOKED.'), 0) as booked, coalesce(sum(amount_paisa) filter (where paid_by = \'driver\' and not '.self::BOOKED.'), 0) as driver';
    }

    /** @param array<string, mixed> $sums */
    private static function add(array &$sums, object $r): void
    {
        $unit = FuelSettings::UNITS[$r->tank];
        $sums['count'] += (int) $r->n;
        $sums['paisa'] += (int) $r->paisa;
        $sums['booked'] += (int) $r->booked;
        $sums['driver'] += (int) $r->driver;
        $sums['open'] += (int) $r->paisa - (int) $r->booked - (int) $r->driver;
        $sums['qty'][$unit] = ($sums['qty'][$unit] ?? 0) + (float) $r->qty;
    }

    /** @param list<string> $ids @return array<string, string> */
    private static function kinds(array $ids): array
    {
        return Asset::query()->withoutGlobalScope('business')->whereIn('id', $ids)->get()->mapWithKeys(fn (Asset $a) => [(string) $a->getKey() => Vehicles::kindOf($a)])->all();
    }
}
