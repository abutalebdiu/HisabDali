<?php

namespace App\Modules\MfsCommissions\Tests;

use App\Modules\MfsCommissions\Models\MfsCommission;
use App\Modules\MfsCommissions\Support\CommissionRates;
use App\Modules\MfsCommissions\Support\CommissionReport;
use App\Modules\MfsCommissions\Support\RateBook;
use App\Modules\MfsCommissions\Support\Received;
use App\Modules\MfsEntries\Support\Entries;
use App\Modules\MfsDays\Support\Days;
use App\Modules\MfsFloats\Support\Drawer;
use App\Modules\MfsFloats\Support\FloatBook;
use App\Modules\MfsFloats\Support\MfsException;
use App\Modules\MfsRecharges\Support\Loads;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M65.03 Rates, commission at once and later, the report and the books. Added by hand (batch 39). */
class MfsCommissionTest extends TestCase
{
    use AgentSetup;
    use RefreshDatabase;

    /** @param array<string, mixed> $more */
    private function came(int $paisa, array $more = []): MfsCommission
    {
        return Received::write($this->shop, $more + ['float_id' => (string) $this->nagad->getKey(), 'account_id' => null, 'amount_paisa' => $paisa, 'from_on' => '2026-12-01', 'to_on' => '2026-12-28', 'came_on' => '2026-12-29', 'key' => (string) Str::uuid(), 'again' => false], $this->by);
    }

    private function refused(string $reason, Closure $do): void
    {
        try {
            $do();
            $this->fail('not refused: '.$reason);
        } catch (MfsException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('errors.', $e->userMessage());
        }
    }

    /** @return array<string, array<string, mixed>> rows by name */
    private function report(string $by = 'company', string $period = 'this_month'): array
    {
        return collect(CommissionReport::report($this->shop, ReportPeriod::make($period), $by)['rows'])->keyBy('name')->all();
    }

    public function test_commission_at_once_is_reckoned_by_the_newest_rate_and_rounded_down(): void
    {
        $day = '2026-12-29';
        $this->assertSame(0, CommissionRates::atOnce($this->shop, $this->bkash, 'in', 1000_00, $day)); // nothing written, nothing proposed
        $this->rate($this->bkash, 'in', 4100); // ৳4.10 for a thousand, but how it comes is not said
        $this->assertSame(0, CommissionRates::atOnce($this->shop, $this->bkash, 'in', 1000_00, $day));
        RateBook::agree($this->shop, (string) $this->bkash->getKey(), 'at_once');
        $this->assertSame(4_10, CommissionRates::atOnce($this->shop, $this->bkash, 'in', 1000_00, $day));
        $this->assertSame(0, CommissionRates::atOnce($this->shop, $this->bkash, 'out', 1000_00, $day));
        $this->assertSame(0, CommissionRates::atOnce($this->shop, $this->nagad, 'in', 1000_00, $day));
        $this->assertSame(2_18, CommissionRates::atOnce($this->shop, $this->bkash, 'in', 533_00, $day)); // 2.1853
        $this->rate($this->bkash, 'in', 5000, from: '2026-12-30');
        $this->assertSame(4_10, CommissionRates::atOnce($this->shop, $this->bkash, 'in', 1000_00, $day));
        $this->assertSame(5_00, CommissionRates::atOnce($this->shop, $this->bkash, 'in', 1000_00, '2026-12-30'));
        $this->rate($this->bkash, 'in', 0, from: '2026-12-31');
        $this->assertSame(0, CommissionRates::atOnce($this->shop, $this->bkash, 'in', 1000_00, '2026-12-31'));
        RateBook::agree($this->shop, (string) $this->bkash->getKey(), 'later');
        $this->assertSame(0, CommissionRates::atOnce($this->shop, $this->bkash, 'in', 1000_00, $day));
    }

