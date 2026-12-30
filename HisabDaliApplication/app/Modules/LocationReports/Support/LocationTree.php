<?php

namespace App\Modules\LocationReports\Support;

use App\Models\District;
use App\Models\Union;
use App\Models\Upazila;
use App\Modules\LocationReports\Models\LocationStat;
use App\Modules\Locations\Support\Levels;
use Illuminate\Database\Eloquent\Model;

/**
 * M23.04 Where a business or a plot counts (FR-M23.04-05). Added by hand.
 *
 *  - A business counts in its own place and every place above it. Today a
 *    business keeps a district key and an upazila name (OI-36), so it
 *    counts in its upazila, district and division, never in a union.
 *  - A plot counts in its own union (assets.union_id), else its upazila or
 *    district, else in the business's place.
 *  - A merged or retired place is followed through replaced_by_id to the
 *    place in use now (current()), so a rebuild uses today's boundaries.
 *  - Villages are never a level: a village counts in its union (BR-M23.04-03).
 *
 * Places are returned as list of [level, id], top first.
 */
final class LocationTree
{
    /** @var array<string, list<array{0: string, 1: string}>> */
    private static array $cache = [];

    /** @return list<array{0: string, 1: string}> */
    public static function ofBusiness(?string $districtKey, ?string $upazilaName): array
    {
        $key = 'b|'.$districtKey.'|'.$upazilaName;

        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }

        $upazila = Upazila::findByDistrictKey($districtKey, $upazilaName);

        if ($upazila !== null) {
            return self::$cache[$key] = self::chain($upazila);
        }

        $district = District::byKey($districtKey);

        return self::$cache[$key] = $district ? self::chain($district->current()) : [];
    }

    /**
     * Places of a plot, or null when the plot has none (then the business's
     * place is used).
     *
     * @return list<array{0: string, 1: string}>|null
     */
    public static function ofAsset(?string $unionId, ?string $upazilaId, ?string $districtId): ?array
    {
        foreach ([['union', $unionId], ['upazila', $upazilaId], ['district', $districtId]] as [$level, $id]) {
            if (! $id) {
                continue;
            }

            $key = $level.'|'.$id;

            if (! isset(self::$cache[$key])) {
                $model = Levels::model($level);
                $place = $model::query()->find($id);
                self::$cache[$key] = $place ? self::chain($place->current()) : [];
            }

            if (self::$cache[$key] !== []) {
                return self::$cache[$key];
            }
        }

        return null;
    }

    /** The place and every place above it, top first. @return list<array{0: string, 1: string}> */
    public static function chain(Model $place): array
    {
        $out = [];
        $steps = 0;

        while ($place !== null && $steps < 6) {
            $level = $place::LEVEL;

            if (in_array($level, LocationStat::LEVELS, true)) {
                array_unshift($out, [$level, (string) $place->getKey()]);
            }

            $parent = $place->parentLocation();
            $place = $parent?->current();
            $steps++;
        }

        return $out;
    }

    /**
     * Places one level below a parent (all divisions for none), in tree
     * order (geo code, then name), active ones only.
     *
     * @return list<array{id: string, name: string, code: ?string}>
     */
    public static function children(?string $parentLevel, ?string $parentId): array
    {
        $level = $parentLevel === null ? 'division' : Levels::childOf($parentLevel);

        if ($level === null || ! in_array($level, LocationStat::LEVELS, true)) {
            return [];
        }

        $model = Levels::model($level);
        $q = $model::query()->where('status', 'active')->pickable();

        if ($parentLevel !== null) {
            $q->where($model::PARENT_KEY, $parentId);
        }

        return $q->orderBy('geo_code')->orderBy('name_bn')->get()
            ->map(fn (Model $p) => ['id' => (string) $p->getKey(), 'name' => self::label($p), 'code' => $p->geo_code])->all();
    }

    /** The parent place, or null for Bangladesh. */
    public static function find(?string $level, ?string $id): ?Model
    {
        if (! $level || ! $id || ! in_array($level, ['division', 'district', 'upazila'], true)) {
            return null;
        }

        return Levels::model($level)::query()->find($id);
    }

    /** The places above a place, for the breadcrumb. @return list<array{level: string, id: string, name: string}> */
    public static function breadcrumb(?Model $place): array
    {
        if ($place === null) {
            return [];
        }

        $out = [];
        foreach (self::chain($place) as [$level, $id]) {
            $p = Levels::model($level)::query()->find($id);
            $out[] = ['level' => $level, 'id' => $id, 'name' => $p ? self::label($p) : $id];
        }

        return $out;
    }

    public static function label(Model $place): string
    {
        return app()->getLocale() === 'en' && $place->name_en ? (string) $place->name_en : (string) $place->name_bn;
    }

    public static function flush(): void
    {
        self::$cache = [];
    }
}
