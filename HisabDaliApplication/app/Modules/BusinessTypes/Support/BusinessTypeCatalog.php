<?php

namespace App\Modules\BusinessTypes\Support;

use App\Modules\BusinessTypes\Models\BusinessType;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Support\Site\BusinessGuide;
use App\Support\Site\SiteContent;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;

/**
 * M31.02 Read side of the business types table, for other code.
 *
 * Every method answers from the business_types table when it has rows and
 * falls back to the code data (App\Support\Site\BusinessGuide) when the
 * table is empty or not migrated, so switching callers over is safe:
 *
 * - moduleCodes($key): same shape as BusinessGuide::moduleCodes() —
 *   ['own' => [...], 'signup' => [...], 'optional' => [...]] or null.
 *   BusinessSetup::create() can call this in place of BusinessGuide.
 * - menus($key): list of ['bn' => ..., 'en' => ...] in menu order.
 * - isOpen($key): may a new business of this type be made (MSG-M31.02-03)?
 * - openKeys(): keys a sign-up page may offer.
 * - typesUsingModule($code): types whose preset lists the module.
 * - guide($key): the whole page of a type, BusinessGuide::find() laid under
 *   the admin's row (batch 49). The words of a type for the panel, the site
 *   and the admin pages come from here; a type an admin made has one too.
 * - guides(): those a visitor may see (open and coming), for the site.
 * - panelMenus($key): the menus of a business that has the type.
 *
 * Results are kept for the request; call flush() after a change.
 */
class BusinessTypeCatalog
{
    /** @var Collection<string, BusinessType>|null */
    private static ?Collection $rows = null;

    /** @return Collection<string, BusinessType> keyed by key, in sort order */
    public static function all(): Collection
    {
        if (self::$rows === null) {
            try {
                self::$rows = BusinessType::query()->orderBy('sort')->orderBy('name_bn')->get()->keyBy('key');
            } catch (QueryException) {
                return collect();
            }
        }

        return self::$rows;
    }

    public static function flush(): void
    {
        self::$rows = null;
    }

    public static function find(string $key): ?BusinessType
    {
        return self::all()->get($key);
    }

    /** @return array{own: list<string>, signup: list<string>, optional: list<string>}|null */
    public static function moduleCodes(string $key): ?array
    {
        if (self::all()->isEmpty()) {
            return BusinessGuide::moduleCodes($key);
        }

        // A type of the code whose row is not there yet (before the seeder ran) goes by the code.
        return self::find($key)?->moduleCodes() ?? BusinessGuide::moduleCodes($key);
    }

    /**
     * Everything about one type for a page: BusinessGuide::find() with the
     * admin's name, icon, group, menus and module lists over it (batch 49).
     * A type an admin made has the same shape with plain words for the parts
     * only the code knows. Null for a key nobody knows.
     *
     * Extra keys: status (open, coming, closed), made (true: made by an
     * admin, the code does not know it). Each menu may carry 'key', the
     * English label the code knows the page by, when the admin changed it.
     */
    public static function guide(?string $key): ?array
    {
        $code = BusinessGuide::find((string) $key);
        $row = self::find((string) $key);

        if ($row === null) {
            return $code === null ? null : $code + ['status' => BusinessType::OPEN, 'made' => false];
        }

        $codes = $row->moduleCodes();
        $own = $code !== null && $codes['own'] === (BusinessGuide::moduleCodes($row->key)['own'] ?? []) ? $code['own'] : (implode(', ', $codes['own']) ?: null);
        $words = fn (string $part) => ['bn' => __('business_types.made.'.$part, [], 'bn'), 'en' => __('business_types.made.'.$part, [], 'en')];

        return [
            'code' => $row->key,
            'icon' => (string) ($row->icon ?: '🏷️'),
            'bn' => $row->name_bn,
            'en' => $row->name_en,
            'group' => $row->group,
            'own' => $own,
            'intro' => $code['intro'] ?? $words('intro'),
            'menus' => array_values((array) $row->menus),
            'steps' => $code['steps'] ?? array_map($words, ['step_1', 'step_2', 'step_3', 'step_4']),
            'signup' => self::moduleWords($codes['signup']),
            'optional' => self::moduleWords($codes['optional']),
            'status' => $row->status,
            'made' => $code === null,
        ];
    }

