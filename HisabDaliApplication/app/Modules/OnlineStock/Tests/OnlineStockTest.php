<?php

namespace App\Modules\OnlineStock\Tests;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
use App\Modules\OnlineStock\Models\OnlineAllotment;
use App\Modules\OnlineStock\Models\StockOnWay;
use App\Modules\OnlineStock\Models\StockReservation;
use App\Modules\OnlineStock\Support\Allotments;
use App\Modules\OnlineStock\Support\OnlineMath;
use App\Modules\OnlineStock\Support\OnlineStock;
use App\Modules\OnlineStock\Support\OnlineStockException;
use App\Modules\OnlineStock\Support\OnTheWay;
use App\Modules\OnlineStock\Support\Reservations;
use App\Modules\OnlineStock\Support\Transit;
use App\Modules\Stock\Models\ItemCost;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\StockException;
use App\Modules\Stock\Support\StockService;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M09.05 Online allotment, reservation and goods on the way: 100 kg at ৳80
 * in the main store. Written by hand (batch 11); not run in the build box
 * (no vendor/). Two orders at the same moment need a real PostgreSQL.
 */
class OnlineStockTest extends TestCase
{
    use RefreshDatabase;

    private const ORDER = ['type' => 'order', 'id' => '1001', 'label' => 'ORD-26-00001'];

    private Business $business;

    private string $ownerId;

    private Item $item;

