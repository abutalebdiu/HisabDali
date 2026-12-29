<?php

namespace App\Modules\EduStudents\Tests;

use App\Modules\EduStudents\Models\EduEnrolment;
use App\Modules\EduStudents\Models\EduGroup;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\Consents;
use App\Modules\EduStudents\Support\Groups;
use App\Modules\EduStudents\Support\Students;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M73.01, M74.02 The pages: classes, admission, one student, many at once, a class going up. Everything is invented. Added by hand (batch 43). */
class StudentPagesTest extends TestCase
{
    use EduSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEdu();
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function form(EduGroup $group, array $more = []): array
    {
        return $more + ['name' => 'নমুনা রাফি', 'group' => (string) $group->id, 'year' => '২০২৭', 'roll' => '১২', 'on' => '2027-01-12', 'relation' => 'father', 'guardian_name' => 'মো: করিম', 'guardian_mobile' => '০১৭১১-০০০৪৬১', 'consent_how' => 'paper', 'form_key' => (string) Str::uuid()];
    }

    public function test_classes_are_written_changed_and_closed(): void
    {
        $this->get(route('panel.school_classes.index'))->assertOk()->assertSee('শিশু থেকে দশম');
        $this->post(route('panel.school_classes.usual'))->assertRedirect(route('panel.school_classes.index'));
        $this->post(route('panel.school_classes.usual'));
        $this->assertSame(11, EduGroup::query()->count());
        $this->assertSame('পঞ্চম', Groups::open($this->school, 'school')[5]->label());
        $this->post(route('panel.school_classes.store'), ['name' => 'পঞ্চম', 'section' => 'ক', 'seats' => '৪০', 'sort' => '৬'])->assertSessionHasNoErrors();
        $five = EduGroup::query()->where('section', 'ক')->firstOrFail();
        $this->assertSame(['পঞ্চম (ক)', 40], [$five->label(), $five->seats]);
        $this->post(route('panel.school_classes.store'), ['name' => 'পঞ্চম', 'section' => 'ক'])->assertSessionHasErrors('name');
        $this->put(route('panel.school_classes.update', $five), ['name' => 'পঞ্চম', 'section' => 'খ', 'seats' => ''])->assertSessionHasNoErrors();
        $this->assertSame([null, 'খ'], [$five->refresh()->seats, $five->section]);
        $this->get(route('panel.school_classes.show', $five))->assertOk()->assertSee('পঞ্চম (খ)');
        $this->post(route('panel.school_classes.close', $five))->assertSessionHasNoErrors();
        $this->assertFalse($five->refresh()->isOpen());
        $this->post(route('panel.school_classes.open', $five))->assertSessionHasNoErrors();
        $this->assertTrue($five->refresh()->isOpen());
    }

    public function test_an_admission_with_bangla_digits_and_the_consent(): void
    {
        $five = $this->group('পঞ্চম', 'ক');
        $this->get(route('panel.school_students.create', ['group' => $five->id]))->assertOk()->assertSee('consent_sms', false)->assertDontSee('name="consent_sms" value="1" class="mt-0.5 h-5 w-5 rounded border-gray-300 text-emerald-600" checked', false);
        $this->post(route('panel.school_students.store'), $this->form($five, ['consent_how' => null]))->assertSessionHasErrors(['consent_how' => __('edu_students.errors.consent')]);
        $this->assertSame(0, EduStudent::query()->count());
        $this->post(route('panel.school_students.store'), $form = $this->form($five))->assertSessionHasNoErrors();
        $this->post(route('panel.school_students.store'), $form);
        $s = EduStudent::query()->with('party', 'current')->sole();
        $this->assertSame(['নমুনা রাফি', 'মোঃ করিম', '+8801711000461', 12, 2027], [$s->name, $s->party->name, $s->party->mobile, $s->current->first()->roll, $s->current->first()->year]);
        $this->assertFalse(Consents::sms($this->school, 'school', [(string) $s->id])[(string) $s->id]);
        $this->get(route('panel.school_students.show', $s))->assertOk()->assertSee('নমুনা রাফি')->assertSee('ক্লাস পঞ্চম (ক), রোল ১২')->assertSee('এখনও হ্যাঁ বলেননি');

        // The mobile is known under another name: a question, then the same person. The brother comes in from the page of the guardian too.
        $this->from(route('panel.school_students.create'))->post(route('panel.school_students.store'), $second = $this->form($five, ['name' => 'নমুনা মিতু', 'roll' => '১৩', 'guardian_name' => 'আব্দুল করিম']))->assertSessionHasErrors('same');
        $this->get(route('panel.school_students.create'))->assertOk()->assertSee('name="same"', false);
        $this->post(route('panel.school_students.store'), ['same' => '1'] + $second)->assertSessionHasNoErrors();
        $this->get(route('panel.school_students.create', ['guardian' => $s->party_id]))->assertOk()->assertSee('নমুনা মিতু');
        $this->post(route('panel.school_students.store'), $this->form($five, ['name' => 'নমুনা সামি', 'roll' => '', 'party_id' => (string) $s->party_id, 'guardian_name' => null, 'guardian_mobile' => null, 'consent_sms' => '1']))->assertSessionHasNoErrors();
        $this->assertCount(3, Students::of($s->party, 'school'));
        // A list where a form has one value.
        $this->post(route('panel.school_students.store'), $this->form($five, ['name' => ['x'], 'roll' => ['1'], 'guardian_name' => ['y'], 'group' => ['z']]))->assertSessionHasErrors(['name', 'group']);
        $this->get(route('panel.school_students.create'))->assertOk();
        $this->assertSame(3, EduStudent::query()->count());
    }

