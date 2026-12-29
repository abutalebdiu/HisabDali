<?php

namespace App\Modules\EduBatches\Tests;

use App\Models\Schedule;
use App\Modules\EduBatches\Models\EduBatch;
use App\Modules\EduBatches\Models\EduTeacher;
use App\Modules\EduBatches\Support\Batches;
use App\Modules\EduBatches\Support\Lessons;
use App\Modules\EduFees\Models\EduCharge;
use App\Modules\EduFees\Models\EduFeeHead;
use App\Modules\EduFees\Models\EduReceipt;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduFees\Support\MonthRun;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Tests\PageWalk;
use App\Modules\Ledger\Support\SystemAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M74.01, M74.02 A coaching centre from the first batch to the next one, through the pages only, days and times in Bangla digits too. Added by hand (batch 43). */
class CoachingWalkTest extends TestCase
{
    use BatchSetup;
    use PageWalk;
    use RefreshDatabase;

    private function clock(string $time): void
    {
        Carbon::setTestNow(Carbon::parse($time, 'Asia/Dhaka')->utc());
    }

    private function newBatch(string $name, string $starts, string $seats = '', string $ends = ''): EduBatch
    {
        $this->post(route('panel.coaching_batches.store'), ['form_key' => (string) Str::uuid(), 'name' => $name, 'subject' => 'গণিত', 'starts_on' => $starts, 'ends_on' => $ends, 'seats' => $seats])->assertSessionHasNoErrors()->assertRedirect();

        return EduBatch::query()->orderByDesc('created_at')->orderByDesc('id')->firstOrFail();
    }

    /** @param list<EduBatch> $batches @param array<string, mixed> $more */
    private function enter(array $batches, string $name, string $on, array $more = []): EduStudent
    {
        $ids = array_map(fn (EduBatch $b) => (string) $b->group_id, $batches);
        $this->post(route('panel.coaching_students.store'), $more + ['form_key' => (string) Str::uuid(), 'name' => $name, 'groups' => $ids, 'rolls' => array_fill_keys($ids, ''), 'on' => $on, 'relation' => 'mother', 'guardian_name' => 'অভিভাবক '.$name, 'guardian_mobile' => '', 'consent_how' => 'present'])->assertSessionHasNoErrors()->assertRedirect();

        return EduStudent::query()->orderByDesc('number')->firstOrFail();
    }

    private function owes(EduStudent $s): int
    {
        return intdiv(Charges::state($this->coaching, 'coaching', [(string) $s->getKey()])[(string) $s->getKey()]['owed'], 100);
    }

