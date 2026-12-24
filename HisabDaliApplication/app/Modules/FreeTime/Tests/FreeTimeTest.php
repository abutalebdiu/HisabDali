<?php

namespace App\Modules\FreeTime\Tests;

use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeProjects\Support\FreeException;
use App\Modules\FreeProjects\Support\Projects;
use App\Modules\FreeProjects\Tests\FreeSetup;
use App\Modules\FreeTeam\Models\FreeTeamPerson;
use App\Modules\FreeTeam\Support\Earnings;
use App\Modules\FreeTime\Models\FreeClock;
use App\Modules\FreeTime\Models\FreeTime;
use App\Modules\FreeTime\Support\ClockNews;
use App\Modules\FreeTime\Support\Minutes;
use App\Modules\FreeTime\Support\Time;
use App\Modules\FreeTime\Support\Week;
use App\Modules\Notifications\Models\Notification;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M47.01 Hours: the clock, typed ones, approving, what comes on an invoice, and who sees whose. Added by hand (batch 29). */
class FreeTimeTest extends TestCase
{
    use FreeSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFreelance();
    }

    private function refused(string $reason, Closure $do): void
    {
        try {
            $do();
        } catch (FreeException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('errors.', $e->userMessage());

            return;
        }

        $this->fail('Not refused: '.$reason);
    }

    public function test_hours_are_read_as_people_write_them(): void
    {
        foreach (['২ ঘণ্টা ৩০ মিনিট' => 150, '২ ঘন্টা ৩০ মিনিট' => 150, '2:30' => 150, '২:৩০' => 150, '২.৫' => 150, '2.25' => 135, '2' => 120, '45 min' => 45, '৪৫ মিনিট' => 45, '1h 5m' => 65, '2h' => 120, '0.01' => 1, '1 hour and 10 minutes' => 70, '১ ঘণ্টা' => 60] as $typed => $minutes) {
            $this->assertSame($minutes, Minutes::parse((string) $typed), (string) $typed);
        }

        foreach (['', 'abc', '2:75', '-2', '1.234', '2 days'] as $bad) {
            $this->assertNull(Minutes::parse($bad), $bad);
        }

        $this->assertSame('২ ঘণ্টা ৩০ মিনিট', Minutes::show(150));
        $this->assertSame(['2.33', '2.50', '0.02'], [Minutes::hours(140), Minutes::hours(150), Minutes::hours(1)]);
        $this->assertSame([65, 75, 90, 60], [Minutes::up(65, 0), Minutes::up(65, 15), Minutes::up(65, 30), Minutes::up(60, 30)]);
    }

    public function test_the_clock_runs_on_the_server_one_at_a_time(): void
    {
        $this->asFreeStaff();
        $this->post(route('panel.free_time.clock.start'), ['clock_project' => (string) $this->support->id, 'clock_words' => 'বাগ ঠিক করা', 'clock_billable' => '1'])->assertSessionHasNoErrors()->assertRedirect(route('panel.free_time.index'));
        $this->freeClock('2026-12-23 12:10');
        $this->get(route('panel.free_time.index'))->assertOk()->assertSee('১ ঘণ্টা ১০ মিনিট ধরে চলছে');
        // The same project again: nothing changes.
        $this->post(route('panel.free_time.clock.start'), ['clock_project' => (string) $this->support->id]);
        $this->assertSame(0, FreeTime::query()->count());
        // Another project: the first is written.
        $this->post(route('panel.free_time.clock.start'), ['clock_project' => (string) $this->website->id])->assertSessionHasNoErrors();
        $first = FreeTime::query()->sole();
        $this->assertSame([70, 'বাগ ঠিক করা', (string) $this->support->id, true, (string) $this->freeMember->id], [$first->minutes, $first->words, (string) $first->project_id, $first->billable, (string) $first->membership_id]);
        $this->assertSame(1, FreeClock::query()->count());
        $this->freeClock('2026-12-23 12:40');
        $this->post(route('panel.free_time.clock.stop'))->assertSessionHasNoErrors();
        $this->post(route('panel.free_time.clock.stop'))->assertSessionHasNoErrors();
        $this->assertSame([70, 30], FreeTime::query()->orderByDesc('minutes')->pluck('minutes')->all());
        $this->assertSame(0, FreeClock::query()->count());
    }

    public function test_a_forgotten_clock_counts_nothing_by_itself(): void
    {
        $this->post(route('panel.free_time.clock.start'), ['clock_project' => (string) $this->support->id, 'clock_billable' => '1']);
        $this->freeClock('2026-12-24 09:00');
        $this->get(route('panel.free_time.index'))->assertOk()->assertSee('হয়তো থামাতে ভুলে গেছেন')->assertSee('name="clock_hours"', false);
        $this->from(route('panel.free_time.index'))->post(route('panel.free_time.clock.stop'))->assertSessionHasErrors('hours');
        $this->from(route('panel.free_time.index'))->post(route('panel.free_time.clock.start'), ['clock_project' => (string) $this->website->id])->assertSessionHasErrors('hours');
        $this->assertSame(0, FreeTime::query()->count());
        $this->post(route('panel.free_time.clock.stop'), ['clock_hours' => '৩ ঘণ্টা'])->assertSessionHasNoErrors();
        $time = FreeTime::query()->sole();
        $this->assertSame([180, '2026-12-23'], [$time->minutes, $time->on_day->toDateString()]);

        $this->post(route('panel.free_time.clock.start'), ['clock_project' => (string) $this->support->id]);
        $this->post(route('panel.free_time.clock.drop'))->assertSessionHasNoErrors();
        $this->assertSame([1, 0], [FreeTime::query()->count(), FreeClock::query()->count()]);
    }

    public function test_the_person_is_told_once_of_a_forgotten_clock(): void
    {
        $this->asFreeStaff();
        $this->post(route('panel.free_time.clock.start'), ['clock_project' => (string) $this->support->id])->assertSessionHasNoErrors();
        $this->freeClock('2026-12-23 22:50');
        $this->assertSame(0, ClockNews::run());
        $this->freeClock('2026-12-23 23:05');
        $this->assertSame([1, 0], [ClockNews::run(), ClockNews::run()]);
        $note = Notification::query()->where('type', 'freelance.clock_open')->where('channel', Notification::IN_APP)->sole();
        $this->assertSame((string) $this->freeStaff->id, (string) $note->user_id);
        $this->assertStringNotContainsString('Support', $note->title.$note->body);
    }

    public function test_hours_typed_by_hand_with_bangla_digits_and_what_is_refused(): void
    {
        $this->asFreeStaff();
        $key = (string) Str::uuid();
        $form = ['form_key' => $key, 'project_id' => (string) $this->support->id, 'on_day' => '2026-12-22', 'hours' => '২ ঘণ্টা ৩০ মিনিট', 'words' => 'পাতা বানানো', 'billable' => '1'];
        $this->post(route('panel.free_time.store'), $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.free_time.index', ['week' => '2026-12-22']));
        $this->post(route('panel.free_time.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame(150, FreeTime::query()->sole()->minutes);
        $bad = fn (array $more, string $box) => $this->from(route('panel.free_time.index'))->post(route('panel.free_time.store'), $more + ['form_key' => (string) Str::uuid()] + $form)->assertSessionHasErrors($box);
        $bad(['hours' => 'অনেক'], 'hours');
        $bad(['hours' => '২৫'], 'hours');
        $bad(['hours' => '22'], 'hours');
        $bad(['on_day' => '2026-12-24'], 'on_day');
        $bad(['on_day' => '2026-09-01'], 'on_day');
        $bad(['project_id' => (string) Str::uuid()], 'project_id');
        $this->assertSame(1, FreeTime::query()->count());
        // For somebody else: only with the permission.
        $this->post(route('panel.free_time.store'), ['person' => 'm:'.$this->freeOwnerMember->id, 'form_key' => (string) Str::uuid()] + $form)->assertForbidden();
        // A cancelled project takes no hours.
        $this->asFreeOwner();
        Projects::move($this->schoolSite, FreeProject::CANCELLED, ['reason' => 'বাদ'], $this->freeUserId);
        $bad(['project_id' => (string) $this->schoolSite->id], 'project_id');
    }

    public function test_nobody_sees_or_changes_the_hours_of_somebody_else(): void
    {
        $owners = $this->freeHours($this->website, 95, more: ['words' => 'গোপন কাজ']);
        $this->asFreeStaff();
        $mine = $this->freeHours($this->support, 60, member: $this->freeMember);
        $this->get(route('panel.free_time.index', ['week' => '2026-12-20']))->assertOk()->assertSee('১:০০')->assertDontSee('গোপন কাজ');
        $this->get(route('panel.free_time.edit', $owners))->assertNotFound();
        $this->put(route('panel.free_time.update', $owners), ['project_id' => (string) $this->website->id, 'on_day' => '2026-12-20', 'hours' => '1'])->assertNotFound();
        $this->delete(route('panel.free_time.destroy', $owners))->assertNotFound();
        $this->get(route('panel.free_time.all'))->assertForbidden();
        $this->post(route('panel.free_time.approve'), ['who' => 'm:'.$this->freeMember->id, 'week' => '2026-12-20', 'approve' => 1])->assertForbidden();
        // The page of a project gives the sum, not the people.
        $this->get(route('panel.free_projects.show', $this->website))->assertOk()->assertSee('১ ঘণ্টা ৩৫ মিনিট')->assertDontSee('>'.$this->freeOwnerMember->name.'<', false);
        $this->get(route('panel.free_time.edit', $mine))->assertOk();
        $this->put(route('panel.free_time.update', $mine), ['project_id' => (string) $this->website->id, 'on_day' => '2026-12-21', 'hours' => '১.৫'])->assertSessionHasNoErrors();
        $this->assertSame([90, false, (string) $this->website->id], [$mine->refresh()->minutes, $mine->billable, (string) $mine->project_id]);
        $this->delete(route('panel.free_time.destroy', $mine))->assertSessionHasNoErrors();
        $this->asNewFreeStaff('viewer');
        $this->get(route('panel.free_time.index'))->assertForbidden();
        $this->signInOwner('freelancer');
        $this->get(route('panel.free_time.edit', $owners))->assertNotFound();
    }

    public function test_a_week_is_approved_person_by_person_and_then_fixed(): void
    {
        $a = $this->freeHours($this->support, 60, '2026-12-20', $this->freeMember);
        $b = $this->freeHours($this->support, 30, '2026-12-22', $this->freeMember);
        $old = $this->freeHours($this->support, 45, '2026-12-18', $this->freeMember);
        $mine = $this->freeHours($this->support, 15, '2026-12-22');
        $who = 'm:'.$this->freeMember->id;
        $this->get(route('panel.free_time.all', ['week' => '2026-12-23']))->assertOk()->assertSee($this->freeMember->name)->assertSee('অনুমোদন বাকি ১ ঘণ্টা ৩০ মিনিট');
        $this->post(route('panel.free_time.approve'), ['who' => $who, 'week' => '2026-12-19', 'approve' => 1])->assertSessionHasNoErrors();
        $this->assertSame([true, true, false, false], [$a->refresh()->isApproved(), $b->refresh()->isApproved(), $old->refresh()->isApproved(), $mine->refresh()->isApproved()]);
        $this->refused('time_fixed', fn () => Time::change($a, ['on_day' => '2026-12-20', 'minutes' => 10]));
        $this->refused('time_fixed', fn () => Time::remove($a));
        $this->get(route('panel.free_time.edit', $a))->assertRedirect();
        Time::billed([(string) $a->id], (string) Str::uuid());
        $this->from(route('panel.free_time.all'))->post(route('panel.free_time.approve'), ['who' => $who, 'week' => '2026-12-19', 'approve' => 0])->assertSessionHasErrors('time');
        Time::billed([(string) $a->id], null);
        $this->post(route('panel.free_time.approve'), ['who' => $who, 'week' => '2026-12-19', 'approve' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($a->refresh()->isApproved());
    }

    public function test_what_may_come_on_an_invoice(): void
    {
        $a = $this->freeHours($this->support, 125, '2026-12-20', more: ['words' => 'fix']);
        $b = $this->freeHours($this->support, 20, '2026-12-20', $this->freeMember, true, ['words' => 'test']);
        $this->freeHours($this->support, 30, '2026-12-21', more: ['billable' => false]);
        $c = $this->freeHours($this->support, 60, '2026-12-22');
        $ids = fn ($rows) => $rows->map(fn ($t) => (string) $t->id)->all();
        $this->assertSame([(string) $a->id, (string) $b->id, (string) $c->id], $ids(Time::unbilled($this->support)));
        $this->assertCount(2, Time::unbilled($this->support, '2026-12-21'));
        $lines = Time::lines($this->support, Time::unbilled($this->support), false, 'en');
        $this->assertSame(['2.42', '1.00'], array_column($lines, 'qty'));
        $this->assertSame([20_00, 'time', [(string) $a->id, (string) $b->id]], [$lines[0]['price_minor'], $lines[0]['source'], $lines[0]['source_ids']]);
        $this->assertStringContainsString('fix; test', $lines[0]['words']);
        $this->freeSet(['round_minutes' => 30, 'approve_first' => true]);
        $this->assertSame([(string) $b->id], $ids(Time::unbilled($this->support)));
        $this->freeSet(['approve_first' => false]);
        $one = Time::lines($this->support, Time::unbilled($this->support), true, 'en');
        $this->assertCount(1, $one);
        $this->assertSame('3.50', $one[0]['qty']);
        $invoice = (string) Str::uuid();
        Time::billed($one[0]['source_ids'], $invoice);
        $this->assertCount(0, Time::unbilled($this->support));
        $this->refused('billed_already', fn () => Time::billed([(string) $a->id], (string) Str::uuid()));
        Time::billed([(string) $a->id], null);
        $this->assertCount(1, Time::unbilled($this->support));
    }

    public function test_approved_minutes_of_a_person_of_the_team(): void
    {
        $rana = $this->freeParty('রানা', null, 'worker');
        $add = fn (array $who, int $minutes, string $day) => Time::add($this->support, $who + ['on_day' => $day, 'minutes' => $minutes], $this->freeUserId);
        $one = $add(['party_id' => (string) $rana->id], 60, '2026-12-10');
        $two = $add(['party_id' => (string) $rana->id], 40, '2026-12-12');
        $add(['party_id' => (string) $rana->id], 500, '2026-12-11');
        $this->assertSame('রানা', $one->person_name);
        Time::approve([$one, $two], true, $this->freeUserId);
        $count = fn (string $from = '2026-12-01', string $until = '2026-12-31') => Time::approved($this->support, (string) $rana->id, $from, $until);
        $this->assertSame(100, $count());
        $this->assertSame(60, $count('2026-12-10', '2026-12-11'));
        // Tied to a login in FreeTeam: the own hours count too.
        DB::table('free_team_people')->insert(['id' => (string) Str::uuid(), 'business_id' => $this->agency->id, 'party_id' => $rana->id, 'kind' => 'member', 'membership_id' => $this->freeMember->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->freeHours($this->support, 25, '2026-12-13', $this->freeMember, true);
        $this->assertSame(125, $count());
        // Pay was worked out from these hours: they stay approved.
        $person = FreeTeamPerson::query()->where('party_id', $rana->id)->sole();
        $earned = Earnings::write($this->support, $person, null, ['basis' => 'hours', 'day' => '2026-12-23', 'key' => (string) Str::uuid(), 'hour' => 300_00], $this->freeUserId);
        $this->refused('time_paid', fn () => Time::approve([$one], false, $this->freeUserId));
        $this->assertTrue($one->refresh()->isApproved());
        Earnings::undo($earned, 'ভুল হয়েছে', $this->freeUserId);
        $this->assertSame(1, Time::approve([$one], false, $this->freeUserId));
        $this->refused('person', fn () => $add(['party_id' => (string) Str::uuid()], 5, '2026-12-10'));
        // The owner writes for somebody without a login on the page of everybody.
        $this->post(route('panel.free_time.store'), ['person' => 'p:'.$rana->id, 'form_key' => (string) Str::uuid(), 'project_id' => (string) $this->support->id, 'on_day' => '2026-12-22', 'hours' => '১', 'billable' => '1'])->assertSessionHasNoErrors()->assertRedirect(route('panel.free_time.all', ['week' => '2026-12-22']));
        $this->assertSame(1, FreeTime::query()->where('party_id', $rana->id)->where('on_day', '2026-12-22')->count());
    }

    public function test_a_week_goes_from_saturday_to_friday(): void
    {
        $week = Week::of('2026-12-23');
        $this->assertSame(['2026-12-19', '2026-12-25', '2026-12-12', null, true], [$week->from, $week->until, $week->before, $week->after, $week->isNow]);
        $this->assertSame(['2026-12-12', '2026-12-19'], [Week::of('2026-12-18')->from, Week::of('2026-12-18')->after]);
        $this->assertTrue(Week::of('2026-02-31')->isNow);
        $this->assertTrue(Week::of(['x'])->isNow);
    }

    public function test_english_without_a_missing_word(): void
    {
        $time = $this->freeHours($this->support, 60);

        foreach ([route('panel.free_time.index', ['week' => '2026-12-20']), route('panel.free_time.all', ['week' => '2026-12-20']), route('panel.free_time.edit', $time)] as $url) {
            $html = $this->withSession(['locale' => 'en'])->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\b(free_time|free_projects|ui)\.[a-z_]+/', preg_replace('/(href|action|src)="[^"]*"/', '', $html), $url);
        }

        $keys = fn (string $l) => array_keys(Arr::dot(require app_path("Modules/FreeTime/lang/{$l}/free_time.php")));
        $this->assertSame($keys('bn'), $keys('en'));
    }

    /** Batch 31: hours of one person wait for each other, also on two projects, before the day is added up. */
    public function test_the_hours_of_one_person_wait_for_each_other(): void
    {
        $asked = [];
        \Illuminate\Support\Facades\DB::listen(function ($q) use (&$asked) {
            str_contains($q->sql, 'pg_advisory_xact_lock') && $asked[] = $q->bindings[0];
            str_contains($q->sql, 'sum("minutes")') && $asked[] = 'sum';
        });
        $member = (string) \App\Support\Access\CurrentBusiness::membership()->getKey();
        Time::add($this->support, ['membership_id' => $member, 'on_day' => '2026-12-20', 'minutes' => 60], $this->freeUserId);
        $this->assertSame(['free.time:'.$member, 'sum'], $asked);
    }
}
