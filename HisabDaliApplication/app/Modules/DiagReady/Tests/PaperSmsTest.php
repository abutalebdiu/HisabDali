<?php

namespace App\Modules\DiagReady\Tests;

use App\Modules\ChamberPatients\Support\Patients;
use App\Modules\DiagBills\Models\DiagBill;
use App\Modules\DiagPatients\Tests\CentreSetup;
use App\Modules\DiagReady\Models\DiagMessage;
use App\Modules\DiagReady\Support\PaperSms;
use App\Modules\DiagReady\Support\Ready;
use App\Modules\DiagReady\Support\ReadySettings;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsText;
use App\Modules\Sms\Support\SmsWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M77.05 "Your papers are ready": off at the start, only with a yes and an open gate, once for a bill, never a name, a test or a sum. Added by hand (batch 45). */
class PaperSmsTest extends TestCase
{
    use CentreSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCentre();
        $this->clock('2027-01-12 11:00');
    }

    private function wallet(int $n = 50): void
    {
        SmsWallet::credit($this->chamber, $n, 'purchase');
    }

    /** @param array<string, mixed> $on */
    private function rules(array $on): void
    {
        ReadySettings::save($this->chamber->refresh(), $on + ['sms_name' => 'নমুনা সেন্টার']);
    }

    /** A bill of somebody who agreed to SMS, with all papers ready. */
    private function readyBill(string $tests = 'AB', string $mobile = '01711000001', array $more = []): DiagBill
    {
        $bill = $this->bill($tests, $more + ['patient_id' => (string) $this->patient('নমুনা রহিমা '.$mobile, $mobile, true)->getKey()]);

        return Ready::mark($this->chamber, $bill, null, $this->by());
    }

    public function test_the_rules_are_off_and_need_a_name(): void
    {
        $page = route('panel.diag_ready.settings');
        $this->clear($this->get($page))->assertSee('কোনো SMS যাবে না');
        $this->put($page, ['sms' => '1', 'again' => '0'])->assertSessionHasErrors('sms_name');
        $this->put($page, ['sms_name' => 'নমুনা সেন্টার', 'again' => '0', 'hours' => 'রিপোর্ট দেওয়া হয় ৫টায়'])->assertSessionHasErrors('hours');
        $this->put($page, ['sms_name' => 'নমুনা সেন্টার', 'again' => '৫'])->assertSessionHasErrors('again');
        $this->put($page, ['sms_name' => 'নমুনা সেন্টার', 'again' => '৩', 'sms' => '1', 'hours' => 'সকাল ৮টা থেকে রাত ৯টা'])->assertSessionHasNoErrors();
        $this->assertSame(['sms' => true, 'sms_name' => 'নমুনা সেন্টার', 'hours' => 'সকাল ৮টা থেকে রাত ৯টা', 'owed' => false, 'again' => 3], ReadySettings::of($this->chamber->refresh()));
        $this->clear($this->get($page))->assertSee('নমুনা সেন্টার: আপনার কাগজ প্রস্তুত। বিল ১২৩।');
    }

    public function test_by_itself_some_minutes_after_the_last_tick_and_once(): void
    {
        $this->openCentreGate();
        $this->wallet();
        $bill = $this->readyBill();
        $this->clock('2027-01-12 11:40');
        $this->assertSame(0, PaperSms::run());
        $this->rules(['sms' => true, 'hours' => 'সকাল ৮টা থেকে রাত ৯টা']);

        // A slip put right in time: the minutes count anew.
        Ready::unmark($this->chamber, $bill, [$this->lines($bill)[1]], $this->by());
        $this->assertSame(0, PaperSms::run());
        Ready::mark($this->chamber, $bill, null, $this->by());
        $this->clock('2027-01-12 12:00');
        $this->assertSame(0, PaperSms::run());
        $nobody = $this->bill('A');
        Ready::mark($this->chamber, $nobody, null, $this->by());
        $refused = $this->bill('A', ['patient_id' => (string) $this->patient('নমুনা করিম', '01711000002')->getKey()]);
        Ready::mark($this->chamber, $refused, null, $this->by());
        $this->clock('2027-01-12 12:31');
        $this->assertSame([1, 0], [PaperSms::run(), PaperSms::run()]);
        $sms = SmsMessage::query()->sole();
        $this->assertSame(['diag_ready', '+8801711000001', null, 'নমুনা সেন্টার: আপনার কাগজ প্রস্তুত। বিল ১। সময়: সকাল ৮টা থেকে রাত ৯টা।'], [$sms->purpose, $sms->mobile, $sms->party_id, $sms->body]);
        $this->assertDoesNotMatchRegularExpression('/রহিমা|রিপোর্ট|টেস্ট|রোগ|৳/u', $sms->body);
        $this->assertSame(50 - SmsText::segments($sms->body), SmsWallet::balance($this->chamber));
        $this->assertSame([['ready', 'sent', true]], DiagMessage::query()->withoutGlobalScopes()->get()->map(fn ($m) => [$m->kind, $m->state, $m->by_itself])->all());
        $this->clear($this->get(route('panel.diag_ready.index', ['list' => 'ready'])))->assertSee('SMS গেছে');
        $this->assertNowhereInCentre('রহিমা', '1711000001', '1711000002');
    }

    public function test_not_at_night_not_for_old_ones_and_once_more_after_the_days(): void
    {
        $this->openCentreGate();
        $this->wallet();
        $this->readyBill();
        $this->clock('2027-01-15 11:00');
        $this->rules(['sms' => true, 'again' => 3]);
        // Ready since three days when it was switched on: nobody is written to.
        $this->assertSame(0, PaperSms::run());
        $this->clock('2027-01-15 20:50');
        $bill = $this->readyBill('C', '01711000003');
        $this->clock('2027-01-15 21:30');
        $this->assertSame(0, PaperSms::run());
        $this->clock('2027-01-16 09:05');
        $this->assertSame(1, PaperSms::run());
        $this->clock('2027-01-18 09:05');
        $this->assertSame(0, PaperSms::run());
        $this->clock('2027-01-19 09:10');
        $this->assertSame([1, 0], [PaperSms::run(), PaperSms::run()]);
        $this->assertSame('নমুনা সেন্টার: আপনার কাগজ প্রস্তুত আছে, এখনো নেওয়া হয়নি। বিল ২।', SmsMessage::query()->orderByDesc('created_at')->first()->body);
        $this->assertSame(2, DiagMessage::query()->withoutGlobalScopes()->where('bill_id', $bill->getKey())->count());

        // Collected before the days are over: none.
        $other = $this->readyBill('A', '01711000004');
        $this->clock('2027-01-19 10:00');
        $this->assertSame(1, PaperSms::run());
        Ready::hand($this->chamber, $other, null, 'self', $this->by());
        $this->clock('2027-01-22 11:00');
        $this->assertSame(0, PaperSms::run());
    }

    public function test_by_hand_after_the_cost_was_shown_also_for_a_part(): void
    {
        $this->openCentreGate();
        $p = $this->patient(sms: true);
        $bill = $this->bill('AB', ['patient_id' => (string) $p->getKey(), 'whole' => false]);
        $look = fn () => $this->clear($this->get(route('panel.diag_ready.sms', $bill)));
        $look()->assertDontSee('আপনার কাগজ প্রস্তুত');
        Ready::mark($this->chamber, $bill, [$this->lines($bill)[0]], $this->by());
        // No name of the centre yet: why, and the text to copy.
        $look()->assertSee('কোন নাম যাবে')->assertSee('আপনার কিছু কাগজ প্রস্তুত। বিল ১।')->assertDontSee('রহিমা');
        $this->rules(['owed' => true]);
        $send = fn () => $this->post(route('panel.diag_ready.sms.send', $bill));
        $look()->assertSee('যথেষ্ট SMS কেনা নেই');
        $send()->assertSessionHasErrors('sms');
        $this->wallet(9);
        $look()->assertSee('আছে ৯ টি')->assertSee('কিছু টাকা বাকি আছে');
        $this->clock('2027-01-12 23:10');
        $look()->assertSee('থেকে');
        $send()->assertSessionHasErrors('sms');
        $this->clock('2027-01-13 10:00');
        $send()->assertSessionHasNoErrors();
        $send()->assertSessionHasErrors('sms');
        $this->assertSame('নমুনা সেন্টার: আপনার কিছু কাগজ প্রস্তুত। বিল ১। কিছু টাকা বাকি আছে।', SmsMessage::query()->sole()->body);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'health.diagnostic.message.sent')->count());

        // All of it: once more. Then a yes that is taken back, and the gate that is shut.
        Ready::mark($this->chamber, $bill, null, $this->by());
        $state = fn () => PaperSms::state($this->chamber, Ready::find($this->chamber, (string) $bill->getKey()), DiagMessage::READY)['block'];
        $this->assertNull($state());
        Patients::refuse($p, 'sms', 'phone', 'patient', $this->by());
        $this->assertSame('not_agreed', $state());
        $this->shutGate();
        $this->assertSame('shut', $state());
        $look()->assertSee('আপনার কাগজ প্রস্তুত। বিল ১।');
        $send()->assertSessionHasErrors('sms');
        $this->assertSame([1, 0], [SmsMessage::query()->count(), PaperSms::run()]);
    }

    public function test_an_empty_wallet_is_said_once_and_keeps_no_number(): void
    {
        $this->openCentreGate();
        $this->rules(['sms' => true]);
        $this->readyBill();
        $this->readyBill('A', '01711000002');
        $this->clock('2027-01-12 11:40');
        $this->assertSame([0, 0], [PaperSms::run(), PaperSms::run()]);
        $this->assertSame([0, 0], [DiagMessage::query()->withoutGlobalScopes()->count(), SmsMessage::query()->count()]);
        $this->assertSame(1, DB::table('notifications')->where('type', 'diag.sms_empty')->where('user_id', $this->by())->where('channel', 'in_app')->count());
        $this->wallet();
        $this->assertSame(2, PaperSms::run());
    }

    public function test_the_common_list_hides_it_and_a_name_taken_off_goes_there_too(): void
    {
        $this->openCentreGate();
        $this->wallet();
        $this->rules(['sms' => true]);
        $bill = $this->readyBill();
        $this->clock('2027-01-12 11:40');
        PaperSms::run();
        $this->get(route('panel.sms.index'))->assertOk()->assertSee('আপনার কাগজ প্রস্তুত');
        $this->asChamberStaff('manager', without: ['health.diagnostic.patient.view']);
        $this->get(route('panel.sms.index'))->assertOk()->assertSee('দেখার অনুমতি আলাদা')->assertDontSee('আপনার কাগজ প্রস্তুত')->assertDontSee('1711000001');
        $this->get(route('panel.sms.index', ['q' => '1711000001']))->assertDontSee('দেখার অনুমতি আলাদা');
        $this->get(route('panel.diag_ready.sms', $bill))->assertForbidden();
        $this->clear($this->get(route('panel.diag_ready.index', ['list' => 'ready'])))->assertDontSee('SMS গেছে')->assertDontSee('রহিমা');
        $this->asDoctor();
        Patients::wipe($bill->patient, 'asked');
        $this->assertSame('', SmsMessage::query()->sole()->mobile);
    }
}
