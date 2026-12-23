<?php

namespace App\Modules\VehicleIncidents\Support;

use App\Models\Asset;
use App\Models\Voucher;
use App\Modules\Drivers\Models\Driver;
use App\Modules\VehicleIncidents\Models\VehicleIncident;
use App\Modules\VehicleIncidents\Models\VehicleIncidentMoney;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\BanglaInput;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** M37.06 Reading: the list with its filters, sums per vehicle and driver, and the few lines on their own pages. Added by hand (batch 24). */
final class IncidentList
{
    /**
     * @param  array{kind?: ?string, state?: ?string, vehicle?: ?string, driver?: ?string, from?: ?string, to?: ?string, q?: ?string}  $f  state: open, settled, cancelled, late (a fine whose last day is over), null = all that stand
     * @param  bool  $secret  the number of the case is searched too
     */
    public static function query(string $businessId, array $f, bool $secret = false): Builder
    {
        $words = trim((string) ($f['q'] ?? ''));
        // Digits of either script find both.
        $like = '%'.addcslashes(mb_strtolower((string) BanglaInput::digits($words)), '%_\\').'%';
        $in = fn (string $column) => "translate(lower(coalesce({$column}, '')), '০১২৩৪৫৬৭৮৯', '0123456789') like ?";

        return VehicleIncident::query()->withoutGlobalScope('business')->where('vehicle_incidents.business_id', $businessId)
            ->when($f['kind'] ?? null, fn ($q, $v) => $q->where('kind', $v))
            ->when($f['vehicle'] ?? null, fn ($q, $v) => $q->where('asset_id', $v))
            ->when($f['driver'] ?? null, fn ($q, $v) => $q->where('driver_id', $v))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('day', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('day', '<=', $v))
            ->when(true, fn ($q) => match ($f['state'] ?? null) {
                'late' => $q->where('state', VehicleIncident::OPEN)->where('deadline_on', '<', IncidentSettings::today()),
                null, '' => $q->standing(),
                default => $q->where('state', $f['state']),
            })
            ->when($words !== '', fn ($q) => $q->where(fn ($w) => $w
                ->whereExists(fn ($a) => $a->selectRaw('1')->from('activities')->whereColumn('activities.id', 'vehicle_incidents.activity_id')->where(fn ($x) => $x->whereRaw($in('activities.notes'), [$like])->orWhereRaw($in("activities.attributes->>'place'"), [$like])->orWhereRaw($in("activities.attributes->>'other_side'"), [$like])))
                ->when($secret, fn ($x) => $x->orWhereRaw($in('police_no'), [$like]))));
    }

    /**
     * What the filtered list adds up to, in paisa.
     *
     * @return array{count: int, cost: int, share: int, back: int, own: int}
     */
    public static function totals(Builder $list): array
    {
        $ids = (clone $list)->toBase()->select('vehicle_incidents.id');
        $sums = VehicleIncidentMoney::query()->withoutGlobalScope('business')->whereIn('vehicle_incident_id', $ids)->live()->toBase()->groupBy('kind')->selectRaw('kind, SUM(amount_paisa) AS paisa')->pluck('paisa', 'kind');
        [$cost, $share, $back] = array_map(fn (string $k) => (int) ($sums[$k] ?? 0), VehicleIncidentMoney::KINDS);

        return ['count' => (clone $list)->count(), 'cost' => $cost, 'share' => $share, 'back' => $back, 'own' => $cost - $share - $back];
    }

