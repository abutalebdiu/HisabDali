<?php

namespace App\Modules\RepairSms\Tests;

use App\Modules\Notifications\Models\Notification;
use App\Modules\Repairs\Models\RepairTicket;
use App\Modules\Repairs\Support\Steps;
use App\Modules\Repairs\Tests\RepairSetup;
use App\Modules\RepairSms\Models\RepairMessage;
use App\Modules\RepairSms\Support\Consents;
use App\Modules\RepairSms\Support\ReadySettings;
use App\Modules\RepairSms\Support\ReadySms;
use App\Modules\RepairSms\Support\Told;
use App\Modules\RepairSms\Support\Waiting;
use App\Modules\RepairSms\Support\WaitingItem;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M63.03 "Your repair is ready": off at the start, only with a yes, in the day, once for a ticket, never for a thing that was not repaired, within the limits, an empty balance; the list for a call. Added by hand (batch 38). */
class RepairSmsTest extends TestCase
{
    use RefreshDatabase;
    use RepairSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRepairs();
    }

    private function smsOn(int $balance = 100, int $day = 50): void
    {
        ReadySettings::save($this->shop, ['sms' => 1, 'sms_day' => $day, 'sms_month' => 1000]);
        $balance > 0 && SmsWallet::credit($this->shop, $balance, 'purchase');
    }

    private function agrees(): void
    {
        Consents::set($this->shop, (string) $this->rahim->getKey(), true, $this->by);
    }

    /** @return list<array{0: string, 1: ?string}> kind, why no SMS */
    private function list(): array
    {
        return Waiting::of($this->shop->fresh())->map(fn (WaitingItem $i) => [$i->kind, $i->noSms])->all();
    }

    /** @return list<string> */
    private function sent(): array
    {
        return SmsMessage::query()->withoutGlobalScope('business')->where('purpose', 'repair_ready')->orderBy('created_at')->orderBy('id')->pluck('body')->all();
    }

    public function test_nothing_goes_while_it_is_off_and_the_list_is_for_a_call(): void
    {
        $this->ticket();
        $ticket = $this->readyTicket(['amount' => '500']);
        SmsWallet::credit($this->shop, 50, 'purchase');
        $this->agrees();
        $this->assertSame([['ready', 'off']], $this->list());
        ReadySms::run();
        $this->assertSame([], $this->sent());
        $this->clean($this->get('/panel/repair_sms'))->assertSee('রহিম উদ্দিন')->assertSee('৳১,৫০০');
        $mark = ['ticket' => (string) $ticket->getKey(), 'kind' => 'ready', 'state' => 'told'];
        $this->post('/panel/repair_sms/mark', $mark)->assertSessionHas('success');
        $this->assertSame([], $this->list());
        $this->post('/panel/repair_sms/mark', $mark)->assertSessionHas('error');
        $this->clean($this->get('/panel/repair_sms'));
        $this->delete('/panel/repair_sms/told/'.RepairMessage::query()->withoutGlobalScope('business')->sole()->getKey())->assertSessionHas('success');
        $this->assertCount(1, $this->list());
    }

    public function test_it_goes_once_with_a_yes_in_the_day_without_imei_fault_or_price(): void
    {
        $ticket = $this->readyTicket(['model' => 'Samsung A12 356938035643809', 'imei' => '356938035643809']);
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
        $this->assertSame([$this->shop->name.': আপনার মোবাইল Samsung A12 (টিকিট ১) তৈরি। এসে নিয়ে যান।'], $this->sent());
        $this->assertSame(1, ReadySms::used($this->shop)['day']);
        // One step back and ready again: not told twice.
        Steps::back($ticket);
        $this->steps($ticket, 1);
        ReadySms::run();
        $this->assertCount(1, $this->sent());
    }

    public function test_a_thing_that_was_not_repaired_is_told_by_a_person(): void
    {
        $this->smsOn();
        $this->agrees();
        Steps::fail($this->ticket(), 'বোর্ড নষ্ট', $this->by);
        $this->assertSame([['failed', 'not_fixed']], $this->list());
        ReadySms::run();
        $this->assertSame([], $this->sent());
        $this->clean($this->get('/panel/repair_sms'))->assertSee('মেরামত হয়নি')->assertDontSee('বোর্ড নষ্ট');
    }

    public function test_limits_and_an_empty_balance(): void
    {
        $this->agrees();
        $this->readyTicket();
        $this->readyTicket();
        $this->smsOn(0);
        ReadySms::run();
        ReadySms::run();
        $this->assertSame([], $this->sent());
        $this->assertSame(1, Notification::query()->where('type', 'repair.sms_empty')->where('channel', Notification::IN_APP)->count());
        SmsWallet::credit($this->shop, 100, 'purchase');
        ReadySettings::save($this->shop, ['sms_day' => 1]);
        ReadySms::run();
        $this->assertCount(1, $this->sent());
        $this->clock('2026-12-27 10:00');
        ReadySms::run();
        $this->assertCount(2, $this->sent());
        Told::forget($this->by);
        $this->assertSame(0, RepairMessage::query()->withoutGlobalScope('business')->count());
    }

    public function test_the_switch_the_words_and_the_tick_of_the_ticket(): void
    {
        $form = ['sms' => '1', 'sms_day' => '২০', 'sms_month' => '২০০'];
        $this->put('/panel/repair_sms/settings', $form + ['ready_bn' => 'IMEI {imei}'])->assertSessionHasErrors('ready_bn');
        $this->put('/panel/repair_sms/settings', $form + ['ready_bn' => str_repeat('লম্বা কথা ', 39)])->assertSessionHasErrors('ready_bn');
        $this->put('/panel/repair_sms/settings', $form + ['ready_bn' => '{name}, {thing} তৈরি। বাকি {due}।'])->assertSessionHasNoErrors();
        $this->assertSame([1, 20, 200, '{name}, {thing} তৈরি। বাকি {due}।'], array_slice(array_values(ReadySettings::of($this->shop->fresh())), 0, 4));

        foreach (['bn', 'en'] as $locale) {
            $this->withSession(['locale' => $locale]);
            $this->clean($this->get('/panel/repair_sms/settings'));
        }

        $this->withSession(['locale' => 'bn']);
        $this->clean($this->get('/panel/repairs/create'))->assertSee('sms_ok');
        $this->post('/panel/repairs', ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->rahim->getKey(), 'kind' => 'phone', 'model' => 'A12', 'fault' => 'চলে না', 'sms_ok' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue(Consents::of($this->shop, (string) $this->rahim->getKey()));
        $this->get('/panel/repairs/create?party='.$this->rahim->getKey())->assertDontSee('sms_ok');
        $this->clean($this->get('/panel/repairs/'.RepairTicket::query()->withoutGlobalScope('business')->sole()->getKey()))->assertSee('মেরামত শেষ হলে SMS পাবেন');

        $this->only(['commerce.phone_shop.repair.view']);
        $this->get('/panel/repair_sms/settings')->assertForbidden();
        $this->post('/panel/repair_sms/mark', [])->assertForbidden();
    }

    /** An SMS that was tried and may have gone out: "told" pressed and taken back does not send a second one. */
    public function test_taking_back_told_never_sends_a_second_sms(): void
    {
        $this->smsOn();
        $this->agrees();
        $ticket = $this->readyTicket();
        RepairMessage::query()->withoutGlobalScope('business')->getQuery()->insert(['id' => (string) Str::uuid(), 'business_id' => $this->shop->getKey(), 'ticket_id' => $ticket->getKey(), 'party_id' => $ticket->party_id, 'kind' => 'ready', 'day' => '2026-12-26', 'state' => 'failed', 'reason' => 'interrupted', 'created_at' => now(), 'updated_at' => now()]);
        Told::mark($this->shop, (string) $ticket->getKey(), 'ready', 'told', $this->owner);
        $this->delete('/panel/repair_sms/told/'.RepairMessage::query()->withoutGlobalScope('business')->sole()->getKey())->assertSessionHas('success');
        $this->assertSame([['ready', 'failed']], $this->list());
        ReadySms::run();
        $this->assertSame([], $this->sent());
    }
}
