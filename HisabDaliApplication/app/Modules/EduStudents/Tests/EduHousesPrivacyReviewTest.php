<?php

namespace App\Modules\EduStudents\Tests;

use App\Models\Account;
use App\Models\BusinessModule;
use App\Modules\EduBatches\Support\Batches;
use App\Modules\EduBatches\Support\Lessons;
use App\Modules\EduBatches\Support\Teachers;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduFees\Support\Heads;
use App\Modules\EduFees\Support\Receipts;
use App\Modules\EduFees\Support\Terms;
use App\Modules\EduStudents\Models\EduGroup;
use App\Modules\EduStudents\Support\Groups;
use App\Modules\EduStudents\Support\Students;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Reports\Support\ModuleSwitch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M73, M74 Every address with an id, tried with the ids of the other house and of another business: nothing opens and nothing changes. Everything is invented. Privacy review of batch 43. */
class EduHousesPrivacyReviewTest extends TestCase
{
    use EduSetup;
    use RefreshDatabase;

    /** Both houses in one business, and a second business with both. @var array<string, array<string, string>> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEdu();

        foreach ([$this->school, $this->coaching] as $business) {
            BusinessBooks::setUp($business);

            foreach (['M73', 'M74', 'M41'] as $module) {
                BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->getKey(), 'module' => $module], ['enabled' => true]);
            }
        }

        ModuleCatalog::flush();
        ModuleSwitch::flush();
    }

    /** One of everything in a house of a business. @return array<string, string> */
    private function fill(string $where, string $house): array
    {
        $this->openHouse($where);
        [$b, $by] = [$this->eduBusiness($where), $this->eduUserId($where)];
        $more = [];

        if ($house === 'coaching') {
            $batch = Batches::create($b, ['form_key' => (string) Str::uuid(), 'name' => 'ব্যাচ '.$where, 'subject' => 'গণিত', 'starts_on' => '2027-01-02', 'ends_on' => null, 'seats' => null], $by);
            $teacher = Teachers::add($b, ['name' => 'শিক্ষক '.$where], $by);
            $lesson = Lessons::write($batch, ['weekdays' => ['sat'], 'from' => '17:00', 'until' => '18:00', 'room' => null, 'teacher' => null, 'starts_on' => '2027-01-02', 'ends_on' => null], $by);
            $group = EduGroup::query()->withoutGlobalScope('business')->findOrFail($batch->group_id);
            $more = ['batch' => (string) $batch->id, 'teacher' => (string) $teacher->id, 'lesson' => (string) $lesson->id];
        } else {
            $group = Groups::add($b, $house, ['name' => 'পঞ্চম'], $by);
        }

        $student = Students::admit($b, $house, ['name' => 'গোপন '.$where.$house, 'relation' => 'father', 'groups' => [(string) $group->id], 'on' => '2026-12-01', 'guardian_name' => 'বাবা '.$where.$house, 'guardian_mobile' => null, 'consent' => ['how' => 'paper', 'sms' => true], 'form_key' => (string) Str::uuid()], $by);
        $head = Heads::save($b, $house, null, ['name' => 'মাসিক বেতন', 'kind' => 'monthly', 'for_all' => true], ['' => 100000], '2026-12-01', $by);
        Charges::openMonth($b, $house, '2027-01', $by);
        $row = (string) Charges::state($b, $house, [(string) $student->id])[(string) $student->id]['rows'][0]['id'];
        $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('code', '1010')->sole()->getKey();
        $receipt = Receipts::take($b, $house, $student->party, [$row => 40000], ['account_id' => $cash, 'day' => '2027-01-12', 'key' => (string) Str::uuid()], $by);
        Terms::add($student, ['head_id' => (string) $head->id, 'kind' => 'discount', 'percent' => 10, 'paisa' => null, 'from' => '2027-02-01', 'until' => null, 'why' => 'merit'], $by);

        return $more + ['student' => (string) $student->id, 'eduGroup' => (string) $group->id, 'group' => (string) $group->id, 'party' => (string) $student->party_id, 'receipt' => (string) $receipt->id, 'charge' => $row, 'term' => (string) DB::table('edu_fee_terms')->where('student_id', $student->id)->value('id'), 'head' => (string) $head->id];
    }

