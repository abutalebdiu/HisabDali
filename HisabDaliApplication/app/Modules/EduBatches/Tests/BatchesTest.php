<?php

namespace App\Modules\EduBatches\Tests;

use App\Modules\EduBatches\Models\EduBatch;
use App\Modules\EduBatches\Models\EduTeacher;
use App\Modules\EduBatches\Support\BatchDues;
use App\Modules\EduBatches\Support\Batches;
use App\Modules\EduBatches\Support\Lessons;
use App\Modules\EduBatches\Support\Teachers;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduFees\Support\Heads;
use App\Modules\EduStudents\Support\Groups;
use App\Modules\Parties\Models\Party;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M74.01 Batches with their group and operation; teachers without a role. Added by hand (batch 43). */
class BatchesTest extends TestCase
{
    use BatchSetup;
    use RefreshDatabase;

    public function test_a_batch_is_a_group_and_an_operation(): void
    {
        $key = (string) Str::uuid();
        $a = $this->batch('Batch A', ['form_key' => $key, 'seats' => 30]);
        $this->assertSame($a->id, $this->batch('Batch A', ['form_key' => $key])->id);
        $this->assertSame([EduBatch::RUNNING, 'active', 'coaching_batch', 30, 'open'], [$a->state, $a->operation->fresh()->status, $a->operation->operation_type, $a->group->seats, $a->group->state]);
        $this->assertStringStartsWith('CY', $a->operation->code);
        $this->assertSame($a->operation_id, $a->group->operation_id);
        $this->assertSame('same_group', $this->refusal(fn () => $this->batch('batch a')));
        $this->assertSame('ends_before', $this->refusal(fn () => $this->batch('Batch X', ['ends_on' => '2027-01-01'])));
        $this->assertSame(1, DB::table('operations')->where('operation_type', 'coaching_batch')->count());

        // Ahead: planned, begins by itself on its day.
        $b = $this->batch('Batch B', ['starts_on' => '2027-01-20']);
        $this->assertSame(EduBatch::PLANNED, $b->state);
        $this->assertSame(0, Batches::startDue());
        $this->assertSame(1, Batches::startDue('2027-01-20'));
        $this->assertSame(EduBatch::RUNNING, $b->fresh()->state);
    }

    public function test_changing_a_batch_changes_its_group_operation_and_lessons(): void
    {
        $a = $this->batch();
        $s = $this->lesson($a);
        Batches::change($a, ['name' => 'Batch Z', 'subject' => 'Physics', 'starts_on' => '2027-01-01', 'ends_on' => '2027-06-30', 'seats' => 12]);
        $a = Batches::find($this->coaching, $a->id);
        $this->assertSame(['Batch Z', 'Physics', 12, 'Batch Z', 'Batch Z', '2027-06-30'], [$a->name(), $a->subject, $a->group->seats, $s->fresh()->title, $a->operation->title, $a->operation->planned_end_on->toDateString()]);
        $this->assertSame('start_ahead', $this->refusal(fn () => Batches::change($a, ['name' => 'Batch Z', 'starts_on' => '2027-02-01'])));
        $this->assertSame('start_after', $this->refusal(fn () => Batches::change($a, ['name' => 'Batch Z', 'starts_on' => '2027-01-05'])));
    }

    public function test_a_planned_batch_is_put_off_with_its_lessons(): void
    {
        $a = $this->batch(more: ['starts_on' => '2027-02-01']);
        $s = $this->lesson($a, more: ['starts_on' => '2027-02-01']);
        // Admitted weeks before the batch begins.
        $this->admit($a->group, 'Student One', on: '2027-01-12');
        Batches::change($a, ['name' => 'Batch A', 'starts_on' => '2027-02-10']);
        $this->assertSame(['2027-02-10', []], [$s->fresh()->starts_on->toDateString(), $this->dayList('2027-02-08')]);
        $this->assertSame(['17:00 Batch A'], $this->dayList('2027-02-10'));
        Batches::change(Batches::start($a), ['name' => 'Batch A', 'starts_on' => '2027-01-05']);
        $this->assertSame('2027-01-05', $a->fresh()->starts_on->toDateString());
    }

