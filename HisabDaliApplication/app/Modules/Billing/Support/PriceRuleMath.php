<?php

namespace App\Modules\Billing\Support;

/**
 * M32.11 Which price rule counts. Added by hand. Plain PHP: rules are arrays,
 * dates "Y-m-d" text, no database and no Laravel, so the order can be tested
 * on its own.
 *
 * Order (Plan/01 M32): a rule for this business type AND this plan, then one
 * for the plan, then one for the type, then the general value (the plan's own
 * price, no price for a module, the default trial days). A module price may
 * also have a rule for everybody, which comes last. Of two rules in the same
 * place the one that begins later counts; the form does not let them overlap.
 *
 * A rule: ['kind', 'business_type', 'plan_key', 'module_key', 'price_paisa',
 * 'trial_days', 'starts_on', 'ends_on'].
 */
final class PriceRuleMath
{
    /** @param  list<array<string, mixed>>  $rules */
    public static function pick(array $rules, string $kind, ?string $type, ?string $plan, ?string $module, string $day): ?array
    {
        $best = null;
        $bestRank = null;

        foreach ($rules as $rule) {
            if ($rule['kind'] !== $kind || ($rule['module_key'] ?? null) !== $module || ! self::running($rule, $day)) {
                continue;
            }

            if (($rule['business_type'] !== null && $rule['business_type'] !== $type) || ($rule['plan_key'] !== null && $rule['plan_key'] !== $plan)) {
                continue;
            }

            $rank = [self::weight($rule), $rule['starts_on']];

            if ($bestRank === null || $rank > $bestRank) {
                [$best, $bestRank] = [$rule, $rank];
            }
        }

        return $best;
    }

    /** Type and plan 3, plan 2, type 1, everybody 0. */
    public static function weight(array $rule): int
    {
        return ($rule['plan_key'] !== null ? 2 : 0) + ($rule['business_type'] !== null ? 1 : 0);
    }

    public static function running(array $rule, string $day): bool
    {
        return $rule['starts_on'] <= $day && ($rule['ends_on'] === null || $rule['ends_on'] >= $day);
    }

    /** Same place, and days in common. */
    public static function clash(array $a, array $b): bool
    {
        foreach (['kind', 'business_type', 'plan_key', 'module_key'] as $key) {
            if (($a[$key] ?? null) !== ($b[$key] ?? null)) {
                return false;
            }
        }

        return ($a['ends_on'] === null || $a['ends_on'] >= $b['starts_on']) && ($b['ends_on'] === null || $b['ends_on'] >= $a['starts_on']);
    }

    /** @param  list<array<string, mixed>>  $rules */
    public static function price(array $rules, string $kind, ?string $type, ?string $plan, ?string $module, string $day, int $general): int
    {
        return (int) (self::pick($rules, $kind, $type, $plan, $module, $day)['price_paisa'] ?? $general);
    }

    /**
     * Would anybody pay more on $day with $after than with $before?
     *
     * @param  list<array<string, mixed>>  $before
     * @param  list<array<string, mixed>>  $after
     * @param  list<string|null>  $types
     * @param  array<string, int>  $plans  plan key => its own price in paisa
     */
    public static function dearer(array $before, array $after, string $kind, array $types, array $plans, ?string $module, string $day): bool
    {
        foreach ($types as $type) {
            foreach ($plans as $plan => $own) {
                $general = $kind === 'fee' ? $own : 0;

                if (self::price($after, $kind, $type, (string) $plan, $module, $day, $general) > self::price($before, $kind, $type, (string) $plan, $module, $day, $general)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * What one line comes to (M32.11 months at once, M32.13 more than one
     * business). The discount for months comes first, the one for the
     * business on what is left.
     *
     * @param  array{months: int, percent: float, free_months: int}|null  $term
     * @return array{discount_paisa: int, parts: list<array{kind: string, percent: float, paisa: int, months?: int}>}
     */
    public static function discounts(int $gross, int $monthly, ?array $term, float $businessPercent): array
    {
        $parts = [];
        $left = $gross;

        if ($term !== null && $term['months'] > 1) {
            $off = $term['free_months'] > 0 ? $monthly * $term['free_months'] : InvoiceMath::discount($gross, (float) $term['percent']);
            $off = max(0, min($left, $off));

            if ($off > 0) {
                $parts[] = ['kind' => 'term', 'months' => (int) $term['months'], 'percent' => (float) $term['percent'], 'paisa' => $off];
                $left -= $off;
            }
        }

        $off = InvoiceMath::discount($left, $businessPercent);

        if ($off > 0) {
            $parts[] = ['kind' => 'business', 'percent' => $businessPercent, 'paisa' => $off];
        }

        return ['discount_paisa' => array_sum(array_column($parts, 'paisa')), 'parts' => $parts];
    }

    /** Percent off for the owner's n-th paying business: the highest step reached. @param  list<array{from: int, percent: int}>  $steps */
    public static function stepPercent(array $steps, int $position): int
    {
        $percent = 0;
        $reached = 0;

        foreach ($steps as $step) {
            if ((int) $step['from'] <= $position && (int) $step['from'] >= $reached) {
                [$reached, $percent] = [(int) $step['from'], (int) $step['percent']];
            }
        }

        return $percent;
    }

    /** The reminder step due with this many days left: the smallest one not passed yet, or null. @param  list<int>  $steps */
    public static function dueStep(int $daysLeft, array $steps): ?int
    {
        $due = array_filter(array_map('intval', $steps), fn (int $s) => $s >= $daysLeft);

        return $daysLeft < 0 || $due === [] ? null : min($due);
    }
}
