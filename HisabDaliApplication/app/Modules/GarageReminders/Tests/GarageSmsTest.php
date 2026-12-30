<?php

namespace App\Modules\GarageReminders\Tests;

use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageJobs\Support\Steps;
use App\Modules\GarageReminders\Models\GarageMessage;
use App\Modules\GarageReminders\Support\Consents;
use App\Modules\GarageReminders\Support\GarageSms;
use App\Modules\GarageReminders\Support\Reminders;
use App\Modules\GarageReminders\Support\SmsRules;
use App\Modules\GarageReminders\Support\SmsWords;
use App\Modules\GarageVehicles\Support\Vehicles;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsText;
use App\Modules\Sms\Support\SmsWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M84.05 SMS of a garage: off at the start, only with a yes, in the day, once for a job and a service, some minutes after "ready" so that one press back stops it, within limits the owner types, an empty balance, no sum in it. Added by hand (batch 47). */
class GarageSmsTest extends TestCase
{
    use RefreshDatabase;
    use ReminderSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpReminders();
    }

    private function makeReady(): GarageJob
    {
        $this->labour($this->job, 300);

        return $this->ready($this->job);
    }

    public function test_nothing_goes_while_it_is_off_or_without_a_yes(): void
    {
        SmsWallet::credit($this->garage, 50, 'purchase');
        $this->assertSame([0, 0, null, null, null], array_values(array_slice(SmsRules::of($this->garage), 0, 5)));
        $this->agrees();
        $this->makeReady();
        $this->clock('2026-12-26 11:20');
        GarageSms::run();
        $this->assertDatabaseCount('sms_messages', 0);
        $this->smsOn(balance: 0);
        $this->agrees(false);
        GarageSms::run();
        $this->rahim->forceFill(['sms_opt_out' => true])->save();
        $this->agrees();
        GarageSms::run();
        $this->rahim->forceFill(['sms_opt_out' => false, 'mobile' => null])->save();
        GarageSms::run();
        $this->assertDatabaseCount('sms_messages', 0);
        $this->assertDatabaseCount('garage_messages', 0);
    }

    public function test_ready_goes_once_some_minutes_later_and_one_press_back_stops_it(): void
    {
        $this->smsOn();
        $this->agrees();
        $this->makeReady();
        GarageSms::run();
        $this->assertSame([], $this->sent('garage_ready'));
        // Taken back before the minutes were over.
        $this->clock('2026-12-26 11:03');
        Steps::back($this->job->refresh());
        $this->clock('2026-12-26 11:30');
        GarageSms::run();
        $this->assertSame([], $this->sent('garage_ready'));
        Steps::step($this->job->refresh(), $this->job->step, $this->by);
        $this->clean($this->get('/panel/garage_jobs/'.$this->job->getKey()));
        $this->clock('2026-12-26 11:36');
        GarageSms::run();
        GarageSms::run();
        $sent = $this->sent('garage_ready');
        $this->assertCount(1, $sent);
        $this->assertStringContainsString($this->vehicle->reg_no, $sent[0]);
        $this->assertStringContainsString('জব কার্ড ১)', $sent[0]);
        $this->assertStringNotContainsString('৳', $sent[0]);
        $this->assertStringNotContainsString('৩০০', $sent[0]);
        $this->assertDatabaseHas('garage_messages', ['job_id' => $this->job->getKey(), 'kind' => 'ready', 'state' => 'sent', 'day' => '2026-12-26']);
        // Back and ready again: he was told already.
        Steps::back($this->job->refresh());
        Steps::step($this->job->refresh(), $this->job->step, $this->by);
        $this->clock('2026-12-26 13:00');
        GarageSms::run();
        $this->assertCount(1, $this->sent('garage_ready'));
    }

    public function test_never_in_the_night_and_not_for_one_that_stands_ready_for_days(): void
    {
        $this->smsOn();
        $this->agrees();
        $this->clock('2026-12-26 19:58');
        $this->makeReady();

        foreach (['2026-12-26 20:04', '2026-12-27 03:00', '2026-12-27 08:59'] as $at) {
            $this->clock($at);
            GarageSms::run();
        }

        $this->assertDatabaseCount('sms_messages', 0);
        $this->clock('2026-12-27 09:00');
        GarageSms::run();
        $this->assertCount(1, $this->sent('garage_ready'));

        // Another, ready while the switch was off: switched on after a week, nothing goes for it.
        SmsRules::save($this->garage, ['ready' => 0]);
        $late = $this->job(['party_id' => (string) $this->rahim->getKey()]);
        $this->labour($late, 100);
        Consents::set($this->garage, (string) $late->party_id, true, $this->by);
        $this->ready($late);
        $this->clock('2027-01-03 11:00');
        SmsRules::save($this->garage, ['ready' => 1]);
        GarageSms::run();
        $this->assertCount(1, $this->sent('garage_ready'));
    }

    public function test_a_next_service_days_before_once_and_a_guess_is_called_a_guess(): void
    {
        $this->smsOn();
        $this->agrees();
        $this->read('2026-12-06', 11500);
        // 25 km a day: 250 km more = 10 days, 5 January.
        $row = $this->remind(['km' => 250]);
        // Written today for the day after tomorrow: he was here just now.
        $this->remind(['days' => 2, 'work' => 'ব্রেক']);
        GarageSms::run();
        $this->assertDatabaseCount('sms_messages', 0);
        $this->clock('2027-01-02 11:00');
        GarageSms::run();
        $this->assertSame([], $this->sent('garage_service'));
        $this->clock('2027-01-03 11:00');
        GarageSms::run();
        GarageSms::run();
        $sent = $this->sent('garage_service');
        $this->assertCount(1, $sent);
        $this->assertStringContainsString('আনুমানিক ০৫-০১-২০২৭', $sent[0]);
        $this->assertStringContainsString('ইঞ্জিন অয়েল', $sent[0]);
        $this->assertNotNull($row->refresh()->told_at);
        // The day moves: no second one.
        $this->clock('2027-01-06 11:00');
        Reminders::write($this->vehicle, ['work' => 'ইঞ্জিন অয়েল', 'on' => '2027-01-08'], $this->by, $row);
        $this->clock('2027-01-07 11:00');
        GarageSms::run();
        $this->assertCount(1, $this->sent('garage_service'));
    }

    public function test_it_goes_to_whose_vehicle_it_is_now_and_only_with_his_own_yes(): void
    {
        $this->smsOn();
        $this->agrees();
        $row = $this->remind(['days' => 10]);
        Vehicles::changeOwner($this->vehicle, ['owner_name' => 'নতুন মালিক', 'mobile' => '+8801811223344'], null, $this->by);
        $this->clock('2027-01-04 11:00');
        GarageSms::run();
        $this->assertDatabaseCount('sms_messages', 0);
        Consents::set($this->garage, (string) $this->vehicle->refresh()->party_id, true, $this->by);
        GarageSms::run();
        $this->assertSame((string) $this->vehicle->party_id, (string) GarageMessage::query()->where('reminder_id', $row->getKey())->value('party_id'));
        $this->assertStringNotContainsString('রহিম', $this->sent('garage_service')[0]);
    }

    public function test_limits_and_an_empty_balance(): void
    {
        $this->smsOn(['sms_day' => 1], 0);
        $this->agrees();
        $this->makeReady();
        $other = $this->job();
        $this->labour($other, 100);
        Consents::set($this->garage, (string) $other->party_id, true, $this->by);
        $this->ready($other);
        $this->clock('2026-12-26 12:00');
        GarageSms::run();
        GarageSms::run();
        // None left: nothing is written down, the owner hears it once.
        $this->assertDatabaseCount('garage_messages', 0);
        $this->assertSame(1, Notification::query()->where('type', 'garage.sms_empty')->where('channel', 'in_app')->count());
        $this->clean($this->get('/panel/garage_reminders'))->assertSee(__('garage_sms.empty'));
        SmsWallet::credit($this->garage, 100, 'purchase');
        GarageSms::run();
        GarageSms::run();
        $this->assertCount(1, $this->sent('garage_ready'));
        $this->assertNull(SmsRules::emptySince($this->garage->fresh()));
        $this->clock('2026-12-27 12:00');
        GarageSms::run();
        $this->assertCount(2, $this->sent('garage_ready'));
        $this->assertSame(['day' => 1, 'month' => 2], GarageSms::used($this->garage));
    }

    public function test_by_hand_from_the_list_and_told_by_phone(): void
    {
        $row = $this->remind(['days' => 20]);
        $page = '/panel/garage_reminders/'.$row->getKey();
        SmsWallet::credit($this->garage, 10, 'purchase');
        $this->post($page.'/sms')->assertSessionHas('error', __('garage_reminders.errors.sms_not_agreed'));
        $this->post('/panel/garage_sms/consent/'.$this->rahim->getKey(), ['yes' => 1])->assertSessionHas('success');
        // Without limits not even one by hand.
        $this->post($page.'/sms')->assertSessionHas('error', __('garage_reminders.errors.sms_no_limits'));
        SmsRules::save($this->garage, ['sms_day' => 5, 'sms_month' => 50]);
        $this->clock('2026-12-26 21:00');
        $this->post($page.'/sms')->assertSessionHas('error', __('garage_reminders.errors.sms_hour'));
        $this->clock('2026-12-27 11:00');
        $this->clean($this->get($page))->assertSee($page.'/sms', false);
        $this->post($page.'/sms')->assertSessionHas('success');
        $this->post($page.'/sms')->assertSessionHas('error', __('garage_reminders.errors.sms_told'));
        $this->post($page.'/told')->assertSessionHas('error');
        $this->assertCount(1, $this->sent('garage_service'));
        // An SMS that went is not taken back.
        $this->delete($page.'/told');
        $this->assertDatabaseHas('garage_messages', ['reminder_id' => $row->getKey(), 'state' => 'sent']);

        // One that failed is for a call; told and taken back it stays failed.
        $two = $this->remind(['days' => 1, 'work' => 'ব্রেক']);
        DB::table('garage_messages')->insert(['id' => (string) Str::uuid(), 'business_id' => $this->garage->getKey(), 'kind' => 'service', 'reminder_id' => $two->getKey(), 'day' => '2026-12-27', 'state' => 'failed', 'reason' => 'x']);
        $url = '/panel/garage_reminders/'.$two->getKey().'/told';
        $this->post($url)->assertSessionHas('success');
        $this->delete($url)->assertSessionHas('success');
        $this->assertDatabaseHas('garage_messages', ['reminder_id' => $two->getKey(), 'state' => 'failed']);
        // Old ones go at night, of what still waits they stay.
        $this->clock('2028-03-01 02:55');
        $this->assertSame(0, GarageSms::purge());
        DB::table('garage_reminders')->update(['state' => 'done']);
        $this->assertSame(2, GarageSms::purge());
    }

    public function test_the_settings_page_limits_words_and_length(): void
    {
        $url = '/panel/garage_sms';
        $this->clean($this->get($url))->assertDontSee('garage_sms.')->assertSee(__('garage_sms.limits'));
        // Switched on without limits: refused.
        $this->put($url, ['ready' => 1])->assertSessionHasErrors(['sms_day', 'sms_month']);
        $this->put($url, ['service' => 1, 'sms_day' => 5, 'sms_month' => 50])->assertSessionHasErrors('before');
        $this->put($url, ['ready' => 1, 'sms_day' => '৫', 'sms_month' => '৫০', 'ready_bn' => '{taka} দিন'])->assertSessionHasErrors('ready_bn');
        $this->put($url, ['ready' => 1, 'sms_day' => '৫', 'sms_month' => '৫০', 'service_bn' => str_repeat('অনেক কথা ', 40)])->assertSessionHasErrors('service_bn');
        $this->put($url, ['ready' => 1, 'service' => 1, 'before' => '৩', 'sms_day' => '৫', 'sms_month' => '৫০', 'ready_bn' => '{business}: {vehicle} তৈরি', 'service_bn' => SmsWords::start('service', 'bn')])->assertSessionHasNoErrors();
        $set = SmsRules::of($this->garage->fresh());
        $this->assertSame([1, 1, 3, 5, 50, '{business}: {vehicle} তৈরি', null], [$set['ready'], $set['service'], $set['before'], $set['sms_day'], $set['sms_month'], $set['ready_bn'], $set['service_bn']]);
        $this->clean($this->get($url))->assertSee('তৈরি');

        foreach (['bn', 'en'] as $locale) {
            foreach (SmsRules::SWITCHES as $kind) {
                $this->assertLessThanOrEqual(3, SmsWords::mostParts($this->garage, SmsWords::start($kind, $locale), $locale));
                $this->assertStringNotContainsString('{', SmsWords::sample($this->garage, $kind, $locale));
            }
        }

        // The words of the job say nothing that is not ours: a name in own words with somebody's name does not go out.
        $this->vehicle->forceFill(['reg_no' => null, 'reg_key' => null, 'name' => 'সাদা, রহিম ভাই ০১৭১১৫৫৬৬৮৮'])->save();
        $this->smsOn(['ready_bn' => null]);
        $this->agrees();
        $this->makeReady();
        $this->clock('2026-12-26 11:30');
        GarageSms::run();
        $body = $this->sent('garage_ready')[0];
        $this->assertStringContainsString('মোটরসাইকেল', $body);
        $this->assertStringNotContainsString('রহিম', $body);
        $this->assertSame(1, SmsMessage::query()->withoutGlobalScope('business')->count());
        $this->assertGreaterThan(0, SmsText::segments($body));
    }
}
