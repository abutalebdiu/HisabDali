<?php

namespace App\Modules\Locations\Support;

use App\Models\Union;
use App\Models\Upazila;
use App\Support\Site\PlaceNames;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M03.02, M03.05 Records keep the Bangla name of an upazila with the key of
 * its district, and the name of a union with both (App\Support\Site\PlaceNames).
 * So a name that goes from one place to its neighbour takes the records along.
 * This class says which place a name means now and how many records use it.
 * Reads only. Added by hand (batch 51).
 */
final class PlaceUse
{
    /** Tables that keep an upazila: table => [column of the district, column of the upazila]. PlaceUseTest finds a table that is missing here. */
    public const UPAZILAS = [
        'businesses' => ['district', 'upazila'], 'users' => ['district', 'upazila'], 'user_addresses' => ['district', 'upazila'], 'seller_stores' => ['district', 'upazila'],
        'shop_orders' => ['buyer_district', 'buyer_upazila'], 'seller_orders' => ['buyer_district', 'buyer_upazila'], 'price_offers' => ['district', 'upazila'],
        'ads' => ['district', 'upazila'], 'ad_searches' => ['districts', 'upazila'],
        'agent_jobs' => ['district', 'from_upazila', 'to_upazila'], 'agent_zones' => ['district', 'upazila'], 'courier_areas' => ['district', 'upazila'],
        'service_providers' => ['district', 'upazila'], 'service_provider_areas' => ['district', 'upazila'], 'service_closed_areas' => ['district', 'upazila'],
        'service_bookings' => ['district', 'upazila'], 'service_contracts' => ['district', 'upazila'], 'service_office_places' => ['district', 'upazila'],
        'farm_cases' => ['district', 'upazila'], 'con_projects' => ['district', 'upazila'], 'rent_houses' => ['district', 'upazila'], 'unit_conversions' => ['district', 'upazila'],
    ];

    /** Tables that keep a union: table => [column of the district, of the upazila, of the union]. */
    public const UNIONS = ['seller_stores' => ['district', 'upazila', 'union_name'], 'ads' => ['district', 'upazila', 'union_name'], 'ad_searches' => ['districts', 'upazila', 'union_name'], 'agent_jobs' => ['district', 'to_upazila', 'to_union'],
        'agent_zones' => ['district', 'upazila', 'unions']]; // a list of names

    /** How many records have this name for an upazila of the district. */
    public static function ofUpazila(string $district, string $name): int
    {
        $n = 0;

        foreach (self::UPAZILAS as $table => $columns) {
            $n += self::inDistrict($table, $columns[0], $district)
                ->where(fn (Builder $q) => array_map(fn (string $column) => $q->orWhereIn($column, self::written($name)), array_slice($columns, 1)))->count();
        }

        return $n;
    }

    /** How many records have this name for a union of the upazila (any of its names). */
    public static function ofUnion(string $district, string $upazila, string $name): int
    {
        $n = 0;
        $upazilas = PlaceNames::spellings(PlaceNames::upazilas($district), $upazila);

        foreach (self::UNIONS as $table => [$d, $u, $column]) {
            $n += self::inDistrict($table, $d, $district)->whereIn($u, $upazilas)->where(fn (Builder $q) => $column === 'unions'
                ? array_map(fn (string $one) => $q->orWhereJsonContains($column, $one), self::written($name)) : $q->whereIn($column, self::written($name)))->count();
        }

        return $n;
    }

    /**
     * The place that records with this name mean now, when it is another one than $except: a neighbour that has the name,
     * had it before or was put together out of one that had it. Null where no record keeps the name (thana, ward, village).
     *
     * @param  ?string  $district  key of the district
     * @param  ?string  $upazila  Bangla name of the upazila above a union
     * @return array{id: string, name: string, now: bool, records: int}|null now: the neighbour has the name today
     */
    public static function meantBy(string $level, ?string $type, ?string $district, ?string $upazila, string $name, ?string $except): ?array
    {
        if ($district === null || $type === Upazila::THANA || $type === 'ward' || ! in_array($level, ['upazila', 'union'], true)) {
            return null;
        }

        $list = $level === 'upazila' ? PlaceNames::upazilas($district) : PlaceNames::unions($district, $upazila);
        $i = PlaceNames::position($list, $name);
        $id = $i === null ? null : $list['ids'][$i];

        if ($id === null || $id === $except) {
            return null;
        }

        $model = $level === 'upazila' ? Upazila::class : Union::class;

        return ['id' => $id, 'name' => $list['rows'][$i][0], 'now' => $model::nameKey($list['rows'][$i][0]) === $model::nameKey($name),
            'records' => $level === 'upazila' ? self::ofUpazila($district, $name) : self::ofUnion($district, (string) $upazila, $name)];
    }

    private static function inDistrict(string $table, string $column, string $district): Builder
    {
        // A kept search has a list of districts; with an upazila it is one.
        return $column === 'districts' ? DB::table($table)->whereJsonContains($column, $district) : DB::table($table)->where($column, $district);
    }

    /** The name with "ড়", "ঢ়" and "য়" as two letters and, as before batch 50, as one. @return list<string> */
    private static function written(string $name): array
    {
        $two = ["\u{09DC}" => "\u{09A1}\u{09BC}", "\u{09DD}" => "\u{09A2}\u{09BC}", "\u{09DF}" => "\u{09AF}\u{09BC}"];

        return array_values(array_unique([$name, strtr($name, $two), strtr($name, array_flip($two))]));
    }
}