    /** What stands in the tables of students and fees, and how many vouchers. */
    private function print(): string
    {
        $out = [DB::table('vouchers')->count(), DB::table('vouchers')->where('status', 'reversed')->count(), DB::table('parties')->orderBy('id')->pluck('name')->all()];

        foreach (['edu_groups', 'edu_students', 'edu_enrolments', 'edu_consents', 'edu_fee_heads', 'edu_fee_rates', 'edu_fee_terms', 'edu_charges', 'edu_receipts', 'edu_receipt_lines', 'edu_batches', 'edu_teachers', 'edu_messages', 'schedules'] as $table) {
            $out[$table] = DB::table($table)->orderBy('id')->get()->all();
        }

        return md5((string) json_encode($out));
    }

    /** @param array<string, string> $ids @return list<string> addresses that did something */
    private function tryAll(string $house, array $ids): array
    {
        $bad = [];
        $before = $this->print();
        $form = ['day' => '2027-01-12', 'on' => '2027-01-12', 'why' => 'other', 'reason' => 'wrong_sum', 'given' => '0', 'kind' => 'sms', 'how' => 'paper', 'sure' => '1', 'month' => '2027-01', 'sum' => '10', 'total' => '10', 'opening' => '10', 'form_key' => (string) Str::uuid(), 'name' => 'x', 'relation' => 'father', 'guardian_name' => 'নতুন', 'consent_how' => 'paper', 'here' => '0', 'last' => '2027-01-12', 'from' => $ids['group'], 'group' => $ids['group']];

        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();

            if (! str_starts_with($name, 'panel.'.$house.'_') || $route->parameterNames() === [] || ! str_contains($name, '_students.') && ! str_contains($name, '_classes.') && ! str_contains($name, '_fees.') && ! str_contains($name, '_fee_heads.') && ! str_contains($name, '_messages.') && ! str_contains($name, '_batches.') && ! str_contains($name, '_teachers.')) {
                continue;
            }

            foreach (array_diff($route->methods(), ['HEAD', 'PATCH']) as $method) {
                $status = $this->call($method, route($name, array_map(fn (string $p) => $ids[$p] ?? '', array_combine($route->parameterNames(), $route->parameterNames()))), ['_token' => csrf_token()] + $form)->getStatusCode();
                // A form may be refused before the id is looked at; nothing may have changed then.
                ($method === 'GET' ? $status === 404 : in_array($status, [404, 302], true)) || $bad[] = $method.' '.$name.' '.$status;

                if ($this->print() !== $before) {
                    $bad[] = $method.' '.$name.' changed something';
                    $before = $this->print();
                }
            }
        }

