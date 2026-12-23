<?php

namespace App\Modules\SalonBills\Tests;

use App\Models\User;
use App\Models\Voucher;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Pos\Support\PosOutlets;
use App\Modules\Pos\Support\PosSale;
use App\Modules\Pos\Support\PosShiftReport;
use App\Modules\Pos\Support\PosShifts;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesService;
use App\Modules\SalonBills\Models\SalonBill;
use App\Modules\SalonBills\Models\SalonBillLine;
use App\Modules\SalonBills\Support\BillException;
use App\Modules\SalonBills\Support\Bills;
use App\Modules\SalonPackages\Support\Cards;
use App\Modules\SalonPackages\Support\Packages;
use App\Modules\SalonServices\Database\Seeders\SalonDemoSeeder;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M42.03 Bills of a salon: price, staff, goods, discount, due, undoing, what others read. Added by hand (batch 26). */
class SalonBillTest extends TestCase
{
    use BillSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBills();
    }

    public function test_a_walk_in_pays_for_two_services_and_a_shampoo(): void
    {
        $bill = $this->bill([['service_id' => $this->haircut->getKey(), 'staff_id' => $this->shirin->getKey()], ['service_id' => $this->facial->getKey(), 'staff_id' => $this->mitu->getKey()]], [
            'customer_name' => 'রিনা', 'goods' => [['item_id' => $this->shampoo->getKey(), 'qty' => '2', 'staff_id' => $this->shirin->getKey()]],
        ]);

        $this->assertSame(170000, $bill->total_paisa);
        $this->assertNull($bill->party_id);
        $this->assertSame('রিনা', $bill->customerLabel());
        $this->assertSame('SL', substr($bill->number(), 0, 2));
        $this->assertSame([20000, 100000, 50000], $bill->lines->pluck('net_paisa')->all());
        $this->assertSame([(string) $this->shirin->getKey(), (string) $this->mitu->getKey(), (string) $this->shirin->getKey()], $bill->lines->pluck('staff_id')->all());
        $this->assertSame(170000, $this->balance('1010'));
        $this->assertSame(-120000, $this->balance('4010'));
        $this->assertSame(-50000, $this->balance('4020'));
        $this->assertSame(30000, $this->balance('5010'));
        $this->assertSame('8.000', (string) DB::table('stock_balances')->where('item_id', $this->shampoo->getKey())->value('qty_base'));
    }

    public function test_the_same_form_sent_twice_is_one_bill(): void
    {
        $key = (string) Str::uuid();
        $one = $this->bill([['service_id' => $this->haircut->getKey()]], ['form_key' => $key]);
        $two = $this->bill([['service_id' => $this->haircut->getKey()]], ['form_key' => $key]);

        $this->assertSame($one->getKey(), $two->getKey());
        $this->assertSame(1, Voucher::query()->where('voucher_type', 'sale')->count());
    }

    public function test_a_lower_price_is_a_discount_within_the_right_and_a_higher_one_only_from(): void
    {
        $bill = $this->bill([['service_id' => $this->facial->getKey(), 'price' => '900']], ['bill_discount_type' => 'percent', 'bill_discount_value' => '10']);
        $this->assertSame([81000, 19000, 100000, 81000], [$bill->total_paisa, $bill->discount_paisa, $bill->lines[0]->price_paisa, $bill->lines[0]->net_paisa]);

        // Data entry may give 5% at most (or what the role has): half the price is refused by the sale itself.
        $clerk = $this->asSalonStaff('data_entry');
        try {
            Bills::create($this->salon, ['form_key' => (string) Str::uuid(), 'services' => [['service_id' => (string) $this->facial->getKey(), 'price' => '100']], 'payments' => [['account_id' => $this->cash]], 'auto_pay' => true], (string) $clerk->getKey());
            $this->fail('A discount over the limit went through.');
        } catch (SalesException $e) {
            $this->assertSame('discount_over_limit', $e->reason);
        }
        $this->asSalonOwner();

        try {
            $this->bill([['service_id' => $this->facial->getKey(), 'price' => '1500']]);
            $this->fail('A price over the list went through.');
        } catch (BillException $e) {
            $this->assertSame('price_over', $e->reason);
        }

        $open = $this->service('চুলে রং', 'hair', 90, 150000, ['price_from' => true]);
        $this->assertSame(250000, $this->bill([['service_id' => $open->getKey(), 'price' => '2500']])->total_paisa);
        $bare = $this->service('মেহেদি', 'henna', 30, null);
        $this->assertSame(30000, $this->bill([['service_id' => $bare->getKey(), 'price' => '300']])->total_paisa);
        $this->expectExceptionObject(new BillException('price_needed'));
        $this->bill([['service_id' => $bare->getKey()]]);
    }

    public function test_change_and_due_and_nothing_without_a_name_on_account(): void
    {
        $bill = $this->bill([['service_id' => $this->haircut->getKey()]], ['auto_pay' => false, 'payments' => [['account_id' => $this->cash, 'amount' => '500']]]);
        $this->assertSame([50000, 30000], [$bill->tendered_paisa, $bill->change_paisa]);
        $this->assertSame(20000, $this->balance('1010'));

        $this->bill([['service_id' => $this->facial->getKey()]], ['party_id' => (string) $this->salma->getKey(), 'auto_pay' => false, 'payments' => [['account_id' => $this->cash, 'amount' => '400']]]);
        $this->assertSame(60000, $this->balance('1100', (string) $this->salma->getKey()));

        try {
            $this->bill([['service_id' => $this->facial->getKey()]], ['customer_name' => 'রিনা', 'auto_pay' => false, 'payments' => []]);
            $this->fail('Somebody without an account got credit.');
        } catch (SalesException $e) {
            $this->assertSame('buyer_needed', $e->reason);
        }
    }

    public function test_undoing_from_here_or_from_the_sale_takes_the_bill_with_it(): void
    {
        $bill = $this->bill([['service_id' => $this->haircut->getKey()]], ['goods' => [['item_id' => $this->shampoo->getKey(), 'qty' => '1']]]);
        Bills::reverse($bill, 'ভুল গ্রাহকের নামে লেখা', $this->userId);
        $this->assertSame(SalonBill::REVERSED, $bill->refresh()->state);
        $this->assertSame(0, $this->balance('1010'));
        $this->assertSame('10.000', (string) DB::table('stock_balances')->where('item_id', $this->shampoo->getKey())->value('qty_base'));

        $other = $this->bill([['service_id' => $this->haircut->getKey()]]);
        SalesService::reverseSale($other->voucher, 'বিক্রির পাতা থেকে বাতিল', $this->userId);
        $this->assertFalse($other->refresh()->stands());

        $third = $this->bill([['service_id' => $this->haircut->getKey()]]);
        Vouchers::reverse($third->voucher, 'ভাউচারের পাতা থেকে বাতিল', $this->userId);
        $this->assertFalse($third->refresh()->stands());
        $this->assertCount(0, Bills::serviceLines($this->salon, '2026-12-01', '2026-12-31'));

        $this->expectExceptionObject(new BillException('reversed'));
        Bills::reverse($bill, 'আবার বাতিল করার চেষ্টা', $this->userId);
    }

    public function test_the_lines_others_read_know_what_was_given_back(): void
    {
        $bill = $this->bill([['service_id' => $this->haircut->getKey(), 'staff_id' => $this->shirin->getKey()], ['service_id' => $this->facial->getKey(), 'staff_id' => $this->mitu->getKey()]], ['party_id' => (string) $this->salma->getKey()]);
        $lines = Bills::serviceLines($this->salon, '2026-12-22', '2026-12-22');
        $this->assertSame([20000, 100000], $lines->pluck('net_paisa')->all());
        $this->assertSame(['2026-12-22', $bill->number()], [$lines[0]->day, $lines[0]->number]);
        $this->assertCount(1, Bills::serviceLines($this->salon, '2026-12-01', '2026-12-31', (string) $this->mitu->getKey()));
        $this->assertCount(0, Bills::serviceLines($this->salon, '2026-12-23', '2026-12-31'));
        $this->assertSame([$bill->getKey()], Bills::forParty($this->salon, (string) $this->salma->getKey())->modelKeys());

        $first = $bill->lines[0]->voucher_line_id;
        SalesService::createReturn($this->salon, $bill->voucher, ['voucher_date' => '2026-12-22', 'return_reason' => 'কাজ পছন্দ হয়নি', 'lines' => [$first => ['qty' => '1']], 'refunds' => [['account_id' => $this->cash, 'amount' => '200']]], $this->userId);
        $this->assertSame([100000], Bills::serviceLines($this->salon, '2026-12-22', '2026-12-22')->pluck('net_paisa')->all());
    }

    public function test_a_sale_of_the_plain_counter_gets_its_staff_later(): void
    {
        $outlet = PosOutlets::ensureDefault($this->salon, $this->userId);
        $sale = PosSale::create($this->salon, $outlet, ['party_id' => null, 'items' => [
            ['item_id' => (string) $this->haircut->item_id, 'unit_id' => (string) $this->haircut->item->base_unit_id, 'qty' => '1', 'rate' => '200'],
            ['item_id' => (string) $this->shampoo->getKey(), 'unit_id' => (string) $this->shampoo->base_unit_id, 'qty' => '1', 'rate' => '250'],
        ], 'payments' => [['account_id' => $this->cash, 'amount' => '450']]], $this->userId)['voucher'];

        $this->assertSame([$sale->getKey()], Bills::withoutBill($this->salon)->pluck('id')->all());
        $this->get(route('panel.salon_bills.index'))->assertOk()->assertSee(route('panel.salon_bills.staff.index'));
        $line = $sale->lines()->where('item_id', $this->haircut->item_id)->first();
        $this->get(route('panel.salon_bills.staff.index'))->assertOk()->assertSee('চুল কাটা');
        $this->post(route('panel.salon_bills.staff.adopt', $sale), ['staff' => [$line->id => '']])->assertSessionHas('error');
        $this->post(route('panel.salon_bills.staff.adopt', $sale), ['staff' => [$line->id => (string) $this->shirin->getKey()]])->assertRedirect()->assertSessionHas('success');

        $bill = SalonBill::query()->sole();
        $this->assertSame([SalonBill::POS, 45000], [$bill->source, $bill->total_paisa]);
        $this->assertSame([[SalonBillLine::SERVICE, (string) $this->shirin->getKey(), 20000], [SalonBillLine::GOODS, null, 25000]], $bill->lines->map(fn ($l) => [$l->kind, $l->staff_id, $l->net_paisa])->all());
        $this->assertSame(0, Bills::withoutBill($this->salon)->count());

        // A name left out, then written, then changed.
        $open = $this->bill([['service_id' => $this->facial->getKey()]])->lines[0];
        $this->assertSame(1, Bills::withoutStaff($this->salon)->count());
        $this->post(route('panel.salon_bills.staff.line', $open), ['staff_id' => (string) $this->mitu->getKey()])->assertSessionHas('success');
        $this->assertSame((string) $this->mitu->getKey(), $open->refresh()->staff_id);
        $this->assertDatabaseHas('audit_logs', ['event' => 'service.salon.bill.staff']);
    }

    public function test_vat_on_top_of_the_price_is_no_income_of_the_line(): void
    {
        $this->vatOn(false);
        $bill = $this->bill([['service_id' => $this->facial->getKey()]]);
        $this->assertSame([115000, 100000, 15000], [$bill->total_paisa, $bill->lines[0]->net_paisa, $bill->vat_paisa]);
    }

    public function test_the_demo_salon_agrees_with_its_books_and_is_exported(): void
    {
        $line = $this->soldPackage()->lines[0];
        $card = $this->soldCard();
        $this->bill([['package_line_id' => $line->getKey()]], ['party_id' => (string) $this->salma->getKey()]);
        Cards::cancel($card, ['back' => '0', 'reason' => 'চলে যাচ্ছেন'], $this->userId);
        $sets = collect(ExportSets::business($this->salon)['sets'])->keyBy('table');

        foreach (['salon_bills', 'salon_bill_lines', 'salon_plans', 'salon_plan_services', 'salon_packages', 'salon_package_lines', 'salon_package_uses', 'salon_cards', 'salon_card_terms', 'salon_plan_events'] as $table) {
            $this->assertGreaterThan(0, ExportSets::count($sets[$table]), $table);
        }

        $user = User::factory()->create();
        $user->forceFill(['mobile' => '+8801711000001'])->save();
        $this->seed(SalonDemoSeeder::class);
        $this->seed(SalonDemoSeeder::class);
        $demo = SalonDemoSeeder::business();
        $this->assertSame(3, Bills::query($demo)->count());
        $this->assertSame(320000, Packages::owed($demo));
        $this->assertSame(320000, Packages::ledgerOwed($demo));
    }

    public function test_a_shift_does_not_count_a_use_of_a_package_as_due(): void
    {
        $outlet = PosOutlets::ensureDefault($this->salon, $this->userId);
        $shift = PosShifts::open($this->salon, $outlet, 0, null, $this->userId);
        $line = $this->soldPackage()->lines[0];
        $this->bill([['package_line_id' => $line->getKey()], ['service_id' => $this->haircut->getKey()]], ['party_id' => (string) $this->salma->getKey()]);
        $bills = PosShiftReport::for($shift, 0)['bills'];
        $this->assertSame([1, 100000, 20000, 0], [$bills['count'], $bills['total'], $bills['paid'], $bills['due']]);
        $sale = $this->voucherOf('sale');
        $this->get(route('panel.sales.show', $sale))->assertOk()->assertSee(route('panel.salon_bills.show', SalonBill::query()->sole()));
        foreach (['salon_package', 'salon_package_use'] as $type) {
            $this->get(route('panel.vouchers.show', $this->voucherOf($type)))->assertOk()->assertSee($type === 'salon_package' ? 'panel/salon_packages/' : 'panel/salon_bills/');
        }
    }

    public function test_a_look_at_the_total_writes_nothing(): void
    {
        $look = Bills::preview($this->salon, ['form_key' => (string) Str::uuid(), 'services' => [['service_id' => (string) $this->facial->getKey(), 'staff_id' => (string) $this->mitu->getKey()]], 'bill_discount_type' => 'amount', 'bill_discount_value' => '50'], $this->userId);
        $this->assertSame(95000, $look->total_paisa);
        $this->assertSame([0, 0], [SalonBill::query()->count(), Voucher::query()->where('voucher_type', 'sale')->count()]);
        // The number is not used up either.
        $this->assertStringEndsWith('0001', $this->bill([['service_id' => $this->haircut->getKey()]])->number());
    }
}
