<?php

namespace App\Modules\DeliveryDesk\Tests;

use App\Modules\Couriers\Models\Parcel;
use App\Modules\Couriers\Tests\CourierTestSetup;
use App\Modules\DeliveryDesk\Support\DeskFigures;
use App\Modules\SellerOrders\Support\SellerOrders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M24.09 The figures by hand, the pages and who sees them. Added by hand (batch 17). */
class DeliveryDeskTest extends TestCase
{
    use CourierTestSetup;
    use RefreshDatabase;

    /** Three with Sundarban (one arrived after 10 hours, one came back, one on the way), one with the seller's own man to Tangail. */
    private function goods(): void
    {
        [$a, $b, $c, $d] = [$this->packed(), $this->packed(), $this->packed(), $this->packed(5, ['district' => 'tangail', 'upazila' => 'মধুপুর'])];
        $this->byHand($a);
        $this->byHand($b, data: ['tracking_no' => 'SB-2']);
        $this->byHand($c, data: ['tracking_no' => 'SB-3']);
        SellerOrders::handOver($this->business, $d, ['carrier_kind' => 'own'], $this->ownerId);
        $this->travel(10)->hours();
        SellerOrders::delivered($this->business, $a, null, $this->ownerId, ['holder' => 'carrier']);
        SellerOrders::cameBack($this->business, $b, 'নেননি', [], $this->ownerId, 'buyer');
    }

    public function test_the_figures_agree_with_the_orders(): void
    {
        $this->goods();
        $today = now('Asia/Dhaka')->toDateString();
        $from = now('Asia/Dhaka')->subDays(2)->toDateString();
        $ways = DeskFigures::ways($from, $today, null)->keyBy('kind');
        $this->assertSame([3, 1, 1, 1, 10.0, 50], [$ways['courier']->sent, $ways['courier']->delivered, $ways['courier']->back, $ways['courier']->away, $ways['courier']->hours, DeskFigures::backPercent($ways['courier'])]);
        $this->assertSame([1, 0, null, null], [$ways['own']->sent, $ways['own']->delivered, $ways['own']->hours, DeskFigures::backPercent($ways['own'])]);
        $this->assertSame(['dhaka' => 3, 'tangail' => 1], DeskFigures::districts($from, $today)->pluck('sent', 'district')->all());
        $this->assertSame(['own' => 1], DeskFigures::ways($from, $today, 'tangail')->pluck('sent', 'kind')->all());
        $this->assertCount(0, DeskFigures::ways('2025-01-01', '2025-01-31', null));

        $row = DeskFigures::couriers($from, $today, null)->first(fn ($r) => $r->courier->key === 'sundarban');
        // The ৳600 of the one that arrived is with the courier.
        $this->assertSame([3, 1, 1, 1, 0, 60000], [$row->sent, $row->delivered, $row->back, $row->away, $row->silent, $row->held_paisa]);
        $this->assertSame(0, DeskFigures::heldElsewhere());
    }

    public function test_money_with_a_courier_typed_by_hand_is_told_apart(): void
    {
        $order = $this->packed();
        SellerOrders::handOver($this->business, $order, ['carrier_kind' => 'courier', 'carrier_name' => 'অন্য কুরিয়ার'], $this->ownerId);
        SellerOrders::delivered($this->business, $order, null, $this->ownerId, ['holder' => 'carrier']);
        $this->assertSame(60000, DeskFigures::heldElsewhere());
    }

    public function test_the_pages_the_csv_and_masked_mobiles(): void
    {
        $this->goods();
        $this->travel(5)->days();
        $stuck = Parcel::query()->where('tracking_no', 'SB-3')->sole();
        $this->signInFor('admin');

        foreach (['bn', 'en'] as $locale) {
            $this->withSession(['locale' => $locale]);
            foreach (['index', 'couriers', 'agents'] as $page) {
                $html = (string) $this->get(route('admin.delivery_desk.'.$page))->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('/\b(delivery_desk|agents|parcel|couriers)\.[a-z_]+(\.[a-z_]+)*\b/', strip_tags($html), $page.$locale);
            }
        }

        $this->get(route('admin.delivery_desk.couriers', ['courier' => 'sundarban', 'q' => 'SB-৩']))->assertOk()->assertSee($stuck->order->number)->assertDontSee('01712345678')->assertDontSee('+8801712345678');
        $this->get(route('admin.delivery_desk.couriers', ['courier' => 'redx']))->assertOk()->assertDontSee($stuck->order->number);
        $this->get(route('admin.delivery_desk.index', ['from' => 'x', 'to' => ['y'], 'district' => 'atlantis']))->assertOk();
        $csv = $this->get(route('admin.delivery_desk.csv'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Sundarban Courier', $csv);
    }

    public function test_who_may_look(): void
    {
        $this->get(route('admin.delivery_desk.index'))->assertRedirect();
        $this->signInAdmin(['content']);
        $this->get(route('admin.delivery_desk.index'))->assertForbidden();
        $this->get(route('admin.couriers.index'))->assertForbidden();
        $this->signInAdmin(['support']);
        $this->get(route('admin.delivery_desk.index'))->assertOk();
        $this->get(route('admin.couriers.create'))->assertForbidden();
    }
}
