<?php

namespace App\Modules\PriceLists\Tests;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Parties\Models\Party;
use App\Modules\PriceLists\Models\PriceList;
use App\Modules\PriceLists\Support\PriceBook;
use App\Modules\PriceLists\Support\PriceLists;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M12.06 Price lists: add a list, its rates, customers, one default per
 * kind, and the rate the sale form asks for (batch 9 contract 2: the list
 * given → the customer's list → the business's default retail list; only
 * lists in force; unit conversion through ItemUnits). Hand-written (batch
 * 9); not run in the build sandbox (no vendor/). Needs the permission rows
 * of /tmp/batch9/wiring/A.md (core.sales.price_list.*).
 */
class PriceListsTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private array $owner;

    private Item $item;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        $this->owner = $this->signInOwner('retail');
        $this->business = $this->owner['business'];
        BusinessBooks::setUp($this->business);
        $this->item = $this->item('মসুর ডাল');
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

    /** A list with one rate per kg. */
    private function list(string $name, string $kind, string $rate, array $over = []): PriceList
    {
        $list = PriceLists::save($this->business, null, array_replace([
            'name' => $name, 'kind' => $kind, 'valid_from' => null, 'valid_to' => null,
            'is_default' => false, 'active' => true, 'notes' => null,
        ], $over), (string) $this->owner['user']->id);

        PriceLists::saveLines($this->business, $list, [['item_id' => (string) $this->item->id, 'unit_id' => $this->unit('kg'), 'rate' => $rate]], (string) $this->owner['user']->id);

        return $list;
    }

    private function lookup(array $query): array
    {
        return $this->getJson(route('panel.price_lists.lookup', ['item_id' => $this->item->id, ...$query]))->assertOk()->json();
    }

    public function test_owner_adds_a_list_and_its_rates_in_bangla_digits(): void
    {
        $this->post(route('panel.price_lists.store'), [
            'name' => 'পাইকারি দাম', 'kind' => 'wholesale', 'is_default' => '1', 'active' => '1',
            'valid_from' => '২০২৬-০১-০১', 'valid_to' => '',
        ])->assertRedirect();

        $list = PriceList::query()->where('name', 'পাইকারি দাম')->firstOrFail();
        $this->assertTrue((bool) $list->is_default);
        $this->assertSame('2026-01-01', $list->valid_from->toDateString());

        $this->put(route('panel.price_lists.lines_save', $list), [
            'lines' => [['item_id' => $this->item->id, 'unit_id' => $this->unit('kg'), 'rate' => '১০২.৫০']],
        ])->assertRedirect();

        $this->assertDatabaseHas('price_list_lines', ['price_list_id' => $list->id, 'item_id' => $this->item->id, 'rate_paisa' => 10250]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'core.sales.price_list.created']);
    }

    public function test_one_default_list_per_kind(): void
    {
        $first = $this->list('খুচরা ১', 'retail', '110', ['is_default' => true]);
        $second = $this->list('খুচরা ২', 'retail', '108', ['is_default' => true]);

        $this->assertFalse((bool) $first->fresh()->is_default);
        $this->assertTrue((bool) $second->fresh()->is_default);
    }

    public function test_lookup_takes_customer_list_before_the_default_retail_list(): void
    {
        $this->list('খুচরা', 'retail', '110', ['is_default' => true]);
        $dealer = $this->list('ডিলার', 'dealer', '95');
        $party = $this->party();
        PriceLists::addParty($this->business, $dealer, (string) $party->id, (string) $this->owner['user']->id);

        $this->assertSame('110.00', $this->lookup([])['rate']);
        $found = $this->lookup(['party_id' => $party->id]);
        $this->assertSame('95.00', $found['rate']);
        $this->assertSame('ডিলার', $found['list_name']);
    }

    public function test_a_list_given_wins_and_units_are_converted(): void
    {
        $this->list('খুচরা', 'retail', '110', ['is_default' => true]);
        $special = $this->list('বিশেষ', 'special', '100');

        // 1 মণ = 40 kg at ৳100 a kg.
        $found = PriceBook::rate($this->business, (string) $this->item->id, $this->unit('maund'), null, now()->toDateString(), (string) $special->id);
        $this->assertSame(400000, $found['rate_paisa']);
    }

    public function test_lists_out_of_their_dates_or_off_are_not_used(): void
    {
        $this->list('পুরনো', 'retail', '90', ['is_default' => true, 'valid_to' => now()->subDays(3)->toDateString()]);

        $this->assertNull($this->lookup([])['rate']);
        $this->assertSame('90.00', $this->lookup(['date' => now()->subDays(5)->toDateString()])['rate']);
    }

    public function test_staff_without_the_key_cannot_change_lists(): void
    {
        $this->signInStaff($this->business, 'data_entry');

        $this->get(route('panel.price_lists.create'))->assertForbidden();
        $this->get(route('panel.price_lists.index'))->assertOk();
    }
}
