<?php

namespace App\Modules\CommunityPeople\Tests;

use App\Models\BusinessModule;
use App\Models\User;
use App\Modules\CommunityPeople\Models\CommunityPerson;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\Parties\Models\Party;
use App\Modules\Sync\Support\SyncEntities;
use App\Modules\Sync\Support\SyncGate;
use App\Support\Business\BusinessSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M48.01 The pages of members and donors: forms in Bangla digits, who sees what, paper and file, English. Added by hand (batch 29). */
class PeoplePagesTest extends TestCase
{
    use MosqueSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMosque();
    }

    private function member(string $name = 'আব্দুল করিম', ?string $mobile = '+8801711000901', string $kind = People::MEMBER): Party
    {
        return People::add($this->mosque, $kind, ['name' => $name, 'mobile' => $mobile, 'village' => 'উত্তর পাড়া', 'note' => 'একটা নোট'], $this->mosqueUserId);
    }

    public function test_a_member_is_written_changed_ended_and_taken_up_again(): void
    {
        $this->get(route('panel.mosque_members.create'))->assertOk()->assertSee('পরের নম্বর (১)');
        $this->post(route('panel.mosque_members.store'), ['name' => 'মো: আব্দুল করিম', 'mobile' => '০১৭১১-০০০৯০১', 'village' => 'উত্তর পাড়া', 'number' => '১২', 'since' => '2020-01-05', 'both' => '1', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $party = Party::query()->sole();
        $this->assertSame(['মোঃ আব্দুল করিম', '+8801711000901', ['member', 'donor'], 12], [$party->name, $party->mobile, $party->roleKeys(), People::row($party)->number]);
        $this->get(route('panel.mosque_members.show', $party))->assertOk()->assertSee('সদস্য নম্বর ১২')->assertSee('০১৭১১০০০৯০১')->assertSee('দাতার তালিকায়ও আছেন')->assertSee('মাসিক চাঁদা, দান আর রসিদ');
        $this->post(route('panel.mosque_members.store'), ['name' => '', 'mobile' => '123', 'number' => '0', 'since' => '2030-01-01'])->assertSessionHasErrors(['name', 'mobile', 'number', 'since']);
        $this->get(route('panel.mosque_members.edit', $party))->assertOk();
        $this->put(route('panel.mosque_members.update', $party), ['name' => 'মোঃ আব্দুল করিম', 'mobile' => '০১৭১১০০০৯০২', 'number' => '১৫', 'note' => 'মুয়াজ্জিনের ভাই'])->assertSessionHasNoErrors();
        $this->assertSame(['+8801711000902', 15, 'মুয়াজ্জিনের ভাই', '2020-01-05'], [$party->refresh()->mobile, ($row = People::row($party))->number, $row->member_note, $row->member_since->toDateString()]);
        $this->post(route('panel.mosque_members.end', $party), ['day' => '2019-01-01'])->assertSessionHasErrors('day');
        $this->post(route('panel.mosque_members.end', $party), ['day' => '2026-12-23', 'reason' => 'গ্রাম ছেড়েছেন'])->assertSessionHasNoErrors();
        $this->get(route('panel.mosque_members.show', $party))->assertOk()->assertSee('এখন সদস্য নন')->assertSee('গ্রাম ছেড়েছেন');
        $this->get(route('panel.mosque_members.index', ['show' => 'former']))->assertOk()->assertSee('মোঃ আব্দুল করিম');
        $this->post(route('panel.mosque_members.resume', $party))->assertSessionHas('success');
        $this->assertNull(People::row($party)->member_until);
    }

    public function test_a_yes_is_asked_for_and_taken(): void
    {
        $this->person('রফিকুল ইসলাম', '+8801711000912');
        $data = ['name' => 'রফিক ভাই', 'mobile' => '০১৭১১০০০৯১২'];
        $this->from(route('panel.mosque_members.create'))->followingRedirects()->post(route('panel.mosque_members.store'), $data)->assertOk()->assertSee('হ্যাঁ, একই মানুষ')->assertSee('রফিকুল ইসলাম');
        $this->post(route('panel.mosque_members.store'), $data + ['same' => '1'])->assertSessionHasNoErrors();
        $this->from(route('panel.mosque_members.create'))->followingRedirects()->post(route('panel.mosque_members.store'), ['name' => 'রফিকুল ইসলাম'])->assertOk()->assertSee('একই নামের আরেকজন');
        $this->post(route('panel.mosque_members.store'), ['name' => 'রফিকুল ইসলাম', 'again' => '1', 'next' => '1'])->assertRedirect(route('panel.mosque_members.create'));
        $this->assertSame([2, 2], [Party::query()->count(), CommunityPerson::query()->count()]);
    }

    public function test_a_donor_with_consent_and_one_picked_from_the_party_list(): void
    {
        $this->post(route('panel.mosque_donors.store'), ['name' => 'শফিকুর রহমান', 'show_name' => '1'])->assertSessionHasNoErrors();
        $donor = Party::query()->sole();
        $this->get(route('panel.mosque_donors.show', $donor))->assertOk()->assertSee('২৩-১২-২০২৬ তারিখে লিখেছেন')->assertSee($this->mosqueOwner->name);
        $this->put(route('panel.mosque_donors.update', $donor), ['name' => 'শফিকুর রহমান'])->assertSessionHasNoErrors();
        $this->get(route('panel.mosque_donors.show', $donor))->assertSee('তুলে নিয়েছেন');
        $known = $this->person('নুরুল হক', '+8801711000917');
        $this->get(route('panel.mosque_donors.pick', ['q' => '০৯১৭']))->assertOk()->assertSee('নুরুল হক')->assertDontSee('শফিকুর রহমান');
        $this->post(route('panel.mosque_donors.store'), ['party_id' => (string) $known->getKey()])->assertSessionHasNoErrors();
        $this->assertSame([false, null], [People::row($known)->show_name, People::row($known)->show_name_on]);
        $this->assertContains('donor', $known->fresh()->roleKeys());
    }

    public function test_many_at_once_is_shown_first_and_saved_then(): void
    {
        $data = ['people' => "আব্দুল করিম, ০১৭১১০০০৯০১\nভুল ৯৯, ০১৭১১", 'since' => '2026-01-01', 'form_key' => (string) Str::uuid()];
        $this->get(route('panel.mosque_members.many'))->assertOk();
        $this->post(route('panel.mosque_members.many.store'), $data)->assertOk()->assertSee('১ জনকে তালিকায় তুলুন')->assertSee('নামে শুধু অক্ষর থাকবে');
        $this->assertSame(0, CommunityPerson::query()->count());
        $this->post(route('panel.mosque_members.many.store'), $data + ['save' => '1'])->assertRedirect(route('panel.mosque_members.many'));
        $this->get(route('panel.mosque_members.many'))->assertSee('ভুল ৯৯, ০১৭১১');
        $this->post(route('panel.mosque_members.many.store'), ['people' => 'আব্দুল করিম, ০১৭১১০০০৯০১', 'save' => '1', 'form_key' => $data['form_key']])->assertRedirect(route('panel.mosque_members.index'));
        $this->assertSame(1, CommunityPerson::query()->count());
        $this->post(route('panel.mosque_members.many.store'), [])->assertSessionHasErrors(['people', 'form_key']);
    }

    public function test_search_with_bangla_digits(): void
    {
        $this->member();
        $this->member('নুরুল হক', '+8801711000917');

        foreach (['২' => 'নুরুল হক', '০১৭১১ ০০০৯১৭' => 'নুরুল হক', '০৯০১' => 'আব্দুল করিম', 'করিম' => 'আব্দুল করিম', '+৮৮০১৭১১০০০৯০১' => 'আব্দুল করিম'] as $words => $name) {
            $this->get(route('panel.mosque_members.index', ['q' => $words]))->assertOk()->assertSee($name)->assertDontSee($name === 'নুরুল হক' ? 'আব্দুল করিম' : 'নুরুল হক');
        }

        $this->get(route('panel.mosque_members.index', ['q' => 'পাড়া']))->assertSee('নুরুল হক')->assertSee('আব্দুল করিম');
        $this->get(route('panel.mosque_members.index', ['q' => '%']))->assertDontSee('নুরুল হক');
    }

    public function test_the_list_on_paper_and_as_a_file(): void
    {
        $this->member();
        $this->get(route('panel.mosque_members.print'))->assertOk()->assertSee('আব্দুল করিম')->assertSee('মোট ১ জন')->assertDontSee('০১৭১১০০০৯০১');
        $this->get(route('panel.mosque_members.print', ['mobiles' => 1]))->assertOk()->assertSee('০১৭১১০০০৯০১');
        $this->get(route('panel.mosque_members.print', ['export' => 'xlsx', 'mobiles' => 1]))->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertSame(['community.mosque.member.exported', 'community.mosque.member.printed'], DB::table('audit_logs')->whereIn('event', ['community.mosque.member.exported', 'community.mosque.member.printed'])->orderBy('event')->pluck('event')->all());
        // Without the permission for people of M10 there is no mobile anywhere, and none to search by.
        $this->asMosqueStaff('data_entry', ['core.party.party.view', 'core.report.report.export']);
        $party = Party::query()->withoutGlobalScopes()->sole();

        foreach ([route('panel.mosque_members.index'), route('panel.mosque_members.show', $party), route('panel.mosque_members.print')] as $url) {
            $html = $this->get($url)->assertOk()->assertSee('আব্দুল করিম')->getContent();
            $this->assertDoesNotMatchRegularExpression('/1711000901|১৭১১০০০৯০১|0901|০৯০১/u', $html, $url);
        }

        $this->get(route('panel.mosque_members.print', ['mobiles' => 1]))->assertForbidden();
        $this->get(route('panel.mosque_members.print', ['export' => 'xlsx']))->assertForbidden();
        $this->get(route('panel.mosque_members.pick'))->assertForbidden();
        $this->get(route('panel.mosque_members.index', ['q' => '1711000901']))->assertDontSee('আব্দুল করিম');
        $this->from(route('panel.mosque_members.create'))->followingRedirects()->post(route('panel.mosque_members.store'), ['name' => 'অন্য জন', 'mobile' => '০১৭১১০০০৯০১'])->assertSee('আরেক নামে আছে')->assertDontSee('আব্দুল করিম');
    }

    public function test_each_list_needs_its_own_permission(): void
    {
        $member = $this->member();
        $donor = $this->member('শফিকুর রহমান', '+8801711000921', People::DONOR);
        $both = $this->person('নুরুল হক', '+8801711000917', ['customer', 'member', 'donor']);
        $this->asMosqueStaff('data_entry', ['community.mosque.donor.view', 'community.mosque.donor.manage', 'community.mosque.member.manage']);
        $this->get(route('panel.mosque_members.index'))->assertOk()->assertDontSee(route('panel.mosque_members.create'));
        $this->get(route('panel.mosque_donors.index'))->assertForbidden();
        $this->get(route('panel.mosque_donors.show', $donor))->assertForbidden();
        $this->post(route('panel.mosque_members.store'), ['name' => 'ক খ'])->assertForbidden();
        $this->post(route('panel.mosque_members.end', $member), ['day' => '2026-12-23'])->assertForbidden();
        // Not on the list of members: nobody here, and no word that he gives.
        $this->get(route('panel.mosque_members.show', $donor))->assertNotFound();
        $this->get(route('panel.mosque_members.show', $both))->assertOk()->assertDontSee('দাতার তালিকায়ও আছেন');
    }

    public function test_the_party_list_does_not_tell_who_belongs_or_gives(): void
    {
        $donor = $this->member('শফিকুর রহমান', '+8801711000921', People::DONOR);
        $both = $this->person('নুরুল হক', '+8801711000917', ['customer', 'donor']);
        $this->get(route('panel.parties.index', ['role' => 'donor']))->assertOk()->assertSee('শফিকুর রহমান')->assertSee('নুরুল হক');
        $this->get(route('panel.parties.edit', $donor))->assertOk();
        // The viewer of a business sees neither list.
        $this->asMosqueStaff('viewer');
        $this->get(route('panel.mosque_members.index'))->assertForbidden();
        // "দাতা", but not "ঋণদাতা".
        $told = '/(?<!ঋণ)দাতা/u';
        $this->assertDoesNotMatchRegularExpression($told, $this->get(route('panel.parties.index'))->assertOk()->assertSee('নুরুল হক')->assertDontSee('শফিকুর রহমান')->getContent());
        $this->assertDoesNotMatchRegularExpression($told, $this->get(route('panel.parties.show', $both))->assertOk()->getContent());
        $this->get(route('panel.parties.show', $donor))->assertNotFound();
        // Whoever may change people but not see donors: the role stays as it is.
        $this->asMosqueStaff('manager', ['community.mosque.donor.view', 'community.mosque.donor.manage']);
        $this->get(route('panel.parties.edit', $both))->assertOk()->assertDontSee('value="donor"', false)->assertSee('value="member"', false);
        $this->put(route('panel.parties.update', $both), ['name' => 'নুরুল হক', 'mobile' => '+8801711000917', 'roles' => ['customer', 'supplier']])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['customer', 'supplier', 'donor'], $both->fresh()->roleKeys());
        $this->post(route('panel.parties.role_close', [$both, 'donor']))->assertNotFound();
    }

    public function test_a_phone_gets_only_the_roles_its_user_may_see(): void
    {
        $donor = $this->member('শফিকুর রহমান', '+8801711000921', People::DONOR);
        $both = $this->person('নুরুল হক', '+8801711000917', ['customer', 'donor']);
        $this->travel(5)->seconds();
        $pull = function () {
            SyncEntities::flush();
            SyncGate::flush();

            return collect($this->getJson(route('panel.api_sync_pull'))->assertOk()->json('changes.party'))->map(fn ($p) => collect($p['allRoles'] ?? [])->pluck('role_key')->sort()->values()->all() + ['id' => $p['id']])->keyBy('id')->map(fn ($r) => array_values(array_diff_key($r, ['id' => 1])));
        };
        $this->assertEquals([(string) $donor->getKey() => ['donor'], (string) $both->getKey() => ['customer', 'donor']], $pull()->all());
        $this->asMosqueStaff('viewer');
        $this->assertEquals([(string) $both->getKey() => ['customer']], $pull()->all());
    }

    public function test_people_of_another_mosque_and_a_module_that_is_off(): void
    {
        $other = BusinessSetup::create(User::factory()->create(), ['name' => 'আরেক মসজিদ', 'type' => 'mosque', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $theirs = People::add($other, People::MEMBER, ['name' => 'অন্য মসজিদের জন'], $this->mosqueUserId);

        foreach ([['get', 'show'], ['get', 'edit'], ['put', 'update'], ['post', 'end'], ['post', 'resume']] as [$verb, $page]) {
            $this->{$verb}(route('panel.mosque_members.'.$page, $theirs), ['name' => 'ক খ', 'day' => '2026-12-23'])->assertNotFound();
        }

        $this->get(route('panel.mosque_members.index'))->assertOk()->assertDontSee('অন্য মসজিদের জন');
        BusinessModule::query()->updateOrCreate(['business_id' => $this->mosque->getKey(), 'module' => 'M48'], ['enabled' => false]);
        $this->freshAccess();
        $this->assertNotSame(200, $this->get(route('panel.mosque_members.index'))->getStatusCode());
    }

    public function test_every_page_in_english_has_its_words(): void
    {
        $member = $this->member('Abdul Karim');
        $gone = $this->member('Nurul Haque', '+8801711000917');
        $donor = $this->member('Shafiq Rahman', '+8801711000921', People::DONOR);
        People::update($this->mosque, People::DONOR, $donor, ['show_name' => true], $this->mosqueUserId);
        People::end($this->mosque, People::MEMBER, $gone, '2026-12-23', 'Moved');
        $this->person('Rafiq Mia', '+8801711000955', ['member']);
        $this->withSession(['locale' => 'en']);
        $pages = [];

        foreach (['members' => $member, 'donors' => $donor] as $list => $one) {
            $r = fn (string $page, mixed $with = []) => route('panel.mosque_'.$list.'.'.$page, $with);
            array_push($pages, $r('index'), $r('index', ['show' => 'former']), $r('index', ['q' => 'zzz']), $r('create'), $r('pick'), $r('many'), $r('show', $one), $r('edit', $one), $r('print', ['mobiles' => 1]));
        }

        foreach ([...$pages, route('panel.mosque_members.show', $gone)] as $url) {
            $this->words($this->get($url)->assertOk()->getContent(), $url);
        }

        $html = $this->post(route('panel.mosque_members.many.store'), ['people' => "Abdul Karim, 01711000901\nNew Man\nx9, 017", 'form_key' => (string) Str::uuid()])->assertOk()->getContent();
        $this->words($html, 'many');
    }

    private function words(string $html, string $url): void
    {
        $this->assertDoesNotMatchRegularExpression('/(community_people|committees)\.[a-z]/', (string) preg_replace('/(name|href|action)="[^"]*"/', '', $html), $url);
        $this->assertDoesNotMatchRegularExpression('/@(if|else|end|allowed|foreach|include|unless|php|error|class)/', $html, $url);
    }
}
