<?php

namespace App\Modules\StaffFunds\Tests;

use App\Modules\StaffFunds\Support\FundSettings;
use App\Modules\StaffFunds\Support\PfBook;
use App\Modules\StaffFunds\Support\TaxMath;
use App\Modules\StaffFunds\Support\TaxYears;
use PHPUnit\Framework\TestCase;

/** M79.10 The sums of tax, without a database. The figures are those of the seeder (income year 2026-27), worked out by hand. Added by hand (batch 26). */
class TaxMathTest extends TestCase
{
    private const RULES = [
        'free_general_paisa' => 40000000, 'free_woman_paisa' => 45000000, 'free_disability_paisa' => 52500000, 'free_hero_paisa' => 55000000, 'free_dependant_paisa' => 5000000,
        'slabs' => [['width_paisa' => 30000000, 'rate_bp' => 1000], ['width_paisa' => 40000000, 'rate_bp' => 1500], ['width_paisa' => 50000000, 'rate_bp' => 2000], ['width_paisa' => 200000000, 'rate_bp' => 2500], ['width_paisa' => null, 'rate_bp' => 3000]],
        'exempt_divisor' => 3, 'exempt_max_paisa' => 50000000, 'rebate_income_bp' => 300, 'rebate_invest_bp' => 1000, 'rebate_max_paisa' => 75000000,
    ];

    private function tax(int $taka, string $category = 'general', int $dependants = 0, int $invest = 0): array
    {
        return TaxMath::year(self::RULES, $category, $dependants, 100 * $taka, 100 * $invest);
    }

    public function test_the_steps_and_the_exempt_third(): void
    {
        // 600,000: a third off, 400,000 is free.
        $this->assertSame([20000000, 40000000, 0, 0], [$this->tax(600000)['exempt'], $this->tax(600000)['taxable'], $this->tax(600000)['over'], $this->tax(600000)['tax']]);
        // 1,200,000: 800,000 taxable, 400,000 over: 30,000 + 15,000.
        $this->assertSame([40000000, 4500000], [$this->tax(1200000)['over'], $this->tax(1200000)['tax']]);
        // 6,000,000: only 500,000 exempt; 5,100,000 over: 30,000 + 60,000 + 100,000 + 500,000 + 1,900,000 × 30%.
        $big = $this->tax(6000000);
        $this->assertSame([50000000, 510000000, 126000000], [$big['exempt'], $big['over'], $big['tax']]);
        $this->assertCount(5, $big['steps']);
        $this->assertSame(0, $this->tax(-5)['tax']);
    }

    public function test_the_categories_and_dependants(): void
    {
        $this->assertSame([4500000, 3750000, 2750000, 2500000], array_map(fn ($c) => $this->tax(1200000, $c)['tax'], ['general', 'woman', 'disability', 'hero']));
        $this->assertSame(3000000, $this->tax(1200000, 'woman', 1)['tax']);
    }

    public function test_the_rebate_is_the_smallest_and_only_of_what_was_told(): void
    {
        $this->assertSame(0, $this->tax(1200000)['rebate']);
        // 10% of 100,000 = 10,000; 3% of 800,000 = 24,000.
        $this->assertSame([1000000, 3500000], [$this->tax(1200000, invest: 100000)['rebate'], $this->tax(1200000, invest: 100000)['tax']]);
        $this->assertSame(2400000, $this->tax(1200000, invest: 900000)['rebate']);
        // Never more than the tax: 700,002 has 66,668 over 400,000 at 10%.
        $this->assertSame(0, $this->tax(700002, invest: 9000000)['tax']);
    }

    public function test_the_month_takes_its_part_of_what_is_left(): void
    {
        $this->assertSame([375000, 500000, 0, 4500000], [TaxMath::month(4500000, 0, 12), TaxMath::month(4500000, 1500000, 6), TaxMath::month(4500000, 5000000, 6), TaxMath::month(4500000, 0, 0)]);
    }

    public function test_years_run_from_july_to_june(): void
    {
        $this->assertSame(['2025-26', '2026-27', '2026-27', '2099-00'], [TaxYears::of('2026-06-30'), TaxYears::of('2026-07'), TaxYears::of('2027-06'), TaxYears::of('2099-12')]);
        $this->assertSame(['2026-07', '2027-06'], TaxYears::months('2026-27'));
        $this->assertSame([12, '2026-07', '2027-01', '2027-06'], [count($all = TaxYears::every('2026-27')), $all[0], $all[6], $all[11]]);
    }

    public function test_a_shared_sum_is_whole_to_the_paisa_and_vesting_rises(): void
    {
        $parts = PfBook::share(1000, ['a' => ['own' => 100, 'business' => 100], 'b' => ['own' => 100, 'business' => 0]]);
        $this->assertSame(1000, array_sum(array_map(array_sum(...), $parts)));
        $this->assertSame([333, 334], [min($parts['a']['own'], $parts['b']['own']), max($parts['a']['own'], $parts['a']['business'], $parts['b']['own'])]);
        $set = ['pf_vesting' => [[1, 25], [3, 50], [5, 100]]];
        $this->assertSame([0, 25, 25, 50, 100], array_map(fn ($y) => FundSettings::vested($set, $y), [0, 1, 2, 4, 9]));
    }
}
