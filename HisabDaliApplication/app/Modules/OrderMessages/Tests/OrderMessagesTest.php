<?php

namespace App\Modules\OrderMessages\Tests;

use App\Models\User;
use App\Modules\Notifications\Models\Notification;
use App\Modules\OrderMessages\Models\OrderSms;
use App\Modules\OrderMessages\Support\OrderEvents;
use App\Modules\OrderMessages\Support\OrderMessageSettings;
use App\Modules\OrderMessages\Support\OrderSmsSender;
use App\Modules\OrderMessages\Support\OrderTexts;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\OrderNotices;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\ShopOrders\Tests\ShopOrderTestSetup;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsGateway;
use App\Modules\Sms\Support\SmsText;
use App\Modules\Sms\Support\SmsWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** M22.04 Who hears what about an order and how: SMS of HisabDali or the seller, once, not at night, within the limits; the pages. Added by hand (batch 15). */
class OrderMessagesTest extends TestCase
{
    use RefreshDatabase;
    use ShopOrderTestSetup {
        setUp as setUpShop;
        tearDown as tearDownShop;
    }

    /** @var list<array{0: string, 1: string}> */
    public array $gone = [];

    public bool $refuses = false;

    protected function setUp(): void
    {
        parent::setUp();
        // Noon in Dhaka, so that the quiet hours only count where a test asks for them.
        Carbon::setTestNow(Carbon::now('Asia/Dhaka')->setTime(12, 0)->utc());
        $this->setUpSeller();
        $this->withPickup();
        $this->cash = (string) array_key_first(\App\Modules\Cashbook\Support\MoneyAccounts::options());
        OrderMessageSettings::fake([]);
        $test = $this;
        $this->app->instance(SmsGateway::class, new class($test) implements SmsGateway
        {
            public function __construct(private OrderMessagesTest $test) {}

            public function send(string $mobile, string $body, ?string $senderId = null): array
            {
                $this->test->gone[] = [$mobile, $body];

                return $this->test->refuses ? ['ok' => false, 'provider_ref' => null, 'error' => 'gateway_failed'] : ['ok' => true, 'provider_ref' => 'x', 'error' => null];
            }
        });
    }

    protected function tearDown(): void
    {
        OrderMessageSettings::fake(null);
        Carbon::setTestNow();
        $this->tearDownShop();
    }

    /** @param list<string> $events */
    private function platform(array $events, array $limits = []): void
    {
        $sms = array_fill_keys($events, ['sms' => true]);
        OrderMessageSettings::fake(['switches' => ['buyer' => $sms], 'limits' => $limits]);
    }

    private function fresh(int $kg = 5): SellerOrder
    {
        $this->visitor();
        $this->add((string) $kg);

        return $this->place(110 * $kg + 50)->parts()->sole();
    }

    private function told(string $userId, string $type, string $channel = 'in_app'): int
    {
        return Notification::query()->withoutGlobalScopes()->where('user_id', $userId)->where('type', $type)->where('channel', $channel)->count();
    }

    public function test_every_event_has_words_in_both_languages_and_short_sms(): void
    {
        foreach ([OrderEvents::BUYER, OrderEvents::SELLER] as $side) {
            foreach (OrderEvents::of($side) as $event => $row) {
                $this->assertStringNotContainsString('order_messages.', OrderEvents::label($side, $event));

                foreach ($row['keys'] as $key) {
                    $this->assertStringNotContainsString('order_messages.', (string) __('order_messages.notices.'.$side.'.'.$key));

                    foreach (['bn', 'en'] as $locale) {
                        foreach (OrderEvents::parts($side, $event) as $part) {
                            $text = OrderTexts::make($side, $key, $part, $locale, OrderTexts::example($locale));
                            $this->assertNotNull($text, "$side.$key.$part.$locale");
                            $this->assertDoesNotMatchRegularExpression('/[{}]/', $text);
                            $part === 'sms' && $this->assertLessThanOrEqual(2, SmsText::segments($text), "$key.$locale");
                        }
                    }
                }
            }
        }
    }

    public function test_sms_starts_off_and_hisabdali_pays_what_the_admin_switched_on(): void
    {
        $order = $this->fresh();
        SellerOrders::accept($this->business, $order, $this->ownerId);
        $this->assertSame(0, OrderSms::query()->count());

        $this->platform(['accepted', 'sent']);
        $order = $this->fresh();
        SellerOrders::accept($this->business, $order, $this->ownerId);
        $row = OrderSms::query()->sole();
        $this->assertSame(['accepted', OrderSms::PLATFORM, OrderSms::QUEUED], [$row->event, $row->payer, $row->status]);
        $this->assertSame([], $this->gone, 'the order did not wait for the gateway');
        $this->assertSame(['sent' => 1, 'failed' => 0, 'skipped' => 0], OrderSmsSender::run());
        $this->assertSame('+8801712345678', $this->gone[0][0]);
        $this->assertStringContainsString($order->number, $this->gone[0][1]);
        $this->assertSame(0, SmsMessage::query()->withoutGlobalScopes()->count(), 'no seller balance is touched');

        // The same notice once more, and another run: nothing twice.
        OrderNotices::toBuyer($order->refresh(), 'accepted');
        OrderSmsSender::run();
        $this->assertCount(1, $this->gone);
    }

