<?php

namespace App\Modules\EduDays\Tests;

use App\Modules\EduBatches\Support\Lessons;
use App\Modules\EduDays\Database\Seeders\EduDaysDemo;
use App\Modules\EduDays\Models\EduPresence;
use App\Modules\EduDays\Models\EduSession;
use App\Modules\EduDays\Support\Sessions;
use App\Modules\EduStudents\Tests\PageWalk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M74.03 The pages of the attendance, by hand and by role, in both languages, days in Bangla digits. Added by hand (batch 44). */
class PresencePagesTest extends TestCase
{
    use DaySetup;
    use PageWalk;
    use RefreshDatabase;

    private function at(string $page, mixed $with = []): string
    {
        return route('panel.coaching_days.'.$page, $with);
    }

    public function test_attendance_through_the_pages_with_bangla_digits(): void
    {
        $batch = $this->batch('ব্যাচ ক');
        $sir = $this->teacher('নমুনা স্যার');
        $this->lesson($batch, more: ['teacher' => (string) $sir->party_id]);
        [$a, $b] = [$this->admit($batch->group, 'নমুনা রাফি', 1), $this->admit($batch->group, 'নমুনা মিতু', 2)];
        $this->get($this->at('index', ['day' => '২০২৭-০১-১১']))->assertOk()->assertSee('ব্যাচ ক')->assertSee('হাজিরা নিন')->assertSee('হাজিরা এখনো নেওয়া হয়নি');
        $lesson = $this->at('lesson', ['group' => $batch->group_id, 'day' => '2027-01-11', 'from' => '17:00']);
        $page = (string) $this->get($lesson)->assertOk()->assertSee('নমুনা রাফি')->assertDontSee($a->party->mobile)->getContent();
        // Everybody came beforehand; the teacher of the timetable is chosen.
        $this->assertSame(2, preg_match_all('/name="presences\[[0-9a-f-]{36}\]" value="present"[^>]*checked/', $page));
        $this->assertMatchesRegularExpression('/value="'.$sir->party_id.'"\s+selected/', $page);
        $form = $this->dayForm($batch, '২০২৭-০১-১১', ['from' => '১৭:০০', 'until' => '১৮:৩০', 'teacher' => (string) $sir->party_id, 'presences' => [0 => 'present', (string) $b->id => 'absent']]);
        $this->post($this->at('store'), $form)->assertSessionHasNoErrors()->assertRedirect($lesson)->assertSessionHas('success', 'হাজিরা লেখা হয়েছে। ২ জনের মধ্যে ১ জন এসেছে।');
        $this->post($this->at('store'), $form)->assertSessionHasNoErrors();
        $this->assertSame([1, 2], [EduSession::query()->count(), EduPresence::query()->count()]);
        // Somebody else had the old page open.
        $this->from($lesson)->post($this->at('store'), $this->dayForm($batch, '2027-01-11'))->assertRedirect($lesson)->assertSessionHasErrors('form');
        $s = EduSession::query()->sole();
        $this->get($lesson)->assertOk()->assertSee('name="session" value="'.$s->id.'"', false)->assertSee('ক্লাসে না আসার SMS বন্ধ আছে');
        $this->get($this->at('index', ['day' => '2027-01-11']))->assertSee('২ জনের মধ্যে ১ জন এসেছে');
        $this->get(route('panel.coaching_students.show', $b))->assertOk()->assertSee('১ টি ক্লাসের মধ্যে ০ টিতে এসেছে');
        $this->get($this->at('sheet', ['group' => $batch->group_id, 'month' => '২০২৭-০১']))->assertOk()->assertSee('নমুনা মিতু')->assertSee('১০০%');
        $this->get($this->at('sheet.print', ['group' => $batch->group_id, 'month' => '2027-01']))->assertOk()->assertSee('নমুনা মিতু');
        $this->assertStringContainsString('attendance', (string) $this->get($this->at('sheet.excel', ['group' => $batch->group_id, 'month' => '2027-01']))->assertOk()->headers->get('Content-Disposition'));
        $this->assertSame([['names' => true, 'month' => '2027-01', 'students' => 2]], DB::table('audit_logs')->where('event', 'education.coaching.presence.exported')->pluck('meta')->map(fn ($m) => array_intersect_key(json_decode($m, true), ['names' => 1, 'month' => 1, 'students' => 1]))->map(fn ($m) => ['names' => $m['names'], 'month' => $m['month'], 'students' => $m['students']])->all());
        // Not held, then taken off.
        $this->post($this->at('store'), $this->dayForm($batch, '2027-01-11', ['session' => (string) $s->id, 'state' => 'missed']))->assertSessionHasErrors('why');
        $this->post($this->at('store'), $this->dayForm($batch, '2027-01-11', ['session' => (string) $s->id, 'state' => 'missed', 'why' => 'teacher']))->assertSessionHasNoErrors();
        $this->get($this->at('index', ['day' => '2027-01-11']))->assertSee('শিক্ষক আসতে পারেননি');
        $this->post($this->at('undo', $s))->assertSessionHasNoErrors();
        $this->assertSame(0, EduSession::query()->count());
        // An extra lesson today.
        $this->get($this->at('extra', ['group' => $batch->group_id, 'day' => '২০২৭-০১-১২', 'from' => '10:00', 'until' => '09:00']))->assertSessionHasErrors('until');
        $to = (string) $this->get($this->at('extra', ['group' => $batch->group_id, 'day' => '2027-01-12', 'from' => '09:00', 'until' => '10:00']))->assertRedirect()->headers->get('Location');
        $this->get($to)->assertOk()->assertSee('name="extra" value="1"', false);
        $this->post($this->at('store'), $this->dayForm($batch, '2027-01-12', ['extra' => '1', 'from' => '09:00', 'until' => '10:00', 'presences' => ['present']]))->assertSessionHasNoErrors();
        $this->assertTrue(EduSession::query()->sole()->extra);
        $this->post($this->at('store'), $this->dayForm($batch, '2027-01-13'))->assertSessionHasErrors('day');
        $this->post($this->at('store'), $this->dayForm($batch, '2027-01-12', ['presences' => [(string) $a->id => 'ill']]))->assertSessionHasErrors();
    }

