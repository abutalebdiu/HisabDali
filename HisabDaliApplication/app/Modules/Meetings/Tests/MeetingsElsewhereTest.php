<?php

namespace App\Modules\Meetings\Tests;

use App\Models\Business;
use App\Modules\Committees\Models\Committee;
use App\Modules\Committees\Support\CommitteeEnd;
use App\Modules\Committees\Support\Committees;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CommunityPeople\Tests\MosqueSetup;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Flats\Tests\BuildingSetup;
use App\Modules\Meetings\Models\Meeting;
use App\Modules\Meetings\Support\Meetings;
use App\Modules\Meetings\Support\MeetingSettings;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Notifications\Models\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M49.06 Committees and meetings in a mosque, a building, a club and an association: own permissions, own words, own people. Added by hand (batch 31). */
class MeetingsElsewhereTest extends TestCase
{
    use BuildingSetup;
    use MosqueSetup;
    use RefreshDatabase;

    private function owner(string $type): Business
    {
        $this->withoutVite();
        Carbon::setTestNow(Carbon::parse('2026-12-23 11:00', 'Asia/Dhaka')->utc());
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class]);
        ModuleCatalog::flush();

        return $this->signInOwner($type)['business'];
    }

    public function test_a_mosque_keeps_its_words_and_has_meetings(): void
    {
        $this->setUpMosque();
        People::add($this->mosque, People::MEMBER, ['name' => 'আব্দুল করিম'], $this->mosqueUserId);
        $this->get(route('panel.committees.create'))->assertOk()->assertSee('মুসল্লিদের সভা');
        $this->post(route('panel.committees.store'), ['name' => 'পরিচালনা কমিটি', 'kind' => 'managing', 'from_on' => '2024-01-10'])->assertSessionHasNoErrors();
        $this->get(route('panel.committees.index'))->assertOk()->assertSee(route('panel.mosque_members.index'))->assertSee(route('panel.mosque_donors.index'))->assertSee(route('panel.meetings.index'));
        $this->get(route('panel.committees.show', Committee::query()->sole()))->assertSee('BSS');
        $this->post(route('panel.meetings.store'), ['kind' => 'general', 'day' => '2026-12-25'])->assertSessionHasNoErrors();
        $this->get(route('panel.meetings.show', Meeting::query()->sole()))->assertOk()->assertSee('এখন ১ জন')->assertDontSee('সমবায়');
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'community.mosque.meeting.called')->count());
        // Who agreed to SMS is not written down in a mosque: none goes, whatever the switch says.
        MeetingSettings::save($this->mosque, ['sms' => true]);
        $this->openBusinessAs($this->mosqueOwner, $this->mosque);
        $this->get(route('panel.meetings.call', Meeting::query()->sole()))->assertSee('তা লেখা থাকে না');
        $this->post(route('panel.meetings.sms', Meeting::query()->sole()), ['yes' => 1])->assertSessionHas('error');
        $this->asMosqueStaff('viewer');
        $this->get(route('panel.meetings.index'))->assertOk();
        $this->get(route('panel.meetings.create'))->assertForbidden();
    }

    public function test_a_building_calls_the_owners_of_its_flats_and_not_the_tenants(): void
    {
        $this->setUpBuilding();
        $html = $this->get(route('panel.committees.index'))->assertOk()->assertSee(route('panel.meetings.index'))->getContent();
        $this->assertStringNotContainsString('mosque', $html);
        $this->get(route('panel.committees.create'))->assertOk()->assertSee('যেমন: সাধারণ সভা')->assertDontSee('মুসল্লি');
        $this->post(route('panel.committees.store'), ['name' => 'মালিক সমিতির কমিটি', 'kind' => 'managing', 'from_on' => '2026-01-10'])->assertSessionHasNoErrors();
        $committee = Committee::query()->sole();
        $this->assertNull($committee->until_on);
        $this->get(route('panel.committees.people.create', $committee))->assertOk()->assertSee('কামাল হোসেন')->assertSee('রফিকুল ইসলাম')->assertDontSee('তালিকায় না থাকলে নাম লিখুন');
        $this->post(route('panel.committees.people.store', $committee), ['name' => 'নতুন কেউ', 'post' => 'president'])->assertForbidden();
        $this->post(route('panel.committees.people.store', $committee), ['party_id' => (string) $this->flatOwners['A1']->getKey(), 'post' => 'president'])->assertSessionHasNoErrors();
        $this->get(route('panel.committees.show', $committee))->assertOk()->assertSee('কামাল হোসেন')->assertDontSee('মসজিদ')->assertDontSee('BSS')->assertDontSee('১৮ ধারা');
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'community.building.committee.seat_added')->count());

        $this->get(route('panel.meetings.create'))->assertOk()->assertSee('ফ্ল্যাটের সব মালিক');
        $this->post(route('panel.meetings.store'), ['kind' => 'general', 'day' => '2026-12-23', 'agenda' => 'লিফট'])->assertSessionHasNoErrors();
        $meeting = Meeting::query()->sole();
        $this->get(route('panel.meetings.show', $meeting))->assertSee('ফ্ল্যাটের মালিকদের, এখন ৪ জন');
        $this->get(route('panel.meetings.came', $meeting))->assertOk()->assertSee('শাহানা পারভীন')->assertDontSee('তানভীর আহমেদ');
        MeetingSettings::save($this->building, ['sms' => true, 'quorum_general' => 50]);
        $this->openBusinessAs($this->buildingOwner, $this->building);
        $this->get(route('panel.meetings.call', $meeting))->assertSee('১ জনকে SMS পাঠানো যাবে');
        $this->assertSame(2, Meetings::hold($meeting, ['all' => true])->quorum_least);
        $this->asBuildingStaff('data_entry', ['community.building.meeting.view', 'community.building.committee.view']);
        $this->get(route('panel.meetings.index'))->assertForbidden();
        $this->get(route('panel.committees.index'))->assertForbidden();
    }

    public function test_a_club_and_an_association_have_a_committee_too(): void
    {
        $club = $this->owner('club');
        $by = (string) $club->owner_id;
        $this->post(route('panel.committees.store'), ['name' => 'কার্যকরী কমিটি', 'kind' => 'managing', 'from_on' => '2024-01-10', 'until_on' => '2027-01-09'])->assertSessionHasNoErrors();
        $committee = Committee::query()->sole();
        $this->post(route('panel.committees.people.store', $committee), ['name' => 'রাশেদা খাতুন', 'post' => 'president'])->assertSessionHasNoErrors();
        $this->get(route('panel.committees.show', $committee))->assertOk()->assertSee('রাশেদা খাতুন')->assertDontSee('মসজিদ');
        // The notice before the end reaches a club under its own permission.
        $this->assertSame(1, CommitteeEnd::run());
        $this->assertSame([$by], Notification::query()->withoutGlobalScopes()->where('type', 'community.club.committee_end')->where('channel', 'in_app')->pluck('user_id')->map(strval(...))->all());

        $coop = $this->owner('cooperative');
        $by = (string) $coop->owner_id;
        $member = Members::add($coop, ['name' => 'জসিম উদ্দিন', 'since' => '2026-01-01'], $by);
        $this->get(route('panel.committees.create'))->assertOk()->assertDontSee('১৮ ধারা');
        CoopSettings::save($coop, ['kind' => CoopSettings::REGISTERED]);
        $this->get(route('panel.committees.create'))->assertOk()->assertSee('১৮ ধারা');
        $this->post(route('panel.committees.store'), ['name' => 'ব্যবস্থাপনা কমিটি', 'kind' => 'managing', 'from_on' => '2026-02-01'])->assertSessionHasNoErrors();
        $committee = Committees::managing($coop);
        $this->assertSame('2029-01-31', $committee->until_on->toDateString());
        // The proposal can be taken away, and one that was typed stands.
        $this->put(route('panel.committees.update', $committee), ['name' => 'ব্যবস্থাপনা কমিটি', 'kind' => 'managing', 'from_on' => '2026-02-01', 'until_on' => ''])->assertSessionHasNoErrors();
        $this->assertNull($committee->fresh()->until_on);
        $this->get(route('panel.committees.people.create', ['committee' => $committee, 'q' => 'জসিম']))->assertOk()->assertSee('জসিম উদ্দিন');
        $this->post(route('panel.committees.people.store', $committee), ['party_id' => (string) $member->getKey(), 'post' => 'secretary'])->assertSessionHasNoErrors();
        $this->get(route('panel.committees.show', $committee))->assertOk()->assertSee('জসিম উদ্দিন')->assertSee('মেয়াদ প্রথম সভা থেকে ৩ বছর')->assertDontSee('মসজিদ');
        // Not the committee of the club.
        $this->assertSame(1, Committee::query()->count());
        $this->signInOwner('retail');
        $this->assertNotSame(200, $this->get(route('panel.committees.index'))->getStatusCode());
    }
}
