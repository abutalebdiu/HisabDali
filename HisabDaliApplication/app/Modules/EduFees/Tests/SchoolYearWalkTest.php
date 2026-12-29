<?php

namespace App\Modules\EduFees\Tests;

use App\Modules\EduFees\Models\EduCharge;
use App\Modules\EduFees\Models\EduFeeHead;
use App\Modules\EduFees\Models\EduReceipt;
use App\Modules\EduFees\Support\MonthRun;
use App\Modules\EduMessages\Support\DuesSms;
use App\Modules\EduMessages\Support\ReceiptSms;
use App\Modules\EduStudents\Models\EduEnrolment;
use App\Modules\EduStudents\Models\EduGroup;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Tests\PageWalk;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M73.01 to M73.03 A whole year of a school as the office lives it, through the pages only and in Bangla digits. Added by hand (batch 43). */
class SchoolYearWalkTest extends TestCase
{
    use FeeSetup;
    use PageWalk;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEdu();
    }

    private function clock(string $time): void
    {
        Carbon::setTestNow(Carbon::parse($time, 'Asia/Dhaka')->utc());
    }

    /** @param array<string, mixed> $more */
    private function enter(EduGroup $class, string $name, string $roll, string $guardian, string $mobile, string $on, array $more = []): EduStudent
    {
        $this->post(route('panel.school_students.store'), $more + ['form_key' => (string) Str::uuid(), 'name' => $name, 'group' => (string) $class->getKey(), 'roll' => $roll, 'year' => '', 'on' => $on, 'relation' => 'father', 'guardian_name' => $guardian, 'guardian_mobile' => $mobile, 'consent_how' => 'paper', 'consent_sms' => '1'])
            ->assertSessionHasNoErrors()->assertRedirect();

        return EduStudent::query()->orderByDesc('number')->firstOrFail();
    }

    /** @param array<string, mixed> $more */
    private function pays(EduStudent $of, string $total, string $day, array $more = []): EduReceipt
    {
        $this->post(route('panel.school_fees.take.store', $of->party_id), $more + ['form_key' => (string) Str::uuid(), 'total' => $total, 'ahead' => '0', 'account_id' => $this->till(), 'day' => $day])->assertSessionHasNoErrors()->assertRedirect();

        return EduReceipt::query()->orderByDesc('created_at')->orderByDesc('id')->firstOrFail();
    }

    private function owes(EduStudent $s): int
    {
        return intdiv($this->stateOf($s)['owed'], 100);
    }

    public function test_a_school_year_from_the_first_class_to_the_next_one(): void
    {
        $this->clock('2027-01-03 10:00');
        foreach ([['পঞ্চম', 'ক'], ['পঞ্চম', 'খ'], ['ষষ্ঠ', '']] as $i => [$name, $section]) {
            $this->post(route('panel.school_classes.store'), ['name' => $name, 'section' => $section, 'sort' => '১'.$i, 'seats' => '৪০'])->assertSessionHasNoErrors()->assertRedirect();
        }
        [$five, $fiveB, $six] = EduGroup::query()->orderBy('sort')->get()->all();
        $this->assertSame([40, 'পঞ্চম (খ)'], [$five->seats, $fiveB->label()]);

        foreach ([['মাসিক বেতন', 'monthly', '৫০০', ['৫০০' => $five, '৮০০' => $six]], ['ভর্তি ফি', 'admission', '১,০০০', []], ['বার্ষিক পরীক্ষা', 'exam', '', []]] as [$name, $kind, $all, $own]) {
            $this->post(route('panel.school_fee_heads.store'), ['name' => $name, 'kind' => $kind, 'for_all' => '1', 'month' => '2027-01', 'all' => $all, 'sums' => collect($own)->mapWithKeys(fn ($g, $sum) => [(string) $g->getKey() => (string) $sum])->all()])->assertSessionHasNoErrors();
        }
        [$monthly, $exam] = [EduFeeHead::query()->where('kind', 'monthly')->sole(), EduFeeHead::query()->where('kind', 'exam')->sole()];

        $rafi = $this->enter($five, 'নমুনা রাফি', '১২', 'নমুনা করিম', '০১৭১১-০০৯৯০১', '2027-01-03');
        $mitu = $this->enter($six, 'নমুনা মিতু', '৩', 'নমুনা করিম', '01711009901', '2027-01-03');
        $this->assertSame($rafi->party_id, $mitu->party_id);
        $this->assertSame([1000, 1000], [$this->owes($rafi), $this->owes($mitu)], 'the admission fee');
        $this->post(route('panel.school_fees.month.open'), ['month' => '2027-01'])->assertSessionHasNoErrors();
        $this->post(route('panel.school_fees.month.open'), ['month' => '2027-01'])->assertSessionHasNoErrors();
        $this->assertSame([1500, 1800], [$this->owes($rafi), $this->owes($mitu)]);

        // Admitted in the middle of the month: the whole month, and the office may ask less.
        $this->clock('2027-01-16 10:00');
        $sami = $this->enter($five, 'নমুনা সামি', '১৩', 'নমুনা জাহিদ', '০১৭১১০০৯৯০২', '2027-01-16');
        $this->assertSame(1500, $this->owes($sami));
        $row = EduCharge::query()->where('student_id', $sami->id)->where('kind', 'monthly')->sole();
        $this->post(route('panel.school_fees.change', $row), ['sum' => '২৫০', 'why' => 'part_month'])->assertSessionHasNoErrors();
        $this->assertSame(1250, $this->owes($sami));

        // A discount for brothers and sisters, part of the money, the same form twice.
        $this->post(route('panel.school_fees.term.store', $rafi), ['head_id' => (string) $monthly->id, 'kind' => 'discount', 'percent' => '১০', 'taka' => '', 'from' => '2027-01', 'until' => '', 'why' => 'siblings'])->assertSessionHasNoErrors();
        $this->assertSame(1450, $this->owes($rafi));
        $key = (string) Str::uuid();
        $first = $this->pays($rafi, '২,০০০.০০', '2027-01-16', ['form_key' => $key]);
        $this->pays($rafi, '২,০০০.০০', '2027-01-16', ['form_key' => $key]);
        $this->assertSame([1, 1250], [EduReceipt::query()->count(), $this->owes($rafi) + $this->owes($mitu)]);
        $this->get(route('panel.school_fees.receipt', $first))->assertOk()->assertSee('৳২,০০০');
        $paper = $this->get(route('panel.school_fees.receipt.print', $first))->assertOk()->assertSee('নমুনা রাফি')->assertSee('ক্লাস ষষ্ঠ, রোল ৩');
        $this->assertSame(2, substr_count((string) $paper->getContent(), 'নমুনা মিতু'), 'office and guardian');

        // SMS switched on: with the receipt, and on dues.
        $this->clock('2027-01-16 10:05');
        SmsWallet::credit($this->school, 20, 'purchase');
        $this->post(route('panel.school_messages.settings'), ['dues' => '1', 'monthly' => '1', 'receipt' => '1', 'day' => '১৭', 'words' => ''])->assertSessionHasNoErrors();
        $this->pays($rafi, '২৫০', '2027-01-16');
        $sms = SmsMessage::query()->sole();
        $this->assertStringContainsString('২৫০ টাকা', $sms->body);
        $this->assertStringNotContainsString('রাফি', $sms->body);
        $this->clock('2027-01-17 10:00');
        $this->assertSame([2, 0, 0], [DuesSms::run(), DuesSms::run(), ReceiptSms::run()]);

        // An exam fee for two sections, twice sent.
        $ask = ['form_key' => (string) Str::uuid(), 'head_id' => (string) $exam->id, 'title' => 'প্রথম সাময়িক', 'due_on' => '2027-02-10', 'sum' => '৩০০', 'groups' => [(string) $five->id, (string) $six->id]];
        $this->post(route('panel.school_fees.ask.store'), $ask)->assertSessionHasNoErrors();
        $this->post(route('panel.school_fees.ask.store'), $ask)->assertSessionHasNoErrors();
        $this->assertSame(3, EduCharge::query()->where('kind', 'exam')->count());

        // To the other section on the first of February, before the fees of February.
        $this->clock('2027-02-01 09:00');
        $this->post(route('panel.school_students.move.save', $sami), ['from' => (string) $five->id, 'group' => (string) $fiveB->id, 'day' => '2027-02-01', 'year' => '২০২৭', 'roll' => '১'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame([1, 0], [MonthRun::run(), MonthRun::run()]);
        $this->assertSame(1250 + 300 + 500, $this->owes($sami));
        $this->assertSame((string) $fiveB->id, EduCharge::query()->where('student_id', $sami->id)->where('month', '2027-02-01')->sole()->group_id);

        // Leaves on the last day of February, March was set; comes back in April.
        $this->clock('2027-03-02 09:00');
        MonthRun::run();
        $this->assertSame(2550, $this->owes($sami));
        $this->post(route('panel.school_students.leave.save', $sami), ['day' => '2027-02-28', 'why' => 'moved'])->assertSessionHasNoErrors();
        $this->assertSame(2050, $this->owes($sami));
        $this->clock('2027-04-05 09:00');
        MonthRun::run();
        $this->post(route('panel.school_students.back.save', $sami), ['how' => 'anew', 'on' => '2027-04-05', 'year' => '২০২৭', 'group' => (string) $fiveB->id, 'roll' => '২', 'consent_how' => ''])->assertSessionHasNoErrors()->assertRedirect();
        $owed = $this->owes($sami);
        $this->assertSame(0, EduCharge::query()->standing()->where('student_id', $sami->id)->where('month', '2027-03-01')->count());
        $this->assertSame(2050, $owed, 'April was not set for anybody yet (the server slept): asked when it is');
        $this->post(route('panel.school_fees.month.open'), ['month' => '2027-04'])->assertSessionHasNoErrors();
        $this->assertSame(2550, $this->owes($sami));

        // The new year: January is set by itself on the first, the office lifts the classes on the 5th.
        $this->clock('2028-01-01 00:10');
        $this->assertSame(1, MonthRun::run());
        $before = $this->owes($rafi);
        $this->clock('2028-01-05 10:00');
        $page = $this->get(route('panel.school_students.up', ['from' => $five->id, 'year' => 2027]))->assertOk();
        $this->assertSame('2028-01-05', $page->viewData('given')['day']);
        $row = (string) EduEnrolment::query()->where('student_id', $rafi->id)->whereNull('until_on')->value('id');
        $up = ['from' => (string) $five->id, 'year' => '2027', 'to' => (string) $six->id, 'new_year' => '২০২৮', 'day' => '2028-01-05', 'what' => [$row => 'up'], 'rolls' => [$row => '১']];
        $this->post(route('panel.school_students.up.save'), $up)->assertOk();
        $this->post(route('panel.school_students.up.save'), $up + ['save' => '1'])->assertSessionHasNoErrors()->assertRedirect();
        $january = EduCharge::query()->standing()->where('student_id', $rafi->id)->where('month', '2028-01-01')->sole();
        $this->assertSame([(string) $six->id, 80000, 8000], [$january->group_id, $january->gross_paisa, $january->discount_paisa], 'January of the new class costs what the new class costs');
        $this->assertSame($before + 720 - 450, $this->owes($rafi));

        // The money of the year = the books.
        $this->pays($rafi, '৭২০', '2028-01-05', ['sums' => [(string) $january->id => '৭২০']]);
        $this->assertSame((int) DB::table('edu_receipts')->sum('amount_paisa'), $this->ledger('4995') + $this->ledger('4977') + $this->ledger('4996') + $this->ledger('4997'));
        $words = json_encode([DB::table('audit_logs')->get(), DB::table('ledger_lines')->get(), DB::table('sms_messages')->get(), DB::table('notifications')->get()], JSON_UNESCAPED_UNICODE);
        foreach (['রাফি', 'মিতু', 'সামি'] as $child) {
            $this->assertStringNotContainsString($child, (string) $words);
        }
    }

    public function test_every_link_and_button_of_a_school_in_both_languages(): void
    {
        $class = $this->group('Five', 'A');
        $other = $this->group('Six');
        $this->fee('Monthly fee', 'monthly', 50000);
        $this->fee('Exam fee', 'exam', 20000);
        $this->fee('Meals', 'monthly', 90000, forAll: false);
        $father = $this->guardian('Sample Karim');
        $a = $this->admit($class, 'Sample Rafi', 12, $father);
        $this->admit($other, 'Sample Mitu', 3, $father);
        $gone = $this->admit($class, 'Sample Sami', 13, more: ['guardian_name' => 'Sample Jahid']);
        $this->open();
        $this->post(route('panel.school_students.leave.save', $gone), ['day' => '2027-01-10', 'why' => 'other'])->assertSessionHasNoErrors();
        $this->pays($a, '300', '2027-01-12');
        SmsWallet::credit($this->school, 20, 'purchase');
        $this->post(route('panel.school_messages.settings'), ['dues' => '1', 'receipt' => '1', 'day' => '10'])->assertSessionHasNoErrors();
        $starts = array_map(fn (string $r) => route($r), ['panel.home', 'panel.school_students.index', 'panel.school_classes.index', 'panel.school_fees.index', 'panel.school_fee_heads.index', 'panel.school_messages.index', 'panel.school_report.index', 'panel.school_pay.index', 'panel.school_gifts.index', 'panel.school_costs.index', 'panel.funds.index']);
        $names = [$this->school->name, $this->schoolOwner->name, 'Five', 'Six', 'Monthly', 'Exam', 'fee', 'Meals', 'Sample', 'Karim', 'Rafi', 'Mitu', 'Sami', 'Jahid'];
        $faults = [];

        foreach (['bn', 'en'] as $lang) {
            // Papers and SMS are written in the language the institution chose for them.
            $this->school->forceFill(['settings' => ['document_language' => $lang] + (array) $this->school->fresh()->settings])->save();
            $walk = $this->walkPages($starts, '#^/panel/(school_|funds)#', $lang, $names, 260);
            $this->assertGreaterThan(35, $walk['pages']);
            $faults[$lang] = $walk['faults'];
        }

        $this->assertSame(['bn' => [], 'en' => []], $faults);
    }

    /** Somebody who writes down what he is given, an accountant and a manager: what they see, they may open. */
    public function test_what_the_staff_sees_opens_for_them(): void
    {
        $class = $this->group('পঞ্চম', 'ক');
        $this->fee();
        $a = $this->admit($class, 'নমুনা রাফি', 12);
        $this->open();
        $this->pays($a, '৩০০', '2027-01-12');
        $faults = [];

        foreach (['data_entry', 'manager', 'viewer'] as $role) {
            $this->openHouse('school');
            $this->asEduStaff($role);
            $walk = $this->walkPages([route('panel.home')], '#^/panel(/(school_|funds)|$)#', 'bn', most: 160);
            $faults[$role] = array_values(array_filter($walk['faults'], fn (string $f) => ! str_contains($f, 'English on a Bangla') && ! str_contains($f, 'a field without') && ! str_contains($f, 'same id')));
        }

        $this->assertSame([], array_filter($faults));
    }

    public function test_odd_values_in_every_form_of_a_school(): void
    {
        $five = $this->group('পঞ্চম', 'ক');
        $head = $this->fee();
        $a = $this->admit($five, 'নমুনা রাফি', 12);
        $gone = $this->admit($five, 'নমুনা সামি', 13);
        $this->open();
        $this->post(route('panel.school_students.leave.save', $gone), ['day' => '2027-01-10', 'why' => 'other'])->assertSessionHasNoErrors();
        $receipt = $this->pays($a, '৩০০', '2027-01-12');
        $r = fn (string $name, mixed $with = []) => route('panel.'.$name, $with);
        $this->assertSame([], $this->sendOddForms([
            $r('school_classes.index'), $r('school_classes.create'), $r('school_classes.edit', $five), $r('school_students.index'), $r('school_students.create'), $r('school_students.edit', $a), $r('school_students.many'), $r('school_students.names'),
            $r('school_students.move', $a), $r('school_students.guardian', $a), $r('school_students.back', $gone), $r('school_students.wipe', $gone), $r('school_students.up', ['from' => $five->id, 'year' => 2027]),
            $r('school_fee_heads.create'), $r('school_fee_heads.edit', $head), $r('school_fees.index'), $r('school_fees.dues'), $r('school_fees.month'), $r('school_fees.ask'), $r('school_fees.settings'), $r('school_fees.receipts'), $r('school_fees.take', $a->party_id), $r('school_fees.student', $a), $r('school_fees.receipt', $receipt),
            $r('school_messages.index'), $r('school_report.index'), $r('school_pay.index'), $r('school_pay.sheet'), $r('school_pay.pay'), $r('school_gifts.create'), $r('school_gifts.index'), $r('school_gifts.reports'), $r('school_gifts.things.create'), $r('school_costs.create'), $r('school_costs.index'), $r('school_costs.report'), $r('funds.create'), $r('funds.move'),
            $r('school_students.consents', $a), $r('school_students.leave', $a),
        ]));
    }
}
