<?php

namespace App\Modules\LaundrySms\Tests;

use App\Modules\LaundryBills\Support\Bills;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryOrders\Tests\LaundrySetup;
use App\Modules\LaundrySms\Models\LaundryMessage;
use App\Modules\LaundrySms\Support\Consents;
use App\Modules\LaundrySms\Support\ReadySettings;
use App\Modules\LaundrySms\Support\ReadySms;
use App\Modules\LaundrySms\Support\ReadyWords;
use App\Modules\LaundrySms\Support\Told;
use App\Modules\LaundrySms\Support\Waiting;
use App\Modules\LaundrySms\Support\WaitingItem;
use App\Modules\LaundryWork\Support\Work;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsGateway;
use App\Modules\Sms\Support\SmsWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M43.06 Telling customers: off at the start, only with a yes, in the day, once, two reminders at most, within the limits, an empty balance, an order set back. Added by hand (batch 27). */
class ReadySmsTest extends TestCase
{
    use LaundrySetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLaundry();
    }

    private function ready(?array $lines = null, array $more = []): LaundryOrder
    {
        $order = $this->laundryOrder($lines, $more);
        Work::ready($order, $this->laundryUserId);

        return $order->fresh();
    }

    private function smsOn(int $balance = 100, int $day = 50, int $month = 1000): void
    {
        ReadySettings::save($this->laundry, ['sms' => 1, 'sms_day' => $day, 'sms_month' => $month]);
        $balance > 0 && SmsWallet::credit($this->laundry, $balance, 'purchase');
    }

    private function agrees(): void
    {
        Consents::set($this->laundry, (string) $this->rasheda->getKey(), true, $this->laundryUserId);
    }

    /** @return list<array{0: string, 1: ?string}> kind, why no SMS */
    private function list(): array
    {
        return Waiting::of($this->laundry->fresh())->map(fn (WaitingItem $i) => [$i->kind, $i->noSms])->all();
    }

    /** @return list<string> */
    private function sent(): array
    {
        return SmsMessage::query()->withoutGlobalScope('business')->where('purpose', 'laundry_ready')->orderBy('created_at')->orderBy('id')->pluck('body')->all();
    }

    public function test_the_list_works_without_sms_and_nothing_goes_while_it_is_off(): void
    {
        $this->laundryOrder();
        $order = $this->ready();
        Bills::advance($order, [['account_id' => $this->laundryCash, 'amount' => '100']], $this->laundryUserId);
        SmsWallet::credit($this->laundry, 50, 'purchase');
        $this->agrees();
        $this->assertSame([['ready', 'off']], $this->list());
        $item = Waiting::of($this->laundry)->sole();
        $this->assertSame([4, 14000, 0, '+8801711556677'], [$item->pieces, $item->due, $item->days, $item->mobile()]);
        $this->assertStringContainsString('অর্ডার '.$order->number().'-এর ৪টা কাপড় প্রস্তুত। বাকি টাকা: ৳১৪০।', ReadyWords::text($this->laundry, $item));
        $this->assertSame(['sent' => 0, 'failed' => 0], ReadySms::run());

        Told::mark($this->laundry, (string) $order->getKey(), 'ready', 'told', $this->laundryOwner);
        $this->assertSame([], $this->list());
        $this->assertTrue(Told::undo(LaundryMessage::query()->sole()));
        $this->assertCount(1, $this->list());
        $this->assertSame([], $this->sent());
    }

    public function test_only_with_a_yes_and_once(): void
    {
        $this->ready();
        $this->smsOn();
        ReadySms::run();
        $this->assertSame([['ready', 'not_agreed']], $this->list());
        Consents::set($this->laundry, (string) $this->rasheda->getKey(), false, $this->laundryUserId);
        ReadySms::run();
        $this->agrees();
        $this->rasheda->forceFill(['sms_opt_out' => true])->save();
        $this->assertSame([['ready', 'opted_out']], $this->list());
        ReadySms::run();
        $this->assertSame([], $this->sent());

        $this->rasheda->forceFill(['sms_opt_out' => false])->save();
        $this->assertSame(['sent' => 1, 'failed' => 0], ReadySms::run());
        $this->assertSame(['sent' => 0, 'failed' => 0], ReadySms::run());
        $this->assertCount(1, $this->sent());
        $parts = (int) SmsMessage::query()->withoutGlobalScope('business')->value('segments');
        $this->assertSame(100 - $parts, SmsWallet::balance($this->laundry));
        $this->assertLessThanOrEqual(ReadySms::cost($this->laundry->fresh())['parts'], $parts);
    }

    public function test_ready_at_night_goes_in_the_morning(): void
    {
        $this->smsOn();
        $this->agrees();
        $this->laundryClock('2026-12-23 21:00');
        $this->ready();
        ReadySms::run();
        $this->laundryClock('2026-12-24 08:59');
        ReadySms::run();
        $this->assertSame([], $this->sent());
        $this->laundryClock('2026-12-24 09:00');
        ReadySms::run();
        $this->assertCount(1, $this->sent());
    }

    public function test_set_back_before_the_sms_went_and_told_once_when_it_is_ready_again(): void
    {
        $this->smsOn();
        $this->agrees();
        $order = $this->ready();
        Work::undo($order, $this->laundryUserId);
        ReadySms::run();
        $this->assertSame([], $this->sent());
        Work::ready($order->fresh(), $this->laundryUserId);
        ReadySms::run();
        $this->assertCount(1, $this->sent());
        Work::undo($order->fresh(), $this->laundryUserId);
        Work::ready($order->fresh(), $this->laundryUserId);
        ReadySms::run();
        $this->assertCount(1, $this->sent());
        $this->assertSame([], $this->list());
    }

    public function test_not_collected_two_times_at_most(): void
    {
        $this->smsOn();
        $this->agrees();
        $order = $this->ready();
        ReadySms::run();
        foreach (['2026-12-29', '2026-12-30', '2027-01-02', '2027-01-07', '2027-02-10'] as $day) {
            $this->laundryClock($day.' 10:00');
            ReadySms::run();
            ReadySms::run();
        }
        $this->assertSame(['ready', 'first', 'second'], LaundryMessage::query()->orderBy('created_at')->pluck('kind')->all());
        $this->assertStringContainsString('২৩-১২-২০২৬ থেকে প্রস্তুত আছে', $this->sent()[1]);

        // Collected: nothing more.
        $other = $this->ready(null, ['due_on' => '2027-02-12']);
        $this->laundryClock('2027-02-20 10:00');
        $this->assertSame(['first'], array_column($this->list(), 0));
        Bills::create($other, [], $this->laundryUserId);
        Work::give($other->fresh(), $other->pieces()->pluck('id')->all(), ['form_key' => (string) Str::uuid()], $this->laundryUserId);
        $this->assertSame([], $this->list());

        // Not wanted: no days.
        ReadySettings::save($this->laundry, ['first_days' => 0, 'second_days' => 0]);
        LaundryMessage::query()->delete();
        $this->assertSame(['ready'], array_column($this->list(), 0));
        $this->assertSame((string) $order->getKey(), (string) Waiting::of($this->laundry)->sole()->order->getKey());
    }

    public function test_the_limits_of_a_day_and_a_month(): void
    {
        $this->smsOn(200, 1, 2);
        $this->agrees();
        foreach (range(1, 4) as $i) {
            $this->ready([$this->clothes($this->shirt, $this->washIron)]);
        }
        ReadySms::run();
        ReadySms::run();
        $this->assertCount(1, $this->sent());
        foreach (['2026-12-24 12:00', '2026-12-25 12:00'] as $at) {
            $this->laundryClock($at);
            ReadySms::run();
        }
        $this->assertCount(2, $this->sent());
        $this->assertSame(['day' => 0, 'month' => 2], ReadySms::used($this->laundry));
    }

    public function test_an_empty_balance_stops_with_one_notice(): void
    {
        $this->ready();
        $this->smsOn(0);
        $this->agrees();
        ReadySms::run();
        ReadySms::run();
        $this->assertSame([[], 0, 0], [$this->sent(), LaundryMessage::query()->count(), SmsWallet::balance($this->laundry)]);
        $notice = Notification::query()->where('type', 'laundry.sms_empty')->where('channel', Notification::IN_APP)->sole();
        $this->assertSame('গ্রাহকের কাছে SMS যাচ্ছে না', $notice->title);
        $this->get(route('panel.laundry_sms.index'))->assertOk()->assertSee(__('laundry_sms.empty_sms'));
        SmsWallet::credit($this->laundry, 20, 'purchase');
        ReadySms::run();
        $this->assertCount(1, $this->sent());
        $this->assertNull(ReadySettings::emptySince($this->laundry->fresh()));
    }

    public function test_one_that_failed_or_stopped_half_way_is_for_a_call(): void
    {
        $this->app->bind(SmsGateway::class, fn () => new class implements SmsGateway
        {
            public function send(string $mobile, string $body, ?string $senderId = null): array
            {
                return ['ok' => false, 'provider_ref' => null, 'error' => 'down'];
            }
        });
        $order = $this->ready();
        $this->smsOn();
        $this->agrees();
        $this->assertSame(['sent' => 0, 'failed' => 1], ReadySms::run());
        $this->assertSame(['sent' => 0, 'failed' => 0], ReadySms::run());
        $this->assertSame([['ready', 'failed']], $this->list());
        Told::mark($this->laundry, (string) $order->getKey(), 'ready', 'told', $this->laundryOwner);
        $this->assertSame([], $this->list());

        $next = $this->ready();
        Told::take($this->laundry, $next, 'ready', LaundryMessage::SENDING);
        $this->laundryClock('2026-12-23 11:16');
        ReadySms::run();
        $this->assertSame('interrupted', LaundryMessage::query()->where('order_id', $next->getKey())->value('reason'));
        $this->assertSame([['ready', 'failed']], $this->list());
    }

    public function test_the_module_off_a_closed_business_and_old_rows(): void
    {
        $order = $this->ready();
        $this->smsOn();
        $this->agrees();
        $this->laundryModule('M43', false);
        ReadySms::run();
        $this->laundryModule('M43');
        DB::table('businesses')->where('id', $this->laundry->getKey())->update(['status' => 'closed']);
        ReadySms::run();
        $this->assertSame([], $this->sent());
        Told::take($this->laundry, $order, 'ready', 'told');
        $this->laundryClock('2028-01-23 11:00');
        $this->assertSame(0, Told::purge());
        LaundryOrder::query()->whereKey($order->getKey())->update(['state' => 'delivered']);
        $this->assertSame(1, Told::purge());
        Told::forget($this->laundryUserId);
        $this->assertNull(Consents::of($this->laundry, (string) $this->rasheda->getKey()));
    }

    public function test_an_english_business_writes_english(): void
    {
        $this->laundry->forceFill(['settings' => ['document_language' => 'en'] + (array) $this->laundry->settings, 'name' => 'Clean Laundry'])->save();
        $order = $this->ready();
        $this->assertSame('Clean Laundry: 4 pieces of your order '.$order->serial.' are ready. Money due: ৳240.', ReadyWords::text($this->laundry, Waiting::of($this->laundry)->sole()));
    }

    public function test_the_pages(): void
    {
        $order = $this->ready();
        $this->get(route('panel.laundry_sms.index'))->assertOk()->assertSee('tel:+8801711556677', false)->assertSee(__('laundry_sms.list.told'))->assertDontSee(__('laundry_sms.list.not_agreed'));
        $this->get(route('panel.laundry_orders.create'))->assertOk()->assertDontSee('name="sms_ok"', false);
        $this->get(route('panel.laundry_sms.settings'))->assertOk()->assertSee('৫০');

        $form = ['sms' => '1', 'sms_day' => '৪০', 'sms_month' => '৮০০', 'first_days' => '৫', 'second_days' => '১০', 'ready_bn' => 'কাপড় প্রস্তুত। {business}', 'again_bn' => ReadyWords::start('again', 'bn')];
        $this->put(route('panel.laundry_sms.settings.save'), ['ready_bn' => '{mobile} প্রস্তুত'] + $form)->assertSessionHasErrors('ready_bn');
        $this->put(route('panel.laundry_sms.settings.save'), ['ready_bn' => str_repeat('কাপড় প্রস্তুত ', 25)] + $form)->assertSessionHasErrors('ready_bn');
        $this->put(route('panel.laundry_sms.settings.save'), ['second_days' => '৫'] + $form)->assertSessionHasErrors('second_days');
        $this->put(route('panel.laundry_sms.settings.save'), $form)->assertSessionHasNoErrors();
        $set = ReadySettings::of($this->laundry->fresh());
        $this->assertSame([1, 40, 800, 5, 10, 'কাপড় প্রস্তুত। {business}', null], [$set['sms'], $set['sms_day'], $set['sms_month'], $set['first_days'], $set['second_days'], $set['ready_bn'], $set['again_bn']]);
        $this->laundry->refresh();

        // Asked at the order, or in the list.
        $this->get(route('panel.laundry_orders.create'))->assertOk()->assertSee('name="sms_ok"', false);
        $this->get(route('panel.laundry_orders.show', $order))->assertOk()->assertSee(__('laundry_sms.consent.question'));
        $this->get(route('panel.laundry_sms.index'))->assertOk()->assertSee(__('laundry_sms.list.not_agreed'));
        $this->post(route('panel.laundry_sms.consent', $this->rasheda), ['yes' => '1'])->assertSessionHas('success');
        $this->assertTrue(Consents::of($this->laundry, (string) $this->rasheda->getKey()));
        $this->get(route('panel.laundry_sms.index'))->assertOk()->assertSee(__('laundry_sms.list.by_itself'));
        $this->post(route('panel.laundry_sms.mark'), ['order' => (string) $order->getKey(), 'kind' => 'ready', 'state' => 'told'])->assertSessionHas('success');
        $this->post(route('panel.laundry_sms.mark'), ['order' => (string) $order->getKey(), 'kind' => 'ready', 'state' => 'told'])->assertSessionHas('error');

        foreach (['index', 'settings'] as $page) {
            $this->laundryOwner->forceFill(['locale' => 'en'])->save();
            $html = $this->withSession(['locale' => 'en'])->get(route('panel.laundry_sms.'.$page))->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\blaundry_[a-z]+\.[a-z_]+/', (string) preg_replace('/(href|action|src|for|id|name)="[^"]*"/', '', $html));
        }
        $this->laundryOwner->forceFill(['locale' => 'bn'])->save();
        $this->withSession(['locale' => 'bn']);
        $this->delete(route('panel.laundry_sms.undo', LaundryMessage::query()->sole()))->assertSessionHas('success');

        $this->asLaundryStaff('viewer');
        $this->get(route('panel.laundry_sms.index'))->assertOk()->assertSee('রাশেদা বেগম')->assertDontSee('1711556677');
        $this->get(route('panel.laundry_sms.settings'))->assertForbidden();
        $this->post(route('panel.laundry_sms.mark'), ['order' => (string) $order->getKey(), 'kind' => 'ready', 'state' => 'told'])->assertForbidden();
        $this->asLaundryStaff();
        $this->get(route('panel.laundry_sms.index'))->assertOk()->assertSee('tel:+8801711556677', false);
        $this->signInOwner('laundry');
        $this->get(route('panel.laundry_sms.index'))->assertOk()->assertDontSee('রাশেদা বেগম');
        $this->post(route('panel.laundry_sms.consent', $this->rasheda), ['yes' => '0'])->assertNotFound();
    }

    public function test_the_tick_at_the_order(): void
    {
        $this->smsOn();
        $form = ['name' => 'করিম মিয়া', 'mobile' => '০১৭১১০০০০৫৫', 'due_on' => '2026-12-25', 'lines' => [['what' => $this->shirt->getKey().':'.$this->washIron->getKey(), 'qty' => '২']]];
        $this->post(route('panel.laundry_orders.store'), $form + ['form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $party = LaundryOrder::query()->sole()->party_id;
        $this->assertNull(Consents::of($this->laundry, (string) $party));
        $this->post(route('panel.laundry_orders.store'), $form + ['form_key' => (string) Str::uuid(), 'sms_ok' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue(Consents::of($this->laundry, (string) $party));
    }
}
