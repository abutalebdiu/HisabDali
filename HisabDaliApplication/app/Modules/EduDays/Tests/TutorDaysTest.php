<?php

namespace App\Modules\EduDays\Tests;

use App\Modules\EduDays\Database\Seeders\EduDaysDemo;
use App\Modules\EduDays\Models\EduPresence;
use App\Modules\EduDays\Models\EduSession;
use App\Modules\EduDays\Support\Sessions;
use App\Modules\EduStudents\Tests\PageWalk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M75.03 The book of days of a private tutor. Added by hand (batch 44). */
class TutorDaysTest extends TestCase
{
    use DaySetup;
    use PageWalk;
    use RefreshDatabase;

    public function test_taught_not_taught_an_extra_day_and_the_month(): void
    {
        [$b, , $place] = $this->tutor();
        $to = fn (string $page, mixed $with = []) => route('panel.tutor_days.'.$page, $with);
        $this->get($to('index'))->assertOk()->assertSee('পড়িয়েছি')->assertSee('পড়াইনি')->assertSee('আমি যেতে পারিনি')->assertSee('Class seven, Mathematics');
        $form = $this->dayForm($place, '২০২৭-০১-১২');
        $this->post($to('store'), $form)->assertSessionHasNoErrors()->assertRedirect($to('index', ['day' => '2027-01-12']));
        // A second tap out of an old page says the same; another answer is not written over it.
        $this->post($to('store'), $this->dayForm($place, '2027-01-12'))->assertSessionHasNoErrors();
        $this->post($to('store'), $this->dayForm($place, '2027-01-12', ['state' => 'missed', 'why' => 'teacher']))->assertSessionHasErrors('form');
        $this->assertSame(1, EduSession::query()->count());
        $this->post($to('store'), $this->dayForm($place, '2027-01-10', ['state' => 'missed', 'why' => 'student']))->assertSessionHasNoErrors();
        $this->post($to('store'), $this->dayForm($place, '2027-01-03', ['presences' => ['x' => 'present'], 'teacher' => null]))->assertSessionHasNoErrors();
        // An extra day, without a time and with one in Bangla digits; the same without a time twice is one.
        $this->post($to('store'), $this->dayForm($place, '2027-01-07', ['extra' => '1', 'from' => '', 'until' => '']))->assertSessionHasNoErrors();
        $this->post($to('store'), $this->dayForm($place, '2027-01-07', ['extra' => '1', 'from' => '', 'until' => '']))->assertSessionHasNoErrors();
        $this->post($to('store'), $this->dayForm($place, '2027-01-08', ['extra' => '1', 'from' => '১০:০০', 'until' => '১১:০০']))->assertSessionHasNoErrors();
        $this->post($to('store'), $this->dayForm($place, '2027-01-08', ['extra' => '1', 'from' => '12:00', 'until' => '']))->assertSessionHasErrors('until');
        $this->assertSame(['planned' => 9, 'held' => 4, 'missed' => 1, 'extra' => 2, 'open' => 1], Sessions::month($place, '2027-01'));
        $this->assertSame([90, 0, 60, 90], Sessions::taught($b, 'tutor', '2027-01-01', '2027-01-31')->pluck('minutes')->all());
        $this->assertSame(0, EduPresence::query()->count());

        $page = $this->get($to('month', ['group' => $place->group_id, 'month' => '২০২৭-০১']))->assertOk();
        $this->assertSame(\App\Modules\FlatCharges\Support\Rates::month('2027-01').': মোট ৪ দিন পড়ানো হয়েছে। তারিখ: ৩, ৭, ৮, ১২। এর মধ্যে বাড়তি ২ দিন (৭, ৮)। যে তারিখে পড়ানো হয়নি: ১০।', $page->viewData('text'));
        $this->get($to('month.print', ['group' => $place->group_id, 'month' => '2027-01']))->assertOk()->assertSee('বাড়তি');
        $this->post($to('undo', EduSession::query()->where('day', '2027-01-10')->sole()))->assertSessionHasNoErrors();
        $this->assertSame(4, EduSession::query()->count());
        // The pages of a coaching centre stay shut, a batch of another is not his.
        $this->assertNotSame(200, $this->get(route('panel.coaching_days.index'))->status());
        $theirs = $this->batch();
        $this->post($to('store'), $this->dayForm($theirs, '2027-01-11'))->assertNotFound();
        $this->get($to('month', ['group' => $theirs->group_id]))->assertNotFound();
    }

    public function test_every_link_and_button_of_the_book_in_both_languages(): void
    {
        [$b, $user, $place] = $this->tutor();
        EduDaysDemo::fill($b, 'tutor', (string) $user->getKey());
        $this->assertSame(3, EduSession::query()->count());

        foreach (['bn', 'en'] as $lang) {
            $b->forceFill(['settings' => ['document_language' => $lang] + (array) $b->fresh()->settings])->save();
            $walk = $this->walkPages([route('panel.tutor_days.index'), route('panel.tutor_days.index', ['day' => '2027-01-10']), route('panel.tutor_days.month', ['group' => $place->group_id, 'month' => '2027-01']), route('panel.tutor_days.month.print', ['group' => $place->group_id, 'month' => '2027-01'])], '#^/panel/tutor_days#', $lang, [$b->name, $user->name, 'Class seven', 'Mathematics'], 80);
            $this->assertSame([], $walk['faults']);
            $this->assertGreaterThan(3, $walk['pages']);
        }

        $this->assertSame([], $this->sendOddForms([route('panel.tutor_days.index'), route('panel.tutor_days.month', ['group' => $place->group_id])]));
    }

    public function test_a_tutor_without_places(): void
    {
        ['user' => $user, 'business' => $b] = $this->signInOwner('tutor');
        $this->freshAccess();
        $this->openBusinessAs($user, $b);
        $this->whole(route('panel.tutor_days.index'));
        $this->whole(route('panel.tutor_days.month'));
        $this->get(route('panel.tutor_days.month.print'))->assertNotFound();
    }
}
