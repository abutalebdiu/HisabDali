<?php

namespace App\Modules\RestDays\Tests;

use App\Models\VoucherLine;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\RestBills\Tests\BillSetup;
use App\Modules\RestDays\Support\DayBook;
use App\Modules\RestDays\Support\DaySheet;
use App\Modules\Sales\Support\SalesService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M82.05 The close of the day: every sum of the page is the one of the ledger. Added by hand (batch 46). */
class RestDayTest extends TestCase
{
    use BillSetup;

    private const DAY = '2027-01-20';

    /** Two bills of a table, a parcel, a sale at the counter, a return, old dues paid, a cost, wasted cola. */
    private function busyDay(): void
    {
        $this->vat('5', false, ['service_kind' => 'percent', 'service_percent' => '10', 'service_vat' => true]);
        $order = $this->order(['kacchi' => 3, 'cola' => 2]);
        $this->bill($order, ['lines' => $this->some($order, ['kacchi' => 1, 'cola' => 1]), 'less_type' => 'amount', 'less_value' => '25']); // 200 + 20 + 11
        $this->bill($order, ['customer_name' => 'Rahim', 'customer_mobile' => '01711000222', 'payments' => [['account_id' => $this->cash(), 'amount' => '300']], 'auto_pay' => false]); // 425 + 42.50 + 23.38
        $parcel = $this->bill($this->order(['kacchi_half' => 2, 'dal' => 1], ['kind' => 'parcel', 'table_id' => null, 'waiter_id' => null])); // 250 + 12.50
        $this->sell(['dal' => 2]); // 60 + 3
        $line = VoucherLine::query()->withoutGlobalScopes()->where('voucher_id', $parcel->voucher_id)->where('item_id', $this->goods['dal'])->sole();
        SalesService::createReturn($this->business->fresh(), $parcel->voucher, ['voucher_date' => self::DAY, 'return_reason' => 'other', 'lines' => [(string) $line->id => ['qty' => '1']], 'refunds' => [['account_id' => $this->cash(), 'amount' => '31.50']]], (string) $this->user->id);
        CategoryVouchers::record($this->business->fresh(), 'expense', ['voucher_date' => self::DAY, 'lines' => [['account_id' => $this->cash('5130'), 'amount_paisa' => 7000]], 'payments' => [['account_id' => $this->cash(), 'amount_paisa' => 7000]]], (string) $this->user->id);
        // One that is taken back is in no figure.
        \App\Modules\RestBills\Support\Bills::undo($this->bill($this->order(['dal' => 5])), 'ভুল হয়েছে, আবার করব', (string) $this->user->id);
        $this->business->refresh();
    }

