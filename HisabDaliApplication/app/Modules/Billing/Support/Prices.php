<?php

namespace App\Modules\Billing\Support;

use App\Models\Business;
use App\Modules\Billing\Models\BillingPlan;
use App\Modules\Billing\Models\BillingPriceRule;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Access\Permissions;
use Carbon\CarbonInterface;
use Throwable;

/**
 * M32.11 What a business pays on a day: the monthly fee of a plan for its
 * type, the modules with a price of their own, and the trial days. The only
 * reader of billing_price_rules; the order of the rules is in PriceRuleMath.
 * Added by hand.
 *
 *  - fee():     the plan's own price, unless a rule says another;
 *  - modules(): every module with a price that is switched on for the
 *               business and open in the plan. Core modules and the admin's
 *               free list never cost anything (FeeSettings::isFree);
 *  - monthly(): both together; isFree() when that is nothing.
 *
 * The day is the first day of the period on the bill, so a running month
 * never changes its price and a longer period keeps the price it began with.
 */
final class Prices
{
    /** @var list<array<string, mixed>>|null */
    private static ?array $rules = null;

    /** @return list<array<string, mixed>> every rule not taken back */
    public static function rules(): array
    {
        if (self::$rules !== null) {
            return self::$rules;
        }

        try {
            return self::$rules = BillingPriceRule::query()->whereNull('cancelled_at')->get()->map->asRule()->values()->all();
        } catch (Throwable) {
            // Table not migrated yet: the plan prices alone.
            return [];
        }
    }

    public static function flush(): void
    {
        self::$rules = null;
    }

    public static function fee(BillingPlan $plan, ?string $businessType, CarbonInterface|string|null $day = null): int
    {
        return PriceRuleMath::price(self::rules(), BillingPriceRule::FEE, $businessType, $plan->key, null, self::day($day), (int) $plan->price_paisa);
    }

    /**
     * Modules this business pays for on this plan.
     *
     * @return list<array{key: string, name_bn: string, name_en: string, price_paisa: int}>
     */
    public static function modules(Business $business, BillingPlan $plan, CarbonInterface|string|null $day = null): array
    {
        $day = self::day($day);
        $keys = array_unique(array_filter(array_column(self::rules(), 'module_key')));
        $out = [];

        foreach ($keys as $key) {
            $price = ModuleSwitch::on($business, $key) ? self::module($business, $plan, $key, $day) : 0;

            if ($price > 0) {
                [$bn, $en] = self::moduleNames($key);
                $out[] = ['key' => $key, 'name_bn' => $bn, 'name_en' => $en, 'price_paisa' => $price];
            }
        }

        return $out;
    }

    /** What one module of the plan costs this business a month, whether it is on or not; 0 when it is free or not in the plan. */
    private static function module(Business $business, BillingPlan $plan, string $key, string $day): int
    {
        return FeeSettings::isFree($key) || ! Entitlements::opens($plan, $key) ? 0
            : PriceRuleMath::price(self::rules(), BillingPriceRule::MODULE, $business->type, $plan->key, $key, $day, 0);
    }

    /**
     * What these parts of the plan ("M33") would add to the bill of a month (batch 49: said on /panel/modules before the
     * switch). Nothing while the fee system is off.
     *
     * @param  list<string>  $codes
     */
    public static function ofCodes(Business $business, array $codes): int
    {
        if (! FeeSettings::enabled() || ($plan = Plans::billed($business, Subscriptions::for($business))) === null) {
            return 0;
        }

        $keys = array_filter(array_unique(array_filter(array_column(self::rules(), 'module_key'))), fn (string $key) => in_array(ModuleSwitch::code($key), $codes, true));

        return array_sum(array_map(fn (string $key) => self::module($business, $plan, $key, self::day(null)), $keys));
    }

    /** Fee and paid modules together, before any discount. */
    public static function monthly(Business $business, BillingPlan $plan, CarbonInterface|string|null $day = null): int
    {
        return self::fee($plan, $business->type, $day) + array_sum(array_column(self::modules($business, $plan, $day), 'price_paisa'));
    }

    /** Nothing to pay for this plan on that day. */
    public static function isFree(Business $business, BillingPlan $plan, CarbonInterface|string|null $day = null): bool
    {
        return self::monthly($business, $plan, $day) === 0;
    }

    /** Trial days of a new business: by its type and the plan it starts on, else the default (M32.09). */
    public static function trialDays(?string $businessType, CarbonInterface|string|null $day = null): int
    {
        $plan = Plans::defaultFor($businessType);
        $rule = PriceRuleMath::pick(self::rules(), BillingPriceRule::TRIAL, $businessType, $plan?->key, null, self::day($day));

        return (int) ($rule['trial_days'] ?? FeeSettings::trialDays());
    }

    /** @return array{0: string, 1: string} the module's name in Bangla and English, short enough for an invoice line */
    public static function moduleNames(string $key): array
    {
        $labels = [Permissions::catalogue('bn')[$key]['label'] ?? null, Permissions::catalogue('en')[$key]['label'] ?? null];

        if ($labels[0] === null) {
            $labels = ModuleCatalog::names()[(string) ModuleSwitch::code($key)] ?? [$key, $key];
        }

        return [mb_substr((string) $labels[0], 0, 60), mb_substr((string) $labels[1], 0, 60)];
    }

    private static function day(CarbonInterface|string|null $day): string
    {
        return is_string($day) ? $day : ($day ?? BillingSettings::today())->toDateString();
    }
}
