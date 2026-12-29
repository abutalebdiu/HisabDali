<?php

namespace App\Modules\EduDays\Tests;

use App\Modules\EduDays\Models\EduSession;
use App\Modules\EduDays\Support\AbsentSms;
use App\Modules\EduMessages\Models\EduMessage;
use App\Modules\EduMessages\Support\MessageSettings;
use App\Modules\EduStudents\Support\Students;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsText;
use App\Modules\Sms\Support\SmsWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M74.03 SMS to guardians of who was not in a lesson: off at the start, by hand, by itself, once, never a name. No real SMS. Added by hand (batch 44). */
class AbsentSmsTest extends TestCase
{
    use DaySetup;
    use RefreshDatabase;

    /** @param array<string, mixed> $on */
    private function switchOn(array $on = ['absent' => '1']): void
    {
        $this->post(route('panel.coaching_messages.settings'), $on + ['day' => '১০'])->assertSessionHasNoErrors();
    }

    public function test_by_hand_to_whom_how_many_and_once(): void
    {
        $batch = $this->batch('Batch A');
        $this->lesson($batch);
        $this->lesson($evening = $this->batch('Batch B'), from: '19:00', until: '20:00');
        $one = $this->admit([$batch->group, $evening->group], 'নমুনা এক', 1);
        $quiet = $this->admit($batch->group, 'নমুনা দুই', 2, sms: false);
        [$late, $told, $self] = [$this->admit($batch->group, 'নমুনা তিন', 3), $this->admit($batch->group, 'নমুনা চার', 4), $this->admit($batch->group, 'নমুনা পাঁচ', 5, more: ['relation' => 'self', 'adult' => true, 'guardian_name' => 'নমুনা পাঁচ'])];
        $s = $this->writeDay($batch, '2027-01-11', ['presences' => [(string) $one->id => 'absent', (string) $quiet->id => 'absent', (string) $late->id => 'late', (string) $told->id => 'told', (string) $self->id => 'absent']]);
        $tell = route('panel.coaching_days.tell', $s);
        SmsWallet::credit($this->coaching, 50, 'purchase');
        // Off at the start, in the settings and on the page.
        $this->assertSame([false, false], [MessageSettings::of($this->coaching, 'coaching')['absent'], MessageSettings::of($this->coaching, 'coaching')['absent_self']]);
        $this->get($tell)->assertSessionHasErrors('pick');
        $this->post(route('panel.coaching_days.tell.send', $s), ['pick' => [(string) $one->id], 'yes' => '1'])->assertSessionHasErrors('pick');
        $this->switchOn();
        $page = $this->get($tell)->assertOk()->assertSee('২ জনের জন্য')->assertSee('হাতে আছে ৫০ টি')->assertSee('নমুনা দুই')->assertSee('SMS-এর সম্মতি নেই');
        $body = $page->viewData('plan')['ready'][0]->body;
        $this->assertStringContainsString('Batch A', $body);
        $this->assertStringContainsString('ছাত্র নং '.\App\Modules\EduStudents\Support\EduSettings::num($one->number, 'bn'), $body);
        $this->assertStringNotContainsString('নমুনা', $body);
        $this->assertStringContainsString('আপনাকে', $page->viewData('plan')['ready'][1]->body);
        $this->assertSame(0, SmsMessage::query()->count());
        $all = ['pick' => [(string) $one->id, (string) $quiet->id, (string) $late->id, (string) $self->id], 'yes' => '1'];
        $this->post(route('panel.coaching_days.tell.send', $s), $all)->assertSessionHas('success');
        $this->assertEqualsCanonicalizing([$one->party->mobile, $self->party->mobile], SmsMessage::query()->pluck('mobile')->all());
        $this->assertSame(['class_absent'], SmsMessage::query()->distinct()->pluck('purpose')->all());
        $this->assertLessThan(50 - SmsText::segments($body), SmsWallet::balance($this->coaching));
        $this->post(route('panel.coaching_days.tell.send', $s), $all)->assertSessionHasErrors('pick');
        // The other batch on the same day: one SMS is enough.
        $second = $this->writeDay($evening, '2027-01-11', ['from' => '19:00', 'presences' => [(string) $one->id => 'absent']]);
        $this->assertSame('told', AbsentSms::state($this->coaching->refresh(), $second)['plan']['blocks'][(string) $one->id]);
        $this->assertSame(2, EduMessage::query()->where('kind', 'absent')->where('state', 'sent')->count());
        $this->get(route('panel.coaching_days.lesson', ['group' => $batch->group_id, 'day' => '2027-01-11', 'from' => '17:00']))->assertSee('২ জনের অভিভাবকের কাছে SMS গেছে');
        $this->get(route('panel.coaching_students.show', $one))->assertOk()->assertSee('ক্লাসে আসেনি');
        $this->get(route('panel.coaching_messages.index'))->assertOk()->assertSee('ক্লাসে আসেনি, ২ জনের কাছে');
        $this->assertSame(0, DB::table('audit_logs')->where('event', 'education.coaching.message.sms')->whereRaw("(coalesce(summary, '') || coalesce(meta::text, '')) ~ 'নমুনা|01711'")->count());
        // Two days later it is too late.
        $this->clock('2027-01-13 10:00');
        $this->assertSame('absent_old', $this->refusedDay(fn () => AbsentSms::plan($this->coaching, $s)));
        // Who may not see students reads no text in the list of SMS.
        $this->asEduStaff('manager', without: ['education.coaching.student.view']);
        $this->get(route('panel.sms.index'))->assertOk()->assertDontSee('ছাত্র নং ');
    }

