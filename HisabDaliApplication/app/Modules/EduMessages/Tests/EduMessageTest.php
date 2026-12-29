<?php

namespace App\Modules\EduMessages\Tests;

use App\Modules\DataExports\Support\ExportSets;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduFees\Support\Receipts;
use App\Modules\EduMessages\Models\EduMessage;
use App\Modules\EduMessages\Support\DuesSms;
use App\Modules\EduMessages\Support\GuardianSms;
use App\Modules\EduMessages\Support\MessageSettings;
use App\Modules\EduMessages\Support\ReceiptSms;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\EduStudents\Support\Students;
use App\Modules\FlatCharges\Support\Rates;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsText;
use App\Modules\Sms\Support\SmsWallet;
use App\Support\Display;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

/** M73.03 SMS to guardians: who gets one, the words, once, the switches, receipts, and what nobody may read. Added by hand (batch 43). */
class EduMessageTest extends TestCase
{
    use EduFeesSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFees();
    }

    private function to(string $page, mixed $with = []): string
    {
        return Houses::route($this->eduHouse, 'messages.'.$page, $with);
    }

    /** @param array<string, mixed> $on */
    private function switchOn(array $on = []): void
    {
        $this->post($this->to('settings'), $on + ['dues' => '1', 'day' => '১০'])->assertSessionHasNoErrors()->assertSessionHas('success');
    }

    private function wallet(int $n): void
    {
        SmsWallet::credit($this->eduBusiness(), $n, 'purchase');
    }

    public function test_one_sms_to_a_guardian_with_all_his_children_and_no_name(): void
    {
        [$five, $two] = [$this->group('পঞ্চম', 'ক'), $this->group('দ্বিতীয়')];
        $father = $this->guardian('নমুনা করিম');
        $rafi = $this->admit($five, 'নমুনা রাফি', 12, $father);
        $this->admit($two, 'নমুনা মিতু', 3, $father);
        $this->admit($two, 'নমুনা সাদিয়া', 4, $father, sms: false);
        $quiet = $this->admit($five, 'নমুনা নীরব', 13, sms: false);
        $this->feeHead();
        Charges::openMonth($this->school, 'school', '2027-01-01', $this->eduUserId());
        $this->wallet(50);

        // All off at the start: a look at who owes, no box to tick, nothing goes.
        $this->complete($this->get($this->to('index')))->assertSee('নমুনা করিম')->assertSee('৳২,০০০.০০')->assertDontSee('name="pick[]"', false)->assertSee('নমুনা নীরব');
        $pick = [(string) $father->getKey(), (string) $quiet->party_id];
        $this->post($this->to('send'), ['pick' => $pick, 'yes' => '1'])->assertSessionHasErrors('pick');
        $this->assertSame(0, SmsMessage::query()->count());

        $this->switchOn(['words' => 'অফিস সকাল ৯টা থেকে খোলা।']);
        $this->complete($this->get($this->to('index')))->assertSee('name="pick[]"', false)->assertSee('১ জন সন্তানের জন্য');
        $page = $this->complete($this->post($this->to('send'), ['pick' => $pick]))->assertSee('১ জনের কাছে')->assertSee('হাতে আছে ৫০ টি');
        $body = $page->viewData('plan')['ready'][0]->body;
        $this->assertStringContainsString('ক্লাস পঞ্চম (ক), রোল ১২; ক্লাস দ্বিতীয়, রোল ৩', $body);
        $this->assertStringContainsString(Rates::month('2027-01').' পর্যন্ত ফি বাবদ ২,০০০ টাকা', $body);
        $this->assertStringEndsWith('অফিস সকাল ৯টা থেকে খোলা।', $body);
        $this->assertDoesNotMatchRegularExpression('/নমুনা (করিম|রাফি|মিতু|সাদিয়া|নীরব)/u', $body);
        $this->assertSame(0, SmsMessage::query()->count());

        $this->post($this->to('send'), ['pick' => $pick, 'yes' => '1'])->assertSessionHas('success');
        $message = SmsMessage::query()->sole();
        $this->assertSame(['fee_dues', $father->mobile, $body], [$message->purpose, $message->mobile, $message->body]);
        $this->assertSame(50 - SmsText::segments($body), SmsWallet::balance($this->school));
        // One a day.
        $this->post($this->to('send'), ['pick' => $pick, 'yes' => '1'])->assertSessionHasErrors('pick');
        $row = EduMessage::query()->sole();
        $this->assertSame([EduMessage::SENT, 'dues', 2], [$row->state, $row->kind, count($row->students)]);
        $this->assertSame([1, 0], [GuardianSms::lastOf($rafi)->count(), GuardianSms::lastOf($quiet)->count()]);
        // The log of changes and the notices: no name, no sum, no mobile.
        $this->assertSame(0, DB::table('audit_logs')->where('event', 'like', 'education.school.message.%')->whereRaw("(coalesce(summary, '') || coalesce(meta::text, '') || coalesce(changes::text, '')) ~ '২,০০০|200000|রাফি|মিতু|করিম|01711'")->count());
        $this->assertSame(2, DB::table('audit_logs')->where('event', 'like', 'education.school.message.%')->count());

        // Paid: nothing to say any more.
        $this->pay($rafi, 3000);
        $this->assertTrue(DuesSms::rows($this->school, 'school')->except((string) $quiet->party_id)->isEmpty());
        app()->setLocale('en');
        $this->complete($this->get($this->to('index', ['group' => (string) $five->getKey()])))->assertSee('SMS to guardians');
    }

    public function test_a_yes_taken_back_no_mobile_and_night_stop_it(): void
    {
        $five = $this->group();
        $one = $this->admit($five, 'নমুনা এক', 1);
        $two = $this->admit($five, 'নমুনা দুই', 2);
        $this->feeHead();
        Charges::openMonth($this->school, 'school', '2027-01-01', $this->eduUserId());
        $this->switchOn();
        $pick = [(string) $one->party_id, (string) $two->party_id];
        Students::refuse($one, 'sms', 'phone', '2027-01-12', $this->eduUserId());
        DB::table('parties')->where('id', $two->party_id)->update(['sms_opt_out' => true]);
        $blocks = GuardianSms::plan($this->school, 'school', 'dues', '', DuesSms::rows($this->school, 'school'))['blocks'];
        $this->assertSame(['not_agreed', 'no_mobile'], [$blocks[$pick[0]], $blocks[$pick[1]]]);
        $this->post($this->to('send'), ['pick' => $pick, 'yes' => '1'])->assertSessionHasErrors('pick');
        $this->complete($this->get($this->to('index')))->assertSee('মোট ২ জন ছাত্র');

        DB::table('parties')->where('id', $two->party_id)->update(['sms_opt_out' => false]);
        $this->clock('2027-01-12 21:10');
        $this->post($this->to('send'), ['pick' => $pick, 'yes' => '1'])->assertSessionHasErrors('pick');
        $this->assertSame(0, SmsMessage::query()->count());
        $this->clock('2027-01-13 09:10');
        // No SMS were ever bought.
        $this->post($this->to('send'), ['pick' => $pick, 'yes' => '1'])->assertSessionHasErrors('pick');
        $this->assertSame(0, SmsMessage::query()->count() + EduMessage::query()->count());
    }

    public function test_more_guardians_take_no_more_queries(): void
    {
        $five = $this->group();
        $this->feeHead();
        $count = function (int $from, int $to) use ($five): int {
            foreach (range($from, $to) as $roll) {
                $this->admit($five, 'নমুনা '.$roll, $roll, sms: $roll % 2 === 0);
            }

            Charges::openMonth($this->school, 'school', '2027-01-01', $this->eduUserId());
            DB::flushQueryLog();
            DB::enableQueryLog();
            $rows = DuesSms::rows($this->school, 'school');
            GuardianSms::plan($this->school, 'school', 'dues', '', $rows);
            DuesSms::without($this->school, 'school');
            DB::disableQueryLog();
            $this->assertCount($to, $rows);

            return count(DB::getQueryLog());
        };
        $this->assertSame($count(1, 2), $count(3, 12));
    }

    public function test_an_institution_that_writes_english_papers_sends_english(): void
    {
        $this->admit($this->group('Five'), 'Sample Child', 12);
        $this->feeHead();
        Charges::openMonth($this->school, 'school', '2027-01-01', $this->eduUserId());
        $this->school->forceFill(['name' => 'Sample School', 'settings' => ['document_language' => 'en'] + (array) $this->school->settings])->save();
        $body = DuesSms::rows($this->school, 'school')->sole()->body;
        $this->assertSame('Sample School: Class Five, roll 12. Fees of Tk 1,000 are owed up to January 2027. Please pay when it suits you. If you have paid, thank you.', $body);
        $this->assertSame([false, 1], [SmsText::isUnicode($body), SmsText::segments($body)]);
    }

    public function test_the_box_takes_bangla_digits_and_no_threat(): void
    {
        $this->post($this->to('settings'), ['dues' => '1', 'monthly' => '1', 'day' => '২৮'])->assertSessionHasNoErrors();
        $this->assertSame(['dues' => true, 'monthly' => true, 'day' => 28, 'receipt' => false, 'words' => null, 'since' => null], MessageSettings::of($this->school->refresh(), 'school'));
        $this->post($this->to('settings'), ['dues' => '1', 'day' => '29'])->assertSessionHasErrors('day');
        $this->post($this->to('settings'), ['dues' => '1', 'monthly' => '1', 'day' => ''])->assertSessionHasErrors('day');
        $this->post($this->to('settings'), ['dues' => '1', 'day' => '5', 'words' => 'না দিলে পরীক্ষা দিতে পারবে না'])->assertSessionHasErrors('words');
        $this->post($this->to('settings'), ['dues' => '1', 'day' => '5', 'words' => str_repeat('ক', 101)])->assertSessionHasErrors('words');
        // The second box alone is nothing.
        $this->post($this->to('settings'), ['monthly' => '1', 'day' => '5']);
        $this->assertFalse(MessageSettings::of($this->school->refresh(), 'school')['monthly']);
    }

    public function test_once_a_month_by_itself_and_one_notice_when_the_sms_are_used_up(): void
    {
        $five = $this->group();
        $this->admit($five, 'নমুনা এক', 1);
        $this->admit($five, 'নমুনা দুই', 2);
        $this->feeHead();
        Charges::openMonth($this->school, 'school', '2027-01-01', $this->eduUserId());
        $this->clock('2027-01-20 10:00');
        $this->assertSame(0, DuesSms::run());
        $this->switchOn(['day' => '20']);
        $this->assertSame(0, DuesSms::run());
        $this->switchOn(['monthly' => '1', 'day' => '20']);
        $this->clock('2027-01-20 08:00');
        $this->assertSame(0, DuesSms::run());
        $this->clock('2027-01-20 10:00');
        $parts = GuardianSms::plan($this->school, 'school', 'dues', '', DuesSms::rows($this->school, 'school'))['preview']['segments'];
        $this->wallet(intdiv($parts, 2));
        // Not enough for both: the rest waits and the office is told once.
        $this->assertSame([1, 0], [DuesSms::run(), DuesSms::run()]);
        $this->assertSame(1, Notification::query()->where('type', 'school.sms_empty')->where('channel', Notification::IN_APP)->count());
        $this->wallet(50);
        $this->clock('2027-01-21 10:00');
        $this->assertSame([1, 0], [DuesSms::run(), DuesSms::run()]);
        $this->clock('2027-01-23 10:00');
        $this->assertSame(0, DuesSms::run());
        $this->assertSame(2, EduMessage::query()->where('by_itself', true)->count());
        // A module that is off sends nothing.
        DB::table('business_modules')->where('business_id', $this->school->getKey())->where('module', 'M73')->update(['enabled' => false]);
        $this->clock('2027-02-20 10:00');
        $this->assertSame(0, DuesSms::run());
    }

    public function test_a_receipt_goes_by_itself_once_and_the_next_morning_after_a_late_one(): void
    {
        $five = $this->group();
        $child = $this->admit($five, 'নমুনা রাফি', 12);
        $this->feeHead();
        Charges::openMonth($this->school, 'school', '2027-01-01', $this->eduUserId());
        $this->wallet(50);
        $before = $this->pay($child, 100);
        $this->assertSame(0, SmsMessage::query()->count());
        $show = fn ($receipt) => View::make('edu_messages::partials.after_receipt', ['receipt' => $receipt, 'house' => 'school'])->render();
        $this->assertStringContainsString('রসিদের SMS বন্ধ আছে', $show($before));

        $this->switchOn(['receipt' => '1']);
        $receipt = $this->pay($child, 500);
        $message = SmsMessage::query()->sole();
        $this->assertSame('fee_receipt', $message->purpose);
        $this->assertStringContainsString('ক্লাস পঞ্চম, রোল ১২। ফি বাবদ ৫০০ টাকা পেয়েছি (১২', $message->body);
        $this->assertStringContainsString(Display::digits($receipt->number()), $message->body);
        $this->assertStringNotContainsString('রাফি', $message->body);
        $this->assertStringContainsString('তারিখে অভিভাবকের কাছে SMS গেছে', $show($receipt));
        $this->post($this->to('receipt', $receipt))->assertSessionHasErrors('pick');
        // On the pages of the receipt and of the student.
        $this->complete($this->get(Houses::route('school', 'fees.receipt', $receipt)))->assertSee('তারিখে অভিভাবকের কাছে SMS গেছে');
        $this->complete($this->get(Houses::route('school', 'students.show', $child)))->assertSee('অভিভাবকের কাছে যাওয়া SMS');
        // The one from before the switch can still be sent by hand, once.
        $this->assertStringContainsString('SMS পাঠান', $show($before));
        $this->post($this->to('receipt', $before))->assertSessionHas('success');
        $this->post($this->to('receipt', $before))->assertSessionHasErrors('pick');
        $this->assertSame(2, SmsMessage::query()->count());

        $this->clock('2027-01-12 20:30');
        $late = $this->pay($child, 200);
        $this->assertStringContainsString('সকালে নিজে থেকেই যাবে', $show($late));
        $old = $this->pay($child, 50, '2027-01-05');
        $gone = $this->pay($child, 50);
        Receipts::undo($gone, 'টাকার অঙ্ক ভুল ছিল', $this->eduUserId());
        $this->assertSame([2, 0], [SmsMessage::query()->count(), ReceiptSms::run()]);
        $this->clock('2027-01-13 09:08');
        $this->assertSame([1, 0], [ReceiptSms::run(), ReceiptSms::run()]);
        $this->assertSame([1, 0, 0], array_map(fn ($r) => EduMessage::query()->where('ref_id', $r->getKey())->count(), [$late, $old, $gone]));
        $this->post($this->to('receipt', $gone->refresh()))->assertSessionHasErrors('pick');
        app()->setLocale('en');
        $this->assertStringNotContainsString('edu_messages.', $show($old).$show($late).$show($gone));
    }

    public function test_who_may_not_see_fees_reads_no_sum_and_no_other_house_or_business(): void
    {
        $five = $this->group();
        $child = $this->admit($five, 'নমুনা রাফি', 12);
        $this->feeHead();
        Charges::openMonth($this->school, 'school', '2027-01-01', $this->eduUserId());
        $this->wallet(50);
        $this->switchOn();
        $this->post($this->to('send'), ['pick' => [(string) $child->party_id], 'yes' => '1'])->assertSessionHas('success');
        $receipt = $this->pay($child, 1000);
        $this->get(route('panel.sms.index'))->assertOk()->assertSee('১,০০০ টাকা');
        $guardian = $child->party->name;

        $this->asEduStaff('manager', ['education.school.fee.view', 'education.school.student.view']);
        $this->get(route('panel.sms.index'))->assertOk()->assertDontSee('১,০০০ টাকা')->assertDontSee($guardian)->assertSee('ছাত্রের ফির কথা, দেখার অনুমতি নেই');
        $this->get(route('panel.sms.index', ['q' => 'বাবদ']))->assertOk()->assertDontSee('ছাত্রের ফির কথা');
        $this->complete($this->get($this->to('index')))->assertDontSee('রাফি')->assertDontSee($guardian)->assertDontSee('৳১,০০০');
        $this->post($this->to('send'), ['pick' => [(string) $child->party_id]])->assertForbidden();
        $this->post($this->to('receipt', $receipt))->assertForbidden();
        $this->asEduStaff('data_entry');
        $this->get($this->to('index'))->assertForbidden();
        $this->post($this->to('settings'), ['dues' => '1'])->assertForbidden();

        $this->openHouse('coaching');
        $this->get(route('panel.school_messages.index'))->assertRedirect();
        $this->complete($this->get($this->to('index')))->assertDontSee('রাফি');
        $this->switchOn(['receipt' => '1']);
        $this->post($this->to('receipt', $receipt))->assertNotFound();
        $this->post($this->to('send'), ['pick' => [(string) $child->party_id], 'yes' => '1'])->assertSessionHasErrors('pick');
        $this->assertSame(1, SmsMessage::query()->withoutGlobalScope('business')->count());
    }

    public function test_a_coaching_centre_sends_too_and_what_is_kept_can_be_taken_along_and_goes(): void
    {
        $this->openHouse('coaching');
        $batch = $this->group('SSC ২০২৭ গণিত');
        $child = $this->admit($batch, 'নমুনা রাফি');
        $this->feeHead();
        Charges::openMonth($this->coaching, 'coaching', '2027-01-01', $this->eduUserId());
        $this->wallet(50);
        $this->switchOn(['receipt' => '1']);
        $this->post($this->to('send'), ['pick' => [(string) $child->party_id], 'yes' => '1'])->assertSessionHas('success');
        $this->assertStringContainsString('ছাত্র নং ১।', SmsMessage::query()->sole()->body);
        $this->pay($child, 1000);
        $this->assertSame(['dues', 'receipt'], EduMessage::query()->orderBy('kind')->pluck('kind')->all());
        $this->assertStringContainsString('রসিদ', View::make('edu_messages::partials.of_student', ['student' => $child])->render());

        $set = collect(ExportSets::business($this->coaching)['sets'])->firstWhere('table', 'edu_messages');
        $this->assertSame('education.coaching', $set['module']);
        DB::table('businesses')->where('id', $this->coaching->getKey())->update(['status' => 'closed']);
        GuardianSms::forget($this->eduUserId());
        $this->assertSame(0, EduMessage::query()->withoutGlobalScope('business')->count());
    }
}
