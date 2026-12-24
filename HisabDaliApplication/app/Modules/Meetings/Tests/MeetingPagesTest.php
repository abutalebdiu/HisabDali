<?php

namespace App\Modules\Meetings\Tests;

use App\Modules\Committees\Support\Committees;
use App\Modules\Committees\Support\Seats;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopMembers\Tests\CoopSetup;
use App\Modules\Meetings\Models\Meeting;
use App\Modules\Meetings\Models\MeetingDecision;
use App\Modules\Meetings\Support\Meetings;
use App\Modules\Meetings\Support\MeetingSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

/** M49.06 The pages of meetings from the call to approved minutes, in an association. Began with "php artisan hisab:crud meetings", then by hand (batch 31). */
class MeetingPagesTest extends TestCase
{
    use CoopSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCoop();
    }

    /** @param array<string, mixed> $data */
    private function summon(array $data = []): Meeting
    {
        return Meetings::save($this->coop, null, $data + ['kind' => 'general', 'day' => '2026-12-22', 'hour' => '16:30', 'place' => 'সমিতির অফিস', 'agenda' => ['গত বছরের হিসাব', 'নতুন অফিস']], $this->coopUserId);
    }

    /** The first three of five came. */
    private function held(): Meeting
    {
        return Meetings::hold($this->summon(), ['came' => [(string) $this->members[1]->getKey(), (string) $this->members[2]->getKey(), (string) $this->members[3]->getKey()], 'chair_id' => (string) $this->members[1]->getKey(), 'writer_words' => 'হিসাবরক্ষক']);
    }

    public function test_call_a_meeting_with_a_number_an_agenda_and_a_notice(): void
    {
        $this->get(route('panel.meetings.index'))->assertOk()->assertSee('এখনো কোনো সভা লেখা হয়নি');
        $this->get(route('panel.meetings.create'))->assertOk()->assertSee('সব সদস্য');
        $this->post(route('panel.meetings.store'), [])->assertSessionHasErrors(['kind', 'day']);
        $this->post(route('panel.meetings.store'), ['kind' => 'other', 'day' => '2026-12-30', 'hour' => '25:00', 'agenda' => str_repeat('ক', 301)])->assertSessionHasErrors(['kind_words', 'hour', 'agenda']);
        $form = ['kind' => 'annual', 'number' => '১২', 'day' => '2026-12-30', 'hour' => '16:30', 'place' => 'স্কুল মাঠ', 'agenda' => "১. গত বছরের হিসাব\n\n- লভ্যাংশ\r\nবিবিধ", 'notes' => 'সাথে পাসবই আনবেন', 'form_key' => (string) Str::uuid()];
        $this->post(route('panel.meetings.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.meetings.store'), $form)->assertSessionHasNoErrors();
        $meeting = Meeting::query()->sole();
        $this->assertSame([12, 'members', ['গত বছরের হিসাব', 'লভ্যাংশ', 'বিবিধ']], [$meeting->number, $meeting->invites, $meeting->points->pluck('title')->all()]);
        $this->get(route('panel.meetings.show', $meeting))->assertOk()->assertSee('বার্ষিক সাধারণ সভা নং ১২')->assertSee('বিকাল ৪:৩০')->assertSee('এখন ৫ জন');
        $this->get(route('panel.meetings.call', $meeting))->assertOk()->assertSee('দিন: বুধবার, ৩০-১২-২০২৬')->assertSee('৩. বিবিধ')->assertSee('আব্দুল করিম')->assertSee('SMS বন্ধ আছে')->assertDontSee('01711000501')->assertDontSee('০১৭১১০০০৫০১');
        $this->get(route('panel.meetings.call.print', $meeting))->assertOk()->assertSee('স্কুল মাঠ')->assertSee('সাথে পাসবই আনবেন');
        // The next one of the kind; a number is given once.
        $this->from(route('panel.meetings.create'))->post(route('panel.meetings.store'), ['kind' => 'annual', 'number' => '12', 'day' => '2027-01-05'])->assertSessionHasErrors('number');
        $this->assertSame([13, 1], [Meetings::nextNumber($this->coop, 'annual'), Meetings::nextNumber($this->coop, 'general')]);
        $this->get(route('panel.meetings.edit', $meeting))->assertOk()->assertSee("গত বছরের হিসাব\nলভ্যাংশ\nবিবিধ", false);
        $this->put(route('panel.meetings.update', $meeting), ['kind' => 'general', 'number' => '12', 'day' => '2026-12-31', 'hour' => '', 'agenda' => 'এক'])->assertSessionHasNoErrors();
        $this->assertSame(['general', 1, null, 1], [($meeting = $meeting->fresh())->kind, $meeting->number, $meeting->hour, $meeting->points()->count()]);
        $this->get(route('panel.meetings.index', ['kind' => 'annual']))->assertOk()->assertDontSee(route('panel.meetings.show', $meeting));
        // It does not take place, then it does, then it goes.
        $this->post(route('panel.meetings.cancel', $meeting), [])->assertSessionHasErrors('cancel_words');
        $this->post(route('panel.meetings.cancel', $meeting), ['cancel_words' => 'বৃষ্টি'])->assertSessionHasNoErrors();
        $this->get(route('panel.meetings.show', $meeting))->assertSee('কারণ: বৃষ্টি')->assertSee('আবার ডাকুন');
        $this->get(route('panel.meetings.came', $meeting))->assertRedirect(route('panel.meetings.show', $meeting));
        $this->post(route('panel.meetings.reopen', $meeting))->assertSessionHasNoErrors();
        $this->assertSame('planned', $meeting->fresh()->state);
        $this->delete(route('panel.meetings.destroy', $meeting))->assertRedirect(route('panel.meetings.index'));
        $this->assertSame(0, Meeting::query()->count());
    }

    public function test_who_came_what_was_said_and_decided_until_the_minutes_are_approved(): void
    {
        $meeting = $this->summon();
        $page = $this->get(route('panel.meetings.came', $meeting))->assertOk()->assertSee('সবাই এসেছেন')->assertSee('নুরুল ইসলাম');
        $this->assertSame(5, substr_count($page->getContent(), 'name="came[]"'));
        $this->put(route('panel.meetings.came.save', $meeting), ['day' => '2026-12-24'])->assertSessionHasErrors('day');
        $came = [(string) $this->members[1]->getKey(), (string) $this->members[4]->getKey()];
        $this->put(route('panel.meetings.came.save', $meeting), ['day' => '2026-12-22', 'hour' => '17:00', 'came' => $came, '_ticks' => ['came'], 'guests' => '২', 'guests_words' => 'চেয়ারম্যান সাহেব ও শিক্ষক', 'chair_id' => $came[0], 'writer_words' => 'হিসাবরক্ষক'])->assertRedirect(route('panel.meetings.minutes', $meeting));
        $meeting->refresh();
        $this->assertSame(['held', 5, 2, 2, null, '17:00'], [$meeting->state, $meeting->called_count, $meeting->came_count, $meeting->guests, $meeting->quorum_least, $meeting->hour]);
        $this->get(route('panel.meetings.show', $meeting))->assertOk()->assertSee('৫ জনের মধ্যে ২ জন এসেছেন')->assertSee('আব্দুল করিম, সালমা খাতুন')->assertSee('হিসাবরক্ষক')->assertSee('চেয়ারম্যান সাহেব');
        $this->put(route('panel.meetings.came.save', $meeting), ['day' => '2026-12-22', 'all' => '1'])->assertRedirect(route('panel.meetings.show', $meeting));
        $this->assertSame(5, $meeting->fresh()->came_count);

        [$first, $second] = $meeting->points->all();
        $this->get(route('panel.meetings.minutes', $meeting))->assertOk()->assertSee('১. গত বছরের হিসাব');
        $this->put(route('panel.meetings.minutes.save', $meeting), ['points' => [(string) $first->getKey() => 'হিসাব পড়ে শোনানো হলো'], 'more' => [['title' => 'রাস্তার আলো', 'words' => 'সবাই চান'], ['title' => '', 'words' => ''], ['title' => '', 'words' => '']], 'next' => '1'])->assertRedirect(route('panel.meetings.decisions.create', $meeting));
        $this->assertSame(['হিসাব পড়ে শোনানো হলো', null, 'সবাই চান'], $meeting->points()->pluck('words')->all());
        $this->put(route('panel.meetings.minutes.save', $meeting), ['more' => [['title' => '', 'words' => 'কী নিয়ে']]])->assertSessionHasErrors('more.0.title');

        $this->get(route('panel.meetings.decisions.create', $meeting))->assertOk()->assertSee('কে কোন পক্ষে ছিলেন, লেখা হয় না');
        $this->post(route('panel.meetings.decisions.store', $meeting), ['vote' => 'all'])->assertSessionHasErrors('words');
        $one = ['words' => 'রাস্তায় দুটো বাতি লাগানো হবে', 'vote' => 'count', 'votes_for' => '৪', 'votes_against' => '৫', 'form_key' => (string) Str::uuid()];
        $this->post(route('panel.meetings.decisions.store', $meeting), $one)->assertSessionHasErrors('votes_for');
        $one = ['votes_against' => '১', 'party_id' => $came[0], 'until_on' => '2026-12-31'] + $one;
        $this->post(route('panel.meetings.decisions.store', $meeting), $one)->assertRedirect(route('panel.meetings.show', $meeting));
        $this->post(route('panel.meetings.decisions.store', $meeting), $one)->assertSessionHasNoErrors();
        $this->post(route('panel.meetings.decisions.store', $meeting), ['words' => 'গত বছরের হিসাব অনুমোদন হলো', 'vote' => 'all', 'nothing' => '1', 'until_on' => '2026-12-31', 'next' => '1'])->assertRedirect(route('panel.meetings.decisions.create', $meeting));
        [$lamp, $books] = MeetingDecision::query()->orderBy('serial')->get()->all();
        $this->assertSame(['২০২৬/১', 'open', 4, 1, 0, false], [$lamp->numberLabel(), $lamp->state, $lamp->votes_for, $lamp->votes_against, $lamp->votes_none, $lamp->all_agreed]);
        $this->assertSame(['২০২৬/২', 'done', null, true], [$books->numberLabel(), $books->state, $books->until_on, $books->all_agreed]);
        $this->get(route('panel.meetings.show', $meeting))->assertSee('পক্ষে ৪, বিপক্ষে ১, ভোট দেননি ০')->assertSee('সবাই একমত');
        $this->get(route('panel.meetings.decisions.edit', $lamp))->assertOk()->assertSee('রাস্তায় দুটো বাতি');
        $this->put(route('panel.meetings.decisions.update', $lamp), ['words' => 'রাস্তায় তিনটা বাতি লাগানো হবে', 'vote' => 'all', 'who_words' => 'কোষাধ্যক্ষ', 'until_on' => '2026-12-21'])->assertSessionHasErrors('until_on');
        $this->put(route('panel.meetings.decisions.update', $lamp), ['words' => 'রাস্তায় তিনটা বাতি লাগানো হবে', 'vote' => 'all', 'who_words' => 'কোষাধ্যক্ষ', 'until_on' => '2026-12-22'])->assertSessionHasNoErrors();
        $this->assertSame([null, 'কোষাধ্যক্ষ', true, null], [($lamp = $lamp->fresh())->party_id, $lamp->who_words, $lamp->all_agreed, $lamp->votes_for]);

        // On paper: a draft first, lines to sign on wish.
        $this->get(route('panel.meetings.print', $meeting))->assertOk()->assertSee('খসড়া')->assertSee('রাস্তায় তিনটা বাতি')->assertSee('হিসাব পড়ে শোনানো হলো')->assertDontSee('<th style="width:40%">সই', false);
        $this->get(route('panel.meetings.print', ['meeting' => $meeting, 'sign' => 1]))->assertOk()->assertSee('<th style="width:40%">সই', false);

        $this->post(route('panel.meetings.approve', $meeting), ['approved_on' => '2026-12-21'])->assertSessionHasErrors('approved_on');
        $this->post(route('panel.meetings.approve', $meeting), ['approved_on' => '2026-12-23', 'approved_words' => 'কমিটির সভায়'])->assertSessionHasNoErrors();
        $this->get(route('panel.meetings.show', $meeting))->assertOk()->assertSee('কার্যবিবরণী অনুমোদিত')->assertSee('কমিটির সভায়')->assertDontSee(route('panel.meetings.decisions.edit', $lamp));
        $this->get(route('panel.meetings.print', $meeting))->assertDontSee('খসড়া');

        // Nothing in them changes any more, by no way.
        foreach ([['get', 'minutes', $meeting], ['get', 'came', $meeting], ['get', 'edit', $meeting], ['get', 'decisions.create', $meeting], ['get', 'decisions.edit', $lamp]] as [$how, $route, $of]) {
            $this->{$how}(route('panel.meetings.'.$route, $of))->assertRedirect(route('panel.meetings.show', $meeting));
        }
        $this->put(route('panel.meetings.minutes.save', $meeting), ['points' => [(string) $second->getKey() => 'পরে লেখা']])->assertSessionHas('error');
        $this->put(route('panel.meetings.came.save', $meeting), ['day' => '2026-12-22'])->assertSessionHas('error');
        $this->put(route('panel.meetings.decisions.update', $lamp), ['words' => 'অন্য কথা', 'vote' => 'all'])->assertSessionHas('error');
        $this->delete(route('panel.meetings.decisions.destroy', $lamp))->assertSessionHas('error');
        $this->delete(route('panel.meetings.destroy', $meeting))->assertSessionHas('error');
        $this->post(route('panel.meetings.not_yet', $meeting))->assertSessionHas('error');
        $this->assertSame(['রাস্তায় তিনটা বাতি লাগানো হবে', null, 5], [$lamp->fresh()->words, $second->fresh()->words, $meeting->fresh()->came_count]);

        // Whether it was done is written later too; back only with a reason that stands in the change log.
        $this->post(route('panel.meetings.decisions.state', $lamp), ['state' => 'done'])->assertSessionHas('success');
        $this->post(route('panel.meetings.reopen', $meeting))->assertSessionHasErrors('reopen_words');
        $this->post(route('panel.meetings.reopen', $meeting), ['reopen_words' => 'নামে ভুল ছিল'])->assertSessionHasNoErrors();
        $this->assertSame('held', $meeting->fresh()->state);
        $log = DB::table('audit_logs')->where('event', 'community.association.meeting.reopened')->sole();
        $this->assertStringContainsString('নামে ভুল ছিল', json_encode($log, JSON_UNESCAPED_UNICODE).json_encode(json_decode((string) ($log->meta ?? '{}'), true), JSON_UNESCAPED_UNICODE));
        $this->delete(route('panel.meetings.decisions.destroy', $lamp))->assertSessionHas('success');
        $this->assertSame(1, MeetingDecision::query()->count());
        // Names of who came never stand in the change log.
        $this->assertStringNotContainsString('সালমা', DB::table('audit_logs')->where('event', 'like', '%.meeting.%')->get()->toJson(JSON_UNESCAPED_UNICODE));
    }

    public function test_the_list_of_decisions(): void
    {
        $meeting = $this->held();
        foreach ([['জমি মাপা', '2026-12-23'], ['বই ছাপা', null], ['ঘর রং করা', '2027-01-20']] as [$words, $until]) {
            $this->post(route('panel.meetings.decisions.store', $meeting), ['words' => $words, 'vote' => 'all', 'who_words' => $words === 'বই ছাপা' ? 'সম্পাদক' : null, 'until_on' => $until])->assertSessionHasNoErrors();
        }
        $this->coopClock('2026-12-25 10:00');
        $of = fn (array $q = []) => $this->get(route('panel.meetings.decisions.index', $q))->assertOk();
        $of()->assertSeeInOrder(['জমি মাপা', 'ঘর রং করা', 'বই ছাপা'])->assertSee('সময় পার হয়েছে');
        $of(['show' => 'late'])->assertSee('জমি মাপা')->assertDontSee('ঘর রং করা');
        $of(['q' => 'সম্পাদক'])->assertSee('বই ছাপা')->assertDontSee('জমি মাপা');
        $of(['q' => '২০২৬/৩'])->assertSee('ঘর রং করা')->assertDontSee('জমি মাপা');
        $first = MeetingDecision::query()->where('serial', 1)->sole();
        $this->from(route('panel.meetings.decisions.index'))->post(route('panel.meetings.decisions.state', $first), ['state' => 'dropped'])->assertSessionHasErrors('state_words');
        $this->post(route('panel.meetings.decisions.state', $first), ['state' => 'dropped', 'state_words' => 'জমি বিক্রি হয়ে গেছে'])->assertSessionHasNoErrors();
        $of()->assertSeeInOrder(['ঘর রং করা', 'বই ছাপা', 'জমি মাপা'])->assertSee('জমি বিক্রি হয়ে গেছে');
        $of(['show' => 'open'])->assertDontSee('জমি মাপা');
        $of(['show' => 'done'])->assertSee('জমি মাপা')->assertDontSee('বই ছাপা');
        $this->post(route('panel.meetings.decisions.state', $first), ['state' => 'open'])->assertSessionHasNoErrors();
        $this->assertSame(['open', null], [$first->fresh()->state, $first->fresh()->state_on]);
    }

    public function test_how_many_must_come(): void
    {
        // Not registered and no rule of its own: nothing is said.
        $this->assertNull($this->held()->quorum_least);
        // Its own share, for others.
        $this->put(route('panel.meetings.settings.save'), ['quorum_general' => '৫০', 'quorum_committee' => '', 'decision_news' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(['sms' => false, 'decision_news' => true, 'quorum_general' => 50, 'quorum_committee' => null], MeetingSettings::of($this->coop->fresh()));
        $this->openBusinessAs($this->coopOwner, $this->coop->refresh());
        $this->assertSame(3, $this->held()->quorum_least);
        // A registered cooperative goes by section 17: a third of up to 100.
        CoopSettings::save($this->coop, ['kind' => CoopSettings::REGISTERED]);
        $meeting = $this->summon(['kind' => 'annual']);
        $this->get(route('panel.meetings.came', $meeting))->assertSee('৫ জনের মধ্যে অন্তত ২ জন আসতে হবে')->assertSee('১৭ ধারা');
        // Too few came: a word, no refusal.
        $this->put(route('panel.meetings.came.save', $meeting), ['day' => '2026-12-22', 'came' => [(string) $this->members[1]->getKey()]])->assertSessionHasNoErrors();
        $this->get(route('panel.meetings.show', $meeting))->assertSee('অন্তত ২ জন দরকার ছিল')->assertSee('৩৬ ধারা')->assertSee('আইনজীবীর কাছে');
        foreach ([[100, 34], [101, 26], [999, 250], [1000, 200]] as [$members, $least]) {
            $row = Meetings::hold($this->summon(['kind' => 'special', 'who' => 'nobody']), ['called_count' => $members, 'came_count' => 30]);
            $this->assertSame($least, $row->quorum_least);
        }
        $meeting = $this->summon(['who' => 'nobody']);
        $this->get(route('panel.meetings.came', $meeting))->assertOk()->assertSee('নামের তালিকা নেই');
        $this->put(route('panel.meetings.came.save', $meeting), ['day' => '2026-12-22', 'called_count' => '১০', 'came_count' => '১১'])->assertSessionHasErrors('came_count');
    }

    public function test_a_list_that_is_too_long_becomes_a_number(): void
    {
        config(['hisabdali.meetings.list_max' => 4]);
        $meeting = $this->summon();
        $this->get(route('panel.meetings.came', $meeting))->assertOk()->assertSee('তালিকায় ৫ জন')->assertDontSee('name="came[]"', false);
        $this->get(route('panel.meetings.call', $meeting))->assertOk()->assertSee('আরও ১ জন আছেন');
        $this->put(route('panel.meetings.came.save', $meeting), ['day' => '2026-12-22', 'called_count' => '5', 'came_count' => '4'])->assertSessionHasNoErrors();
        $this->assertSame([4, 0], [$meeting->fresh()->came_count, $meeting->people()->count()]);
    }

    public function test_a_meeting_of_the_committee_calls_its_people(): void
    {
        $this->from(route('panel.meetings.create'))->post(route('panel.meetings.store'), ['kind' => 'committee', 'day' => '2026-12-23'])->assertSessionHasErrors('who');
        $committee = Committees::save($this->coop, null, ['name' => 'পরিচালনা কমিটি', 'kind' => 'managing', 'from_on' => '2026-11-01'], $this->coopUserId);
        Seats::add($committee, ['party_id' => (string) $this->members[2]->getKey(), 'post' => 'president'], $this->coopUserId);
        Seats::add($committee, ['party_id' => (string) $this->members[3]->getKey(), 'post' => 'treasurer'], $this->coopUserId);
        $this->post(route('panel.meetings.store'), ['kind' => 'committee', 'day' => '2026-12-23'])->assertSessionHasNoErrors();
        $meeting = Meeting::query()->sole();
        $this->assertSame([(string) $committee->getKey(), 'committee'], [(string) $meeting->committee_id, $meeting->invites]);
        $this->get(route('panel.meetings.came', $meeting))->assertSeeInOrder(['রহিমা বেগম', 'সভাপতি', 'জসিম উদ্দিন', 'কোষাধ্যক্ষ'])->assertDontSee('আব্দুল করিম');
        $this->put(route('panel.meetings.came.save', $meeting), ['day' => '2026-12-23', 'all' => '1'])->assertSessionHasNoErrors();
        $this->get(route('panel.meetings.print', $meeting))->assertSee('রহিমা বেগম (সভাপতি)');
        // Marked by mistake: back, as long as nothing was decided.
        $this->post(route('panel.meetings.not_yet', $meeting))->assertSessionHas('success');
        $this->assertSame(['planned', 0, null], [$meeting->fresh()->state, $meeting->people()->count(), $meeting->fresh()->came_count]);
        // For other modules: only what took place, and what was chosen before.
        $this->assertSame([], Meetings::options($this->coop));
        $this->assertCount(1, Meetings::options($this->coop, (string) $meeting->getKey()));
        $this->assertNull(Meetings::held($this->coop, (string) $meeting->getKey()));
        $held = $this->held();
        $this->assertSame([(string) $held->getKey() => 'সাধারণ সভা নং ১, ২২-১২-২০২৬'], Meetings::options($this->coop));
        $this->view('meetings::partials.pick', ['errors' => new ViewErrorBag])->assertSee('name="meeting_id"', false)->assertSee('সাধারণ সভা নং ১');
    }

    public function test_who_may_do_what_and_nothing_of_another_business(): void
    {
        $meeting = $this->held();
        $this->asCoopStaff('viewer');
        $this->get(route('panel.meetings.index'))->assertOk()->assertDontSee(route('panel.meetings.create'));
        $this->get(route('panel.meetings.show', $meeting))->assertOk()->assertDontSee('সিদ্ধান্ত লিখুন');
        $this->get(route('panel.meetings.call', $this->summon(['day' => '2026-12-28'])))->assertOk();
        $this->get(route('panel.meetings.create'))->assertForbidden();
        $this->put(route('panel.meetings.came.save', $meeting), ['day' => '2026-12-22'])->assertForbidden();
        $this->post(route('panel.meetings.approve', $meeting), ['approved_on' => '2026-12-23'])->assertForbidden();
        $this->post(route('panel.meetings.sms', $meeting))->assertForbidden();
        $this->asCoopStaff('data_entry', ['community.association.meeting.view']);
        $this->get(route('panel.meetings.show', $meeting))->assertForbidden();
        $this->get(route('panel.meetings.decisions.index'))->assertForbidden();
        $this->signInOwner('cooperative');
        $this->get(route('panel.meetings.show', $meeting))->assertNotFound();
        $this->get(route('panel.meetings.index'))->assertOk()->assertDontSee('সাধারণ সভা নং ১');
        // A kind of business without any of the four modules.
        $this->signInOwner('retail');
        $this->assertNotSame(200, $this->get(route('panel.meetings.index'))->getStatusCode());
    }

    public function test_every_page_in_english(): void
    {
        $this->coopOwner->forceFill(['locale' => 'en'])->save();
        CoopSettings::save($this->coop, ['kind' => CoopSettings::REGISTERED]);
        $meeting = $this->held();
        $this->post(route('panel.meetings.decisions.store', $meeting), ['words' => 'রং করা', 'vote' => 'count', 'votes_for' => '2', 'votes_against' => '1', 'until_on' => '2026-12-22'])->assertSessionHasNoErrors();
        $plan = $this->summon(['day' => '2026-12-30', 'kind' => 'annual']);
        $decision = MeetingDecision::query()->sole();
        app()->setLocale('en');

        foreach ([route('panel.meetings.index'), route('panel.meetings.create'), route('panel.meetings.settings'), route('panel.meetings.show', $meeting), route('panel.meetings.came', $meeting), route('panel.meetings.minutes', $meeting), route('panel.meetings.print', ['meeting' => $meeting, 'sign' => 1]), route('panel.meetings.show', $plan), route('panel.meetings.edit', $plan), route('panel.meetings.call', $plan), route('panel.meetings.call.print', $plan), route('panel.meetings.came', $plan), route('panel.meetings.decisions.index'), route('panel.meetings.decisions.create', $meeting), route('panel.meetings.decisions.edit', $decision)] as $url) {
            $html = $this->withSession(['locale' => 'en'])->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/(?<![\w.\/])(meetings|committees)\.[a-z_]+(\.[a-z_]+)*(?![\w\/])/', strip_tags(preg_replace('#<(script|style).*?</\1>#s', '', $html)), $url);
        }

        $this->assertSame($this->shape(require base_path('app/Modules/Meetings/lang/bn/meetings.php')), $this->shape(require base_path('app/Modules/Meetings/lang/en/meetings.php')));
        $this->assertSame($this->shape(require base_path('app/Modules/Committees/lang/bn/committees.php')), $this->shape(require base_path('app/Modules/Committees/lang/en/committees.php')));
    }

    /** Keys and the values in the words. @param array<mixed> $words @return array<string, list<string>> */
    private function shape(array $words): array
    {
        $flat = Arr::dot($words);
        ksort($flat);

        return array_map(function ($w) {
            preg_match_all('/:[a-z]+/', (string) $w, $m);
            sort($m[0]);

            return array_values(array_unique($m[0]));
        }, $flat);
    }

    public function test_the_list_of_members_is_not_shown_through_a_meeting(): void
    {
        $held = $this->held();
        $coming = $this->summon(['day' => '2026-12-28']);
        $pages = [route('panel.meetings.call', $coming), route('panel.meetings.show', $held), route('panel.meetings.print', $held)];
        // Whoever may only look at meetings, not at members, sees how many.
        $this->asCoopStaff('viewer');

        foreach ($pages as $url) {
            $this->get($url)->assertOk()->assertDontSee('রহিমা বেগম');
        }

        $this->get($pages[0])->assertSee('সদস্যদের নাম দেখার অনুমতি নেই');
        $this->asCoopStaff('data_entry');

        foreach ($pages as $url) {
            $this->get($url)->assertOk()->assertSee('রহিমা বেগম');
        }
    }

    public function test_an_agenda_that_is_no_text_is_refused(): void
    {
        $this->post(route('panel.meetings.store'), ['kind' => 'general', 'day' => '2026-12-28', 'agenda' => ['x' => ['y']]])->assertSessionHasErrors('agenda');
    }
}