    public function test_the_seller_pays_from_their_own_sms_and_never_both(): void
    {
        SmsWallet::credit($this->business, 100, 'grant', null, $this->ownerId, 'পরীক্ষা');
        OrderMessageSettings::saveSeller($this->business, ['accepted', 'sent', 'নেই']);
        $this->assertSame(['accepted', 'sent'], OrderMessageSettings::ofSeller($this->business->refresh()));

        $order = $this->fresh();
        SellerOrders::accept($this->business, $order, $this->ownerId);
        OrderSmsSender::run();
        $row = OrderSms::query()->sole();
        $message = SmsMessage::query()->withoutGlobalScopes()->sole();
        $this->assertSame([OrderSms::SELLER, OrderSms::SENT, (string) $message->id, 'order_update'], [$row->payer, $row->status, (string) $row->sms_message_id, $message->purpose]);
        $this->assertSame(100 - $row->segments, SmsWallet::balance($this->business));

        // HisabDali takes it over: one SMS, not two.
        $this->platform(['accepted']);
        $order = $this->fresh();
        SellerOrders::accept($this->business, $order, $this->ownerId);
        OrderSmsSender::run();
        $this->assertSame([OrderSms::PLATFORM], OrderSms::query()->where('seller_order_id', $order->id)->pluck('payer')->all());
        $this->assertCount(2, $this->gone);
    }

    public function test_an_empty_balance_and_a_gateway_that_refuses_do_not_stop_the_order(): void
    {
        OrderMessageSettings::saveSeller($this->business, ['accepted']);
        $order = $this->fresh();
        $this->assertSame(SellerOrder::ACCEPTED, SellerOrders::accept($this->business, $order, $this->ownerId)->state);
        $this->assertSame(1, OrderSmsSender::run()['failed']);
        $this->assertSame('no_balance', OrderSms::query()->sole()->reason);
        $this->assertStringContainsString(__('order_messages.reasons.no_balance'), OrderSms::query()->sole()->statusText());

        $this->platform(['accepted']);
        $this->refuses = true;
        SellerOrders::accept($this->business, $this->fresh(), $this->ownerId);
        $this->assertSame(1, OrderSmsSender::run()['failed']);
    }

    public function test_nothing_goes_at_night_and_in_the_morning_only_the_newest(): void
    {
        $this->platform(['accepted', 'sent', 'called_off']);
        $order = $this->fresh();
        Carbon::setTestNow(Carbon::now('Asia/Dhaka')->setTime(23, 0)->utc());
        SellerOrders::accept($this->business, $order, $this->ownerId);
        $this->assertSame(['sent' => 0, 'failed' => 0, 'skipped' => 0], OrderSmsSender::run());
        Carbon::setTestNow(now()->addMinute());
        SellerOrders::pack($this->business, $order, $this->ownerId);
        SellerOrders::handOver($this->business, $order, ['carrier_kind' => 'courier'], $this->ownerId);
        $other = $this->fresh();
        SellerOrders::refuse($this->business, $other, 'পণ্য শেষ', $this->ownerId);

        Carbon::setTestNow(Carbon::now('Asia/Dhaka')->addDay()->setTime(7, 1)->utc());
        $this->assertSame(['sent' => 2, 'failed' => 0, 'skipped' => 1], OrderSmsSender::run());
        $this->assertSame([OrderSms::SKIPPED, 'out_of_date'], [OrderSms::query()->where('event', 'accepted')->sole()->status, OrderSms::query()->where('event', 'accepted')->sole()->reason]);
        $this->assertStringContainsString($other->number, $this->gone[1][1]);
    }

    public function test_the_limits_of_one_order_and_of_a_day(): void
    {
        $this->platform(['placed', 'accepted', 'sent', 'delivered'], ['max_per_order' => 2, 'daily_max' => 3]);
        $order = $this->fresh();
        OrderSmsSender::run();
        SellerOrders::accept($this->business, $order, $this->ownerId);
        SellerOrders::pack($this->business, $order, $this->ownerId);
        SellerOrders::handOver($this->business, $order, ['carrier_kind' => 'courier'], $this->ownerId);
        $this->assertSame('too_many', OrderSms::query()->where('event', 'sent')->sole()->reason);

        foreach (range(1, 3) as $i) {
            SellerOrders::accept($this->business, $this->fresh(1), $this->ownerId);
        }

        OrderSmsSender::run();
        $this->assertCount(3, $this->gone, 'three a day');
        $this->assertSame(1, OrderSms::query()->where('reason', 'daily_limit')->count());
    }

