<?php

namespace App\Modules\ModuleRegistry\Support;

use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Models\PlatformModule;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;

/**
 * M31.01 / M31.03 Read side of the module catalogue, for other code.
 *
 * - names(): code => [bn, en] for all 85 modules (falls back to the seeder's
 *   list when the table is empty, so nothing breaks before seeding).
 * - alwaysOn(): codes that are on for every business.
 * - reaches($code, $district): may a business in this district have the
 *   module on? Unknown codes and an empty table answer true, which keeps
 *   today's behaviour (BusinessSetup switches modules on with no rollout check).
 * - missingFor(): hard dependencies that would not reach the target rollout.
 * - blockingDependants(): modules that are on and need this one, when it
 *   is narrowed or switched off.
 *
 * Results are kept for the request; call flush() after a change.
 */
class ModuleCatalog
{
    /** @var Collection<string, PlatformModule>|null */
    private static ?Collection $rows = null;

    /** @return Collection<string, PlatformModule> keyed by code */
    public static function all(): Collection
    {
        if (self::$rows === null) {
            try {
                self::$rows = PlatformModule::query()->orderBy('sort')->get()->keyBy('key');
            } catch (QueryException) {
                // Table not migrated yet: behave as if every module is open.
                return collect();
            }
        }

        return self::$rows;
    }

    public static function flush(): void
    {
        self::$rows = null;
    }

    public static function find(string $code): ?PlatformModule
    {
        return self::all()->get($code);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function names(): array
    {
        $rows = self::all();

        if ($rows->isEmpty()) {
            return array_map(fn (array $m) => [$m[0], $m[1]], PlatformModuleSeeder::modules());
        }

        return $rows->map(fn (PlatformModule $m) => [$m->name_bn, $m->name_en])->all();
    }

    /** Name in the page language, "M05" for an unknown code. */
    public static function name(string $code): string
    {
        $name = self::names()[$code] ?? null;

        return $name ? (app()->getLocale() === 'en' ? $name[1] : $name[0]) : $code;
    }

    /** "M05 · জমি ও খামার" */
    public static function label(string $code): string
    {
        return $code.' · '.self::name($code);
    }

    /** @return list<string> */
    public static function alwaysOn(): array
    {
        $rows = self::all();

        if ($rows->isEmpty()) {
            return PlatformModuleSeeder::ALWAYS_ON;
        }

        return $rows->filter(fn (PlatformModule $m) => $m->always_on)->keys()->values()->all();
    }

    public static function rollout(string $code): ?string
    {
        return self::find($code)?->rollout;
    }

    public static function reaches(string $code, ?string $district): bool
    {
        $module = self::find($code);

        return $module === null || $module->reaches($district);
    }

    /**
     * Hard dependencies of $module that would not be on wherever $module
     * would be with this rollout. For "pilot" each chosen district is checked.
     *
     * @param  list<string>  $districts
     * @return list<string> codes
     */
    public static function missingFor(PlatformModule $module, string $rollout, array $districts): array
    {
        if ($rollout === PlatformModule::ROLLOUT_OFF) {
            return [];
        }

        $missing = [];

        foreach ((array) $module->depends_on as $code) {
            $dep = self::find($code);

            if ($dep === null || $dep->always_on || $dep->rollout === PlatformModule::ROLLOUT_ALL) {
                continue;
            }

            if ($rollout === PlatformModule::ROLLOUT_ALL || $dep->rollout === PlatformModule::ROLLOUT_OFF) {
                $missing[] = $code;

                continue;
            }

            if (array_diff($districts, (array) $dep->pilot_districts) !== []) {
                $missing[] = $code;
            }
        }

        return $missing;
    }

    /**
     * Modules that are on and need $module, and that it would no longer cover
     * after this change (M31.03: a module cannot be switched off while modules
     * that need it are on).
     *
     * @param  list<string>  $districts
     * @return list<string> codes
     */
    public static function blockingDependants(PlatformModule $module, string $rollout, array $districts): array
    {
        $blocking = [];

        foreach (self::dependants($module->key) as $dependant) {
            if ($dependant->rollout === PlatformModule::ROLLOUT_OFF && ! $dependant->always_on) {
                continue;
            }

            $covered = match (true) {
                $rollout === PlatformModule::ROLLOUT_ALL => true,
                $rollout === PlatformModule::ROLLOUT_OFF => false,
                $dependant->always_on || $dependant->rollout === PlatformModule::ROLLOUT_ALL => false,
                default => array_diff((array) $dependant->pilot_districts, $districts) === [],
            };

            if (! $covered) {
                $blocking[] = $dependant->key;
            }
        }

        return $blocking;
    }

    /** @return Collection<string, PlatformModule> modules whose hard dependencies include $code */
    public static function dependants(string $code): Collection
    {
        return self::all()->filter(fn (PlatformModule $m) => in_array($code, (array) $m->depends_on, true));
    }
}
