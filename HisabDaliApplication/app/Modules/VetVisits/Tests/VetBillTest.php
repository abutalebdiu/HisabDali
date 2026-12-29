<?php

namespace App\Modules\VetVisits\Tests;

use App\Models\AuditLog;
use App\Models\Voucher;
use App\Modules\ExpiryWatch\Support\ExpiredSaleException;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\VetAnimals\Support\VetException;
use App\Modules\VetVisits\Models\VetBill;
use App\Modules\VetVisits\Models\VetVisit;
use App\Modules\VetVisits\Support\VisitBills;
use App\Modules\VetVisits\Support\Visits;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M78.02, M78.04 What a visit costs: the proposal by the fees, one ordinary sale, dues, taking back, medicine out of the stock. Added by hand (batch 45). */
class VetBillTest extends TestCase
{
    use RefreshDatabase;
    use VetSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpVet();
    }

    /** @param array<string, mixed> $more */
    private function bill(VetVisit $visit, array $more = []): VetBill
    {
        return VisitBills::write($visit, $more + ['form_key' => (string) Str::uuid(), 'fees' => [['kind' => 'clinic', 'qty' => '1', 'paisa' => 30000]], 'pay' => 'now'], $this->by());
    }

    private function refused(string $reason, callable $do): void
    {
        try {
            $do();
            $this->fail('not refused: '.$reason);
        } catch (VetException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('vet_visits.', $e->userMessage());
        }
    }

    public function test_the_fees_of_the_clinic_are_proposed_and_nothing_else(): void
    {
        $cow = $this->animal();
        $dog = $this->animal('রহিম মিয়া', ['species' => 'dog']);
        $none = VisitBills::proposal($this->visit($cow));
        $this->assertSame([['kind' => 'clinic', 'name' => __('vet_visits.lines.clinic'), 'qty' => '1', 'paisa' => null]], $none['fees']);

        $this->fee('clinic', 300);
        $this->fee('clinic', 500, ['species' => 'dog']);
        $this->fee('clinic', 350, ['starts_on' => '2027-01-20']);
        $this->fee('farm', 800);
        $this->fee('further', 100);
        $this->fee('further', 200, ['species' => 'dog']);
        $this->fee('way', 20);
        $this->fee('work', 1500, ['name' => 'অপারেশন']);
        $this->fee('work', 2500, ['name' => 'অপারেশন', 'species' => 'dog']);

        $this->assertSame(30000, VisitBills::proposal($this->visit($cow))['fees'][0]['paisa']);
        $plan = VisitBills::proposal($this->visit($dog));
        $this->assertSame(50000, $plan['fees'][0]['paisa']);
        $this->assertSame([['name' => 'অপারেশন', 'paisa' => 250000]], $plan['work']);

        $goat = $this->animal('রহিম মিয়া', ['species' => 'goat']);
        $farm = VisitBills::proposal($this->visit([$cow, $dog, $goat], ['place' => 'farm', 'km' => '12.5']));
        $this->assertSame([['farm', '1', 80000], ['further', '1', 20000], ['further', '1', 10000], ['way', '12.5', 2000]], array_map(fn ($f) => [$f['kind'], $f['qty'], $f['paisa']], $farm['fees']));
    }

    public function test_coming_again_within_the_days_of_the_clinic(): void
    {
        $this->fee('clinic', 300);
        $this->fee('again', 0);
        $cow = $this->animal();
        Visits::step($this->visit($cow, ['day' => '2027-01-06', 'done' => true]), 'done');
        $this->assertSame(['again', 0], [VisitBills::proposal($this->visit($cow))['fees'][0]['kind'], VisitBills::proposal($this->visit($cow))['fees'][0]['paisa']]);

        $other = $this->animal('করিম', ['species' => 'goat']);
        Visits::step($this->visit($other, ['day' => '2027-01-04', 'done' => true]), 'done');
        $this->assertSame('clinic', VisitBills::proposal($this->visit($other))['fees'][0]['kind']);
    }

    public function test_a_bill_is_one_ordinary_sale_with_its_own_income(): void
    {
        $visit = $this->visit($this->animal(), ['place' => 'farm', 'km' => '10']);
        $med = $this->medicine();
        $key = (string) Str::uuid();
        $data = ['form_key' => $key, 'fees' => [['kind' => 'farm', 'qty' => '1', 'paisa' => 80000], ['kind' => 'way', 'qty' => '10', 'paisa' => 2000], ['kind' => 'work', 'name' => 'ড্রেসিং', 'qty' => '1', 'paisa' => 15000], ['kind' => 'further', 'qty' => '1', 'paisa' => 0]],
            'goods' => [['item_id' => (string) $med->getKey(), 'qty' => '2', 'paisa' => null]], 'discount_type' => 'amount', 'discount_value' => '50', 'pay' => 'part', 'amount' => '500', 'account_id' => $this->till()];
        $bill = VisitBills::write($visit, $data, $this->by());

        // 800 + 200 + 150 + 200 - 50
        $this->assertSame(130000, (int) $bill->voucher->total_paisa);
        $this->assertSame('sale', $bill->voucher->voucher_type);
        $this->assertSame(['farm', 'goods', 'way', 'work'], $bill->lines()->pluck('kind')->sort()->values()->all());
        $this->assertSame(VetVisit::DONE, $visit->refresh()->state);
        $this->assertEqualsWithDelta(8.0, $this->inStore($med), 0.001);
        $this->assertSame(1300.0, $this->ledger('4990') + $this->ledger('4020'));
        $this->assertGreaterThan(1100.0, $this->ledger('4990'));
        $this->assertSame(-800.0, $this->ledger('1100'));
        $this->assertSame(-120.0, $this->ledger('5010'));
        $this->assertSame(['number' => (string) $bill->voucher->number, 'voucher_id' => (string) $bill->voucher_id, 'total' => 130000, 'paid' => 50000, 'open' => 80000], VisitBills::figures($this->clinic, [$visit])[(string) $visit->getKey()]);

        // The same form once more, and another one for the same visit.
        $this->assertTrue(VisitBills::write($visit, $data, $this->by())->is($bill));
        $this->refused('billed', fn () => $this->bill($visit));
        $this->refused('billed', fn () => Visits::cancel($visit));
        $this->refused('billed', fn () => Visits::free($visit));
        $this->refused('billed', fn () => Visits::step($visit, 'here'));

        // No word of the treatment and no name in the change log or in the paper of the sale.
        $this->assertStringNotContainsString('রহিম', json_encode(AuditLog::query()->where('event', 'like', 'health.vet.%')->get(['summary', 'changes', 'meta']), JSON_UNESCAPED_UNICODE));
        $this->assertSame('ভিজিট ১-এর বিল', $bill->voucher->notes);
    }

    public function test_what_is_owed_is_collected_and_returned_on_the_common_pages(): void
    {
        $visit = $this->visit($this->animal());
        $med = $this->medicine();
        $bill = $this->bill($visit, ['goods' => [['item_id' => (string) $med->getKey(), 'qty' => '3', 'paisa' => 10000]], 'pay' => 'due']);
        $this->assertSame(60000, VisitBills::figures($this->clinic, [$visit])[(string) $visit->getKey()]['open']);
        SalesService::createCollection($this->clinic, ['party_id' => (string) $visit->party_id, 'voucher_date' => '2027-01-12', 'payments' => [['account_id' => $this->till(), 'amount' => '250']]], $this->by());
        $line = SalesBook::lines($bill->voucher, 'item')->firstWhere('item_id', $med->getKey());
        SalesService::createReturn($this->clinic, $bill->voucher, ['voucher_date' => '2027-01-12', 'return_reason' => 'other', 'lines' => [(string) $line->getKey() => ['qty' => '1', 'stock_location_id' => (string) $line->stock_location_id]]], $this->by());
        $sum = VisitBills::figures($this->clinic, [$visit])[(string) $visit->getKey()];
        $this->assertSame([50000, 25000, 25000], [$sum['total'], $sum['paid'], $sum['open']]);
    }

    public function test_a_bill_taken_back_on_any_page_makes_the_visit_wait_again(): void
    {
        $visit = $this->visit($this->animal());
        $med = $this->medicine();
        $bill = $this->bill($visit, ['goods' => [['item_id' => (string) $med->getKey(), 'qty' => '2', 'paisa' => 10000]]]);
        $this->assertSame(0, VisitBills::waiting($this->clinic)->count());
        Vouchers::reverse($bill->voucher, 'ভুল লেখা হয়েছিল', $this->by());
        $this->assertFalse($bill->refresh()->stands);
        $this->assertSame(1, VisitBills::waiting($this->clinic)->count());
        $this->assertSame([], VisitBills::figures($this->clinic, [$visit]));
        $this->assertEqualsWithDelta(10.0, $this->inStore($med), 0.001);
        $this->assertSame(0.0, $this->ledger('4990'));
        $second = $this->bill($visit->refresh());
        $this->assertTrue(VisitBills::of($visit)->is($second));
    }

    public function test_medicine_out_of_date_never_goes_on_a_bill(): void
    {
        $med = $this->medicine('পুরোনো ওষুধ', 5, '2027-01-05');
        $visit = $this->visit($this->animal());

        try {
            $this->bill($visit, ['goods' => [['item_id' => (string) $med->getKey(), 'qty' => '1', 'paisa' => 10000]]]);
            $this->fail('sold out of date');
        } catch (ExpiredSaleException) {
            $this->assertSame(0, Voucher::query()->where('voucher_type', 'sale')->count());
        }

        // The page says so and keeps what was typed.
        $this->from(route('panel.vet_visits.bill', $visit))->post(route('panel.vet_visits.bill.store', $visit), ['form_key' => (string) Str::uuid(), 'pay' => 'now', 'goods' => [['item_id' => (string) $med->getKey(), 'qty' => '১']]])->assertRedirect(route('panel.vet_visits.bill', $visit))->assertSessionHas('error');
        $this->assertEqualsWithDelta(5.0, $this->inStore($med), 0.001);
        $this->assertNull(VisitBills::of($visit));
    }

    public function test_what_a_bill_refuses(): void
    {
        $visit = $this->visit($this->animal());
        $this->refused('nothing', fn () => $this->bill($visit, ['fees' => [['kind' => 'clinic', 'qty' => '1', 'paisa' => 0]]]));
        $this->refused('amount', fn () => $this->bill($visit, ['pay' => 'part', 'amount' => '0']));
        $this->refused('amount_over', fn () => $this->bill($visit, ['pay' => 'part', 'amount' => '301']));
        $this->refused('goods', fn () => $this->bill($visit, ['goods' => [['item_id' => (string) Str::uuid(), 'qty' => '1', 'paisa' => 100]]]));
        $this->refused('goods_price', fn () => $this->bill($visit, ['goods' => [['item_id' => (string) $this->medicine('দাম ছাড়া', 1, '2027-06-30', null)->getKey(), 'qty' => '1', 'paisa' => null]]]));
        $this->refused('bill_day', fn () => $this->bill($visit, ['day' => '2027-01-11']));
        $this->refused('later', fn () => $this->bill($this->visit($this->animal('করিম'), ['day' => '2027-01-15'])));
        $this->refused('state', fn () => $this->bill(Visits::cancel($this->visit($this->animal('সালাম')))));
        $this->assertSame(0, Voucher::query()->where('voucher_type', 'sale')->count());
        $this->assertSame(0, DB::table('vet_bills')->count());

        // Nothing is charged: closed without a bill, and not in the list that waits.
        Visits::free($visit);
        $this->assertSame([VetVisit::DONE, true], [$visit->refresh()->state, $visit->free]);
        $this->assertSame(0, VisitBills::waiting($this->clinic)->count());
    }
}
