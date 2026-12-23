<?php

namespace App\Modules\ModuleRegistry\Support;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Audit\Audit;
use App\Support\Fields\CustomFields;
use Illuminate\Support\Facades\DB;

/**
 * The owner switches an extra part of the software on or off for one business
 * (/panel/modules). Only the parts named in config hisabdali.business.owner_modules
 * (and owner_modules_by_type for a type that starts without them),
 * and only while they are built and reach the business's district; the full
 * page for every module with its settings is M31.03 and is still to come.
 *
 *  - On: what the part needs is switched on with it (FR-M31.03-R01); the page
 *    shows that list before the button. When one of those cannot be on here,
 *    the part cannot either.
 *  - Off: refused while another part that is on needs it (FR-M31.03-R02). The
 *    pages go away, everything written stays where it is.
 *
 * Added by hand (batch 18).
 */
final class BusinessModules
{
    /** @return array<string, array{code: string, on: bool, needs: list<string>, blocked: list<string>, needed_by: list<string>}> */
    public static function offered(Business $business): array
    {
        $out = [];

        $codes = [...(array) config('hisabdali.business.owner_modules', ['M35', 'M79']), ...(array) config('hisabdali.business.owner_modules_by_type.'.$business->type, [])];

        foreach ($codes as $code) {
            $module = ModuleCatalog::find((string) $code);

            if ($module !== null && $module->isBuilt() && ! $module->always_on && $module->reaches($business->district)) {
                $out[$module->key] = self::state($business, $module->key);
            }
        }

        return $out;
    }

    /** @return array{done: bool, codes: list<string>} done false: codes are the parts in the way */
    public static function switch(Business $business, string $code, bool $on): array
    {
        return DB::transaction(function () use ($business, $code, $on) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $state = self::state($business, $code);
            $inTheWay = $on ? $state['blocked'] : $state['needed_by'];

            if ($inTheWay !== []) {
                return ['done' => false, 'codes' => $inTheWay];
            }

            $codes = $on ? [...$state['needs'], ...($state['on'] ? [] : [$code])] : ($state['on'] ? [$code] : []);

            foreach ($codes as $one) {
                BusinessModule::query()->updateOrCreate(['business_id' => $business->getKey(), 'module' => $one], ['enabled' => $on]);
            }

            if ($codes !== []) {
                Audit::record('core.registry.module.'.($on ? 'enabled' : 'disabled'), $business,
                    summary: __('business_modules.audit.'.($on ? 'on' : 'off'), ['modules' => implode(', ', array_map(fn ($c) => ModuleCatalog::names()[$c][0] ?? $c, $codes))], 'bn'),
                    changes: array_fill_keys($codes, [! $on, $on]), business: $business);
            }

            ModuleSwitch::flush();

            return ['done' => true, 'codes' => $codes];
        });
    }

    /** @return array{code: string, on: bool, needs: list<string>, blocked: list<string>, needed_by: list<string>} */
    private static function state(Business $business, string $code): array
    {
        $on = CustomFields::modulesOn($business);
        $needs = [];
        $queue = [$code];

        // Everything it stands on that is off now, and what those stand on.
        while ($queue !== []) {
            foreach ((array) ModuleCatalog::find(array_shift($queue))?->depends_on as $dep) {
                if (! in_array($dep, $on, true) && ! in_array($dep, $needs, true)) {
                    $needs[] = $dep;
                    $queue[] = $dep;
                }
            }
        }

        return [
            'code' => $code, 'on' => in_array($code, $on, true), 'needs' => $needs,
            'blocked' => array_values(array_filter($needs, fn ($dep) => ! ModuleCatalog::find($dep)?->isBuilt() || ! ModuleCatalog::reaches($dep, $business->district))),
            'needed_by' => array_values(array_intersect(ModuleCatalog::dependants($code)->keys()->all(), $on)),
        ];
    }
}
