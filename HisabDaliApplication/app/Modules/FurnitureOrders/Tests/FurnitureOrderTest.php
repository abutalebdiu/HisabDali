<?php

namespace App\Modules\FurnitureOrders\Tests;

use App\Modules\DataExports\Support\ExportSets;
use App\Modules\DataRetention\Database\Seeders\DataClassSeeder;
use App\Modules\DataRetention\Models\DataClass;
use App\Modules\FurnitureOrders\Models\FurnitureOrder;
use App\Modules\FurnitureOrders\Support\FurnitureMoney;
use App\Modules\FurnitureOrders\Support\FurnitureOrders;
use App\Modules\FurnitureOrders\Support\OrderBook;
use App\Modules\Sales\Support\SalesException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M71.01 Quotes and orders: written once, changed until the bill, the steps, a copy. Added by hand (batch 42). */
class FurnitureOrderTest extends TestCase
{
    use OrderSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOrders();
    }

    public function test_a_quote_for_a_passer_by_becomes_an_order(): void
    {
        $data = $this->typed(['quote' => true, 'party_id' => null, 'name' => 'রফিক', 'valid_until' => '2027-01-20', 'place' => 'মিরপুর ১০']);
        unset($data['pieces'][1]['price_paisa']);
        $quote = FurnitureOrders::create($this->shop, $data, $this->by);
        $this->assertSame((string) $quote->id, (string) FurnitureOrders::create($this->shop, $data, $this->by)->id);
        $this->assertSame([FurnitureOrder::QUOTE, 'planned', null, 'রফিক', 4000000], [$quote->state, $quote->operation->status, $quote->party_id, $quote->customer(), $quote->total_paisa]);
        $this->assertStringStartsWith('UO', $quote->code());
        // Name and place are not readable in the table.
        $row = DB::table('furniture_orders')->first();
        $this->assertStringNotContainsString('রফিক', (string) $row->buyer_name);
        $this->assertStringNotContainsString('মিরপুর', (string) $row->place);
        $this->assertStringNotContainsString('রফিক', (string) $quote->operation->title);

        $this->refused('not_ordered', fn () => FurnitureMoney::take($quote, $this->form(['amount' => '100']), $this->by));
        $this->refused('price', fn () => FurnitureOrders::order($quote, [], $this->by));
        $pieces = $quote->pieces->map(fn ($p) => ['id' => (string) $p->id, 'price_paisa' => $p->price_paisa ?? 500000] + $p->only(['what', 'qty', 'wood', 'length', 'width', 'unit', 'finish']))->all();
        FurnitureOrders::change($quote, ['pieces' => $pieces, 'name' => 'রফিক', 'reason' => 'চেয়ারের দাম বসল'], $this->by);
        FurnitureOrders::order($quote, ['mobile' => '01811222333'], $this->by);
        $order = $quote->fresh(['party']);
        $this->assertSame([FurnitureOrder::ORDERED, null, 'রফিক', '2027-01-16', 5000000], [$order->state, $order->buyer_name, $order->party->name, $order->ordered_on->toDateString(), $order->total_paisa]);
        // Pressed twice: once.
        FurnitureOrders::order($order, [], $this->by);
        $this->assertSame(1, OrderBook::quotes($this->shop, 'answered')->count());
        $this->assertSame(0, OrderBook::quotes($this->shop, 'open')->count());
        $change = $order->changes()->sole();
        $this->assertSame([4000000, 5000000, 'চেয়ারের দাম বসল', $this->by], [$change->before['total'], $change->after['total'], $change->reason, (string) $change->created_by]);
    }

    public function test_an_order_needs_a_customer_and_prices(): void
    {
        $this->refused('party_name', fn () => $this->order(['party_id' => null]));
        $this->refused('pieces', fn () => $this->order(['pieces' => [['qty' => 1]]]));
        $this->refused('price', fn () => $this->order(['pieces' => [['what' => 'খাট']]]));
        $this->refused('what', fn () => $this->order(['pieces' => [['wood' => 'সেগুন', 'price_paisa' => 100]]]));
        $this->refused('qty', fn () => $this->order(['pieces' => [['what' => 'খাট', 'qty' => 0, 'price_paisa' => 100]]]));
        $this->refused('discount_over', fn () => $this->order(['discount_type' => 'amount', 'discount_value' => '50001']));
        $this->refused('valid_past', fn () => $this->order(['quote' => true, 'valid_until' => '2027-01-15']));
        $this->assertSame(0, FurnitureOrder::query()->count());
        $this->assertSame(0, DB::table('operations')->where('operation_type', 'furniture_order')->count());
    }

    public function test_the_work_goes_on_and_back(): void
    {
        $order = $this->order();
        FurnitureOrders::step($order, FurnitureOrder::MAKING);
        $this->clock('2027-01-20 11:00');
        FurnitureOrders::step($order, FurnitureOrder::MAKING);
        $this->assertSame(['making', 'active', '2027-01-16'], [$order->state, $order->fresh()->operation->status, $order->fresh()->started_on->toDateString()]);
        FurnitureOrders::step($order, FurnitureOrder::READY);
        $this->assertSame(['ready', '2027-01-20'], [$order->state, $order->fresh()->finished_on->toDateString()]);
        $this->assertSame(1, OrderBook::ready($this->shop)->count());
        FurnitureOrders::step($order, FurnitureOrder::ORDERED);
        $this->assertSame(['ordered', 'planned', null, null], [$order->state, $order->fresh()->operation->status, $order->fresh()->started_on, $order->fresh()->finished_on]);
        $this->refused('state', fn () => FurnitureOrders::step($order, FurnitureOrder::DELIVERED));
        $this->refused('bill_first', fn () => FurnitureOrders::deliver($order));

        FurnitureOrders::fits($order, true, $this->by);
        $this->assertSame(['2027-01-20', $this->by], [$order->fresh()->fits_on->toDateString(), (string) $order->fresh()->fits_by]);
        FurnitureOrders::fits($order, false, $this->by);
        $this->assertNull($order->fresh()->fits_on);
        $this->clock('2027-02-01 11:00');
        $this->assertSame([1, 1], [FurnitureOrders::late($this->shop)->count(), OrderBook::orders($this->shop, 'late')->count()]);
        $this->assertSame(1, OrderBook::orders($this->shop, 'open')->count());
    }

    public function test_a_change_after_the_bill_is_refused_and_prices_stay_for_who_does_not_see_them(): void
    {
        $order = $this->order(['discount_type' => 'percent', 'discount_value' => '10']);
        $this->assertSame([5000000, 500000, 4500000], [$order->goods_paisa, $order->discount_paisa, $order->total_paisa]);
        // Somebody without the sums changes a size: no price is in what was sent.
        $pieces = $order->pieces->map(fn ($p) => ['id' => (string) $p->id, 'what' => $p->what, 'qty' => $p->qty, 'length' => '৬ ফুট ৭ ইঞ্চি'])->all();
        FurnitureOrders::change($order, ['pieces' => $pieces], $this->by);
        $this->assertSame([4500000, 4000000], [$order->fresh()->total_paisa, $order->fresh()->pieces->first()->price_paisa]);
        $this->assertSame((string) $pieces[0]['id'], (string) $order->fresh()->pieces->first()->id);
        $this->assertStringNotContainsString('ইঞ্চি ইঞ্চি', $order->fresh()->pieces->first()->size());
        // A new thing without a price, in an order: refused.
        $this->refused('price', fn () => FurnitureOrders::change($order, ['pieces' => [...$pieces, ['what' => 'টেবিল', 'qty' => 1]]], $this->by));
        // One is left out.
        FurnitureOrders::change($order, ['pieces' => [$pieces[0], ['gone' => true] + $pieces[1]]], $this->by);
        $this->assertSame([1, 3600000], [$order->fresh()->pieces->count(), $order->fresh()->total_paisa]);

        FurnitureMoney::bill($order, $this->form(), $this->by);
        $this->refused('billed', fn () => FurnitureOrders::change($order, ['note' => 'x'], $this->by));
        $this->refused('billed', fn () => FurnitureOrders::step($order, FurnitureOrder::DELIVERED));
    }

    public function test_a_discount_stays_within_the_limit_of_the_person(): void
    {
        $staff = $this->signInStaff($this->shop, 'data_entry');
        $this->expectException(SalesException::class);
        FurnitureOrders::create($this->shop, $this->typed(['discount_type' => 'percent', 'discount_value' => '20']), (string) $staff->getKey());
    }

    public function test_a_copy_and_a_quote_that_was_not_taken(): void
    {
        $order = $this->order(['discount_type' => 'amount', 'discount_value' => '1000', 'note' => 'গোলাপ নকশা']);
        $key = (string) Str::uuid();
        $copy = FurnitureOrders::copy($this->shop, $order, $key, $this->by);
        $this->assertSame((string) $copy->id, (string) FurnitureOrders::copy($this->shop, $order, $key, $this->by)->id);
        $this->assertSame([FurnitureOrder::QUOTE, (string) $this->hasan->id, 5000000, null, 'গোলাপ নকশা'], [$copy->state, (string) $copy->party_id, $copy->total_paisa, $copy->ready_on, $copy->note]);
        FurnitureOrders::decline($copy, null);
        $this->assertSame([FurnitureOrder::CANCELLED, 'cancelled'], [$copy->state, $copy->fresh()->operation->status]);
        // It stands with the quotes, not with orders that were called off.
        $this->assertSame([1, 0], [OrderBook::quotes($this->shop, 'answered')->count(), OrderBook::orders($this->shop, 'cancelled')->count()]);
        $this->refused('state', fn () => FurnitureOrders::decline($order, null));
        $old = $this->order(['quote' => true, 'valid_until' => '2027-01-17']);
        $this->clock('2027-01-18 09:00');
        $this->assertSame([1, 0], [OrderBook::quotes($this->shop, 'old')->count(), OrderBook::quotes($this->shop, 'open')->count()]);
        // One whose day is over can still be ordered, and changed without another day.
        FurnitureOrders::change($old, ['note' => 'দাম একই থাকল'], $this->by);
        FurnitureOrders::order($old, [], $this->by);
        $this->assertSame(FurnitureOrder::ORDERED, $old->fresh()->state);
    }

    public function test_what_leaves_with_the_data_of_the_owner(): void
    {
        $this->seed(DataClassSeeder::class);
        $named = DataClass::query()->pluck('tables')->flatMap(fn (?string $t) => array_map(trim(...), explode(',', (string) $t)))->all();
        $this->assertSame([], array_values(array_diff(['furniture_orders', 'furniture_order_pieces', 'furniture_order_photos', 'furniture_order_changes'], $named)));
        $this->order(['place' => 'মিরপুর ১০']);
        $sets = collect(ExportSets::business($this->shop)['sets'])->keyBy('key');

        foreach (['furniture_orders', 'furniture_order_pieces', 'furniture_order_photos', 'furniture_order_changes', 'sale_plans'] as $key) {
            $this->assertTrue($sets->has($key), $key);
        }

        $this->assertSame([], array_values(array_intersect(['place', 'buyer_name', 'form_key'], array_diff($sets['furniture_orders']['columns'], $sets['furniture_orders']['drop']))));
    }
}
