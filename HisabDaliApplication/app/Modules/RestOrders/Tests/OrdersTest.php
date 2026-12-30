<?php

namespace App\Modules\RestOrders\Tests;

use App\Modules\Parties\Models\Party;
use App\Modules\RestKitchen\Models\RestSlip;
use App\Modules\RestKitchen\Support\Slips;
use App\Modules\RestMenu\Support\MenuBook;
use App\Modules\RestOrders\Models\RestOrder;
use App\Modules\RestOrders\Support\Floor;
use App\Modules\RestOrders\Support\Orders;
use App\Modules\RestOrders\Support\OrderSettings;
use App\Modules\RestTables\Support\Tables;
use App\Modules\RestWaiters\Support\Waiters;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M82.02 Orders: numbers, changing, slips, calling off, moving, joining, bills. Added by hand (batch 46). */
class OrdersTest extends TestCase
{
    use RestSetup;

    public function test_numbers_run_and_a_form_counts_once(): void
    {
        $key = (string) Str::uuid();
        $first = $this->order(more: ['form_key' => $key]);
        $again = $this->order(['curry' => 9], 2, ['form_key' => $key]);
        $this->assertTrue($first->is($again));
        $this->assertSame([1, 1, 2, 38000], [$first->token, $first->number, $first->lines->count(), $first->foodPaisa()]);

        $add = (string) Str::uuid();
        Orders::add($first, $this->rows(['full' => 1]), $add);
        Orders::add($first, $this->rows(['full' => 1]), $add);
        $this->assertSame(3, $this->lineOf($first, 'full')->qty);
        // Other words for the cook are a line of their own.
        Orders::add($first, [['item_id' => $this->food['full'], 'qty' => 1, 'note' => 'ঝাল কম']]);
        $this->assertSame(3, $first->lines()->count());

        $this->clockAt('2027-01-15 09:00');
        $next = $this->order();
        $this->assertSame([1, 2], [$next->token, $next->number]);
    }

    public function test_the_price_of_the_order_stays_when_the_menu_changes(): void
    {
        $order = $this->order(['full' => 1]);
        DB::table('items')->where('id', $this->food['full'])->update(['sell_price' => '200']);
        Orders::add($order, $this->rows(['full' => 1]));
        $this->assertSame([[18000, 1], [20000, 1]], $order->lines()->get()->map(fn ($l) => [$l->price_paisa, $l->qty])->all());
    }

    public function test_what_an_order_refuses(): void
    {
        $this->assertSame('empty', $this->refusal(fn () => Orders::open($this->business, ['kind' => 'parcel', 'rows' => []], (string) $this->user->id)));
        $this->assertSame('table', $this->refusal(fn () => Orders::open($this->business, ['kind' => 'table', 'table_id' => (string) Str::uuid()], (string) $this->user->id)));
        $this->assertSame('dish', $this->refusal(fn () => $this->order(more: ['rows' => [['item_id' => (string) Str::uuid(), 'qty' => 1]]])));
        $this->assertSame('qty', $this->refusal(fn () => $this->order(['full' => 1000])));
        $this->assertSame('no_mobile', $this->refusal(fn () => $this->order(more: ['note' => 'ফোন ০১৭১২-৩৪৫৬৭৮'])));
        MenuBook::out($this->dishes['biryani'], true);
        $this->assertSame('out', $this->refusal(fn () => $this->order(['half' => 1])));
        $this->clockAt('2027-01-15 09:00');
        $this->assertNull($this->refusal(fn () => $this->order(['half' => 1])));
        DB::table('items')->where('id', $this->food['curry'])->update(['sell_price' => null]);
        $this->assertSame('no_price', $this->refusal(fn () => $this->order(['curry' => 1])));
        Tables::switch($this->tables[3], false);
        $this->assertSame('table', $this->refusal(fn () => $this->order(table: 3)));
    }