    private StockLocation $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        $owner = $this->signInOwner('retail');
        $this->business = $owner['business'];
        $this->ownerId = (string) $owner['user']->id;
        BusinessBooks::setUp($this->business);
        $this->store = Stores::ensureDefault($this->business);
        $this->item = $this->makeItem($this->business);
        OpeningStock::create($this->business, [[
            'item_id' => $this->item->id, 'store_id' => $this->store->id, 'qty' => '100', 'unit_id' => $this->kg(), 'rate' => '80',
        ]], now()->toDateString(), userId: $this->ownerId);
    }

    private function kg(): string
    {
        return (string) Unit::where('key', 'kg')->value('id');
    }

    private function makeItem(Business $business): Item
    {
        $item = new Item;
        $item->forceFill([
            'business_id' => $business->id, 'item_type' => 'goods', 'name' => 'মসুর ডাল', 'category_id' => ProductCategory::query()->value('id'),
            'base_unit_id' => $this->kg(), 'buy_price' => 80, 'sell_price' => 110, 'track_stock' => true, 'status' => Item::ACTIVE,
        ])->save();

        return $item;
    }

    private function give(string $mode, int $kg = 0, int $safety = 0): void
    {
        Allotments::save($this->business, ['x' => [
            'item_id' => (string) $this->item->id, 'store_id' => (string) $this->store->id, 'mode' => $mode, 'qty' => $kg * 1000, 'safety' => $safety * 1000,
        ]], $this->ownerId);
    }

    private function hold(int $kg, string $key = 'order-1001', array $order = self::ORDER): StockReservation
    {
        return Reservations::hold($this->business, [['item' => $this->item, 'store' => $this->store, 'qty_base' => $kg * 1000]], $order, $key)->first();
    }

    /** @return array{0: int, 1: int, 2: int, 3: int} on hand, reserved, online, open, in kg */
    private function now(): array
    {
        $n = OnlineStock::of($this->business, (string) $this->item->id, (string) $this->store->id);

        return array_map(fn ($k) => intdiv($n[$k], 1000), ['on_hand', 'reserved', 'online', 'open']);
    }

    /** Take kg out of a store the way a shop sale does. */
    private function shopTakes(int $kg, string $channel = Posting::ONLINE, ?StockLocation $store = null): void
    {
        StockService::move($this->business, [['item' => $this->item, 'store' => $store ?? $this->store, 'type' => 'sale_out', 'qty_base' => $kg * 1000]],
            ['type' => 'test', 'id' => (string) Str::uuid()], now()->toDateString(), channel: $channel, userId: $this->ownerId);
    }

    public function test_an_order_takes_from_the_given_quantity_and_gives_it_back(): void
    {
        $this->give(OnlineMath::FIXED, 40);
        $this->assertSame([100, 0, 40, 60], $this->now());

        $this->hold(15);
        $this->assertSame([100, 15, 25, 60], $this->now());

        $this->assertSame(1, Reservations::release($this->business, self::ORDER, 'ক্রেতা বাতিল করেছেন'));
        $this->assertSame([100, 0, 40, 60], $this->now());
        $this->assertSame(0, Reservations::release($this->business, self::ORDER, 'আবার'));
    }

    public function test_shared_mode_keeps_the_safety_quantity(): void
    {
        $this->give(OnlineMath::SHARED, 0, 10);
        $this->assertSame([100, 0, 90, 100], $this->now());
        $this->hold(30);
        $this->assertSame([100, 30, 60, 70], $this->now());
    }

    public function test_more_than_is_free_online_is_refused(): void
    {
        $this->give(OnlineMath::FIXED, 40);
        $this->hold(30);

        try {
            $this->hold(11, 'order-1002', ['type' => 'order', 'id' => '1002']);
            $this->fail('The last goods were taken twice.');
        } catch (OnlineStockException $e) {
            $this->assertSame(OnlineStockException::NOT_ENOUGH, $e->reason);
            $this->assertSame('0', $e->rowKey);
        }

        $this->assertSame([100, 30, 10, 60], $this->now());
    }

    public function test_what_is_out_of_date_is_not_for_an_order(): void
    {
        // Batch 51: 100 kg without a lot, 30 kg in a lot that is good until the fifth day from now.
        $day = fn (int $n) => now('Asia/Dhaka')->addDays($n)->toDateString();
        StockService::move($this->business, [['item' => $this->item, 'store' => $this->store, 'type' => 'purchase_in', 'qty_base' => 30000, 'total_paisa' => 240000, 'new_lot' => ['lot_no' => 'M-1', 'expires_on' => $day(5)]]],
            ['type' => 'test', 'id' => (string) Str::uuid()], now()->toDateString(), userId: $this->ownerId);
        $this->give(OnlineMath::SHARED);
        $this->assertSame([130, 0, 130, 130], $this->now());
        $this->travelTo(now()->addDays(5));
        $this->assertSame([130, 0, 130, 130], $this->now(), 'On its last day it is still good.');

        $this->travelTo(now()->addDay());
        $this->assertSame([130, 0, 100, 130], $this->now());
        $this->assertSame(30000, OnlineStock::of($this->business, (string) $this->item->id, (string) $this->store->id)['expired']);
        $this->get(route('panel.online_allotments.index'))->assertOk()->assertSee('মেয়াদ শেষ');
        $row = $this->hold(100);

        foreach ([fn () => $this->hold(1, 'order-1002', ['type' => 'order', 'id' => '1002']), fn () => Reservations::resize($this->business, $row, 101000)] as $more) {
            try {
                $more();
                $this->fail('An order took what is out of date.');
            } catch (OnlineStockException $e) {
                $this->assertSame(OnlineStockException::NOT_ENOUGH, $e->reason);
            }
        }

        // The counter of the shop counts as before, and so does a sale written for a day when it was good.
        $this->assertSame([130, 100, 0, 30], $this->now());
        StockService::move($this->business, [['item' => $this->item, 'store' => $this->store, 'type' => 'sale_out', 'qty_base' => 30000, 'lot_id' => (string) \App\Modules\Lots\Models\Lot::query()->sole()->id]],
            ['type' => 'test', 'id' => (string) Str::uuid()], now('Asia/Dhaka')->subDays(2)->toDateString(), userId: $this->ownerId);
        $this->assertSame([100, 100, 0, 0], $this->now());
    }

    public function test_the_same_request_reserves_once(): void
    {
        $this->give(OnlineMath::FIXED, 40);
        $first = $this->hold(10);
        $this->assertSame($first->id, $this->hold(10)->id);
        $this->assertSame([100, 10, 30, 60], $this->now());
    }

    public function test_an_unpaid_order_times_out_and_a_confirmed_one_stays(): void
    {
        $this->give(OnlineMath::FIXED, 40);
        $this->hold(10);
        $this->hold(5, 'order-1002', ['type' => 'order', 'id' => '1002']);
        Reservations::confirm($this->business, 'order-1002');

        $this->travel(31)->minutes();
        $this->assertSame(1, Reservations::expireDue());
        $this->assertSame([100, 5, 35, 60], $this->now());

        $this->expectException(OnlineStockException::class);
        Reservations::confirm($this->business, 'order-1001');
    }

    public function test_the_shop_sells_open_stock_only_unless_the_owner_says_so(): void
    {
        $this->give(OnlineMath::FIXED, 40);
        $this->hold(10);
        $this->shopTakes(60);

        try {
            $this->shopTakes(1);
            $this->fail('The shop took goods given to online.');
        } catch (StockException $e) {
            $this->assertSame(OnlineStockException::GIVEN, $e->reason);
        }

        $this->put(route('panel.online_allotments.rule'), ['shop_rule' => 'free'])->assertRedirect();
        $this->business->refresh();
        $this->shopTakes(30);
        $this->assertSame([10, 10, 0, 0], $this->now());

        try {
            $this->shopTakes(1);
            $this->fail('The shop took goods kept for an order.');
        } catch (StockException $e) {
            $this->assertSame(OnlineStockException::RESERVED, $e->reason);
        }
    }

    public function test_an_offline_bill_shrinks_the_given_quantity_then_marks_the_order(): void
    {
        $this->give(OnlineMath::FIXED, 40);
        $row = $this->hold(10);

        $this->shopTakes(70, Posting::SYNC);
        $this->assertSame([30, 10, 20, 0], $this->now());
        $this->assertNotNull(OnlineAllotment::query()->firstOrFail()->note);

        $this->shopTakes(26, Posting::SYNC);
        $this->assertSame([4, 10, 0, 0], $this->now());
        $this->assertSame('6.000', $row->refresh()->short_qty);

        // Goods come in: the order is covered again.
        StockService::move($this->business, [['item' => $this->item, 'store' => $this->store, 'type' => 'purchase_in', 'qty_base' => 20000, 'total_paisa' => 160000]],
            ['type' => 'test', 'id' => (string) Str::uuid()], now()->toDateString());
        $this->assertSame('0.000', $row->refresh()->short_qty);
    }

    public function test_goods_go_out_and_become_a_sale(): void
    {
        $this->give(OnlineMath::FIXED, 40);
        $this->hold(10);
        Reservations::confirm($this->business, 'order-1001');
        OnTheWay::send($this->business, self::ORDER, $this->ownerId);

        $transit = Transit::store($this->business);
        $this->assertSame([90, 0, 30, 60], $this->now());
        $this->assertSame(10000, StockService::onHand((string) $this->item->id, (string) $transit->id));
        // The cost stays in the books.
        $this->assertSame(800000, (int) ItemCost::withoutGlobalScope('business')->where('item_id', $this->item->id)->value('value_paisa'));

        // Nothing else may touch goods on the way.
        try {
            $this->shopTakes(1, Posting::ONLINE, $transit);
            $this->fail('The transit store was sold from.');
        } catch (StockException $e) {
            $this->assertSame(StockException::TRANSIT_STORE, $e->reason);
        }

        $way = StockOnWay::query()->firstOrFail();
        OnTheWay::deliver($this->business, self::ORDER, function ($ways, StockLocation $from) {
            foreach ($ways as $w) {
                $this->shopTakes((int) $w->delivered_qty, Posting::ONLINE, $from);
            }
        }, [(string) $way->id => 8000], $this->ownerId);

        $this->assertSame([StockOnWay::DELIVERED, '8.000', '2.000'], [$way->refresh()->status, $way->delivered_qty, $way->returned_qty]);
        $this->assertSame([92, 0, 32, 60], $this->now());
        $this->assertSame(0, StockService::onHand((string) $this->item->id, (string) $transit->id));
    }

    public function test_a_failed_delivery_comes_back_and_spoiled_goods_are_damage(): void
    {
        $this->give(OnlineMath::FIXED, 40);
        $this->hold(10);
        Reservations::confirm($this->business, 'order-1001');
        $way = OnTheWay::send($this->business, self::ORDER, $this->ownerId)->first();

        OnTheWay::bringBack($this->business, self::ORDER, 'ক্রেতা ফোন ধরেননি', [(string) $way->id => 3000], $this->ownerId);

        $this->assertSame([97, 0, 37, 60], $this->now());
        $this->assertSame([StockOnWay::RETURNED, '7.000', '3.000'], [$way->refresh()->status, $way->returned_qty, $way->damaged_qty]);
        $this->assertSame('damage', $way->damageEntry->kind);

        $this->expectException(OnlineStockException::class);
        OnTheWay::bringBack($this->business, self::ORDER, 'আবার');
    }

    public function test_a_sale_that_takes_too_little_undoes_the_pickup(): void
    {
        $this->give(OnlineMath::FIXED, 40);
        $row = $this->hold(10);
        Reservations::confirm($this->business, 'order-1001');

        try {
            Reservations::handOver($this->business, self::ORDER, fn () => $this->shopTakes(9));
            $this->fail('Goods went missing.');
        } catch (\LogicException) {
            $this->assertSame(StockReservation::CONFIRMED, $row->refresh()->status);
        }

        Reservations::handOver($this->business, self::ORDER, fn () => $this->shopTakes(10));
        $this->assertSame(StockReservation::FULFILLED, $row->refresh()->status);
        $this->assertSame([90, 0, 30, 60], $this->now());
    }

    public function test_the_page_saves_only_changed_rows_and_checks_open_stock(): void
    {
        $id = (string) $this->item->id;
        $this->get(route('panel.online_allotments.index'))->assertOk()->assertSee('মসুর ডাল');
        $row = ['mode' => 'fixed', 'qty' => '৪০', 'was_mode' => 'off', 'was_qty' => '0', 'was_safety' => '0'];

        $this->put(route('panel.online_allotments.update'), ['store_id' => $this->store->id, 'rows' => [$id => $row]])->assertSessionHasNoErrors();
        $this->assertSame([100, 0, 40, 60], $this->now());

        // An order took 10 after the page was opened; saving the page unchanged must not bring them back.
        $this->hold(10);
        $this->put(route('panel.online_allotments.update'), ['store_id' => $this->store->id, 'rows' => [$id => ['mode' => 'fixed', 'qty' => '40', 'was_mode' => 'fixed', 'was_qty' => '40']]])->assertSessionHasNoErrors();
        $this->assertSame([100, 10, 30, 60], $this->now());

        $this->put(route('panel.online_allotments.update'), ['store_id' => $this->store->id, 'rows' => [$id => ['qty' => '95'] + $row]])->assertSessionHasErrors("rows.$id.qty");
    }

    public function test_another_business_stays_out(): void
    {
        $this->give(OnlineMath::FIXED, 40);
        $row = $this->hold(10);
        $mine = $this->item;

        $other = $this->signInOwner('retail');
        $this->get(route('panel.stock_reservations.index', ['status' => 'all']))->assertOk()->assertDontSee('ORD-26-00001');
        $this->post(route('panel.stock_reservations.release', $row), ['close_reason' => 'অন্যের মাল'])->assertNotFound();
        $this->put(route('panel.online_allotments.update'), [
            'store_id' => Stores::ensureDefault($other['business'])->id, 'rows' => [(string) $mine->id => ['mode' => 'shared', 'was_mode' => 'off']],
        ])->assertSessionHas('error');
        $this->assertSame(StockReservation::HELD, $row->fresh()?->status ?? StockReservation::withoutGlobalScope('business')->find($row->id)->status);
    }

    public function test_release_by_hand_needs_a_reason_and_a_manager(): void
    {
        $this->give(OnlineMath::FIXED, 40);
        $row = $this->hold(10);

        $this->post(route('panel.stock_reservations.release', $row), ['close_reason' => ''])->assertSessionHasErrors('close_reason');
        $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.stock_reservations.index'))->assertOk()->assertSee('ORD-26-00001');
        $this->post(route('panel.stock_reservations.release', $row), ['close_reason' => 'ভুল করে রাখা'])->assertForbidden();

        $this->signInStaff($this->business, 'manager');
        $this->post(route('panel.stock_reservations.release', $row), ['close_reason' => 'ভুল করে রাখা'])->assertSessionHas('success');
        $this->assertSame([100, 0, 40, 60], $this->now());
    }

    public function test_counting_less_is_never_refused(): void
    {
        $this->give(OnlineMath::FIXED, 40);
        Adjustments::create($this->business, 'count', ['item_id' => $this->item->id, 'store_id' => $this->store->id, 'qty' => '30', 'unit_id' => $this->kg(), 'reason' => 'গুনে মেলানো', 'date' => now()->toDateString()]);
        $this->assertSame([30, 0, 30, 0], $this->now());
    }
}
