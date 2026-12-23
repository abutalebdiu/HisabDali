<?php

namespace App\Modules\Committees\Tests;

use App\Models\User;
use App\Modules\Committees\Models\Committee;
use App\Modules\Committees\Models\CommitteePerson;
use App\Modules\Committees\Support\Committees;
use App\Modules\Committees\Support\Seats;
use App\Modules\CommunityPeople\Support\CommunitySettings;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CommunityPeople\Tests\MosqueSetup;
use App\Support\Business\BusinessSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M48.01 The pages of committees: forms with a yes, posts, copy, paper, who sees what, English. Added by hand (batch 29). */
class CommitteePagesTest extends TestCase
{
    use MosqueSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMosque();
    }

    /** With আব্দুল করিম as its president. */
    private function committee(string $name = 'পরিচালনা কমিটি', string $person = 'আব্দুল করিম', string $mobile = '+8801711000901'): Committee
    {
        $row = Committees::save($this->mosque, null, ['name' => $name, 'kind' => 'managing', 'from_on' => '2024-01-10', 'until_on' => '2027-01-09', 'approved_by' => 'মুসল্লিদের সভা'], $this->mosqueUserId);
        Seats::add($row, ['name' => $person, 'mobile' => $mobile, 'post' => 'president'], $this->mosqueUserId);

        return $row;
    }

    public function test_the_first_committee_and_its_people(): void
    {
        $this->get(route('panel.committees.index'))->assertOk()->assertSee('এখনো কোনো কমিটি লেখা হয়নি');
        $this->get(route('panel.committees.create'))->assertOk();
        $this->post(route('panel.committees.store'), [])->assertSessionHasErrors(['name', 'kind', 'from_on']);
        $this->post(route('panel.committees.store'), ['name' => 'মিনার', 'kind' => 'other', 'from_on' => '2027-01-01'])->assertSessionHasErrors(['kind_words', 'from_on']);
        $this->post(route('panel.committees.store'), ['name' => 'পরিচালনা কমিটি', 'kind' => 'managing', 'from_on' => '2024-01-10', 'until_on' => '2027-01-09', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $row = Committee::query()->sole();
        $member = People::add($this->mosque, People::MEMBER, ['name' => 'আব্দুল করিম', 'mobile' => '+8801711000901'], $this->mosqueUserId);
        $this->person('নুরুল হক', '+8801711000917');
        $this->get(route('panel.committees.people.create', $row))->assertOk()->assertSee('আব্দুল করিম (১)')->assertSee('নুরুল হক (•• ০৯১৭)');
        $this->get(route('panel.committees.people.create', ['committee' => $row, 'q' => '০৯১৭']))->assertOk()->assertSee('নুরুল হক')->assertDontSee('আব্দুল করিম');
        $this->post(route('panel.committees.people.store', $row), ['party_id' => (string) $member->getKey(), 'post' => 'president', 'from_on' => '2024-01-10'])->assertRedirect(route('panel.committees.show', $row));
        $this->post(route('panel.committees.people.store', $row), ['name' => 'মো: কবির হোসেন', 'mobile' => '০১৭১১০০০৯৩১', 'post_words' => 'কোষাধ্যক্ষ', 'next' => '1'])->assertRedirect(route('panel.committees.people.create', $row));
        $this->assertSame('treasurer', CommitteePerson::query()->latest('sort')->first()->post);
        $this->from(route('panel.committees.people.create', $row))->followingRedirects()->post(route('panel.committees.people.store', $row), ['name' => 'আবুল কাশেম', 'post' => 'president'])->assertOk()->assertSee('হ্যাঁ, এই পদে দুজন থাকবেন')->assertSee('সভাপতি পদে এখন আব্দুল করিম আছেন');
        $this->post(route('panel.committees.people.store', $row), ['name' => 'আবুল কাশেম', 'post' => 'president', 'two' => '1'])->assertSessionHasNoErrors();
        $this->get(route('panel.committees.show', $row))->assertOk()->assertSeeInOrder(['সভাপতি', 'আব্দুল করিম', 'সভাপতি', 'আবুল কাশেম', 'কোষাধ্যক্ষ', 'মোঃ কবির হোসেন'])->assertSee('মেয়াদ শেষ হতে ১৭ দিন বাকি')->assertSee('পরিচালনা কমিটি ১৫ জনের')->assertSee('BSS')->assertSee(route('panel.staff.index'));
        $this->get(route('panel.mosque_members.show', $member))->assertSee('কমিটিতে')->assertSee('পরিচালনা কমিটি');
        $seat = CommitteePerson::query()->where('party_id', $member->getKey())->sole();
        $this->get(route('panel.committees.people.edit', [$row, $seat]))->assertOk();
        $this->put(route('panel.committees.people.update', [$row, $seat]), ['post_words' => 'উপদেষ্টা', 'from_on' => '2024-01-10', 'sort' => '৫'])->assertSessionHasNoErrors();
        $this->assertSame(['উপদেষ্টা', 5], [$seat->refresh()->post, $seat->sort]);
        $this->post(route('panel.committees.people.leave', [$row, $seat]), ['day' => '2026-12-01', 'reason' => 'বিদেশ গেছেন'])->assertSessionHasNoErrors();
        $this->get(route('panel.committees.show', $row))->assertSee('বিদেশ গেছেন')->assertSee('আগেই সরে গেছেন');
        $this->delete(route('panel.committees.people.destroy', [$row, $seat]))->assertSessionHas('success');
        $this->assertSame(2, CommitteePerson::query()->count());
    }

    public function test_the_next_committee_from_the_old_one_with_a_yes(): void
    {
        $old = $this->committee();
        $seat = $old->seats()->first();
        $this->get(route('panel.committees.create', ['copy' => $old->getKey()]))->assertOk()->assertSee('আব্দুল করিম')->assertSee('value="'.$seat->getKey().'"', false);
        $data = ['name' => 'নতুন কমিটি', 'kind' => 'managing', 'from_on' => '2026-12-20', 'copy' => (string) $old->getKey(), 'seats' => [(string) $seat->getKey()], 'form_key' => (string) Str::uuid(), '_ticks' => ['seats']];
        $this->from(route('panel.committees.create', ['copy' => $old->getKey()]))->followingRedirects()->post(route('panel.committees.store'), $data)->assertOk()->assertSee('হ্যাঁ, আগের কমিটি শেষ করে')->assertSee('আব্দুল করিম');
        $this->assertTrue($old->fresh()->isOpen());
        $this->post(route('panel.committees.store'), $data + ['end_old' => '1'])->assertSessionHasNoErrors();
        $new = Committees::managing($this->mosque);
        $this->assertSame(['নতুন কমিটি', 1, '2026-12-20'], [$new->name, $new->seats()->count(), $old->fresh()->ended_on->toDateString()]);
        $this->get(route('panel.committees.index'))->assertOk()->assertSee('আগের কমিটি')->assertSeeInOrder(['নতুন কমিটি', 'পরিচালনা কমিটি']);
        $this->post(route('panel.committees.reopen', $old))->assertSessionHas('error');
        // An ended one is not opened by a day that is emptied in the form.
        $this->put(route('panel.committees.update', $old), ['name' => 'আগের', 'kind' => 'managing', 'from_on' => '2024-01-10', 'ended_on' => ''])->assertSessionHasNoErrors();
        $this->assertFalse($old->fresh()->isOpen());
        $this->post(route('panel.committees.end', $new), ['day' => '২'])->assertSessionHasErrors('day');
        $this->post(route('panel.committees.end', $new), ['day' => '2026-12-23', 'words' => 'সভায় ভেঙে দেওয়া'])->assertSessionHasNoErrors();
        $this->get(route('panel.committees.show', $new))->assertSee('সভায় ভেঙে দেওয়া')->assertSee('আবার চালু করুন');
        $this->post(route('panel.committees.reopen', $new))->assertSessionHas('success');
    }

    public function test_on_paper_mobiles_only_for_whoever_may(): void
    {
        $row = $this->committee();
        $this->get(route('panel.committees.print', $row))->assertOk()->assertSee('সভাপতি')->assertSee('মুসল্লিদের সভা')->assertDontSee('০১৭১১০০০৯০১');
        $this->get(route('panel.committees.print', ['committee' => $row, 'mobiles' => 1]))->assertOk()->assertSee('০১৭১১০০০৯০১');
        $this->asMosqueStaff('viewer');
        $this->get(route('panel.committees.show', $row))->assertOk()->assertSee('০১৭১১০০০৯০১')->assertDontSee('মানুষ যোগ করুন');
        $this->get(route('panel.committees.create'))->assertForbidden();
        $this->post(route('panel.committees.end', $row), ['day' => '2026-12-23'])->assertForbidden();
        $this->asMosqueStaff('data_entry', ['core.party.party.view']);
        $this->get(route('panel.committees.print', ['committee' => $row, 'mobiles' => 1]))->assertForbidden();
        $this->assertDoesNotMatchRegularExpression('/711000901|৭১১০০০৯০১/u', $this->get(route('panel.committees.show', $row))->assertOk()->getContent());
        $this->asMosqueStaff('manager', ['community.mosque.committee.view', 'community.mosque.committee.manage']);
        $this->get(route('panel.committees.index'))->assertForbidden();
        $this->get(route('panel.mosque_members.show', $row->seats()->first()->party_id))->assertOk()->assertDontSee('কমিটিতে');
    }

    public function test_whom_one_may_pick_follows_the_permissions(): void
    {
        $row = $this->committee();
        People::add($this->mosque, People::MEMBER, ['name' => 'আবুল কাশেম'], $this->mosqueUserId);
        People::add($this->mosque, People::DONOR, ['name' => 'শফিকুর রহমান'], $this->mosqueUserId);
        $this->person('নুরুল হক', '+8801711000917');
        $this->asMosqueStaff('manager', ['community.mosque.member.view', 'community.mosque.member.manage', 'community.mosque.donor.view', 'community.mosque.donor.manage']);
        $this->get(route('panel.committees.people.create', $row))->assertOk()->assertSee('নুরুল হক')->assertDontSee('আবুল কাশেম')->assertDontSee('শফিকুর রহমান')->assertDontSee('তালিকায় না থাকলে');
        $this->post(route('panel.committees.people.store', $row), ['name' => 'নতুন জন', 'post' => 'member'])->assertForbidden();
    }

    public function test_another_mosque(): void
    {
        $row = $this->committee();
        $other = BusinessSetup::create(User::factory()->create(), ['name' => 'আরেক মসজিদ', 'type' => 'mosque', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $theirs = Committees::save($other, null, ['name' => 'তাঁদের কমিটি', 'kind' => 'managing', 'from_on' => '2024-01-01'], $this->mosqueUserId);
        $seat = Seats::add($theirs, ['name' => 'অন্য জন', 'post' => 'president'], $this->mosqueUserId);
        $this->get(route('panel.committees.show', $theirs))->assertNotFound();
        $this->get(route('panel.committees.index'))->assertDontSee('তাঁদের কমিটি');
        $this->get(route('panel.committees.people.edit', [$row, $seat]))->assertNotFound();
        $this->delete(route('panel.committees.people.destroy', [$row, $seat]))->assertNotFound();
        $this->get(route('panel.committees.create', ['copy' => $theirs->getKey()]))->assertOk()->assertDontSee('অন্য জন');
        $this->post(route('panel.committees.store'), ['name' => 'নকল', 'kind' => 'building', 'from_on' => '2026-12-01', 'copy' => (string) $theirs->getKey(), 'seats' => [(string) $seat->getKey()]])->assertSessionHasErrors('copy');
        $this->assertSame(1, Committee::query()->count());
    }

    public function test_the_notice_is_set_with_bangla_digits(): void
    {
        $this->get(route('panel.committees.settings'))->assertOk()->assertSee('value="৩০"', false);
        $this->put(route('panel.committees.settings.save'), ['end_days' => '৪৫'])->assertSessionHasNoErrors();
        $this->assertSame(['end_notice' => false, 'end_days' => 45], CommunitySettings::of($this->mosque->fresh()));
        $this->put(route('panel.committees.settings.save'), ['end_days' => '500'])->assertSessionHasErrors('end_days');
    }

    public function test_every_page_in_english_has_its_words(): void
    {
        $row = $this->committee('Managing committee', 'Abdul Karim');
        Seats::leave(Seats::add($row, ['name' => 'Nurul Haque', 'post' => 'member'], $this->mosqueUserId), '2026-12-01', 'Moved');
        $old = Committees::save($this->mosque, null, ['name' => 'Earlier committee', 'kind' => 'managing', 'from_on' => '2020-01-10', 'ended_on' => '2024-01-10'], $this->mosqueUserId);
        $this->withSession(['locale' => 'en']);

        foreach ([route('panel.committees.index'), route('panel.committees.create'), route('panel.committees.create', ['copy' => $row->getKey()]), route('panel.committees.show', $row), route('panel.committees.show', $old), route('panel.committees.edit', $old), route('panel.committees.settings'), route('panel.committees.print', ['committee' => $row, 'mobiles' => 1]), route('panel.committees.people.create', $row), route('panel.committees.people.edit', [$row, $row->seats()->first()])] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/(community_people|committees)\.[a-z]/', (string) preg_replace('/(name|href|action)="[^"]*"/', '', $html), $url);
            $this->assertDoesNotMatchRegularExpression('/@(if|else|end|allowed|foreach|include|unless|php|error|class)/', $html, $url);
        }
    }
}