    /**
     * The types a visitor may see, in the admin's order, by group and search
     * words: open ones and those that come soon; a closed one is not shown.
     *
     * @return list<array<string, mixed>>
     */
    public static function guides(?string $group = null, string $query = ''): array
    {
        $query = mb_strtolower(trim($query));
        $out = [];

        foreach (self::keys() as $key) {
            $guide = self::guide($key);

            if ($guide === null || $guide['status'] === BusinessType::CLOSED || ($group !== null && $guide['group'] !== $group)) {
                continue;
            }

            if ($query === '' || str_contains(mb_strtolower($guide['bn'].' '.$guide['en']), $query)) {
                $out[] = $guide;
            }
        }

        return $out;
    }

    /** Every key, closed ones too, in order. @return list<string> */
    public static function keys(): array
    {
        return self::all()->isEmpty() ? array_column(SiteContent::businessTypes(), 'code') : self::all()->keys()->values()->all();
    }

    /**
     * The menus in the panel of a business that has the type: the admin's
     * words and order. A line the admin took off the list stays in the panel
     * (nobody loses the way to a page), and 'added' marks one that the code
     * has no page for, so the panel does not promise one.
     *
     * @return list<array{bn: string, en: string, key?: string, added?: bool}>
     */
    public static function panelMenus(string $key): array
    {
        $menus = self::menus($key);
        $code = BusinessGuide::find($key)['menus'] ?? [];
        $known = array_column($code, 'en');
        $menus = array_map(fn (array $m) => in_array($m['key'] ?? $m['en'], $known, true) ? $m : $m + ['added' => true], $menus);
        $there = array_map(fn (array $m) => $m['key'] ?? $m['en'], $menus);

        return [...$menus, ...array_values(array_filter($code, fn (array $m) => ! in_array($m['en'], $there, true)))];
    }

    /** Names of modules for a page; one that cannot be had anywhere now is left out. @param list<string> $codes @return list<array{bn: string, en: string}> */
    private static function moduleWords(array $codes): array
    {
        $site = BusinessGuide::modules();
        $names = ModuleCatalog::names();

        return array_values(array_map(
            fn (string $c) => ['bn' => $site[$c][0] ?? $names[$c][0] ?? $c, 'en' => $site[$c][1] ?? $names[$c][1] ?? $c],
            array_filter($codes, fn (string $c) => ModuleCatalog::isOffered($c)),
        ));
    }

    /** @return list<array{bn: string, en: string}> */
    public static function menus(string $key): array
    {
        if (self::all()->isEmpty()) {
            return BusinessGuide::find($key)['menus'] ?? [];
        }

        return array_values((array) (self::find($key)?->menus ?? []));
    }

    public static function isOpen(string $key): bool
    {
        if (self::all()->isEmpty()) {
            return BusinessGuide::find($key) !== null;
        }

        return (bool) self::find($key)?->isOpen();
    }

    /** @return list<string> */
    public static function openKeys(): array
    {
        if (self::all()->isEmpty()) {
            return array_column(BusinessGuide::all(), 'code');
        }

        return self::all()->filter(fn (BusinessType $t) => $t->isOpen())->keys()->values()->all();
    }

    /**
     * Types whose preset lists the module, with how it is listed.
     *
     * @return list<array{key: string, icon: string, bn: string, en: string, status: string, mode: string}>
     */
    public static function typesUsingModule(string $code): array
    {
        $types = [];

        if (self::all()->isEmpty()) {
            foreach (BusinessGuide::all() as $t) {
                $mode = self::modeIn(BusinessGuide::moduleCodes($t['code']) ?? [], $code);

                if ($mode !== null) {
                    $types[] = ['key' => $t['code'], 'icon' => (string) $t['icon'], 'bn' => $t['bn'], 'en' => $t['en'], 'status' => BusinessType::OPEN, 'mode' => $mode];
                }
            }

            return $types;
        }

        foreach (self::all() as $type) {
            $mode = $type->modeOf($code);

            if ($mode !== null) {
                $types[] = ['key' => $type->key, 'icon' => (string) $type->icon, 'bn' => $type->name_bn, 'en' => $type->name_en, 'status' => $type->status, 'mode' => $mode];
            }
        }

        return $types;
    }

    /** @param array<string, list<string>> $codes */
    private static function modeIn(array $codes, string $code): ?string
    {
        foreach ($codes as $mode => $list) {
            if (in_array($code, $list, true)) {
                return $mode;
            }
        }

        return null;
    }
}
