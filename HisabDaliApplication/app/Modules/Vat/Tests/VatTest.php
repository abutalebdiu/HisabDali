<?php

namespace App\Modules\Vat\Tests;

use App\Models\Account;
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
use App\Modules\Sales\Support\MemoData;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Stock\Models\ItemCost;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Modules\Vat\Models\VatRate;
use App\Modules\Vat\Support\VatBook;
use App\Modules\Vat\Support\VatLines;
use App\Modules\Vat\Support\VatRegisters;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * M13.18 VAT: settings, the contract (VatBook), sales and purchases with
 * VAT on and off, returns, the tax invoice and the registers.
 * Hand-written; not run in the build sandbox (no vendor/). The pages need
 * the core.ledger.vat.* keys of /tmp/batch9/wiring/D.md in Permissions.
 */
class VatTest extends TestCase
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
        OpeningStock::create($this->business, [[
            'item_id' => $this->item->id, 'store_id' => $this->home->id, 'qty' => '100', 'unit_id' => $this->unit('kg'), 'rate' => '80',
        ]], now()->toDateString(), userId: $this->owner['user']->id);
        $this->cash = (string) SalesBook::cashAccountId($this->business);
    }

    private function unit(string $key): string
    {
        return (string) Unit::where('key', $key)->value('id');
    }

    private function item(string $name, string $type = 'goods'): Item
    {
        $item = new Item;
        $item->forceFill([
            'business_id' => $this->business->id, 'item_type' => $type, 'name' => $name,
            'category_id' => ProductCategory::query()->value('id'), 'base_unit_id' => $this->unit('kg'),
            'buy_price' => 80, 'sell_price' => 110, 'track_stock' => $type === 'goods', 'status' => Item::ACTIVE,
        ])->save();

        return $item;
    }

    private function party(string $role = 'customer'): Party
    {
        $party = new Party(['name' => $role === 'customer' ? 'নাসির পাইকার' : 'জামাল হক', 'mobile' => '+8801811000104']);
        $party->forceFill(['business_id' => $this->business->id, 'status' => Party::ACTIVE])->save();
        $party->roles()->create(['role_key' => $role]);

        return $party;
    }

    private function balance(string $code, ?string $partyId = null): int
    {
        $row = DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')
            ->where('ledger_lines.business_id', $this->business->id)->where('accounts.code', $code)
            ->when($partyId, fn ($q) => $q->where('ledger_lines.party_id', $partyId))
            ->selectRaw('COALESCE(SUM(debit), 0) AS d, COALESCE(SUM(credit), 0) AS c')->first();

        return (int) $row->d - (int) $row->c;
    }

    /** 10 kg at ৳110, ৳50 off the bill, ৳500 received: net ৳1,050. */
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

    private function settings(array $over = []): array
    {
        return array_replace([
            'registration' => 'registered', 'bin' => '০০০-১২৩-৪৫৬-০১০১', 'enabled' => '1',
            'prices_include_vat' => '0', 'purchase_vat' => '1', 'default_rate_id' => '',
            'signer_name' => 'আবুল হাসান', 'signer_title' => 'ব্যবস্থাপক',
        ], $over);
    }

    private function turnOn(array $over = []): void
    {
        $this->put(route('panel.vat.settings_update'), $this->settings($over))
            ->assertSessionHasNoErrors()->assertRedirect(route('panel.vat.settings'));
        $this->business->refresh();
    }

    private function last(string $type): Voucher
    {
        return Voucher::withoutGlobalScope('business')->where('voucher_type', $type)->latest('created_at')->firstOrFail();
    }

    public function test_vat_off_leaves_a_sale_exactly_as_before(): void
    {
        $party = $this->party();
        $this->assertFalse(VatBook::enabled($this->business));
        $this->assertSame('none', VatBook::lineVat($this->business, $this->item->id, 105000, now()->toDateString())['kind']);

        $this->post(route('panel.sales.store'), $this->saleForm(['party_id' => $party->id]))->assertSessionHasNoErrors();

        $sale = $this->last('sale');
        $this->assertSame(110000, $sale->subtotal_paisa);
        $this->assertSame(105000, $sale->total_paisa);
        $this->assertSame(55000, $sale->due_paisa);
        $this->assertSame(-105000, $this->balance('4010'));
        $this->assertNull($sale->metaValue('vat_total_paisa'));
        $this->assertFalse(VoucherLine::withoutGlobalScope('business')->where('voucher_id', $sale->id)->where('line_kind', VoucherLine::ACCOUNT)->exists());
        $this->assertNull(VatLines::of(SalesBook::lines($sale, 'item')->first()));
        $this->assertFalse(Account::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('code', '2050')->exists());
        $this->get(route('panel.vat.tax_invoice', $sale))->assertNotFound();
    }

    public function test_vat_cannot_be_turned_on_without_registration_and_a_bin(): void
    {
        $this->put(route('panel.vat.settings_update'), $this->settings(['registration' => 'none']))->assertSessionHasErrors('enabled');
        $this->put(route('panel.vat.settings_update'), $this->settings(['bin' => '']))->assertSessionHasErrors('bin');
        $this->put(route('panel.vat.settings_update'), $this->settings(['bin' => '১২৩']))->assertSessionHasErrors('bin');
        $this->assertFalse(VatBook::enabled($this->business->fresh()));
    }

    public function test_turning_vat_on_adds_the_accounts_and_rates(): void
    {
        $this->get(route('panel.vat.settings'))->assertOk()->assertSee(__('vat.settings.title'));
        $this->turnOn();

        $this->assertTrue(VatBook::enabled($this->business));
        $this->assertSame('0001234560101', $this->business->settings['bin']);
        foreach (['2050', '1150'] as $code) {
            $this->assertTrue(Account::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('code', $code)->exists());
        }
        $this->assertSame(6, VatRate::withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
        $this->assertSame('15.00', (string) VatBook::defaultRate($this->business)->percent);

        $vat = VatBook::lineVat($this->business, $this->item->id, 105000, now()->toDateString());
        $this->assertSame(['standard', '15.00', 15750], [$vat['kind'], $vat['percent'], $vat['vat_paisa']]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'core.ledger.vat.settings_updated']);
    }

    public function test_a_sale_with_vat_on_top_posts_output_vat(): void
    {
        $this->turnOn();
        $party = $this->party();

        $this->post(route('panel.sales.store'), $this->saleForm(['party_id' => $party->id]))->assertSessionHasNoErrors();

        $sale = $this->last('sale');
        // ৳1,050 + 15% = ৳1,207.50; ৳500 paid.
        $this->assertSame(120750, $sale->total_paisa);
        $this->assertSame(70750, $sale->due_paisa);
        $this->assertSame(15750, (int) $sale->metaValue('vat_total_paisa'));
        $this->assertSame(-105000, $this->balance('4010'));
        $this->assertSame(-15750, $this->balance('2050'));
        $this->assertSame(70750, $this->balance('1100', $party->id));

        $memo = MemoData::for($sale);
        $this->assertSame(15750, $memo['vat_total_paisa']);
        $this->assertSame(110000, $memo['goods_subtotal_paisa']);

        $this->get(route('panel.sales.show', $sale))->assertOk()->assertSee(__('vat.invoice.link'));
        $this->get(route('panel.vat.tax_invoice', $sale))->assertOk()
            ->assertSee(__('vat.invoice.title'))->assertSee('০০০১২৩৪৫৬০১০১')->assertSee('মসুর ডাল');
    }

    public function test_prices_with_vat_inside_keep_the_total_and_split_the_income(): void
    {
        $this->turnOn(['prices_include_vat' => '1']);
        $party = $this->party();

        $this->post(route('panel.sales.store'), $this->saleForm(['party_id' => $party->id]))->assertSessionHasNoErrors();

        $sale = $this->last('sale');
        // 105000 × 15 / 115 = 13695.65 → 13696 inside the ৳1,050.
        $this->assertSame(105000, $sale->total_paisa);
        $this->assertSame(-(105000 - 13696), $this->balance('4010'));
        $this->assertSame(-13696, $this->balance('2050'));
        $this->assertSame(55000, $this->balance('1100', $party->id));
    }

    public function test_an_exempt_item_carries_no_vat(): void
    {
        $this->turnOn();
        $exempt = VatRate::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('kind', 'exempt')->firstOrFail();
        $this->get(route('panel.vat.items'))->assertOk()->assertSee('মসুর ডাল');
        $this->put(route('panel.vat.items_update'), ['rates' => [$this->item->id => $exempt->id]])->assertSessionHasNoErrors();

        $vat = VatBook::lineVat($this->business, $this->item->id, 105000, now()->toDateString());
        $this->assertSame(['exempt', '0.00', 0, $exempt->id], [$vat['kind'], $vat['percent'], $vat['vat_paisa'], $vat['rate_id']]);

        $this->post(route('panel.sales.store'), $this->saleForm(['payments' => [['account_id' => $this->cash, 'amount' => '1050']]]))->assertSessionHasNoErrors();
        $this->assertSame(105000, $this->last('sale')->total_paisa);
        $this->assertSame(0, $this->balance('2050'));
    }

    public function test_a_sale_return_gives_the_vat_back(): void
    {
        $this->turnOn();
        $party = $this->party();
        $this->post(route('panel.sales.store'), $this->saleForm(['party_id' => $party->id]))->assertSessionHasNoErrors();
        $sale = $this->last('sale');
        $line = SalesBook::lines($sale, 'item')->first();

        $this->post(route('panel.sales.return_store', $sale), [
            'voucher_date' => now()->toDateString(), 'return_reason' => 'বস্তা ভেজা',
            'lines' => [$line->id => ['qty' => '4', 'stock_location_id' => $this->home->id]],
        ])->assertSessionHasNoErrors();

        $return = $this->last('sale_return');
        // 4 of 10 kg: ৳420 goods + ৳63 VAT.
        $this->assertSame(48300, $return->total_paisa);
        $this->assertSame(42000, $this->balance('4900'));
        $this->assertSame(-15750 + 6300, $this->balance('2050'));
        $this->assertSame(70750 - 48300, $this->balance('1100', $party->id));

        // The rest of the line takes exactly what is left.
        $this->post(route('panel.sales.return_store', $sale), [
            'voucher_date' => now()->toDateString(), 'return_reason' => 'বস্তা ভেজা',
            'lines' => [$line->id => ['qty' => '6', 'stock_location_id' => $this->home->id]],
        ])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->balance('2050'));
    }

    public function test_a_purchase_keeps_input_vat_out_of_the_stock_cost(): void
    {
        $this->turnOn();
        $jamal = $this->party('supplier');

        $this->post(route('panel.purchases.store'), [
            'voucher_date' => now()->toDateString(), 'store_id' => $this->home->id, 'party_id' => $jamal->id,
            'lines' => [['item_id' => $this->item->id, 'qty' => '১০০', 'unit_id' => $this->unit('kg'), 'rate' => '28']],
            'pay_mode' => 'none',
        ])->assertSessionHasNoErrors();

        $purchase = $this->last('purchase');
        // ৳2,800 + 15% = ৳3,220.
        $this->assertSame(322000, $purchase->total_paisa);
        $this->assertSame(42000, $this->balance('1150'));
        $this->assertSame(322000, Suppliers::owed($this->business, $jamal->id));
        $cost = ItemCost::withoutGlobalScope('business')->where('item_id', $this->item->id)->firstOrFail();
        $this->assertSame(800000 + 280000, (int) $cost->value_paisa);

        $line = $purchase->lines()->where('line_kind', VoucherLine::ITEM)->firstOrFail();
        $this->post(route('panel.purchases.return_store', $purchase), [
            'voucher_date' => now()->toDateString(), 'lines' => [$line->id => ['qty' => '25']], 'reason' => 'বস্তা ছেঁড়া',
        ])->assertSessionHasNoErrors();

        // 25 of 100: ৳700 goods + ৳105 VAT back.
        $this->assertSame(42000 - 10500, $this->balance('1150'));
        $this->assertSame(322000 - 80500, Suppliers::owed($this->business, $jamal->id));
    }

    public function test_purchase_vat_can_stay_off_while_sales_vat_is_on(): void
    {
        $this->turnOn(['purchase_vat' => '0']);

        $this->post(route('panel.purchases.store'), [
            'voucher_date' => now()->toDateString(), 'store_id' => $this->home->id,
            'lines' => [['item_id' => $this->item->id, 'qty' => '10', 'unit_id' => $this->unit('kg'), 'rate' => '28']],
            'pay_mode' => 'full', 'payments' => [['account_id' => $this->cash]],
        ])->assertSessionHasNoErrors();

        $this->assertSame(28000, $this->last('purchase')->total_paisa);
        $this->assertSame(0, $this->balance('1150'));
    }

    public function test_registers_and_summary_add_up_and_export(): void
    {
        $this->turnOn();
        $party = $this->party();
        $this->post(route('panel.vat.parties_update'), ['_method' => 'PUT', 'bins' => [$party->id => '১২৩৪৫৬৭৮৯']])->assertSessionHasNoErrors();
        $this->post(route('panel.sales.store'), $this->saleForm(['party_id' => $party->id]))->assertSessionHasNoErrors();
        $this->post(route('panel.purchases.store'), [
            'voucher_date' => now()->toDateString(), 'store_id' => $this->home->id,
            'lines' => [['item_id' => $this->item->id, 'qty' => '10', 'unit_id' => $this->unit('kg'), 'rate' => '28']],
            'pay_mode' => 'full', 'payments' => [['account_id' => $this->cash]],
        ])->assertSessionHasNoErrors();

        $from = now()->startOfMonth()->toDateString();
        $to = now()->endOfMonth()->toDateString();
        $sales = VatRegisters::register($this->business, 'sales', $from, $to);
        $this->assertSame('123456789', $sales['rows'][0]['bin']);
        $this->assertSame(105000, $sales['totals']['taxable']);
        $this->assertSame(15750, $sales['totals']['vat']);

        $s = VatRegisters::summary($this->business, $from, $to);
        $this->assertSame(15750, $s['output_vat']);
        $this->assertSame(4200, $s['input_vat']);
        $this->assertSame(11550, $s['payable']);
        $this->assertTrue($s['ledger_matches']);

        $this->get(route('panel.vat.summary'))->assertOk()->assertSee(__('vat.own_use_notice'));
        $this->get(route('panel.vat.sales_register'))->assertOk()->assertSee('নাসির পাইকার');
        $this->get(route('panel.vat.purchase_register'))->assertOk();
        $this->get(route('panel.vat.sales_register', ['export' => 'csv']))->assertOk();
    }

    public function test_the_default_rate_cannot_be_deleted_or_switched_off(): void
    {
        $this->turnOn();
        $default = VatBook::defaultRate($this->business);

        $this->delete(route('panel.vat_rates.destroy', $default))->assertSessionHas('error');
        $this->put(route('panel.vat_rates.update', $default), [
            'name' => $default->name, 'kind' => 'standard', 'percent' => '15', 'notes' => '', 'active' => '0',
        ])->assertSessionHasErrors('active');
        $this->post(route('panel.vat_rates.store'), ['name' => 'ভুল', 'kind' => 'exempt', 'percent' => '5', 'active' => '1'])
            ->assertSessionHasErrors('percent');
    }
}
