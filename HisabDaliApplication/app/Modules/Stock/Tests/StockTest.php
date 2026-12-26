<?php

namespace App\Modules\Stock\Tests;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\UnitConversion;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Stock\Models\ItemCost;
use App\Modules\Stock\Models\StockEntry;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Models\StockMovement;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\StockException;
use App\Modules\Stock\Support\StockService;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * M09.01 Stores and opening stock, M09.02 stock movement, M13.07 moving
 * average with Posting. Hand-written; not run in the build sandbox.
 */
class StockTest extends TestCase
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

    private function today(): string
    {
        return now()->toDateString();
    }

    private function kg(): string
    {
        return Unit::where('key', 'kg')->value('id');
    }

    private function item(string $name = 'মসুর ডাল'): Item
    {
        $item = new Item;
        $item->forceFill([
            'business_id' => $this->business->id,
            'item_type' => 'goods',
            'name' => $name,
            'category_id' => ProductCategory::query()->value('id'),
            'base_unit_id' => $this->kg(),
            'buy_price' => 100,
            'sell_price' => 110,
            'track_stock' => true,
        ])->save();

        return $item;
    }

    private function home(): StockLocation
    {
        return Stores::ensureDefault($this->business);
    }

    private function store(string $name = 'হাটের গুদাম'): StockLocation
    {
        $store = new StockLocation;
        $store->forceFill(['business_id' => $this->business->id, 'name' => $name, 'kind' => 'rented_store', 'status' => StockLocation::ACTIVE])->save();

        return $store;
    }

    private function opening(Item $item, StockLocation $store, string $qty, string $rate): StockEntry
    {
        return OpeningStock::create($this->business, [[
            'item_id' => $item->id, 'store_id' => $store->id, 'qty' => $qty, 'unit_id' => $this->kg(), 'rate' => $rate,
        ]], $this->today(), userId: $this->owner['user']->id);
    }

    /** Debit − credit on one account code for this business. */
    private function balance(string $code): int
    {
        $row = DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')
            ->where('ledger_lines.business_id', $this->business->id)->where('accounts.code', $code)
            ->selectRaw('COALESCE(SUM(debit), 0) AS d, COALESCE(SUM(credit), 0) AS c')->first();

        return (int) $row->d - (int) $row->c;
    }

    private function cost(Item $item): ItemCost
    {
        return ItemCost::withoutGlobalScope('business')->where('item_id', $item->id)->firstOrFail();
    }

    public function test_every_business_gets_one_main_store_named_home(): void
    {
        $home = $this->home();
        $again = $this->home();

        $this->assertSame($home->id, $again->id);
        $this->assertSame('বাড়ি', $home->name);
        $this->assertTrue((bool) $home->is_default);
        $this->assertSame(1, StockLocation::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('is_default', true)->count());
    }

    public function test_a_store_name_is_unique_and_the_main_store_cannot_be_archived(): void
    {
        $home = $this->home();

        $this->post(route('panel.stores.store'), ['name' => 'হাটের গুদাম', 'kind' => 'rented_store'])->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('panel.stores.store'), ['name' => '  হাটের   গুদাম ', 'kind' => 'own_store'])->assertSessionHasErrors('name');

        $this->post(route('panel.stores.archive', $home))->assertSessionHas('error', __('stores.default_locked'));
        $this->assertSame(StockLocation::ACTIVE, $home->fresh()->status);
    }

    public function test_a_store_holding_stock_cannot_be_archived(): void
    {
        $store = $this->store();
        $this->opening($this->item(), $store, '10', '100');

        $this->post(route('panel.stores.archive', $store))->assertSessionHas('error');
        $this->assertSame(StockLocation::ACTIVE, $store->fresh()->status);
    }

    public function test_opening_stock_posts_stock_against_opening_equity(): void
    {
        $item = $this->item();
        $entry = $this->opening($item, $this->home(), '50', '120');

        $this->assertStringStartsWith('OS-', $entry->number);
        $this->assertSame(600000, $this->balance('1200'));     // ৳6,000 stock (shop goods)
        $this->assertSame(-600000, $this->balance('3030'));
        $this->assertSame(50000, StockService::onHand($item->id));
        $this->assertSame(600000, (int) $this->cost($item)->value_paisa);
        $this->assertSame(1, StockMovement::withoutGlobalScope('business')->where('item_id', $item->id)->where('movement_type', 'opening')->count());
    }

    public function test_opening_warns_about_a_second_opening_for_the_same_item_and_store(): void
    {
        $item = $this->item();
        $this->opening($item, $this->home(), '10', '100');

        $warnings = OpeningStock::warnings($this->business, [
            ['item_id' => $item->id, 'store_id' => $this->home()->id, 'qty' => '5', 'unit_id' => $this->kg(), 'rate' => '0'],
        ]);

        $this->assertCount(1, $warnings['duplicates']);
        $this->assertSame([$item->name], $warnings['zero']);
    }

    public function test_transfer_moves_quantity_at_the_same_cost_and_posts_nothing(): void
    {
        $item = $this->item();
        $home = $this->home();
        $shop = $this->store('দোকান');
        $this->opening($item, $home, '10', '100');
        $entries = DB::table('ledger_entries')->where('business_id', $this->business->id)->count();

        Adjustments::create($this->business, 'transfer', [
            'item_id' => $item->id, 'store_id' => $home->id, 'to_store_id' => $shop->id, 'qty' => '4', 'unit_id' => $this->kg(), 'date' => $this->today(),
        ], userId: $this->owner['user']->id);

        $this->assertSame(6000, StockService::onHand($item->id, $home->id));
        $this->assertSame(4000, StockService::onHand($item->id, $shop->id));
        $this->assertSame(10000, StockService::onHand($item->id));
        $this->assertSame(100000, (int) $this->cost($item)->value_paisa);
        $this->assertSame($entries, DB::table('ledger_entries')->where('business_id', $this->business->id)->count());
    }

    public function test_transfer_to_the_same_store_is_refused(): void
    {
        $item = $this->item();
        $home = $this->home();
        $this->opening($item, $home, '10', '100');

        try {
            Adjustments::create($this->business, 'transfer', [
                'item_id' => $item->id, 'store_id' => $home->id, 'to_store_id' => $home->id, 'qty' => '1', 'unit_id' => $this->kg(), 'date' => $this->today(),
            ]);
            $this->fail('Same store was accepted.');
        } catch (StockException $e) {
            $this->assertSame(StockException::SAME_STORE, $e->reason);
        }
    }

    public function test_damage_takes_the_average_cost_to_spoilage(): void
    {
        $item = $this->item();
        $this->opening($item, $this->home(), '10', '100');

        Adjustments::create($this->business, 'damage', [
            'item_id' => $item->id, 'store_id' => $this->home()->id, 'qty' => '2', 'unit_id' => $this->kg(),
            'reason' => 'ইঁদুরে কেটেছে', 'date' => $this->today(),
        ], userId: $this->owner['user']->id);

        $this->assertSame(8000, StockService::onHand($item->id));
        $this->assertSame(20000, $this->balance('5230'));
        $this->assertSame(80000, (int) $this->cost($item)->value_paisa);
    }

    public function test_out_past_zero_is_refused_online(): void
    {
        $item = $this->item();
        $this->opening($item, $this->home(), '3', '100');

        try {
            Adjustments::create($this->business, 'damage', [
                'item_id' => $item->id, 'store_id' => $this->home()->id, 'qty' => '5', 'unit_id' => $this->kg(),
                'reason' => 'পানিতে ভিজে নষ্ট', 'date' => $this->today(),
            ]);
            $this->fail('Negative stock was accepted.');
        } catch (StockException $e) {
            $this->assertSame(StockException::INSUFFICIENT_STOCK, $e->reason);
        }

        $this->assertSame(3000, StockService::onHand($item->id));
    }

    public function test_count_posts_only_the_difference_and_refuses_no_difference(): void
    {
        $item = $this->item();
        $this->opening($item, $this->home(), '80', '100');

        $entry = Adjustments::create($this->business, 'count', [
            'item_id' => $item->id, 'store_id' => $this->home()->id, 'qty' => '78', 'unit_id' => $this->kg(),
            'reason' => 'মাসের শেষে গুনে দেখা', 'date' => $this->today(),
        ], userId: $this->owner['user']->id);

        $this->assertSame(78000, StockService::onHand($item->id));
        $this->assertSame(20000, $this->balance('5910'));
        $this->assertSame(1, StockMovement::withoutGlobalScope('business')->where('item_id', $item->id)->where('movement_type', 'adjust_out')->count());
        $this->assertStringStartsWith('SA-', $entry->number);

        try {
            Adjustments::create($this->business, 'count', [
                'item_id' => $item->id, 'store_id' => $this->home()->id, 'qty' => '78', 'unit_id' => $this->kg(),
                'reason' => 'আবার গুনে দেখা', 'date' => $this->today(),
            ]);
            $this->fail('A count with no difference was accepted.');
        } catch (StockException $e) {
            $this->assertSame(StockException::NO_DIFFERENCE, $e->reason);
        }
    }

    public function test_a_reason_is_needed_for_damage(): void
    {
        $item = $this->item();
        $this->opening($item, $this->home(), '10', '100');

        $this->post(route('panel.stock.move_store'), [
            'kind' => 'damage', 'item_id' => $item->id, 'store_id' => $this->home()->id, 'qty' => '1', 'unit_id' => $this->kg(),
            'reason' => 'নষ্ট', 'entry_date' => $this->today(),
        ])->assertSessionHasErrors('reason');
    }

    public function test_reversal_brings_stock_back_at_the_original_cost_and_cannot_repeat(): void
    {
        $item = $this->item();
        $this->opening($item, $this->home(), '10', '100');
        $entry = Adjustments::create($this->business, 'damage', [
            'item_id' => $item->id, 'store_id' => $this->home()->id, 'qty' => '2', 'unit_id' => $this->kg(),
            'reason' => 'ইঁদুরে কেটেছে', 'date' => $this->today(),
        ], userId: $this->owner['user']->id);

        Adjustments::reverse($entry, 'ভুল করে নষ্ট লেখা হয়েছিল', userId: $this->owner['user']->id);

        $this->assertTrue($entry->fresh()->isReversed());
        $this->assertSame(10000, StockService::onHand($item->id));
        $this->assertSame(0, $this->balance('5230'));
        $this->assertSame(100000, (int) $this->cost($item)->value_paisa);

        $this->expectException(StockException::class);
        Adjustments::reverse($entry->fresh(), 'আবার ফেরত দেওয়ার চেষ্টা');
    }

    /** Batch 25: comparing stock and ledger asks the database no more for ten products than for one. */
    public function test_stock_is_compared_with_the_ledger_without_a_question_for_each_product(): void
    {
        $count = function (): int {
            \App\Modules\Stock\Support\StockAccounts::forget();
            \Illuminate\Support\Facades\DB::flushQueryLog();
            \Illuminate\Support\Facades\DB::enableQueryLog();
            $this->assertSame([], \App\Modules\Stock\Support\Costing::reconcile($this->business));

            return count(\Illuminate\Support\Facades\DB::getQueryLog());
        };

        $this->opening($this->item(), $this->home(), '10', '100');
        $one = $count();

        foreach (range(1, 5) as $n) {
            $this->opening($this->item('পণ্য '.$n), $this->home(), '10', '100');
        }

        $this->assertSame($one, $count());
    }

    public function test_movements_are_append_only(): void
    {
        $item = $this->item();
        $this->opening($item, $this->home(), '10', '100');

        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('stock_movements')->where('item_id', $item->id)->update(['qty_base' => 1]);
    }

    public function test_stock_pages_open_for_the_owner(): void
    {
        $item = $this->item();
        $entry = $this->opening($item, $this->home(), '10', '100');

        $this->get(route('panel.stores.index'))->assertOk()->assertSee('বাড়ি');
        $this->get(route('panel.stores.show', $this->home()))->assertOk();
        $this->get(route('panel.stock.index'))->assertOk()->assertSee($item->name);
        $this->get(route('panel.stock.card', $item))->assertOk();
        $this->get(route('panel.stock.opening_create'))->assertOk();
        $this->get(route('panel.stock.move_create', ['kind' => 'count']))->assertOk();
        $this->get(route('panel.stock.papers'))->assertOk()->assertSee($entry->number);
        $this->get(route('panel.stock.paper', $entry))->assertOk();
    }

    public function test_another_business_cannot_see_these_stores(): void
    {
        $store = $this->store();
        $this->signInOwner('retail');

        $this->get(route('panel.stores.show', $store))->assertNotFound();
    }

    /** Batch 37: a form with all items says the same as one item at a time, without asking again for every item. */
    public function test_units_of_many_items_are_those_of_each_item(): void
    {
        $own = $this->item('নিজের মণ');
        UnitConversion::query()->forceCreate(['from_unit_id' => Unit::where('key', 'maund')->value('id'), 'to_unit_id' => $this->kg(), 'factor' => 37.32, 'scope' => 'item', 'business_id' => $this->business->id, 'item_id' => $own->id, 'valid_from' => '2020-01-01']);
        $sack = $this->item('বস্তার চাল');
        $sack->forceFill(['pack_unit_id' => Unit::where('key', 'bag')->orWhere('key', 'sack')->value('id'), 'pack_factor' => 50])->save();
        $all = collect([$own, $sack, ...array_map(fn (int $n) => $this->item('পণ্য '.$n), range(1, 5))])->map(fn (Item $i) => $i->fresh(['baseUnit', 'packUnit']));

        $many = ItemUnits::forMany($all, $this->business);

        foreach ($all as $item) {
            $this->assertSame(ItemUnits::labels($item, $this->business), $many[$item->id]['units']);
            $this->assertSame(ItemUnits::defaultUnit($item, $this->business), $many[$item->id]['unit']);
        }

        $asked = function (int $n) use ($all): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            ItemUnits::forMany($all->slice(2, $n), $this->business);

            return count(DB::getQueryLog());
        };
        $this->assertSame($asked(1), $asked(5));
    }
}
