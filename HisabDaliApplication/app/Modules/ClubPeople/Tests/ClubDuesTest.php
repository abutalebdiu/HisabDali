<?php

namespace App\Modules\ClubPeople\Tests;

use App\Models\Voucher;
use App\Modules\ClubGifts\Models\ClubGift;
use App\Modules\ClubGifts\Support\Gifts;
use App\Modules\ClubPeople\Support\ClubDues;
use App\Modules\ClubPeople\Support\ClubException;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\Parties\Models\Party;
use App\Modules\RegularDues\Support\DuePlans;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M51.01 Subscriptions of the members of a club. Added by hand (batch 31). */
class ClubDuesTest extends TestCase
{
    use ClubSetup;
    use RefreshDatabase;

    private Party $karim;

    private Party $rahima;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpClub();
        $this->karim = $this->clubMember();
        $this->rahima = $this->clubMember('রহিমা বেগম', '+8801711000702');
    }

    /** @return array<string, mixed> */
    private function state(Party $party): array
    {
        return ClubDues::one($this->club, $party)['state'];
    }

    private function set(int $taka = 200, string $freq = 'monthly', string $from = '2026-10-01', ?Party $only = null): void
    {
        ClubDues::set($this->club, array_map(fn (Party $p) => (string) $p->getKey(), $only === null ? [$this->karim, $this->rahima] : [$only]), $taka * 100, $freq, $from, $this->clubUserId);
    }

    public function test_one_press_sets_many_and_changes_who_has_one(): void
    {
        $this->set(150, 'monthly', '2026-10-01', $this->karim);
        $this->post(route('panel.club_dues.set.save'), ['members' => [(string) $this->karim->getKey(), (string) $this->rahima->getKey()], 'amount' => '২০০', 'freq' => 'monthly', 'from' => '2026-12-01'])->assertSessionHasNoErrors()->assertSessionHas('success', 'চাঁদা ঠিক করা হয়েছে। নতুন: ১ জন, অঙ্ক বদলেছে: ১ জন।');
        // Karim: October and November at 150, December at 200; Rahima begins in December.
        $this->assertSame([500_00, 200_00], [$this->state($this->karim)['owed'], $this->state($this->rahima)['owed']]);
        // The same press once more changes nothing.
        $this->set(200, 'monthly', '2026-12-01');
        $this->assertSame([500_00, 200_00], [$this->state($this->karim)['owed'], $this->state($this->rahima)['owed']]);
        $this->post(route('panel.club_dues.set.save'), ['amount' => '200', 'freq' => 'monthly', 'from' => '2026-12-01'])->assertSessionHasErrors('members');
    }

    public function test_a_life_member_and_a_stranger_get_none(): void
    {
        People::update($this->club, People::MEMBER, $this->karim, ['member_kind' => 'life'], $this->clubUserId);
        $this->get(route('panel.club_dues.set'))->assertOk()->assertDontSee('আব্দুল করিম')->assertSee('রহিমা বেগম');
        $this->post(route('panel.club_dues.set.save'), ['members' => [(string) $this->karim->getKey(), (string) $this->rahima->getKey()], 'amount' => '200', 'freq' => 'monthly', 'from' => '2026-12-01'])->assertSessionHasErrors('members');
        // All or nobody.
        $this->assertCount(0, DuePlans::of($this->club, DuePlans::SUBSCRIPTION));

        try {
            $this->set(200, 'monthly', '2026-12-01', $this->clubDonor());
            $this->fail('A donor is no member.');
        } catch (ClubException $e) {
            $this->assertSame('not_member', $e->reason);
        }
    }

    public function test_a_yearly_subscription_counts_by_year(): void
    {
        $this->set(1200, 'yearly', '2025-01-01', $this->karim);
        $this->assertSame(2400_00, $this->state($this->karim)['owed']);
        Gifts::take($this->club, ['kind' => 'subscription', 'party_id' => (string) $this->karim->getKey(), 'paisa' => 1200_00, 'account_id' => $this->clubCash, 'day' => '2026-12-23'], $this->clubUserId);
        $this->assertSame(['2025-01-01', 1200_00], [$this->state($this->karim)['paid_until'], $this->state($this->karim)['owed']]);
        $this->get(route('panel.club_dues.show', $this->karim))->assertOk()->assertSee('প্রতি বছরে ৳১,২০০')->assertSee('২০২৫ পর্যন্ত');
    }

    public function test_the_sheet_writes_each_member_once(): void
    {
        $this->set();
        [$a, $b] = [(string) $this->karim->getKey(), (string) $this->rahima->getKey()];
        $form = ['amount' => [$a => '৬০০', $b => ''], 'full' => [$b => '60000'], 'seen' => [$a => 0, $b => 0], 'account_id' => $this->clubCash, 'day' => '2026-12-23', 'form_key' => (string) Str::uuid()];
        $this->post(route('panel.club_dues.collect'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.club_dues.collect'), $form)->assertSessionHasNoErrors();
        $this->assertSame([2, -1200_00], [ClubGift::query()->count(), $this->clubBooks('4972')]);
        $this->assertSame(0, $this->state($this->karim)['owed']);
        $this->get(route('panel.club_gifts.receipts', ClubGift::query()->value('sheet_key')))->assertOk()->assertSee('রহিমা বেগম');

        // A sheet that was opened before that: nothing is written twice.
        $this->post(route('panel.club_dues.collect'), ['form_key' => (string) Str::uuid()] + $form)->assertSessionHasErrors(['amount.'.$a, 'amount.'.$b]);
        $this->assertSame(2, ClubGift::query()->count());

        // Taken back from the page of vouchers: the months are open again.
        \App\Modules\Vouchers\Support\Vouchers::reverse(Voucher::query()->where('party_id', $a)->sole(), 'ভুল মানুষের নামে লেখা', $this->clubUserId);
        $this->assertSame(600_00, $this->state($this->karim)['owed']);
    }

    public function test_letting_off_the_open_sum_from_before_and_the_end(): void
    {
        $this->set();
        $show = route('panel.club_dues.show', $this->karim);
        $this->from($show)->post(route('panel.club_dues.let_off', $this->karim), ['due_day' => '2026-11-01', 'why' => 'অসুস্থ ছিলেন'])->assertSessionHasNoErrors();
        $this->assertSame(400_00, $this->state($this->karim)['owed']);
        $this->post(route('panel.club_dues.let_off', $this->karim), ['due_day' => '2026-11-05', 'why' => 'কিছু একটা'])->assertSessionHasErrors('due_day');
        $this->post(route('panel.club_dues.opening', $this->karim), ['opening' => '৩৫০'])->assertSessionHasNoErrors();
        $this->assertSame(750_00, $this->state($this->karim)['owed']);
        $this->post(route('panel.club_dues.change', $this->karim), ['amount' => '৩০০', 'freq' => 'monthly', 'from' => '2026-12-01'])->assertSessionHasNoErrors();
        $this->assertSame(850_00, $this->state($this->karim)['owed']);
        $this->post(route('panel.club_dues.stop', $this->rahima), ['last_day' => '2026-11-30'])->assertSessionHasNoErrors();
        $this->assertSame(400_00, $this->state($this->rahima)['owed']);
        // No line of the change log says how much.
        $this->assertSame(0, DB::table('audit_logs')->where('event', 'like', 'community.club.subscription.%')->where(fn ($q) => $q->whereRaw("coalesce(summary, '') ~ '[৳]'")->orWhereRaw("coalesce(meta::text, '') like '%paisa%'"))->count());
        $this->get($show)->assertOk()->assertSee('মাফ: অসুস্থ ছিলেন');
    }

    public function test_whoever_leaves_owes_nothing_after_the_last_day_and_may_still_pay(): void
    {
        $this->set();
        $this->post(route('panel.club_members.end', $this->karim), ['day' => '2026-11-15'])->assertSessionHasNoErrors();
        $this->clubClock('2027-03-10 11:00');
        $this->assertSame(400_00, $this->state($this->karim)['owed']);
        $this->assertSame(1200_00, $this->state($this->rahima)['owed']);
        Gifts::take($this->club, ['kind' => 'subscription', 'party_id' => (string) $this->karim->getKey(), 'paisa' => 400_00, 'account_id' => $this->clubCash, 'day' => '2027-03-10'], $this->clubUserId);
        $this->assertSame(0, $this->state($this->karim)['owed']);
    }

    public function test_who_may_set_collect_and_see(): void
    {
        $this->set();
        $this->asClubStaff('data_entry', ['community.club.member.manage', 'community.club.gift.record', 'community.club.gift.view', 'core.party.party.view']);
        $this->assertDoesNotMatchRegularExpression('/1711000701|১৭১১০০০৭০১/u', $this->get(route('panel.club_dues.index'))->assertOk()->assertSee('আব্দুল করিম')->getContent());
        $this->get(route('panel.club_dues.show', $this->karim))->assertOk()->assertDontSee('যা দিয়েছেন');
        $this->get(route('panel.club_dues.set'))->assertForbidden();
        $this->get(route('panel.club_dues.sheet'))->assertForbidden();
        $this->post(route('panel.club_dues.stop', $this->karim), ['last_day' => '2026-12-01'])->assertForbidden();
        $this->signInOwner('club');
        $this->get(route('panel.club_dues.show', $this->karim))->assertNotFound();
        $this->post(route('panel.club_dues.collect'), ['amount' => [(string) $this->karim->getKey() => '100'], 'account_id' => $this->clubCash, 'day' => '2026-12-23', 'form_key' => (string) Str::uuid()])->assertSessionHasErrors();
        $this->assertSame(0, ClubGift::query()->withoutGlobalScopes()->count());
    }

    public function test_every_page_in_both_languages_without_missing_words(): void
    {
        $empty = [['index'], ['set'], ['settings'], ['sheet'], ['paper']];
        $this->pages($empty);
        $this->set();
        Gifts::take($this->club, ['kind' => 'subscription', 'party_id' => (string) $this->karim->getKey(), 'paisa' => 300_00, 'account_id' => $this->clubCash, 'day' => '2026-12-23'], $this->clubUserId);
        $this->pages([...$empty, ['show', $this->karim]]);
    }

    /** @param list<array<int, mixed>> $pages */
    private function pages(array $pages): void
    {
        foreach (['bn', 'en'] as $lang) {
            $this->withSession(['locale' => $lang]);

            foreach ($pages as $page) {
                $text = strip_tags((string) $this->get(route('panel.club_dues.'.$page[0], $page[1] ?? []))->assertOk()->getContent());
                $this->assertDoesNotMatchRegularExpression('/\b(community_people|club_people|club_gifts|mosque_donations|regular_dues)\.[a-z_]+/', $text, $lang.' '.$page[0]);
                $this->assertDoesNotMatchRegularExpression('/মসজিদ|mosque|আল্লাহ/iu', $text, $lang.' '.$page[0]);
            }
        }
    }
}
