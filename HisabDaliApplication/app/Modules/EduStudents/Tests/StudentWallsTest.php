<?php

namespace App\Modules\EduStudents\Tests;

use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduFees\Support\Heads;
use App\Modules\EduStudents\Models\EduGroup;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\EduException;
use App\Modules\EduStudents\Support\EduSettings;
use App\Modules\EduStudents\Support\Students;
use App\Modules\EduStudents\Support\Wiping;
use App\Modules\Home\Tests\WalksPages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M73.01, M74.02 Who sees a child, where a name may never stand, and when it is taken off. Everything is invented. Added by hand (batch 43). */
class StudentWallsTest extends TestCase
{
    use EduSetup;
    use RefreshDatabase;
    use WalksPages;

    private EduGroup $five;

    private EduStudent $child;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEdu();
        $this->five = $this->group('পঞ্চম', 'ক');
        $this->child = $this->admit($this->five, 'গোপনশিশু', 12);
    }

    public function test_no_name_of_a_child_stands_anywhere_in_plain_text(): void
    {
        $by = $this->eduUserId();
        Students::change($this->child, ['name' => 'গোপনশিশু রাফি', 'rolls' => [(string) $this->five->id => 14]]);
        $six = $this->group('ষষ্ঠ');
        $s = Students::move($this->child, (string) $this->five->id, (string) $six->id, '2027-01-12', 3, null, $by);
        $this->get(route('panel.school_students.print', ['mobiles' => 1]))->assertOk();
        $this->get(route('panel.school_students.print', ['export' => 'xlsx']))->assertOk()->assertHeader('content-disposition');
        Students::leave($s, '2027-01-12', 'other', $by);
        $this->assertSame([], $this->readable(['গোপনশিশু']));
        $this->assertStringContainsString('ছাত্র নং ১', DB::table('audit_logs')->pluck('summary')->implode(' '));
    }

    public function test_the_other_business_the_other_house_and_a_role_without_the_key_see_nothing(): void
    {
        $pages = ['show', 'edit', 'move', 'leave', 'consents', 'guardian'];
        $this->openHouse('coaching');
        $this->admit($this->group('গণিত'), 'নমুনা তানিয়া');

        foreach ($pages as $page) {
            $this->get(route('panel.coaching_students.'.$page, $this->child))->assertNotFound();
        }
        $this->post(route('panel.coaching_students.leave.save', $this->child), ['day' => '2027-01-12', 'why' => 'other'])->assertNotFound();
        $this->get(route('panel.coaching_students.print', ['group' => $this->five->id]))->assertNotFound();
        $this->get(route('panel.coaching_students.consent', ['student' => $this->child->id]))->assertNotFound();

        $this->openHouse('school');
        $this->asEduStaff('viewer');
        $ids = ['student' => [(string) $this->child->id], 'eduGroup' => [(string) $this->five->id], 'group' => [(string) $this->five->id], 'party' => [(string) $this->child->party_id]];
        $this->assertSame([], $this->leaks($this->walk($ids), ['name' => ['গোপনশিশু'], 'mobile' => [substr((string) $this->child->party->mobile, 4)]]));
        // The phone gets rows of the last moments only the next time.
        $this->travel(10)->minutes();
        $this->assertStringNotContainsString('গোপনশিশু', $this->phone());
    }

    public function test_who_may_only_look_writes_nothing(): void
    {
        $this->asEduStaff('viewer', only: ['education.school.student.view']);
        $this->get(route('panel.school_students.show', $this->child))->assertOk()->assertSee('গোপনশিশু')->assertDontSee(route('panel.school_students.leave', $this->child));
        $this->get(route('panel.school_classes.index'))->assertOk();

        foreach (['leave.save' => ['day' => '2027-01-12', 'why' => 'other'], 'consents.save' => [], 'wipe.save' => [], 'move.save' => []] as $step => $form) {
            $this->post(route('panel.school_students.'.$step, $this->child), $form)->assertForbidden();
        }
        $this->post(route('panel.school_students.store'), [])->assertForbidden();
        $this->post(route('panel.school_classes.store'), ['name' => 'x'])->assertForbidden();
        $this->get(route('panel.school_students.print', ['export' => 'xlsx']))->assertForbidden();
    }

    public function test_every_page_in_both_languages_without_missing_words(): void
    {
        $gone = Students::leave($this->admit($this->five, 'নমুনা সামি', 13), '2027-01-10', 'fees', $this->eduUserId());
        $school = [['index'], ['index', ['view' => 'sms']], ['index', ['view' => 'left']], ['index', ['view' => 'none']], ['create'], ['many'], ['names'], ['up'], ['up', ['from' => $this->five->id, 'year' => 2027]], ['print'], ['consent'], ['show', $this->child], ['show', $gone], ['edit', $this->child], ['move', $this->child], ['leave', $this->child], ['guardian', $this->child], ['consents', $this->child], ['back', $gone], ['wipe', $gone]];
        $batch = $this->group('গণিত', house: 'coaching');
        $grown = $this->admit($batch, 'নমুনা তানিয়া');
        $coaching = [['index'], ['create'], ['many'], ['names'], ['print'], ['consent'], ['show', $grown], ['edit', $grown], ['move', $grown], ['join', $grown], ['leave', $grown], ['guardian', $grown], ['consents', $grown]];

        foreach (['bn', 'en'] as $lang) {
            foreach (['school' => $school, 'coaching' => $coaching] as $house => $pages) {
                $this->openHouse($house);
                $this->withSession(['locale' => $lang]);

                foreach ($pages as $page) {
                    $text = strip_tags((string) $this->get(route('panel.'.$house.'_students.'.$page[0], $page[1] ?? []))->assertOk()->getContent());
                    $this->assertDoesNotMatchRegularExpression('/\b(edu_students|school_classes|parties|ui)\.[a-z_]+/', $text, $lang.' '.$house.' '.$page[0]);
                }
            }

            $this->openHouse('school');
            $this->withSession(['locale' => $lang]);
            foreach ([['index'], ['create'], ['show', $this->five], ['edit', $this->five]] as $page) {
                $this->assertDoesNotMatchRegularExpression('/\b(edu_students|school_classes|ui)\.[a-z_]+/', strip_tags((string) $this->get(route('panel.school_classes.'.$page[0], $page[1] ?? []))->assertOk()->getContent()), $lang.' '.$page[0]);
            }
        }

        // Both languages have the same words.
        foreach (['edu_students', 'school_classes'] as $file) {
            $keys = fn (string $l) => array_keys(\Illuminate\Support\Arr::dot(require base_path('app/Modules/EduStudents/lang/'.$l.'/'.$file.'.php')));
            $this->assertSame($keys('bn'), $keys('en'));
        }
    }

    public function test_names_go_by_themselves_when_nothing_is_owed(): void
    {
        $by = $this->eduUserId();
        $old = Students::leave($this->child, '2027-01-12', 'finished', $by);
        $here = $this->admit($this->five, 'নমুনা মিতু', 1);
        $this->put(route('panel.school_students.names.save'), ['wipe_months' => '৫'])->assertSessionHasErrors('wipe_months');
        $this->put(route('panel.school_students.names.save'), ['wipe_months' => '১২'])->assertSessionHasNoErrors();
        $this->assertSame(12, EduSettings::of($this->school->fresh())['wipe_months']);
        $this->get(route('panel.school_students.names'))->assertOk()->assertSee('কেউ নেই');
        $this->assertSame(0, Wiping::run());

        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-12-20 11:00', 'Asia/Dhaka')->utc());
        $this->get(route('panel.school_students.names'))->assertOk()->assertSee('গোপনশিশু')->assertSee('১২-০১-২০২৮');
        $this->assertSame(0, Wiping::run());
        $this->travelTo(\Illuminate\Support\Carbon::parse('2028-01-12 11:00', 'Asia/Dhaka')->utc());
        $this->assertSame(1, Wiping::run());
        $this->assertSame(0, Wiping::run());
        $this->assertSame('প্রাক্তন ছাত্র নং ১', $old->fresh()->label('bn'));
        $this->assertSame('নমুনা মিতু', $here->fresh()->name);
        $this->get(route('panel.school_students.show', $old))->assertOk()->assertDontSee('গোপনশিশু');
    }

    public function test_who_owes_something_keeps_the_name_until_it_is_paid(): void
    {
        if (! class_exists(Charges::class)) {
            $this->markTestSkipped('EduFees is not there yet.');
        }

        $by = $this->eduUserId();
        $head = Heads::save($this->school, 'school', null, ['name' => 'বার্ষিক পরীক্ষা', 'kind' => 'exam', 'for_all' => true], ['' => 50000], '2027-01-01', $by);
        Charges::ask($this->school, 'school', $head, [(string) $this->child->id], 50000, '2027-01-12', 'বার্ষিক পরীক্ষা', $by, (string) Str::uuid());
        $this->assertSame(50000, Students::owed($this->school, 'school', [(string) $this->child->id])[(string) $this->child->id]);
        $this->get(route('panel.school_students.leave', $this->child))->assertOk()->assertSee('৳৫০০');
        $s = Students::refuse($this->child, 'data', 'present', '2027-01-12', $by);
        $this->assertSame([false, null], [$s->isHere(), $s->wiped_at]);
        $this->assertSame(0, Wiping::run());
        $this->get(route('panel.school_students.names'))->assertOk()->assertSee('সম্মতি ফেরত নেওয়া হয়েছে')->assertSee('৳৫০০');

        try {
            Students::wipe($s, 'asked');
            $this->fail('Taken off while something is owed.');
        } catch (EduException $e) {
            $this->assertSame('wipe_owed', $e->reason);
        }

        $charge = DB::table('edu_charges')->where('student_id', $s->id)->sole();
        Charges::letOff(Charges::find($this->school, 'school', $charge->id), null, 'other', $by);
        $this->assertSame(1, Wiping::run());
        $this->assertNull($s->fresh()->name);
    }

    public function test_the_own_copy_has_the_names_and_a_deleted_account_leaves_nothing(): void
    {
        $sets = collect(ExportSets::business($this->school->fresh())['sets'])->keyBy('key')->only(['edu_groups', 'edu_students', 'edu_enrolments', 'edu_consents']);
        $this->assertCount(4, $sets);
        $clean = fn (string $scope) => $sets->map(fn (array $set) => $set['query']->get()->map(fn ($row) => ExportSets::clean($set, (array) $row, $scope))->all())->toJson(JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('গোপনশিশু', $clean('business'));

        $this->school->forceFill(['status' => 'closed'])->save();
        $request = AccountDeletion::request($this->schoolOwner->fresh(), 'web', null);
        $this->travel(31)->days();
        $this->assertTrue(AccountDeletion::complete((string) $request->id));
        $this->assertSame([0, 0, 0, 0], [DB::table('edu_students')->count(), DB::table('edu_enrolments')->count(), DB::table('edu_consents')->count(), DB::table('party_roles')->where('role_key', 'guardian')->count()]);
    }
}
