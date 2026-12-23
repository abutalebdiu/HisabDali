<?php

namespace App\Modules\SalonReminders\Tests;

use App\Modules\Appointments\Support\Visits;
use App\Modules\Notifications\Models\Notification;
use App\Modules\SalonCustomers\Support\Customers;
use App\Modules\SalonReminders\Models\SalonReminder;
use App\Modules\SalonReminders\Models\SalonReminderRule as Rule;
use App\Modules\SalonReminders\Support\DueItem;
use App\Modules\SalonReminders\Support\DueList;
use App\Modules\SalonReminders\Support\ReminderReport;
use App\Modules\SalonReminders\Support\Reminders;
use App\Modules\SalonReminders\Support\ReminderSettings;
use App\Modules\SalonReminders\Support\ReminderSms;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsGateway;
use App\Modules\Sms\Support\SmsWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M42.06 Reminders by SMS: off at the start, only with a yes, in the day, within the limits, once, and what comes of an empty balance. Added by hand (batch 26). */
class ReminderSmsTest extends TestCase
{
    use RefreshDatabase;
    use ReminderSetup;

    /** @return list<array{0: string, 1: string}> mobile and text */
    private function sent(): array
    {
        return SmsMessage::query()->withoutGlobalScope('business')->where('purpose', 'salon_reminder')->orderBy('created_at')->orderBy('id')->get()->map(fn ($m) => [$m->mobile, $m->body])->all();
    }

    private function bookedTomorrow(): void
    {
        $this->rule(Rule::DAY_BEFORE);
        $this->booking('2026-12-23', '16:30', made: '2026-12-20 10:00');
    }

    public function test_nothing_goes_while_the_switch_is_off_or_without_a_yes(): void
    {
        $this->bookedTomorrow();
        SmsWallet::credit($this->salon, 50, 'purchase');
        $this->agrees($this->salma);
        $this->assertSame(0, ReminderSettings::of($this->salon)['sms']);
        $this->assertSame(['sent' => 0, 'failed' => 0], ReminderSms::run());

        Customers::endSms($this->salon, $this->salma);
        $this->smsOn(0);
        ReminderSms::run();
        $this->assertSame([], $this->sent());
        $this->assertSame('not_agreed', DueList::of($this->salon)->sole()->noSms);

        $this->agrees($this->salma);
        $this->salma->forceFill(['sms_opt_out' => true])->save();
        $this->assertSame('opted_out', DueList::of($this->salon)->sole()->noSms);
        ReminderSms::run();
        $this->assertSame([], $this->sent());
    }

    public function test_it_goes_once_and_is_paid_from_the_balance(): void
    {
        $this->bookedTomorrow();
        $this->smsOn(50);
        $this->agrees($this->salma);

        $this->assertSame(['sent' => 1, 'failed' => 0], ReminderSms::run());
        $this->assertSame(['sent' => 0, 'failed' => 0], ReminderSms::run());
        [[$mobile, $body]] = $this->sent();
        $this->assertSame('+8801711223344', $mobile);
        $this->assertStringContainsString('কাল বিকাল ৪:৩০-এ', $body);
        $parts = SmsMessage::query()->withoutGlobalScope('business')->value('segments');
        $this->assertSame(50 - $parts, SmsWallet::balance($this->salon));
        $this->assertLessThanOrEqual(ReminderSms::cost($this->salon)['parts'], $parts);
        $this->assertSame([], $this->due());
    }

    public function test_none_between_nine_in_the_evening_and_nine_in_the_morning(): void
    {
        $this->bookedTomorrow();
        $this->smsOn();
        $this->agrees($this->salma);

        foreach (['2026-12-22 21:00', '2026-12-22 23:30'] as $night) {
            $this->clockAt($night);
            ReminderSms::run();
        }

        $this->assertSame([], $this->sent());
        $this->clockAt('2026-12-22 20:55');
        ReminderSms::run();
        $this->assertCount(1, $this->sent());

        $this->rule(Rule::HOURS_BEFORE, 12);
        $this->clockAt('2026-12-23 08:59');
        ReminderSms::run();
        $this->assertCount(1, $this->sent());
        $this->clockAt('2026-12-23 09:00');
        ReminderSms::run();
        $this->assertCount(2, $this->sent());
        $this->assertStringContainsString('আজ বিকাল ৪:৩০-এ', $this->sent()[1][1]);
    }