    public function test_the_buyer_switches_off_what_is_not_a_must(): void
    {
        $this->platform(['accepted', 'called_off']);
        $buyer = $this->asBuyer();
        $this->get(route('account.messages.edit'))->assertOk()->assertSee(__('order_messages.mine.must'));
        $this->put(route('account.messages.update'), ['events' => ['sent']])->assertRedirect(route('account.messages.edit'));
        $this->put(route('account.messages.update'), ['events' => ['called_off']])->assertSessionHasErrors('events.0');

        $this->add('5');
        $order = $this->place(600)->parts()->sole();
        SellerOrders::accept($this->business, $order, $this->ownerId);
        $this->assertSame([0, 0], [$this->told((string) $buyer->id, 'order.for_buyer'), OrderSms::query()->count()]);
        SellerOrders::cancel($this->business, $order, 'পণ্য শেষ', $this->ownerId);
        $this->assertSame([1, 1], [$this->told((string) $buyer->id, 'order.for_buyer'), OrderSms::query()->count()]);

        // Everything on again.
        $this->put(route('account.messages.update'), ['events' => OrderEvents::optional()]);
        $this->assertDatabaseCount('order_message_stops', 0);
        $this->visitor();
        $this->get(route('account.messages.edit'))->assertRedirect(route('login'));
    }

    public function test_a_visitor_stops_the_sms_of_their_own_order_only(): void
    {
        $this->platform(['accepted']);
        $order = $this->fresh();
        $number = $order->shopOrder->number;
        $this->get(route('shop.order', $number))->assertOk()->assertSee(__('order_messages.mine.stop'));
        $this->post(route('shop.order.sms', $number), ['sms' => 0])->assertRedirect(route('shop.order', $number));
        $this->get(route('shop.order', $number))->assertOk()->assertSee(__('order_messages.mine.start'));
        SellerOrders::accept($this->business, $order, $this->ownerId);
        $this->assertSame(0, OrderSms::query()->count());

        // Another browser.
        $this->flushSession();
        $this->post(route('shop.order.sms', $number), ['sms' => 1])->assertNotFound();
    }

