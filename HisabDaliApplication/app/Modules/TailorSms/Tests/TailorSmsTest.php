<?php

namespace App\Modules\TailorSms\Tests;

use App\Modules\Notifications\Models\Notification;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsWallet;
use App\Modules\TailorOrders\Models\TailorOrder;
use App\Modules\TailorOrders\Tests\TailorSetup;
use App\Modules\TailorSms\Models\TailorMessage;
use App\Modules\TailorSms\Support\Consents;
use App\Modules\TailorSms\Support\ReadySettings;
use App\Modules\TailorSms\Support\ReadySms;
use App\Modules\TailorSms\Support\Told;
use App\Modules\TailorSms\Support\Waiting;
use App\Modules\TailorSms\Support\WaitingItem;
use App\Modules\TailorWork\Support\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M62.03 "Your clothes are ready": off at the start, only with a yes, in the day, once for an order and once after a fitting, within the limits, an empty balance; the list for a call. Added by hand (batch 37). */
class TailorSmsTest extends TestCase
{
    use RefreshDatabase;
    use TailorSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTailor();
    }

    private function ready(): TailorOrder
    {
        return $this->steps($this->order([$this->sew($this->panjabi, 1, ['figures' => ['length' => '40.5']])], ['amount' => '100']));
    }

    private function smsOn(int $balance = 100, int $day = 50): void
    {
        ReadySettings::save($this->shop, ['sms' => 1, 'sms_day' => $day, 'sms_month' => 1000]);
        $balance > 0 && SmsWallet::credit($this->shop, $balance, 'purchase');
    }

    private function agrees(): void
    {
        Consents::set($this->shop, (string) $this->malek->getKey(), true, $this->by);
    }

    /** @return list<array{0: string, 1: ?string}> kind, why no SMS */
    private function list(): array
    {
        return Waiting::of($this->shop->fresh())->map(fn (WaitingItem $i) => [$i->kind, $i->noSms])->all();
    }

    /** @return list<string> */
    private function sent(): array
    {
        return SmsMessage::query()->withoutGlobalScope('business')->where('purpose', 'tailor_ready')->orderBy('created_at')->orderBy('id')->pluck('body')->all();
    }

    public function test_nothing_goes_while_it_is_off_and_the_list_is_for_a_call(): void
    {
        $this->order();
        $order = $this->ready();
        SmsWallet::credit($this->shop, 50, 'purchase');
        $this->agrees();
        $this->assertSame([['ready', 'off']], $this->list());
        ReadySms::run();
        $this->assertSame([], $this->sent());
        $this->clean($this->get('/panel/tailor_sms'))->assertSee('আবদুল মালেক')->assertDontSee('৪০½')->assertSee('৳৩৫০');
        $this->post('/panel/tailor_sms/mark', ['order' => (string) $order->getKey(), 'kind' => 'ready', 'state' => 'told'])->assertSessionHas('success');
        $this->assertSame([], $this->list());
        $this->post('/panel/tailor_sms/mark', ['order' => (string) $order->getKey(), 'kind' => 'ready', 'state' => 'told'])->assertSessionHas('error');
        $this->delete('/panel/tailor_sms/told/'.TailorMessage::query()->withoutGlobalScope('business')->sole()->getKey())->assertSessionHas('success');
        $this->assertCount(1, $this->list());
    }

    public function test_it_goes_once_with_a_yes_in_the_day_and_once_after_a_fitting(): void
    {
        $order = $this->ready();
        $this->smsOn();
        $this->assertSame([['ready', 'not_agreed']], $this->list());
        ReadySms::run();
        $this->assertSame([], $this->sent());
        $this->agrees();
        $this->clock('2026-12-26 22:00');
        ReadySms::run();
        $this->assertSame([], $this->sent());
        $this->clock('2026-12-27 09:01');
        ReadySms::run();
        ReadySms::run();
        $this->assertSame([$this->shop->name.': আপনার অর্ডার ১-এর ১টা কাপড় তৈরি। বাকি টাকা: ৳৩৫০।'], $this->sent());
        $this->assertSame(1, ReadySms::used($this->shop)['day']);

        $this->give($order, null, ['amount' => '350']);
        Work::fitting($order->pieces()->first(), 'হাতা ছোট', $this->by);
        $this->steps($order, 1);
        $this->assertSame([['fitting', null]], $this->list());
        ReadySms::run();
        ReadySms::run();
        $this->assertCount(2, $this->sent());
        $this->assertStringContainsString('বাকি টাকা: নেই', $this->sent()[1]);
    }

    public function test_limits_and_an_empty_balance(): void
    {
        $this->agrees();
        $this->ready();
        $this->ready();
        $this->smsOn(0);
        ReadySms::run();
        ReadySms::run();
        $this->assertSame([], $this->sent());
        $this->assertSame(1, Notification::query()->where('type', 'tailor.sms_empty')->where('channel', Notification::IN_APP)->count());
        SmsWallet::credit($this->shop, 100, 'purchase');
        ReadySettings::save($this->shop, ['sms_day' => 1]);
        ReadySms::run();
        $this->assertCount(1, $this->sent());
        $this->clock('2026-12-27 10:00');
        ReadySms::run();
        $this->assertCount(2, $this->sent());
        Told::forget($this->by);
        $this->assertSame(0, TailorMessage::query()->withoutGlobalScope('business')->count());
    }

    public function test_the_switch_the_words_and_the_tick_of_the_order(): void
    {
        foreach (['bn', 'en'] as $locale) {
            $this->withSession(['locale' => $locale]);
            $this->clean($this->get('/panel/tailor_sms/settings'));
            $this->clean($this->get('/panel/tailor_sms'));
        }

        $form = ['sms' => '1', 'sms_day' => '২০', 'sms_month' => '২০০'];
        $this->put('/panel/tailor_sms/settings', $form + ['ready_bn' => 'মাপ {chest}'])->assertSessionHasErrors('ready_bn');
        $this->put('/panel/tailor_sms/settings', $form + ['ready_bn' => str_repeat('লম্বা কথা ', 39)])->assertSessionHasErrors('ready_bn');
        $this->put('/panel/tailor_sms/settings', $form + ['ready_bn' => '{name}, কাপড় তৈরি।'])->assertSessionHasNoErrors();
        $this->assertSame([1, 20, 200, '{name}, কাপড় তৈরি।'], array_slice(array_values(ReadySettings::of($this->shop->fresh())), 0, 4));
        $this->clean($this->get('/panel/tailor_orders/create'))->assertSee('sms_ok');
        $this->post('/panel/tailor_orders', ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->malek->getKey(), 'lines' => [['garment_id' => (string) $this->panjabi->getKey()]], 'sms_ok' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue(Consents::of($this->shop, (string) $this->malek->getKey()));
        $this->get('/panel/tailor_orders/create?party='.$this->malek->getKey())->assertDontSee('sms_ok');

        $this->only(['commerce.tailoring.order.view']);
        $this->get('/panel/tailor_sms/settings')->assertForbidden();
        $this->post('/panel/tailor_sms/mark', [])->assertForbidden();
    }

    /** An SMS that was tried and may have gone out: "told" pressed and taken back does not send a second one. */
    public function test_taking_back_told_never_sends_a_second_sms(): void
    {
        $this->smsOn();
        $this->agrees();
        $order = $this->ready();
        TailorMessage::query()->withoutGlobalScope('business')->getQuery()->insert(['id' => (string) Str::uuid(), 'business_id' => $this->shop->getKey(), 'order_id' => $order->getKey(), 'party_id' => $order->party_id, 'kind' => 'ready', 'day' => '2026-12-26', 'state' => 'failed', 'reason' => 'interrupted', 'created_at' => now(), 'updated_at' => now()]);
        Told::mark($this->shop, (string) $order->getKey(), 'ready', 'told', $this->owner);
        $row = TailorMessage::query()->withoutGlobalScope('business')->sole();
        $this->delete('/panel/tailor_sms/told/'.$row->getKey())->assertSessionHas('success');
        $this->assertSame([['ready', 'failed']], $this->list());
        ReadySms::run();
        $this->assertSame([], $this->sent());
    }
}
