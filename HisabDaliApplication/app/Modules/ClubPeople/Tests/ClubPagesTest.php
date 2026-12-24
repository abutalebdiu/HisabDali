<?php

namespace App\Modules\ClubPeople\Tests;

use App\Modules\ClubPeople\Support\ClubSettings;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\Parties\Models\Party;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M51.01 Members and donors of a club: the pages of CommunityPeople with the routes, permissions and words of a club. Added by hand (batch 31). */
class ClubPagesTest extends TestCase
{
    use ClubSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpClub();
    }

    public function test_a_club_has_its_books_and_its_module(): void
    {
        $this->assertContains('M51', $this->club->enabledModules());
        $this->assertSame(10000_00, $this->clubBooks('1010'));
        $this->assertNotSame('', $this->clubBank);
    }

    public function test_a_member_with_a_kind_is_written_changed_ended_and_back(): void
    {
        $this->post(route('panel.club_members.store'), ['name' => 'আব্দুল করিম', 'mobile' => '০১৭১১০০০৭০১', 'number' => '১২', 'since' => '2026-01-01', 'member_kind' => 'life', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $party = Party::query()->where('mobile', '+8801711000701')->sole();
        $row = People::row($party);
        $this->assertSame([12, 'life', 'আজীবন সদস্য'], [$row->number, $row->member_kind, $row->kindLabel()]);
        $this->get(route('panel.club_members.index', ['q' => '১২']))->assertOk()->assertSee('আব্দুল করিম')->assertSee('আজীবন সদস্য');
        $this->get(route('panel.club_members.show', $party))->assertOk()->assertSee('আজীবন সদস্য, চাঁদা ধরা হয় না।');

        // "Other" needs words of its own; leaving it empties them.
        $form = ['name' => 'আব্দুল করিম', 'mobile' => '01711000701', 'number' => '12'];
        $this->put(route('panel.club_members.update', $party), $form + ['member_kind' => 'own'])->assertSessionHasErrors('member_kind_words');
        $this->put(route('panel.club_members.update', $party), $form + ['member_kind' => 'own', 'member_kind_words' => 'ছাত্র সদস্য'])->assertSessionHasNoErrors();
        $this->assertSame('ছাত্র সদস্য', People::row($party)->kindLabel());
        $this->put(route('panel.club_members.update', $party), $form + ['member_kind' => ''])->assertSessionHasNoErrors();
        $this->assertSame([null, null], [People::row($party)->member_kind, People::row($party)->member_kind_words]);

        $this->post(route('panel.club_members.end', $party), ['day' => '2026-12-20', 'reason' => 'অন্য শহরে গেছেন'])->assertSessionHasNoErrors();
        $this->assertFalse(People::isNow($party, People::row($party), People::MEMBER));
        $this->post(route('panel.club_members.resume', $party))->assertSessionHas('success');
        $this->assertTrue(People::isNow($party->refresh(), People::row($party), People::MEMBER));

        // The change log says a club, never a mosque.
        $events = DB::table('audit_logs')->where('event', 'like', 'community.%.member.%')->pluck('event')->unique()->sort()->values()->all();
        $this->assertSame(['community.club.member.created', 'community.club.member.ended', 'community.club.member.resumed', 'community.club.member.updated'], $events);
    }

    public function test_a_donor_from_abroad_needs_a_country_that_is_not_this_one(): void
    {
        $form = ['name' => 'হেল্প ফান্ড', 'donor_from' => 'organisation'];
        $this->post(route('panel.club_donors.store'), $form + ['form_key' => (string) Str::uuid()])->assertSessionHasErrors('donor_country');
        $this->post(route('panel.club_donors.store'), $form + ['donor_country' => 'Bangladesh', 'form_key' => (string) Str::uuid()])->assertSessionHasErrors('donor_country');
        $this->post(route('panel.club_donors.store'), $form + ['donor_country' => 'যুক্তরাজ্য', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $party = Party::query()->where('name', 'হেল্প ফান্ড')->sole();
        $this->assertSame(['organisation', 'যুক্তরাজ্য'], [People::row($party)->donor_from, People::row($party)->donor_country]);
        $this->get(route('panel.club_donors.show', $party))->assertOk()->assertSee('বিদেশি সংস্থা, যুক্তরাজ্য');
        // A country typed without that choice is not kept.
        $this->put(route('panel.club_donors.update', $party), ['name' => 'হেল্প ফান্ড', 'donor_country' => 'যুক্তরাজ্য'])->assertSessionHasNoErrors();
        $this->assertNull(People::row($party)->donor_country);
    }

    public function test_each_list_needs_its_own_permission_and_mobiles_stay_hidden(): void
    {
        $member = $this->clubMember();
        $donor = $this->clubDonor();
        $this->asClubStaff('data_entry', ['community.club.donor.view', 'community.club.donor.manage', 'core.party.party.view']);

        foreach ([route('panel.club_members.index'), route('panel.club_members.show', $member), route('panel.club_members.print')] as $url) {
            $this->assertDoesNotMatchRegularExpression('/1711000701|১৭১১০০০৭০১/u', $this->get($url)->assertOk()->assertSee('আব্দুল করিম')->getContent(), $url);
        }

        $this->get(route('panel.club_donors.index'))->assertForbidden();
        $this->get(route('panel.club_donors.show', $donor))->assertForbidden();
        $this->post(route('panel.club_donors.store'), ['name' => 'কেউ একজন'])->assertForbidden();
        // The routes of the mosque stay shut for a club.
        $this->asClubOwner();
        $this->assertNotSame(200, $this->get(route('panel.mosque_members.index'))->getStatusCode());
    }

    public function test_another_club_sees_nobody(): void
    {
        $member = $this->clubMember();
        $this->signInOwner('club');
        $this->get(route('panel.club_members.index'))->assertOk()->assertDontSee('আব্দুল করিম');
        $this->get(route('panel.club_members.show', $member))->assertNotFound();
        $this->get(route('panel.club_dues.show', $member))->assertNotFound();
        $this->get(route('panel.club_gifts.statement', $member))->assertNotFound();
    }

    public function test_the_usual_sums_are_empty_at_the_start_and_take_bangla_digits(): void
    {
        $this->assertSame(['due_paisa' => null, 'due_freq' => 'monthly', 'fee_paisa' => null], ClubSettings::of($this->club));
        $this->put(route('panel.club_dues.settings.update'), ['due' => '২০০', 'due_freq' => 'yearly', 'fee' => '৫০.৫০'])->assertSessionHasNoErrors();
        $this->assertSame(['due_paisa' => 200_00, 'due_freq' => 'yearly', 'fee_paisa' => 50_50], ClubSettings::of($this->club->refresh()));
        $member = $this->clubMember();
        $this->get(route('panel.club_gifts.create', ['kind' => 'admission', 'party' => $member->getKey()]))->assertOk()->assertSee('value="৫০.৫০"', false);
    }

    public function test_every_page_in_both_languages_without_missing_words_and_without_a_mosque(): void
    {
        $member = $this->clubMember();
        $donor = $this->clubDonor();

        foreach (['bn', 'en'] as $lang) {
            $this->withSession(['locale' => $lang]);

            foreach (['members' => $member, 'donors' => $donor] as $list => $party) {
                foreach ([['index'], ['create'], ['pick'], ['many'], ['print'], ['show', $party], ['edit', $party]] as $page) {
                    $text = strip_tags((string) $this->get(route('panel.club_'.$list.'.'.$page[0], $page[1] ?? []))->assertOk()->getContent());
                    $this->assertDoesNotMatchRegularExpression('/\b(community_people|club_people|club_gifts|club_foreign|committees|mosque_donations)\.[a-z_]+/', $text, $lang.' '.$list.' '.$page[0]);
                    $this->assertDoesNotMatchRegularExpression('/মসজিদ|mosque/iu', $text, $lang.' '.$list.' '.$page[0]);
                }
            }
        }
    }

    public function test_odd_input_is_a_wrong_answer_and_no_error_page(): void
    {
        $this->post(route('panel.club_donors.store'), ['name' => 'কেউ একজন', 'donor_from' => 'person', 'donor_country' => ['x' => 'কাতার']])->assertSessionHasErrors('donor_country');
        $this->get(route('panel.club_dues.index', ['page' => PHP_INT_MAX - 1]))->assertOk();
    }
}