    public function test_the_admin_switches_app_push_and_sms_with_a_reason(): void
    {
        OrderMessageSettings::fake(null);
        $this->signInAdmin();
        $this->get(route('admin.order_messages.index'))->assertOk()->assertSee(__('order_messages.events.buyer.accepted'));
        $on = OrderMessageSettings::all()['switches'];
        $on['buyer']['accepted'] = ['push' => true, 'sms' => true];
        $form = ['on' => json_decode(json_encode($on), true), 'max_per_order' => '৩', 'daily_max' => '২০০', 'change_reason' => 'SMS চালু'];
        $this->put(route('admin.order_messages.update'), ['change_reason' => ''] + $form)->assertSessionHasErrors('change_reason');
        $this->put(route('admin.order_messages.update'), $form)->assertSessionHasNoErrors()->assertRedirect(route('admin.order_messages.index'));
        OrderMessageSettings::fake(null);
        $this->assertSame([false, true, true, false], [OrderMessageSettings::on('buyer', 'accepted', 'app'), OrderMessageSettings::on('buyer', 'accepted', 'push'), OrderMessageSettings::on('buyer', 'accepted', 'sms'), OrderMessageSettings::on('buyer', 'sent', 'sms')]);
        $this->assertSame([3, 200], [OrderMessageSettings::get('max_per_order'), OrderMessageSettings::get('daily_max')]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'platform.order_messages.updated']);
    }

    public function test_push_alone_can_be_switched_off(): void
    {
        OrderMessageSettings::fake(['switches' => ['buyer' => ['accepted' => ['push' => false]], 'seller' => ['new' => ['push' => false]]]]);
        $buyer = $this->asBuyer();
        $this->add('5');
        $order = $this->place(600)->parts()->sole();
        SellerOrders::accept($this->business, $order, $this->ownerId);
        SellerOrders::pack($this->business, $order, $this->ownerId);
        SellerOrders::handOver($this->business, $order, ['carrier_kind' => 'courier'], $this->ownerId);
        $this->assertSame([2, 1], [$this->told((string) $buyer->id, 'order.for_buyer'), $this->told((string) $buyer->id, 'order.for_buyer', 'push')]);
        $this->assertSame([1, 0], [$this->told($this->ownerId, 'order.new'), $this->told($this->ownerId, 'order.new', 'push')]);
    }

    public function test_the_admin_writes_other_words_with_known_places_only(): void
    {
        OrderMessageSettings::fake(null);
        $this->signInAdmin();
        $url = [OrderEvents::BUYER, 'accepted'];
        $this->get(route('admin.order_messages.edit', $url))->assertOk()->assertSee('{number}');
        $this->get(route('admin.order_messages.edit', [OrderEvents::SELLER, 'late.new']))->assertOk();
        $this->get(route('admin.order_messages.edit', [OrderEvents::BUYER, 'complaint_answered']))->assertOk()->assertDontSee('title_bn');
        $this->get(route('admin.order_messages.edit', [OrderEvents::BUYER, 'nothing']))->assertNotFound();
        $words = [];
        foreach (['title', 'body', 'sms'] as $part) {
            foreach (['bn', 'en'] as $locale) {
                $words[$part.'_'.$locale] = OrderTexts::start(OrderEvents::BUYER, 'accepted', $part, $locale);
            }
        }
        $this->put(route('admin.order_messages.words', $url), ['sms_bn' => 'অর্ডার {nomber}'] + $words)->assertSessionHasErrors('sms_bn');
        $this->put(route('admin.order_messages.words', $url), ['sms_bn' => 'অর্ডার {number'] + $words)->assertSessionHasErrors('sms_bn');
        $this->put(route('admin.order_messages.words', $url), ['sms_bn' => ''] + $words)->assertSessionHasErrors('sms_bn');
        $this->put(route('admin.order_messages.words', $url), ['sms_bn' => 'ভাই, {seller} অর্ডার {number} নিয়েছেন'] + $words)->assertSessionHasNoErrors();
        OrderMessageSettings::fake(null);
        $this->assertSame(['sms' => ['bn' => 'ভাই, {seller} অর্ডার {number} নিয়েছেন']], OrderMessageSettings::all()['texts']['buyer.accepted'], 'only what differs is kept');

        $order = $this->fresh();
        $this->assertStringStartsWith('ভাই, ', (string) OrderTexts::make(OrderEvents::BUYER, 'accepted', 'sms', 'bn', OrderTexts::values($order, 'bn')));

        $this->signInAdmin();
        $this->delete(route('admin.order_messages.reset', $url))->assertRedirect();
        OrderMessageSettings::fake(null);
        $this->assertSame([], OrderMessageSettings::all()['texts']);
    }

    public function test_who_may_open_and_change_the_admin_page(): void
    {
        $this->signInAdmin(['content']);
        $this->get(route('admin.order_messages.index'))->assertOk();
        $this->put(route('admin.order_messages.update'), ['max_per_order' => 1, 'daily_max' => 1, 'change_reason' => 'না'])->assertForbidden();
        $this->signInAdmin(['finance']);
        $this->get(route('admin.order_messages.index'))->assertForbidden();
    }

    public function test_the_seller_page_shows_the_cost_and_saves(): void
    {
        $this->platform(['sent']);
        $this->asSeller();
        $this->get(route('panel.seller_messages.edit'))->assertOk()->assertSee(__('order_messages.panel.paid_by_us'))->assertSee(__('order_messages.panel.buy'));
        $this->put(route('panel.seller_messages.update'), ['events' => ['x']])->assertSessionHasErrors('events.0');
        $this->put(route('panel.seller_messages.update'), ['events' => ['placed', 'refunded']])->assertSessionHasNoErrors()->assertRedirect(route('panel.seller_messages.edit'));
        $this->assertSame(['placed', 'refunded'], OrderMessageSettings::ofSeller($this->business->refresh()));
        $this->assertDatabaseHas('audit_logs', ['event' => 'commerce.seller.order.sms_events', 'business_id' => $this->business->id]);
        $this->put(route('panel.seller_messages.update'), [])->assertSessionHasNoErrors();
        $this->assertSame([], OrderMessageSettings::ofSeller($this->business->refresh()));
    }

    public function test_a_message_stopped_half_way_is_never_sent_again(): void
    {
        $this->platform(['accepted']);
        SellerOrders::accept($this->business, $this->fresh(), $this->ownerId);
        OrderSms::query()->update(['status' => OrderSms::SENDING, 'updated_at' => now()->subHour()]);
        OrderSmsSender::run();
        $this->assertSame([[], OrderSms::FAILED, 'interrupted'], [$this->gone, OrderSms::query()->sole()->status, OrderSms::query()->sole()->reason]);
    }

    public function test_an_answer_to_a_complaint_reaches_a_visitor_by_sms(): void
    {
        $this->platform(['complaint']);
        $order = $this->fresh();
        OrderNotices::sms($order, 'complaint_answered', 'c1-1');
        OrderNotices::sms($order, 'complaint_answered', 'c1-1');
        OrderSmsSender::run();
        $this->assertCount(1, $this->gone);
        $this->assertStringContainsString($order->number, $this->gone[0][1]);
    }
}
