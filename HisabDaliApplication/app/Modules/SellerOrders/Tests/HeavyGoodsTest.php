<?php

namespace App\Modules\SellerOrders\Tests;

use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\DeliveryOptions;
use App\Modules\SellerOrders\Support\DeliveryRules;
use App\Modules\Settings\ShopRules;
use App\Modules\ShopOrders\Tests\ShopOrderTestSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M19.08 The extra for heavy goods: from which weight, by how far, with free delivery, off at the start, and on the order. Added by hand (batch 15). */
class HeavyGoodsTest extends TestCase
{
    use RefreshDatabase, ShopOrderTestSetup;

    private function way(string $district, int $milliKg, int $subtotal = 10000): array
    {
        return DeliveryOptions::for($this->business, [$this->listing->refresh()], $district, null, $subtotal, $milliKg)['delivery'];
    }

    public function test_every_started_kg_above_the_limit_costs_more_the_farther_it_goes(): void
    {
        // Off at the start.
        $this->assertSame([5000, 0], [$this->way('dhaka', 50000)['charge_paisa'], $this->way('dhaka', 50000)['heavy_paisa']]);
        ShopRules::fake(['heavy_enabled' => true]);
        $at = fn (string $d, int $kg) => [($w = $this->way($d, $kg))['charge_paisa'], $w['heavy_paisa']];
        $this->assertSame([5000, 0], $at('dhaka', 10000));
        $this->assertSame([5200, 200], $at('dhaka', 10001));
        $this->assertSame([7000, 2000], $at('dhaka', 20000));
        $this->assertSame([15000 + 8000, 8000], $at('cumilla', 20000));

        // With free delivery the extra is still to pay, unless the admin says no; a seller may never take it.
        ShopRules::fake(['heavy_enabled' => true, 'free_enabled' => true, 'free_min' => 100]);
        $this->assertSame([2000, 2000], $at('dhaka', 20000));
        ShopRules::fake(['heavy_enabled' => true, 'free_enabled' => true, 'free_min' => 100, 'heavy_when_free' => false]);
        $this->assertSame([0, 0], $at('dhaka', 20000));
        ShopRules::fake(['heavy_enabled' => true]);
        DeliveryRules::save($this->business, ['sends' => true, 'widest_scope' => 'country', 'ready_hours' => 12, 'pickup' => false, 'no_heavy' => true], $this->ownerId);
        $this->assertSame([5000, 0], $at('dhaka', 20000));
    }

    public function test_the_buyer_sees_and_pays_it_and_the_order_keeps_it(): void
    {
        ShopRules::fake(['heavy_enabled' => true]);
        $this->visitor();
        // 15 kg of daal, sold by the kg: 5 kg over, ৳2 each.
        $this->add('১৫');
        $this->post(route('shop.checkout.quote'), ['district' => 'dhaka', 'thana' => 'ধামরাই'])->assertOk()->assertSee('৳১,৭১০')->assertSee('৳১০');
        $this->post(route('shop.checkout.store'), $this->form(1700))->assertSessionHasErrors();
        $part = $this->place(1650 + 50 + 10)->parts()->sole();
        $this->assertSame([6000, 1000, 171000], [$part->delivery_paisa, $part->heavy_paisa, $part->total_paisa]);
        $this->get(route('shop.order', $part->shopOrder->number))->assertOk()->assertSee(__('seller_order.heavy_included', ['amount' => '৳১০']));
        $this->asSeller();
        $this->get(route('panel.seller_orders.show', $part))->assertOk()->assertSee(__('seller_order.heavy_included', ['amount' => '৳১০']));
        $this->assertSame(SellerOrder::NEW, $part->state);
    }

    public function test_the_weight_of_a_listing_counts_before_the_unit(): void
    {
        ShopRules::fake(['heavy_enabled' => true]);
        $this->listing->forceFill(['weight_kg' => '4.500'])->save();
        $this->visitor();
        $this->add('3');
        // 3 × 4.5 kg = 13.5 kg: 4 started kg over.
        $part = $this->place(330 + 50 + 8)->parts()->sole();
        $this->assertSame(800, $part->heavy_paisa);
    }
}
