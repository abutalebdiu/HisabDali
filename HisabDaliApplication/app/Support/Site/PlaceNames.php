<?php

namespace App\Support\Site;

use App\Models\Union;
use App\Models\Upazila;
use App\Modules\Storefront\Support\ShopSellers;
use ArrayObject;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M03.02, M03.03 (batch 50, added by hand): the names behind the drop-downs
 * of Upazilas and Unions, read from the place tables and kept in the cache.
 *
 * One entry holds the upazilas and city corporations of all districts (about
 * 520 names), one more entry per upazila holds its unions and pourashavas.
 * A record elsewhere stores the district key and the Bangla name; so each
 * list also knows the former names of a place, and the names of merged and
 * retired places: one that went into another place of the list leads there
 * (FR-M03.09-02), any other is only shown. Neither can be picked any more.
 *
 * The app's cache is a database table, which would be a query on every page;
 * so the names are kept in a file on the server, unless the app uses another
 * store. changed() is called by the place models, the import and the merge
 * page. A second server sees a change after hisabdali.locations.cache_minutes.
 * A command (cron, db:seed, a queue worker) reads that file but writes none: it
 * often runs as another user, and the website could not remove its file again.
 */
final class PlaceNames
{
    private const KEY = 'places.upazilas.v1';

    /**
     * The upazilas (or city corporations) of one district.
     *
     * @return array{rows: list<array{0: string, 1: string}>, ids: list<?string>, also: array<string, int>, gone: array<string, string>}
     */
    public static function upazilas(?string $district): array
    {
        return self::tree()['districts'][(string) $district] ?? self::pack([], []);
    }

    /** District keys with their lists, in the order of the static list. */
    public static function districts(): array
    {
        return self::tree()['districts'];
    }

    /**
     * The unions and pourashavas of one upazila: unions first, then by English name.
     *
     * @return array{rows: list<array{0: string, 1: string}>, ids: list<?string>, also: array<string, int>, gone: array<string, string>}
     */
    public static function unions(?string $district, ?string $upazila): array
    {
        $list = self::upazilas($district);
        $i = self::position($list, $upazila);
        $id = $i === null ? null : $list['ids'][$i];

        if ($id === null) {
            return self::pack([], []);
        }

        return self::keep('places.unions.'.self::tree()['mark'].'.'.$id, function () use ($id) {
            $rows = Union::query()->toBase()
                ->where('upazila_id', $id)
                ->whereIn('type', ['union', 'pourashava'])
                ->orderByRaw("case type when 'union' then 0 else 1 end")
                ->orderByRaw('lower(coalesce(name_en, name_bn))')
                ->orderBy('name_bn')
                ->get(['id', 'name_bn', 'name_en', 'status', 'former_names', 'replaced_by_id']);

            return self::pack($rows->where('status', 'active')->all(), $rows->where('status', '!=', 'active')->all());
        }) ?? self::pack([], []);
    }

    /** Where a stored name stands in a list: its name of today, another spelling of it or a former name. */
    public static function position(array $list, ?string $name): ?int
    {
        if ($name === null || $name === '') {
            return null;
        }

        return $list['also'][$name] ?? $list['also'][Upazila::nameKey($name)] ?? null;
    }

    /**
     * Every way the place of a name is written in stored records, for a query: today's name, its former ones and the
     * one asked for. Records from before batch 50 keep "ড়", "ঢ়" and "য়" as one letter, the tables as two.
     *
     * @return list<string>
     */
    public static function spellings(array $list, string $name): array
    {
        $i = self::position($list, $name);
        $names = $i === null ? [$name] : [$list['rows'][$i][0], $name, ...array_map(strval(...), array_keys($list['also'], $i, true))];
        $old = array_map(fn (string $n) => strtr($n, ["\u{09A1}\u{09BC}" => "\u{09DC}", "\u{09A2}\u{09BC}" => "\u{09DD}", "\u{09AF}\u{09BC}" => "\u{09DF}"]), $names);

        return array_values(array_unique([...$names, ...$old]));
    }

    /** A place was added, renamed, moved, merged or retired. */
    public static function changed(): void
    {
        self::forget();
        // The shop keeps where each seller is under the names of today.
        ShopSellers::forget();

        // Once more when the change is really in the database: a page in between may have read the old rows.
        if (DB::transactionLevel() > 0) {
            DB::afterCommit(static fn () => self::forget());
        }
    }