    public function test_who_may_what_and_nobody_sees_another_centre(): void
    {
        $batch = $this->batch('Batch A');
        $this->lesson($batch);
        $child = $this->admit($batch->group, 'Sample Tania', 1);
        $s = $this->writeDay($batch, '2027-01-11', ['presences' => [(string) $child->id => 'absent']]);
        $lesson = $this->at('lesson', ['group' => $batch->group_id, 'day' => '2027-01-11', 'from' => '17:00']);

        $this->asEduStaff('data_entry', only: ['education.coaching.presence.view']);
        foreach ([$this->at('index', ['day' => '2027-01-11']), $lesson, $this->at('sheet'), $this->at('sheet.print')] as $url) {
            $this->get($url)->assertOk()->assertDontSee('Sample Tania')->assertDontSee('name="presences', false);
        }
        $this->get($lesson)->assertSee('ছাত্র নং');
        $this->post($this->at('store'), $this->dayForm($batch, '2027-01-11'))->assertForbidden();
        $this->post($this->at('undo', $s))->assertForbidden();
        $this->get($this->at('extra'))->assertForbidden();
        $this->get($this->at('tell', $s))->assertForbidden();
        $this->assertNotSame(200, $this->get(route('panel.tutor_days.index'))->status());

        // Who takes the attendance writes seven days back, who runs the batches further.
        $this->clock('2027-01-20 11:00');
        $this->openHouse('coaching');
        $this->asEduStaff('manager', only: ['education.coaching.presence.view', 'education.coaching.presence.record', 'education.coaching.student.view']);
        $this->post($this->at('store'), $this->dayForm($batch, '2027-01-09'))->assertSessionHasErrors('day');
        $this->get($this->at('index', ['day' => '2027-01-09']))->assertOk()->assertDontSee('/panel/coaching_days/lesson', false);
        $this->openHouse('coaching');
        $this->post($this->at('store'), $this->dayForm($batch, '2027-01-09'))->assertSessionHasNoErrors();

        ['user' => $other, 'business' => $theirs] = $this->signInOwner('coaching');
        $this->actingAs($other)->withSession([\App\Support\Access\CurrentBusiness::SESSION_KEY => $theirs->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($other, $theirs);
        foreach ([$lesson, $this->at('sheet', ['group' => $batch->group_id]), $this->at('tell', $s)] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->post($this->at('undo', $s))->assertNotFound();
        $this->post($this->at('store'), $this->dayForm($batch, '2027-01-18'))->assertNotFound();
        $this->get($this->at('index', ['day' => '2027-01-11']))->assertOk()->assertDontSee('Batch A');
        $this->get($this->at('sheet'))->assertOk();
        $this->get($this->at('extra'))->assertOk();
    }

    public function test_an_older_consent_is_pointed_out_and_asked_again(): void
    {
        $batch = $this->batch();
        $this->lesson($batch);
        $child = $this->admit($batch->group, 'Sample Tania', 1);
        $lesson = $this->at('lesson', ['group' => $batch->group_id, 'day' => '2027-01-11', 'from' => '17:00']);
        $older = __('edu_days.older', ['n' => '১']);
        $this->get($lesson)->assertDontSee($older);
        config(['hisabdali.edu_students.consent_version' => '2026-12-1']);
        $second = $this->admit($batch->group, 'Sample Rakib', 2);
        config(['hisabdali.edu_students.consent_version' => '2026-12-2']);
        $this->get($lesson)->assertSee($older);
        $page = route('panel.coaching_students.consents', $second);
        $this->get($page)->assertOk()->assertSee(__('edu_days.consent.data'))->assertSee(__('edu_days.consent.sms'));
        $this->get(route('panel.coaching_students.consents', $child))->assertDontSee(__('edu_days.consent.data'));
        foreach (['data', 'sms'] as $kind) {
            $this->post(route('panel.coaching_students.consents.save', $second), ['kind' => $kind, 'given' => '1', 'how' => 'paper', 'day' => '2027-01-12'])->assertSessionHasNoErrors();
        }
        $this->get($page)->assertDontSee(__('edu_days.consent.data'))->assertDontSee(__('edu_days.consent.sms'));
        $this->get($lesson)->assertDontSee($older);
        // The paper of a coaching centre speaks of the attendance, the one of a school does not.
        $this->get(route('panel.coaching_students.consent'))->assertOk()->assertSee('কোন ক্লাসে এসেছে, দেরিতে এসেছে বা আসেনি');
        $this->openHouse('school');
        $this->get(route('panel.school_students.consent'))->assertOk()->assertDontSee('দেরিতে এসেছে বা আসেনি');
    }

    public function test_every_link_and_button_in_both_languages_with_the_demo(): void
    {
        $batch = $this->batch('Batch A');
        $time = $this->lesson($batch, more: ['room' => 'Hall 1', 'teacher' => (string) $this->teacher()->party_id]);
        $this->admit($batch->group, 'Sample Tania', 1, more: ['guardian_name' => 'Sample Mother']);
        $this->admit($batch->group, 'Sample Rakib', 2, more: ['guardian_name' => 'Sample Father']);
        Lessons::off($time, '2027-01-13', 'Eid');
        EduDaysDemo::fill($this->coaching, 'coaching', $this->eduUserId());
        $n = Sessions::query($this->coaching, 'coaching')->count();
        EduDaysDemo::fill($this->coaching, 'coaching', $this->eduUserId());
        $this->assertSame([5, 5], [$n, Sessions::query($this->coaching, 'coaching')->count()]);
        $this->clock('2027-01-12 12:00');
        $names = [$this->coaching->name, $this->coachingOwner->name, 'Batch A', 'Mathematics', 'Teacher One', 'Hall 1', 'Hall', 'Eid', 'Sample Tania', 'Sample Rakib', 'Sample Mother', 'Sample Father'];

        foreach (['bn', 'en'] as $lang) {
            $this->coaching->forceFill(['settings' => ['document_language' => $lang, 'edu_messages' => ['coaching' => ['absent' => true]]] + (array) $this->coaching->fresh()->settings])->save();
            $walk = $this->walkPages([$this->at('index'), $this->at('index', ['day' => '2027-01-11']), $this->at('lesson', ['group' => $batch->group_id, 'day' => '2027-01-11', 'from' => '17:00']), $this->at('lesson', ['group' => $batch->group_id, 'day' => '2027-01-09', 'from' => '17:00']), $this->at('sheet', ['month' => '2027-01']), $this->at('sheet.print', ['month' => '2027-01']), $this->at('extra'), ...Sessions::query($this->coaching, 'coaching')->where('state', 'held')->where('day', '2027-01-11')->get()->map(fn ($s) => $this->at('tell', $s))->all()], '#^/panel/coaching_days#', $lang, $names, 120);
            $this->assertGreaterThan(5, $walk['pages']);
            $this->assertSame([], $walk['faults']);
        }

        $this->assertSame([], $this->sendOddForms([$this->at('index'), $this->at('sheet'), $this->at('extra'), $this->at('lesson', ['group' => $batch->group_id, 'day' => '2027-01-11', 'from' => '17:00'])]));
        // No more questions for more lessons.
        $asks = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get($this->at('index', ['day' => '2027-01-11']))->assertOk();

            return count(DB::getQueryLog());
        };
        $asks();
        $few = $asks();
        for ($i = 0; $i < 6; $i++) {
            $more = $this->batch('Batch '.$i);
            $this->lesson($more, from: '0'.($i + 1).':00', until: '0'.($i + 1).':40', same: true);
            $this->admit($more->group, 'Sample '.$i);
            $this->writeDay($more, '2027-01-11', ['from' => '0'.($i + 1).':00', 'presences' => []]);
        }
        $n = $asks();
        $this->assertLessThanOrEqual($few + 3, $n);
    }
}
