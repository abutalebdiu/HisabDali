<?php

namespace App\Modules\CropAlerts\Tests;

use App\Models\District;
use App\Models\Division;
use App\Models\Membership;
use App\Modules\CropAlerts\Models\CropAlert;
use App\Modules\CropAlerts\Models\CropAlertPerson;
use App\Modules\CropAlerts\Models\CropAlertRound;
use App\Modules\CropAlerts\Models\CropAlertSms;
use App\Modules\CropAlerts\Support\AlertPeople;
use App\Modules\CropAlerts\Support\Alerts;
use App\Modules\CropAlerts\Support\AlertSms;
use App\Modules\CropAlerts\Support\Sky;
use App\Modules\Parties\Models\Party;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsText;
use App\Modules\Sms\Support\SmsWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M28.02 The hour of the evening, the sudden storm, "later", and the SMS with their limits. Added by hand (batch 25). */
class AlertRoundTest extends TestCase
{
    use CropAlertTestSetup, RefreshDatabase;

    private const NOTHING = ['sent' => 0, 'failed' => 0, 'skipped' => 0];

    private function person(string $name = 'করিম', string $mobile = '+8801711000001'): CropAlertPerson
    {
        $party = new Party;
        $party->forceFill(['business_id' => $this->business->getKey(), 'name' => $name, 'mobile' => $mobile])->save();

        return AlertPeople::add($this->business, 'p:'.$party->getKey(), true, $this->user);
    }

    private function smsOn(int $balance = 50, array $more = []): CropAlertPerson
    {
        $person = $this->person();
        $this->set($more + ['sms' => 1]);
        $balance > 0 && SmsWallet::credit($this->business, $balance, 'grant');

        return $person;
    }

    public function test_the_job_waits_for_the_hour_of_the_business_and_tells_once(): void
    {
        $this->work($this->cycle(), 'ইউরিয়া দিন', 'fertilizer', '2026-12-25');
        $this->set(['hour' => 19]);
        $this->assertSame(['evening' => 0, 'sudden' => 0], Alerts::run());
        $this->clockAt('2026-12-24 19:12');
        $this->assertSame(['evening' => 1, 'sudden' => 0], Alerts::run());
        $this->clockAt('2026-12-24 20:12');
        $this->assertSame(['evening' => 0, 'sudden' => 0], Alerts::run());
        $this->assertCount(1, $this->told());
        $this->assertSame(1, CropAlertRound::query()->count());
        $this->assertSame(1, DB::table('notifications')->where('type', 'crop.alert')->where('channel', 'push')->count());
    }

    public function test_nothing_when_the_module_the_notice_or_the_business_is_off(): void
    {
        $this->work($this->cycle(), 'ইউরিয়া দিন', 'fertilizer', '2026-12-25');
        $this->set(['notice' => 0]);
        $this->assertSame(0, Alerts::run()['evening']);
        $this->set(['notice' => 1]);
        $this->weatherModule($this->business, false);
        $this->assertSame(0, Alerts::run()['evening']);
        $this->weatherModule($this->business);
        $this->business->forceFill(['status' => 'suspended'])->save();
        $this->assertSame(0, Alerts::run()['evening']);
        $this->assertSame(0, DB::table('crop_alert_rounds')->count());
        // Only what was asked for.
        $this->business->forceFill(['status' => 'active'])->save();
        $this->set(['kinds' => ['danger']]);
        $this->assertSame(0, Alerts::run()['evening']);
    }

    public function test_a_storm_that_comes_up_is_told_at_once_and_only_once_a_day(): void
    {
        $this->clockAt('2026-12-24 10:12');
        $this->cycle();
        $this->weather(['2026-12-27' => self::STORM]);
        $this->assertSame(['evening' => 0, 'sudden' => 0], Alerts::run());
        $this->weather(['2026-12-25' => self::STORM]);
        $this->assertSame(['evening' => 0, 'sudden' => 1], Alerts::run());
        // The storm moves to today: the one sudden notice of the day is out.
        $this->weather(['2026-12-24' => self::STORM]);
        $this->assertSame(['evening' => 0, 'sudden' => 0], Alerts::run());
        $this->clockAt('2026-12-24 18:12');
        $this->weather(['2026-12-25' => self::STORM]);
        $this->assertSame(['evening' => 0, 'sudden' => 0], Alerts::run());
        $this->assertCount(1, $this->told());
        $this->assertStringContainsString('কাল ঝড় বা বজ্রসহ বৃষ্টি হতে পারে।', $this->told()[0]);

        $this->set(['sudden' => 0]);
        $this->clockAt('2026-12-26 10:12');
        $this->weather(['2026-12-26' => self::STORM]);
        $this->assertSame(['evening' => 0, 'sudden' => 0], Alerts::run());
    }

