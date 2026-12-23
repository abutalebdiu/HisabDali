<?php

namespace App\Modules\CommunityPeople\Tests;

use App\Models\AuditLog;
use App\Models\User;
use App\Modules\Committees\Support\Committees;
use App\Modules\Committees\Support\Seats;
use App\Modules\CommunityPeople\Models\CommunityPerson;
use App\Modules\CommunityPeople\Support\CommunityException;
use App\Modules\CommunityPeople\Support\ManyPeople;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CommunityPeople\Support\PeopleList;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartyRoles;
use App\Support\Business\BusinessSetup;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M48.01 Members and donors: numbers, one person once, consent, end and again, many at once. Added by hand (batch 29). */
class PeopleTest extends TestCase
{
    use MosqueSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMosque();
    }

    private function add(array $data, string $kind = People::MEMBER): Party
    {
        return People::add($this->mosque, $kind, $data, $this->mosqueUserId);
    }

    private function refused(string $reason, Closure $do): void
    {
        try {
            $do();
        } catch (CommunityException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('errors.', $e->userMessage());

            return;
        }

        $this->fail('Not refused: '.$reason);
    }

    public function test_a_form_sent_twice_for_somebody_of_the_other_list_asks_nothing(): void
    {
        $member = $this->add(['name' => 'আব্দুল করিম', 'mobile' => '+8801711000901', 'form_key' => (string) Str::uuid()]);
        $form = ['name' => 'আব্দুল করিম', 'mobile' => '+8801711000901', 'form_key' => (string) Str::uuid()];
        $this->assertTrue($member->is($this->add($form, People::DONOR)));
        $this->assertTrue($member->is($this->add($form, People::DONOR)));
        $this->assertTrue(People::isNow($member, People::row($member), People::DONOR));
    }

    public function test_members_are_people_of_the_party_list_with_a_number_of_their_own(): void
    {
        $first = $this->add(['name' => 'আব্দুল করিম', 'mobile' => '+8801711000901']);
        $second = $this->add(['name' => 'নুরুল হক', 'number' => 40, 'since' => '2020-01-05']);
        $third = $this->add(['name' => 'আবুল কাশেম']);
        $this->assertSame([1, 40, 41], [People::row($first)->number, People::row($second)->number, People::row($third)->number]);
        $this->assertSame(['member'], $first->fresh()->roleKeys());
        $this->assertSame(['2026-12-23', '2020-01-05'], [People::row($first)->member_since->toDateString(), People::row($second)->member_since->toDateString()]);
        $this->refused('number_used', fn () => $this->add(['name' => 'ফজলুর রহমান', 'number' => 40]));
        $this->assertSame(3, Party::query()->count());
        // Another mosque counts from 1 again.
        $other = BusinessSetup::create(User::factory()->create(), ['name' => 'আরেক মসজিদ', 'type' => 'mosque', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $this->assertSame(1, People::row(People::add($other, People::MEMBER, ['name' => 'আব্দুল করিম', 'mobile' => '+8801711000901'], $this->mosqueUserId))->number);
        $this->assertSame(3, PeopleList::query($this->mosque, People::MEMBER)->count());
    }

    public function test_one_person_is_written_once(): void
    {
        $customer = $this->person('আব্দুল করিম', '+8801711000901');
        $this->assertTrue($this->add(['name' => 'আব্দুল  করিম', 'mobile' => '+8801711000901'])->is($customer));
        $this->assertEqualsCanonicalizing(['customer', 'member'], $customer->fresh()->roleKeys());
        $this->refused('there.member', fn () => $this->add(['name' => 'আব্দুল করিম', 'mobile' => '+8801711000901']));
        // The number of a known person with another name: a question.
        $this->refused('mobile_other', fn () => $this->add(['name' => 'করিম সাহেব', 'mobile' => '+8801711000901'], People::DONOR));
        $this->assertTrue($this->add(['name' => 'করিম সাহেব', 'mobile' => '+8801711000901', 'same' => true], People::DONOR)->is($customer));
        $this->assertSame('আব্দুল করিম', $customer->fresh()->name);
        // The same name without a mobile: a question too.
        $this->refused('same_name', fn () => $this->add(['name' => 'আব্দুল করিম']));
        $this->assertFalse($this->add(['name' => 'আব্দুল করিম', 'again' => true])->is($customer));
        $this->add(['name' => 'রফিক মিয়া', 'mobile' => '+8801711000902']);
        $this->add(['name' => 'রফিক মিয়া', 'mobile' => '+8801711000903']);
        $this->refused('party', fn () => $this->add(['party_id' => (string) Str::uuid()]));
        // Of another business: not found.
        $other = BusinessSetup::create(User::factory()->create(), ['name' => 'দোকান', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $this->refused('party', fn () => $this->add(['party_id' => (string) $this->person('অন্য জন', '+8801711000955', business: $other)->getKey()]));
    }

    public function test_a_form_sent_twice_makes_one_person(): void
    {
        $data = ['name' => 'কবির হোসেন', 'form_key' => (string) Str::uuid(), 'again' => true];
        $this->assertTrue($this->add($data)->is($this->add($data)));
        $this->assertSame(1, CommunityPerson::query()->count());
    }

    public function test_no_member_any_more_and_a_member_again(): void
    {
        $only = $this->add(['name' => 'আব্দুল করিম', 'since' => '2020-01-05']);
        $both = $this->add(['name' => 'নুরুল হক'], People::MEMBER);
        $this->add(['party_id' => (string) $both->getKey()], People::DONOR);
        $this->refused('until_first', fn () => People::end($this->mosque, People::MEMBER, $only, '2019-12-31', null));
        People::end($this->mosque, People::MEMBER, $only, '2026-12-20', 'অন্য জায়গায় চলে গেছেন');
        People::end($this->mosque, People::MEMBER, $both, '2026-12-23', null);
        // The role goes when the person has another one; the only one stays in M10.
        $this->assertSame([['member'], ['donor']], [$only->fresh()->roleKeys(), $both->fresh()->roleKeys()]);
        $this->assertSame([0, 2, 1], [PeopleList::query($this->mosque, People::MEMBER)->count(), PeopleList::query($this->mosque, People::MEMBER, true)->count(), PeopleList::query($this->mosque, People::DONOR)->count()]);
        $this->refused('not_now', fn () => People::end($this->mosque, People::MEMBER, $only, '2026-12-23', null));
        // The number is kept: nobody else gets it.
        $this->refused('number_used', fn () => $this->add(['name' => 'ফজলুর রহমান', 'number' => 1]));
        People::resume($this->mosque, People::MEMBER, $only);
        People::resume($this->mosque, People::MEMBER, $both);
        $this->assertSame([1, null, '2020-01-05'], [People::row($only)->number, People::row($only)->member_until, People::row($only)->member_since->toDateString()]);
        $this->assertSame(2, PeopleList::query($this->mosque, People::MEMBER)->count());
        $this->refused('there.member', fn () => People::resume($this->mosque, People::MEMBER, $only));
        // Closed in M10: off the list there and here.
        PartyRoles::close($both->fresh(), 'member');
        $this->assertSame(1, PeopleList::query($this->mosque, People::MEMBER)->count());
    }

    public function test_a_member_made_in_the_party_list_gets_a_number_with_one_press(): void
    {
        $this->add(['name' => 'আব্দুল করিম', 'number' => 7]);
        $made = $this->person('বশির আহমেদ', '+8801711000905', ['member']);
        $this->assertSame(2, PeopleList::query($this->mosque, People::MEMBER)->count());
        $this->get(route('panel.mosque_members.index'))->assertOk()->assertSee('১ জনের সদস্য নম্বর নেই');
        $this->post(route('panel.mosque_members.numbers'))->assertSessionHas('success');
        $this->assertSame([8, 0], [People::row($made)->number, People::giveNumbers($this->mosque)]);
    }

    public function test_the_name_is_shown_in_public_only_with_consent(): void
    {
        $donor = $this->add(['name' => 'শফিকুর রহমান'], People::DONOR);
        $row = People::row($donor);
        $this->assertSame([false, null, 'বেনামী', null], [$row->show_name, $row->show_name_on, $row->publicName(), $row->number]);
        People::update($this->mosque, People::DONOR, $donor, ['show_name' => true], $this->mosqueUserId);
        $row = People::row($donor);
        $this->assertSame([true, '2026-12-23', $this->mosqueUserId, 'শফিকুর রহমান'], [$row->show_name, $row->show_name_on->toDateString(), $row->show_name_by, $row->publicName()]);
        // Taken back: the day and who wrote it stay.
        $this->travel(2)->days();
        People::update($this->mosque, People::DONOR, $donor, ['show_name' => false], $this->mosqueUserId);
        $this->assertSame([false, '2026-12-25', 'বেনামী'], [People::row($donor)->show_name, People::row($donor)->show_name_on->toDateString(), People::row($donor)->publicName()]);
    }

    public function test_the_giver_without_a_name_is_one_and_on_no_list(): void
    {
        $nobody = People::anonymous($this->mosque);
        $this->assertTrue($nobody->is(People::anonymous($this->mosque)));
        $this->assertSame(['বেনামী দাতা', 'বেনামী'], [$nobody->name, People::row($nobody)->publicName()]);
        $this->assertSame([0, 0], [PeopleList::query($this->mosque, People::DONOR)->count(), PeopleList::query($this->mosque, People::DONOR, true)->count()]);
        $this->get(route('panel.mosque_donors.show', $nobody))->assertNotFound();
        $this->get(route('panel.parties.index'))->assertOk()->assertDontSee('বেনামী দাতা');
        $this->get(route('panel.mosque_members.pick'))->assertOk()->assertDontSee('বেনামী দাতা');
        $this->refused('party', fn () => $this->add(['party_id' => (string) $nobody->getKey()]));
        $this->assertNotSame((string) $nobody->getKey(), (string) $this->add(['name' => 'বেনামী দাতা'], People::DONOR)->getKey());
    }

    public function test_many_people_are_read_line_by_line(): void
    {
        $this->person('রফিকুল ইসলাম', '+8801711000912');
        $this->person('জসিম উদ্দিন', '+8801711000913');
        $this->add(['name' => 'আবুল কাশেম', 'mobile' => '+8801711000914']);
        $gone = $this->add(['name' => 'সিরাজ মিয়া', 'mobile' => '+8801711000915']);
        People::end($this->mosque, People::MEMBER, $gone, '2026-12-23', null);
        $text = implode("\n", [
            '১। মো: আব্দুল করিম, ০১৭১১-০০০৯১১, উত্তর পাড়া', '2. Rafiq Mia 01711000916', '', "নুরুল হক\t1711000917", 'রফিকুল ইসলাম; ০১৭১১০০০৯১২', 'ফজলুর রহমান',
            'অন্য নাম, ০১৭১১০০০৯১৩', 'আবুল কাশেম ০১৭১১০০০৯১৪', 'সিরাজ মিয়া, ০১৭১১০০০৯১৫', 'করিমের ছেলে, ০১৭১১০০০৯১১', 'ফজলুর রহমান', 'আবুল কাশেম', '১২৩৪', 'ভুল নম্বর, ০১৭১১০০০',
        ]);
        $rows = ManyPeople::read($this->mosque, People::MEMBER, $text);
        $this->assertSame(['new', 'new', 'new', 'known', 'new', 'other_name', 'there', 'back', 'twice', 'same_name', 'same_name', 'bad_name', 'bad_mobile'], array_column($rows, 'state'));
        $this->assertSame(['মোঃ আব্দুল করিম', '+8801711000911', 'উত্তর পাড়া'], [$rows[0]['name'], $rows[0]['mobile'], $rows[0]['village']]);
        $this->assertSame([['Rafiq Mia', '+8801711000916'], ['নুরুল হক', '+8801711000917']], [[$rows[1]['name'], $rows[1]['mobile']], [$rows[2]['name'], $rows[2]['mobile']]]);

        $key = (string) Str::uuid();
        ['added' => $n, 'left' => $left] = ManyPeople::save($this->mosque, People::MEMBER, $text, '2026-01-01', $key, $this->mosqueUserId);
        $this->assertSame([6, 7], [$n, PeopleList::query($this->mosque, People::MEMBER)->count()]);
        $this->assertSame(['অন্য নাম, ০১৭১১০০০৯১৩', 'ফজলুর রহমান', 'আবুল কাশেম', '১২৩৪', 'ভুল নম্বর, ০১৭১১০০০'], explode("\n", $left));
        // Sent twice: nobody is added, and those just added are no question.
        $this->assertSame(['added' => 0, 'left' => $left], ManyPeople::save($this->mosque, People::MEMBER, $text, '2026-01-01', $key, $this->mosqueUserId));
        $this->refused('many', fn () => ManyPeople::read($this->mosque, People::MEMBER, implode("\n", array_fill(0, 201, 'ক খ'))));
    }

    public function test_the_change_log_holds_names_and_fields_only(): void
    {
        $donor = $this->add(['name' => 'শফিকুর রহমান', 'mobile' => '+8801711000921', 'address' => 'বাড়ি ১২', 'note' => 'গোপন কথা'], People::DONOR);
        People::update($this->mosque, People::DONOR, $donor, ['mobile' => '+8801711000922', 'note' => 'আরেক গোপন কথা', 'show_name' => true], $this->mosqueUserId);
        $rows = AuditLog::query()->withoutGlobalScopes()->where('event', 'like', 'community.mosque.%')->get();
        $this->assertSame(['community.mosque.donor.created', 'community.mosque.donor.updated'], $rows->pluck('event')->sort()->values()->all());
        $all = json_encode($rows->toArray(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('শফিকুর রহমান', $all);

        foreach (['01711000921', '01711000922', '0922', 'গোপন', 'বাড়ি ১২'] as $private) {
            $this->assertStringNotContainsString($private, $all);
        }
    }

    public function test_a_closed_mosque_of_a_deleted_account_forgets_its_people(): void
    {
        $member = $this->add(['name' => 'আব্দুল করিম', 'note' => 'কথা']);
        $committee = Committees::save($this->mosque, null, ['name' => 'কমিটি', 'kind' => 'managing', 'from_on' => '2026-01-01', 'notes' => 'কথা'], $this->mosqueUserId);
        Seats::add($committee, ['party_id' => (string) $member->getKey(), 'post' => 'president'], $this->mosqueUserId);
        People::forget($this->mosqueUserId);
        $this->assertSame([1, 1], [DB::table('community_people')->count(), DB::table('committee_people')->count()]);
        $this->mosque->forceFill(['status' => 'closed'])->save();
        People::forget($this->mosqueUserId);
        $this->assertSame([0, 0, 0, null], [DB::table('community_people')->count(), DB::table('committee_people')->count(), DB::table('party_roles')->whereIn('role_key', ['member', 'donor'])->count(), DB::table('committees')->value('notes')]);
    }
}