    public function test_a_slip_holds_only_what_is_new_and_goes_to_the_kitchen(): void
    {
        $order = $this->order(['full' => 2, 'half' => 1, 'water' => 3]);
        $slip = Orders::send($order, (string) $this->user->id);
        $this->assertSame([['Biryani', 2, 0], [DB::table('items')->where('id', $this->food['half'])->value('name'), 1, 0]], $this->onSlip($slip));
        $this->assertNull(Orders::send($order));
        Orders::add($order, $this->rows(['full' => 1, 'water' => 1]));
        $second = Orders::send($order);
        $this->assertSame([2, [['Biryani', 1, 0]]], [$second->no, $this->onSlip($second)]);
    }

    public function test_changing_is_free_until_it_was_sent(): void
    {
        $order = $this->order(['full' => 2, 'curry' => 1]);
        Orders::change($order, $this->lineOf($order, 'full'), 5, 'ঝাল কম');
        Orders::change($order, $this->lineOf($order, 'curry'), 0, null);
        $this->assertSame([[5, 'ঝাল কম']], $order->lines()->get()->map(fn ($l) => [$l->qty, $l->note])->all());
        Orders::send($order);
        $this->assertSame('sent', $this->refusal(fn () => Orders::change($order, $this->lineOf($order, 'full'), 4, null)));
        Orders::change($order, $this->lineOf($order, 'full'), 6, 'ঝাল কম');
        $this->assertSame(1, RestSlip::query()->count());
        // Other words for food that is in the kitchen: a slip says so.
        Orders::change($order, $this->lineOf($order, 'full'), 6, 'ঝাল বেশি');
        $slip = $order->slips()->where('kind', 'change')->sole();
        $this->assertSame([5, 'ঝাল বেশি'], [$slip->lines[0]->qty, $slip->lines[0]->note]);
    }