    public function test_a_batch_with_students_is_ended_and_not_called_off(): void
    {
        $a = $this->batch();
        $this->lesson($a);
        [$one, $two] = [$this->admit($a->group, 'Student One', 1), $this->admit([$a->group, $this->batch('Batch B')->group], 'Student Two')];

        $this->assertSame('used', $this->refusal(fn () => Batches::cancel($a, 'Nobody came')));
        $this->assertSame('future', $this->refusal(fn () => Batches::finish($a, '2027-01-13', true)));
        $this->assertSame('before_start', $this->refusal(fn () => Batches::finish($a, '2027-01-01', true)));
        $this->assertSame('students_left', $this->refusal(fn () => Batches::finish($a, '2027-01-11')));
        $a = Batches::finish($a, '2027-01-11', true);

        $this->assertSame([EduBatch::FINISHED, 'completed', 'closed', '2027-01-11'], [$a->state, $a->operation->fresh()->status, $a->group->state, $a->closed_on->toDateString()]);
        $this->assertSame(['2027-01-11'], DB::table('edu_enrolments')->where('group_id', $a->group_id)->distinct()->pluck('until_on')->all());
        $this->assertTrue($one->fresh()->isHere());
        $this->assertSame(1, Groups::sizes($this->coaching, 'coaching')[(string) $two->current()->first()->group_id]);
        $this->assertSame(['17:00 Batch A'], $this->dayList('2027-01-11'));
        $this->assertSame([], $this->dayList('2027-01-13'));
        $this->assertSame('closed', $this->refusal(fn () => $this->lesson($a)));
        $this->assertSame('reason', $this->refusal(fn () => Batches::reopen($a, 'x', true, $this->eduUserId())));

        // Ended too early: the lessons and who was there on the last day go on.
        $a = Batches::reopen($a, 'Ended by mistake', true, $this->eduUserId());
        $this->assertSame([EduBatch::RUNNING, 'active', 'open'], [$a->state, $a->operation->fresh()->status, $a->group->state]);
        $this->assertSame(['17:00 Batch A'], $this->dayList('2027-01-13'));
        $rows = DB::table('edu_enrolments')->where('group_id', $a->group_id)->whereNull('until_on')->orderBy('roll')->get();
        $this->assertSame(['2027-01-12', '2027-01-12'], $rows->pluck('from_on')->all());
        $this->assertSame([1, null], $rows->pluck('roll')->all());
    }

    public function test_a_batch_nobody_came_to_is_called_off_and_can_come_back(): void
    {
        foreach (['2027-01-02', '2027-02-01'] as $i => $start) {
            $a = $this->batch('Batch '.$i, ['starts_on' => $start]);
            $this->lesson($a, more: ['starts_on' => $start]);
            $a = Batches::cancel($a, 'Nobody came');
            $this->assertSame([EduBatch::CANCELLED, 'cancelled', 'closed'], [$a->state, $a->operation->fresh()->status, $a->group->state]);
            $this->assertSame([], $this->dayList('2027-02-03'));
            $a = Batches::reopen($a, 'Some asked again', false, $this->eduUserId());
            $this->assertSame([EduBatch::PLANNED, 'planned', 'open'], [$a->state, $a->operation->fresh()->status, $a->group->state]);
            $this->assertCount(1, $this->dayList('2027-02-03'));
            Batches::cancel($a, 'Nobody came');
        }
    }

    public function test_the_fee_of_a_batch_is_asked_from_the_month_it_begins_and_shown_on_its_page(): void
    {
        [$a, $b] = [$this->batch(more: ['starts_on' => '2027-02-10']), $this->batch('Batch B')];
        $this->admit([$a->group, $b->group], 'Student One', on: '2027-01-12');
        Heads::save($this->coaching, 'coaching', null, ['name' => 'Monthly', 'kind' => 'monthly', 'for_all' => true], ['' => 50000, (string) $a->group_id => 80000], '2027-01-01', $this->eduUserId());
        $by = fn ($batch) => array_intersect_key(BatchDues::of($this->coaching, $batch), ['asked' => 1, 'owed' => 1]);

        Charges::openMonth($this->coaching, 'coaching', '2027-01-01', $this->eduUserId());
        $this->assertSame([['asked' => 0, 'owed' => 0], ['asked' => 50000, 'owed' => 50000]], [$by($a), $by($b)]);
        Charges::openMonth($this->coaching, 'coaching', '2027-02-01', $this->eduUserId());
        $this->assertSame([['asked' => 80000, 'owed' => 80000], ['asked' => 100000, 'owed' => 100000]], [$by($a), $by($b)]);

        $page = route('panel.coaching_batches.show', $b);
        $this->get($page)->assertOk()->assertSee('৳১,০০০.০০');
        $this->asEduStaff('data_entry', only: ['education.coaching.batch.view', 'education.coaching.student.view']);
        $this->get($page)->assertOk()->assertSee('Student One')->assertDontSee('৳১,০০০.০০');
    }

