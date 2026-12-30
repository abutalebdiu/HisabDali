<?php

namespace App\Modules\Purchases\Tests;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Stock\Models\ItemCost;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * M11.01 purchase, M11.02 supplier payment, M11.03 purchase return and
 * M11.04 stock-in, through the screens, checking the ledger and the stock.
 * Needs the Permissions rows of the batch 4 report (core.purchase.*).
 * Hand-written; not run in the build sandbox.
 */
class PurchaseTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private array $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        $this->owner = $this->signInOwner('retail');
        $this->business = $this->owner['business'];
        BusinessBooks::setUp($this->business);
    }

    private function kg(): string
    {
        return Unit::where('key', 'kg')->value('id');
    }

    private function item(string $name = 'ইউরিয়া সার', bool $stocked = true): Item
    {
        $item = new Item;
        $item->forceFill([
            'business_id' => $this->business->id, 'item_type' => $stocked ? 'goods' : 'service', 'name' => $name,
            'category_id' => ProductCategory::query()->value('id'), 'base_unit_id' => $this->kg(),
            'buy_price' => 27, 'sell_price' => 30, 'track_stock' => $stocked,
        ])->save();

        return $item;
    }

    private function supplier(string $name = 'জামাল হক', array $roles = ['supplier']): Party
    {
        $party = new Party(['name' => $name, 'mobile' => '+8801811000104']);
        $party->forceFill(['business_id' => $this->business->id, 'status' => Party::ACTIVE])->save();
        foreach ($roles as $role) {
            $party->roles()->create(['role_key' => $role]);
        }

        return $party;
    }

    private function home(): StockLocation
    {
        return Stores::ensureDefault($this->business);
    }

    private function account(string $code): string
    {
        return (string) Suppliers::accountId($this->business, $code);
    }

    /** Debit − credit on one account code (optionally for one party). */
    private function balance(string $code, ?string $partyId = null): int
    {
        $row = DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')
            ->where('ledger_lines.business_id', $this->business->id)->where('accounts.code', $code)
            ->when($partyId, fn ($q) => $q->where('ledger_lines.party_id', $partyId))
            ->selectRaw('COALESCE(SUM(debit), 0) AS d, COALESCE(SUM(credit), 0) AS c')->first();

        return (int) $row->d - (int) $row->c;
    }

    private function purchaseData(Item $item, array $extra = []): array
    {
        return array_replace_recursive([
            'voucher_date' => now()->toDateString(),
            'store_id' => $this->home()->id,
            'lines' => [['item_id' => $item->id, 'qty' => '১০০', 'unit_id' => $this->kg(), 'rate' => '28']],
            'pay_mode' => 'full',
            'payments' => [['account_id' => $this->account('1010')]],
        ], $extra);
    }

    private function lastPurchase(): Voucher
    {
        return Voucher::query()->ofType('purchase')->latest('created_at')->firstOrFail();
    }

    public function test_the_pages_open(): void
    {
        $this->get(route('panel.purchases.index'))->assertOk()->assertSee(__('purchases.title'));
        $this->get(route('panel.purchases.create'))->assertOk()->assertSee(__('purchases.items_heading'));
        $this->get(route('panel.supplier_payments.index'))->assertOk();
        $this->get(route('panel.supplier_payments.create'))->assertOk();
        $this->get(route('panel.purchases.returns'))->assertOk();
    }

    public function test_a_part_paid_purchase_posts_stock_cash_and_payable_and_moves_stock_in(): void
    {
        $urea = $this->item();
        $jamal = $this->supplier();

        $this->post(route('panel.purchases.store'), $this->purchaseData($urea, [
            'party_id' => $jamal->id, 'pay_mode' => 'part', 'payments' => [['account_id' => $this->account('1010'), 'amount' => '২০০০']],
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $purchase = $this->lastPurchase();
        $this->assertSame(280000, $purchase->total_paisa);
        $this->assertSame(200000, $purchase->paid_paisa);
        $this->assertSame(-200000, $this->balance('1010'));
        $this->assertSame(-80000, $this->balance('2010', $jamal->id));
        $this->assertSame(80000, Suppliers::owed($this->business, $jamal->id));

        $cost = ItemCost::withoutGlobalScope('business')->where('item_id', $urea->id)->firstOrFail();
        $this->assertEquals(100.0, (float) $cost->qty_on_hand);
        $this->assertSame(280000, (int) $cost->value_paisa);
    }

    public function test_discount_and_van_fare_added_to_cost_are_shared_over_the_lines(): void
    {
        $a = $this->item('চাল');
        $b = $this->item('ডাল');

        $this->post(route('panel.purchases.store'), [
            'voucher_date' => now()->toDateString(),
            'store_id' => $this->home()->id,
            'lines' => [
                ['item_id' => $a->id, 'qty' => '10', 'unit_id' => $this->kg(), 'rate' => '100'],
                ['item_id' => $b->id, 'qty' => '4', 'unit_id' => $this->kg(), 'rate' => '100'],
            ],
            'charges' => [['description' => 'ভ্যান ভাড়া', 'amount' => '34', 'paid_from_account_id' => $this->account('1010'), 'add_to_cost' => '1']],
            'pay_mode' => 'full',
            'payments' => [['account_id' => $this->account('1010')]],
        ])->assertSessionHasNoErrors();

        $value = fn (Item $i) => (int) ItemCost::withoutGlobalScope('business')->where('item_id', $i->id)->value('value_paisa');
        $this->assertSame(102429, $value($a));
        $this->assertSame(40971, $value($b));
        $this->assertSame(-143400, $this->balance('1010'));
    }

    public function test_due_without_a_supplier_is_refused(): void
    {
        $this->post(route('panel.purchases.store'), $this->purchaseData($this->item(), ['pay_mode' => 'none']))
            ->assertSessionHasErrors('party_id');

        $this->assertSame(0, Voucher::query()->count());
    }

    public function test_zero_rate_asks_first_and_saves_after_the_confirmation(): void
    {
        $data = $this->purchaseData($this->item(), ['lines' => [['rate' => '0']]]);

        $this->post(route('panel.purchases.store'), $data)->assertSessionHas('purchase_warnings');
        $this->assertSame(0, Voucher::query()->count());

        $this->post(route('panel.purchases.store'), $data + ['confirm_warnings' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(1, Voucher::query()->ofType('purchase')->count());
    }

    public function test_a_return_cannot_exceed_what_is_left_and_blocks_reversing_the_purchase(): void
    {
        $urea = $this->item();
        $jamal = $this->supplier();
        $this->post(route('panel.purchases.store'), $this->purchaseData($urea, ['party_id' => $jamal->id, 'pay_mode' => 'none']));
        $purchase = $this->lastPurchase();
        $line = $purchase->lines()->where('line_kind', VoucherLine::ITEM)->firstOrFail();

        $this->post(route('panel.purchases.return_store', $purchase), [
            'voucher_date' => now()->toDateString(), 'lines' => [$line->id => ['qty' => '120']], 'reason' => 'বস্তা ছেঁড়া',
        ])->assertSessionHasErrors();

        $this->post(route('panel.purchases.return_store', $purchase), [
            'voucher_date' => now()->toDateString(), 'lines' => [$line->id => ['qty' => '25']], 'reason' => 'বস্তা ছেঁড়া',
        ])->assertSessionHasNoErrors();

        // ৳2,800 owed, ৳700 back off the balance → ৳2,100.
        $this->assertSame(210000, Suppliers::owed($this->business, $jamal->id));

        $this->post(route('panel.purchases.reverse', $purchase), ['reason' => 'ভুল করে লেখা হয়েছিল'])
            ->assertSessionHasErrors('reason');
        $this->assertTrue($purchase->fresh()->isPosted());
    }

    public function test_supplier_payment_above_what_is_owed_asks_then_makes_an_advance(): void
    {
        $jamal = $this->supplier();
        $data = ['party_id' => $jamal->id, 'voucher_date' => now()->toDateString(), 'payments' => [['account_id' => $this->account('1010'), 'amount' => '500']]];

        $this->post(route('panel.supplier_payments.store'), $data)->assertSessionHas('advance_warning');
        $this->assertSame(0, Voucher::query()->count());

        $this->post(route('panel.supplier_payments.store'), $data + ['confirm_advance' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(-50000, Suppliers::owed($this->business, $jamal->id));
        $this->assertSame(50000, $this->balance('2010', $jamal->id));
    }

    public function test_set_off_is_limited_to_what_the_customer_owes(): void
    {
        $urea = $this->item();
        $jamal = $this->supplier('জামাল হক', ['supplier', 'customer']);
        $this->post(route('panel.purchases.store'), $this->purchaseData($urea, ['party_id' => $jamal->id, 'pay_mode' => 'none']));

        // Nothing owed to the business on 1100: a set-off is refused.
        $this->post(route('panel.supplier_payments.store'), [
            'party_id' => $jamal->id, 'voucher_date' => now()->toDateString(), 'setoff_amount' => '100',
        ])->assertSessionHasErrors('setoff_amount');
    }

    public function test_reversing_a_payment_puts_the_balance_back(): void
    {
        $urea = $this->item();
        $jamal = $this->supplier();
        $this->post(route('panel.purchases.store'), $this->purchaseData($urea, ['party_id' => $jamal->id, 'pay_mode' => 'none']));
        $this->post(route('panel.supplier_payments.store'), [
            'party_id' => $jamal->id, 'voucher_date' => now()->toDateString(), 'payments' => [['account_id' => $this->account('1010'), 'amount' => '2800']],
        ])->assertSessionHasNoErrors();

        $payment = Voucher::query()->ofType('supplier_payment')->firstOrFail();
        $this->assertSame(0, Suppliers::owed($this->business, $jamal->id));
        $this->assertSame($this->lastPurchase()->id, data_get($payment->meta, 'allocations.0.voucher_id'));

        $this->post(route('panel.supplier_payments.reverse', $payment), ['reason' => 'ভুল বিক্রেতাকে লেখা'])->assertSessionHasNoErrors();
        $this->assertSame(280000, Suppliers::owed($this->business, $jamal->id));
    }

    /** Batch 26: 1420 is a deposit that comes back, not a thing bought. */
    public function test_a_security_deposit_is_not_offered_as_a_thing_bought_and_an_old_one_can_still_be_corrected(): void
    {
        $this->partsOn($this->business, 'M33');
        $deposit = $this->account('1420');
        $asset = fn (string $account) => ['assets' => [['account_id' => $account, 'amount' => '৫০০০', 'description' => 'তাক']]];
        $this->get(route('panel.purchases.create'))->assertOk()->assertSee('value="'.$this->account('1400').'"', false)->assertDontSee('value="'.$deposit.'"', false);
        $this->post(route('panel.purchases.store'), $this->purchaseData($this->item(), $asset($deposit)))->assertSessionHasErrors('assets.0.account_id');
        $this->post(route('panel.purchases.store'), $this->purchaseData($this->item('কলম'), $asset($this->account('1400'))))->assertSessionHasNoErrors();
        $this->assertSame(500000, $this->balance('1400'));

        // One from before, on 1420: its page opens and it can be corrected without a change of the account.
        $item = $this->item('খাতা');
        $old = \App\Modules\Purchases\Support\PurchaseBook::purchase($this->business, array_replace($this->purchaseData($item), [
            'voucher_date' => now()->toDateString(), 'assets' => [['account_id' => $deposit, 'amount' => '5000', 'description' => 'দোকানের জামানত']],
            'lines' => [['item_id' => $item->id, 'qty' => '100', 'unit_id' => $this->kg(), 'rate' => '28']],
        ]), $this->owner['user']->id);
        $this->assertSame(500000, $this->balance('1420'));
        $this->get(route('panel.purchases.show', $old))->assertOk()->assertSee('জামানত');
        $this->get(route('panel.purchases.correct', $old))->assertOk()->assertSee('value="'.$deposit.'"', false);
        $this->post(route('panel.purchases.correct_store', $old), $this->purchaseData($item, $asset($deposit) + ['reason' => 'পরিমাণ ভুল লেখা হয়েছিল']))->assertSessionHasNoErrors();
        $this->assertSame(500000, $this->balance('1420'));
    }
}
