<?php

namespace App\Modules\Weather\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\District;
use App\Models\Upazila;
use App\Modules\Weather\Models\WeatherPlace;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M28.01 Which spot belongs to a business or a plot, and which spots have to
 * be asked for: those where a business with M28 on and in use lies or has a
 * plot (collect(), every hour) and those a page wished for because nothing
 * was there yet (want()). The place is never asked from the farmer again: it
 * is the one of the business and of the plot. Added by hand (batch 25).
 */
final class Places
{
    public static function ofBusiness(Business $business): ?Spot
    {
        $upazila = Upazila::findByDistrictKey($business->district, $business->upazila);

        return self::spot($upazila?->district ?? District::byKey($business->district), $upazila);
    }

    /** The place of the plot; one without a district has the place of its business. */
    public static function ofAsset(Asset $asset): ?Spot
    {
        $upazila = $asset->upazila?->current();
        $district = $upazila?->district ?? $asset->district?->current();

        if ($district !== null) {
            return self::spot($district, $upazila);
        }

        $business = Business::query()->find($asset->business_id);

        return $business === null ? null : self::ofBusiness($business);
    }

    public static function ofDistrict(string $key): ?Spot
    {
        return self::spot(District::byKey($key));
    }

    public static function spot(?District $district, ?Upazila $upazila = null): ?Spot
    {
        if ($district === null) {
            return null;
        }

        if ($upazila !== null && $upazila->lat !== null && $upazila->lng !== null) {
            return new Spot('u:'.$upazila->getKey(), round((float) $upazila->lat, 2), round((float) $upazila->lng, 2), $district, $upazila);
        }

        $point = $district->lat !== null && $district->lng !== null ? [$district->lat, $district->lng] : config('hisabdali.weather.district_points.'.$district->key);

        return is_array($point) && count($point) === 2 ? new Spot('d:'.$district->getKey(), round((float) $point[0], 2), round((float) $point[1], 2), $district) : null;
    }

    /**
     * The spots of the active plots, ponds and other places of a business
     * that lie somewhere else than the business.
     *
     * @return array<string, array{spot: Spot, names: list<string>}> by key of the spot
     */
    public static function elsewhere(Business $business, ?Spot $home): array
    {
        $out = [];
        $known = [];

        foreach (Asset::withoutGlobalScope('business')->where('business_id', $business->getKey())->active()->whereNotNull('district_id')->whereIn('asset_type', ['land', 'pond'])
            ->with(['district', 'upazila.district'])->orderBy('name')->limit(500)->get() as $asset) {
            $pair = $asset->district_id.'|'.$asset->upazila_id;
            $spot = $known[$pair] ??= self::ofAsset($asset);

            if ($spot !== null && $spot->key !== $home?->key) {
                $out[$spot->key] ??= ['spot' => $spot, 'names' => []];
                $out[$spot->key]['names'][] = (string) $asset->name;
            }
        }

        return array_slice($out, 0, (int) WeatherSettings::get('tabs'), true);
    }

    /** A page found nothing, or something old: the next run of the job asks for it. Writes at most once in a few minutes. */
    public static function want(Spot $spot): void
    {
        $place = WeatherPlace::query()->where('spot', $spot->key)->first(['id', 'wanted_at']);

        if ($place?->wanted_at === null || $place->wanted_at->lt(now()->subMinutes((int) WeatherSettings::get('retry_minutes')))) {
            self::put([$spot], 'wanted_at');
        }
    }

    /** Every hour: the spots of all businesses that use the weather. @return int how many */
    public static function collect(): int
    {
        if (! Services::isOn()) {
            return 0;
        }

        $spots = [];

        foreach (self::inUse()->distinct()->get(['b.district', 'b.upazila']) as $row) {
            $upazila = Upazila::findByDistrictKey($row->district, $row->upazila);
            $spot = self::spot($upazila?->district ?? District::byKey($row->district), $upazila);
            $spot === null || $spots[$spot->key] = $spot;
        }

        $pairs = self::inUse()->join('assets as a', 'a.business_id', '=', 'b.id')->where('a.status', Asset::ACTIVE)->whereIn('a.asset_type', ['land', 'pond'])->whereNotNull('a.district_id')
            ->distinct()->get(['a.district_id', 'a.upazila_id']);
        $districts = District::query()->findMany($pairs->pluck('district_id')->unique()->all())->keyBy('id');
        $upazilas = Upazila::query()->with('district')->findMany($pairs->pluck('upazila_id')->filter()->unique()->all())->keyBy('id');

        foreach ($pairs as $pair) {
            $upazila = $upazilas->get($pair->upazila_id)?->current();
            $spot = self::spot($upazila?->district ?? $districts->get($pair->district_id)?->current(), $upazila);
            $spot === null || $spots[$spot->key] = $spot;
        }

        self::put(array_values($spots), 'needed_at');

        return count($spots);
    }

    /** Businesses with M28 on where somebody signed in, whose phone was seen or whose books were written in the last days. */
    private static function inUse(): Builder
    {
        $since = now()->subDays((int) WeatherSettings::get('active_days'));

        return DB::table('businesses as b')->where('b.status', 'active')->whereNotNull('b.district')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules as m')->whereColumn('m.business_id', 'b.id')->where('m.module', 'M28')->where('m.enabled', true))
            ->where(fn ($w) => $w
                ->whereExists(fn ($q) => $q->selectRaw('1')->from('memberships as s')->join('users as u', 'u.id', '=', 's.user_id')->whereColumn('s.business_id', 'b.id')->where('s.status', 'active')
                    ->where(fn ($p) => $p->where('u.last_login_at', '>=', $since)->orWhereExists(fn ($d) => $d->selectRaw('1')->from('user_devices as d')->whereColumn('d.user_id', 'u.id')->where('d.last_seen_at', '>=', $since))))
                ->orWhereExists(fn ($q) => $q->selectRaw('1')->from('ledger_entries as j')->whereColumn('j.business_id', 'b.id')->where('j.entry_date', '>=', $since->toDateString())));
    }

    /** @param list<Spot> $spots */
    private static function put(array $spots, string $stamp): void
    {
        $now = now();

        foreach (array_chunk($spots, 200) as $some) {
            WeatherPlace::query()->upsert(array_map(fn (Spot $s) => [
                'id' => (new WeatherPlace)->newUniqueId(), 'district_id' => $s->district->getKey(), 'upazila_id' => $s->upazila?->getKey(), 'spot' => $s->key, 'lat' => $s->lat, 'lng' => $s->lng,
                $stamp => $now, 'created_at' => $now, 'updated_at' => $now,
            ], $some), ['spot'], ['lat', 'lng', $stamp, 'updated_at']);
        }
    }
}
