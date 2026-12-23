<?php

namespace App\Modules\CityBus\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\CityBus\Models\BusRoute;
use App\Modules\CityBus\Models\BusSheet;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Parties\Models\Party;
use App\Modules\Vehicles\Support\Vehicles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** M40.03 What the forms of a bus choose from: the buses, the crew (workers, drivers and employees among the parties), drivers and routes. No number is shown. Reads only. Added by hand (batch 26). */
final class BusPeople
{
    private const CREW = ['worker', 'driver'];

    /** Workers and drivers of the business. @return array<string, string> */
    public static function crew(string $businessId, array $also = []): array
    {
        return Party::query()->withoutGlobalScope('business')->where('business_id', $businessId)
            ->where(fn ($q) => $q->where(fn ($c) => $c->where('status', Party::ACTIVE)->whereHas('roles', fn ($r) => $r->whereIn('role_key', self::CREW)))->when(array_filter($also), fn ($a, $ids) => $a->orWhereIn('id', $ids)))
            ->orderBy('name')->get(['id', 'name'])->mapWithKeys(fn (Party $p) => [(string) $p->getKey() => (string) $p->name])->all();
    }

    /** The party when it is one of the crew already. */
    public static function one(string $businessId, string $id): ?string
    {
        $found = Party::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('status', Party::ACTIVE)->whereHas('roles', fn ($r) => $r->whereIn('role_key', self::CREW))->whereKey($id)->value('id');

        return $found === null ? null : (string) $found;
    }

    /** @return array<string, string> */
    public static function drivers(string $businessId, ?string $also = null): array
    {
        return Driver::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where(fn ($q) => $q->active()->when($also, fn ($a) => $a->orWhere('id', $also)))->with('party')->get()
            ->mapWithKeys(fn (Driver $d) => [(string) $d->getKey() => $d->displayName()])->sort()->all();
    }

    /** Active buses, and any other active vehicle a sheet was written for lately. @return Collection<int, Asset> */
    public static function buses(Business $business): Collection
    {
        $since = CarbonImmutable::parse(BusSettings::today())->subDays(60)->toDateString();
        $used = BusSheet::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('day', '>=', $since)->distinct()->pluck('asset_id')->map(fn ($id) => (string) $id)->all();

        return Vehicles::query($business)->orderBy('assets.code')->get()->filter(fn (Asset $a) => Vehicles::kindOf($a) === 'bus' || in_array((string) $a->getKey(), $used, true))->values();
    }

    /** Every vehicle that can have a sheet, buses first. @return array<string, string> */
    public static function vehicles(Business $business): array
    {
        return Vehicles::query($business)->orderBy('assets.code')->get()->sortBy(fn (Asset $a) => Vehicles::kindOf($a) === 'bus' ? 0 : 1)->mapWithKeys(fn (Asset $a) => [(string) $a->getKey() => Vehicles::label($a)])->all();
    }

    /** @return Collection<int, BusRoute> */
    public static function routes(string $businessId): Collection
    {
        return BusRoute::query()->withoutGlobalScope('business')->where('business_id', $businessId)->active()->orderBy('name')->get();
    }
}
