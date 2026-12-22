<?php

namespace App\Modules\Parties\Tests;

use App\Models\Business;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Models\PartyReminderLog;
use App\Modules\Parties\Support\DuesReminder;
use App\Modules\Parties\Support\ManualReminder;
use App\Modules\Parties\Support\PartySms;
use App\Modules\Sms\Support\SmsWallet;
use Carbon\Carbon;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Batch 5: M10.05 dues reminder job, the in-app list of parties not
 * reminded, the manual send with its cost preview. Uses the business SMS
 * contract of the Sms module (log gateway in tests). Hand-written; not run
 * in the build box (no vendor/). The pages need the new keys of the batch
 * report (core.party.reminder.create / .update) in Permissions::rows().
 */
class PartySmsTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private array $owner;

    protected function setUp(): void
    {
        parent::setUp();

        if (! PartySms::available()) {
            $this->markTestSkipped('The Sms module (BusinessSms, SmsWallet, SmsText) is not in this build.');
        }

        $this->withoutVite();
        $this->seed(UnitSeeder::class);
        $this->owner = $this->signInOwner('farm');
        $this->business = $this->owner['business'];
    }

    private function party(string $name, ?string $mobile = '+8801811000201', array $extra = []): Party
    {
        $party = new Party(['name' => $name, 'mobile' => $mobile]);
        $party->forceFill(['business_id' => $this->business->getKey(), ...$extra])->save();
        $party->roles()->create(['role_key' => 'customer']);

        return $party->fresh();
    }

    private function day(int $ago): string
    {
        return Carbon::now('Asia/Dhaka')->subDays($ago)->toDateString();
    }

    private function owe(Party $party, int $ago, int $paisa): void
    {
        Posting::post($this->business, $this->day($ago), [
            ['account' => '1100', 'debit' => $paisa, 'party_id' => (string) $party->getKey()],
            ['account' => '4090', 'credit' => $paisa, 'party_id' => (string) $party->getKey()],
        ], ['type' => 'test', 'id' => uniqid()], memo: 'পরীক্ষা');
    }

    private function remindAged(): void
    {
        $settings = (array) ($this->business->settings ?? []);
        $settings['dues_reminder'] = ['enabled' => true, 'mode' => 'aged', 'day_of_month' => 1, 'min_age_days' => 30, 'min_amount' => 100, 'repeat_days' => 15];
        $this->business->forceFill(['settings' => $settings])->save();
    }

    public function test_bangla_amounts_and_dates_in_sms_text(): void
    {
        $this->assertSame('১২,৫০০.০০', PartySms::amount(1250000));
        $this->assertSame('১২,৫০০.৫০', PartySms::amount(1250050));
        $this->assertSame('০৫/০১/২০২৭', PartySms::date('2027-01-05'));
        $this->assertStringContainsString('১২,৫০০', PartySms::reminderText($this->business, 1250000));
    }

    public function test_the_job_reminds_only_old_dues_and_logs_no_balance_for_the_in_app_list(): void
    {
        // AC-M10.05-02: wallet at zero → nothing goes, the party shows in the list.
        $this->remindAged();
        $old = $this->party('সোহেল রানা', '+8801811000202');
        $fresh = $this->party('নতুন ক্রেতা', '+8801811000203');
        $optOut = $this->party('মতিন মিয়া', '+8801811000204', ['sms_opt_out' => true]);
        $this->owe($old, 40, 300000);
        $this->owe($fresh, 5, 300000);
        $this->owe($optOut, 40, 300000);

        $summary = DuesReminder::run(Carbon::now('Asia/Dhaka'));
        $this->assertSame(['businesses' => 1, 'sent' => 0, 'not_sent' => 1], $summary);

        $log = PartyReminderLog::withoutGlobalScope('business')->where('party_id', $old->id)->sole();
        $this->assertSame(PartyReminderLog::NO_BALANCE, $log->status);
        $this->assertSame(300000, $log->due_paisa);
        $this->assertSame(0, PartyReminderLog::withoutGlobalScope('business')->whereIn('party_id', [$fresh->id, $optOut->id])->count());
        $this->assertCount(1, DuesReminder::missed($this->business));

        // Same day again: not tried twice.
        $this->assertSame(0, DuesReminder::run(Carbon::now('Asia/Dhaka'))['not_sent']);

        $this->get(route('panel.parties.reminders'))->assertOk()->assertSee('সোহেল রানা');
    }

    public function test_with_balance_the_reminder_goes_and_takes_segments(): void
    {
        // AC-M10.05-01 in spirit: one short Bangla SMS takes one segment.
        $this->remindAged();
        $old = $this->party('সোহেল রানা', '+8801811000202');
        $this->owe($old, 40, 300000);
        SmsWallet::credit($this->business, 10, 'grant');

        $this->assertSame(1, DuesReminder::run(Carbon::now('Asia/Dhaka'))['sent']);
        $log = PartyReminderLog::withoutGlobalScope('business')->where('party_id', $old->id)->sole();
        $this->assertSame(PartyReminderLog::SENT, $log->status);
        $this->assertSame(10 - $log->segments, SmsWallet::balance($this->business));
        $this->assertCount(0, DuesReminder::missed($this->business));

        // repeat_days 15: tomorrow is too soon.
        $this->assertSame(0, DuesReminder::run(Carbon::now('Asia/Dhaka')->addDay())['sent']);
    }

    public function test_oldest_due_goes_first_when_the_balance_is_short(): void
    {
        $this->remindAged();
        $newer = $this->party('জামাল হক', '+8801811000205');
        $older = $this->party('নাসির পাইকার', '+8801811000206');
        $this->owe($newer, 35, 100000);
        $this->owe($older, 80, 100000);
        $text = PartySms::reminderText($this->business, 100000);
        SmsWallet::credit($this->business, \App\Modules\Sms\Support\SmsText::segments($text), 'grant');

        DuesReminder::run(Carbon::now('Asia/Dhaka'));
        $sent = PartyReminderLog::withoutGlobalScope('business')->where('status', PartyReminderLog::SENT)->pluck('party_id')->all();
        $this->assertSame([(string) $older->id], array_map('strval', $sent));
    }

    public function test_manual_send_shows_the_cost_then_sends_after_confirm(): void
    {
        $karim = $this->party('করিম মিয়া', '+8801811000207');
        $noPhone = $this->party('ফোন নেই', null);
        $this->owe($karim, 10, 50000);
        $this->owe($noPhone, 10, 50000);
        SmsWallet::credit($this->business, 10, 'grant');

        $prepared = ManualReminder::prepare($this->business, [$karim->id, $noPhone->id], 'dues_reminder');
        $this->assertCount(1, $prepared['ready']);
        $this->assertSame(__('parties.reminder.skip.no_mobile', ['name' => 'ফোন নেই']), $prepared['skipped'][0]['reason']);
        $segments = $prepared['preview']['segments'];

        $this->post(route('panel.parties.reminder_preview'), ['party_ids' => [$karim->id, $noPhone->id], 'template_key' => 'dues_reminder'])
            ->assertOk()->assertSee('করিম মিয়া');

        // A changed cost (cost_seen differs) shows the preview again; nothing goes.
        $this->post(route('panel.parties.reminder_send'), ['party_ids' => [$karim->id], 'template_key' => 'dues_reminder', 'cost_seen' => $segments + 5])
            ->assertOk();
        $this->assertSame(10, SmsWallet::balance($this->business));

        $this->post(route('panel.parties.reminder_send'), ['party_ids' => [$karim->id], 'template_key' => 'dues_reminder', 'cost_seen' => $segments])
            ->assertRedirect();
        $this->assertSame(10 - $segments, SmsWallet::balance($this->business));
        $this->assertDatabaseHas('party_reminder_logs', ['party_id' => $karim->id, 'kind' => 'manual', 'status' => 'sent']);
    }

    public function test_reminder_settings_are_checked_and_saved(): void
    {
        $this->put(route('panel.parties.reminder_settings_update'), ['enabled' => '1', 'mode' => 'day_of_month', 'day_of_month' => 31, 'min_age_days' => 30, 'min_amount' => 100, 'repeat_days' => 15])
            ->assertSessionHasErrors('day_of_month');

        $this->put(route('panel.parties.reminder_settings_update'), ['enabled' => '1', 'mode' => 'day_of_month', 'day_of_month' => 5, 'min_age_days' => 30, 'min_amount' => 100, 'repeat_days' => 15])
            ->assertSessionHasNoErrors();
        $this->assertSame(5, $this->business->fresh()->settings['dues_reminder']['day_of_month']);
    }
}