    public function test_the_list_and_the_search(): void
    {
        [$five, $six] = [$this->group('পঞ্চম'), $this->group('ষষ্ঠ')];
        $a = $this->admit($five, 'নমুনা রাফি', 12);
        $b = $this->admit($six, 'নমুনা মিতু', 3, sms: false);
        $gone = Students::leave($this->admit($six, 'নমুনা সামি', 4), '2027-01-10', 'moved', $this->eduUserId());
        $index = route('panel.school_students.index');
        $this->get($index)->assertOk()->assertSee('নমুনা রাফি')->assertSee('নমুনা মিতু')->assertDontSee('নমুনা সামি');
        $this->get($index.'?group='.$five->id)->assertSee('নমুনা রাফি')->assertDontSee('নমুনা মিতু');
        $this->get($index.'?view=sms')->assertSee('নমুনা মিতু')->assertDontSee('নমুনা রাফি');
        $this->get($index.'?view=left')->assertSee('নমুনা সামি')->assertDontSee('নমুনা রাফি');
        $this->get($index.'?view=none')->assertOk()->assertDontSee('নমুনা রাফি');
        $search = route('panel.school_students.search');
        $this->post($search, ['q' => 'রাফি'])->assertOk()->assertSee('ক্লাস পঞ্চম, রোল ১২')->assertDontSee('নমুনা মিতু');
        $this->post($search, ['q' => '১২'])->assertSee('নমুনা রাফি')->assertDontSee('নমুনা মিতু');
        $this->post($search, ['q' => substr((string) $b->party->mobile, -4)])->assertSee('নমুনা মিতু')->assertDontSee('নমুনা রাফি');
        $this->post($search, ['q' => 'সামি', 'left' => '1'])->assertSee('নমুনা সামি');
        $this->post($search, ['q' => ''])->assertRedirect($index);
        $this->assertTrue($gone->is(EduStudent::query()->whereNotNull('left_on')->sole()));

        // Fifty more children are no more queries.
        $count = function () use ($index): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get($index)->assertOk();

            return count(DB::getQueryLog());
        };
        $few = $count();
        foreach (range(1, 12) as $i) {
            $this->admit($five, 'নমুনা '.$i, 100 + $i);
        }
        $this->assertLessThanOrEqual($few + 1, $count());
        $this->assertNotNull($a);
    }

    public function test_the_steps_of_a_student(): void
    {
        [$five, $six] = [$this->group('পঞ্চম'), $this->group('ষষ্ঠ', seats: 1)];
        $s = $this->admit($five, roll: 1);
        $this->admit($six, 'নমুনা মিতু', 1);
        $go = fn (string $step) => route('panel.school_students.'.$step, $s);

        foreach (['move', 'leave', 'guardian', 'consents', 'edit'] as $page) {
            $this->get($go($page))->assertOk();
        }

        $this->put($go('update'), ['name' => 'নমুনা রাফিদ', 'relation' => 'mother', 'on' => '2027-01-02', 'year' => '২০২৭', 'rolls' => [(string) $five->id => '৫']])->assertSessionHasNoErrors();
        $this->assertSame(['নমুনা রাফিদ', 'mother', 5], [($s = $s->fresh())->name, $s->relation, $s->current->first()->roll]);
        $move = ['from' => (string) $five->id, 'group' => (string) $six->id, 'day' => '2027-01-12', 'roll' => '২'];
        $this->from($go('move'))->post($go('move.save'), $move)->assertSessionHasErrors('over');
        $this->get($go('move'))->assertSee('name="over"', false);
        $this->post($go('move.save'), $move + ['over' => '1'])->assertRedirect($go('show'));
        $this->assertSame('ক্লাস ষষ্ঠ, রোল ২', $s->fresh()->plain('bn'));
        $this->post($go('guardian.save'), ['relation' => 'guardian', 'guardian_name' => 'নমুনা চাচা', 'guardian_mobile' => '01711000777', 'consent_how' => 'present', 'consent_sms' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('নমুনা চাচা', $s->fresh()->party->name);
        $this->post($go('consents.save'), ['kind' => 'sms', 'given' => '0', 'how' => 'phone', 'day' => '2027-01-12'])->assertRedirect($go('consents'));
        $this->assertFalse(Consents::sms($this->school, 'school', [(string) $s->id])[(string) $s->id]);
        $this->post($go('leave.save'), ['day' => '2027-01-12', 'why' => 'moved'])->assertRedirect($go('show'));
        $this->get($go('show'))->assertOk()->assertSee('অন্য জায়গায় গেছে');
        $this->get($go('back'))->assertOk();
        $this->post($go('back.save'), ['how' => 'mistake'])->assertSessionHasNoErrors();
        $this->assertTrue($s->fresh()->isHere());
        // Taking back the consent to keep the data needs a second yes, and ends it.
        $end = ['kind' => 'data', 'given' => '0', 'how' => 'paper', 'day' => '2027-01-12'];
        $this->post($go('consents.save'), $end)->assertSessionHasErrors('sure');
        $this->post($go('consents.save'), $end + ['sure' => '1'])->assertRedirect($go('show'));
        $this->get($go('show'))->assertOk()->assertSee('প্রাক্তন ছাত্র নং ১')->assertDontSee('রাফিদ');
        $this->get($go('consents'))->assertOk();
    }

    public function test_a_coaching_centre_with_batches(): void
    {
        $this->openHouse('coaching');
        [$math, $english] = [$this->group('SSC গণিত'), $this->group('ইংরেজি')];
        $this->get(route('panel.coaching_students.create'))->assertOk()->assertSee('SSC গণিত');
        $this->post(route('panel.coaching_students.store'), ['name' => 'নমুনা তানিয়া', 'groups' => [(string) $math->id, (string) $english->id], 'rolls' => [(string) $math->id => '৪'], 'on' => '2027-01-12', 'relation' => 'self', 'adult' => '1', 'guardian_mobile' => '01711000888', 'consent_how' => 'paper', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $s = EduStudent::query()->sole();
        $this->assertCount(2, $s->current);
        $this->get(route('panel.coaching_students.show', $s))->assertOk()->assertSee('SSC গণিত, রোল ৪');
        $this->post(route('panel.coaching_students.part.save', $s), ['group' => (string) $english->id, 'day' => '2027-01-12'])->assertSessionHasNoErrors();
        $this->get(route('panel.coaching_students.join', $s))->assertOk();
        $this->post(route('panel.coaching_students.join.save', $s), ['group' => (string) $english->id, 'day' => '2027-01-12', 'roll' => '৭'])->assertSessionHasNoErrors();
        $this->assertCount(2, $s->fresh()->current);
        $this->get(route('panel.coaching_students.move', $s))->assertOk();
        $this->get('/panel/school_students')->assertRedirect();
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('panel.coaching_students.up'));
    }

    public function test_many_at_once_read_first_then_saved_once(): void
    {
        $five = $this->group('পঞ্চম');
        $known = $this->admit($five, 'নমুনা আগের', 1, $this->guardian('মোঃ পুরোনো'));
        $mobile = '0'.substr((string) $known->party->mobile, 4);
        $text = "১. রাফি হাসান, ২, মো: করিম, ০১৭১১-০০০৪৬১\nমিতু হাসান\t৩\tমোঃ করিম\t1711000461\nসামি, ২, মোঃ রহিম, 01711000462\nতানিয়া, ৫, অন্য নাম, {$mobile}\nনমুনা আগের, ৯, {$known->party->name}, {$mobile}\nজুঁই, ৬";
        $form = ['people' => $text, 'group' => (string) $five->id, 'year' => '২০২৭', 'on' => '2027-01-12', 'relation' => 'father', 'papers' => '1', 'sms' => '1', 'form_key' => (string) Str::uuid()];
        $this->get(route('panel.school_students.many'))->assertOk();
        $this->post(route('panel.school_students.many.store'), ['papers' => null] + $form)->assertSessionHasErrors('papers');
        $this->post(route('panel.school_students.many.store'), $form)->assertOk()->assertSee('২ জনকে')->assertSee('এই রোল আরেকজনের')->assertSee('আগে থেকেই ভর্তি')->assertSee('অভিভাবকের নাম নেই');
        $this->assertSame(1, EduStudent::query()->count());
        $this->post(route('panel.school_students.many.store'), $form + ['save' => '1'])->assertRedirect(route('panel.school_students.many', ['group' => $five->id]));
        // What is left comes back to be mended; until then it does not lie readable in the session.
        $this->assertStringNotContainsString('সামি', (string) json_encode(session()->all(), JSON_UNESCAPED_UNICODE));
        $this->get(route('panel.school_students.many', ['group' => $five->id]))->assertOk()->assertSee('সামি, ২, মোঃ রহিম');
        $this->post(route('panel.school_students.many.store'), $form + ['save' => '1']);
        $this->assertSame(3, EduStudent::query()->count());
        $rafi = EduStudent::query()->where('number', 2)->firstOrFail();
        $this->assertSame(['রাফি হাসান', 2, 2], [$rafi->name, $rafi->current->first()->roll, Students::of($rafi->party, 'school')->count()]);
        $this->assertTrue(Consents::sms($this->school, 'school', [(string) $rafi->id])[(string) $rafi->id]);
    }

    public function test_a_whole_class_goes_up_once(): void
    {
        [$five, $six] = [$this->group('পঞ্চম'), $this->group('ষষ্ঠ')];
        [$a, $b, $c] = [$this->admit($five, 'নমুনা এক', 1, on: '2026-01-01', more: ['year' => 2026]), $this->admit($five, 'নমুনা দুই', 2, on: '2026-01-01', more: ['year' => 2026]), $this->admit($five, 'নমুনা তিন', 3, on: '2026-01-01', more: ['year' => 2026])];
        $this->get(route('panel.school_students.up'))->assertOk()->assertSee('২০২৬');
        $this->get(route('panel.school_students.up', ['from' => $five->id, 'year' => 2026]))->assertOk()->assertSee('নমুনা দুই');
        $row = fn (EduStudent $s) => (string) EduEnrolment::query()->where('student_id', $s->id)->where('year', 2026)->value('id');
        $form = ['from' => (string) $five->id, 'year' => 2026, 'to' => (string) $six->id, 'new_year' => '২০২৭', 'day' => '2027-01-01', 'what' => [$row($a) => 'up', $row($b) => 'stay', $row($c) => 'up'], 'rolls' => [$row($a) => '১', $row($b) => '২', $row($c) => '১']];
        $this->post(route('panel.school_students.up.save'), $form + ['save' => '1'])->assertOk()->assertSee(__('edu_students.errors.up_rolls'));
        $form['rolls'][$row($c)] = '২';
        $this->post(route('panel.school_students.up.save'), $form)->assertOk()->assertSee('name="save"', false);
        $this->assertSame(3, EduEnrolment::query()->whereNull('until_on')->where('year', 2026)->count());
        $this->post(route('panel.school_students.up.save'), $form + ['save' => '1'])->assertRedirect(route('panel.school_students.up'));
        $this->assertSame(['ক্লাস ষষ্ঠ, রোল ১', 'ক্লাস পঞ্চম, রোল ২', 'ক্লাস ষষ্ঠ, রোল ২'], array_map(fn ($s) => $s->fresh()->plain('bn'), [$a, $b, $c]));
        $this->assertSame('2026-12-31', EduEnrolment::query()->findOrFail($row($a))->until_on->toDateString());
        // Pressed again: nobody of 2026 is left in the class.
        $this->post(route('panel.school_students.up.save'), $form + ['save' => '1'])->assertOk();
        $this->assertSame(6, EduEnrolment::query()->count());
        // The last class: finished.
        $this->post(route('panel.school_students.up.save'), ['from' => (string) $six->id, 'year' => 2027, 'to' => 'finished', 'new_year' => '2028', 'day' => '2027-01-12', 'save' => '1'])->assertRedirect();
        $this->assertSame(['finished', 'finished'], [$a->fresh()->left_why, $c->fresh()->left_why]);
    }

    public function test_paper_excel_and_the_paper_of_the_consent(): void
    {
        $five = $this->group('পঞ্চম');
        $s = $this->admit($five, 'নমুনা রাফি', 12);
        $mobile = strtr(substr((string) $s->party->mobile, 3), array_combine(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']));
        $print = fn (array $with = []) => route('panel.school_students.print', $with + ['group' => $five->id]);
        $this->get($print())->assertOk()->assertSee('নমুনা রাফি')->assertDontSee($mobile);
        $this->get($print(['mobiles' => 1]))->assertOk()->assertSee($mobile);
        $this->get($print(['export' => 'xlsx']))->assertOk();
        $this->get(route('panel.school_students.print'))->assertOk()->assertSee('নমুনা রাফি');
        $this->get(route('panel.school_students.consent'))->assertOk()->assertSee('২৪ মাস')->assertDontSee('খসড়া');
        $this->get(route('panel.school_students.consent', ['student' => $s->id]))->assertOk()->assertSee('নমুনা রাফি')->assertSee('ক্লাস পঞ্চম, রোল ১২');
        $this->get(route('panel.school_students.consent', ['group' => $five->id]))->assertOk()->assertSee('নমুনা রাফি');
        $this->get(route('panel.school_students.consents', $s))->assertSee('খসড়া');
    }
}
