<?php

namespace App\Modules\EduStudents\Tests;

use App\Modules\EduStudents\Models\EduEnrolment;
use App\Modules\EduStudents\Support\Students;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M73.01, M74.02 Slips of the office around leaving and coming back. Added by hand (batch 43). */
class ComingBackWalkTest extends TestCase
{
    use EduSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEdu();
    }

    private function clock(string $day): void
    {
        Carbon::setTestNow(Carbon::parse($day.' 10:00', 'Asia/Dhaka')->utc());
    }

    public function test_a_leaving_by_mistake_opens_only_what_it_ended(): void
    {
        [$five, $six] = [$this->group('পঞ্চম'), $this->group('ষষ্ঠ')];
        // Was to come in February, called off; comes in the next class after all; "left" is pressed by mistake.
        $child = $this->admit($five, 'নমুনা রাফি', 1, on: '2027-02-01');
        $this->post(route('panel.school_students.leave.save', $child), ['day' => '2027-01-12', 'why' => 'other'])->assertSessionHasNoErrors();
        $this->clock('2027-01-20');
        $this->post(route('panel.school_students.back.save', $child), ['how' => 'anew', 'on' => '2027-01-20', 'group' => (string) $six->id, 'roll' => '4', 'year' => '2027'])->assertSessionHasNoErrors();
        $this->clock('2027-01-25');
        $this->post(route('panel.school_students.leave.save', $child), ['day' => '2027-01-25', 'why' => 'moved'])->assertSessionHasNoErrors();
        $this->post(route('panel.school_students.back.save', $child), ['how' => 'mistake'])->assertSessionHasNoErrors()->assertRedirect(route('panel.school_students.show', $child));
        $this->assertSame([(string) $six->id], EduEnrolment::query()->where('student_id', $child->id)->whereNull('until_on')->pluck('group_id')->all());
    }

    public function test_brothers_with_and_without_a_mobile_and_a_name_that_two_people_have(): void
    {
        $five = $this->group('পঞ্চম');
        $form = fn (array $more) => $more + ['form_key' => (string) Str::uuid(), 'group' => (string) $five->id, 'roll' => '', 'year' => '', 'on' => '2027-01-12', 'relation' => 'father', 'consent_how' => 'paper'];
        $to = route('panel.school_students.store');
        $page = route('panel.school_students.create');
        $this->post($to, $form(['name' => 'নমুনা এক', 'guardian_name' => 'আবদুল করিম', 'guardian_mobile' => '']))->assertSessionHasNoErrors();
        // The same name without a mobile: the office says who it is; what was typed stays.
        $two = $form(['name' => 'নমুনা দুই', 'guardian_name' => 'আবদুল করিম', 'guardian_mobile' => '']);
        $this->from($page)->post($to, $two)->assertSessionHasErrors('again');
        $this->get($page)->assertOk()->assertSee('নমুনা দুই')->assertSee('name="again"', false)->assertSee('name="same"', false);
        $this->post($to, $two + ['same' => '1'])->assertSessionHasNoErrors();
        $this->post($to, $form(['name' => 'নমুনা তিন', 'guardian_name' => 'আবদুল করিম', 'guardian_mobile' => '', 'again' => '1']))->assertSessionHasNoErrors();
        $by = fn (string $name) => Students::query($this->school, 'school')->get()->first(fn ($s) => $s->name === $name)->party_id;
        $this->assertSame($by('নমুনা এক'), $by('নমুনা দুই'));
        $this->assertNotSame($by('নমুনা এক'), $by('নমুনা তিন'));
        $this->get(route('panel.school_fees.take', $by('নমুনা এক')))->assertOk()->assertSee('নমুনা এক')->assertDontSee('নমুনা তিন');
    }

    /** The list of a class is a list: nobody signs it as a buyer signs a bill, and it speaks the language of the page. */
    public function test_the_list_of_a_class_on_paper(): void
    {
        $this->admit($this->group('Five'), 'Sample Rafi', 1);
        $this->get(route('panel.school_students.print'))->assertOk()->assertSee('Sample Rafi')->assertDontSee('গ্রহীতার সই');
        $this->withSession(['locale' => 'en'])->get(route('panel.school_students.print', ['mobiles' => 1]))->assertOk()->assertSee('Phone')->assertDontSee('প্রিন্ট');
    }
}