    /**
     * Sums per vehicle or per driver of the filtered list, the dearest first.
     *
     * @param  string  $by  vehicle or driver
     * @return list<array{id: ?string, name: string, accidents: int, fines: int, cost: int, share: int, back: int, own: int}> id null: no driver known
     */
    public static function by(Builder $list, string $by): array
    {
        $column = $by === 'driver' ? 'driver_id' : 'asset_id';
        $money = DB::table('vehicle_incident_money as m')->join('vouchers as v', 'v.id', '=', 'm.voucher_id')->where('v.status', Voucher::POSTED)->groupBy('m.vehicle_incident_id')
            ->selectRaw("m.vehicle_incident_id AS id, SUM(m.amount_paisa) FILTER (WHERE m.kind = 'cost') AS cost, SUM(m.amount_paisa) FILTER (WHERE m.kind = 'share') AS share, SUM(m.amount_paisa) FILTER (WHERE m.kind = 'recovery') AS back");
        $rows = (clone $list)->toBase()->leftJoinSub($money, 's', 's.id', '=', 'vehicle_incidents.id')->groupBy('vehicle_incidents.'.$column)
            ->selectRaw("vehicle_incidents.{$column} AS key, COUNT(*) FILTER (WHERE vehicle_incidents.kind <> 'fine') AS accidents, COUNT(*) FILTER (WHERE vehicle_incidents.kind = 'fine') AS fines, COALESCE(SUM(s.cost), 0) AS cost, COALESCE(SUM(s.share), 0) AS share, COALESCE(SUM(s.back), 0) AS back")->get();
        $keys = $rows->pluck('key')->filter()->all();
        $names = $by === 'driver'
            ? Driver::query()->withoutGlobalScope('business')->whereKey($keys)->with('party')->get()->mapWithKeys(fn (Driver $d) => [(string) $d->getKey() => $d->displayName()])
            : Asset::query()->withoutGlobalScope('business')->whereKey($keys)->get()->mapWithKeys(fn (Asset $a) => [(string) $a->getKey() => Vehicles::label($a)]);

        $out = $rows->map(fn ($r) => [
            'id' => $r->key === null ? null : (string) $r->key, 'name' => $r->key === null ? (string) __('vehicle_incidents.driver_unknown') : (string) ($names[(string) $r->key] ?? ''), 'accidents' => (int) $r->accidents, 'fines' => (int) $r->fines,
            'cost' => (int) $r->cost, 'share' => (int) $r->share, 'back' => (int) $r->back, 'own' => (int) $r->cost - (int) $r->share - (int) $r->back,
        ])->all();
        usort($out, fn ($a, $b) => [$b['cost'], $b['accidents'] + $b['fines'], $a['name']] <=> [$a['cost'], $a['accidents'] + $a['fines'], $b['name']]);

        return $out;
    }

    /**
     * For the page of one vehicle or one driver: the last few, and what they add up to.
     *
     * @return array{rows: Collection<int, VehicleIncident>, sums: array<string, array{cost: int, share: int, back: int, own: int}>, totals: array{count: int, cost: int, share: int, back: int, own: int}}
     */
    public static function recent(string $businessId, ?string $vehicleId, ?string $driverId = null): array
    {
        $list = self::query($businessId, ['vehicle' => $vehicleId, 'driver' => $driverId]);
        $rows = (clone $list)->with(['vehicle', 'driver.party'])->orderByDesc('day')->orderByDesc('created_at')->limit((int) IncidentSettings::get('recent'))->get();

        return ['rows' => $rows, 'sums' => IncidentMoney::sums($rows->map(fn (VehicleIncident $i) => (string) $i->getKey())->all()), 'totals' => self::totals($list)];
    }

    /** Vehicles to choose from, and the one that is written already. @return array<string, string> */
    public static function vehicles(string $businessId, ?string $keep = null): array
    {
        return Asset::query()->withoutGlobalScope('business')->where('business_id', $businessId)->ofType(Vehicles::TYPE)->where(fn ($q) => $q->where('status', Asset::ACTIVE)->when($keep, fn ($k) => $k->orWhere('id', $keep)))
            ->orderBy('code')->get()->mapWithKeys(fn (Asset $a) => [(string) $a->getKey() => Vehicles::label($a)])->all();
    }

    /** Drivers who work here, and the one that is written already. @return array<string, string> */
    public static function drivers(string $businessId, ?string $keep = null): array
    {
        return Driver::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where(fn ($q) => $q->where('status', Driver::ACTIVE)->when($keep, fn ($k) => $k->orWhere('id', $keep)))
            ->with('party')->get()->mapWithKeys(fn (Driver $d) => [(string) $d->getKey() => $d->displayName()])->sort()->all();
    }
}
