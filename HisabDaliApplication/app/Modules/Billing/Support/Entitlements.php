<?php

namespace App\Modules\Billing\Support;

use App\Models\Business;
use App\Modules\Billing\Models\BillingPlan;
use App\Support\Access\Permissions;

/**
 * M32.01 What a plan opens (entitlement). Added by hand; asked by
 * App\Support\Access\Access for every permission key, after the person's
 * own role has been checked.
 *
 * A plan opens every module, or only the ones on its list; it can also
 * leave out single parts of an open module ("core.ledger.cheque"). What is
 * never blocked, whatever the plan says:
 *  - anything while the fee system is off, during the trial
 *    (billing.trial_all_modules) or before a business has a plan;
 *  - the core modules and the admin's free list (FeeSettings::isFree);
 *  - looking at, printing and exporting data already written
 *    (billing.always_allowed_actions; Plan/01 M32: data is never held back).
 * So a business that moves to a smaller plan keeps reading everything and
 * only stops adding to the modules it no longer pays for.
 */
final class Entitlements
{
    /** @var array<string, true>|null modules a plan can open or not, kept because permits() runs for every button on a page */
    private static ?array $known = null;

    public static function permits(?Business $business, string $key): bool
    {
        if ($business === null || ! FeeSettings::enabled()) {
            return true;
        }

        $parts = explode('.', $key);

        // Batch 18: hr.employee.manage has three words (module hr, part hr.employee).
        if (count($parts) === 3 && $parts[0] === 'hr') {
            return in_array($parts[2], (array) BillingSettings::get('always_allowed_actions'), true)
                || ($plan = self::planOf($business)) === null || self::opens($plan, 'hr', 'hr.'.$parts[1]);
        }

        if (count($parts) < 4 || in_array(end($parts), (array) BillingSettings::get('always_allowed_actions'), true)) {
            return true;
        }

        $plan = self::planOf($business);

        return $plan === null || self::opens($plan, $parts[0].'.'.$parts[1], implode('.', array_slice($parts, 0, 3)));
    }

    /** Is this module ("commerce.pos"), and this part of it ("commerce.pos.outlet"), in the plan? */
    public static function opens(BillingPlan $plan, string $module, ?string $part = null): bool
    {
        self::$known ??= array_fill_keys(array_keys(self::moduleOptions()), true);

        if (FeeSettings::isFree($module) || ! isset(self::$known[$module])) {
            return true;
        }

        if ($plan->module_mode === BillingPlan::LISTED_MODULES && ! in_array($module, (array) $plan->module_keys, true)) {
            return false;
        }

        return $part === null || ! in_array($part, (array) $plan->blocked_parts, true);
    }

    /** The plan that limits this business now, or null when nothing is limited. */
    private static function planOf(Business $business): ?BillingPlan
    {
        $row = Subscriptions::for($business);

        if ($row === null || $row->plan === null
            // The trial runs to its last day, also when the first month was paid early.
            || (BillingSettings::get('trial_all_modules') && $row->trial_ends_on !== null
                && $row->trial_ends_on->toDateString() >= BillingSettings::today()->toDateString())) {
            return null;
        }

        return Plans::find($row->plan);
    }

    /**
     * Modules a plan can open or not: every group of the permission
     * catalogue except those that are always free.
     *
     * @return array<string, string> "commerce.pos" => label in the page language
     */
    public static function moduleOptions(): array
    {
        return FeeSettings::freeModuleOptions();
    }

    /**
     * Parts of those modules a plan can leave out, by module: the third word
     * of the permission keys, with the label of its first key.
     *
     * @return array<string, array<string, string>> module => ["commerce.pos.outlet" => label]
     */
    public static function partOptions(): array
    {
        $out = [];
        $always = (array) BillingSettings::get('always_allowed_actions');

        foreach (Permissions::catalogue() as $module => $group) {
            if (! array_key_exists($module, self::moduleOptions())) {
                continue;
            }

            foreach ($group['permissions'] as $key => $row) {
                $parts = explode('.', $key);

                if ($module === 'hr' && ! in_array(end($parts), $always, true)) {
                    $out['hr']['hr.'.$parts[1]] ??= (string) $row['label'];

                    continue;
                }

                // Only parts with something to block, inside their own module.
                if (count($parts) < 4 || in_array(end($parts), $always, true) || $parts[0].'.'.$parts[1] !== $module) {
                    continue;
                }

                $out[$module][implode('.', array_slice($parts, 0, 3))] ??= (string) $row['label'];
            }
        }

        return $out;
    }
}
