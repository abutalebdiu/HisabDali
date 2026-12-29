<?php

namespace App\Modules\EduStudents\Tests;

use App\Modules\EduStudents\Models\EduConsent;
use App\Modules\EduStudents\Models\EduEnrolment;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\Consents;
use App\Modules\EduStudents\Support\EduException;
use App\Modules\EduStudents\Support\Groups;
use App\Modules\EduStudents\Support\Students;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartyRoles;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M73.01, M74.02 Admission, changes, leaving and consents, without the pages. Everything is invented. Added by hand (batch 43). */
class StudentsTest extends TestCase
{
    use EduSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEdu();
    }

    private function refused(string $reason, Closure $do): EduException
    {
        try {
            DB::transaction(fn () => $do());
        } catch (EduException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('edu_students.', $e->userMessage());

            return $e;
        }

        $this->fail('Not refused: '.$reason);
    }

    public function test_somebody_is_admitted_once_with_a_guardian_and_consents(): void
    {
        $five = $this->group('পঞ্চম', 'ক');
        $key = (string) Str::uuid();
        $a = $this->admit($five, 'নমুনা রাফি', 12, more: ['form_key' => $key]);
        $this->assertTrue($a->is($this->admit($five, 'নমুনা রাফি', 12, more: ['form_key' => $key])));
        $this->assertSame(1, EduStudent::query()->count());
        $this->assertSame([1, 'নমুনা রাফি', 'ক্লাস পঞ্চম (ক), রোল ১২', 'ছাত্র নং ১'], [$a->number, $a->label(), $a->plain('bn'), $a->auditLabel()]);
        $this->assertSame(2027, $a->current->first()->year);
        $this->assertSame(['guardian'], $a->party->roleKeys());
        $this->assertSame([(string) $a->id => true], Consents::sms($this->school, 'school', [(string) $a->id]));
        $this->assertStringNotContainsString('রাফি', json_encode(DB::table('edu_students')->first(), JSON_UNESCAPED_UNICODE));

        $b = $this->admit($five, 'নমুনা মিতু', 13, $a->party, sms: false);
        $this->assertSame(2, $b->number);
        $this->assertSame((string) $a->party_id, (string) $b->party_id);
        $this->assertFalse(Consents::sms($this->school, 'school', [(string) $b->id])[(string) $b->id]);
        $this->assertSame([12, 13], Students::inGroup($this->school, 'school', (string) $five->id)->pluck('roll')->all());
        $this->assertCount(0, Students::inGroup($this->school, 'school', (string) $five->id, '2026-12-31'));
        $this->assertCount(2, Students::of($a->party, 'school'));
        // The other house has numbers of its own and does not see them.
        $batch = $this->group('SSC গণিত', house: 'coaching');
        $this->assertSame(1, $this->admit($batch)->number);
        $this->assertNull(Students::find($this->coaching, 'coaching', (string) $a->id));
        $this->assertNull(Students::find($this->school, 'coaching', (string) $a->id));
    }

    public function test_what_an_admission_refuses(): void
    {
        $five = $this->group('পঞ্চম', seats: 1);
        $this->refused('consent', fn () => $this->admit($five, more: ['consent' => []]));
        $this->refused('relation', fn () => $this->admit($five, more: ['relation' => 'self', 'adult' => true]));
        $this->refused('group', fn () => $this->admit($this->group('ষষ্ঠ'), more: ['groups' => [(string) Str::uuid()]]));
        $this->refused('on_far', fn () => $this->admit($five, on: '2027-12-01'));
        $this->assertSame(0, EduStudent::query()->count());
        $first = $this->admit($five, roll: 1);
        $this->refused('full', fn () => $this->admit($five, 'নমুনা মিতু'));
        $this->refused('roll_used', fn () => $this->admit($five, 'নমুনা মিতু', 1, more: ['over' => true]));
        $second = $this->admit($five, 'নমুনা মিতু', 2, more: ['over' => true]);
        $this->assertSame(2, $second->current->first()->roll);

        // A mobile that somebody has already means that person, after a yes.
        $other = ['guardian_name' => 'অন্য কেউ', 'guardian_mobile' => $first->party->mobile, 'same' => false, 'over' => true];
        $this->assertStringContainsString((string) $first->party->name, $this->refused('mobile_other', fn () => $this->admit($five, 'নমুনা সামি', more: $other))->userMessage());
        $this->assertSame((string) $first->party_id, (string) $this->admit($five, 'নমুনা সামি', more: ['same' => true] + $other)->party_id);
        // Two people of one name without a mobile.
        $no = ['guardian_name' => 'নমুনা করিম', 'guardian_mobile' => null, 'over' => true];
        $one = $this->admit($five, 'নমুনা এক', more: $no);
        $this->refused('same_name', fn () => $this->admit($five, 'নমুনা দুই', more: $no));
        $this->assertSame((string) $one->party_id, (string) $this->admit($five, 'নমুনা দুই', more: $no + ['same' => true])->party_id);
        $this->assertNotSame((string) $one->party_id, (string) $this->admit($five, 'নমুনা তিন', more: $no + ['again' => true])->party_id);
    }

    public function test_a_grown_up_student_of_a_coaching_centre_stands_for_himself(): void
    {
        [$math, $english] = [$this->group('গণিত', house: 'coaching'), $this->group('ইংরেজি', house: 'coaching')];
        $self = ['relation' => 'self', 'guardian_name' => null];
        $this->refused('adult', fn () => $this->admit($math, 'নমুনা তানিয়া', more: $self));
        $s = $this->admit([$math, $english], 'নমুনা তানিয়া', more: $self + ['adult' => true, 'rolls' => [(string) $math->id => 4]]);
        $this->assertSame('নমুনা তানিয়া', $s->party->name);
        $this->assertSame([4, null], $s->current->sortBy(fn ($e) => $e->roll ?? 99)->pluck('roll')->all());
        $this->assertSame('গণিত, রোল ৪', $s->plain('bn'));
        $user = $this->eduUserId('coaching');
        $s = Students::part($s, (string) $math->id, '2027-01-10', $user);
        $this->assertSame([(string) $english->id], $s->current->pluck('group_id')->all());
        $this->assertSame('ছাত্র নং ১', $s->plain('bn'));
        $s = Students::join($s, (string) $math->id, '2027-01-12', 5, $user);
        $this->refused('there', fn () => Students::join($s, (string) $math->id, '2027-01-12', 6, $user));
        $this->assertSame(1, Students::endGroup($this->coaching, 'coaching', (string) $math->id, '2027-01-12'));
        $this->assertCount(1, Students::find($this->coaching, 'coaching', (string) $s->id)->current);
    }

    public function test_a_school_student_has_one_class_and_moves_by_day(): void
    {
        [$five, $six] = [$this->group('পঞ্চম'), $this->group('ষষ্ঠ')];
        $user = $this->eduUserId();
        $s = $this->admit($five, roll: 1);
        $this->refused('one_class', fn () => Students::join($s, (string) $six->id, '2027-01-12', null, $user));
        $this->refused('same_place', fn () => Students::move($s, (string) $five->id, (string) $five->id, '2027-01-05', 1, null, $user));
        $this->refused('day_later', fn () => Students::move($s, (string) $five->id, (string) $six->id, '2027-01-13', 1, null, $user));
        $s = Students::move($s, (string) $five->id, (string) $six->id, '2027-01-05', 7, null, $user);
        $this->assertSame('ক্লাস ষষ্ঠ, রোল ৭', $s->plain('bn'));
        $this->assertCount(1, Students::inGroup($this->school, 'school', (string) $five->id, '2027-01-04'));
        $this->assertCount(0, Students::inGroup($this->school, 'school', (string) $five->id, '2027-01-05'));
        $this->assertCount(1, Students::inGroup($this->school, 'school', (string) $six->id, '2027-01-05'));
        // Put right on the very same day: he never was in the class between.
        $s = Students::move($s, (string) $six->id, (string) $five->id, '2027-01-05', 1, null, $user);
        $this->assertCount(0, Students::inGroup($this->school, 'school', (string) $six->id, '2027-01-05'));
        $this->assertSame(3, EduEnrolment::query()->count());
        // The database keeps to one open class too.
        $this->expectException(QueryException::class);
        DB::table('edu_enrolments')->insert(['id' => (string) Str::uuid(), 'business_id' => $this->school->id, 'house' => 'school', 'student_id' => $s->id, 'group_id' => $six->id, 'from_on' => '2027-01-06']);
    }

    public function test_leaving_and_coming_back(): void
    {
        $five = $this->group('পঞ্চম');
        $user = $this->eduUserId();
        $s = $this->admit($five, roll: 1);
        $this->assertSame(['ক্লাস পঞ্চম, রোল ১'], PartyRoles::openUses($s->party, 'guardian'));
        $this->refused('left_why', fn () => Students::leave($s, '2027-01-10', 'ill', $user));
        $this->refused('day_first', fn () => Students::leave($s, '2026-12-10', 'moved', $user));
        $s = Students::leave($s, '2027-01-10', 'moved', $user);
        $this->assertSame('ছাত্র নং ১', $s->plain('bn'));
        $this->assertSame([], PartyRoles::openUses($s->party, 'guardian'));
        $this->refused('left_already', fn () => Students::leave($s, '2027-01-10', 'moved', $user));
        // Somebody has the roll now: he comes back without one.
        $this->admit($five, 'নমুনা মিতু', 1);
        $s = Students::back($s, $user);
        $this->assertNull($s->current->first()->roll);
        $this->assertSame('2027-01-01', $s->current->first()->from_on->toDateString());
        $s = Students::leave($s, '2027-01-11', 'finished', $user);
        $this->refused('on_after', fn () => Students::back($s, $user, ['groups' => [(string) $five->id], 'on' => '2027-01-11']));
        $s = Students::back($s, $user, ['groups' => [(string) $five->id], 'on' => '2027-01-12', 'roll' => 9]);
        $this->assertSame([9, '2027-01-12'], [$s->current->first()->roll, $s->current->first()->from_on->toDateString()]);
        $this->refused('group_used', fn () => Groups::close($five));
    }

    public function test_a_consent_is_a_proof_and_taking_it_back_has_an_end(): void
    {
        $five = $this->group('পঞ্চম');
        $user = $this->eduUserId();
        [$a, $b] = [$this->admit($five, roll: 1), $this->admit($five, 'নমুনা মিতু', 2)];
        Consents::take($a, EduConsent::SMS, 'paper', '2027-01-12', $user);
        $this->assertSame(4, EduConsent::query()->count());
        Students::refuse($a, EduConsent::SMS, 'phone', '2027-01-12', $user);
        $this->assertSame([(string) $a->id => false, (string) $b->id => true], Consents::sms($this->school, 'school', [(string) $a->id, (string) $b->id]));
        Consents::take($a, EduConsent::SMS, 'present', '2027-01-12', $user);
        $this->assertTrue(Consents::sms($this->school, 'school', [(string) $a->id])[(string) $a->id]);

        $s = Students::refuse($a, EduConsent::DATA, 'present', '2027-01-12', $user);
        $this->assertFalse($s->isHere());
        $this->assertNotNull($s->wiped_at);
        $this->assertSame('প্রাক্তন ছাত্র নং ১', $s->fresh()->label('bn'));
        $this->assertFalse(Consents::sms($this->school, 'school', [(string) $a->id])[(string) $a->id]);
        $this->assertSame(8, EduConsent::query()->count());
        $this->refused('wiped', fn () => Students::back($s, $user));
        $this->refused('wipe_here', fn () => Students::wipe($b, 'asked'));

        foreach (["update edu_consents set given = true where student_id = '{$a->id}'", "delete from edu_consents where student_id = '{$a->id}'"] as $sql) {
            try {
                DB::transaction(fn () => DB::statement($sql));
                $this->fail('The database let it pass.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('never changed', $e->getMessage());
            }
        }
    }

    public function test_another_guardian_needs_his_own_consent(): void
    {
        $five = $this->group('পঞ্চম');
        $user = $this->eduUserId();
        $s = $this->admit($five);
        $new = ['relation' => 'mother', 'guardian_name' => 'নমুনা আমেনা', 'guardian_mobile' => '+8801711009999'];
        $this->refused('consent', fn () => Students::guardianChange($s, $new, $user));
        $s = Students::guardianChange($s, $new + ['consent' => ['how' => 'paper', 'sms' => false]], $user);
        $this->assertSame(['নমুনা আমেনা', 'mother'], [$s->party->name, $s->relation]);
        // The SMS consent of the one before does not count for her.
        $this->assertFalse(Consents::sms($this->school, 'school', [(string) $s->id])[(string) $s->id]);
        $this->assertSame(2, Party::query()->count());
    }

    public function test_the_first_day_and_the_name_are_put_right(): void
    {
        $five = $this->group('পঞ্চম');
        $s = $this->admit($five, roll: 1);
        $s = Students::change($s, ['name' => 'নমুনা রাফিদ', 'on' => '2026-12-28', 'rolls' => [(string) $five->id => 3], 'year' => 2026]);
        $this->assertSame(['নমুনা রাফিদ', '2026-12-28', '2026-12-28', 3, 2026], [$s->name, $s->admitted_on->toDateString(), $s->current->first()->from_on->toDateString(), $s->current->first()->roll, $s->current->first()->year]);
    }
}