    public function test_every_sum_is_the_one_of_the_ledger(): void
    {
        $this->busyDay();
        $rows = DayBook::days($this->business, self::DAY, self::DAY);
        $this->assertCount(1, $rows);
        $t = $rows[0];

        $this->assertSame(['bills' => 4, 'food' => 96000, 'less' => 2500, 'service' => 6250, 'vat' => 4988, 'total' => 104738, 'back' => 3150], array_intersect_key($t, array_flip(['bills', 'food', 'less', 'service', 'vat', 'total', 'back'])));
        $this->assertSame($t['total'], $t['food'] - $t['less'] + $t['service'] + $t['vat_top']);
        // Income of sales = food and charge without the return; VAT is owed, not earned.
        $this->assertSame([$t['sold'], $t['vat'] - 150], [-$this->net('4020') - $this->net('4949') - $this->net('4900'), -$this->net('2050')]);
        $this->assertSame([$t['raw'], $t['bought'], $t['wasted'], $t['costs']], [$this->net('5945'), $this->net('5010'), $this->net('5230'), $this->net('5130')]);
        $this->assertSame([1600 * 4, 3000, 7000], [$t['raw'], $t['bought'], $t['costs']]);
        $all = (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->whereIn('a.account_type', ['income', 'expense'])->selectRaw('sum(l.credit) - sum(l.debit) as n')->value('n');
        $this->assertSame($all, $t['left']);
        $this->assertSame([$this->net('1010') + 7000, 19088], [$t['taken'], $t['owed']]);

        // The lists: food after the discount, without charge and VAT, each comes to the same.
        $food = $t['food'] - $t['less'];
        $kinds = DayBook::byKind($this->business, self::DAY, self::DAY);
        $this->assertSame(['table' => ['n' => 2, 'paisa' => 62500], 'parcel' => ['n' => 1, 'paisa' => 25000], 'counter' => ['n' => 1, 'paisa' => 6000]], $kinds);
        $this->assertSame([$food, $food, -$this->net('4020')], [array_sum(array_column($kinds, 'paisa')), array_sum(array_column($dishes = DayBook::byDish($this->business, self::DAY, self::DAY, true), 'paisa')), $food]);
        // One order on two bills is one order with four guests.
        $this->assertSame([['name' => 'Karim', 'orders' => 1, 'guests' => 4, 'paisa' => 62500], ['name' => null, 'orders' => 1, 'guests' => 0, 'paisa' => 25000]], DayBook::byWaiter($this->business, self::DAY, self::DAY));
        $dishes = array_column($dishes, null, 'name');
        $this->assertSame([[3.0, 4800], [2.0, 1600], [2.0, 3000], [3.0, null]], array_map(fn ($k) => [(float) $dishes[$k]['qty'], $dishes[$k]['cost']], ['Kacchi', 'Kacchi (হাফ)', 'Cola', 'Dal']));
        $this->assertSame([12 => ['n' => 4, 'paisa' => 104738]], DayBook::byHour($this->business, self::DAY));
        $this->assertSame([$t['taken']], array_values(DayBook::places($this->business, self::DAY, self::DAY)));

        // Each part of the sheet adds up to its strong row.
        $sheet = DaySheet::parts(DayBook::total($rows), ['places' => DayBook::places($this->business, self::DAY, self::DAY), 'costs' => DayBook::costs($this->business, self::DAY, self::DAY), 'income' => []], true, true);
        $this->assertSame([$t['total'], $t['left']], [array_sum(array_column(array_slice($sheet['sales'], 0, -1), 'paisa')), array_sum(array_column(array_slice($sheet['left'], 0, -1), 'paisa'))]);
    }

    public function test_dues_paid_on_another_day_and_vat_inside(): void
    {
        $this->vat('15', true);
        $due = $this->bill($this->order(['kacchi' => 1, 'dal' => 1]), ['customer_name' => 'Rahim', 'customer_mobile' => '01711000222', 'payments' => [], 'auto_pay' => false]);
        $this->clockAt('2027-01-21 12:00');
        SalesService::createCollection($this->business->fresh(), ['voucher_date' => '2027-01-21', 'party_id' => (string) $due->voucher->party_id, 'payments' => [['account_id' => $this->cash(), 'amount' => '100']]], (string) $this->user->id);
        [$one, $two] = DayBook::days($this->business->refresh(), self::DAY, '2027-01-21');
        $this->assertSame([23000, 3000, 0, 23000, 20000, 23000, 0], [$one['food'], $one['vat'], $one['vat_top'], $one['total'], $one['sold'], $one['owed'], $one['taken']]);
        $this->assertSame([0, 10000, 10000, 0], [$two['bills'], $two['taken'], $two['collected'], $two['left']]);
        $this->assertSame(['table' => ['n' => 1, 'paisa' => 20000]], DayBook::byKind($this->business, self::DAY, '2027-01-21'));
    }

    public function test_the_page_the_paper_and_the_file(): void
    {
        $this->busyDay();
        $this->order(['dal' => 1]);
        $page = $this->whole($this->get(route('panel.rest_day.index')))->assertSee('২টি অর্ডারের বিল এখনো হয়নি, মোট ৳১৮০.০০')->assertSee('৳১,০৪৭.৩৮')->assertSee('Karim')->assertSee('সরকারের পাওনা')->assertSee(route('panel.pos_shifts.create'), false);
        $this->assertStringNotContainsString('Rahim', (string) $page->getContent());
        $this->whole($this->get(route('panel.rest_day.index', ['period' => 'this_month'])))->assertSee('২০-০১-২০২৭');
        $this->whole($this->get(route('panel.rest_day.index', ['day' => '2027-01-19'])))->assertDontSee('এখনো হয়নি');
        $this->get(route('panel.rest_day.index', ['day' => ['x'], 'export' => ['y']]))->assertOk();
        $this->get(route('panel.rest_day.index', ['export' => 'pdf']))->assertOk()->assertSee('সার্ভিস চার্জ');
        $this->get(route('panel.rest_day.index', ['export' => 'xlsx']))->assertOk();
        $this->get(route('panel.rest_day.index', ['period' => 'this_month', 'export' => 'pdf']))->assertOk();
        $this->get(route('panel.home'))->assertOk()->assertSee('আজ বিক্রি')->assertSee('৳১,০৪৭.৩৮')->assertSee('৪ টির মধ্যে ১টি');
        // Who may see the report but no recipes gets no cost of a dish, and without pay nothing private is said.
        $this->only(['service.restaurant.report.view']);
        $this->whole($this->get(route('panel.rest_day.index')))->assertDontSee('কাঁচামাল বাদে</th>', false);
        $this->only(['service.restaurant.order.view']);
        $this->get(route('panel.home'))->assertOk()->assertDontSee('৳১,০৪৭.৩৮');
    }

    public function test_a_month_takes_no_more_questions_than_a_day(): void
    {
        $this->busyDay();
        $count = function (string $from) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            DayBook::days($this->business, $from, self::DAY);

            return count(DB::getQueryLog());
        };
        $this->assertSame($count(self::DAY), $count('2027-01-01'));
        $this->assertLessThan(8, $count(self::DAY));
    }
}
