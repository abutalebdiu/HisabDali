<?php

namespace App\Modules\RestKitchen\Tests;

use App\Modules\RestKitchen\Support\Slips;
use App\Modules\RestOrders\Support\Orders;
use App\Modules\RestOrders\Tests\RestSetup;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/** M82.02 Steps of a slip and the time from order to ready. Added by hand (batch 46). */
class KitchenTest extends TestCase
{
    use RestSetup;

    public function test_steps_and_the_average_of_the_day(): void
    {
        [$a, $b, $c] = [Orders::send($this->order()), Orders::send($this->order(table: 2)), Orders::send($this->order(table: 3))];
        $this->assertSame(['n' => 0, 'minutes' => null], Slips::pace($this->business, '2027-01-14'));
        $this->clockAt('2027-01-14 12:10');
        $this->post(route('panel.rest_kitchen.to', $a), ['to' => 'cooking'])->assertRedirect();
        $this->post(route('panel.rest_kitchen.to', $a), ['to' => 'ready'])->assertRedirect();
        $this->clockAt('2027-01-14 12:20');
        Slips::to($b, 'ready');
        // Pressed twice changes nothing; served without "ready" does not count.
        $this->clockAt('2027-01-14 12:40');
        Slips::to($b, 'ready');
        Slips::to($c, 'served');
        $this->assertSame(['n' => 2, 'minutes' => 15], Slips::pace($this->business, '2027-01-14'));
        $this->assertSame([1, 2], Slips::waiting($this->business)->pluck('no')->all());
        $this->get(route('panel.rest_kitchen.index'))->assertOk()->assertSee('৪০ মিনিট')->assertSee('গড়ে ১৫ মিনিট');
        Slips::to($b, 'cooking');
        $this->assertNull($b->fresh()->ready_at);
        $this->assertSame(1, Slips::pace($this->business, '2027-01-14')['n']);
    }

    public function test_a_slip_of_something_called_off_is_only_seen(): void
    {
        $order = $this->order();
        Orders::send($order);
        $this->off($order, 'full', 1);
        $slip = $order->slips()->where('kind', 'cancel')->sole();
        $this->post(route('panel.rest_kitchen.to', $slip), ['to' => 'cooking'])->assertSessionHasErrors('form');
        $this->get(route('panel.rest_kitchen.index'))->assertOk()->assertSee('line-through')->assertSee('দেখেছি');
        $this->post(route('panel.rest_kitchen.to', $slip), ['to' => 'served'])->assertSessionHasNoErrors();
        $this->assertCount(1, Slips::waiting($this->business));
    }

    public function test_slips_do_not_pile_up_when_nobody_presses_given(): void
    {
        $order = $this->order(['full' => 1]);
        $slip = Slips::to(Orders::send($order), 'ready');
        Orders::billed($order, [(string) $this->lineOf($order, 'full')->id => 1], $this->voucherId());
        $this->assertSame('served', $slip->fresh()->state);
        Orders::send($this->order(table: 2));
        $this->clockAt('2027-01-14 15:30');
        $this->get(route('panel.rest_kitchen.index'))->assertOk()->assertSee('৩ ঘণ্টা');
        $this->clockAt('2027-01-16 09:00');
        $this->assertCount(0, Slips::waiting($this->business));
        // The order itself is still open on the floor.
        $this->get(route('panel.rest_orders.index'))->assertOk()->assertSee(Display::date(CarbonImmutable::parse('2027-01-14')));
    }
}