    public function test_a_teacher_is_a_party_without_a_role(): void
    {
        $known = $this->guardian('Known Person', '+8801711009999');
        $t = Teachers::add($this->coaching, ['name' => 'Teacher One', 'mobile' => '+8801711008888', 'subject' => 'Physics'], $this->eduUserId());
        $this->assertSame(0, DB::table('party_roles')->where('party_id', $t->party_id)->count());
        $this->assertSame('teacher_there', $this->refusal(fn () => $this->teacher('teacher  one')));
        $this->assertSame('mobile_taken', $this->refusal(fn () => Teachers::add($this->coaching, ['name' => 'Someone', 'mobile' => '+8801711009999'], $this->eduUserId())));
        $same = Teachers::add($this->coaching, ['name' => 'Someone', 'mobile' => '+8801711009999'], $this->eduUserId(), true);
        $this->assertSame([$known->id, 'Known Person'], [$same->party_id, $same->name()]);
        $this->assertSame('mobile_other', $this->refusal(fn () => Teachers::change($t, ['name' => 'Teacher One', 'mobile' => '+8801711009999'])));
        Teachers::change($t, ['name' => 'Teacher First', 'mobile' => null, 'subject' => 'Chemistry']);
        $this->assertSame('Teacher First', Party::query()->withoutGlobalScopes()->find($t->party_id)->name);
        $this->assertSame(EduTeacher::LEFT, Teachers::here($t, false)->state);
        $this->assertArrayNotHasKey($t->party_id, Teachers::options($this->coaching));
        $this->assertArrayHasKey($t->party_id, Teachers::options($this->coaching, $t->party_id));
        // Without HR no employee is offered, and an id made up is refused.
        $this->assertSame([], Teachers::employees($this->coaching));
        $this->assertSame('person', $this->refusal(fn () => Teachers::add($this->coaching, ['party_id' => $known->id], $this->eduUserId())));
    }

    public function test_with_hr_an_employee_can_be_chosen(): void
    {
        \App\Models\BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $this->coaching->id, 'module' => 'M79'], ['enabled' => true]);
        \App\Modules\ModuleRegistry\Support\ModuleCatalog::flush();
        $party = new Party(['name' => 'Employee One']);
        $party->forceFill(['business_id' => $this->coaching->id])->save();
        $party->roles()->create(['role_key' => 'worker']);
        $b = $this->coaching->fresh();
        $this->assertSame([(string) $party->id => 'Employee One'], Teachers::employees($b));
        $this->assertSame('Employee One', Teachers::add($b, ['party_id' => $party->id], $this->eduUserId())->name());
        $this->assertSame([], Teachers::employees($b));
    }

    public function test_words_go_when_the_owner_deletes_the_account(): void
    {
        $a = $this->batch();
        $s = $this->lesson($a);
        Lessons::off($s, '2027-01-13', 'A private word');
        Lessons::closeDay($this->coaching, '2027-01-14', 'A private word', null);
        Batches::forget($this->eduUserId());
        $this->assertArrayHasKey('off', Lessons::more($s->fresh()));
        DB::table('businesses')->where('id', $this->coaching->id)->update(['status' => 'closed']);
        Batches::forget($this->eduUserId());
        $this->assertSame([['from', 'room', 'until'], 0], [collect(Lessons::more($s->fresh()))->keys()->sort()->values()->all(), DB::table('edu_days_off')->count()]);
    }

    public function test_the_change_log_names_the_batch_and_no_student(): void
    {
        $a = $this->batch();
        $this->admit($a->group, 'Secret Child');
        $this->lesson($a);
        Batches::finish($a, '2027-01-11', true);
        $log = DB::table('audit_logs')->where('business_id', $this->coaching->id)->get()->toJson();
        $this->assertStringContainsString('education.coaching.batch.finished', $log);
        $this->assertStringNotContainsString('Secret Child', $log);
        $this->assertSame([], Lessons::rooms($this->school));
    }
}