    public function test_from_a_planned_batch_to_the_next_one(): void
    {
        $this->clock('2027-01-20 10:00');
        $math = $this->newBatch('SSC গণিত', '২০২৭-০২-০১', '২', '২০২৭-০৬-৩০');
        $physics = $this->newBatch('SSC পদার্থ', '2027-01-10');
        $this->assertSame(['planned', 'running'], [$math->state, $physics->state]);
        $this->post(route('panel.coaching_fee_heads.store'), ['name' => 'মাসিক ফি', 'kind' => 'monthly', 'for_all' => '1', 'month' => '২০২৭-০১', 'all' => '১,০০০', 'sums' => [(string) $math->group_id => '১৫০০']])->assertSessionHasNoErrors();
        $this->post(route('panel.coaching_fee_heads.store'), ['name' => 'ভর্তি', 'kind' => 'admission', 'for_all' => '1', 'month' => '2027-01', 'all' => '২০০'])->assertSessionHasNoErrors();

        // Admitted before the batch begins: only the admission fee until February.
        $both = $this->enter([$math, $physics], 'নমুনা তানিয়া', '২০২৭-০১-২০');
        $one = $this->enter([$math], 'নমুনা রাকিব', '2027-01-20');
        $this->assertSame([200, 200], [$this->owes($both), $this->owes($one)]);
        // Full: asked, what was typed stays, taken after a yes.
        $form = ['form_key' => (string) Str::uuid(), 'name' => 'নমুনা সোহেল', 'groups' => [(string) $math->group_id], 'rolls' => [(string) $math->group_id => '৩'], 'on' => '2027-01-20', 'relation' => 'father', 'guardian_name' => 'নমুনা হাসান', 'guardian_mobile' => '০১৭১১০০৯৯৭৭', 'consent_how' => 'paper', 'consent_sms' => '1'];
        $this->from(route('panel.coaching_students.create'))->post(route('panel.coaching_students.store'), $form)->assertSessionHasErrors('over')->assertRedirect(route('panel.coaching_students.create'));
        $page = $this->get(route('panel.coaching_students.create'))->assertOk()->assertSee('নমুনা সোহেল')->assertSee('নমুনা হাসান')->assertSee('name="over"', false)->assertSee('value="'.$form['form_key'].'"', false);
        $this->assertMatchesRegularExpression('/value="'.$math->group_id.'"[^>]*checked/', (string) $page->getContent());
        $this->assertMatchesRegularExpression('/name="consent_sms"[^>]*checked/', (string) $page->getContent());
        $this->post(route('panel.coaching_students.store'), $form + ['over' => '1'])->assertSessionHasNoErrors();
        $this->post(route('panel.coaching_students.store'), $form + ['over' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(3, EduStudent::query()->count());

        // Teacher and times.
        $this->post(route('panel.coaching_teachers.store'), ['name' => 'নমুনা স্যার', 'mobile' => '০১৭১১০০৯৯৮৮', 'subject' => 'গণিত'])->assertSessionHasNoErrors();
        $teacher = EduTeacher::query()->sole();
        $lesson = ['weekdays' => ['sat', 'mon', 'wed'], 'from' => '১৭:০০', 'until' => '১৮:৩০', 'room' => 'রুম ১', 'teacher' => (string) $teacher->party_id, 'starts_on' => '২০২৭-০২-০১', 'ends_on' => ''];
        $this->post(route('panel.coaching_batches.lessons.store', $math), $lesson)->assertSessionHasNoErrors()->assertRedirect();
        $time = Schedule::query()->where('operation_id', $math->operation_id)->sole();
        $this->post(route('panel.coaching_batches.lessons.off', $time), ['what' => 'move', 'day' => '২০২৭-০২-০৩', 'why' => 'হল পরিষ্কার', 'new_day' => '২০২৭-০২-০৪', 'new_from' => '১৬:০০', 'new_until' => '১৭:০০', 'new_room' => ''])->assertSessionHasNoErrors();

        // February comes by itself: batch and fees, each once.
        $this->clock('2027-02-01 00:30');
        $this->assertSame([1, 0], [Batches::startDue(), Batches::startDue()]);
        $this->assertSame([1, 0], [MonthRun::run(), MonthRun::run()]);
        $this->assertSame([2700, 1700], [$this->owes($both), $this->owes($one)]);
        $this->clock('2027-02-04 09:00');
        $this->get(route('panel.coaching_batches.today', ['day' => '2027-02-04']))->assertOk()->assertSee('SSC গণিত');
        $this->assertSame(1, Lessons::on($this->coaching, '2027-02-04')->where('off', false)->count());
        $this->assertSame(0, Lessons::on($this->coaching, '2027-02-03')->where('off', false)->count());

        // One of two batches is left on the last day of February; March was set.
        $this->clock('2027-03-01 08:00');
        MonthRun::run();
        $this->assertSame(2700 + 2500, $this->owes($both));
        $this->post(route('panel.coaching_students.part.save', $both), ['group' => (string) $physics->group_id, 'day' => '২০২৭-০২-২৮'])->assertSessionHasNoErrors();
        $this->assertSame(2700 + 1500, $this->owes($both));

        // Money for the whole: a sum that is too much is refused and stays in the form.
        $till = (string) SystemAccounts::ensure($this->coaching, '1010')->getKey();
        $take = ['form_key' => (string) Str::uuid(), 'total' => '৪,২০১', 'ahead' => '0', 'account_id' => $till, 'day' => '২০২৭-০৩-০১'];
        $at = route('panel.coaching_fees.take', $both->party_id);
        $this->from($at)->post(route('panel.coaching_fees.take.store', $both->party_id), $take)->assertSessionHasErrors('total')->assertRedirect($at);
        $this->get($at)->assertOk()->assertSee('৪,২০১');
        $this->post(route('panel.coaching_fees.take.store', $both->party_id), ['total' => '৪২০০'] + $take)->assertSessionHasNoErrors();
        $this->assertSame(0, $this->owes($both));

        // Finished on the 30th of June, written down on the 2nd of July when July was set already.
        $this->clock('2027-07-01 00:20');
        MonthRun::run();
        $this->clock('2027-07-02 10:00');
        $before = $this->owes($one);
        $this->post(route('panel.coaching_batches.finish', $math), ['day' => '২০২৭-০৬-৩০'])->assertSessionHasErrors('same');
        $this->post(route('panel.coaching_batches.finish', $math), ['day' => '২০২৭-০৬-৩০', 'same' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('finished', $math->fresh()->state);
        $this->assertSame($before - 1500, $this->owes($one), 'July of a batch that ended in June is not asked');
        $this->assertSame(0, Lessons::on($this->coaching, '2027-07-05')->count());

        // The next one: students go on, the fee of admission is asked for the first time only.
        $next = $this->newBatch('HSC গণিত', '2027-07-03');
        $this->post(route('panel.coaching_students.join.save', $one), ['group' => (string) $next->group_id, 'day' => '২০২৭-০৭-০৩', 'roll' => '১'])->assertSessionHasNoErrors();
        $this->assertSame($before - 1500 + 1000, $this->owes($one->refresh()));
        $this->assertSame(1, EduCharge::query()->standing()->where('student_id', $one->id)->where('kind', 'admission')->count());
        $this->assertSame([1, 2], [EduReceipt::query()->count(), EduFeeHead::query()->count()]);
    }

    public function test_every_link_and_button_of_a_coaching_centre_in_both_languages(): void
    {
        [$a, $b] = [$this->batch('Batch A', ['seats' => 10, 'ends_on' => '2027-06-30']), $this->batch('Batch B', ['starts_on' => '2027-02-20'])];
        $over = $this->batch('Batch C');
        $teacher = $this->teacher();
        $time = $this->lesson($a, more: ['room' => 'Hall 1', 'teacher' => (string) $teacher->party_id]);
        Lessons::off($time, '2027-01-13', 'Hall is painted', null, false);
        Lessons::closeDay($this->coaching, '2027-01-14', 'Eid', $this->eduUserId());
        $both = $this->admit([$a->group, $b->group], 'Sample Tania', more: ['guardian_name' => 'Sample Mother', 'relation' => 'mother']);
        $gone = $this->admit($a->group, 'Sample Rakib', more: ['guardian_name' => 'Sample Father']);
        $this->post(route('panel.coaching_fee_heads.store'), ['name' => 'Monthly fee', 'kind' => 'monthly', 'for_all' => '1', 'month' => '2027-01', 'all' => '1000'])->assertSessionHasNoErrors();
        $this->post(route('panel.coaching_fees.month.open'), ['month' => '2027-01'])->assertSessionHasNoErrors();
        $this->post(route('panel.coaching_students.leave.save', $gone), ['day' => '2027-01-12', 'why' => 'other'])->assertSessionHasNoErrors();
        $this->post(route('panel.coaching_batches.finish', $over), ['day' => '2027-01-12'])->assertSessionHasNoErrors();
        $starts = array_map(fn (string $r) => route($r), ['panel.home', 'panel.coaching_students.index', 'panel.coaching_batches.index', 'panel.coaching_batches.week', 'panel.coaching_batches.today', 'panel.coaching_teachers.index', 'panel.coaching_fees.index', 'panel.coaching_fee_heads.index', 'panel.coaching_messages.index', 'panel.coaching_report.index', 'panel.coaching_days.index', 'panel.coaching_pay.index', 'panel.coaching_costs.index', 'panel.coaching_costs.create', 'panel.coaching_profit.index']);
        $names = [$this->coaching->name, $this->coachingOwner->name, 'Batch A', 'Batch B', 'Batch C', 'Mathematics', 'Teacher One', 'Hall is painted', 'Hall', 'Eid', 'Monthly fee', 'Sample Tania', 'Sample Rakib', 'Sample Mother', 'Sample Father'];
        $faults = [];

        foreach (['bn', 'en'] as $lang) {
            $this->coaching->forceFill(['settings' => ['document_language' => $lang] + (array) $this->coaching->fresh()->settings])->save();
            $walk = $this->walkPages($starts, '#^/panel/coaching_#', $lang, $names, 260);
            $this->assertGreaterThan(30, $walk['pages']);
            $faults[$lang] = $walk['faults'];
        }

        foreach (['data_entry', 'manager', 'viewer'] as $role) {
            $this->openHouse('coaching');
            $this->asEduStaff($role);
            $faults[$role] = array_values(array_filter($this->walkPages([route('panel.home')], '#^/panel(/coaching_|$)#', 'bn', most: 120)['faults'], fn (string $f) => ! str_contains($f, 'English on a Bangla') && ! str_contains($f, 'a field without') && ! str_contains($f, 'same id')));
        }

        $this->assertSame([], array_filter($faults));
    }

    public function test_odd_values_in_every_form_of_a_coaching_centre(): void
    {
        [$a, $ahead] = [$this->batch('ব্যাচ ক'), $this->batch('ব্যাচ খ', ['starts_on' => '2027-02-20'])];
        $teacher = $this->teacher('নমুনা স্যার');
        $time = $this->lesson($a);
        $one = $this->admit($a->group, 'নমুনা তানিয়া');
        $r = fn (string $name, mixed $with = []) => route('panel.'.$name, $with);
        $this->assertSame([], $this->sendOddForms([
            $r('coaching_batches.index'), $r('coaching_batches.create'), $r('coaching_batches.edit', $a), $r('coaching_batches.show', $a), $r('coaching_batches.show', $ahead), $r('coaching_batches.week'), $r('coaching_batches.today'),
            $r('coaching_batches.lessons.create', $a), $r('coaching_batches.lessons.edit', $time), $r('coaching_batches.lessons.day', $time), $r('coaching_teachers.index'), $r('coaching_teachers.create'), $r('coaching_teachers.edit', $teacher),
            $r('coaching_students.create'), $r('coaching_students.show', $one), $r('coaching_students.join', $one), $r('coaching_students.move', $one), $r('coaching_students.many'), $r('coaching_fee_heads.create'), $r('coaching_fees.ask'), $r('coaching_messages.index'), $r('coaching_report.index'), $r('coaching_students.leave', $one),
            $r('coaching_costs.index'), $r('coaching_costs.create', ['kind' => 'rent']), $r('coaching_costs.create', ['kind' => 'other']), $r('coaching_days.index'), $r('coaching_pay.index'), // batch 44
        ]));
    }

    public function test_many_batches_take_no_more_questions(): void
    {
        $add = function (int $from, int $n): void {
            for ($i = $from; $i < $from + $n; $i++) {
                $batch = $this->batch('ব্যাচ '.$i);
                $this->lesson($batch, from: sprintf('%02d:00', 6 + $i % 12), until: sprintf('%02d:50', 6 + $i % 12), more: ['room' => 'রুম '.$i, 'teacher' => (string) $this->teacher('স্যার '.$i)->party_id]);
                $this->admit($batch->group, 'নমুনা '.$i);
            }
        };
        $asks = function (string $url): int {
            \Illuminate\Support\Facades\DB::flushQueryLog();
            \Illuminate\Support\Facades\DB::enableQueryLog();
            $this->get($url)->assertOk();
            $n = count(\Illuminate\Support\Facades\DB::getQueryLog());
            \Illuminate\Support\Facades\DB::disableQueryLog();

            return $n;
        };
        $add(1, 3);
        $pages = array_map(fn (string $r) => route('panel.'.$r), ['batches' => 'coaching_batches.index', 'week' => 'coaching_batches.week', 'today' => 'coaching_batches.today', 'print' => 'coaching_batches.print', 'teachers' => 'coaching_teachers.index', 'students' => 'coaching_students.index', 'admit' => 'coaching_students.create', 'home' => 'home']);
        array_map($asks, $pages);
        $few = array_map($asks, $pages);
        $add(4, 20);
        $many = array_map($asks, $pages);
        $this->assertSame([], array_filter(array_map(fn (int $a, int $b) => $b > $a + 3 ? $a.' => '.$b : null, $few, $many)));
    }
}