    private static function forget(): void
    {
        self::inCommand()?->exchangeArray([]);

        try {
            self::store()->forget(self::KEY);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** @return array{mark: string, districts: array<string, array>} */
    private static function tree(): array
    {
        return self::keep(self::KEY, function () {
            $rows = Upazila::query()->toBase()
                ->join('districts', 'districts.id', '=', 'upazilas.district_id')
                ->whereNotNull('districts.key')
                ->where('upazilas.type', '<>', Upazila::THANA)
                ->orderByRaw("case upazilas.type when 'city_corporation' then 0 else 1 end")
                ->orderByRaw('lower(coalesce(upazilas.name_en, upazilas.name_bn))')
                ->orderBy('upazilas.name_bn')
                ->get(['upazilas.id', 'districts.key as district', 'upazilas.name_bn', 'upazilas.name_en', 'upazilas.status', 'upazilas.former_names', 'upazilas.replaced_by_id'])
                ->groupBy('district');

            $districts = [];

            foreach (Upazilas::SAMPLE as $key => $static) {
                $own = $rows->get($key);
                $districts[$key] = $own === null
                    ? self::packStatic($static)
                    : self::pack($own->where('status', 'active')->all(), $own->where('status', '!=', 'active')->all());
            }

            return ['mark' => bin2hex(random_bytes(6)), 'districts' => $districts];
        }) ?? ['mark' => 'none', 'districts' => array_map(self::packStatic(...), Upazilas::SAMPLE)];
    }

    /** Out of the cache, else built and kept; null when the database cannot be asked (install, a test without tables). */
    private static function keep(string $key, callable $build): ?array
    {
        try {
            $found = self::store()->get($key);
        } catch (Throwable) {
            $found = null;
        }

        $here = self::inCommand();
        $found ??= $here[$key] ?? null;

        if (is_array($found)) {
            return $found;
        }

        try {
            $made = $build();
        } catch (QueryException) {
            return null;
        }

        if ($here !== null) {
            return $here[$key] = $made;
        }

        try {
            self::store()->put($key, $made, now()->addMinutes((int) config('hisabdali.locations.cache_minutes', 60)));
        } catch (Throwable $e) {
            report($e);
        }

        return $made;
    }

    /** What a command keeps for itself, one job long; null on the website, in tests and for a store that is no file. */
    private static function inCommand(): ?ArrayObject
    {
        $app = app();

        if (! $app->runningInConsole() || $app->runningUnitTests() || self::name() !== 'file') {
            return null;
        }

        $app->scopedIf('places.in_command', fn () => new ArrayObject);

        return $app->make('places.in_command');
    }

    private static function name(): string
    {
        $name = config('hisabdali.locations.cache_store') ?: config('cache.default');

        return $name === 'database' ? 'file' : (string) $name;
    }

    private static function store(): Repository
    {
        return Cache::memo(self::name());
    }

    /** @param list<array{0: string, 1: string}> $rows */
    private static function packStatic(array $rows): array
    {
        return self::pack(array_map(fn ($r) => (object) ['id' => null, 'name_bn' => $r[0], 'name_en' => $r[1], 'former_names' => null], $rows), []);
    }

    /** One list as it is kept: the names to pick, and where each present, former or gone name leads. */
    private static function pack(array $active, array $gone): array
    {
        $list = ['rows' => [], 'ids' => [], 'also' => [], 'gone' => []];

        foreach (array_values($active) as $i => $row) {
            $list['rows'][] = [$row->name_bn, $row->name_en ?: $row->name_bn];
            $list['ids'][] = $row->id;
            $list['also'][$row->name_bn] ??= $i;
            $list['also'][Upazila::nameKey($row->name_bn)] ??= $i;
        }

        // A present name goes before a former name of another place.
        foreach (array_values($active) as $i => $row) {
            foreach ((array) json_decode((string) $row->former_names, true) as $name) {
                $list['also'][$name] ??= $i;
                $list['also'][Upazila::nameKey($name)] ??= $i;
            }
        }

        $at = array_flip(array_filter($list['ids']));
        $next = array_column($gone, 'replaced_by_id', 'id');

        foreach ($gone as $row) {
            // Merged, perhaps more than once: a record with this name is in the place it went into.
            for ($id = $row->id, $steps = 0; isset($next[$id]) && $steps < (int) config('hisabdali.locations.chain_max'); $steps++) {
                $id = $next[$id];
            }

            foreach (isset($at[$id]) ? [$row->name_bn, ...(array) json_decode((string) $row->former_names, true)] : [] as $name) {
                $list['also'][$name] ??= $at[$id];
                $list['also'][Upazila::nameKey($name)] ??= $at[$id];
            }

            $list['gone'][$row->name_bn] ??= $row->name_en ?: $row->name_bn;
        }

        return $list;
    }
}
