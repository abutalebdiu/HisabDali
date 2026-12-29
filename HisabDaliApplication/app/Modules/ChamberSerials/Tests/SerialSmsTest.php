<?php

namespace App\Modules\ChamberSerials\Tests;

use App\Models\User;
use App\Modules\ChamberPatients\Support\Patients;
use App\Modules\ChamberPatients\Tests\PatientSetup;
use App\Modules\ChamberSerials\Models\ChamberMessage;
use App\Modules\ChamberSerials\Support\Serials;
use App\Modules\ChamberSerials\Support\SerialSms;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsText;
use App\Modules\Sms\Support\SmsWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M76.01 SMS on serials: off at the start, only with a yes and an open gate, once each, without a name. Added by hand (batch 44). */
class SerialSmsTest extends TestCase
{
    use PatientSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpChamber();
        $this->openGate();
    }

    private function wallet(int $n = 50): void
    {
        SmsWallet::credit($this->chamber, $n, 'purchase');
    }

    public function test_all_is_off_at_the_start_and_needs_the_name_of_the_chamber(): void
    {
        $this->wallet();
        $p = $this->patient(sms: true);
        $this->give(['patient' => (string) $p->getKey()]);
        $this->assertSame(0, SmsMessage::query()->count());
        $form = ['near' => '৩', 'screen_seconds' => '২০', 'sms_given' => '1'];
        $this->put(route('panel.chamber_hours.settings'), $form)->assertSessionHasErrors('sms_name');
        $this->put(route('panel.chamber_hours.settings'), $form + ['sms_name' => 'নমুনা চেম্বার'])->assertSessionHasNoErrors();
        $this->whole($this->get(route('panel.chamber_hours.index')))->assertSee('নমুনা চেম্বার');
        $this->assertTrue($this->chamber->refresh()->settings['chamber']['sms_given']);
    }

    public function test_the_number_goes_when_it_is_given_and_to_who_agreed(): void
    {
        $this->hours(['minutes' => 10]);
        $this->wallet();
        $this->switchSms(['sms_given' => true]);
        $yes = $this->patient('নমুনা রহিমা', '01711000001', true);
        $no = $this->patient('নমুনা করিম', '01711000002');
        $this->give(['patient' => (string) $no->getKey()]);
        $this->give();
        $this->assertSame(0, SmsMessage::query()->count());
        $serial = $this->give(['day' => '2027-01-14', 'patient' => (string) $yes->getKey(), 'kind' => 'report', 'by_phone' => true]);
        $sms = SmsMessage::query()->sole();
        $this->assertSame(['chamber_serial', '+8801711000001', null], [$sms->purpose, $sms->mobile, $sms->party_id]);
        $this->assertSame('নমুনা চেম্বার: আপনার সিরিয়াল ১, ১৪-০১-২০২৭। আনুমানিক বিকাল ৫:০০', $sms->body);
        $this->assertDoesNotMatchRegularExpression('/রহিমা|রিপোর্ট|রোগ/u', $sms->body);
        $this->assertSame(50 - SmsText::segments($sms->body), SmsWallet::balance($this->chamber));
        $this->assertSame([['given', 'sent']], ChamberMessage::query()->get()->map(fn ($m) => [$m->kind, $m->state])->all());

        // Moved: the new number goes too, once. By hand it does not go twice.
        $new = Serials::move($serial, '2027-01-16', [], $this->by());
        $this->assertSame(2, SmsMessage::query()->count());
        $this->whole($this->get(route('panel.chamber_serials.sms', $new)))->assertSee('আগেই গেছে');
        $this->post(route('panel.chamber_serials.sms.send', $new))->assertSessionHasErrors('sms');
        $this->assertSame(2, SmsMessage::query()->count());
        $this->assertNowhere('রহিমা', '1711000001');
    }

    public function test_by_hand_after_the_cost_was_shown(): void
    {
        $p = $this->patient(sms: true);
        $serial = $this->give(['patient' => (string) $p->getKey()]);
        $look = fn () => $this->whole($this->get(route('panel.chamber_serials.sms', $serial)));
        $look()->assertSee('কোন নাম যাবে');
        $this->switchSms([]);
        $look()->assertSee('যথেষ্ট SMS কেনা নেই');
        $this->post(route('panel.chamber_serials.sms.send', $serial))->assertSessionHasErrors('sms');
        $this->wallet(9);
        $look()->assertSee('আছে ৯ টি');
        $this->clock('2027-01-12 23:10');
        $look()->assertSee('থেকে');
        $this->post(route('panel.chamber_serials.sms.send', $serial))->assertSessionHasErrors('sms');
        $this->assertSame(0, SmsMessage::query()->count());
        $this->clock('2027-01-12 18:10');
        $this->post(route('panel.chamber_serials.sms.send', $serial))->assertSessionHasNoErrors();
        $this->assertSame(1, SmsMessage::query()->count());
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'health.chamber.message.sent')->count());
        $this->whole($this->get(route('panel.chamber_serials.show', $serial)))->assertSee('SMS গেছে');

        // A yes that was taken back, and the gate that is shut again.
        $other = $this->give(['patient' => (string) $p->getKey(), 'sure' => true]);
        Patients::refuse($p, 'sms', 'phone', 'patient', $this->by());
        $this->assertSame('not_agreed', SerialSms::state($this->chamber, $other, 'given')['block']);
        Patients::agree($p, 'phone', 'patient', $this->by());
        $this->shutGate();
        $this->assertSame('shut', SerialSms::state($this->chamber, $other->refresh(), 'given')['block']);
        $this->post(route('panel.chamber_serials.sms.send', $other))->assertSessionHasErrors('sms');
        $this->assertSame(1, SmsMessage::query()->count());
    }

    public function test_soon_your_turn_goes_once_to_who_is_not_here_yet(): void
    {
        $this->wallet();
        $this->switchSms(['sms_near' => true, 'near' => 1]);
        $first = $this->give();

        foreach (range(2, 5) as $i) {
            $this->give(['by_phone' => true, 'patient' => (string) $this->patient('নমুনা '.$i, '0171100000'.$i, true)->getKey()]);
        }

        $this->assertSame(0, SmsMessage::query()->count());
        Serials::next($this->chamber, '2027-01-12', '', $this->by());
        $this->assertSame(['+8801711000002', '+8801711000003'], SmsMessage::query()->orderBy('mobile')->pluck('mobile')->all());
        $this->assertSame(['নমুনা চেম্বার: আপনার সিরিয়াল ৩ কাছাকাছি। আগে আর ১ জন।', 'নমুনা চেম্বার: এরপর আপনার সিরিয়াল ২।'], SmsMessage::query()->orderByDesc('mobile')->pluck('body')->all());
        Serials::step($first, 'done', $this->by());
        $this->assertSame(2, SmsMessage::query()->count());
    }

    public function test_the_evening_before(): void
    {
        $this->hours();
        $this->wallet();
        $this->switchSms(['sms_before' => true]);
        $p = $this->patient(sms: true);
        $this->give(['day' => '2027-01-13', 'by_phone' => true, 'patient' => (string) $p->getKey()]);
        $this->give(['day' => '2027-01-14', 'by_phone' => true, 'patient' => (string) $p->getKey()]);
        $this->clock('2027-01-12 17:30');
        $this->assertSame(0, SerialSms::run());
        $this->clock('2027-01-12 18:30');
        $this->assertSame([1, 0], [SerialSms::run(), SerialSms::run()]);
        $this->assertSame('নমুনা চেম্বার: কাল ১৩-০১-২০২৭ আপনার সিরিয়াল ১। বিকাল ৫:০০ থেকে', SmsMessage::query()->sole()->body);
        // Whose number was sent today is not told again in the evening.
        $this->clock('2027-01-14 12:00');
        $this->switchSms(['sms_given' => true]);
        $this->give(['day' => '2027-01-15', 'by_phone' => true, 'patient' => (string) $p->getKey()]);
        $this->clock('2027-01-14 18:30');
        $this->assertSame(0, SerialSms::run());
    }

    public function test_an_empty_wallet_is_said_once_and_spoils_no_serial(): void
    {
        $this->switchSms(['sms_given' => true]);
        $p = $this->patient(sms: true);
        $serial = $this->give(['patient' => (string) $p->getKey()]);
        $this->give(['patient' => (string) $p->getKey(), 'sure' => true]);
        $this->assertSame([1, 0], [$serial->number, ChamberMessage::query()->count()]);
        $this->assertLessThanOrEqual(1, DB::table('notifications')->where('type', 'chamber.sms_empty')->where('user_id', $this->by())->where('channel', 'in_app')->count());
        $this->assertGreaterThan(0, DB::table('notifications')->where('type', 'chamber.sms_empty')->count());
        $this->assertNowhere('রহিমা', '1711000001');
    }

    public function test_the_common_list_hides_it_from_who_may_not_see_patients_and_a_name_taken_off_goes_there_too(): void
    {
        $this->wallet();
        $this->switchSms(['sms_given' => true]);
        $p = $this->patient(sms: true);
        $this->give(['patient' => (string) $p->getKey()]);
        $sms = SmsMessage::query()->sole();
        $this->get(route('panel.sms.index'))->assertOk()->assertSee('আপনার সিরিয়াল ১');
        $staff = $this->asChamberStaff('manager', without: ['health.chamber.patient.view']);
        $this->get(route('panel.sms.index'))->assertOk()->assertSee('দেখার অনুমতি আলাদা')->assertDontSee('আপনার সিরিয়াল ১')->assertDontSee('1711000001');
        $this->get(route('panel.sms.index', ['q' => '1711000001']))->assertDontSee('দেখার অনুমতি আলাদা');
        $this->asDoctor();
        Patients::wipe($p, 'asked');
        $this->assertSame('', $sms->refresh()->mobile);
        $this->assertInstanceOf(User::class, $staff);
    }
}
