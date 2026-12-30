<?php

namespace App\Modules\Meetings\Tests;

use App\Models\Document;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\CoopMembers\Tests\CoopSetup;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Documents\Support\DocumentOwners;
use App\Modules\Documents\Support\DocumentVisibility;
use App\Modules\Meetings\Database\Seeders\MeetingDemo;
use App\Modules\Meetings\Models\Meeting;
use App\Modules\Meetings\Models\MeetingDecision;
use App\Modules\Meetings\Models\MeetingMessage;
use App\Modules\Meetings\Support\DecisionNews;
use App\Modules\Meetings\Support\Decisions;
use App\Modules\Meetings\Support\Meetings;
use App\Modules\Meetings\Support\MeetingSettings;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsWallet;
use App\Support\Access\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M49.06 What leaves the pages of meetings: SMS, the notice of a decision, papers, the export, what goes with a closed business; the demo. Added by hand (batch 31). */
class MeetingWordsTest extends TestCase
{
    use CoopSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCoop();
    }

    private function planned(string $day = '2026-12-30'): Meeting
    {
        return Meetings::save($this->coop, null, ['kind' => 'general', 'day' => $day, 'hour' => '16:30', 'place' => 'সমিতির অফিস', 'agenda' => ['হিসাব']], $this->coopUserId);
    }

    /** @param array<string, mixed> $data */
    private function decided(array $data = []): MeetingDecision
    {
        $meeting = Meetings::hold($this->planned('2026-12-20'), ['came' => [(string) $this->members[1]->getKey()], 'chair_words' => 'গোপন মানুষ']);

        return Decisions::save($meeting, null, $data + ['words' => 'গোপন কথা', 'vote' => 'all', 'party_id' => (string) $this->members[1]->getKey(), 'until_on' => '2026-12-24'], $this->coopUserId);
    }

    public function test_sms_only_when_switched_on_only_to_who_agreed_and_after_a_yes(): void
    {
        $meeting = $this->planned();
        Members::update($this->coop, $this->members[2], ['sms_ok' => true], $this->coopUserId);
        Members::update($this->coop, $this->members[5], ['sms_ok' => true], $this->coopUserId);
        $send = fn (array $data = ['yes' => 1]) => $this->from(route('panel.meetings.call', $meeting))->post(route('panel.meetings.sms', $meeting), $data);
        $send()->assertSessionHas('error', 'সভার SMS বন্ধ আছে।');
        MeetingSettings::save($this->coop, ['sms' => true]);
        $this->openBusinessAs($this->coopOwner, $this->coop);
        $this->get(route('panel.meetings.call', $meeting))->assertOk()->assertSee('১ জনকে SMS পাঠানো যাবে')->assertSee('SMS-এ রাজি নন')->assertSee('মোবাইল নেই');
        $send()->assertSessionHas('error');
        $this->assertSame([0, 0], [SmsMessage::query()->withoutGlobalScopes()->count(), MeetingMessage::query()->count()]);
        SmsWallet::credit($this->coop, 20, 'adjust');
        $send([])->assertOk()->assertSee('১ জনকে পাঠাতে')->assertSee('রহিমা বেগম')->assertDontSee('আব্দুল করিম');
        $this->assertSame(0, MeetingMessage::query()->count());
        $send()->assertSessionHas('success');
        $sms = SmsMessage::query()->withoutGlobalScopes()->sole();
        $this->assertSame(['meeting_notice', (string) $this->members[2]->getKey()], [$sms->purpose, (string) $sms->party_id]);
        $this->assertStringContainsString('সমিতির অফিস', $sms->body);
        $this->assertStringNotContainsString('রহিমা', $sms->body);
        $this->get(route('panel.sms.index'))->assertOk()->assertSee('সভার খবর');
        // Once for a day and hour; moved, it can be told again, by day only and not after the day.
        $send()->assertSessionHas('error');
        Meetings::save($this->coop, $meeting, ['kind' => 'general', 'day' => '2026-12-31'], $this->coopUserId);
        $this->coopClock('2026-12-24 21:00');
        $send()->assertSessionHas('error');
        $this->coopClock('2026-12-25 10:00');
        $send()->assertSessionHas('success');
        $this->assertSame(2, SmsMessage::query()->withoutGlobalScopes()->count());
        $this->coopClock('2027-01-02 10:00');
        $send()->assertSessionHas('error');
        $this->assertStringNotContainsString('রহিমা', DB::table('audit_logs')->where('event', 'community.association.meeting.sms')->get()->toJson(JSON_UNESCAPED_UNICODE));
    }

    public function test_in_the_morning_of_the_last_day_whoever_writes_meetings_is_told_once(): void
    {
        $one = $this->decided();
        Decisions::save($one->meeting, null, ['words' => 'আরেকটা', 'vote' => 'all', 'until_on' => '2026-12-24'], $this->coopUserId);
        $this->asCoopStaff('viewer');
        $news = fn () => Notification::query()->withoutGlobalScopes()->where('type', 'community.association.decision_due')->where('channel', 'in_app');
        $this->assertSame(0, DecisionNews::run());
        $this->coopClock('2026-12-24 06:19');
        $this->assertSame(0, DecisionNews::run());
        $this->coopClock('2026-12-24 07:19');
        $this->assertSame(1, DecisionNews::run());
        $row = $news()->sole();
        $this->assertSame($this->coopUserId, (string) $row->user_id);
        $this->assertStringContainsString('২টি', $row->body);
        $this->assertStringNotContainsString('গোপন', $row->title.$row->body.json_encode($row->payload, JSON_UNESCAPED_UNICODE));
        $this->coopClock('2026-12-24 08:19');
        $this->assertSame(0, DecisionNews::run());
        // Switched off, or done: nothing.
        MeetingSettings::save($this->coop, ['decision_news' => false]);
        Decisions::save($one->meeting, $one, ['words' => 'গোপন কথা', 'vote' => 'all', 'until_on' => '2026-12-26'], $this->coopUserId);
        $this->coopClock('2026-12-26 08:19');
        $this->assertSame(0, DecisionNews::run());
        MeetingSettings::save($this->coop, ['decision_news' => true]);
        Decisions::state($one, 'done', null);
        $this->assertSame([0, 1], [DecisionNews::run(), $news()->count()]);
    }

    public function test_signed_minutes_are_kept_as_a_paper_of_the_meeting(): void
    {
        $this->partsOn($this->coop, 'M34');
        $meeting = $this->decided()->meeting;
        $this->get(route('panel.meetings.show', $meeting))->assertOk()->assertSee('owner=meeting', false);
        $this->get(route('panel.documents.create', ['owner' => 'meeting:'.$meeting->getKey()]))->assertOk()->assertSee('সাধারণ সভা নং ১');
        $this->assertSame(['meeting', 'সাধারণ সভা নং ১', route('panel.meetings.show', $meeting)], [Document::ownerTypeOf($meeting), DocumentOwners::label($meeting), DocumentOwners::url($meeting)]);
        $this->assertFalse(DocumentOwners::acceptsNew($this->planned()));
        $this->assertContains('meeting', DocumentVisibility::types(fn (string $key) => $key === 'community.club.meeting.view'));
        $this->assertNotContains('meeting', DocumentVisibility::types(fn (string $key) => $key === 'core.party.party.view'));
        $this->asCoopStaff('viewer');
        $this->assertSame([true, false], [DocumentOwners::canView($meeting), DocumentOwners::canChange($meeting)]);
        $this->asCoopStaff('data_entry', ['community.association.meeting.view']);
        $this->assertFalse(DocumentOwners::canView($meeting));
        // The role still holds the same right for a mosque; it opens nothing in an association, also not in the list of papers.
        $this->assertTrue(Access::allows('community.mosque.meeting.view'));
        (new Document)->forceFill(['business_id' => $this->coop->getKey(), 'documentable_type' => 'meeting', 'documentable_id' => $meeting->getKey(), 'title' => 'সই করা কার্যবিবরণী', 'file_path' => 'x/minutes.pdf', 'mime' => 'application/pdf'])->save();
        $seen = fn (string $kind) => DocumentVisibility::limit(Document::query(), fn (string $key) => $key === 'community.'.$kind.'.meeting.view', (string) $this->coop->getKey())->count();
        $this->assertSame([0, 1], [$seen('mosque'), $seen('association')]);
    }

    public function test_the_export_holds_them_and_a_closed_business_loses_the_words(): void
    {
        $decision = $this->decided();
        $sets = collect(ExportSets::business($this->coop->fresh())['sets'])->keyBy('key');
        foreach (['committees', 'committee_people', 'meetings', 'meeting_points', 'meeting_people', 'meeting_decisions', 'meeting_messages'] as $key) {
            $this->assertTrue($sets->has($key), $key);
        }
        Meetings::forget($this->coopUserId);
        $this->assertSame('গোপন কথা', $decision->fresh()->words);
        $this->coop->forceFill(['status' => 'closed'])->save();
        Meetings::forget($this->coopUserId);
        $meeting = Meeting::query()->withoutGlobalScopes()->sole();
        $this->assertSame(['-', null, null, 0, 1], [$decision->fresh()->words, $decision->fresh()->party_id, $meeting->chair_words, $meeting->people()->count(), $meeting->came_count]);
    }

    public function test_the_demo_once(): void
    {
        MeetingDemo::fill($this->coop, $this->coopUserId);
        MeetingDemo::fill($this->coop, $this->coopUserId);
        $this->assertSame([2, 2], [Meeting::query()->count(), MeetingDecision::query()->count()]);
        $this->assertSame([5, 4], Meeting::query()->where('state', 'held')->get(['called_count', 'came_count'])->map(fn ($m) => [$m->called_count, $m->came_count])->sole());
        $this->get(route('panel.meetings.index'))->assertOk()->assertSee('নমুনা: স্কুল মাঠ');
    }

    public function test_one_telephone_gets_the_call_once_and_never_more_goes_than_was_shown(): void
    {
        $meeting = $this->planned();
        MeetingSettings::save($this->coop, ['sms' => true]);
        $this->openBusinessAs($this->coopOwner, $this->coop);
        SmsWallet::credit($this->coop, 50, 'adjust');

        foreach ([1, 2] as $n) {
            Members::update($this->coop, $this->members[$n], ['sms_ok' => true], $this->coopUserId);
        }

        // Husband and wife with one telephone.
        $this->members[2]->forceFill(['mobile' => $this->members[1]->mobile])->save();
        $send = fn (array $data) => $this->from(route('panel.meetings.call', $meeting))->post(route('panel.meetings.sms', $meeting), $data);
        preg_match('/name="parts" value="(\d+)"/', $send([])->assertOk()->getContent(), $shown);
        // Somebody else agreed before the yes came: it is shown again and nothing goes.
        Members::update($this->coop, $this->members[3], ['sms_ok' => true], $this->coopUserId);
        $send(['yes' => 1, 'parts' => $shown[1]])->assertOk()->assertSee('২ জনকে পাঠাতে');
        $this->assertSame(0, SmsMessage::query()->withoutGlobalScopes()->count());
        $send(['yes' => 1, 'parts' => 2 * (int) $shown[1]])->assertSessionHas('success');
        $send(['yes' => 1])->assertSessionHas('error');
        $this->assertSame(2, SmsMessage::query()->withoutGlobalScopes()->count());
    }
}
