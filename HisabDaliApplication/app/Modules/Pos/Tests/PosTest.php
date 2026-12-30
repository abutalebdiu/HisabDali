<?php

namespace App\Modules\Pos\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Parties\Models\Party;
use App\Modules\Pos\Models\Outlet;
use App\Modules\Pos\Support\PosOutlets;
use App\Modules\PriceLists\Support\PriceLists;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M14.01 POS counter, M14.02 receipt and barcode labels, M14.03 retail /
 * wholesale price, M14.04 outlets. Hand-written (batch 9); not run in the
 * build sandbox (no vendor/). Needs the permission rows of
 * /tmp/batch9/wiring/A.md (commerce.pos.*), the vouchers origin 'pos'
 * migration and package C's print sheet (receipt).
 */
class PosTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private array $owner;

    private Item $item;

    private string $cash;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        $this->owner = $this->signInOwner('retail');
        $this->business = $this->owner['business'];
        BusinessBooks::setUp($this->business);

        $home = Stores::ensureDefault($this->business);
        $this->item = $this->item('মসুর ডাল', 'DAL001');
        OpeningStock::create($this->business, [[
            'item_id' => $this->item->id, 'store_id' => $home->id, 'qty' => '100', 'unit_id' => $this->unit('kg'), 'rate' => '80',
        ]], now()->toDateString(), userId: $this->owner['user']->id);
        $this->cash = (string) SalesBook::cashAccountId($this->business);
    }

    private function moduleOn(): void
    {
        BusinessModule::updateOrCreate(['business_id' => $this->business->getKey(), 'module' => 'M14'], ['enabled' => true]);
    }

    private function unit(string $key): string
    {
        return (string) Unit::where('key', $key)->value('id');
    }

    private function item(string $name, ?string $code = null): Item
    {
        $item = new Item;
        $item->forceFill([
            'business_id' => $this->business->id,
            'item_type' => 'goods',
            'name' => $name,
            'code' => $code,
            'category_id' => ProductCategory::query()->value('id'),
            'base_unit_id' => $this->unit('kg'),
            'buy_price' => 80,
            'sell_price' => 110,
            'track_stock' => true,
            'status' => Item::ACTIVE,
        ])->save();

        return $item;
    }

    private function outlet(): Outlet
    {
        return PosOutlets::ensureDefault($this->business, (string) $this->owner['user']->id);
    }

    /** 2 kg at ৳110 = ৳220, money as given. */
    private function bill(array $over = []): array
    {
        return array_replace([
            'kind' => 'retail',
            'party_id' => '',
            'items' => [['item_id' => $this->item->id, 'unit_id' => $this->unit('kg'), 'qty' => '২', 'rate' => '110', 'discount_type' => 'amount', 'discount_value' => '']],
            'bill_discount_type' => 'amount',
            'bill_discount_value' => '',
            'payments' => [['account_id' => $this->cash, 'amount' => '500']],
            'auto_pay' => '0',
        ], $over);
    }

    public function test_the_counter_needs_module_m14(): void
    {
        BusinessModule::updateOrCreate(['business_id' => $this->business->getKey(), 'module' => 'M14'], ['enabled' => false]);

        $this->get(route('panel.pos.index'))->assertRedirect(route('panel.home'));
        $this->get(route('panel.outlets.index'))->assertRedirect(route('panel.home'));
    }

    public function test_first_visit_makes_the_main_shop_and_opens_it(): void
    {
        $this->moduleOn();

        $response = $this->get(route('panel.pos.index'));
        $outlet = Outlet::query()->firstOrFail();

        $response->assertRedirect(route('panel.pos.screen', $outlet));
        $this->get(route('panel.pos.screen', $outlet))->assertOk()->assertSee('DAL001');
    }

    public function test_the_counter_and_the_list_of_dues_hold_no_whole_mobile(): void
    {
        // Batch 51: the last digits only, in the list, in the saved copy for offline work and among who owes.
        $party = new Party(['name' => 'নাসির', 'mobile' => '+8801683386083']);
        $party->forceFill(['business_id' => $this->business->id])->save();
        $party->roles()->create(['role_key' => 'customer']);
        $outlet = $this->outlet();
        $this->post(route('panel.pos.store', $outlet), $this->bill(['party_id' => $party->id, 'payments' => [['account_id' => $this->cash, 'amount' => '20']]]))->assertSessionHasNoErrors();

        $pages = [$this->get(route('panel.pos.screen', $outlet)), $this->get(route('panel.collections.index'))->assertSee('৬০৮৩')->assertSee(route('panel.parties.show', $party)), $this->get(route('panel.collections.create', ['party' => $party->id]))];
        foreach ($pages as $page) {
            $page->assertOk()->assertDontSee('1683386083', false)->assertDontSee('১৬৮৩৩৮৬০৮৩', false);
        }
        $pages[0]->assertSee('data-find-mobile="party_id"', false);
        $saved = json_encode(\App\Modules\Pos\Support\PosCatalogue::for($this->business, $outlet, (string) $this->owner['user']->getKey()), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('…৬০৮৩', $saved);
        $this->assertStringNotContainsString('1683386083', $saved);
    }

    public function test_walk_in_bill_saves_with_origin_pos_and_gives_change(): void
    {
        $this->moduleOn();
        $outlet = $this->outlet();

        $this->post(route('panel.pos.store', $outlet), $this->bill())->assertRedirect();

        $voucher = Voucher::query()->where('voucher_type', 'sale')->latest()->firstOrFail();
        $this->assertSame('pos', $voucher->origin);
        $this->assertSame(22000, (int) $voucher->total_paisa);
        $this->assertSame(22000, (int) $voucher->paid_paisa);
        $this->assertSame((string) $outlet->id, $voucher->meta['outlet_id']);
        $this->assertSame(50000, $voucher->meta['pos']['tendered_paisa']);
        $this->assertSame(28000, $voucher->meta['pos']['change_paisa']);

        $this->get(route('panel.pos.receipt', $voucher))->assertOk()->assertSee('মসুর ডাল');
    }

    public function test_auto_filled_money_takes_the_server_total(): void
    {
        $this->moduleOn();
        $outlet = $this->outlet();

        $this->post(route('panel.pos.store', $outlet), $this->bill(['payments' => [['account_id' => $this->cash, 'amount' => '1']], 'auto_pay' => '1']))
            ->assertRedirect();

        $this->assertSame(22000, (int) Voucher::query()->where('voucher_type', 'sale')->latest()->firstOrFail()->paid_paisa);
    }

    public function test_a_walk_in_cannot_leave_a_due(): void
    {
        $this->moduleOn();
        $outlet = $this->outlet();

        $this->post(route('panel.pos.store', $outlet), $this->bill(['payments' => [['account_id' => $this->cash, 'amount' => '100']]]))
            ->assertSessionHasErrors();

        $this->assertSame(0, Voucher::query()->where('voucher_type', 'sale')->count());
    }

    public function test_rate_follows_kind_and_customer_list(): void
    {
        $this->moduleOn();
        $outlet = $this->outlet();
        $by = (string) $this->owner['user']->id;

        $wholesale = PriceLists::save($this->business, null, ['name' => 'পাইকারি', 'kind' => 'wholesale', 'valid_from' => null, 'valid_to' => null, 'is_default' => true, 'active' => true, 'notes' => null], $by);
        PriceLists::saveLines($this->business, $wholesale, [['item_id' => (string) $this->item->id, 'unit_id' => $this->unit('kg'), 'rate' => '100']], $by);
        $special = PriceLists::save($this->business, null, ['name' => 'বিশেষ', 'kind' => 'special', 'valid_from' => null, 'valid_to' => null, 'is_default' => false, 'active' => true, 'notes' => null], $by);
        PriceLists::saveLines($this->business, $special, [['item_id' => (string) $this->item->id, 'unit_id' => $this->unit('kg'), 'rate' => '90']], $by);
        $party = new Party(['name' => 'নাসির']);
        $party->business_id = $this->business->id;
        $party->save();
        $party->roles()->create(['role_key' => 'customer']);
        PriceLists::addParty($this->business, $special, (string) $party->id, $by);

        $rate = fn (array $q) => $this->getJson(route('panel.pos.rate', [$outlet, 'item_id' => $this->item->id, 'unit_id' => $this->unit('kg'), ...$q]))->assertOk()->json();

        $this->assertSame(['rate' => '110.00', 'source' => 'item'], array_intersect_key($rate(['kind' => 'retail']), ['rate' => 1, 'source' => 1]));
        $this->assertSame('100.00', $rate(['kind' => 'wholesale'])['rate']);
        $this->assertSame('90.00', $rate(['kind' => 'wholesale', 'party_id' => $party->id])['rate']);
    }

    public function test_staff_not_on_the_list_cannot_sell_there(): void
    {
        $this->moduleOn();
        $outlet = $this->outlet();
        $cashier = $this->signInStaff($this->business, 'data_entry');
        $other = $this->signInStaff($this->business, 'data_entry');
        PosOutlets::setStaff($this->business, $outlet, [(string) $other->id], (string) $this->owner['user']->id);

        $this->actingAs($cashier);
        $this->freshAccess();
        $this->get(route('panel.pos.screen', $outlet))->assertRedirect(route('panel.pos.index'));
        $this->post(route('panel.pos.store', $outlet), $this->bill())->assertSessionHasErrors('items');
        $this->assertSame(0, Voucher::query()->where('voucher_type', 'sale')->count());
    }

    public function test_owner_adds_an_outlet_and_one_with_bills_is_not_deleted(): void
    {
        $this->moduleOn();
        $main = $this->outlet();

        $this->post(route('panel.outlets.store'), [
            'name' => 'হাটের শাখা', 'address' => '', 'phone' => '',
            'stock_location_id' => $main->stock_location_id, 'payment_account_id' => $this->cash,
            'price_kind' => 'wholesale', 'price_list_id' => '', 'receipt_paper' => 'a5', 'receipt_template_id' => '', 'status' => 'active',
        ])->assertRedirect();
        $this->assertDatabaseHas('pos_outlets', ['name' => 'হাটের শাখা', 'price_kind' => 'wholesale']);

        $this->post(route('panel.pos.store', $main), $this->bill())->assertRedirect();
        $this->delete(route('panel.outlets.destroy', $main))->assertSessionHas('error');
        $this->assertDatabaseHas('pos_outlets', ['id' => $main->id]);
    }

    public function test_barcode_labels_print_the_item_code(): void
    {
        $this->moduleOn();

        $this->get(route('panel.pos.labels'))->assertOk()->assertSee('DAL001');
        $this->get(route('panel.pos.labels_print', ['items' => [['item_id' => $this->item->id, 'copies' => '২']], 'layout' => 'sheet', 'show_price' => '1']))
            ->assertOk()->assertSee('<svg', false)->assertSee('DAL001');
        $this->assertDatabaseHas('audit_logs', ['event' => 'commerce.pos.label.printed']);
    }
}
