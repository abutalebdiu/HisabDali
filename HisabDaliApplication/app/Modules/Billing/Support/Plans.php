<?php

namespace App\Modules\Billing\Support;

use App\Models\Business;
use App\Modules\Billing\Models\BillingPlan;
use App\Modules\Billing\Models\BusinessSubscription;
use Illuminate\Support\Collection;
use Throwable;

/**
 * M32.01 The plans, read once per request: active ones for choosing, any one
 * by key, those a business type may take, and the plan a business is billed
 * on. Added by hand.
 *
 * Which plan is billed: the one the owner chose for next time
 * (business_subscriptions.next_plan), else the one already paid for from a
 * later day (paid_plan), else the one it has, else the default
 * of its type: the cheapest active plan its type may take. (Prices per
 * business type and module: Prices, M32.11.)
 */
final class Plans
{
    /** @var Collection<string, BillingPlan>|null keyed by plan key */
    private static ?Collection $all = null;

    /** @return Collection<string, BillingPlan> */
    public static function all(): Collection
    {
        if (self::$all !== null) {
            return self::$all;
        }

        try {
            return self::$all = BillingPlan::query()->orderBy('sort')->orderBy('price_paisa')->get()->keyBy('key');
        } catch (Throwable) {
            // Table not migrated yet.
            return new Collection;
        }
    }

    public static function flush(): void
    {
        self::$all = null;
    }

    /** @return Collection<string, BillingPlan> */
    public static function active(): Collection
    {
        return self::all()->filter(fn (BillingPlan $p) => $p->isActive());
    }

    public static function find(?string $key): ?BillingPlan
    {
        return $key === null || $key === '' ? null : self::all()->get($key);
    }

    /** Active plans a business of this type may take. @return Collection<string, BillingPlan> */
    public static function forType(?string $businessType): Collection
    {
        return self::active()->filter(fn (BillingPlan $p) => $p->allowsType($businessType));
    }

    public static function defaultFor(?string $businessType): ?BillingPlan
    {
        // Batch 11 (M32.11): cheapest by what this type pays today, not by the plan's own price.
        return self::forType($businessType)->sortBy(fn (BillingPlan $p) => Prices::fee($p, $businessType))->first();
    }

    /** The plan the next invoice of this business is for. */
    public static function billed(Business $business, ?BusinessSubscription $row): ?BillingPlan
    {
        foreach ([$row?->next_plan, $row?->paid_plan, $row?->plan] as $key) {
            $plan = self::find($key);

            // An archived plan stays for those who have it; a chosen one must still be active.
            if ($plan && ($plan->isActive() || in_array($key, [$row?->plan, $row?->paid_plan], true))) {
                return $plan;
            }
        }

        return self::defaultFor($business->type);
    }
}
