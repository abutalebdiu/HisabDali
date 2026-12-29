<?php

namespace App\Modules\EduReports\Tests;

use App\Modules\EduFees\Support\Charges;
use App\Modules\EduFees\Support\Receipts;
use App\Modules\EduMessages\Tests\EduFeesSetup;
use App\Modules\EduReports\Support\CoachingFeesCard;
use App\Modules\EduReports\Support\FeeReport;
use App\Modules\EduReports\Support\SchoolFeesCard;
use App\Modules\EduStudents\Models\EduGroup;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\EduStudents\Support\Students;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M73.06 Fees by class, month, kind and student: the sums, the books, who may look, paper and Excel. Added by hand (batch 43). */
class EduReportTest extends TestCase
{
    use EduFeesSetup;
    use RefreshDatabase;

    private EduGroup $five;

    private EduGroup $two;

    private EduStudent $rafi;

    private EduStudent $mitu;

    private EduStudent $sadia;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFees();
    }

    /** Two classes, three children, fees of December and January, an exam to be paid by the 5th; some paid. */
    private function fill(): void
    {
        [$this->five, $this->two] = [$this->group('পঞ্চম', 'ক'), $this->group('দ্বিতীয়')];
        $this->rafi = $this->admit($this->five, 'নমুনা রাফি', 12, on: '2026-12-01');
        $this->mitu = $this->admit($this->five, 'নমুনা মিতু', 3, on: '2026-12-01');
        $this->sadia = $this->admit($this->two, 'নমুনা সাদিয়া', 1, on: '2026-12-01');
        $this->feeHead();
        $exam = $this->feeHead('exam', 300, 'বার্ষিক পরীক্ষা');
        Charges::openMonth($this->school, 'school', '2026-12-01', $this->eduUserId());
        Charges::openMonth($this->school, 'school', '2027-01-01', $this->eduUserId());
        Charges::ask($this->school, 'school', $exam, [(string) $this->rafi->getKey(), (string) $this->sadia->getKey()], null, '2027-01-05', '', $this->eduUserId(), (string) Str::uuid());
        Charges::letOff(Charges::query($this->school, 'school')->where('student_id', $this->sadia->getKey())->where('kind', 'exam')->sole(), 10000, 'special', $this->eduUserId());
        // December 1000 (of it 400 in December), then January 1000 and the exam 300.
        $this->pay($this->rafi, 400, '2026-12-20');
        $this->pay($this->rafi, 1900, '2027-01-08');
        $this->pay($this->mitu, 500, '2027-01-10');
        Receipts::undo($this->pay($this->sadia, 200, '2027-01-11'), 'টাকার অঙ্ক ভুল ছিল', $this->eduUserId());
    }

    /** @return array<string, array<string, int|string|null>> */
    private function by(string $by, string $from = '2027-01-01', string $to = '2027-01-12', ?EduGroup $group = null): array
    {
        return array_column(FeeReport::rows($this->eduBusiness(), $this->eduHouse, $from, $to, $by, $group), null, 'label');
    }

    private function to(array $with = []): string
    {
        return Houses::route($this->eduHouse, 'report.index', $with);
    }

    public function test_sums_by_class_month_kind_and_student_are_those_of_the_rows_and_of_the_books(): void
    {
        $this->fill();
        $some = fn (array $r, string ...$k) => array_map(fn (string $x) => (int) ($r[$x] / (in_array($x, ['students'], true) ? 1 : 100)), $k);
        $class = $this->by('class');
        $this->assertSame(['পঞ্চম (ক)', 'দ্বিতীয়'], array_keys($class));
        $this->assertSame([2, 2300, 0, 2400, 2100, 300, 1500, 1500], $some($class['পঞ্চম (ক)'], 'students', 'asked', 'let_off', 'taken', 'monthly', 'exam', 'owed', 'late'));
        $this->assertSame([1, 1300, 100, 0, 2200], $some($class['দ্বিতীয়'], 'students', 'asked', 'let_off', 'taken', 'owed'));

        $total = FeeReport::total(array_values($class));
        $ids = [(string) $this->rafi->getKey(), (string) $this->mitu->getKey(), (string) $this->sadia->getKey()];
        $states = Charges::state($this->school, 'school', $ids);
        $this->assertSame([array_sum(array_column($states, 'owed')), array_sum(array_column($states, 'late'))], [$total['owed'], $total['late']]);
        $this->assertSame(['taken' => 240000, 'owed' => $total['owed'], 'late' => $total['late']], FeeReport::now($this->school, 'school'));

        // The books say the same, also over the turn of the year; what was taken back is in neither.
        foreach ([['2026-12-01', '2026-12-31', 40000], ['2027-01-01', '2027-01-12', 240000], ['2026-01-01', '2027-01-12', 280000]] as [$from, $to, $sum]) {
            $books = (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->school->getKey())->whereIn('a.code', ['4995', '4977', '4996', '4997'])->whereBetween('l.entry_date', [$from, $to])->selectRaw('coalesce(sum(l.credit - l.debit), 0) as n')->value('n');

            foreach (['class', 'month', 'kind'] as $by) {
                $this->assertSame([$sum, $books], [FeeReport::total(array_values($this->by($by, $from, $to)))['taken'], $books], $by.' '.$from);
            }
        }

        $months = array_values($this->by('month', '2026-12-01'));
        $this->assertSame([[3000, 400], [3600, 2400]], array_map(fn (array $r) => $some($r, 'asked', 'taken'), $months));
        $this->assertSame([2100, 300], array_map(fn (array $r) => intdiv($r['taken'], 100), array_values($this->by('kind'))));

        $students = array_values($this->by('student', group: $this->five));
        $this->assertSame(['নমুনা মিতু', 'নমুনা রাফি'], array_column($students, 'label'));
        $this->assertSame([[1000, 500, 1500], [1300, 1900, 0]], array_map(fn (array $r) => $some($r, 'asked', 'taken', 'owed'), $students));
        // Of the 1300 of January all has come, of the 1000 nothing: 500 went to December.
        $this->assertSame([0, 100], array_map(FeeReport::percent(...), $students));
    }

    /** Money review of batch 43. */
    public function test_a_receipt_of_a_closed_year_taken_back_later_is_where_the_books_have_it(): void
    {
        $this->fill();
        $receipt = $this->pay($this->mitu, 100, '2026-12-28');
        $this->school->forceFill(['lock_date' => '2026-12-31'])->save();
        Receipts::undo($receipt, 'টাকার অঙ্ক ভুল ছিল', $this->eduUserId());

        foreach ([['2026-12-01', '2026-12-31', 50000], ['2027-01-01', '2027-01-12', 230000], ['2026-12-01', '2027-01-12', 280000]] as [$from, $to, $sum]) {
            $this->assertSame($sum, (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->school->getKey())->whereIn('a.code', ['4995', '4977', '4996', '4997'])->whereBetween('l.entry_date', [$from, $to])->selectRaw('coalesce(sum(l.credit - l.debit), 0) as n')->value('n'));

            foreach (['class', 'month', 'kind'] as $by) {
                $this->assertSame($sum, FeeReport::total(array_values($this->by($by, $from, $to)))['taken'], $by.' '.$from);
            }
        }

        $this->assertSame(230000, FeeReport::now($this->school, 'school')['taken']);
    }

    public function test_the_class_of_that_time_keeps_its_sums_after_a_move_and_no_query_for_each_student(): void
    {
        $this->fill();
        Students::move($this->mitu, (string) $this->five->getKey(), (string) $this->two->getKey(), '2027-01-10', 9, null, $this->eduUserId());
        $class = $this->by('class');
        $this->assertSame([1, 2], [$class['পঞ্চম (ক)']['students'], $class['দ্বিতীয়']['students']]);
        $this->assertSame(240000, $class['পঞ্চম (ক)']['taken']);

        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->by('student', group: $this->two);
            $this->by('class');

            return tap(count(DB::getQueryLog()), fn () => DB::disableQueryLog());
        };
        $few = $count();

        foreach (range(20, 27) as $roll) {
            $this->admit($this->two, 'নমুনা '.$roll, $roll);
        }

        Charges::openMonth($this->school, 'school', '2027-01-01', $this->eduUserId());
        $this->assertSame($few, $count());
    }

    public function test_page_paper_and_excel_with_names_only_for_who_may_see_them(): void
    {
        $this->fill();
        $five = (string) $this->five->getKey();
        $this->complete($this->get($this->to()))->assertSee('পঞ্চম (ক)')->assertSee('৳২,৪০০.০০')->assertSee('পরীক্ষার ফি')->assertDontSee('ভর্তি ফি')->assertDontSee('রাফি')->assertSee('by=student', false)->assertSee('দান এসেছে')->assertSee('খরচ (বেতন ছাড়া)');

        foreach (['month', 'kind', 'student'] as $by) {
            $this->complete($this->get($this->to(['by' => $by, 'group' => $five, 'period' => 'custom', 'from' => '০১/১২/২০২৬', 'to' => '১২/০১/২০২৭'])));
        }

        $this->get($this->to(['by' => 'student', 'group' => $five]))->assertSee('রোল ১২ · নমুনা রাফি');
        $this->get($this->to(['by' => 'student', 'group' => $five, 'export' => 'pdf']))->assertOk()->assertSee('নমুনা রাফি');
        $this->get($this->to(['export' => 'xlsx']))->assertOk();
        $this->assertSame(0, DB::table('audit_logs')->whereRaw("(coalesce(summary, '') || coalesce(meta::text, '')) ~ 'রাফি|মিতু|২,৪০০'")->count());
        $this->withSession(['locale' => 'en']);
        app()->setLocale('en');
        $this->complete($this->get($this->to()));

        // Without the students or their fees: classes, no names; the donations are for who may see donations.
        $this->asEduStaff('manager', ['education.school.student.view', 'education.school.gift.view', 'education.school.cost.view', 'education.school.pay.view']);
        app()->setLocale('bn');
        $page = $this->complete($this->get($this->to(['by' => 'student', 'group' => $five])))->assertDontSee('রাফি');
        $this->get($this->to())->assertDontSee('by=student', false);
        $this->assertSame(['class', []], [$page->viewData('by'), $page->viewData('aside')]);
        $this->get($this->to(['by' => 'student', 'group' => $five, 'export' => 'pdf']))->assertDontSee('রাফি');
        $this->asEduStaff('data_entry');
        $this->get($this->to())->assertForbidden();
    }

    public function test_a_coaching_centre_has_its_own_report_and_card_and_sees_nothing_of_the_school(): void
    {
        $this->fill();
        $five = (string) $this->five->getKey();
        $this->openHouse('coaching');
        $this->complete($this->get($this->to(['by' => 'student', 'group' => $five])))->assertDontSee('রাফি');
        $batch = $this->group('SSC ২০২৭ গণিত');
        $child = $this->admit($batch, 'নমুনা আলিফ');
        $this->feeHead('monthly', 800);
        Charges::openMonth($this->coaching, 'coaching', '2027-01-01', $this->eduUserId());
        $this->pay($child, 300);
        $this->complete($this->get($this->to()))->assertSee('SSC ২০২৭ গণিত')->assertSee('ব্যাচ ধরে আয় ও বাকি')->assertSee('৳৩০০.০০')->assertDontSee('দান এসেছে');
        $this->assertSame([800, 300, 500], array_map(fn (string $k) => intdiv($this->by('class')['SSC ২০২৭ গণিত'][$k], 100), ['asked', 'taken', 'owed']));

        $period = ReportPeriod::make('this_month');
        $rows = array_column((new CoachingFeesCard)->card($this->coaching, $this->coachingOwner, $period, true)['rows'], 'amount');
        $this->assertSame(['৳৩০০.০০', '৳৫০০.০০'], array_slice($rows, 0, 2));
        $this->assertSame('৳২,৪০০.০০', (new SchoolFeesCard)->card($this->school, $this->schoolOwner, $period, true)['rows'][0]['amount']);
        $this->assertSame([], array_values(array_filter(ReportRegistry::errors(), fn (string $e) => str_contains($e, '.fees'))));
    }
}
