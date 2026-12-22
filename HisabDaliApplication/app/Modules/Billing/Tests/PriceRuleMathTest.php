<?php

namespace App\Modules\Billing\Tests;

use App\Modules\Billing\Support\PriceRuleMath as M;
use PHPUnit\Framework\TestCase;

/**
 * M32.11 to M32.13: which rule counts, what is a dearer price, discounts for
 * months and businesses, and the reminder step. Plain PHP, no database.
 */
class PriceRuleMathTest extends TestCase
{
    private function rule(array $changes = []): array
    {
        return $changes + ['kind' => 'fee', 'business_type' => null, 'plan_key' => null, 'module_key' => null, 'price_paisa' => 0, 'trial_days' => null, 'starts_on' => '2027-01-01', 'ends_on' => null];
    }

    public function test_type_and_plan_come_before_plan_before_type_before_the_general_price(): void
    {
        $rules = [
            $this->rule(['business_type' => 'farm', 'price_paisa' => 100]),
            $this->rule(['plan_key' => 'basic', 'price_paisa' => 200]),
            $this->rule(['business_type' => 'farm', 'plan_key' => 'basic', 'price_paisa' => 300]),
        ];
        $price = fn (string $type, string $plan) => M::price($rules, 'fee', $type, $plan, null, '2027-02-01', 999);

        $this->assertSame(300, $price('farm', 'basic'));
        $this->assertSame(200, $price('retail', 'basic'));
        $this->assertSame(100, $price('farm', 'pro'));
        $this->assertSame(999, $price('retail', 'pro'));
    }

    public function test_a_rule_counts_from_its_first_to_its_last_day(): void
    {
        $rules = [$this->rule(['plan_key' => 'basic', 'price_paisa' => 50, 'ends_on' => '2027-01-31'])];

        $this->assertSame(199, M::price($rules, 'fee', 'retail', 'basic', null, '2026-12-31', 199));
        $this->assertSame(50, M::price($rules, 'fee', 'retail', 'basic', null, '2027-01-01', 199));
        $this->assertSame(50, M::price($rules, 'fee', 'retail', 'basic', null, '2027-01-31', 199));
        $this->assertSame(199, M::price($rules, 'fee', 'retail', 'basic', null, '2027-02-01', 199));
    }

    public function test_kinds_and_modules_do_not_mix(): void
    {
        $rules = [$this->rule(['kind' => 'module', 'module_key' => 'commerce.pos', 'price_paisa' => 5000]), $this->rule(['kind' => 'trial', 'business_type' => 'farm', 'price_paisa' => null, 'trial_days' => 90])];

        $this->assertSame(5000, M::price($rules, 'module', 'retail', 'basic', 'commerce.pos', '2027-02-01', 0));
        $this->assertSame(0, M::price($rules, 'module', 'retail', 'basic', 'core.asset', '2027-02-01', 0));
        $this->assertSame(199, M::price($rules, 'fee', 'farm', 'basic', null, '2027-02-01', 199));
        $this->assertSame(90, M::pick($rules, 'trial', 'farm', 'basic', null, '2027-02-01')['trial_days']);
    }

    public function test_clash_needs_the_same_place_and_a_common_day(): void
    {
        $a = $this->rule(['plan_key' => 'basic', 'ends_on' => '2027-01-31']);

        $this->assertTrue(M::clash($a, $this->rule(['plan_key' => 'basic', 'starts_on' => '2027-01-31'])));
        $this->assertFalse(M::clash($a, $this->rule(['plan_key' => 'basic', 'starts_on' => '2027-02-01'])));
        $this->assertFalse(M::clash($a, $this->rule(['plan_key' => 'pro'])));
        $this->assertFalse(M::clash($a, $this->rule(['plan_key' => 'basic', 'business_type' => 'farm'])));
    }

    public function test_dearer_looks_at_every_type_and_plan_the_rule_reaches(): void
    {
        $plans = ['free' => 0, 'basic' => 19900];
        $dearer = fn (array $rule, array $before = []) => M::dearer($before, [...$before, $rule], $rule['kind'], ['farm', 'retail'], $plans, $rule['module_key'], '2027-01-01');

        $this->assertFalse($dearer($this->rule(['business_type' => 'farm', 'price_paisa' => 0])));
        $this->assertTrue($dearer($this->rule(['business_type' => 'farm', 'price_paisa' => 9900])));
        $this->assertTrue($dearer($this->rule(['kind' => 'module', 'module_key' => 'commerce.pos', 'price_paisa' => 100])));
        $this->assertFalse($dearer($this->rule(['kind' => 'module', 'module_key' => 'commerce.pos', 'business_type' => 'farm', 'price_paisa' => 100]),
            [$this->rule(['kind' => 'module', 'module_key' => 'commerce.pos', 'price_paisa' => 100])]));
    }

    public function test_months_at_once_first_then_the_business_discount(): void
    {
        // Twelve months of ৳199, two free, then 10% off the rest.
        $off = M::discounts(238800, 19900, ['months' => 12, 'percent' => 0.0, 'free_months' => 2], 10.0);
        $this->assertSame(39800 + 19900, $off['discount_paisa']);
        $this->assertSame(['term', 'business'], array_column($off['parts'], 'kind'));

        $this->assertSame(11940, M::discounts(119400, 19900, ['months' => 6, 'percent' => 10.0, 'free_months' => 0], 0.0)['discount_paisa']);
        $this->assertSame(['discount_paisa' => 0, 'parts' => []], M::discounts(19900, 19900, null, 0.0));
        // Never more than the price.
        $this->assertSame(1000, M::discounts(1000, 19900, ['months' => 12, 'percent' => 0.0, 'free_months' => 2], 10.0)['discount_paisa']);
    }

    public function test_the_highest_step_reached_counts(): void
    {
        $steps = [['from' => 3, 'percent' => 20], ['from' => 2, 'percent' => 10], ['from' => 10, 'percent' => 30]];

        $this->assertSame([0, 10, 20, 20, 30], array_map(fn (int $n) => M::stepPercent($steps, $n), [1, 2, 3, 9, 12]));
        $this->assertSame(0, M::stepPercent([], 5));
    }

    public function test_a_missed_day_is_made_up_with_the_step_due_now(): void
    {
        $this->assertNull(M::dueStep(8, [7, 3, 1]));
        $this->assertSame(7, M::dueStep(7, [7, 3, 1]));
        $this->assertSame(7, M::dueStep(4, [7, 3, 1]));
        $this->assertSame(3, M::dueStep(2, [7, 3, 1]));
        $this->assertSame(1, M::dueStep(0, [7, 3, 1]));
        $this->assertNull(M::dueStep(-1, [7, 3, 1]));
        $this->assertNull(M::dueStep(0, []));
    }
}