    public function test_by_itself_after_half_an_hour_not_at_night_and_never_from_an_empty_wallet(): void
    {
        $batch = $this->batch('Batch A');
        $this->lesson($batch, ['mon', 'tue', 'wed'], '15:00', '16:00');
        [$one, $two] = [$this->admit($batch->group, 'নমুনা এক', 1), $this->admit($batch->group, 'নমুনা দুই', 2)];
        $absent = [(string) $one->id => 'absent', (string) $two->id => 'absent'];
        $this->clock('2027-01-12 16:00');
        $before = $this->writeDay($batch, '2027-01-11', ['from' => '15:00', 'presences' => $absent]);
        $this->switchOn();
        $this->clock('2027-01-12 17:00');
        $this->assertSame(0, AbsentSms::run(), 'by hand only');
        $this->switchOn(['absent_self' => '1']);
        $this->assertFalse(MessageSettings::of($this->coaching->refresh(), 'coaching')['absent_self'], 'only together with the first box');
        $this->switchOn(['absent' => '1', 'absent_self' => '1']);
        $this->coaching->refresh();
        SmsWallet::credit($this->coaching, 50, 'purchase');
        $this->clock('2027-01-12 18:00');
        $s = $this->writeDay($batch, '2027-01-12', ['from' => '15:00', 'presences' => $absent]);
        $this->clock('2027-01-12 18:20');
        $this->assertSame(0, AbsentSms::run(), 'a slip can still be put right');
        $this->writeDay($batch, '2027-01-12', ['from' => '15:00', 'session' => (string) $s->id, 'presences' => [(string) $two->id => 'absent']]);
        $this->clock('2027-01-12 18:45');
        $this->assertSame(0, AbsentSms::run());
        $this->clock('2027-01-12 18:51');
        $this->assertSame([1, 0], [AbsentSms::run(), AbsentSms::run()]);
        $this->assertSame($two->party->mobile, SmsMessage::query()->sole()->mobile);
        $this->assertSame(0, EduMessage::query()->where('students', 'like', '%'.$before->id.'%')->count());

        // Saved in the evening: the next morning. A yes taken back meanwhile counts.
        $this->clock('2027-01-13 19:50');
        $this->writeDay($batch, '2027-01-13', ['from' => '15:00', 'presences' => $absent]);
        $this->clock('2027-01-13 20:30');
        $this->assertSame(0, AbsentSms::run());
        Students::refuse($two, 'sms', 'phone', '2027-01-13', $this->eduUserId());
        $this->clock('2027-01-14 09:05');
        $this->assertSame([1, 0], [AbsentSms::run(), AbsentSms::run()]);
        $this->assertSame(2, SmsMessage::query()->count());

        // Used up: nothing goes, one line in the app.
        SmsWallet::account($this->coaching)->forceFill(['balance' => 0])->save();
        $this->clock('2027-01-18 16:00');
        $this->writeDay($batch, '2027-01-18', ['from' => '15:00', 'presences' => $absent]);
        $this->clock('2027-01-18 17:00');
        $this->assertSame(0, AbsentSms::run());
        $this->assertSame(2, EduMessage::query()->count());
        $n = DB::table('notifications')->where('type', 'coaching.sms_empty')->count();
        $this->assertGreaterThan(0, $n);
        AbsentSms::run();
        $this->assertSame($n, DB::table('notifications')->where('type', 'coaching.sms_empty')->count());
    }

    public function test_a_yes_to_the_older_text_is_not_enough(): void
    {
        $batch = $this->batch('Batch A');
        $this->lesson($batch);
        config(['hisabdali.edu_students.consent_version' => '2026-12-1']);
        $one = $this->admit($batch->group, 'নমুনা এক', 1);
        config(['hisabdali.edu_students.consent_version' => '2026-12-2']);
        $s = $this->writeDay($batch, '2027-01-11', ['presences' => [(string) $one->id => 'absent']]);
        $this->switchOn();
        $this->get(route('panel.coaching_days.tell', $s))->assertOk()->assertSee('আগের সম্মতিতে এই SMS-এর কথা ছিল না');
        $this->post(route('panel.coaching_days.tell.send', $s), ['pick' => [(string) $one->id], 'yes' => '1'])->assertSessionHasErrors('pick');
        $this->assertSame(1, EduSession::query()->count());
        $this->assertSame(0, SmsMessage::query()->count());
    }
}
