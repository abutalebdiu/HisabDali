<?php

namespace App\Modules\Depreciation\Tests;

use App\Models\Business;
use App\Modules\Depreciation\Models\DepreciationTerm;
use App\Modules\Depreciation\Support\Wear;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/** M33.05 The sums of depreciation to the paisa. Added by hand (batch 25). */
class WearTest extends TestCase
{
    /** @param array<string, mixed> $data */
    private function rule(array $data): DepreciationTerm
    {
        return (new DepreciationTerm)->forceFill($data + ['method' => 'straight', 'rate_bp' => null, 'life_months' => null, 'residual_paisa' => 0, 'cost_paisa' => 10000000, 'opening_paisa' => 0, 'used_from' => $data['effective_on'], 'effective_on' => '2026-07-01']);
    }

    private function lost(DepreciationTerm $term, string $day, int $month = 7): int
    {
        return Wear::upTo($term, $day, (new Business)->forceFill(['fiscal_start_month' => $month]));
    }

    public function test_days_with_months_of_thirty(): void
    {
        $this->assertSame([360, 30, 30, 30, 1, 15, 1, 0, 45], [Wear::days('2026-07-01', '2027-06-30'), Wear::days('2027-02-01', '2027-02-28'), Wear::days('2026-07-01', '2026-07-31'), Wear::days('2026-07-01', '2026-07-30'),
            Wear::days('2026-07-31', '2026-07-31'), Wear::days('2026-07-16', '2026-07-31'), Wear::days('2026-07-01', '2026-07-01'), Wear::days('2026-07-02', '2026-07-01'), Wear::days('2028-01-16', '2028-02-29')]);
    }

    public function test_a_rate_in_equal_parts(): void
    {
        $term = $this->rule(['rate_bp' => 1000, 'effective_on' => '2026-07-01']);
        $this->assertSame([0, 1000000, 83333, 166667, 250000, 10000000, 10000000], [$this->lost($term, '2026-06-30'), $this->lost($term, '2027-06-30'), $this->lost($term, '2026-07-31'), $this->lost($term, '2026-08-31'),
            $this->lost($term, '2026-09-30'), $this->lost($term, '2036-06-30'), $this->lost($term, '2090-06-30')]);
        // From the 16th: half a month.
        $this->assertSame(41667, $this->lost($this->rule(['rate_bp' => 1000, 'effective_on' => '2026-07-16']), '2026-07-31'));
    }

    public function test_years_with_a_value_left_and_the_last_part_takes_the_rest(): void
    {
        $term = $this->rule(['life_months' => 36, 'residual_paisa' => 1000001, 'effective_on' => '2026-07-01']);
        $parts = [];

        for ($at = CarbonImmutable::parse('2026-07-01'), $before = 0, $i = 0; $i < 36; $i++, $at = $at->addMonth()) {
            $now = $this->lost($term, $at->endOfMonth()->toDateString());
            $parts[] = $now - $before;
            $before = $now;
        }

        $this->assertSame(8999999, array_sum($parts));
        $this->assertLessThanOrEqual(1, max($parts) - min($parts));
        $this->assertSame(8999999, $this->lost($term, '2030-01-01'));
    }

    public function test_the_rest_of_the_life_after_what_was_lost_before(): void
    {
        // Two of five years are gone; the accountant says 30,000 taka was lost: the rest goes over three years.
        $term = $this->rule(['life_months' => 60, 'opening_paisa' => 3000000, 'used_from' => '2024-07-01', 'effective_on' => '2026-07-01']);
        $this->assertSame([3000000, 5333333, 7666667, 10000000], [$this->lost($term, '2026-06-30'), $this->lost($term, '2027-06-30'), $this->lost($term, '2028-06-30'), $this->lost($term, '2029-06-30')]);
        // The life was over before the rule begins: all that is left goes at once.
        $this->assertSame(10000000, $this->lost($this->rule(['life_months' => 12, 'used_from' => '2020-01-01', 'effective_on' => '2026-07-01']), '2026-07-31'));
    }

    public function test_on_what_is_left_by_the_year_of_the_business(): void
    {
        $term = $this->rule(['method' => 'reducing', 'rate_bp' => 2000, 'effective_on' => '2026-07-01']);
        $this->assertSame([2000000, 3600000, 4880000], [$this->lost($term, '2027-06-30'), $this->lost($term, '2028-06-30'), $this->lost($term, '2029-06-30')]);
        // Within a year the months are equal.
        $this->assertSame([1000000, 2800000], [$this->lost($term, '2026-12-31'), $this->lost($term, '2027-12-31')]);
        // With a year from January the first step is half a year.
        $this->assertSame([1000000, 2800000], [$this->lost($term, '2026-12-31', 1), $this->lost($term, '2027-12-31', 1)]);
        // Never under the value left.
        $this->assertSame(9500000, $this->lost($this->rule(['method' => 'reducing', 'rate_bp' => 5000, 'residual_paisa' => 500000, 'effective_on' => '2026-07-01']), '2040-06-30'));
    }

    public function test_very_large_sums_stay_exact(): void
    {
        $term = $this->rule(['rate_bp' => 1000, 'cost_paisa' => 99999999999999, 'effective_on' => '2026-07-01']);
        $this->assertSame([10000000000000, 99999999999999], [$this->lost($term, '2027-06-30'), $this->lost($term, '2036-06-30')]);
        $this->assertSame(0, $this->lost($this->rule(['method' => 'none', 'effective_on' => '2026-07-01']), '2030-06-30'));
    }
}
