<?php

namespace App\Modules\BusinessTypes\Support;

use App\Modules\BusinessTypes\Models\BusinessType;
use App\Support\Site\BusinessGuide;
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

        return self::find($key)?->moduleCodes();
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
