<?php

namespace App\Modules\OrderChanges\Tests;

use App\Modules\Notifications\Models\Notification;
use App\Modules\OrderChanges\Models\OrderChange;
use App\Modules\OrderChanges\Support\OrderChanges;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\OrderDeadlines;
use App\Modules\SellerOrders\Support\SellerOrderException;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\ShopOrders\Tests\ShopOrderTestSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M17.08 The real weight or price before the goods leave: at once, or with the buyer's yes. Added by hand (batch 14). */
class OrderChangesTest extends TestCase
{
    use RefreshDatabase;
    use ShopOrderTestSetup;

    /** An accepted order of 5 kg: ৳550 and ৳50 delivery. */
    private function accepted(): SellerOrder
    {
        $this->add('5');

        return SellerOrders::accept($this->business, $this->place(600)->parts()->sole(), $this->ownerId);
    }

    /** @param array<string, mixed> $over */
    private function write(SellerOrder $part, string $qty, string $rate = '', array $over = [])
    {
        $line = (string) $part->lines->sole()->id;

        return $this->post(route('panel.seller_orders.change', $part), $over + ['qty' => [$line => $qty], 'rates' => [$line => $rate], 'change_reason' => 'weight']);
    }

    private function told(string $userId, string $type): int
    {
        return Notification::query()->withoutGlobalScopes()->where('user_id', $userId)->where('type', $type)->where('channel', 'in_app')->count();
    }

    /** @return array{0: int, 1: int, 2: string} items, total, kg */
    private function figures(SellerOrder $part): array
    {
        $part = SellerOrder::query()->withoutGlobalScope('business')->with('lines')->findOrFail($part->id);

        return [(int) $part->items_paisa, (int) $part->total_paisa, (string) $part->lines->sole()->qty];
    }

    public function test_a_little_less_is_written_at_once_and_the_buyer_is_told(): void
    {
        $buyer = $this->asBuyer();
        $part = $this->accepted();
        $before = $this->told((string) $buyer->id, 'order.for_buyer');
        $this->asSeller();
        $this->get(route('panel.seller_orders.show', $part))->assertOk()->assertSee(__('order_change.title'));
        $this->write($part, '৪.৮')->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame([52800, 57800, '4.800'], $this->figures($part));
        $line = $part->refresh()->load('lines')->lines->sole();
        $this->assertSame(['5.000', true], [(string) $line->ordered_qty, $line->isChanged()]);
        $this->assertSame(OrderChange::DONE, OrderChange::query()->sole()->state);
        $this->assertSame($before + 1, $this->told((string) $buyer->id, 'order.for_buyer'));

        // Small steps are counted from what was ordered: 4.70 is 6 % less.
        $this->write($part, '4.7')->assertSessionHasNoErrors();
        $this->assertSame([OrderChange::ASKED, 57800], [OrderChanges::current($part)->state, (int) $part->refresh()->total_paisa]);
    }

    public function test_much_less_waits_for_a_yes_and_nothing_moves_until_then(): void
    {
        $buyer = $this->asBuyer();
        $part = $this->accepted();
        $this->asSeller();
        $this->write($part, '3', '100')->assertSessionHasNoErrors();
        $this->assertSame([55000, 60000, '5.000'], $this->figures($part));
        $this->assertSame([100, 5], $this->stock());
        $this->write($part, '4')->assertSessionHas('error');
        $this->post(route('panel.seller_orders.pack', $part))->assertSessionHas('error');
        $this->assertSame(SellerOrder::ACCEPTED, $part->refresh()->state);
        $this->get(route('panel.seller_orders.show', $part))->assertOk()->assertSee(__('order_change.waits_title'));

        // A stranger cannot answer, the buyer can, once.
        $number = $part->shopOrder->number;
        $this->visitor();
        $this->post(route('shop.order.change', [$number, $part->number]), ['answer' => 'yes']);
        $this->assertSame([55000, 60000, '5.000'], $this->figures($part));
        $this->asBuyer($buyer);
        $this->get(route('shop.order', $number))->assertOk()->assertSee(__('order_change.buyer_title'))->assertSee('৳৩৫০.০০');
        $this->post(route('shop.order.change', [$number, $part->number]), ['answer' => 'maybe'])->assertSessionHasErrors('answer');
        $this->post(route('shop.order.change', [$number, $part->number]), ['answer' => 'yes'])->assertSessionHas('status');
        $this->post(route('shop.order.change', [$number, $part->number]), ['answer' => 'no'])->assertSessionHasErrors('order');
        $this->assertSame([30000, 35000, '3.000'], $this->figures($part));
        $this->assertSame([100, 3], $this->stock());
        $this->assertSame(1, $this->told($this->ownerId, 'order.change_answered'));
        $this->get(route('shop.order', $number))->assertOk()->assertDontSee(__('order_change.buyer_title'));

        // From here on everything goes by the real figures.
        SellerOrders::pack($this->business, $part, $this->ownerId);
        SellerOrders::handOver($this->business, $part, ['carrier_kind' => 'own'], $this->ownerId);
        $part = SellerOrders::delivered($this->business, $part, $this->cash, $this->ownerId);
        $this->assertSame([30000, 5000], [(int) $part->sale->total_paisa, (int) $part->deliverySale->total_paisa]);
        $this->assertSame([97, 0], $this->stock());
    }