    public function test_a_moved_booking_is_put_right_and_a_cancelled_one_is_left_alone(): void
    {
        $this->bookedTomorrow();
        $this->smsOn();
        $this->agrees($this->salma);
        ReminderSms::run();
        $visit = Visits::of($this->salon, (string) $this->salma->getKey())->first();
        Visits::change($visit, ['day' => '2026-12-24', 'time' => '11:00', 'lines' => [['service_id' => $this->haircut->getKey(), 'staff_id' => $this->shirin->getKey()]]]);
        ReminderSms::run();
        $this->assertCount(2, $this->sent());
        $this->assertStringContainsString('সময় বদলেছে। এখন ২৪-১২-২০২৬, সকাল ১১:০০', $this->sent()[1][1]);

        Visits::cancel($visit->fresh(), 'customer');
        $this->clockAt('2026-12-23 12:00');
        ReminderSms::run();
        $this->assertCount(2, $this->sent());
    }

    public function test_one_message_in_seven_days_besides_bookings(): void
    {
        $this->rule(Rule::AFTER_SERVICE, 30, ['service_id' => $this->haircut->getKey()]);
        $this->rule(Rule::AFTER_SERVICE, 30, ['service_id' => $this->facial->getKey()]);
        $this->rule(Rule::DAY_BEFORE);
        $this->billOn('2026-11-22', $this->salma, $this->haircut);
        $this->billOn('2026-11-24', $this->salma, $this->facial);
        $this->smsOn();
        $this->agrees($this->salma);
        ReminderSms::run();
        $this->assertCount(1, $this->sent());

        $this->clockAt('2026-12-24 12:00');
        ReminderSms::run();
        $this->assertCount(1, $this->sent());
        $this->booking('2026-12-25', '16:30', made: '2026-12-22 10:00');
        ReminderSms::run();
        $this->assertCount(2, $this->sent());
    }

    public function test_the_limit_of_a_day_and_of_a_month(): void
    {
        $this->rule(Rule::NO_VISIT, 30);

        foreach (range(1, 4) as $i) {
            $this->billOn('2026-11-2'.$i, $party = $this->salonCustomer('গ্রাহক '.$i, '+880171122330'.$i), $this->haircut);
            $this->agrees($party);
        }

        $this->smsOn(100, 1, 2);
        ReminderSms::run();
        ReminderSms::run();
        $this->assertCount(1, $this->sent());
        $this->clockAt('2026-12-23 12:00');
        ReminderSms::run();
        $this->clockAt('2026-12-24 12:00');
        ReminderSms::run();
        $this->assertCount(2, $this->sent());
        $this->assertSame(['day' => 0, 'month' => 2], ReminderSms::used($this->salon));
        $this->assertCount(2, $this->due());
    }

    public function test_an_empty_balance_stops_with_one_notice_and_goes_on_later(): void
    {
        $this->bookedTomorrow();
        $this->smsOn(1);
        $this->agrees($this->salma);
        ReminderSms::run();
        ReminderSms::run();
        $this->assertSame([], $this->sent());
        $this->assertSame(0, SalonReminder::query()->withoutGlobalScope('business')->count());
        $this->assertSame(1, SmsWallet::balance($this->salon));
        $notices = Notification::query()->where('type', 'salon.sms_empty')->where('channel', Notification::IN_APP)->get();
        $this->assertCount(1, $notices);
        $this->assertSame('মনে করানোর SMS যাচ্ছে না', $notices[0]->title);
        $this->get(route('panel.salon_reminders.index'))->assertOk()->assertSee(__('salon_reminders.empty_sms'));

        SmsWallet::credit($this->salon, 20, 'purchase');
        ReminderSms::run();
        $this->assertCount(1, $this->sent());
        $this->assertNull(ReminderSettings::emptySince($this->salon->fresh()));
    }

