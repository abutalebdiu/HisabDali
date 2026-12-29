<?php

namespace App\Modules\EduTutor\Tests;

use App\Models\AuditLog;
use App\Modules\EduBatches\Models\EduBatch;
use App\Modules\EduBatches\Support\Lessons;
use App\Modules\EduDays\Support\Sessions;
use App\Modules\EduFees\Support\MonthRun;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\EduStudents\Tests\PageWalk;
use App\Modules\EduTutor\Support\Tuitions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M75 A tutor from the first day on, as he uses his phone: what he reads when something is refused, a month without lessons, the end of a month, who helps him. Review of batch 44. */
class TutorWalkReviewTest extends TestCase
{
    use PageWalk;
    use RefreshDatabase;
    use TutorSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTutor();
    }

    /** @param array<string, mixed> $more */
    private function day(EduBatch $place, string $day, array $more = []): TestResponse
    {
        return $this->from(route('panel.tutor_days.index'))->post(route('panel.tutor_days.store'), $more + ['form_key' => (string) Str::uuid(), 'group' => (string) $place->group_id, 'day' => $day, 'from' => '17:00', 'until' => '18:30', 'state' => 'held']);
    }

    /** The words of the last refusal, by field. @return array<string, string> */
    private function said(): array
    {
        $e = session('errors');
        $all = is_object($e) ? $e->getBag('default')->messages() : ($e['default']['messages'] ?? []);

        return array_map(fn (array $words) => implode(' ', $words), $all);
    }

    public function test_an_empty_form_says_the_words_of_the_page(): void
    {
        $at = route('panel.tutor_tuitions.create');
        $this->from($at)->post(route('panel.tutor_tuitions.store'), [])->assertRedirect($at);
        $said = $this->said();
        $this->assertStringContainsString('ছাত্রের নাম', $said['name']);
        $this->assertStringContainsString('কী নামে চিনবেন', $said['place']);
        $this->assertStringContainsString('প্রথম দিন', $said['on']);
        $this->assertStringContainsString('ছাত্রের কে হন', $said['relation']);
        $this->assertStringNotContainsString('ভর্তি', implode(' ', $said));
    }

    public function test_what_is_refused_is_said_in_his_own_words(): void
    {
        $place = $this->place();
        $student = $this->student();
        $said = [];
        $say = function (TestResponse $r) use (&$said) {
            $r->assertRedirect();
            $said[] = implode(' ', $this->said()) ?: 'nothing refused';
            $this->app['session']->forget('errors');
        };
        $this->clock('2027-02-06 10:00');
        $say($this->post(route('panel.tutor_fees.ask.store'), ['form_key' => (string) Str::uuid(), 'head_id' => (string) Tuitions::head($this->tutor)->getKey(), 'title' => '', 'sum' => '১০০', 'day' => '2027-02-06', 'groups' => [(string) $place->group_id]]));
        $say($this->post(route('panel.tutor_fees.ask.store'), ['form_key' => (string) Str::uuid(), 'day' => '2027-02-06']));
        $say($this->post(route('panel.tutor_fees.month.open'), ['month' => '2030-01']));
        $say($this->post(route('panel.tutor_students.move.save', $student), ['to' => (string) $place->group_id, 'day' => '2027-02-06', 'from' => (string) $place->group_id]));
        $say($this->post(route('panel.tutor_students.join.save', $student), []));
        $say($this->post(route('panel.tutor_students.wipe.save', $student), ['sure' => '1']));
        $say($this->post(route('panel.tutor_fee_heads.store'), []));
        $say($this->post(route('panel.tutor_messages.settings'), ['words' => str_repeat('ক', 500)]));
        $say($this->post(route('panel.tutor_tuitions.times.store', $place), ['weekdays' => ['sat'], 'from' => '17:00', 'until' => '18:00', 'starts_on' => '2027-02-06']));
        $say($this->post(route('panel.tutor_tuitions.end', $place), ['day' => '2027-02-07']));

        foreach ($said as $i => $words) {
            $this->assertNotSame('nothing refused', $words, (string) $i);
            $this->assertDoesNotMatchRegularExpression('/ফি(?![\p{L}\p{M}])|ব্যাচ|ভর্তি|ক্লাস(?!স)/u', $words, $i.': '.$words);
        }
    }

    public function test_the_change_log_of_a_tutor_knows_no_batch(): void
    {
        $place = $this->place();
        $this->post(route('panel.tutor_tuitions.times.store', $place), ['weekdays' => ['fri'], 'from' => '09:00', 'until' => '10:00', 'starts_on' => '2027-01-12'])->assertSessionHasNoErrors();
        $this->day($place, '2027-01-11')->assertSessionHasNoErrors();
        $this->day($place, '2027-01-09', ['state' => 'missed', 'why' => 'student'])->assertSessionHasNoErrors();
        $this->post(route('panel.tutor_days.undo', Sessions::query($this->tutor, Houses::TUTOR)->where('day', '2027-01-09')->sole()))->assertSessionHasNoErrors();
        $this->post(route('panel.tutor_tuitions.end', $place), ['day' => '2027-01-12'])->assertSessionHasNoErrors();
        $this->post(route('panel.tutor_tuitions.go_on', $place))->assertSessionHasNoErrors();
        $lines = AuditLog::query()->withoutGlobalScopes()->where('event', 'like', 'education.tutor.%')->pluck('summary')->all();
        $this->assertGreaterThan(8, count($lines));
        $this->assertDoesNotMatchRegularExpression('/ব্যাচ|ক্লাস/u', implode("\n", $lines));
        // It goes on with the days it had.
        $this->assertCount(2, Lessons::of($place->refresh()));
        $this->assertSame(EduBatch::RUNNING, $place->state);
    }

    public function test_a_month_without_lessons_asks_for_no_days(): void
    {
        $place = $this->place(['weekdays' => ['sat', 'mon', 'tue']]);
        $this->clock('2027-02-02 11:00');
        MonthRun::run();
        $this->day($place, '2027-02-01')->assertSessionHasNoErrors();
        $this->post(route('panel.tutor_tuitions.pause', $place), ['month' => '2027-02'])->assertSessionHasNoErrors();
        $this->get(route('panel.tutor_tuitions.show', $place))->assertOk()->assertSee('(বন্ধ)')->assertDontSee('ডিসেম্বর ২০২৬');
        // What was taught all the same stands; nothing else is waited for.
        $this->assertSame(['planned' => 1, 'held' => 1, 'missed' => 0, 'extra' => 0, 'open' => 0], Sessions::month($place, '2027-02'));
        $this->get(route('panel.tutor_days.index'))->assertOk()->assertSee('পড়ানো নেই: এই মাসে এখানে পড়ানো বন্ধ লেখা আছে')->assertDontSee('পড়াইনি</summary>', false);
        $this->get(route('panel.tutor_days.month', ['group' => $place->group_id]))->assertOk()->assertDontSee('<td>লেখা হয়নি</td>', false);
        $this->get(route('panel.tutor_tuitions.week'))->assertOk()->assertSee('এই মাসে এখানে পড়ানো বন্ধ লেখা আছে');
        // January is as it was, and he may still write an extra day.
        $this->assertGreaterThan(3, Sessions::month($place, '2027-01')['open']);
        $this->day($place, '2027-02-02', ['extra' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(2, Sessions::month($place, '2027-02')['held']);
        // Taught after all.
        $this->post(route('panel.tutor_tuitions.pause', $place), ['month' => '2027-02', 'back' => '1'])->assertSessionHasNoErrors();
        $this->assertGreaterThan(8, Sessions::month($place, '2027-02')['planned']);
    }

    public function test_a_first_month_for_nothing_is_no_month_without_lessons(): void
    {
        $place = $this->place(['on' => '2027-01-09', 'first_sum' => 0]);
        $this->assertSame([], $this->asked($this->student()));
        $this->assertGreaterThan(0, Sessions::month($place, '2027-01')['open']);
        $this->get(route('panel.tutor_tuitions.show', $place))->assertOk()->assertDontSee('(বন্ধ)');
        // One child is paused with the place, the next one comes in that month: there are lessons.
        $this->post(route('panel.tutor_tuitions.pause', $place), ['month' => '2027-02'])->assertSessionHasNoErrors();
        $this->assertSame(0, Sessions::month($place, '2027-02')['planned']);
        Tuitions::addStudent($place, ['fee' => 100000, 'on' => '2027-01-10'] + $this->person('নমুনা মিতু'), (string) $this->owner->getKey());
        $this->assertGreaterThan(0, Sessions::month($place, '2027-02')['planned']);
    }

    public function test_the_first_page_and_the_page_of_fees_say_the_same_sum(): void
    {
        $this->place();
        $owed = fn () => collect($this->get(route('panel.home'))->assertOk()->viewData('cards'))->flatten()->implode(' ');
        $card = fn () => collect((new \App\Modules\EduTutor\Support\TutorCard)->card($this->tutor, $this->owner, \App\Modules\Reports\Support\ReportPeriod::make('month', default: 'month'), true)['rows'])->firstWhere('label', 'বাকি')['amount'];
        // The month is paid on the 5th of the next one: nobody owes anything on its last day.
        $this->clock('2027-01-31 23:50');
        $this->assertSame(0, $this->get(route('panel.tutor_fees.index'))->viewData('total'));
        $this->assertSame('৳০.০০', $card());
        $this->clock('2027-02-05 00:10');
        MonthRun::run();
        $this->assertSame(200000, $this->get(route('panel.tutor_fees.index'))->viewData('total'));
        $this->assertSame('৳২,০০০.০০', $card());
    }

    public function test_midnight_in_dhaka_and_the_last_day_of_a_month(): void
    {
        $place = $this->place(['weekdays' => ['sun', 'mon']]);
        $this->clock('2027-01-31 23:55'); // a Sunday
        $this->get(route('panel.tutor_days.index'))->assertOk()->assertSee('৩১-০১-২০২৭')->assertSee('পড়িয়েছি');
        $this->day($place, '2027-02-01')->assertSessionHasErrors('day');
        $this->day($place, '২০২৭-০১-৩১', ['from' => '১৭:০০', 'until' => '১৮:৩০'])->assertSessionHasNoErrors();
        $this->clock('2027-02-01 00:05');
        $this->day($place, '2027-02-01')->assertSessionHasNoErrors();
        $this->assertSame([1, 1], [Sessions::month($place, '2027-01')['held'], Sessions::month($place, '2027-02')['held']]);
        $this->get(route('panel.tutor_days.month', ['group' => $place->group_id, 'month' => '২০২৭-০১']))->assertOk()->assertSee('মোট ১ দিন পড়ানো হয়েছে। তারিখ: ৩১।');
        // The month before does not run over into this one.
        $this->get(route('panel.tutor_days.month.print', ['group' => $place->group_id, 'month' => '2027-01']))->assertOk()->assertDontSee('০১-০২-২০২৭ | ');
    }

    public function test_a_refused_extra_day_keeps_what_was_typed_and_a_form_sent_twice_is_one_day(): void
    {
        $place = $this->place();
        $this->day($place, '2027-01-10', ['extra' => '1', 'from' => '10:15', 'until' => ''])->assertSessionHasErrors('until');
        $this->get(route('panel.tutor_days.index'))->assertOk()->assertSee('value="10:15"', false)->assertSee('value="2027-01-10"', false);
        $form = ['form_key' => (string) Str::uuid(), 'extra' => '1', 'from' => '', 'until' => ''];
        $this->day($place, '2027-01-10', $form)->assertSessionHasNoErrors();
        $this->day($place, '2027-01-10', $form)->assertSessionHasNoErrors();
        $this->assertSame(1, Sessions::query($this->tutor, Houses::TUTOR)->count());
        // Two quick taps on the same button are no refusal either.
        $this->day($place, '2027-01-11')->assertSessionHasNoErrors();
        $this->day($place, '2027-01-11')->assertSessionHasNoErrors();
        $this->assertSame(2, Sessions::query($this->tutor, Houses::TUTOR)->count());
    }

    public function test_every_link_for_who_helps_him(): void
    {
        $place = $this->place(['place' => str_repeat('নবম শ্রেণি, গণিত ও বিজ্ঞান ', 2), 'guardian_name' => 'নমুনা '.trim(str_repeat('মোহাম্মদ আবদুল ', 5))]);
        $this->clock('2027-02-06 10:00');
        $this->day($place, '2027-02-06')->assertSessionHasNoErrors();
        $names = ['নমুনা রাফি', (string) $this->tutor->name, (string) $this->owner->name];
        $faults = [];

        foreach (['manager', 'data_entry', 'viewer'] as $role) {
            $user = $this->signInStaff($this->tutor, $role);
            $this->freshAccess();
            $this->openBusinessAs($user, $this->tutor);
            $walk = $this->walkPages([route('panel.home')], '#^/panel($|/tutor_)#', 'bn', [...$names, (string) $user->name], 120);
            // The switch of the language goes back to the page of before, which was somebody else's.
            $faults[$role] = array_values(array_filter($walk['faults'], fn (string $f) => ! str_contains($f, '/lang/')));
            $role === 'viewer' ? $this->assertSame(1, $walk['pages']) : $this->assertGreaterThan(8, $walk['pages'], $role);
        }

        $this->assertSame([], array_filter($faults));
    }

    public function test_no_page_speaks_of_bookkeeping(): void
    {
        $place = $this->place();
        $this->clock('2027-02-06 10:00');
        $student = $this->student();

        foreach ([['tuitions.index'], ['tuitions.show', $place], ['tuitions.fee', $place], ['students.index'], ['students.show', $student], ['days.index'], ['days.month'], ['fees.index'], ['fees.dues'], ['fees.take', $student->party_id], ['fees.student', $student], ['fees.receipts'], ['fees.month'], ['fees.ask'], ['fee_heads.index'], ['messages.index'], ['report.index']] as $r) {
            $html = (string) $this->get(route('panel.tutor_'.$r[0], $r[1] ?? []))->assertOk()->getContent();
            preg_match('#<main.*</main>#su', $html, $main);
            $this->assertDoesNotMatchRegularExpression('/ভাউচার|ডেবিট|ক্রেডিট|লেজার|জার্নাল|ব্যাচ(?!ার)|ভর্তি/u', strip_tags($main[0] ?? $html), $r[0]);
        }
    }
}
