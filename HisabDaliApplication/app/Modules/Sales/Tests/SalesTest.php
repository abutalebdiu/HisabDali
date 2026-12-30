<?php

namespace App\Modules\Sales\Tests;

use App\Models\Business;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Models\ProductCategory;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Models\StockMovement;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * M12.01 sale, M12.02 collection, M12.03 return, M12.04 memo link,
 * M12.05 discount limits. Hand-written; not run in the build sandbox
 * (no vendor/). Needs the voucher engine of M13.12 (Agent A).
 */
class SalesTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private array $owner;

    private Item $item;

    private StockLocation $home;

    private string $cash;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        $this->owner = $this->signInOwner('retail');
        $this->business = $this->owner['business'];
        BusinessBooks::setUp($this->business);

        $this->home = Stores::ensureDefault($this->business);
        $this->item = $this->item('মসুর ডাল');
        // 100 kg at ৳80.00 a kg.
        OpeningStock::create($this->business, [[
            'item_id' => $this->item->id, 'store_id' => $this->home->id, 'qty' => '100', 'unit_id' => $this->unit('kg'), 'rate' => '80',
        ]], now()->toDateString(), userId: $this->owner['user']->id);
        $this->cash = (string) SalesBook::cashAccountId($this->business);
    }

    private function unit(string $key): string
    {
        return (string) Unit::where('key', $key)->value('id');
    }

    private function item(string $name): Item
    {
        $item = new Item;
        $item->forceFill([
            'business_id' => $this->business->id,
            'item_type' => 'goods',
            'name' => $name,
            'category_id' => ProductCategory::query()->value('id'),
            'base_unit_id' => $this->unit('kg'),
            'buy_price' => 80,
            'sell_price' => 110,
            'track_stock' => true,
            'status' => Item::ACTIVE,
        ])->save();

        return $item;
    }

    private function party(string $name = 'নাসির পাইকার'): Party
    {
        $party = new Party(['name' => $name]);
        $party->business_id = $this->business->id;
        $party->save();
        $party->roles()->create(['role_key' => 'customer']);

        return $party;
    }

    /** Debit − credit on one account code (with one party when given). */
    private function balance(string $code, ?string $partyId = null): int
    {
        $row = DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')
            ->where('ledger_lines.business_id', $this->business->id)->where('accounts.code', $code)
            ->when($partyId, fn ($q) => $q->where('ledger_lines.party_id', $partyId))
            ->selectRaw('COALESCE(SUM(debit), 0) AS d, COALESCE(SUM(credit), 0) AS c')->first();

        return (int) $row->d - (int) $row->c;
    }

    /** A sale form: 10 kg at ৳110, ৳50 off the bill, ৳500 received. */
    private function saleForm(array $over = []): array
    {
        return array_replace([
            'voucher_date' => now()->toDateString(),
            'party_id' => null,
            'items' => [[
                'item_id' => $this->item->id, 'stock_location_id' => $this->home->id, 'qty' => '10',
                'unit_id' => $this->unit('kg'), 'rate' => '110', 'discount_type' => 'amount', 'discount_value' => '',
            ]],
            'bill_discount_type' => 'amount',
            'bill_discount_value' => '50',
            'payments' => [['account_id' => $this->cash, 'amount' => '500']],
            'confirm_below_cost' => '1',
        ], $over);
    }

    private function lastSale(): Voucher
    {
        return Voucher::withoutGlobalScope('business')->where('voucher_type', 'sale')->latest('created_at')->firstOrFail();
    }

    public function test_a_credit_sale_posts_income_net_of_discount_cost_and_the_buyers_due(): void
    {
        $party = $this->party();
        $cashBefore = $this->balance('1010');

        $this->post(route('panel.sales.store'), $this->saleForm(['party_id' => $party->id]))
            ->assertSessionHasNoErrors()->assertRedirect();

        $sale = $this->lastSale();
        $this->assertSame(110000, $sale->subtotal_paisa);
        $this->assertSame(5000, $sale->discount_paisa);
        $this->assertSame(105000, $sale->total_paisa);
        $this->assertSame(50000, $sale->paid_paisa);
        $this->assertSame(55000, $sale->due_paisa);

        // Owner's rule: income is net of discount, no discount expense.
        $this->assertSame(-105000, $this->balance('4010'));
        $this->assertSame(80000, $this->balance('5010'));
        $this->assertSame(55000, $this->balance('1100', $party->id));
        $this->assertSame($cashBefore + 50000, $this->balance('1010'));

        $move = StockMovement::withoutGlobalScope('business')->where('source_id', $sale->id)->where('movement_type', 'sale_out')->firstOrFail();
        $this->assertEquals(-10, (float) $move->qty_base);
        $this->assertSame(-80000, (int) $move->total_cost_paisa);
    }

    public function test_a_due_without_a_buyer_is_refused(): void
    {
        $this->post(route('panel.sales.store'), $this->saleForm())
            ->assertSessionHasErrors(['party_id' => __('sales.errors.buyer_needed')]);

        $this->assertFalse(Voucher::withoutGlobalScope('business')->where('voucher_type', 'sale')->exists());
    }

    public function test_a_cash_buyer_who_pays_in_full_needs_no_party(): void
    {
        $this->post(route('panel.sales.store'), $this->saleForm(['payments' => [['account_id' => $this->cash, 'amount' => '1050']]]))
            ->assertSessionHasNoErrors();

        $this->assertNull($this->lastSale()->party_id);
        $this->assertSame(0, $this->lastSale()->due_paisa);
    }

    public function test_a_quick_added_buyer_gets_the_customer_role(): void
    {
        $this->post(route('panel.sales.store'), $this->saleForm(['new_party_name' => 'করিম মিয়া', 'new_party_village' => 'রামপুর']))
            ->assertSessionHasNoErrors();

        $party = Party::withoutGlobalScope('business')->where('name', 'করিম মিয়া')->firstOrFail();
        $this->assertSame($party->id, $this->lastSale()->party_id);
        $this->assertContains('customer', $party->load('roles')->roleKeys());
    }

    public function test_a_maund_line_with_42_kg_takes_that_much_from_stock(): void
    {
        $party = $this->party();
        $this->post(route('panel.sales.store'), $this->saleForm([
            'party_id' => $party->id,
            'bill_discount_value' => '',
            'items' => [[
                'item_id' => $this->item->id, 'stock_location_id' => $this->home->id, 'qty' => '2',
                'unit_id' => $this->unit('maund'), 'kg_per_maund' => '42', 'rate' => '4000',
            ]],
        ]))->assertSessionHasNoErrors();

        $line = SalesBook::lines($this->lastSale(), 'item')->first();
        $this->assertEquals(84, (float) $line->qty_base);
        $this->assertSame(800000, (int) $line->amount_paisa);
    }

    public function test_data_entry_cannot_give_more_than_the_owners_limit(): void
    {
        $party = $this->party();
        $this->signInStaff($this->business, 'data_entry');

        // Default limit for data entry is 5%: ৳100 off ৳1,100 is 9.09%.
        $this->post(route('panel.sales.store'), $this->saleForm(['party_id' => $party->id, 'bill_discount_value' => '100']))
            ->assertSessionHasErrors('bill_discount_value');

        // 5% of ৳1,100 is ৳55; ৳50 passes.
        $this->post(route('panel.sales.store'), $this->saleForm(['party_id' => $party->id, 'bill_discount_value' => '50']))
            ->assertSessionHasNoErrors();
    }

    public function test_the_owner_sets_the_limits_and_others_cannot(): void
    {
        $role = \App\Models\Role::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('key', 'data_entry')->firstOrFail();

        $this->put(route('panel.sales.settings_update'), ['limits' => ['data_entry' => '12.5'], 'memo_footer' => 'আবার আসবেন', 'memo_show_total_due' => '1'])
            ->assertSessionHasNoErrors()->assertRedirect(route('panel.sales.settings'));

        $settings = $this->business->fresh()->settings;
        $this->assertEquals(12.5, $settings['discount_limits']['data_entry']);
        $this->assertSame('আবার আসবেন', $settings['memo_footer']);
        $this->assertNotNull($role);

        $this->signInStaff($this->business, 'manager');
        $this->get(route('panel.sales.settings'))->assertForbidden();
    }

    public function test_a_collection_lowers_the_due_and_pays_the_oldest_sale_first(): void
    {
        $party = $this->party();
        $this->post(route('panel.sales.store'), $this->saleForm(['party_id' => $party->id]))->assertSessionHasNoErrors();
        $first = $this->lastSale();
        $this->travel(1)->minutes();
        $this->post(route('panel.sales.store'), $this->saleForm(['party_id' => $party->id]))->assertSessionHasNoErrors();

        $this->post(route('panel.collections.store'), [
            'party_id' => $party->id, 'voucher_date' => now()->toDateString(),
            'payments' => [['account_id' => $this->cash, 'amount' => '600']],
        ])->assertSessionHasNoErrors();

        $collection = Voucher::withoutGlobalScope('business')->where('voucher_type', 'collection')->firstOrFail();
        $this->assertSame(110000 - 60000, $this->balance('1100', $party->id));
        $allocations = $collection->meta['allocations'];
        $this->assertSame($first->id, $allocations[0]['voucher_id']);
        $this->assertSame(55000, $allocations[0]['amount_paisa']);
        $this->assertSame(5000, $allocations[1]['amount_paisa']);
    }

    public function test_more_than_the_due_asks_first(): void
    {
        $party = $this->party();

        $this->post(route('panel.collections.store'), [
            'party_id' => $party->id, 'voucher_date' => now()->toDateString(),
            'payments' => [['account_id' => $this->cash, 'amount' => '300']],
        ])->assertSessionHas('over_due');
        $this->assertFalse(Voucher::withoutGlobalScope('business')->where('voucher_type', 'collection')->exists());

        $this->post(route('panel.collections.store'), [
            'party_id' => $party->id, 'voucher_date' => now()->toDateString(),
            'payments' => [['account_id' => $this->cash, 'amount' => '300']], 'confirm_over_due' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertSame(-30000, $this->balance('1100', $party->id));
    }

    public function test_a_return_takes_goods_back_at_the_sales_cost_and_not_more_than_sold(): void
    {
        $party = $this->party();
        $this->post(route('panel.sales.store'), $this->saleForm(['party_id' => $party->id]))->assertSessionHasNoErrors();
        $sale = $this->lastSale();
        $line = SalesBook::lines($sale, 'item')->first();

        $this->post(route('panel.sales.return_store', $sale), [
            'voucher_date' => now()->toDateString(), 'return_reason' => 'বস্তা ভেজা',
            'lines' => [$line->id => ['qty' => '11', 'stock_location_id' => $this->home->id]],
        ])->assertSessionHasErrors();

        $this->post(route('panel.sales.return_store', $sale), [
            'voucher_date' => now()->toDateString(), 'return_reason' => 'বস্তা ভেজা',
            'lines' => [$line->id => ['qty' => '4', 'stock_location_id' => $this->home->id]],
        ])->assertSessionHasNoErrors();

        $return = Voucher::withoutGlobalScope('business')->where('voucher_type', 'sale_return')->firstOrFail();
        // 4 of 10 kg of a ৳1,050 net line: ৳420.00, all off the due (no refund).
        $this->assertSame(42000, $return->total_paisa);
        $this->assertSame(42000, $this->balance('4900'));
        $this->assertSame(55000 - 42000, $this->balance('1100', $party->id));
        $this->assertSame(80000 - 32000, $this->balance('5010'));

        $in = StockMovement::withoutGlobalScope('business')->where('source_id', $return->id)->where('movement_type', 'sale_return_in')->firstOrFail();
        $this->assertEquals(4, (float) $in->qty_base);
        $this->assertSame(32000, (int) $in->total_cost_paisa);

        // A sale with a posted return cannot be reversed (MSG-M12.01-11).
        $this->post(route('panel.sales.reverse', $sale), ['reason' => 'ভুল ক্রেতার নামে লেখা'])->assertSessionHas('error');
        $this->assertSame('posted', $sale->fresh()->status);

        // Reverse the return, then the sale: everything is back.
        $this->post(route('panel.sale_returns.reverse', $return), ['reason' => 'ফেরতটি ভুলে লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->post(route('panel.sales.reverse', $sale), ['reason' => 'ভুল ক্রেতার নামে লেখা'])->assertSessionHasNoErrors();
        $this->assertSame('reversed', $sale->fresh()->status);
        $this->assertSame(0, $this->balance('1100', $party->id));
        $this->assertSame(0, $this->balance('5010'));
    }

    public function test_a_shared_memo_opens_only_with_a_valid_signature(): void
    {
        $this->post(route('panel.sales.store'), $this->saleForm(['payments' => [['account_id' => $this->cash, 'amount' => '1050']]]))->assertSessionHasNoErrors();
        $sale = $this->lastSale();

        $this->get(route('panel.sales.memo', ['voucher' => $sale, 'size' => 'a4']))->assertOk()->assertSee('বিক্রির মেমো')->assertSee($sale->number);

        $response = $this->post(route('panel.sales.memo_link', $sale))->assertSessionHas('memo_link');
        $link = session('memo_link');

        auth()->logout();
        $this->get($link)->assertOk()->assertSee($this->business->name)->assertDontSee('৮০০.০০'); // no cost on the memo
        $this->get(route('sales.memo_public', ['voucher' => $sale->id]))->assertForbidden();
        $this->get($link.'x')->assertForbidden();
        unset($response);
    }

    /** Batch 49 (M31.03): switching sales off later takes its pages away, not a figure out of the books. */
    public function test_a_sale_stays_in_the_books_when_sales_are_switched_off_later(): void
    {
        $this->post(route('panel.sales.store'), $this->saleForm(['party_id' => $this->party()->id]))->assertSessionHasNoErrors();
        $sale = Voucher::query()->where('voucher_type', 'sale')->sole();
        \App\Models\BusinessModule::query()->where('business_id', $this->business->id)->whereIn('module', ['M12', 'M14'])->update(['enabled' => false]);
        \App\Modules\Reports\Support\ModuleSwitch::flush();

        // Batch 51: a new one is shut, the old papers stay open.
        $this->get(route('panel.sales.create'))->assertRedirect(route('panel.home'));
        $this->get(route('panel.sales.index'))->assertOk()->assertSee($sale->number);
        $this->get(route('panel.vouchers.index'))->assertOk()->assertSee($sale->number);
        $this->get(route('panel.vouchers.show', $sale))->assertOk()->assertSee($sale->number);
        $this->assertNull(\App\Modules\Vouchers\Support\VoucherAccess::reverseBlock($sale));
    }
}
