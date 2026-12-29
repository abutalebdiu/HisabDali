<?php

namespace App\Modules\EduTutor\Tests;

use App\Models\AuditLog;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduFees\Support\MonthRun;
use App\Modules\EduFees\Support\Receipts;
use App\Modules\EduMessages\Models\EduMessage;
use App\Modules\EduMessages\Support\DuesSms;
use App\Modules\EduMessages\Support\FeeDaySms;
use App\Modules\EduMessages\Support\MessageSettings;
use App\Modules\EduMessages\Support\ReceiptSms;
use App\Modules\EduStudents\Support\Students;
use App\Modules\EduTutor\Support\FeeDayNotice;
use App\Modules\EduTutor\Support\Tuitions;
use App\Modules\FlatCharges\Support\Rates;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M75.04 The gentle reminder: off at the start, on the fee date, once more, never before, never without a yes, never after the money. Added by hand (batch 44). */
class FeeDaySmsTest extends TestCase
{
    use RefreshDatabase;
    use TutorSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTutor();
    }

    /** @param array<string, mixed> $on */
    private function switchOn(array $on = []): void
    {
        $places = Tuitions::query($this->tutor)->get()->map(fn ($p) => (string) $p->getKey())->all();
        $this->post(route('panel.tutor_messages.settings'), $on + ['dues' => '1', 'remind' => '1', 'again' => '3', 'places' => $places])->assertSessionHasNoErrors()->assertSessionHas('success');
    }

    /** How many go at each of these hours. @param list<string> $times @return list<int> */
    private function runs(array $times): array
    {
        return array_map(function (string $t) {
            $this->clock($t);

            return FeeDaySms::run();
        }, $times);
    }

    public function test_off_at_the_start_then_on_the_date_and_once_more(): void
    {
        $this->place(['due_day' => 5, 'pays' => 'after']);
        SmsWallet::credit($this->tutor, 50, 'purchase');
        $this->assertSame([0], $this->runs(['2027-02-05 10:00']));
        $this->clock('2027-01-12 11:00');
        $this->switchOn();
        // Not before the date, not at night, once on the day, once more after three days, then never for this month.
        $this->assertSame([0, 0, 1, 0, 0, 1, 0, 0, 0], $this->runs(['2027-02-04 10:00', '2027-02-05 07:00', '2027-02-05 10:00', '2027-02-05 11:00', '2027-02-06 10:00', '2027-02-08 10:00', '2027-02-09 10:00', '2027-02-11 10:00', '2027-02-20 10:00']));
        $sms = SmsMessage::query()->orderBy('created_at')->get();
        $this->assertSame($this->tutor->name.': আপনার সন্তানের পড়ার বেতন '.Rates::month('2027-01').', ২,০০০ টাকা। সুবিধামতো দেবেন।', $sms->first()->body);
        $this->assertSame(['m:2027-01', 'm:2027-01'], EduMessage::query()->pluck('ref_id')->all());
        $this->assertStringNotContainsString('রাফি', (string) json_encode([$sms, EduMessage::query()->get(), AuditLog::query()->withoutGlobalScopes()->get()], JSON_UNESCAPED_UNICODE));
        // The next month is a new one.
        $this->clock('2027-02-01 03:00');
        MonthRun::run();
        $this->assertSame([1], $this->runs(['2027-03-05 09:00']));
    }

    public function test_nothing_after_the_money_and_no_second_one_when_he_chose_so(): void
    {
        $this->place(['due_day' => 5]);
        $this->place(['place' => 'দুই', 'name' => 'নমুনা দুই', 'weekdays' => ['tue'], 'due_day' => 5]);
        SmsWallet::credit($this->tutor, 50, 'purchase');
        $this->switchOn();
        $this->assertSame([2], $this->runs(['2027-02-05 10:00']));
        $this->pay(1);
        $this->assertSame([1], $this->runs(['2027-02-08 10:00']));
        $this->switchOn(['again' => '0']);
        $this->clock('2027-02-01 03:00');
        MonthRun::run();
        $this->assertSame([2, 0, 0], $this->runs(['2027-03-05 10:00', '2027-03-08 10:00', '2027-03-10 10:00']));
    }

    public function test_only_with_a_yes_and_only_for_places_that_are_on(): void
    {
        $this->place(['consent' => ['how' => 'present', 'sms' => false]]);
        $off = $this->place(['place' => 'দুই', 'name' => 'নমুনা দুই', 'weekdays' => ['tue']]);
        $this->place(['place' => 'তিন', 'name' => 'নমুনা তিন', 'relation' => 'self', 'adult' => true, 'weekdays' => ['thu']]);
        SmsWallet::credit($this->tutor, 50, 'purchase');
        $this->switchOn(['places' => Tuitions::query($this->tutor)->where('edu_batches.id', '<>', $off->getKey())->get()->map(fn ($p) => (string) $p->getKey())->all()]);
        $this->assertFalse($off->fresh()->remind);
        $this->assertSame([1], $this->runs(['2027-02-05 10:00']));
        $this->assertStringContainsString('আপনার পড়ার বেতন '.Rates::month('2027-01'), SmsMessage::query()->sole()->body);
        // A yes that is taken back counts at once.
        Students::refuse($this->student(3), 'sms', 'phone', '2027-02-05', (string) $this->owner->getKey());
        $this->assertSame([0], $this->runs(['2027-02-08 10:00']));
    }

    public function test_two_children_of_one_guardian_are_one_sms_and_one_by_hand_counts(): void
    {
        $place = $this->place(['guardian_name' => 'নমুনা করিম', 'guardian_mobile' => '+8801712008888']);
        Tuitions::addStudent($place, ['fee' => 150000, 'guardian_name' => 'নমুনা করিম', 'guardian_mobile' => '+8801712008888', 'same' => true] + $this->person('নমুনা মিতু'), (string) $this->owner->getKey());
        SmsWallet::credit($this->tutor, 50, 'purchase');
        $this->switchOn(['remind' => '']);
        // By hand: nobody before the fee date.
        $this->assertCount(0, DuesSms::rows($this->tutor, 'tutor'));
        $this->clock('2027-02-05 10:00');
        $row = DuesSms::rows($this->tutor, 'tutor')->sole();
        $this->assertStringContainsString(Rates::month('2027-01').', ৩,৫০০ টাকা', $row->body);
        $this->post(route('panel.tutor_messages.send'), ['pick' => [(string) $row->party->getKey()], 'yes' => '1'])->assertSessionHas('success');
        $this->switchOn();
        // The one by hand was the first; one more, then no more.
        $this->assertSame([0, 0, 1, 0], $this->runs(['2027-02-05 12:00', '2027-02-06 10:00', '2027-02-08 10:00', '2027-02-11 10:00']));
    }

    public function test_an_empty_balance_waits_and_is_said_once(): void
    {
        $this->place();
        $this->switchOn();
        $this->assertSame([0, 0], $this->runs(['2027-02-05 10:00', '2027-02-05 11:00']));
        $this->assertSame(1, Notification::query()->where('type', 'tutor.sms_empty')->where('channel', Notification::IN_APP)->count());
        SmsWallet::credit($this->tutor, 50, 'purchase');
        $this->assertSame([1], $this->runs(['2027-02-06 10:00']));
    }

    public function test_the_tutor_is_told_on_the_morning_of_a_fee_date(): void
    {
        $this->place();
        $this->place(['place' => 'দুই', 'name' => 'নমুনা দুই', 'weekdays' => ['tue']]);
        $this->clock('2027-02-04 07:30');
        $this->assertSame(0, FeeDayNotice::run());
        $this->clock('2027-02-05 07:30');
        $this->assertSame([1, 0], [FeeDayNotice::run(), FeeDayNotice::run()]);
        $notice = Notification::query()->where('type', 'tutor.fee_day')->where('channel', Notification::IN_APP)->sole();
        $said = (string) json_encode($notice->toArray(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('২', $said);
        $this->assertDoesNotMatchRegularExpression('/রাফি|দুই|২,০০০|2000/u', $said);
        // All paid: nothing to say.
        $this->clock('2027-02-01 03:00');
        MonthRun::run();
        $this->clock('2027-03-04 10:00');
        $this->pay(1);
        $this->pay(2);
        $this->clock('2027-03-05 07:30');
        $this->assertSame(0, FeeDayNotice::run());
    }

    public function test_switches_of_other_houses_are_not_taken(): void
    {
        $this->place();
        $this->post(route('panel.tutor_messages.settings'), ['dues' => '1', 'monthly' => '1', 'day' => '5', 'absent' => '1', 'remind' => '1', 'again' => '৫'])->assertSessionHasNoErrors();
        $set = MessageSettings::of($this->tutor->fresh(), 'tutor');
        $this->assertSame([true, false, false, true, 5], [$set['dues'], $set['monthly'], $set['absent'], $set['remind'], $set['again']]);
        $this->post(route('panel.tutor_messages.settings'), ['remind' => '1', 'again' => '4'])->assertSessionHasErrors('again');
        $this->post(route('panel.tutor_messages.settings'), ['remind' => '1', 'again' => '3'])->assertSessionHasNoErrors();
        $this->assertFalse(MessageSettings::of($this->tutor->fresh(), 'tutor')['remind']);
    }

    public function test_the_sms_of_a_receipt_says_no_number_of_the_child(): void
    {
        $this->place();
        SmsWallet::credit($this->tutor, 50, 'purchase');
        $this->switchOn(['receipt' => '1']);
        $this->clock('2027-01-12 12:00');
        $this->pay(1);
        ReceiptSms::run();
        $body = SmsMessage::query()->sole()->body;
        $this->assertStringContainsString('পড়ার বেতন ২,০০০ টাকা পেয়েছি', $body);
        $this->assertDoesNotMatchRegularExpression('/ছাত্র নং|রাফি/u', $body);
    }

    private function pay(int $number): void
    {
        $guardian = $this->student($number)->party;
        $owed = (int) array_sum(array_column(Charges::ofGuardian($guardian, 'tutor'), 'owed'));
        Receipts::take($this->tutor, 'tutor', $guardian, Receipts::spread($this->tutor, 'tutor', $guardian, $owed), ['account_id' => $this->cash(), 'day' => Charges::today(), 'key' => (string) Str::uuid()], (string) $this->owner->getKey());
    }
}