    public function test_later_comes_back_the_next_evening_until_it_is_over(): void
    {
        $row = $this->work($this->cycle(), 'আগাছা পরিষ্কার করুন', 'weeding', '2026-12-20', 'missed');
        Alerts::run();
        $alert = CropAlert::query()->sole();
        Alerts::mark($alert, 'later', $this->user);
        $this->clockAt('2026-12-25 18:12');
        $this->assertSame(1, Alerts::run()['evening']);
        $this->assertSame(['new', 1, 2], [$alert->fresh()->state, CropAlert::query()->count(), count($this->told())]);
        Alerts::mark($alert->fresh(), 'later', $this->user);
        $row->forceFill(['status' => 'done'])->save();
        $this->clockAt('2026-12-26 18:12');
        $this->assertSame(0, Alerts::run()['evening']);
        $this->assertSame('later', $alert->fresh()->state);
    }

    public function test_who_may_not_see_the_calendar_hears_of_dangers_only(): void
    {
        $this->work($this->cycle(), 'ইউরিয়া দিন', 'fertilizer', '2026-12-25');
        $this->weather(['2026-12-25' => self::STORM]);
        $staff = $this->signInStaff($this->business, 'data_entry');
        $viewer = $this->signInStaff($this->business, 'viewer');
        DB::table('role_permissions')->where('role_id', Membership::withoutGlobalScope('business')->where('user_id', $viewer->getKey())->value('role_id'))->where('permission', 'agri.crop_cycle.schedule.view')->delete();
        Alerts::run();
        $this->assertStringContainsString('ইউরিয়া দিন', $this->told(user: $staff)[0]);
        $this->assertStringNotContainsString('ইউরিয়া দিন', $this->told(user: $viewer)[0]);
        $this->assertStringContainsString('ঝড়', $this->told(user: $viewer)[0]);
    }

    public function test_sms_are_off_at_the_start(): void
    {
        $this->person();
        $this->work($this->cycle(), 'ইউরিয়া দিন', 'fertilizer', '2026-12-25');
        Alerts::run();
        $this->assertSame(0, DB::table('crop_alert_sms')->count());
        $this->assertSame(self::NOTHING, AlertSms::run());
    }

    public function test_one_sms_sums_up_the_evening_and_is_paid_by_the_business(): void
    {
        $this->smsOn();
        $cycle = $this->cycle();

        foreach (['ইউরিয়া দিন ও মাটি তুলুন', 'আগাছা পরিষ্কার করুন', 'বালাইনাশক দেখুন', 'সেচ দিন', 'নালা পরিষ্কার করুন', 'বেড়া ঠিক করুন'] as $title) {
            $this->work($cycle, $title, 'other', '2026-12-25');
        }

        $this->weather(['2026-12-25' => self::STORM]);
        Alerts::run();
        $this->assertSame(['sent' => 1] + self::NOTHING, AlertSms::run());
        $this->assertSame(self::NOTHING, AlertSms::run());
        $sms = SmsMessage::withoutGlobalScope('business')->sole();
        $this->assertSame(['crop_alert', '+8801711000001', 2], [$sms->purpose, $sms->mobile, SmsText::segments($sms->body)]);
        $this->assertStringStartsWith('পরীক্ষার দোকান: কাল ঝড় হতে পারে, মাঠে থাকবেন না।', $sms->body);
        $this->assertStringContainsString('টি অ্যাপে।', $sms->body);
        $this->assertSame(48, (int) SmsWallet::balance($this->business));
    }

    public function test_no_sms_at_night_and_none_for_what_is_over_by_the_morning(): void
    {
        $this->smsOn();
        $this->clockAt('2026-12-24 21:12');
        $row = $this->work($this->cycle(), 'ইউরিয়া দিন', 'fertilizer', '2026-12-25');
        Alerts::run();
        $this->assertSame(self::NOTHING, AlertSms::run());
        $row->forceFill(['status' => 'skipped'])->save();
        $this->clockAt('2026-12-25 07:01');
        $this->assertSame(['sent' => 0, 'failed' => 0, 'skipped' => 1], AlertSms::run());
        $this->assertSame(['skipped', 'over'], [CropAlertSms::query()->value('state'), CropAlertSms::query()->value('reason')]);
        $this->assertSame(0, SmsMessage::withoutGlobalScope('business')->count());
    }