    public function test_one_that_failed_stays_in_the_list_for_a_call_and_is_not_sent_again(): void
    {
        $this->app->bind(SmsGateway::class, fn () => new class implements SmsGateway
        {
            public function send(string $mobile, string $body, ?string $senderId = null): array
            {
                return ['ok' => false, 'provider_ref' => null, 'error' => 'down'];
            }
        });
        $this->bookedTomorrow();
        $this->smsOn(50);
        $this->agrees($this->salma);
        $this->assertSame(['sent' => 0, 'failed' => 1], ReminderSms::run());
        $this->assertSame(['sent' => 0, 'failed' => 0], ReminderSms::run());
        $this->assertSame(50, SmsWallet::balance($this->salon));

        $item = DueList::of($this->salon)->sole();
        $this->assertSame('failed', $item->noSms);
        $this->get(route('panel.salon_reminders.index'))->assertOk()->assertSee(__('salon_reminders.list.sms_failed'));
        Reminders::mark($this->salon, $item->key, SalonReminder::TOLD, $this->salonOwner);
        $this->assertSame([], $this->due());
    }

    public function test_one_stopped_half_way_is_never_sent_again(): void
    {
        $this->bookedTomorrow();
        $this->smsOn();
        $this->agrees($this->salma);
        Reminders::take($this->salon, DueList::of($this->salon)->sole(), SalonReminder::SENDING);
        ReminderSms::run();
        $this->assertSame([], $this->sent());
        $this->clockAt('2026-12-22 12:16');
        ReminderSms::run();
        $this->assertSame([], $this->sent());
        $this->assertSame('interrupted', SalonReminder::query()->withoutGlobalScope('business')->value('reason'));
        $this->assertSame(['failed'], DueList::of($this->salon)->map(fn (DueItem $i) => $i->noSms)->all());
    }

    public function test_a_rule_only_for_the_list_a_module_off_and_a_closed_business(): void
    {
        $this->rule(Rule::DAY_BEFORE, null, ['by_sms' => false]);
        $this->booking('2026-12-23', '16:30', made: '2026-12-20 10:00');
        $this->smsOn();
        $this->agrees($this->salma);
        ReminderSms::run();
        $this->assertSame('rule', DueList::of($this->salon)->sole()->noSms);

        $this->rule(Rule::DAY_BEFORE);
        $this->salonModule('M42', false);
        ReminderSms::run();
        $this->salonModule('M42');
        DB::table('businesses')->where('id', $this->salon->getKey())->update(['status' => 'closed']);
        ReminderSms::run();
        $this->assertSame([], $this->sent());
    }

    public function test_an_english_business_writes_english(): void
    {
        $this->salon->forceFill(['settings' => ['document_language' => 'en'] + (array) $this->salon->settings, 'name' => 'Rahima Parlour'])->save();
        $this->rule(Rule::AFTER_SERVICE, 30, ['service_id' => $this->haircut->getKey()]);
        $this->billOn('2026-11-22', $party = $this->salonCustomer('Rina Akter', '+8801711223399'), $this->haircut);
        $this->smsOn();
        $this->agrees($party);
        ReminderSms::run();
        $this->assertSame('Rina Akter, Hair cut: it has been 30 days. Tell us if you want it again. Rahima Parlour', $this->sent()[0][1]);
        $this->assertSame(1, SmsMessage::query()->withoutGlobalScope('business')->value('segments'));
    }

    public function test_the_count_of_a_month(): void
    {
        $this->rule(Rule::NO_VISIT, 30);
        $this->billOn('2026-11-21', $this->salma, $this->haircut);
        $this->billOn('2026-11-20', $rina = $this->salonCustomer('রিনা', '+8801711223399'), $this->haircut);
        $this->smsOn();
        $this->agrees($this->salma);
        ReminderSms::run();
        $this->tell();
        $this->billOn('2026-12-30', $this->salma, $this->facial);
        $this->billOn('2027-01-20', $rina, $this->facial);

        $report = ReminderReport::of($this->salon, '2026-12');
        $parts = (int) SmsMessage::query()->withoutGlobalScope('business')->value('segments');
        $this->assertSame([['kind' => 'no_visit', 'sms' => 1, 'hand' => 1, 'parts' => $parts, 'back' => 1]], $report['rows']);
        $this->assertTrue($report['open']);
        $this->clockAt('2027-02-01 12:00');
        $this->assertFalse(ReminderReport::of($this->salon, '2026-12')['open']);
        $this->assertSame([], ReminderReport::of($this->salon, '2027-01')['rows']);
        $this->get(route('panel.salon_reminders.report', ['month' => '২০২৬-১২']))->assertOk()->assertSee(__('salon_reminders.kinds.no_visit'))->assertSee('১২-২০২৬');
    }
}
