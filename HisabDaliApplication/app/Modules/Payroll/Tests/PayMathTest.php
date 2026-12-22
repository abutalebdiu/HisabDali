<?php

namespace App\Modules\Payroll\Tests;

use App\Modules\Payroll\Support\PayMath;
use App\Modules\Payroll\Support\PayrollSettings;
use PHPUnit\Framework\TestCase;

/** M79.04, M79.05 The sums of one pay, without a database. Added by hand (batch 19). */
class PayMathTest extends TestCase
{
    /** @return array<string, mixed> */
    private function terms(array $more = []): array
    {
        return array_replace(['id' => 's1', 'kind' => 'monthly', 'basic_paisa' => 1500000, 'allowances' => [], 'pieces' => [], 'over_way' => 'none', 'over_times' => 0, 'over_paisa' => 0, 'commission_from' => 'hand', 'commission_bp' => 0, 'absence_by' => null], $more);
    }

    /**
     * Days of November 2026 (30 days, Fridays 6, 13, 20, 27 off): everybody
     * came unless said otherwise.
     *
     * @param  array<int, string|null|array<string, mixed>>  $marks  day => mark, null = not marked, or more of the day
     * @return array<string, array<string, mixed>>
     */
    private function days(array $marks = [], int $from = 1, int $to = 30): array
    {
        $out = [];

        for ($d = $from; $d <= $to; $d++) {
            $off = in_array($d, [6, 13, 20, 27], true);
            $mark = array_key_exists($d, $marks) ? $marks[$d] : ($off ? 'holiday' : 'present');
            $out[sprintf('2026-11-%02d', $d)] = (is_array($mark) ? $mark : ['mark' => $mark]) + ['mark' => 'present', 'from' => 'hr', 'off' => $off, 'in' => null, 'out' => null, 'worked' => 0, 'over' => 0, 'late' => 0];
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function line(array $terms = [], array $marks = [], array $more = []): array
    {
        $rules = array_replace(PayrollSettings::EDITABLE, $more['rules'] ?? []);
        unset($more['rules']);

        return PayMath::line(array_replace([
            'month_days' => 30, 'working_days' => 26, 'no_structure_days' => 0, 'parts' => [['terms' => $this->terms($terms), 'days' => $this->days($marks), 'sales' => 0]],
            'leave' => ['paid_halves' => 0, 'unpaid_halves' => 0, 'unnamed_halves' => 0], 'rules' => $rules, 'inputs' => [], 'changes' => [], 'bonuses' => [], 'advances' => [],
        ], $more));
    }

    /** @return array<string, int> amounts by key */
    private function amounts(array $line): array
    {
        $out = [];

        foreach ($line['items'] as $item) {
            $out[$item['key'].(isset($item['ref']) && $item['key'] === 'allowance' ? '_'.$item['ref'] : '')] = $item['amount'];
        }

        return $out;
    }

    public function test_a_share_is_rounded_to_the_nearest_paisa(): void
    {
        $this->assertSame([50, 33, 67, 1, 0, 0], [PayMath::share(100, 1, 2), PayMath::share(100, 1, 3), PayMath::share(100, 2, 3), PayMath::share(1, 1, 2), PayMath::share(1, 1, 3), PayMath::share(5, 1, 0)]);
    }

    public function test_a_whole_month_with_allowances(): void
    {
        $line = $this->line(['allowances' => [['key' => 'house', 'name' => null, 'way' => 'percent', 'value' => 5000], ['key' => 'medical', 'name' => null, 'way' => 'taka', 'value' => 75050]]]);
        $this->assertSame(['basic' => 1500000, 'allowance_house' => 750000, 'allowance_medical' => 75050], $this->amounts($line));
        $this->assertSame([2325050, 0, 0, 2325050], [$line['gross'], $line['cut'], $line['advance'], $line['net']]);
        $this->assertSame([], $line['warnings']);
        $this->assertSame([30, 52], [$line['facts']['days'], $line['facts']['came_halves']]);
    }

    public function test_days_away_by_every_rule(): void
    {
        $house = ['allowances' => [['key' => 'house', 'name' => null, 'way' => 'taka', 'value' => 300000]]];
        // 2 absent, 1 half: 2.5 days of 18,000.
        $marks = [2 => 'absent', 3 => 'absent', 4 => 'half'];
        $cut = fn (array $rules, ?string $own = null) => $this->line($house + ['absence_by' => $own], $marks, ['rules' => $rules])['cut'];
        $this->assertSame(120000 + 30000, $cut(['absence_by' => 'calendar']));
        $this->assertSame(120000 + 30000, $cut(['absence_by' => 'thirty']));
        // 26 working days: 18,000 × 2 ÷ 26 and × 0.5 ÷ 26.
        $this->assertSame(138462 + 34615, $cut(['absence_by' => 'working']));
        $this->assertSame(0, $cut(['absence_by' => 'none']));
        $this->assertSame(100000 + 25000, $cut(['cut_from' => 'basic']));
        $this->assertSame(120000, $cut(['cut_half' => 0]));
        // The employee's own rule goes before that of the business.
        $this->assertSame(138462 + 34615, $cut(['absence_by' => 'calendar'], 'working'));
    }

    public function test_paid_leave_is_paid_and_the_rest_is_not(): void
    {
        $marks = [2 => 'leave', 3 => 'leave', 4 => 'half', 5 => 'absent'];
        $line = $this->line([], $marks, ['leave' => ['paid_halves' => 3, 'unpaid_halves' => 2, 'unnamed_halves' => 0]]);
        // Away 2 + 2 + 1 + 2 halves; 3 of the leave are paid.
        $this->assertSame(['basic' => 1500000, 'absent' => 50000, 'unpaid_leave' => 25000, 'half' => 25000], $this->amounts($line));
        $this->assertSame(3, $line['facts']['paid_leave_halves']);
        // Half a day of leave and half a day of work: nothing goes off.
        $this->assertSame(0, $this->line([], [4 => 'half'], ['leave' => ['paid_halves' => 1, 'unpaid_halves' => 0, 'unnamed_halves' => 0]])['cut']);
        // Half a day of leave and did not come for the rest.
        $this->assertSame(25000, $this->line([], [4 => 'absent'], ['leave' => ['paid_halves' => 1, 'unpaid_halves' => 0, 'unnamed_halves' => 0]])['cut']);
    }

    public function test_unmarked_days_are_paid_with_a_warning_or_not_paid(): void
    {
        $line = $this->line([], [2 => null, 3 => null]);
        $this->assertSame([0, [['key' => 'not_marked', 'count' => 2]]], [$line['cut'], $line['warnings']]);
        $this->assertSame(100000, $this->line([], [2 => null, 3 => null], ['rules' => ['not_marked' => 'absent']])['cut']);
    }

    public function test_somebody_who_never_came_gets_nothing_for_the_days_off(): void
    {
        $line = $this->line([], array_fill_keys(array_diff(range(1, 30), [6, 13, 20, 27]), 'absent'));
        $this->assertSame([1500000, 1500000, 0], [$line['gross'], $line['cut'], $line['net']]);
        $this->assertSame(['zero'], array_column($line['warnings'], 'key'));
        // One day worked: the days off count again.
        $marks = array_fill_keys(array_diff(range(2, 30), [6, 13, 20, 27]), 'absent');
        $this->assertSame(1500000 - 1250000, $this->line([], $marks)['net']);
    }

    public function test_who_joins_or_gets_other_pay_in_between(): void
    {
        $joined = $this->line([], [], ['parts' => [['terms' => $this->terms(), 'days' => $this->days([], 16), 'sales' => 0]]]);
        $this->assertSame([750000, 15], [$joined['net'], $joined['facts']['days']]);

        // 15,000 for 10 days, 18,000 for 20, away once in each part.
        $parts = [
            ['terms' => $this->terms(), 'days' => $this->days([2 => 'absent'], 1, 10), 'sales' => 0],
            ['terms' => $this->terms(['id' => 's2', 'basic_paisa' => 1800000]), 'days' => $this->days([12 => 'absent'], 11, 30), 'sales' => 0],
        ];
        $line = $this->line([], [], ['parts' => $parts]);
        $this->assertSame(['basic' => 500000 + 1200000, 'absent' => 50000 + 60000], $this->amounts($line));
        $this->assertSame([30, 'days'], [$line['items'][0]['count'], $line['items'][0]['unit']]);
    }

    public function test_paid_by_the_day(): void
    {
        $terms = ['kind' => 'daily', 'basic_paisa' => 60000, 'allowances' => [['key' => 'house', 'name' => null, 'way' => 'percent', 'value' => 1000], ['key' => 'medical', 'name' => null, 'way' => 'taka', 'value' => 30000]]];
        $line = $this->line($terms, [2 => 'absent', 3 => 'half', 4 => 'leave', 5 => null], ['leave' => ['paid_halves' => 2, 'unpaid_halves' => 0, 'unnamed_halves' => 0]]);
        // 26 working days: 1 absent, 1 not marked, half a day less, 1 day of paid leave in it: 23.5.
        $this->assertSame(['basic' => 1410000, 'allowance_house' => 141000, 'allowance_medical' => 30000], $this->amounts($line));
        $this->assertSame([0, 1581000], [$line['cut'], $line['net']]);
        // Not one day: no allowance either.
        $this->assertSame(0, $this->line($terms, array_fill_keys(array_diff(range(1, 30), [6, 13, 20, 27]), 'absent'))['gross']);
    }

    public function test_paid_by_the_hour_and_overtime(): void
    {
        $day = ['mark' => 'present', 'worked' => 540, 'over' => 60];
        $marks = [2 => $day, 3 => $day, 4 => ['mark' => 'present'], 5 => ['mark' => 'leave']] + array_fill_keys(array_diff(range(1, 30), [2, 3, 4, 5]), 'holiday');
        $leave = ['leave' => ['paid_halves' => 2, 'unpaid_halves' => 0, 'unnamed_halves' => 0]];
        // 18 hours and 8 of paid leave at 100.
        $line = $this->line(['kind' => 'hourly', 'basic_paisa' => 10000], $marks, $leave);
        $this->assertSame(260000, $line['net']);
        $this->assertSame([['key' => 'no_times', 'count' => 1]], $line['warnings']);
        // Two of those hours are overtime at twice the hour.
        $this->assertSame(['basic' => 240000, 'over' => 40000], $this->amounts($this->line(['kind' => 'hourly', 'basic_paisa' => 10000, 'over_way' => 'times', 'over_times' => 200], $marks, $leave)));

        // By the month: basic ÷ 208 × 2 for 90 minutes; and a fixed amount.
        $this->assertSame(21635, $this->amounts($this->line(['over_way' => 'times', 'over_times' => 200], [2 => ['over' => 90, 'worked' => 570]]))['over']);
        $this->assertSame(12000, $this->amounts($this->line(['over_way' => 'fixed', 'over_paisa' => 8000], [2 => ['over' => 90, 'worked' => 570]]))['over']);
        // By the day: the day ÷ 8.
        $this->assertSame(22500, $this->amounts($this->line(['kind' => 'daily', 'basic_paisa' => 60000, 'over_way' => 'times', 'over_times' => 200], [2 => ['over' => 90, 'worked' => 570]]))['over']);
    }

    public function test_piece_work_and_commission(): void
    {
        $pieces = [['id' => 'p1', 'name' => 'শার্ট', 'unit' => 'টি', 'rate_paisa' => 4550], ['id' => 'p2', 'name' => 'প্যান্ট', 'unit' => null, 'rate_paisa' => 6000]];
        $line = $this->line(['kind' => 'piece', 'basic_paisa' => 0, 'pieces' => $pieces], [], ['inputs' => ['pieces' => ['p1' => 101500, 'gone' => 5000]]]);
        $this->assertSame([461825, []], [$line['net'], $line['warnings']]);
        $this->assertSame(['no_pieces', 'zero'], array_column($this->line(['kind' => 'piece', 'basic_paisa' => 0, 'pieces' => $pieces])['warnings'], 'key'));

        $own = ['kind' => 'commission', 'basic_paisa' => 500000, 'commission_from' => 'sales', 'commission_bp' => 250];
        $sold = fn (?int $sales, array $inputs = []) => $this->line([], [], ['parts' => [['terms' => $this->terms($own), 'days' => $this->days(), 'sales' => $sales]], 'inputs' => $inputs]);
        $this->assertSame(500000 + 250001, $sold(10000040)['net']);
        // More came back than was sold: no commission, nothing taken either.
        $this->assertSame(500000, $sold(-5000)['net']);
        $this->assertSame([['key' => 'commission_no_login'], ['key' => 'no_commission']], $sold(null)['warnings']);
        $this->assertSame(500000 + 70000, $sold(null, ['commission_paisa' => 70000])['net']);
    }

    public function test_days_paid_on_the_farms_sheet_are_never_paid_again(): void
    {
        $farm = fn (string $mark) => ['mark' => $mark, 'from' => 'labour'];
        // Two whole days and half a day there, and one on a day off, which is on top.
        $line = $this->line([], [2 => $farm('present'), 3 => $farm('present'), 4 => $farm('half'), 6 => $farm('present')]);
        $this->assertSame(['basic' => 1500000, 'labour' => 150000], $this->amounts($line));
        $this->assertSame(['basic' => 60000 * 23], $this->amounts($this->line(['kind' => 'daily', 'basic_paisa' => 60000], [2 => $farm('present'), 3 => $farm('present'), 4 => $farm('half'), 6 => $farm('present')])));
        // Also when nothing is taken off for days away.
        $this->assertSame(150000, $this->line(['absence_by' => 'none'], [2 => $farm('present'), 3 => $farm('present'), 4 => $farm('half')])['cut']);
    }

    public function test_late_days(): void
    {
        $marks = [2 => 'late', 3 => 'late', 4 => 'late', 5 => 'late'];
        $this->assertSame(0, $this->line([], $marks)['cut']);
        $this->assertSame(50000, $this->line([], $marks, ['rules' => ['late_days' => 3]])['cut']);
        $this->assertSame(120000, $this->line(['kind' => 'daily', 'basic_paisa' => 60000], $marks, ['rules' => ['late_days' => 2]])['cut']);
    }

    public function test_net_is_never_under_zero_and_the_advance_gives_way_first(): void
    {
        $advance = fn (int $amount, int $left) => ['advance_id' => 'a'.$amount, 'label' => 'SA-0001', 'amount_paisa' => $amount, 'left_paisa' => $left];
        $line = $this->line([], [], ['advances' => [$advance(200000, 150000), $advance(300000, 900000)]]);
        $this->assertSame([450000, 1050000], [$line['advance'], $line['net']]);

        $line = $this->line([], [], ['changes' => [['kind' => 'minus', 'amount' => 1300000, 'reason' => 'ভাঙা'], ['kind' => 'fine', 'amount' => 50000, 'reason' => 'দেরি'], ['kind' => 'plus', 'amount' => 10000, 'reason' => 'যাতায়াত']], 'advances' => [$advance(200000, 500000)]]);
        $this->assertSame([1510000, 1350000, 160000, 0], [$line['gross'], $line['cut'], $line['advance'], $line['net']]);
        $this->assertSame([['key' => 'advance_short', 'paisa' => 40000], ['key' => 'zero']], $line['warnings']);

        $line = $this->line([], [], ['changes' => [['kind' => 'minus', 'amount' => 1600000, 'reason' => 'ভাঙা']], 'advances' => [$advance(200000, 500000)]]);
        $this->assertSame([1500000, 0, 0], [$line['cut'], $line['advance'], $line['net']]);
        $this->assertSame([['key' => 'cut_short', 'paisa' => 100000], ['key' => 'advance_short', 'paisa' => 200000], ['key' => 'zero']], $line['warnings']);
    }

    public function test_every_line_adds_up_whatever_the_odd_amounts(): void
    {
        mt_srand(19);

        for ($i = 0; $i < 300; $i++) {
            $marks = [];

            foreach (range(1, 30) as $d) {
                $marks[$d] = [['mark' => 'present', 'over' => mt_rand(0, 90), 'worked' => 480], 'absent', 'half', 'late', 'leave', null, 'present'][mt_rand(0, 6)];
            }

            $line = $this->line(['kind' => ['monthly', 'daily', 'hourly'][$i % 3], 'basic_paisa' => mt_rand(1, 3333333), 'allowances' => [['key' => 'house', 'name' => null, 'way' => 'percent', 'value' => mt_rand(1, 9999)]], 'over_way' => 'times', 'over_times' => 200], $marks, [
                'leave' => ['paid_halves' => mt_rand(0, 6), 'unpaid_halves' => 0, 'unnamed_halves' => 0], 'rules' => ['late_days' => mt_rand(0, 3), 'absence_by' => ['calendar', 'thirty', 'working'][mt_rand(0, 2)]],
                'advances' => [['advance_id' => 'a', 'label' => 'SA-0001', 'amount_paisa' => mt_rand(1, 2000000), 'left_paisa' => 5000000]],
            ]);
            $sum = fn (string $side) => array_sum(array_map(fn ($x) => $x['side'] === $side ? $x['amount'] : 0, $line['items']));
            $this->assertSame([$sum('earn'), $sum('cut'), $sum('advance')], [$line['gross'], $line['cut'], $line['advance']]);
            $this->assertSame($line['gross'] - $line['cut'] - $line['advance'], $line['net']);
            $this->assertGreaterThanOrEqual(0, $line['net']);
        }
    }

    public function test_a_month_of_every_kind(): void
    {
        $rules = PayrollSettings::EDITABLE;
        $house = [['key' => 'house', 'name' => null, 'way' => 'percent', 'value' => 5000]];
        $this->assertSame(['basic' => 1500000, 'gross' => 2250000], PayMath::wholeMonth($this->terms(['allowances' => $house]), $rules));
        // 26 days and 208 hours.
        $this->assertSame(1560000, PayMath::wholeMonth($this->terms(['kind' => 'daily', 'basic_paisa' => 60000]), $rules)['basic']);
        $this->assertSame(2080000, PayMath::wholeMonth($this->terms(['kind' => 'hourly', 'basic_paisa' => 10000]), $rules)['basic']);
    }
}
