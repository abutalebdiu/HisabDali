<?php

namespace App\Modules\Delivery\Tests;

use App\Models\User;
use App\Modules\Delivery\Models\DeliveryCode;
use App\Modules\Delivery\Support\DeliverySettings;
use App\Modules\Delivery\Support\DoorCodes;
use App\Modules\Home\Tests\Ids;
use App\Modules\Notifications\Models\Notification;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrderException;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\Settings\ShopRules;
use App\Modules\ShopOrders\Tests\ShopOrderTestSetup;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M19.02, M19.03 The code only the buyer sees. Added by hand (batch 14). */
class DoorCodeTest extends TestCase
{
    use RefreshDatabase;
    use ShopOrderTestSetup {
        setUp as setUpShop;
    }

    protected function setUp(): void
    {
        $this->setUpShop();
        ShopRules::fake(['door_code' => true, 'door_code_tries' => 3]);
    }

    private function code(SellerOrder $order): string
    {
        return (string) DoorCodes::of($order)->code;
    }

    private function wrong(SellerOrder $order): string
    {
        return $this->code($order) === '1234' ? '4321' : '1234';
    }

    private function bangla(string $digits): string
    {
        return strtr($digits, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
    }

    private function deliver(SellerOrder $order, array $proof)
    {
        return $this->post(route('panel.seller_orders.delivered', $order), ['account_id' => $this->cash] + $proof);
    }

    private function reason(callable $do): ?string
    {
        try {
            $do();
        } catch (SellerOrderException $e) {
            return $e->reason;
        }

        return null;
    }

    public function test_only_the_buyer_sees_the_code(): void
    {
        $buyer = $this->asBuyer();
        $part = $this->sent();
        $code = $this->bangla($this->code($part));
        $this->assertMatchesRegularExpression('/^\d{4}$/', $this->code($part));
        $this->assertStringNotContainsString($this->code($part), (string) DB::table('delivery_codes')->value('code'));

        $this->get(route('shop.order', $part->shopOrder->number))->assertOk()->assertSee(__('delivery.buyer.code_title'))->assertSee('>'.$code.'<', false)->assertSee(__('delivery.buyer.code_help_door'));
        // With number and mobile anybody can look, the seller too: no code there.
        $this->post(route('shop.order_status.show'), ['number' => $part->number, 'mobile' => '01712345678'])->assertDontSee(__('delivery.buyer.code_title'));

        $this->asSeller();
        $this->get(route('panel.seller_orders.show', $part))->assertOk()->assertSee(__('delivery.proof.code'))->assertDontSee('>'.$code.'<', false);
        $this->assertArrayNotHasKey('code', DoorCodes::of($part)->toArray());
        foreach (Notification::query()->withoutGlobalScopes()->where('user_id', $this->ownerId)->get() as $notice) {
            $this->assertStringNotContainsString($code, Ids::without(json_encode(\Illuminate\Support\Arr::except($notice->getAttributes(), ['scheduled_for', 'sent_at', 'delivered_at', 'read_at', 'created_at', 'updated_at']), JSON_UNESCAPED_UNICODE)));
        }

        // Somebody else's order page is not there at all.
        $this->asBuyer(User::factory()->create());
        $this->get(route('shop.order', $part->shopOrder->number))->assertNotFound();
        $this->post(route('shop.order.code', [$part->shopOrder->number, $part->number]))->assertNotFound();
        $this->assertNotSame((string) $buyer->id, (string) auth('web')->id());
    }

    public function test_the_right_code_in_bangla_digits_finishes_the_order(): void
    {
        $this->visitor();
        $part = $this->sent();
        $code = $this->code($part);
        $this->asSeller();
        $this->deliver($part, [])->assertSessionHasErrors();
        $this->assertSame(SellerOrder::HANDED_OVER, $part->refresh()->state);
        $this->deliver($part, ['proof_code' => $this->bangla($code)])->assertSessionHasNoErrors()->assertSessionHas('success');
        $row = DeliveryCode::query()->sole();
        $this->assertSame([SellerOrder::DELIVERED, 'code', null, $this->ownerId], [$part->refresh()->state, $row->proof, $row->code, (string) $row->proved_by]);
        $this->get(route('panel.seller_orders.show', $part))->assertOk()->assertSee(__('delivery.proof.was.code'));
    }

    public function test_wrong_tries_count_although_the_step_fails_and_a_new_code_helps(): void
    {
        $this->visitor();
        $part = $this->sent();
        $old = $this->code($part);
        $this->asSeller();

        foreach ([1, 2, 3] as $n) {
            $this->deliver($part, ['proof_code' => $this->wrong($part)])->assertRedirect();
            $this->assertSame($n, DoorCodes::of($part)->wrong_tries);
        }

        // Locked: the right one does not help any more.
        $this->assertSame('code_locked', $this->reason(fn () => SellerOrders::delivered($this->business, $part, $this->cash, $this->ownerId, ['proof' => ['code' => $old]])));
        $this->assertSame(SellerOrder::HANDED_OVER, $part->refresh()->state);
        $this->get(route('panel.seller_orders.show', $part))->assertOk()->assertSee(__('seller_order.errors.code_locked'));

        // The buyer takes a new one in the browser the order was placed in.
        $this->visitor();
        $this->withSession(['shop.orders' => session('shop.orders')])->get(route('shop.order', $part->shopOrder->number));
        DoorCodes::again($part);
        $new = $this->code($part);
        $this->assertNotSame($old, $new);
        $this->assertSame(0, DoorCodes::of($part)->wrong_tries);
        $this->assertSame('code_wrong', $this->reason(fn () => SellerOrders::delivered($this->business, $part, $this->cash, $this->ownerId, ['proof' => ['code' => $old]])));
        $this->assertSame(SellerOrder::DELIVERED, SellerOrders::delivered($this->business, $part, $this->cash, $this->ownerId, ['proof' => ['code' => $new]])->state);
        $this->assertSame(SellerOrderException::STATE, $this->reason(fn () => DoorCodes::again($part)));
    }

    public function test_the_buyer_presses_for_a_new_code(): void
    {
        $this->asBuyer();
        $part = $this->sent();
        $old = $this->code($part);
        $this->post(route('shop.order.code', [$part->shopOrder->number, $part->number]))->assertSessionHas('status', __('delivery.buyer.done.new_code'));
        $this->assertNotSame($old, $this->code($part));
    }

    public function test_a_reason_instead_of_the_code_is_kept_for_the_admin(): void
    {
        $this->visitor();
        $part = $this->sent();
        $this->asSeller();
        $this->deliver($part, ['proof_why' => 'না'])->assertSessionHasErrors('proof_why');
        $this->deliver($part, ['proof_why' => 'ক্রেতার ফোন বন্ধ ছিল'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(['why', 'ক্রেতার ফোন বন্ধ ছিল'], [DeliveryCode::query()->sole()->proof, DeliveryCode::query()->sole()->why]);

        $this->signInAdmin(['operations']);
        $this->get(route('admin.deliveries_no_code.index'))->assertOk()->assertSee($part->number)->assertSee('ক্রেতার ফোন বন্ধ ছিল')->assertDontSee('01712345678')->assertDontSee('কলেজ রোড');
        $this->get(route('admin.deliveries_no_code.index', ['q' => 'নেই এমন দোকান']))->assertOk()->assertDontSee($part->number);
        $this->signInAdmin(['finance']);
        $this->get(route('admin.deliveries_no_code.index'))->assertForbidden();
    }

    public function test_a_courier_or_a_switched_off_code_needs_none(): void
    {
        $this->visitor();
        $this->add('5');
        $part = $this->place(600)->parts()->sole();
        SellerOrders::accept($this->business, $part, $this->ownerId);
        SellerOrders::pack($this->business, $part, $this->ownerId);
        $part = SellerOrders::handOver($this->business, $part, ['carrier_kind' => 'courier', 'carrier_name' => 'পাঠাও'], $this->ownerId);
        $this->assertDatabaseCount('delivery_codes', 0);
        $this->assertNull(DoorCodes::forBuyer($part));
        $this->asSeller();
        $this->get(route('panel.seller_orders.show', $part))->assertOk()->assertDontSee(__('delivery.proof.code'));
        $this->deliver($part, [])->assertSessionHasNoErrors();
        $this->assertSame(SellerOrder::DELIVERED, $part->refresh()->state);

        ShopRules::fake(['door_code' => false]);
        $this->visitor();
        $part = $this->sent(['mobile' => '01812345678']);
        $this->asSeller();
        $this->deliver($part, [])->assertSessionHasNoErrors();
        $this->assertSame(SellerOrder::DELIVERED, $part->refresh()->state);
        $this->assertDatabaseCount('delivery_codes', 0);
    }

    public function test_an_order_sent_before_codes_were_on_gets_one_at_the_first_look(): void
    {
        $this->asBuyer();
        $part = $this->sent();
        DeliveryCode::query()->withoutGlobalScopes()->delete();
        $this->get(route('shop.order', $part->shopOrder->number))->assertOk()->assertSee(__('delivery.buyer.code_title'));
        $this->assertSame(1, DeliveryCode::query()->withoutGlobalScopes()->count());
    }

    public function test_the_sms_goes_from_the_sellers_own_balance_and_hides_the_code_in_the_log(): void
    {
        $this->visitor();
        $this->sent();
        $this->assertSame(0, SmsMessage::query()->withoutGlobalScopes()->count());

        $this->asSeller();
        $this->put(route('panel.seller_round.sms'), ['code_sms' => '1'])->assertSessionHas('success');
        $this->assertTrue(DeliverySettings::sms($this->business->refresh()));
        SmsWallet::credit($this->business, 10, 'grant');

        $this->visitor();
        $part = $this->sent(['mobile' => '01812345678']);
        $sms = SmsMessage::query()->withoutGlobalScopes()->sole();
        $this->assertSame(['+8801812345678', 'door_code'], [$sms->mobile, $sms->purpose]);
        $this->assertStringNotContainsString($this->code($part), $sms->body);
        $this->assertStringContainsString('••••', $sms->body);
    }
}