    public function test_an_entry_brings_its_commission_and_the_report_agrees_with_the_books(): void
    {
        $this->rate($this->bkash, 'in', 4100, 'at_once');
        $this->rate($this->nagad, 'out', 4000, 'later');
        $entry = $this->entry($this->bkash, 'in', 1000_00);
        $this->assertSame(4_10, $entry->commission_paisa);
        $this->assertSame(19000_00 + 4_10, $this->inFloat($this->bkash));
        $this->entry($this->bkash, 'in', 533_00);
        $this->entry($this->bkash, 'out', 2000_00); // no rate for this
        $this->entry($this->nagad, 'out', 10000_00, 7);
        $wrong = $this->entry($this->bkash, 'in', 5000_00);
        Entries::undo($wrong, 'ভুল লেখা হয়েছিল', $this->by);
        $this->came(35_00);

        $rows = $this->report();
        $b = $rows['বিকাশ এজেন্ট'];
        $this->assertSame([3, 3533_00, 6_28, 6_28, 0, 6_28, 0, 1], [$b['n'], $b['amount'], $b['should'], $b['at_once'], $b['later'], $b['came'], $b['missing'], $b['unrated']]);
        $n = $rows['নগদ এজেন্ট'];
        $this->assertSame([7, 10000_00, 40_00, 0, 35_00, 5_00], [$n['n'], $n['amount'], $n['should'], $n['at_once'], $n['later'], $n['missing']]);
        $this->assertArrayNotHasKey('জিপি লোড', $rows);
        $this->assertNull($this->report('kind')['বিকাশ এজেন্ট · ক্যাশ আউট']['should']);

        $booked = CommissionReport::booked($this->shop, '2026-12-01', '2026-12-29');
        $this->assertSame(['mfs_entry' => 6_28, 'mfs_commission' => 35_00, 'recharge_load' => 0, 'other' => 0, 'total' => 41_28], $booked);
        $this->assertSame(-41_28, $this->balance('4994'));
        $this->assertSame(array_sum(array_column($rows, 'came')), $booked['total']);

        RateBook::agree($this->shop, (string) $this->nagad->getKey(), 'none');
        $this->assertNull($this->report()['নগদ এজেন্ট']['should']);
        $this->assertNull($this->report()['নগদ এজেন্ট']['missing']);
    }

    public function test_a_sum_that_came_later_goes_where_it_came_and_can_be_taken_back_from_any_page(): void
    {
        $key = (string) Str::uuid();
        $row = $this->came(500_50, ['key' => $key]);
        $this->assertTrue($row->is($this->came(500_50, ['key' => $key])));
        $this->assertSame(20500_50, $this->inFloat($this->nagad));
        $this->refused('again', fn () => $this->came(100_00, ['from_on' => '2026-12-28']));
        $cash = $this->balance('1010');
        $second = $this->came(100_00, ['again' => true, 'account_id' => (string) Drawer::of($this->shop)->account_id]);
        $this->assertSame($cash + 100_00, $this->balance('1010'));
        $this->assertSame(600_50, -$this->balance('4994'));

        Vouchers::reverse($second->voucher, 'অন্য পাতা থেকে বাতিল', $this->by);
        $this->assertFalse($second->fresh()->stands());
        $this->assertSame(500_50, -$this->balance('4994'));
        $this->assertSame(500_50, $this->report()['নগদ এজেন্ট']['later']);

        $this->refused('days', fn () => $this->came(1_00, ['from_on' => '2026-12-20', 'to_on' => '2026-12-10', 'again' => true]));
        $this->refused('days', fn () => $this->came(1_00, ['came_on' => '2026-12-27', 'again' => true]));
        $this->refused('account', fn () => $this->came(1_00, ['account_id' => (string) Str::uuid(), 'again' => true]));
        $this->refused('float', fn () => $this->came(1_00, ['float_id' => (string) Str::uuid(), 'again' => true]));
    }

    public function test_it_stands_with_the_days_it_is_for_and_the_books_with_the_day_it_came(): void
    {
        $this->came(300_00, ['from_on' => '2026-11-01', 'to_on' => '2026-11-30']);
        $this->assertSame([], $this->report());
        $this->assertSame(300_00, $this->report(period: 'last_month')['নগদ এজেন্ট']['later']);
        $this->assertSame(0, CommissionReport::booked($this->shop, '2026-11-01', '2026-11-30')['total']);
        $this->assertSame(300_00, CommissionReport::booked($this->shop, '2026-12-01', '2026-12-29')['total']);
    }

