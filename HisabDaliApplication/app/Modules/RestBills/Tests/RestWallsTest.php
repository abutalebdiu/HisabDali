<?php

namespace App\Modules\RestBills\Tests;

use App\Models\Business;
use App\Modules\RestKitchen\Models\RestSlip;
use App\Modules\RestMarket\Models\RestBuyRow;
use App\Modules\RestMarket\Support\Markets;
use App\Modules\RestMenu\Support\MenuBook;
use App\Modules\RestOrders\Models\RestOrder;
use App\Modules\RestOrders\Support\Orders;
use App\Modules\RestTables\Support\Tables;
use App\Modules\RestWaiters\Models\RestWaiter;
use App\Modules\RestWaste\Support\Waste;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M82 The wall between two houses: an id of the other one, in the address or in any field of a form, opens nothing, writes nothing and is kept nowhere. Added by hand (batch 46). */
class RestWallsTest extends TestCase
{
    use BillSetup;

    public function test_no_id_of_another_house_goes_through(): void
    {
        $me = (string) $this->user->id;
        $order = $this->order(['kacchi' => 2, 'dal' => 1], ['kind' => 'delivery', 'table_id' => null, 'customer_name' => 'Rahima', 'customer_mobile' => '01712345678']);
        $slip = Orders::send($order);
        $open = $this->order(['dal' => 1]);
        $bill = $this->bill($order);
        $market = Markets::write($this->business, ['day' => '2027-01-20', 'form_key' => (string) Str::uuid(), 'account_id' => $this->cash(), 'who' => 'Bazar', 'goods' => [['name' => 'Fish', 'qty' => '4', 'paisa' => 1600_00, 'unit_id' => (string) DB::table('units')->where('key', 'kg')->value('id'), 'new' => true]]], $me);
        $waste = Waste::write($this->business, ['day' => '2027-01-20', 'form_key' => (string) Str::uuid(), 'reason' => 'spoilt', 'goods' => [['item_id' => $this->goods['rice'], 'qty' => '1']]], $me)->first();
        $list = tap((new RestBuyRow)->forceFill(['business_id' => $this->business->id, 'words' => 'Salt']))->save();
        $dish = $this->dish['kacchi'];
        $size = $dish->sizes()->first();
        $line = (string) $open->lines()->value('id');
        [$rice, $kacchi, $cash, $party, $table] = [$this->goods['rice'], $this->goods['kacchi'], $this->cash(), (string) $order->party_id, (string) $this->tables[1]->id];
        $there = $this->business;
        $before = $this->rowsOf($there);

        // The other house, with a dish, a table, an order and a waiter of its own.
        [$other, $b] = $this->owner('restaurant');
        $this->kitchenOn($b);
        $you = (string) $other->id;
        $mine = MenuBook::add($b, ['name' => 'Khichuri', 'section_new' => 'Rice', 'kind' => 'cooked', 'unit' => 'plate', 'sizes' => [['size' => 'full', 'price' => '80']]], $you);
        $myItem = (string) $mine->sizes()->value('item_id');
        $myTable = Tables::many($b, ['from' => '1', 'to' => '2', 'seats' => 4], $you)[0];
        $myOrder = Orders::open($b, ['kind' => 'table', 'table_id' => (string) $myTable->id, 'rows' => [['item_id' => $myItem, 'qty' => 2]]], $you);
        $key = fn () => ['form_key' => (string) Str::uuid()];

        // By the address.
        foreach (['rest_menu.edit' => $dish->id, 'rest_recipes.show' => $dish->id, 'rest_recipes.edit' => $dish->id, 'rest_tables.edit' => $table, 'rest_waiters.edit' => $this->waiter->id, 'rest_orders.show' => $order->id, 'rest_orders.more' => $open->id,
            'rest_kitchen.print' => $slip->id, 'rest_bills.show' => $bill->id, 'rest_bills.receipt' => $bill->id, 'rest_bills.create' => $open->id, 'rest_market.show' => $market->id] as $route => $id) {
            $r = $this->get(route('panel.'.$route, $id));
            $this->assertSame(404, $r->status(), $route.' '.$r->headers->get('Location'));
        }
        $good = ['name' => 'Taken', 'section_new' => 'New', 'kind' => 'cooked', 'unit' => 'plate', 'sizes' => [['id' => (string) $size->id, 'size' => 'full', 'price' => '1', 'share' => '1']]];
        foreach ([['put', 'rest_menu.update', $dish->id, $good], ['post', 'rest_menu.state', $dish->id, ['state' => 'stopped', 'active' => '0']], ['delete', 'rest_menu.destroy', $dish->id, []], ['post', 'rest_menu.out', $dish->id, ['out' => '1']],
            ['put', 'rest_menu.sections.update', $dish->section_id, ['name' => 'Mine']], ['delete', 'rest_menu.sections.destroy', $dish->section_id, []],
            ['put', 'rest_recipes.update', $dish->id, ['yield_qty' => '5', 'lines' => [['item_id' => $myItem, 'qty' => '1', 'unit_id' => (string) DB::table('units')->where('key', 'kg')->value('id')]]]], ['post', 'rest_recipes.stop', $dish->id, []], ['post', 'rest_recipes.material', $dish->id, ['raw_name' => 'Oil', 'raw_unit' => 'kg']],
            ['put', 'rest_tables.update', $table, ['name' => 'Mine']], ['post', 'rest_tables.state', $table, ['active' => '0']], ['put', 'rest_waiters.update', $this->waiter->id, ['name' => 'Mine']], ['post', 'rest_waiters.state', $this->waiter->id, ['active' => '0']],
            ['post', 'rest_orders.send', $open->id, []], ['post', 'rest_orders.cancel', $open->id, ['reason' => 'x']], ['post', 'rest_orders.details', $open->id, ['note' => 'x']], ['post', 'rest_orders.add', $open->id, $key() + ['q' => [$myItem => '1']]], ['post', 'rest_orders.move', $open->id, ['to' => $myTable->id]], ['post', 'rest_orders.join', $open->id, ['into' => $myOrder->id]],
            ['post', 'rest_orders.lines.change', [$open->id, $line], ['qty' => 5]], ['post', 'rest_orders.lines.change', [$myOrder->id, $line], ['qty' => 5]], ['post', 'rest_orders.lines.cancel', [$myOrder->id, $line], ['qty' => 1, 'reason' => 'x']],
            ['post', 'rest_kitchen.to', $slip->id, ['to' => 'ready']], ['post', 'rest_bills.store', $open->id, $key()], ['post', 'rest_bills.draft', $open->id, $key()], ['post', 'rest_bills.undo', $bill->id, ['reason' => 'Wrong table was billed']],
            ['post', 'rest_market.undo', $market->id, ['reason' => 'Not mine at all']], ['post', 'rest_waste.undo', $waste->id, ['why' => 'Not mine at all']]] as [$verb, $route, $id, $data]) {
            $this->assertSame(404, $this->{$verb}(route('panel.'.$route, $id), $data)->status(), $route);
        }

        // In the fields of a form of its own.
        $goodRow = fn (array $size) => ['name' => 'Khichuri', 'section_new' => 'Rice', 'sizes' => [$size + ['size' => 'full', 'price' => '80', 'share' => '1']]];
        $pay = ['payments' => [['account_id' => $cash, 'amount' => '160']]];
        foreach ([['post', 'rest_menu.store', [], ['section_id' => (string) $dish->section_id, 'section_new' => null, 'name' => 'Other', 'sizes' => [['size' => 'full', 'price' => '5', 'share' => '1']]] + $good],
            ['put', 'rest_menu.update', $mine->id, $goodRow(['id' => (string) $size->id])], ['put', 'rest_menu.prices.save', [], ['prices' => [(string) $size->id => '1', (string) $size->item_id => '1']]],
            ['post', 'rest_menu.take', [], ['item_id' => $rice, 'section_new' => 'Rice', 'price' => '5', 'kind' => 'bought', 'size' => 'full']], ['post', 'rest_menu.paste.save', [], ['text' => 'Dim 20', 'section_id' => (string) $dish->section_id, 'kind' => 'cooked', 'unit' => 'plate', 'save' => '1']],
            ['put', 'rest_recipes.update', $mine->id, ['yield_qty' => '5', 'lines' => [['item_id' => $rice, 'qty' => '1', 'unit_id' => (string) DB::table('units')->where('key', 'kg')->value('id')]]]],
            ['post', 'dish_uses.cut', [], ['item_id' => $kacchi]], ['post', 'dish_uses.leave', [], ['item_id' => $kacchi]],
            ['post', 'rest_waiters.store', [], ['name' => 'Spy', 'user_id' => $me]],
            ['post', 'rest_orders.store', [], $key() + ['kind' => 'table', 'table_id' => $table, 'q' => [$myItem => '1']]], ['post', 'rest_orders.store', [], $key() + ['kind' => 'parcel', 'q' => [$kacchi => '1']]],
            ['post', 'rest_orders.store', [], $key() + ['kind' => 'parcel', 'waiter_id' => (string) $this->waiter->id, 'q' => [$myItem => '1']]], ['post', 'rest_orders.store', [], $key() + ['kind' => 'parcel', 'party_id' => $party, 'q' => [$myItem => '1']]],
            ['post', 'rest_orders.add', $myOrder->id, $key() + ['q' => [$kacchi => '1']]], ['post', 'rest_orders.details', $myOrder->id, ['waiter_id' => (string) $this->waiter->id, 'party_id' => $party]],
            ['post', 'rest_orders.move', $myOrder->id, ['to' => $table]], ['post', 'rest_orders.join', $myOrder->id, ['into' => $open->id]],
            ['post', 'rest_bills.store', $myOrder->id, $key() + ['split' => '1', 'lines' => [$line => '1']]], ['post', 'rest_bills.store', $myOrder->id, $key() + $pay], ['post', 'rest_bills.store', $myOrder->id, $key() + ['party_id' => $party]],
            ['post', 'rest_bills.draft', $myOrder->id, $key() + ['party_id' => $party, 'split' => '1', 'lines' => [$line => '1']]],
            ['post', 'rest_bills.quick', [], $key() + $pay + ['kind' => 'parcel', 'q' => [$myItem => '1']]], ['post', 'rest_bills.quick', [], $key() + ['kind' => 'parcel', 'party_id' => $party, 'q' => [$kacchi => '1']]],
            ['post', 'rest_market.store', [], $key() + ['day' => '2027-01-20', 'paid' => 'all', 'account_id' => $cash, 'goods' => [['name' => 'Egg', 'qty' => '2', 'sum' => '20', 'new' => '1', 'unit_id' => (string) DB::table('units')->where('key', 'piece')->value('id')]]]],
            ['post', 'rest_market.store', [], $key() + ['day' => '2027-01-20', 'paid' => 'none', 'party_id' => $party, 'loose' => [['words' => 'Bags', 'sum' => '20']]]],
            ['post', 'rest_market.store', [], $key() + ['day' => '2027-01-20', 'paid' => 'all', 'loose' => [['words' => 'Bags', 'sum' => '20']], 'buy' => [(string) $list->id]]],
            ['post', 'rest_market.list.store', [], ['list' => [(string) $list->id => ['words' => 'Changed', 'bought' => '1']], 'low' => [$rice]]],
            ['post', 'rest_waste.store', [], $key() + ['day' => '2027-01-20', 'reason' => 'spoilt', 'goods' => [['item_id' => $rice, 'qty' => '1']]]], ['post', 'rest_waste.store', [], $key() + ['day' => '2027-01-20', 'reason' => 'spoilt', 'dishes' => [['item_id' => $kacchi, 'qty' => '1']]]]] as [$verb, $route, $id, $data]) {
            $this->assertLessThan(500, $this->{$verb}(route('panel.'.$route, $id), $data)->status(), $route);
        }

        // In the search of a page.
        foreach (['rest_orders.create' => ['table' => $table, 'kind' => 'table'], 'rest_waste.create' => ['order' => $order->id, 'item' => $rice, 'dish' => $dish->id], 'rest_menu.index' => ['section' => $dish->section_id], 'rest_market.create' => ['party' => $party, 'buy' => [$list->id]], 'rest_market.index' => ['party' => $party], 'rest_bills.index' => ['q' => $bill->id], 'rest_orders.day' => ['waiter' => $this->waiter->id]] as $route => $query) {
            $page = $this->get(route('panel.'.$route, $query));
            $this->assertLessThan(500, $page->status(), $route);
            foreach (['Kacchi', 'Meat', 'Rahima', 'Salt', 'Karim'] as $word) {
                $this->assertStringNotContainsString('>'.$word.'<', (string) $page->getContent(), $route);
            }
        }

        $this->assertSame($before, $this->rowsOf($there), 'something of the other house has changed');
        $here = json_encode($this->rowsOf($b), JSON_UNESCAPED_UNICODE);

        foreach (compact('rice', 'kacchi', 'cash', 'party', 'table', 'line') + ['dish' => $dish->id, 'section' => $dish->section_id, 'size' => $size->id, 'waiter' => $this->waiter->id, 'order' => $order->id, 'open' => $open->id, 'slip' => $slip->id, 'bill' => $bill->id, 'market' => $market->id, 'waste' => $waste->id, 'list' => $list->id] as $what => $id) {
            $at = strpos($here, (string) $id);
            $this->assertFalse($at, $what.' of the other house is kept here: '.($at === false ? '' : mb_strcut($here, max(0, $at - 200), 300)));
        }
        $this->assertSame(2, (int) RestOrder::query()->findOrFail($myOrder->id)->lines()->sum('qty'));
        $this->assertSame(0, RestSlip::query()->count() + RestWaiter::query()->whereNotNull('user_id')->count());
    }

    /** All that is written of a house, table by table. @return array<string, list<string>> */
    private function rowsOf(Business $b): array
    {
        $out = [];

        foreach (DB::select("select table_name from information_schema.columns where column_name = 'business_id' and table_schema = 'public' order by table_name") as $t) {
            $out[$t->table_name] = DB::table($t->table_name.' as t')->where('business_id', $b->id)->selectRaw('t::text as words')->pluck('words')->sort()->values()->all();
        }

        return array_filter($out);
    }
}
