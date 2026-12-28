<?php

namespace App\Modules\Repairs\Tests;

use App\Models\Voucher;
use App\Modules\Repairs\Models\RepairBill;
use App\Modules\Repairs\Support\Parts;
use App\Modules\Repairs\Support\RepairMoney;
use App\Modules\Repairs\Support\RepairReport;
use App\Modules\Repairs\Support\Steps;
use App\Modules\Repairs\Support\Tickets;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Support\StockService;
use App\Modules\Vat\Models\VatRate;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M63.03 The money of a repair: an advance is no income, one bill with parts and work, the stock, a fee for looking, money back or kept, taken back on any page, the credit limit, VAT, and the report against the ledger. Added by hand (batch 38). */
class RepairMoneyTest extends TestCase
{
    use RefreshDatabase;
    use RepairSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRepairs();
    }

    private function onHand(): int
    {
        return intdiv(StockService::onHand((string) $this->display->getKey()), 1000);
    }

    private function period(): ReportPeriod
    {
        return ReportPeriod::fromRequest(Request::create('/x', 'GET', ['from' => '2026-12-01', 'to' => '2026-12-31']));
    }

    /** ৳2,500 told, ৳500 in advance, a display of the shop and glue in words; ready. */
    private function withParts(array $more = []): \App\Modules\Repairs\Models\RepairTicket
    {
        $ticket = $this->steps($this->ticket($more + ['price_paisa' => 250000, 'amount' => '500', 'worker' => 'কামাল']), 2);
        Parts::add($ticket, ['item_id' => (string) $this->display->getKey(), 'qty' => '1'], $this->by);
        Parts::add($ticket, ['name' => 'আঠা', 'qty' => '2', 'rate_paisa' => 5000], $this->by);

        return $this->steps($ticket, 1);
    }

    public function test_an_advance_is_no_income_and_one_bill_takes_it(): void
    {
        $ticket = $this->withParts();
        $party = (string) $this->rahim->getKey();
        $this->assertSame([2500, 500, 2000], $this->sums($ticket));
        $this->assertSame([-50000, 0, 10], [$this->balance('1100', $party), $this->income(), $this->onHand()]);
        $this->refused('over_price', fn () => RepairMoney::take($ticket, ['form_key' => (string) Str::uuid(), 'amount' => '2000.01'], $this->by));

        // What was told is for everything: display 1200, glue 100, so 1200 for the work.
        $plan = RepairMoney::proposal($ticket);
        $this->assertSame([120000, 250000, 130000], [$plan['work'], $plan['total'], $plan['parts']]);
        $key = (string) Str::uuid();
        $data = ['form_key' => $key, 'work_paisa' => 120000, 'amount' => '1500'];
        $this->refused('over_left', fn () => RepairMoney::handBack($ticket, ['form_key' => $key, 'work_paisa' => 120000, 'amount' => '2100'], $this->by));
        $bill = RepairMoney::handBack($ticket, $data, $this->by);
        $this->assertSame($bill->getKey(), RepairMoney::handBack($ticket, $data, $this->by)->getKey());
        $this->assertSame(['delivered', 'given', 'delivered'], [$ticket->refresh()->state, $ticket->step, $ticket->operation->refresh()->status]);
        $this->assertSame([2500, 2000, 500], $this->sums($ticket));
        $this->assertSame([50000, 250000, 200000, 9, 80000], [$this->balance('1100', $party), $this->income(), $this->balance('1010'), $this->onHand(), $this->balance('5010')]);
        $this->assertSame(['মেরামতের মজুরি', 'ডিসপ্লে A১২', 'আঠা'], SalesBook::lines($bill->voucher, 'item')->pluck('description')->all());
        // The common page of dues knows it.
        $this->assertSame([50000], array_column(SalesBook::openSales((string) $this->shop->getKey(), $party), 'open'));
        $this->refused('not_ready', fn () => $this->give($ticket));
        RepairMoney::take($ticket, ['form_key' => (string) Str::uuid(), 'amount' => '500'], $this->by);
        $this->assertSame([2500, 2500, 0], $this->sums($ticket));

        // The report is the ledger.
        foreach (['day', 'worker', 'fault'] as $by) {
            $sums = RepairReport::report($this->shop, $this->period(), $by, true)['sums'];
            $this->assertSame([1, 1, 0, 1, $this->income(), $this->balance('5010'), 170000], array_values($sums), $by);
        }

        $this->assertArrayNotHasKey('cost', RepairReport::report($this->shop, $this->period(), 'day', false)['sums']);
    }

    public function test_handed_back_by_mistake_taken_back_here_or_on_a_common_page(): void
    {
        $ticket = $this->withParts();
        $bill = $this->give($ticket, ['work_paisa' => 120000, 'amount' => '2000']);
        SalesService::reverseSale($bill->voucher, 'ভুল হয়েছে', $this->by);
        $this->assertSame([RepairBill::REVERSED, 'ready', 'ready', null], [$bill->refresh()->state, $ticket->refresh()->state, $ticket->step, $ticket->warranty_until]);
        $this->assertSame([0, 10, 250000], [$this->income(), $this->onHand(), RepairMoney::figures($ticket)['free']]);
        $this->assertSame([2500, 2500, 0], $this->sums($ticket));

        $again = $this->give($ticket, ['work_paisa' => 120000]);
        $this->assertSame([2500, 2500, 0], $this->sums($ticket));
        $this->refused('reason', fn () => RepairMoney::undo($again, ' ', $this->by));
        RepairMoney::undo($again, 'অন্য লোককে দেওয়া', $this->by);
        $this->refused('reversed', fn () => RepairMoney::undo($again->refresh(), 'অন্য লোককে দেওয়া', $this->by));
        $this->assertSame(['ready', 0], [$ticket->refresh()->state, $this->income()]);
        // One step back works from there as before.
        Steps::back($ticket);
        $this->assertSame('fixing', $ticket->step);
    }

    public function test_not_repaired_goes_back_with_or_without_a_fee(): void
    {
        $party = (string) $this->rahim->getKey();
        $ticket = $this->steps($this->ticket(['amount' => '500']), 1);
        Steps::fail($ticket, 'বোর্ড নষ্ট', $this->by);
        $this->assertSame([0, 500, 0], $this->sums($ticket));
        $this->refused('state', fn () => RepairMoney::take($ticket, ['form_key' => (string) Str::uuid(), 'amount' => '10'], $this->by));
        $this->give($ticket, ['work_paisa' => 10000, 'rest' => 'back']);
        $this->assertSame(['delivered', null], [$ticket->refresh()->state, $ticket->warranty_until]);
        $this->assertSame([10000, 10000, 0], [$this->income(), $this->balance('1010'), $this->balance('1100', $party)]);
        // The money that came in cannot be taken off a second time.
        $paid = RepairMoney::own([(string) $ticket->getKey()])->first();

        try {
            SalesService::reverseCollection($paid, 'ভুল', $this->by);
            $this->fail('given back twice');
        } catch (VoucherException) {
            $this->assertSame(Voucher::POSTED, $paid->refresh()->status);
        }

        // Without a fee there is no bill at all; the rest is kept, and that is taken back.
        $two = $this->steps($this->ticket(['amount' => '300']), 1);
        Steps::fail($two, 'গ্রাহক চাননি', $this->by);
        $this->assertNull($this->give($two, ['rest' => 'keep'])->voucher_id);
        $this->assertSame([40000, 0], [$this->income(), RepairMoney::figures($two)['over']]);
        Vouchers::reverse(Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'income')->sole(), 'ভুল হয়েছে', $this->by);
        $this->assertSame([10000, 30000], [$this->income(), RepairMoney::figures($two)['over']]);
        RepairMoney::giveBack($two, 30000, null, $this->by);
        $this->refused('nothing_left', fn () => RepairMoney::giveBack($two, 100, null, $this->by));
        $this->assertSame([0, 10000], [$this->balance('1100', $party), $this->balance('1010')]);

        $sums = RepairReport::report($this->shop, $this->period(), 'day', true)['sums'];
        $this->assertSame([2, 0, 2, 2, 10000], array_slice(array_values($sums), 0, 5));
    }

    public function test_called_off_and_more_money_than_the_bill(): void
    {
        $ticket = $this->ticket(['amount' => '700']);
        $this->refused('reason', fn () => Tickets::cancel($ticket, ['reason' => ''], $this->by));
        Tickets::cancel($ticket, ['reason' => 'ভুল করে লেখা', 'rest' => 'later'], $this->by);
        $this->assertSame(['cancelled', 70000, 0], [$ticket->state, RepairMoney::figures($ticket)['over'], $this->income()]);
        $this->refused('state', fn () => Steps::step($ticket, 'taken', $this->by));
        RepairMoney::giveBack($ticket, 70000, null, $this->by);
        $this->assertSame(0, $this->balance('1010'));

        $cheap = $this->steps($this->ticket(['price_paisa' => 100000, 'amount' => '1000']), 3);
        $this->give($cheap, ['work_paisa' => 60000, 'rest' => 'back']);
        $this->assertSame([600, 600, 0], $this->sums($cheap));
        $this->assertSame([60000, 60000], [$this->balance('1010'), $this->income()]);
    }

    public function test_the_credit_limit_and_the_discount_limit_hold(): void
    {
        $this->rahim->forceFill(['credit_limit_paisa' => 10000])->save();
        $ticket = $this->readyTicket();

        try {
            $this->give($ticket, ['work_paisa' => 200000]);
            $this->fail('over the limit');
        } catch (SalesException $e) {
            $this->assertSame('override_reason', $e->field);
        }

        $this->assertSame(['ready', 0], [$ticket->refresh()->state, $ticket->bills()->count()]);
        $this->give($ticket, ['work_paisa' => 200000, 'amount' => '1900']);
        $this->assertSame([2000, 1900, 100], $this->sums($ticket));

        $two = $this->readyTicket();
        $helper = $this->only(['commerce.phone_shop.repair.create']);
        $this->expectException(SalesException::class);
        RepairMoney::handBack($two, ['form_key' => (string) Str::uuid(), 'work_paisa' => 200000, 'discount_type' => 'percent', 'discount_value' => '90'], (string) $helper->getKey());
    }

    public function test_vat_is_in_the_plan_as_in_the_bill_and_goods_can_come_back_on_the_common_page(): void
    {
        $rate = VatRate::query()->forceCreate(['business_id' => $this->shop->getKey(), 'name' => '১৫%', 'percent' => 15, 'kind' => 'standard', 'active' => true]);
        $this->shop->forceFill(['settings' => ['vat' => ['enabled' => true, 'registration' => 'registered', 'default_rate_id' => (string) $rate->getKey(), 'prices_include_vat' => false]] + (array) $this->shop->fresh()->settings])->save();
        $ticket = $this->withParts();
        $plan = RepairMoney::proposal($ticket);
        $this->assertGreaterThan(0, $plan['vat']);
        $bill = $this->give($ticket, ['work_paisa' => $plan['work']]);
        $this->assertSame($plan['total'], RepairMoney::figures($ticket)['total']);
        $this->assertSame($this->income(), RepairReport::report($this->shop, $this->period(), 'day', true)['sums']['income']);

        // The display comes back.
        $line = SalesBook::lines($bill->voucher, 'item')->firstWhere('item_id', $this->display->getKey());
        SalesService::createReturn($this->shop, $bill->voucher, ['voucher_date' => '2026-12-26', 'return_reason' => 'ডিসপ্লে ভাঙা ছিল', 'lines' => [(string) $line->id => ['qty' => '1']]], $this->by);
        $sums = RepairReport::report($this->shop, $this->period(), 'day', true)['sums'];
        $this->assertSame([$this->income(), 0, 0, 10], [$sums['income'], $sums['cost'], $this->balance('5010'), $this->onHand()]);
        $this->assertSame($plan['total'] - 138000, RepairMoney::figures($ticket)['total']);
    }

    public function test_money_kept_or_given_back_and_the_bill_undone_in_any_order(): void
    {
        foreach (['back', 'keep'] as $rest) {
            $income = $this->income();
            $cash = $this->balance('1010');
            $ticket = $this->ticket(['price_paisa' => 200000, 'amount' => '1500', 'account_id' => $this->cash]);
            \App\Modules\Repairs\Support\Steps::fail($ticket, 'পার্টস নেই', $this->by);
            $bill = $this->give($ticket, ['work_paisa' => 30000, 'rest' => $rest]);
            $this->assertSame([$income + ($rest === 'keep' ? 150000 : 30000), $cash + ($rest === 'keep' ? 150000 : 30000)], [$this->income(), $this->balance('1010')]);
            $this->assertSame(0, $this->balance('1100', (string) $this->rahim->getKey()));
            // The bill goes first: ৳300 wait for the ticket, what went back or was kept is not there a second time.
            RepairMoney::undo($bill, 'ভুলে লেখা হয়েছিল', $this->by);
            $this->assertSame(30000, RepairMoney::figures($ticket->refresh())['free']);
            $this->assertSame(-30000, $this->balance('1100', (string) $this->rahim->getKey()));
            $paper = \App\Models\Voucher::query()->whereIn('voucher_type', ['advance_back', 'income'])->where('status', 'posted')->latest('created_at')->orderByDesc('id')->first();
            \App\Modules\Vouchers\Support\Vouchers::reverse($paper, 'ভুলে লেখা হয়েছিল', $this->by);
            $this->assertSame(150000, RepairMoney::figures($ticket->refresh())['free']);
            $this->assertSame([$income, -150000], [$this->income(), $this->balance('1100', (string) $this->rahim->getKey())]);
            $this->give($ticket, ['work_paisa' => 30000, 'rest' => 'back']);
            $this->assertSame([$income + 30000, 0], [$this->income(), $this->balance('1100', (string) $this->rahim->getKey())]);
        }
    }

    public function test_a_part_without_a_price_has_to_get_one(): void
    {
        $ticket = $this->steps($this->ticket(['price_paisa' => 50000]), 2);
        $part = Parts::add($ticket, ['name' => 'চার্জিং পোর্ট', 'qty' => '1'], $this->by);
        $this->steps($ticket, 1);
        $this->refused('part_rate', fn () => $this->give($ticket, ['work_paisa' => 10000]));
        $this->give($ticket, ['work_paisa' => 10000, 'rates' => [(string) $part->getKey() => 40000]]);
        $this->assertSame([[500, 0, 500], 40000], [$this->sums($ticket), $part->refresh()->rate_paisa]);
    }
}