        return $bad;
    }

    public function test_ids_of_the_other_house_and_of_another_business_open_nothing(): void
    {
        $mine = ['school' => $this->fill('school', 'school'), 'coaching' => $this->fill('school', 'coaching')];
        $theirs = ['school' => $this->fill('coaching', 'school'), 'coaching' => $this->fill('coaching', 'coaching')];
        $this->openHouse('school');
        // The page itself is there for its own ids.
        $this->get(route('panel.school_students.show', $mine['school']['student']))->assertOk();
        $this->get(route('panel.coaching_students.show', $mine['coaching']['student']))->assertOk();
        $this->assertSame([], $this->tryAll('school', $mine['coaching']), 'ids of the coaching centre on pages of the school');
        $this->assertSame([], $this->tryAll('coaching', $mine['school'] + ['batch' => $theirs['coaching']['batch'], 'teacher' => $theirs['coaching']['teacher'], 'lesson' => $theirs['coaching']['lesson']]), 'ids of the school on pages of the coaching centre');
        $this->assertSame([], $this->tryAll('school', $theirs['school']));
        $this->assertSame([], $this->tryAll('coaching', $theirs['coaching']));
    }

    public function test_ids_in_forms_are_looked_up_too(): void
    {
        $school = $this->fill('school', 'school');
        $coaching = $this->fill('school', 'coaching');
        $their = $this->fill('coaching', 'school');
        $theirCoaching = $this->fill('coaching', 'coaching');
        $this->openHouse('school');
        $admit = fn (array $more) => $more + ['name' => 'নমুনা রাফি', 'on' => '2027-01-12', 'relation' => 'father', 'guardian_name' => 'নমুনা বাবা', 'consent_how' => 'paper', 'form_key' => (string) Str::uuid(), 'group' => $school['group']];
        $before = $this->print();

        foreach ([$coaching, $their] as $other) {
            $this->post(route('panel.school_students.store'), $admit(['group' => $other['group']]))->assertSessionHasErrors('group');
            $this->post(route('panel.school_students.store'), $admit(['party_id' => $other['party']]))->assertSessionHasErrors('party_id');
            $this->post(route('panel.school_students.move.save', $school['student']), ['from' => $school['group'], 'group' => $other['group'], 'day' => '2027-01-12'])->assertSessionHasErrors('group');
            $this->post(route('panel.school_students.many.store'), ['people' => 'নমুনা মিতু, ৫, নমুনা মা', 'group' => $other['group'], 'on' => '2027-01-12', 'relation' => 'mother', 'papers' => '1', 'form_key' => (string) Str::uuid(), 'save' => '1'])->assertSessionHasErrors('group');
            $this->post(route('panel.school_students.up.save'), ['from' => $other['group'], 'year' => '2027', 'to' => $school['group'], 'new_year' => '2028', 'day' => '2027-01-12', 'save' => '1'])->assertNotFound();
            $this->post(route('panel.school_fees.ask.store'), ['head_id' => $other['head'], 'due_on' => '2027-01-20', 'sum' => '100', 'groups' => [$school['group']], 'form_key' => (string) Str::uuid()])->assertSessionHasErrors('head_id');
            $this->post(route('panel.school_fees.term.store', $school['student']), ['head_id' => $other['head'], 'kind' => 'discount', 'percent' => '10', 'from' => '2027-01', 'why' => 'merit'])->assertSessionHasErrors();
            $this->post(route('panel.school_fees.take.store', $school['party']), ['sums' => [$other['charge'] => '100'], 'account_id' => DB::table('edu_receipts')->where('id', $school['receipt'])->value('account_id'), 'day' => '2027-01-12', 'form_key' => (string) Str::uuid()])->assertSessionHasErrors();
            $this->get(route('panel.school_students.create', ['guardian' => $other['party']]))->assertOk()->assertDontSee($other['party'])->assertDontSee('গোপন');
            $this->get(route('panel.school_fees.receipts', ['party' => $other['party']]))->assertOk()->assertDontSee($other['receipt']);
        }

        $this->post(route('panel.school_fees.take.store', $school['party']), ['total' => '100', 'account_id' => DB::table('edu_receipts')->where('id', $their['receipt'])->value('account_id'), 'day' => '2027-01-12', 'form_key' => (string) Str::uuid()])->assertSessionHasErrors('account_id');
        $teacher = (string) DB::table('edu_teachers')->where('id', $theirCoaching['teacher'])->value('party_id');
        $this->post(route('panel.coaching_batches.lessons.store', $coaching['batch']), ['weekdays' => ['sun'], 'from' => '10:00', 'until' => '11:00', 'teacher' => $teacher, 'starts_on' => '2027-01-12'])->assertSessionHasErrors('teacher');
        $this->assertSame($before, $this->print());
    }
}