    public function test_what_came_on_top_of_a_balance_and_of_a_pack_is_in_it_but_not_missing(): void
    {
        $this->rate($this->gp, 'recharge', 20000, 'at_once');
        $this->entry($this->gp, 'recharge', 100_00, 1, ['taken' => 110_00]);
        Loads::write($this->shop, ['float_id' => (string) $this->gp->getKey(), 'account_id' => (string) $this->bkash->account_id, 'paid_paisa' => 1000_00, 'got_paisa' => 1027_50, 'day' => '2026-12-29', 'key' => (string) Str::uuid()], $this->by);
        $r = $this->report()['জিপি লোড'];
        $this->assertSame([2_00, 2_00, 37_50, 39_50, 0], [$r['should'], $r['at_once'], $r['more'], $r['came'], $r['missing']]);
        $this->assertSame(39_50, -$this->balance('4994'));
        $this->assertSame(27_50, CommissionReport::booked($this->shop, '2026-12-29', '2026-12-29')['recharge_load']);
    }

    public function test_rates_are_refused_where_they_make_no_sense(): void
    {
        $this->rate($this->bkash, 'in', 4100);
        $this->refused('rate_there', fn () => $this->rate($this->bkash, 'in', 5000));
        $this->refused('kind', fn () => $this->rate($this->gp, 'in', 5000));
        $other = $this->rate($this->nagad, 'in', 4100);
        $other->forceFill(['business_id' => $this->shop->getKey()]);
        $this->assertSame('4.10', $other->typed());
        $this->assertSame('হাজারে ৳৪.১০', $other->words());
        $this->assertSame('0.4125', $other->forceFill(['basis' => 'percent', 'rate_ppm' => 4125])->typed());
        $this->assertSame('0.41', $other->forceFill(['rate_ppm' => 4100])->typed());
        $this->assertSame('20.00', $other->forceFill(['rate_ppm' => 200000])->typed());
    }

    public function test_a_matched_day_keeps_its_commission_and_its_bought_balance(): void
    {
        $came = $this->came(100_00);
        $load = Loads::write($this->shop, ['float_id' => (string) $this->gp->getKey(), 'account_id' => (string) $this->bkash->account_id, 'paid_paisa' => 1000_00, 'got_paisa' => 1000_00, 'day' => '2026-12-29', 'key' => (string) Str::uuid()], $this->by);
        $rows = array_column(FloatBook::day($this->shop, '2026-12-29'), 'balance', 'id');
        $day = Days::close($this->shop, '2026-12-29', $rows, $rows, [], [], null, (string) Str::uuid(), $this->by);

        foreach ([$came, $load] as $row) {
            try {
                Vouchers::reverse($row->voucher, 'ভুল লেখা হয়েছিল', $this->by);
                $this->fail('the day is matched');
            } catch (VoucherException $e) {
                $this->assertSame('mfs_day_closed', $e->codeKey);
            }
        }
        $this->assertSame([], Days::movedSince($day));
        Days::reopen($day, 'আবার দেখি', $this->by);
        Vouchers::reverse($came->voucher, 'ভুল লেখা হয়েছিল', $this->by);
        $this->assertFalse($came->fresh()->stands());
    }

    public function test_what_came_at_once_already_is_not_written_a_second_time_unseen(): void
    {
        $this->rate($this->nagad, 'in', 4000, 'at_once');
        $this->entry($this->nagad, 'in', 1000_00, options: ['day' => '2026-12-20']);
        $this->refused('at_once_too', fn () => $this->came(4_00));
        $this->came(4_00, ['from_on' => '2026-12-21']); // other days
        $this->came(9_00, ['again' => true]); // he says it is other money
        $this->assertSame(17_00, -$this->balance('4994'));
    }
}