    public function test_the_limits_of_a_day_and_a_month(): void
    {
        $this->smsOn(50, ['sms_day' => 1]);
        $this->clockAt('2026-12-24 10:12');
        $cycle = $this->cycle();
        $this->weather(['2026-12-24' => self::STORM]);
        Alerts::run();
        $this->assertSame(1, AlertSms::run()['sent']);
        $this->clockAt('2026-12-24 18:12');
        $this->work($cycle, 'ইউরিয়া দিন', 'fertilizer', '2026-12-25');
        $this->assertSame(1, Alerts::run()['evening']);
        $this->assertSame(self::NOTHING, AlertSms::run());

        $this->set(['sms_month' => 2]);

        foreach (['2026-12-25' => 1, '2026-12-26' => 0, '2027-01-01' => 1] as $day => $sent) {
            $this->clockAt($day.' 18:12');
            $this->work($cycle, 'সেচ দিন', 'irrigation', date('Y-m-d', strtotime($day.' +1 day')));
            $this->assertSame(1, Alerts::run()['evening'], $day);
            $this->assertSame($sent, AlertSms::run()['sent'], $day);
        }
    }

    public function test_an_empty_balance_stops_them_with_one_notice(): void
    {
        $this->smsOn(0);
        $cycle = $this->cycle();

        foreach (['2026-12-24', '2026-12-25'] as $day) {
            $this->clockAt($day.' 18:12');
            $this->work($cycle, 'সেচ দিন', 'irrigation', date('Y-m-d', strtotime($day.' +1 day')));
            Alerts::run();
            $this->assertSame(1, AlertSms::run()['skipped']);
        }

        $this->assertCount(1, $this->told('crop.sms_empty'));
        $this->assertSame(0, SmsMessage::withoutGlobalScope('business')->count());
        SmsWallet::credit($this->business, 5, 'grant');
        $this->clockAt('2026-12-26 18:12');
        $this->work($cycle, 'সেচ দিন', 'irrigation', '2026-12-27');
        Alerts::run();
        $this->assertSame(1, AlertSms::run()['sent']);
        $this->assertNull($this->business->fresh()->settings['crop_alerts']['sms_empty']);
    }

    public function test_who_asked_for_no_sms_or_left_gets_none_and_forgetting_an_account(): void
    {
        $person = $this->smsOn();
        $staff = $this->signInStaff($this->business, 'data_entry');
        $member = Membership::withoutGlobalScope('business')->where('user_id', $staff->getKey())->sole();
        AlertPeople::add($this->business, 'm:'.$member->getKey(), true, $this->user);
        $person->party->forceFill(['sms_opt_out' => true])->save();
        $member->forceFill(['status' => Membership::REMOVED])->save();
        $this->work($this->cycle(), 'ইউরিয়া দিন', 'fertilizer', '2026-12-25');
        Alerts::run();
        $this->assertSame(0, DB::table('crop_alert_sms')->count());
        Alerts::forget((string) $staff->getKey());
        $this->assertSame([(string) $person->getKey()], DB::table('crop_alert_people')->pluck('id')->all());
        Alerts::forget((string) $this->user->getKey());
        $this->assertSame(0, DB::table('crop_alert_people')->count());
    }

    public function test_old_alerts_go_after_their_months(): void
    {
        $this->work($this->cycle(), 'ইউরিয়া দিন', 'fertilizer', '2026-12-25');
        Alerts::run();
        $this->clockAt('2027-12-20 03:00');
        $this->assertSame(0, Alerts::purge());
        $this->clockAt('2027-12-26 03:00');
        $this->assertSame(1, Alerts::purge());
        $this->assertSame(0, DB::table('crop_alerts')->count());
    }

    public function test_plots_in_another_place_have_their_own_sky(): void
    {
        $far = $this->land('দূরের জমি');
        $far->forceFill(['district_id' => $this->district()])->save();
        $this->cycle();
        $this->cycle('mustard', [], $far);
        Sky::fake(fn ($business, $plot) => self::forecast($plot === null ? [] : ['2026-12-25' => self::STORM], place: $plot === null ? 'সাভার, ঢাকা' : 'বগুড়া'));
        Alerts::run();
        $this->assertSame('সরিষা', CropAlert::query()->sole()->data['crops'][0]['crop_bn']);
        $this->assertCount(1, CropAlert::query()->sole()->data['crops']);
    }

    private function district(): string
    {
        $division = Division::query()->create(['name_bn' => 'পরীক্ষা বিভাগ', 'name_en' => 'Test Division']);

        return (string) District::query()->create(['division_id' => $division->id, 'key' => 'bogura', 'name_bn' => 'বগুড়া', 'name_en' => 'Bogura'])->getKey();
    }
}
