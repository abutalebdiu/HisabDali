<?php

namespace App\Modules\Delivery\Tests;

use App\Modules\Delivery\Models\DeliveryTry;
use App\Modules\Delivery\Support\DoorCodes;
use App\Modules\Notifications\Models\Notification;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\Settings\ShopRules;
use App\Modules\ShopOrders\Tests\ShopOrderTestSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M19.02 Today's own deliveries and the buyer who was not there. Added by hand (batch 14). */
class SellerRoundTest extends TestCase
{
    use RefreshDatabase;
    use ShopOrderTestSetup {
        setUp as setUpShop;
    }

    protected function setUp(): void
    {
        $this->setUpShop();
        ShopRules::fake(['door_code' => true, 'delivery_tries' => 2]);
    }

    private function told(string $userId): int
    {
        return Notification::query()->withoutGlobalScopes()->where('user_id', $userId)->where('type', 'order.for_buyer')->where('channel', 'in_app')->count();
    }

    public function test_the_round_shows_todays_own_deliveries_and_finishes_them(): void
    {
        $this->visitor();
        $part = $this->sent();
        $this->asSeller();
        $this->get(route('panel.seller_round.index'))->assertOk()->assertSee('করিম মিয়া')->assertSee('কলেজ রোড')->assertSee('tel:+8801712345678', false)
            ->assertSee(__('delivery.round.take', ['total' => '৳৬০০.০০']))->assertSee('name="proof_code"', false);
        $this->post(route('panel.seller_orders.delivered', $part), ['account_id' => $this->cash, 'proof_code' => DoorCodes::of($part)->code])->assertSessionHasNoErrors();
        $this->get(route('panel.seller_round.index'))->assertOk()->assertSee(__('delivery.round.empty'))->assertViewHas('orders', fn ($orders) => $orders->isEmpty());
    }

    public function test_a_buyer_who_was_not_there_is_told_and_the_order_waits_for_the_day(): void
    {
        $buyer = $this->asBuyer();
        $part = $this->sent();
        $before = $this->told((string) $buyer->id);
        $tomorrow = now('Asia/Dhaka')->addDay();
        $this->asSeller();
        $url = route('panel.seller_round.not_given', $part);
        $this->post($url, ['try_reason' => 'x'])->assertSessionHasErrors('try_reason');
        $this->post($url, ['try_reason' => 'other', 'next_on' => $tomorrow->toDateString()])->assertSessionHasErrors('try_note');
        $this->post($url, ['try_reason' => 'away'])->assertSessionHasErrors('next_on');
        $this->post($url, ['try_reason' => 'away', 'next_on' => now('Asia/Dhaka')->subDay()->toDateString()])->assertSessionHasErrors('next_on');
        $this->post($url, ['try_reason' => 'away', 'next_on' => strtr($tomorrow->toDateString(), ['0' => '০', '1' => '১', '2' => '২', '3' => '৩']), 'from' => 'round'])
            ->assertSessionHasNoErrors()->assertRedirect(route('panel.seller_round.index'));

        $this->assertSame([1, 'away', $tomorrow->toDateString()], [($try = DeliveryTry::query()->sole())->try_no, $try->reason, $try->next_on->toDateString()]);
        $this->assertSame([SellerOrder::HANDED_OVER, $before + 1], [$part->refresh()->state, $this->told((string) $buyer->id)]);
        $this->get(route('panel.seller_round.index'))->assertOk()->assertSee(__('delivery.round.empty'))->assertSee(__('delivery.round.later'))->assertSee($part->number);

        // The second time is the last one: no more days, only "came back".
        $this->travel(1)->days();
        $this->get(route('panel.seller_round.index'))->assertOk()->assertDontSee(__('delivery.round.later'))->assertSee(__('delivery.try.last_help'));
        $this->post($url, ['try_reason' => 'no_answer', 'next_on' => now('Asia/Dhaka')->addDay()->toDateString()])->assertSessionHas('success', __('delivery.try.saved_last', ['number' => $part->number]));
        $this->assertNull(DeliveryTry::query()->where('try_no', 2)->sole()->next_on);
        $this->post($url, ['try_reason' => 'away'])->assertSessionHas('error');
        $this->assertSame(2, DeliveryTry::query()->count());
        $this->get(route('panel.seller_orders.show', $part))->assertOk()->assertSee(__('delivery.try.reasons.no_answer'));

        $this->asBuyer($buyer);
        $this->get(route('shop.order', $part->shopOrder->number))->assertOk()->assertSee(__('delivery.buyer.not_again'));
        $this->asSeller();
        SellerOrders::cameBack($this->business, $part, 'পাওয়া যায়নি', [], $this->ownerId);
        $this->post($url, ['try_reason' => 'away'])->assertSessionHas('error');
    }

    public function test_who_may_open_and_write(): void
    {
        $this->visitor();
        $part = $this->sent();
        $viewer = $this->signInStaff($this->business, 'viewer');
        $this->openBusinessAs($viewer, $this->business);
        $this->get(route('panel.seller_round.index'))->assertOk()->assertDontSee('name="proof_code"', false)->assertDontSee('name="code_sms"', false);
        $this->post(route('panel.seller_round.not_given', $part), ['try_reason' => 'away'])->assertForbidden();
        $this->put(route('panel.seller_round.sms'), ['code_sms' => '1'])->assertForbidden();
        $this->visitor();
        $this->get(route('panel.seller_round.index'))->assertRedirect();
    }
}
