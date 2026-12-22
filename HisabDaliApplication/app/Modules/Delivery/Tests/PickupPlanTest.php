<?php

namespace App\Modules\Delivery\Tests;

use App\Modules\Delivery\Models\PickupPlan;
use App\Modules\Delivery\Support\DoorCodes;
use App\Modules\Delivery\Support\PickupPlans;
use App\Modules\Notifications\Models\Notification;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\DeliveryRules;
use App\Modules\SellerOrders\Support\OrderDeadlines;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\Settings\ShopRules;
use App\Modules\ShopOrders\Tests\ShopOrderTestSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M19.03 Goods the buyer fetches: the day, the reminder, longer once, the code at the counter. Added by hand (batch 14). */
class PickupPlanTest extends TestCase
{
    use RefreshDatabase;
    use ShopOrderTestSetup {
        setUp as setUpShop;
    }

    protected function setUp(): void
    {
        $this->setUpShop();
        ShopRules::fake(['door_code' => true, 'pickup_days' => 5, 'pickup_more_days' => 3]);
    }

    /** ৳550 of goods packed and waiting at the shop. */
    private function waiting(): SellerOrder
    {
        $this->add('5');
        $part = $this->place(550, ['method' => [$this->sellerKey() => 'pickup']])->parts()->sole();
        SellerOrders::accept($this->business, $part, $this->ownerId);

        return SellerOrders::pack($this->business, $part, $this->ownerId);
    }

    private function sellerKey(): string
    {
        return (string) \App\Support\Site\ShopCatalog::product($this->listing)['seller_key'];
    }

    private function told(string $userId, string $needle): int
    {
        return Notification::query()->withoutGlobalScopes()->where('user_id', $userId)->where('channel', 'in_app')->get()
            ->filter(fn ($n) => str_contains(json_encode($n->getAttributes(), JSON_UNESCAPED_UNICODE), $needle))->count();
    }

    public function test_the_buyer_picks_an_open_day_and_the_seller_sees_it(): void
    {
        DeliveryRules::save($this->business, ['sends' => true, 'widest_scope' => 'country', 'ready_hours' => 12, 'pickup' => true, 'pickup_place' => 'কলেজ রোড, সাভার', 'pickup_days' => ['sat', 'tue']], $this->ownerId);
        $this->asBuyer();
        $part = $this->waiting();
        $days = array_keys(PickupPlans::days($part));
        $this->assertNotEmpty($days);
        foreach ($days as $day) {
            $this->assertContains(\Illuminate\Support\Carbon::parse($day)->dayOfWeek, [2, 6]);
        }
        $url = route('shop.order.day', [$part->shopOrder->number, $part->number]);
        $this->post($url, ['comes_on' => now('Asia/Dhaka')->addMonth()->toDateString()])->assertSessionHasErrors('order');
        $this->post($url, ['comes_on' => 'কাল'])->assertSessionHasErrors('comes_on');
        $this->post($url, ['comes_on' => $days[0]])->assertSessionHas('status');
        $this->assertSame($days[0], PickupPlan::query()->withoutGlobalScopes()->sole()->comes_on->toDateString());
        $this->get(route('shop.order', $part->shopOrder->number))->assertOk()->assertSee(__('delivery.buyer.code_help_pickup'))->assertSee(__('delivery.buyer.day'));

        $this->asSeller();
        $this->get(route('panel.seller_orders.show', $part))->assertOk()->assertSee(__('delivery.pickup.comes', ['day' => \App\Support\Display::digits(\Illuminate\Support\Carbon::parse($days[0])->format('d-m-Y'))]));
    }

    public function test_the_code_is_asked_at_the_counter_too(): void
    {
        $this->visitor();
        $part = $this->waiting();
        $code = (string) DoorCodes::of($part)->code;
        $this->asSeller();
        $this->post(route('panel.seller_orders.picked_up', $part), ['account_id' => $this->cash])->assertSessionHasErrors();
        $this->assertSame(SellerOrder::PACKED, $part->refresh()->state);
        $this->post(route('panel.seller_orders.picked_up', $part), ['account_id' => $this->cash, 'proof_code' => $code])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame([SellerOrder::PICKED_UP, 'code'], [$part->refresh()->state, DoorCodes::of($part)->proof]);
        $this->assertSame([], PickupPlans::days($part));
    }

    public function test_a_reminder_the_day_before_and_longer_once(): void
    {
        $buyer = $this->asBuyer();
        $part = $this->waiting();
        $this->assertSame(0, PickupPlans::remind());
        $this->travel(4)->days();
        $this->travel(1)->hours();
        $this->assertSame([1, 0], [PickupPlans::remind(), PickupPlans::remind()]);
        $this->assertSame(1, $this->told((string) $buyer->id, 'রাখা আছে'));

        $until = $part->refresh()->deliver_by;
        $this->asSeller();
        $this->post(route('panel.seller_round.keep_longer', $part))->assertSessionHas('success');
        $this->assertTrue($until->copy()->addDays(3)->equalTo($part->refresh()->deliver_by));
        $this->post(route('panel.seller_round.keep_longer', $part))->assertSessionHas('error');
        $this->assertTrue($until->copy()->addDays(3)->equalTo($part->refresh()->deliver_by));
        $this->assertSame(1, $this->told((string) $buyer->id, 'আরও রাখা হবে'));

        // Past the first limit it is still kept; the buyer is reminded again before the new one.
        $this->travel(1)->days();
        $this->assertSame(0, OrderDeadlines::run()['cancelled']);
        $this->travel(2)->days();
        $this->assertSame(1, PickupPlans::remind());
        $this->travel(1)->days();
        $this->assertSame(1, OrderDeadlines::run()['cancelled']);
        $this->assertSame(SellerOrder::CANCELLED, $part->refresh()->state);
        $this->post(route('panel.seller_round.keep_longer', $part))->assertSessionHas('error');
    }
}
