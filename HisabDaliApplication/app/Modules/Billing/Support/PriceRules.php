<?php

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Models\BillingPlan;
use App\Modules\Billing\Models\BillingPriceRule;
use App\Modules\BusinessTypes\Support\BusinessTypeCatalog;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M32.11 Making, changing and ending price rules: the only writer of
 * billing_price_rules, and the checks its form asks for. Added by hand.
 */
final class PriceRules
{
    /** @param  array<string, mixed>  $data  BillingPriceRuleRequest::ruleData() */
    public static function create(array $data, ?string $adminId): BillingPriceRule
    {
        return DB::transaction(function () use ($data, $adminId) {
            $rule = new BillingPriceRule($data);
            $rule->forceFill(['created_by' => $adminId])->save();
            Audit::record('platform.billing.price_rule.created', $rule,
                summary: __('billing_price_rules.audit.created', ['what' => self::summary($rule)]),
                meta: ['reason' => $rule->note], business: false);
            Prices::flush();

            return $rule;
        });
    }

    /** Everything may change while the rule has not begun. */
    public static function update(BillingPriceRule $rule, array $data): void
    {
        DB::transaction(function () use ($rule, $data) {
            $rule->update($data);
            $changes = Audit::diff($rule);

            if ($changes !== []) {
                Audit::record('platform.billing.price_rule.updated', $rule,
                    summary: __('billing_price_rules.audit.updated', ['what' => self::summary($rule)]), changes: $changes, business: false);
            }
        });
        Prices::flush();
    }

    /** Last day of a rule that has begun, or none any more. */
    public static function end(BillingPriceRule $rule, ?string $endsOn, string $reason): void
    {
        DB::transaction(function () use ($rule, $endsOn, $reason) {
            $old = $rule->ends_on?->toDateString();
            $rule->forceFill(['ends_on' => $endsOn])->save();
            Audit::record('platform.billing.price_rule.ended', $rule,
                summary: __('billing_price_rules.audit.ended', ['what' => self::summary($rule)]),
                changes: ['ends_on' => [$old, $endsOn]], meta: ['reason' => $reason], business: false);
        });
        Prices::flush();
    }

    /** Take back a rule that has not begun. */
    public static function cancel(BillingPriceRule $rule): bool
    {
        if ($rule->begun() || $rule->cancelled_at !== null) {
            return false;
        }

        $rule->forceFill(['cancelled_at' => now()])->save();
        Audit::record('platform.billing.price_rule.cancelled', $rule,
            summary: __('billing_price_rules.audit.cancelled', ['what' => self::summary($rule)]), business: false);
        Prices::flush();

        return true;
    }

    /** Another rule in the same place with days in common. */
    public static function clash(array $rule, ?string $exceptId = null): ?BillingPriceRule
    {
        foreach (self::others($exceptId) as $other) {
            if (PriceRuleMath::clash($rule, $other)) {
                return BillingPriceRule::query()->find($other['id']);
            }
        }

        return null;
    }

    /** Would anybody pay more from the first day of this rule? Trial rules never make a bill dearer. */
    public static function dearer(array $rule, ?string $exceptId = null): bool
    {
        if ($rule['kind'] === BillingPriceRule::TRIAL) {
            return false;
        }

        $others = self::others($exceptId);

        return self::compare($others, [...$others, $rule], $rule, $rule['starts_on']);
    }

    /** Would anybody pay more on the day after this rule ends? */
    public static function dearerAfter(BillingPriceRule $rule, string $endsOn): bool
    {
        if ($rule->kind === BillingPriceRule::TRIAL) {
            return false;
        }

        $before = Prices::rules();
        $after = array_map(fn (array $r) => $r['id'] === (string) $rule->getKey() ? ['ends_on' => $endsOn] + $r : $r, $before);

        return self::compare($before, $after, $rule->asRule(), CarbonImmutable::parse($endsOn, 'Asia/Dhaka')->addDay()->toDateString());
    }

    /** First day a dearer price may count: today while fees are off, else after the notice. */
    public static function earliest(): CarbonImmutable
    {
        return BillingSettings::today()->addDays(FeeSettings::enabled() ? (int) BillingSettings::get('price_notice_days') : 0);
    }

    /** "মাসিক ফি: খামার · বেসিক = ৳১৯৯.০০ / মাস" */
    public static function summary(BillingPriceRule $rule): string
    {
        return __('billing_price_rules.options.kind.'.$rule->kind).': '.trim($rule->moduleText().' '.$rule->scopeText()).' = '.$rule->valueText();
    }

    /** @return list<array<string, mixed>> */
    private static function others(?string $exceptId): array
    {
        return array_values(array_filter(Prices::rules(), fn (array $r) => $r['id'] !== $exceptId));
    }

    private static function compare(array $before, array $after, array $rule, string $day): bool
    {
        $types = $rule['business_type'] !== null ? [$rule['business_type']] : BusinessTypeCatalog::all()->keys()->all();
        $plans = Plans::active()->filter(fn (BillingPlan $p) => $rule['plan_key'] === null || $p->key === $rule['plan_key'])
            ->map(fn (BillingPlan $p) => (int) $p->price_paisa)->all();

        return PriceRuleMath::dearer($before, $after, $rule['kind'], $types, $plans, $rule['module_key'], $day);
    }
}