    public function test_calling_off_after_it_was_sent_makes_a_slip_and_strikes_the_first(): void
    {
        $order = $this->order(['full' => 3, 'water' => 2]);
        $slip = Orders::send($order);
        $this->off($order, 'full', 1);
        $this->assertSame([['Biryani', 3, 1]], $this->onSlip($slip));
        $this->assertSame([['Biryani', 1, 0]], $this->onSlip($order->slips()->where('kind', 'cancel')->sole()));
        $this->assertSame([2, 'waiting'], [$this->lineOf($order, 'full')->live(), $slip->fresh()->state]);
        // Water was never at the kitchen: it goes without a slip.
        $this->off($order, 'water', 2);
        $this->assertSame(1, $order->lines()->count());
        $this->assertSame('cancel_much', $this->refusal(fn () => $this->off($order, 'full', 3)));
        // One that was not sent yet comes off first.
        Orders::add($order, $this->rows(['full' => 1]));
        $this->off($order, 'full', 2);
        $line = $this->lineOf($order, 'full');
        $this->assertSame([3, 3, 2, 1, 0], [$line->qty, $line->qty_sent, $line->qty_cancelled, $line->live(), $line->unsent()]);
        $this->off($order, 'full', 1);
        // Nothing is left on the slip: it leaves the kitchen by itself.
        $this->assertSame(['served', null], [$slip->fresh()->state, $slip->fresh()->ready_at]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'service.restaurant.order.line_cancelled']);
        // Ordered again after all was called off: a line of its own.
        Orders::add($order, $this->rows(['full' => 1]));
        $this->assertSame([['Biryani', 1, 0]], $this->onSlip(Orders::send($order)));
    }

    public function test_a_whole_order_is_called_off_only_while_nothing_is_billed(): void
    {
        $order = $this->order(['full' => 2, 'curry' => 1]);
        Orders::send($order);
        $bill = $this->voucherId();
        Orders::billed($order, [(string) $this->lineOf($order, 'curry')->id => 1], $bill);
        $this->assertSame('billed', $this->refusal(fn () => Orders::cancel($order, 'চলে গেছেন')));
        Orders::unbilled($bill);
        Orders::cancel($order, 'চলে গেছেন');
        $this->assertSame(['cancelled', 0], [$order->state, $order->foodPaisa()]);
        $this->assertCount(2, $order->slips()->where('kind', 'cancel')->sole()->lines);
        $this->assertSame('closed', $this->refusal(fn () => Orders::add($order, $this->rows(['full' => 1]))));
        $this->assertSame(0, Floor::of($this->business)['busy']);
    }

    public function test_an_order_is_billed_in_parts_and_opens_again(): void
    {
        $order = $this->order(['full' => 3, 'water' => 1]);
        [$full, $water] = [(string) $this->lineOf($order, 'full')->id, (string) $this->lineOf($order, 'water')->id];
        [$a, $b] = [$this->voucherId(), $this->voucherId()];
        Orders::billed($order, [$full => 2], $a);
        Orders::billed($order, [$full => 2], $a);
        $this->assertSame(['open', 1, 20000], [$order->state, Orders::owed($order)->firstWhere('id', $full)->open(), $order->owedPaisa()]);
        $this->assertSame('bill_much', $this->refusal(fn () => Orders::billed($order, [$full => 2], $b)));
        $this->assertSame('sent', $this->refusal(fn () => Orders::change($order, $this->lineOf($order, 'full'), 1, null)));
        Orders::billed($order, [$full => 1, $water => 1], $b);
        $this->assertSame('billed', $order->state);
        $this->assertNotNull($order->closed_at);
        // Paid first, cooked after: what was not sent still can be.
        $this->assertSame([['Biryani', 3, 0]], $this->onSlip(Orders::send($order)));
        Orders::unbilled($a);
        $this->assertNull(Orders::unbilled($a));
        $this->assertSame(['open', 2, 36000], [$order->fresh()->state, $this->lineOf($order, 'full')->open(), $order->fresh('lines')->owedPaisa()]);
        // The last thing that is owed goes: all that stands is billed.
        $this->off($order, 'full', 2);
        $this->assertSame('billed', $order->state);
    }

    public function test_moving_and_putting_tables_together(): void
    {
        $a = $this->order(['full' => 1], 1, ['guests' => 2]);
        $b = $this->order(['full' => 2], 2, ['guests' => 3]);
        $slip = Orders::send($a);
        Orders::move($a, $this->tables[2]);
        // Two orders at one table: the floor shows both.
        $floor = Floor::of($this->business);
        $this->assertSame([1, 2], [$floor['busy'], $floor['places']['নিচতলা'][1]->orders->count()]);
        $this->assertSame('same', $this->refusal(fn () => Orders::join($a, $a)));
        Orders::join($a, $b);
        $this->assertSame([5, 54000, 2], [$b->fresh()->guests, $b->fresh('lines')->foodPaisa(), $b->lines()->count()]);
        $this->assertSame([(string) $b->id, 'cancelled', (string) $b->id], [(string) $a->fresh()->joined_into, $a->fresh()->state, (string) $slip->fresh()->order_id]);
        $this->assertSame(2, Orders::send($b)->lines[0]->qty);
    }

    public function test_the_waiter_who_signs_in_is_chosen_and_a_customer_is_added(): void
    {
        $waiter = Waiters::add($this->business, ['name' => 'Karim', 'user_id' => (string) $this->user->id], (string) $this->user->id);
        $this->assertSame((string) $waiter->id, (string) $this->order()->waiter_id);
        OrderSettings::save($this->business, ['delivery_customer' => true]);
        $send = fn (array $more) => Orders::open($this->business, $more + ['kind' => 'delivery', 'rows' => $this->rows(['full' => 1])], (string) $this->user->id);
        $this->assertSame('need_customer', $this->refusal(fn () => $send([])));
        $order = $send(['customer_name' => 'রহিমা বেগম', 'customer_mobile' => '01712345678', 'goes_to' => 'বাজার রোড']);
        $this->assertSame([(string) Party::query()->where('mobile', '01712345678')->sole()->id, 'বাজার রোড'], [(string) $order->party_id, $order->goes_to]);
        $this->assertSame('customer_there', $this->refusal(fn () => $send(['customer_name' => 'অন্য কেউ', 'customer_mobile' => '01712345678'])));
        Waiters::switch($waiter, false);
        $this->assertSame('waiter', $this->refusal(fn () => $this->order(more: ['waiter_id' => (string) $waiter->id])));
        // Who has an order keeps the name on it.
        $old = RestOrder::query()->where('waiter_id', $waiter->id)->firstOrFail();
        Orders::details($old, ['guests' => 4]);
        $this->assertSame([(string) $waiter->id, 4], [(string) $old->fresh()->waiter_id, $old->fresh()->guests]);
    }

    public function test_the_floor_asks_the_same_few_questions_for_many_orders(): void
    {
        $ask = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            Floor::of($this->business);
            Slips::waiting($this->business);

            return tap(count(DB::getQueryLog()), fn () => DB::disableQueryLog());
        };
        Orders::send($this->order());
        $few = $ask();

        foreach (range(1, 6) as $i) {
            Orders::send($this->order(['full' => 1, 'curry' => 1], 1 + $i % 3));
        }

        $this->assertSame($few, $ask());
    }

    public function test_a_paid_parcel_stays_on_the_floor_until_it_is_given(): void
    {
        $order = Orders::open($this->business, ['kind' => 'parcel', 'rows' => $this->rows(['full' => 1])], (string) $this->user->id);
        $slip = Orders::send($order);
        Orders::billed($order, [(string) $this->lineOf($order, 'full')->id => 1], $this->voucherId());
        $this->assertCount(1, Floor::of($this->business)['away']);
        Slips::to($slip, 'served');
        $this->assertCount(0, Floor::of($this->business)['away']);
    }

    public function test_names_and_words_go_with_the_account(): void
    {
        $waiter = Waiters::add($this->business, ['name' => 'Karim', 'user_id' => (string) $this->user->id], (string) $this->user->id);
        $order = $this->order(more: ['note' => 'জানালার পাশে', 'rows' => [['item_id' => $this->food['full'], 'qty' => 2, 'note' => 'ঝাল কম']]]);
        Orders::send($order);
        $this->off($order, 'full', 1);
        Orders::forget((string) $this->user->id);
        $this->assertSame(['Karim', null, 'জানালার পাশে'], [$waiter->fresh()->name, $waiter->fresh()->user_id, $order->fresh()->note]);
        DB::table('businesses')->where('id', $this->business->id)->update(['status' => 'closed']);
        Orders::forget((string) $this->user->id);
        $this->assertSame(['-', null, 0, 0], [$waiter->fresh()->name, $order->fresh()->note, DB::table('rest_slip_lines')->whereNotNull('note')->count(), DB::table('rest_slips')->whereNotNull('reason')->count()]);
    }

    public function test_food_that_was_cooked_already_is_counted_as_wasted(): void
    {
        $order = $this->order(['full' => 3, 'curry' => 1]);
        Orders::send($order);
        $this->off($order, 'full', 1);
        $this->assertSame(0, DB::table('rest_wastes')->count());
        $this->off($order, 'full', 1, true);
        Orders::cancel($order, 'চলে গেছেন', true, (string) $this->user->id);
        $rows = DB::table('rest_wastes')->where('order_id', $order->id)->orderBy('created_at')->get()->map(fn ($r) => [(string) $r->item_id, (int) $r->qty])->sort()->values()->all();
        $this->assertEqualsCanonicalizing([[$this->food['full'], 1], [$this->food['full'], 1], [$this->food['curry'], 1]], $rows);
    }
}