    public function test_no_and_no_answer_leave_the_order_as_it_was(): void
    {
        $this->visitor();
        $part = $this->accepted();
        $number = $part->shopOrder->number;
        $line = (string) $part->lines->sole()->id;
        OrderChanges::write($this->business, $part, [$line => ['qty' => 2000]], 'short', null, $this->ownerId);
        $this->post(route('shop.order.change', [$number, $part->number]), ['answer' => 'no'])->assertSessionHas('status');
        $this->assertSame([[55000, 60000, '5.000'], [100, 5]], [$this->figures($part), $this->stock()]);

        // More than ordered also needs a yes, and the time for it ends.
        OrderChanges::write($this->business, $part, [$line => ['qty' => 5200]], 'weight', null, $this->ownerId);
        $this->travel(23)->hours();
        $this->assertSame(0, OrderChanges::lapse());
        $this->travel(2)->hours();
        OrderDeadlines::run();
        $this->assertSame([OrderChange::REFUSED, OrderChange::LAPSED], OrderChange::query()->withoutGlobalScopes()->orderBy('asked_at')->pluck('state')->all());
        $this->assertSame([55000, 60000, '5.000'], $this->figures($part));
        SellerOrders::pack($this->business, $part, $this->ownerId);
        $this->assertSame(SellerOrder::PACKED, $part->refresh()->state);
    }

    public function test_more_than_ordered_keeps_more_goods_when_there_are_any(): void
    {
        $this->visitor();
        $part = $this->accepted();
        $line = (string) $part->lines->sole()->id;
        OrderChanges::write($this->business, $part, [$line => ['qty' => 6000]], 'weight', null, $this->ownerId);
        OrderChanges::answer($part, true, null);
        $this->assertSame([[66000, 71000, '6.000'], [100, 6]], [$this->figures($part), $this->stock()]);

        OrderChanges::write($this->business, $part, [$line => ['qty' => 500000]], 'weight', null, $this->ownerId);

        try {
            OrderChanges::answer($part, true, null);
            $this->fail('There are only 100 kg.');
        } catch (SellerOrderException $e) {
            $this->assertNotSame('', $e->userMessage());
        }

        $this->assertSame([[66000, 71000, '6.000'], [100, 6]], [$this->figures($part), $this->stock()]);
    }

    public function test_the_seller_takes_it_back_and_a_cancelled_order_asks_nothing(): void
    {
        $this->visitor();
        $part = $this->accepted();
        $this->asSeller();
        $this->write($part, '3')->assertSessionHasNoErrors();
        $this->post(route('panel.seller_orders.change.withdraw', $part))->assertSessionHas('success');
        $this->post(route('panel.seller_orders.change.withdraw', $part))->assertSessionHas('error');
        $this->write($part, '3')->assertSessionHasNoErrors();
        SellerOrders::cancel($this->business, $part, 'পণ্য নষ্ট হয়ে গেছে', $this->ownerId);
        $this->assertNull(OrderChanges::current($part));
        $this->write($part, '3')->assertSessionHas('error');
        $this->assertSame([100, 0], $this->stock());
    }

    public function test_what_may_not_be_written(): void
    {
        $this->visitor();
        $part = $this->accepted();
        $this->asSeller();
        $this->write($part, '5')->assertSessionHas('error');
        $this->write($part, '', '120')->assertSessionHas('error');
        $this->write($part, '-1')->assertSessionHasErrors();
        $this->write($part, 'পাঁচ')->assertSessionHasErrors();
        $this->write($part, '0')->assertSessionHas('error');
        $this->write($part, '4.9', '', ['change_reason' => 'x'])->assertSessionHasErrors('change_reason');
        $this->assertSame([[55000, 60000, '5.000'], 0], [$this->figures($part), OrderChange::query()->count()]);

        // A lower price alone takes nothing from the buyer: at once.
        $this->write($part, '', '১০০')->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame([50000, 55000, '5.000'], $this->figures($part));
    }

    public function test_other_businesses_and_those_who_only_look_cannot_change_it(): void
    {
        $this->visitor();
        $part = $this->accepted();
        $this->signInStaff($this->business, 'viewer');
        $this->write($part, '3')->assertForbidden();
        $this->signInOwner();
        $this->write($part, '3')->assertNotFound();
        $this->assertSame(0, OrderChange::query()->withoutGlobalScopes()->count());
    }
}
