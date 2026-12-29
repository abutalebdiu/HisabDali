<?php

namespace App\Modules\EduTutor\Tests;

use App\Models\AuditLog;
use App\Models\Voucher;
use App\Modules\EduBatches\Models\EduBatch;
use App\Modules\EduBatches\Support\Lessons;
use App\Modules\EduFees\Models\EduReceipt;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Tests\PageWalk;
use App\Modules\EduTutor\Support\Tuitions;
use App\Modules\FlatCharges\Support\Rates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M75.01, M75.02 The pages of a private tutor as he uses them: one form, one press for the money, who sees what, words of his own. Added by hand (batch 44). */
class TutorPagesTest extends TestCase
{
    use PageWalk;
    use RefreshDatabase;
    use TutorSetup;

    private const OWN = '#^/panel/tutor_#';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTutor();
    }

    public function test_one_form_with_bangla_digits_writes_everything_and_twice_is_once(): void
    {
        $form = $this->form(['guardian_mobile' => '০১৭১২০০২৯৯৯', 'first_sum' => '১,৫০০']);
        $this->get(route('panel.tutor_tuitions.create'))->assertOk()->assertDontSee('checked name="consent_sms"', false);
        $this->post(route('panel.tutor_tuitions.store'), $form)->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('panel.tutor_tuitions.store'), $form)->assertSessionHasNoErrors();
        $place = EduBatch::query()->sole();
        $this->assertSame('+8801712002999', $this->student()->party->mobile);
        $this->assertSame(['2027-01' => 1500], $this->asked($this->student()));
        $this->assertSame('17:00', Lessons::more(Lessons::of($place)->sole())['from']);
        $page = $this->get(route('panel.tutor_tuitions.show', $place))->assertOk()->assertSee('নমুনা রাফি')->assertSee('৳২,০০০.০০')->assertSee('বেতন ৫ তারিখে, আগের মাসের');
        $this->assertStringNotContainsString('+8801712002999', (string) $page->getContent());
    }

    public function test_a_refused_form_keeps_what_was_typed_and_seals_names(): void
    {
        $this->place(['guardian_mobile' => '+8801712002999', 'guardian_name' => 'নমুনা করিম']);
        $form = $this->form(['name' => 'নমুনা মিতু', 'place' => 'নবম শ্রেণি', 'from' => '18:00', 'until' => '19:00']);
        $this->from(route('panel.tutor_tuitions.create'))->post(route('panel.tutor_tuitions.store'), $form)->assertRedirect(route('panel.tutor_tuitions.create'));
        $this->assertStringNotContainsString('মিতু', (string) json_encode(session()->all(), JSON_UNESCAPED_UNICODE));
        $this->get(route('panel.tutor_tuitions.create'))->assertOk()->assertSee('নমুনা মিতু')->assertSee('পড়ানোর কথা (শনি, সোম')->assertSee('name="busy"', false);
        // The mobile is that of somebody else written here: asked beside the guardian, not beside the time.
        $this->from(route('panel.tutor_tuitions.create'))->post(route('panel.tutor_tuitions.store'), $form + ['busy' => '1'])->assertSessionHasErrors('same');
        $this->get(route('panel.tutor_tuitions.create'))->assertSee('name="same"', false);
        $this->post(route('panel.tutor_tuitions.store'), $form + ['busy' => '1', 'same' => '1'])->assertSessionHasNoErrors();
        $this->assertSame($this->student(1)->party_id, $this->student(2)->party_id);
    }

    public function test_one_press_takes_the_whole_sum(): void
    {
        $this->clock('2027-02-06 19:00');
        $this->place();
        $guardian = $this->student()->party;
        $page = $this->get(route('panel.tutor_fees.index'))->assertOk()->assertSee('৳২,০০০ নিলাম')->assertSee('আপনার সন্তানের পড়ার বেতন '.Rates::month('2027-01').', ২,০০০ টাকা। সুবিধামতো দেবেন।');
        $row = $page->viewData('now')->sole();
        // The next month is not due yet and is not taken with it.
        $this->assertSame([200000, 1], [$row->sum, count($row->sums)]);
        $form = ['form_key' => $row->key, 'account_id' => $page->viewData('account'), 'day' => '2027-02-06', 'sums' => array_map(fn (int $p) => $p / 100, $row->sums)];
        $this->post(route('panel.tutor_fees.take.store', $guardian), $form)->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('panel.tutor_fees.take.store', $guardian), $form)->assertSessionHasNoErrors();
        $receipt = EduReceipt::query()->sole();
        $this->assertSame([200000, 'tutor_fee', Voucher::POSTED], [$receipt->amount_paisa, $receipt->voucher->voucher_type, $receipt->voucher->status]);
        $this->get(route('panel.tutor_fees.receipt', $receipt))->assertOk()->assertSee('বেতনের রসিদ')->assertDontSee('অফিস');
        $this->get(route('panel.tutor_fees.receipt.print', $receipt))->assertOk()->assertSee('শিক্ষকের কপি');
        $after = $this->get(route('panel.tutor_fees.index'))->assertOk();
        $this->assertSame([0, 1], [$after->viewData('now')->count(), $after->viewData('soon')->count()]);
        // Less than the whole goes over the usual page.
        $this->post(route('panel.tutor_fees.take.store', $guardian), ['form_key' => (string) Str::uuid(), 'total' => '৫০০', 'account_id' => $form['account_id'], 'day' => '2027-02-06'])->assertSessionHasNoErrors();
        $this->assertSame(2, EduReceipt::query()->count());
        // Taken back with a reason: owed again.
        $this->post(route('panel.tutor_fees.receipt.undo', $receipt), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('panel.tutor_fees.receipt.undo', $receipt), ['reason' => 'wrong_sum'])->assertSessionHasNoErrors();
        $this->assertSame(200000, $this->get(route('panel.tutor_fees.index'))->viewData('now')->sole()->sum);
        $this->assertStringNotContainsString('২০০০', (string) json_encode(AuditLog::query()->withoutGlobalScopes()->pluck('summary'), JSON_UNESCAPED_UNICODE));
    }

    public function test_the_steps_on_the_page_of_a_place(): void
    {
        $place = $this->place();
        $to = fn (string $page, mixed $with = null) => route('panel.tutor_tuitions.'.$page, $with ?? $place);
        $this->post($to('student.save'), ['form_key' => (string) Str::uuid(), 'name' => 'নমুনা মিতু', 'relation' => 'self', 'adult' => '1', 'guardian_mobile' => '', 'on' => '২০২৭-০১-১০', 'fee' => '১৮০০', 'first_month' => '2027-01', 'first_sum' => '০', 'consent_how' => 'present'])->assertSessionHasNoErrors();
        $this->assertSame([], $this->asked($this->student(2)));
        $this->post($to('fee.save'), ['fee' => '২৫০০', 'month' => '2027-01', 'own' => [(string) $this->student(2)->getKey() => '১৮০০', (string) $this->student(1)->getKey() => '']])->assertSessionHasNoErrors();
        $this->assertSame(['2027-01' => 2500], $this->asked($this->student(1)));
        $this->post($to('fee.save'), ['fee' => '২৫০০', 'month' => '2025-01'])->assertSessionHasErrors('month');
        $this->put($to('update'), ['place' => 'সপ্তম', 'due_day' => '২৯', 'pays' => 'ahead'])->assertSessionHasErrors('due_day');
        $this->put($to('update'), ['place' => 'সপ্তম', 'due_day' => '১০', 'pays' => 'ahead', 'remind' => '1'])->assertSessionHasNoErrors();
        $this->post($to('times.store'), ['weekdays' => ['fri'], 'from' => '০৯:০০', 'until' => '১০:০০', 'starts_on' => '2027-01-12'])->assertSessionHasNoErrors();
        $extra = Lessons::of($place)->first(fn ($s) => Lessons::weekdays($s) === ['fri']);
        $this->put($to('times.update', $extra), ['weekdays' => ['fri'], 'from' => '10:00', 'until' => '11:00', 'starts_on' => '2027-01-15'])->assertSessionHasNoErrors();
        $extra = Lessons::of($place, '2027-01-15')->first(fn ($s) => Lessons::weekdays($s) === ['fri']);
        $this->post($to('times.stop', $extra), ['last' => '2027-01-12'])->assertSessionHasNoErrors();
        $this->assertCount(1, Lessons::of($place, '2027-01-15'));
        $this->post($to('pause'), ['month' => '2027-02'])->assertSessionHasNoErrors();
        $this->get($to('show'))->assertOk()->assertSee('name="back"', false);
        $this->post($to('pause'), ['month' => '2027-02', 'back' => '1'])->assertSessionHasNoErrors();
        $this->post($to('end'), ['day' => '২০২৭-০১-১২'])->assertSessionHasNoErrors();
        $this->get(route('panel.tutor_tuitions.index', ['over' => 1]))->assertOk()->assertSee('সপ্তম');
        $this->get($to('edit'))->assertNotFound();
        $this->post($to('go_on'))->assertSessionHasNoErrors();
        $this->assertSame(EduBatch::RUNNING, $place->fresh()->state);
    }

    public function test_a_new_student_leads_to_the_form_of_a_place(): void
    {
        $place = $this->place();
        $this->get(route('panel.tutor_students.create'))->assertRedirect(route('panel.tutor_tuitions.create'));
        $guardian = (string) $this->student()->party_id;
        $this->get(route('panel.tutor_students.create', ['group' => $place->group_id, 'guardian' => $guardian]))->assertRedirect(route('panel.tutor_tuitions.student', [$place, 'guardian' => $guardian]));
        $this->get(route('panel.tutor_tuitions.student', [$place, 'guardian' => $guardian]))->assertOk()->assertSee('name="party_id"', false);
        $this->post(route('panel.tutor_students.store'), $this->form(['groups' => [(string) $place->group_id]]))->assertNotFound();
        $this->assertSame(1, EduStudent::query()->count());
    }

    public function test_who_may_not_see_sums_names_or_forms(): void
    {
        $place = $this->place();
        $this->asHelper(['core.dashboard.view', 'education.tutor.student.view', 'education.tutor.lesson.view']);
        $this->get(route('panel.tutor_tuitions.show', $place))->assertOk()->assertSee('নমুনা রাফি')->assertDontSee('২,০০০')->assertDontSee(route('panel.tutor_tuitions.end', $place));
        $this->get(route('panel.tutor_tuitions.index'))->assertOk()->assertDontSee('২,০০০');
        $this->get(route('panel.tutor_tuitions.create'))->assertForbidden();
        $this->post(route('panel.tutor_tuitions.end', $place), ['day' => '2027-01-12'])->assertForbidden();
        $this->get(route('panel.tutor_fees.index'))->assertForbidden();

        $this->asOwner();
        $this->asHelper(['core.dashboard.view', 'education.tutor.fee.view']);
        $this->clock('2027-02-06 10:00');
        $this->get(route('panel.tutor_fees.index'))->assertOk()->assertSee('ছাত্র নং ১')->assertDontSee('নমুনা রাফি')->assertDontSee('নমুনা অভিভাবক')->assertDontSee('নিলাম');
        $this->get(route('panel.tutor_tuitions.index'))->assertForbidden();

        // Another tutor finds nothing of this one.
        $this->signInOwner('tutor');
        $this->get(route('panel.tutor_tuitions.show', $place))->assertNotFound();
    }

    public function test_every_page_and_form_in_both_languages(): void
    {
        $place = $this->place();
        Tuitions::addStudent($place, ['fee' => 150000] + $this->person('নমুনা মিতু'), (string) $this->owner->getKey());
        $this->clock('2027-02-06 10:00');
        $starts = array_map(fn (string $r) => route($r), ['panel.home', 'panel.tutor_tuitions.index', 'panel.tutor_students.index', 'panel.tutor_fees.index', 'panel.tutor_fees.dues', 'panel.tutor_messages.index', 'panel.tutor_report.index', 'panel.reports.index']);
        $names = ['নমুনা রাফি', 'নমুনা মিতু', 'নমুনা অভিভাবক 3000', 'নমুনা অভিভাবক 3001', 'সপ্তম শ্রেণি, গণিত', 'মাসিক বেতন', (string) $this->tutor->name, (string) $this->owner->name];

        foreach (['bn', 'en'] as $locale) {
            // SMS, words to copy and papers are in the language of the papers.
            $this->tutor->forceFill(['settings' => ['document_language' => $locale] + (array) $this->tutor->fresh()->settings])->save();
            $walk = $this->walkPages($starts, self::OWN, $locale, $names, 260);
            $this->assertSame([], $walk['faults']);
            $this->assertGreaterThan(20, $walk['pages']);
        }
    }

    public function test_odd_values_break_no_form(): void
    {
        $place = $this->place();
        $student = $this->student();
        $this->clock('2027-02-06 10:00');
        $this->assertSame([], $this->sendOddForms(array_map(fn (array $r) => route('panel.tutor_'.$r[0], $r[1] ?? []), [
            ['tuitions.create'], ['tuitions.student', $place], ['tuitions.edit', $place], ['tuitions.fee', $place], ['tuitions.times.create', $place], ['tuitions.times.edit', Lessons::of($place)->sole()], ['fees.index'], ['fees.take', $student->party_id], ['fees.student', $student], ['messages.index'], ['tuitions.show', $place],
        ])));
    }
}
