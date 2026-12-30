<?php

namespace App\Modules\Reports\Support;

use App\Models\Business;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\ModuleRegistry\Support\OldPapers;
use App\Support\Access\Permissions;
use App\Support\Business\BusinessSetup;
use ReflectionMethod;
use Throwable;

/**
 * M31.03 "Is module X on for this business?" for the report registry
 * (FR-M23.06-03 a) and anyone else who needs it. Added by hand.
 *
 *  - Takes a module key (core.sales, agri.harvest) or a plan code (M12).
 *  - A code that is always on (ModuleCatalog::alwaysOn, BusinessSetup::CORE_MODULES)
 *    is on for every business.
 *  - Otherwise the business_modules row decides (enabled = true).
 *  - A core.* key whose code is unknown cannot be switched off, so it is on;
 *    any other unknown key is off.
 *
 * The codes switched on are read once per business per request (kept on the
 * request, so the next request reads them again).
 */
final class ModuleSwitch
{
    /** Parts used by more than one module (batch 35): the records of animals (M30) carry a poultry farm (M57), a dairy farm (M58) and cattle fattening (M59, batch 36) and a fish farm (M85, batch 47) too. Goods, expiry and licences of a feed shop (M60) serve a vet clinic (M78, batch 45) and a pharmacy (M83, batch 46); what is only a shop's asks for 'M60'. */
    private const ALSO = ['agri.livestock' => ['M57', 'M58', 'M59', 'M85'], 'commerce.feed_shop' => ['M78', 'M83']];

    public static function on(Business $b, string $moduleKey): bool
    {
        $code = self::code($moduleKey);

        if ($code === null) {
            return str_starts_with($moduleKey, 'core.');
        }

        if (in_array($code, self::alwaysOn(), true)) {
            return true;
        }

        return array_intersect([$code, ...(self::ALSO[$moduleKey] ?? [])], self::enabled($b)) !== [];
    }

    /** All of the keys are on. */
    public static function allOn(Business $b, array $moduleKeys): bool
    {
        foreach ($moduleKeys as $key) {
            if (! self::on($b, (string) $key)) {
                return false;
            }
        }

        return true;
    }

    /** Plan code of a module key ("core.sales" → "M12"), the code itself for "M12", null when unknown. */
    public static function code(string $keyOrCode): ?string
    {
        if (preg_match('/^M\d{2}$/', $keyOrCode)) {
            return $keyOrCode;
        }

        $codes = (array) ReportSettings::get('report.module_codes');

        return $codes[$keyOrCode] ?? self::permissionCodes()[$keyOrCode] ?? null;
    }

    /** Known module keys: from the settings map and the permission catalogue. @return list<string> */
    public static function keys(): array
    {
        return array_values(array_unique([...array_keys((array) ReportSettings::get('report.module_codes')), ...array_keys(self::permissionCodes())]));
    }

    public static function flush(): void
    {
        request()->attributes->remove('reports.module_switch');
        OldPapers::flush();
    }

    /** @return list<string> */
    private static function alwaysOn(): array
    {
        try {
            $always = ModuleCatalog::alwaysOn();
        } catch (Throwable) {
            $always = [];
        }

        return array_values(array_unique([...$always, ...BusinessSetup::CORE_MODULES]));
    }

    /** Every switch the business has, on or off (batch 49; a code without a row was never in the list of its type). @return array<string, bool> */
    public static function rows(Business $b): array
    {
        return array_map(fn (array $row) => $row['on'], self::all($b));
    }

    /** What the owner chose for the modules (M31.03, ModuleSettings). @return array<string, array<string, mixed>> */
    public static function settings(Business $b): array
    {
        return array_map(fn (array $row) => $row['settings'], self::all($b));
    }

    /** Why a module is off when it was not the owner ('rollout_removed'), else null. */
    public static function offReason(Business $b, string $code): ?string
    {
        return self::all($b)[$code]['reason'] ?? null;
    }

    /** @return list<string> codes switched on for the business */
    private static function enabled(Business $b): array
    {
        return array_keys(array_filter(self::rows($b)));
    }

    /** @return array<string, array{on: bool, settings: array<string, mixed>, reason: ?string}> */
    private static function all(Business $b): array
    {
        $attributes = request()->attributes;
        $cache = (array) $attributes->get('reports.module_switch', []);
        $id = (string) $b->getKey();

        if (! array_key_exists($id, $cache)) {
            $cache[$id] = $b->exists ? $b->modules()->get(['module', 'enabled', 'settings', 'off_reason'])
                ->mapWithKeys(fn ($m) => [$m->module => ['on' => (bool) $m->enabled, 'settings' => (array) $m->settings, 'reason' => $m->off_reason]])->all() : [];
            $attributes->set('reports.module_switch', $cache);
        }

        return $cache[$id];
    }

    /**
     * module key => code from the permission catalogue (Permissions::rows() is
     * private; it is the one place that already maps keys to codes).
     *
     * @return array<string, string>
     */
    private static function permissionCodes(): array
    {
        static $codes = null;

        if ($codes === null) {
            $codes = [];

            try {
                $rows = (new ReflectionMethod(Permissions::class, 'rows'))->invoke(null);

                foreach ((array) $rows as $module => $row) {
                    if (is_string($row[1] ?? null)) {
                        $codes[$module] = $row[1];
                    }
                }
            } catch (Throwable) {
                // The catalogue changed shape: rely on the settings map alone.
            }
        }

        return $codes;
    }
}
