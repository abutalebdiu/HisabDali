<?php

namespace App\Modules\ClubGifts\Tests;

use App\Models\Voucher;
use App\Modules\ClubGifts\Models\ClubGift;
use App\Modules\ClubGifts\Models\ClubThing;
use App\Modules\ClubGifts\Support\GiftReport;
use App\Modules\ClubGifts\Support\Gifts;
use App\Modules\ClubGifts\Support\Things;
use App\Modules\ClubPeople\Support\ClubDues;
use App\Modules\ClubPeople\Support\ClubException;
use App\Modules\ClubPeople\Tests\ClubSetup;
use App\Modules\CommunityWorks\Models\CommunityWork;
use App\Modules\CommunityWorks\Support\Works;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M51.02 Money and goods given to a club. Added by hand (batch 31). */
class ClubGiftTest extends TestCase
{
    use ClubSetup;
    use RefreshDatabase;

    private Party $donor;

    private Party $member;

    private CommunityWork $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpClub();
        $this->donor = $this->clubDonor();
        $this->member = $this->clubMember();
        $this->project = Works::save($this->club, Works::PROGRAM, null, ['name' => 'শীতবস্ত্র বিতরণ', 'starts_on' => '2026-12-01', 'started' => true], $this->clubUserId);
    }

    /** @param array<string, mixed> $more @return array<string, mixed> what the web form sends */
    private function form(array $more = []): array
    {
        return $more + ['who' => 'known', 'party_id' => (string) $this->donor->getKey(), 'kind' => 'donation', 'amount' => '৫০০', 'account_id' => $this->clubCash, 'day' => '2026-12-23', 'form_key' => (string) Str::uuid()];
    }

    /** @param array<string, mixed> $more */
    private function give(int $taka, string $kind = 'donation', ?Party $who = null, array $more = []): ClubGift
    {
        return Gifts::take($this->club, $more + ['kind' => $kind, 'party_id' => (string) ($who ?? $this->donor)->getKey(), 'paisa' => $taka * 100, 'account_id' => $this->clubCash, 'day' => '2026-12-23'], $this->clubUserId);
    }

    /** @param array<string, mixed> $data */
    private function refused(string $reason, array $data): void
    {
        try {
            Gifts::take($this->club, $data + ['paisa' => 100_00, 'account_id' => $this->clubCash, 'day' => '2026-12-23'], $this->clubUserId);
            $this->fail('Not refused: '.$reason);
        } catch (ClubException $e) {
            $this->assertSame($reason, $e->reason);
        }
    }

    public function test_every_kind_stands_on_its_own_account(): void
    {
        ClubDues::set($this->club, [(string) $this->member->getKey()], 200_00, 'monthly', '2026-12-01', $this->clubUserId);
        $this->give(200, 'subscription', $this->member);
        $this->give(50, 'admission', $this->member);
        $this->give(500);
        $this->give(3000, 'grant');
        $this->assertSame([-200_00, -50_00, -500_00, -3000_00, 13750_00], array_map(fn (string $code) => $this->clubBooks($code), ['4972', '4977', '4971', '4983', '1010']));
        $this->assertSame(-500_00, $this->clubBooks('4971', $this->donor));
        $this->assertSame(['donation' => 500_00, 'subscription' => 200_00, 'admission' => 50_00, 'grant' => 3000_00, 'foreign' => 0], Gifts::figures($this->club, '2026-12-01', '2026-12-31'));
        $this->assertStringStartsWith('NC-', (string) Voucher::query()->where('voucher_type', 'club_gift')->value('number'));
    }

    public function test_the_form_writes_once_with_a_project_and_the_receipt_keeps_the_name_when_asked(): void
    {
        $form = $this->form(['operation_id' => (string) $this->project->getKey(), 'hide_name' => '1', 'words' => 'কম্বলের জন্য']);
        $this->post(route('panel.club_gifts.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.club_gifts.store'), $form)->assertSessionHasNoErrors();
        $gift = ClubGift::query()->sole();
        $this->assertSame([500_00, (string) $this->project->getKey()], [(int) $gift->voucher->total_paisa, (string) $gift->voucher->operation_id]);
        $this->assertSame(['spent' => 0, 'given' => 500_00], Works::figures($this->project));
        $this->get(route('panel.club_gifts.show', $gift))->assertOk()->assertSee('শফিকুর রহমান')->assertSee('শীতবস্ত্র বিতরণ')->assertSee('৳৫০০');

        foreach (['thermal80', 'a5'] as $paper) {
            $this->get(route('panel.club_gifts.receipt', [$gift, 'paper' => $paper]))->assertOk()->assertSee('একজন দাতা')->assertDontSee('শফিকুর রহমান')->assertDontSee('০১৭১১০০০৭২১');
        }

        $this->get(route('panel.vouchers.show', $gift->voucher))->assertOk()->assertSee(route('panel.club_gifts.show', $gift));
    }

    public function test_who_may_give_what(): void
    {
        $id = (string) $this->donor->getKey();
        $this->refused('member_only', ['kind' => 'subscription', 'party_id' => $id]);
        $this->refused('member_only', ['kind' => 'admission', 'who' => 'nameless']);
        $this->refused('no_plan', ['kind' => 'subscription', 'party_id' => (string) $this->member->getKey()]);
        $this->refused('name_needed', ['kind' => 'grant', 'who' => 'nameless']);
        $this->refused('who', ['kind' => 'donation', 'party_id' => (string) Str::uuid()]);
        $this->refused('project', ['kind' => 'donation', 'party_id' => $id, 'operation_id' => (string) Str::uuid()]);
        $this->refused('kind', ['kind' => 'zakat', 'party_id' => $id]);
        $this->assertSame(0, ClubGift::query()->count());
        // Without a name: a plain donation.
        $this->post(route('panel.club_gifts.store'), $this->form(['who' => 'nameless']))->assertSessionHasNoErrors();
        $this->assertTrue(ClubGift::query()->sole()->hide_name);
        // A new donor from the form is on the list afterwards.
        $this->post(route('panel.club_gifts.store'), $this->form(['who' => 'new', 'name' => 'নুরুল হক', 'mobile' => '০১৭১১০০০৭৩৩']))->assertSessionHasNoErrors();
        $this->get(route('panel.club_donors.index'))->assertSee('নুরুল হক');
        $this->post(route('panel.club_gifts.store'), $this->form(['amount' => '০']))->assertSessionHasErrors('amount');
        $this->post(route('panel.club_gifts.store'), $this->form(['day' => '2026-12-24']))->assertSessionHasErrors('day');
    }

    public function test_taking_back_needs_a_reason_and_the_permission(): void
    {
        $gift = $this->give(500);
        $this->post(route('panel.club_gifts.reverse', $gift), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->asClubStaff('data_entry');
        $this->post(route('panel.club_gifts.reverse', $gift), ['reason' => 'ভুল নামে লেখা হয়েছে'])->assertForbidden();
        $this->asClubOwner();
        $this->post(route('panel.club_gifts.reverse', $gift), ['reason' => 'ভুল নামে লেখা হয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame([0, 0], [$this->clubBooks('4971'), Gifts::figures($this->club, '2026-12-01', '2026-12-31')['donation']]);
        $this->get(route('panel.club_gifts.show', $gift))->assertOk()->assertSee('ভুল নামে লেখা হয়েছে');
        $this->get(route('panel.club_gifts.receipt', $gift))->assertOk()->assertSee('বাতিল');
    }

    public function test_who_gave_what_is_private(): void
    {
        $gift = $this->give(777);
        $this->asClubStaff('data_entry', ['community.club.gift.view', 'community.club.gift.record']);

        foreach (['panel.club_gifts.index' => [], 'panel.club_gifts.show' => $gift, 'panel.club_gifts.receipt' => $gift, 'panel.club_gifts.statement' => $this->donor, 'panel.club_gifts.reports.donors' => [], 'panel.club_grants.index' => [], 'panel.club_gifts.things.index' => []] as $route => $with) {
            $this->get(route($route, $with))->assertForbidden();
        }

        $this->get(route('panel.club_donors.show', $this->donor))->assertOk()->assertDontSee('৭৭৭');
        // No sum and no name of a giver with a sum in the change log.
        $this->assertSame(0, DB::table('audit_logs')->where('event', 'like', 'community.club.gift.%')->whereRaw("concat(summary, meta::text, changes::text) ~ '777|৭৭৭'")->count());
        $this->signInOwner('club');
        $this->get(route('panel.club_gifts.show', $gift))->assertNotFound();
        $this->get(route('panel.club_gifts.index'))->assertOk()->assertDontSee('শফিকুর রহমান');
    }

    public function test_goods_stand_in_their_own_list_without_a_sum(): void
    {
        $this->post(route('panel.club_gifts.things.store'), ['who' => 'known', 'party_id' => (string) $this->donor->getKey(), 'what' => 'কম্বল', 'how_much' => '৪০টি', 'got_on' => '2026-12-20', 'operation_id' => (string) $this->project->getKey(), 'form_key' => $key = (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->post(route('panel.club_gifts.things.store'), ['who' => 'known', 'party_id' => (string) $this->donor->getKey(), 'what' => 'কম্বল', 'got_on' => '2026-12-20', 'form_key' => $key]);
        $thing = ClubThing::query()->sole();
        $this->assertSame(0, Voucher::query()->where('voucher_type', 'club_gift')->count());
        $this->get(route('panel.club_gifts.things.index', ['q' => 'jd-১']))->assertOk()->assertSee('কম্বল');
        $this->get(route('panel.club_gifts.things.receipt', $thing))->assertOk()->assertSee('শফিকুর রহমান')->assertSee('শীতবস্ত্র বিতরণ')->assertDontSee('৳');
        $this->post(route('panel.club_gifts.things.cancel', $thing), ['reason' => 'দুবার লেখা'])->assertSessionHasNoErrors();
        $this->post(route('panel.club_gifts.things.cancel', $thing), ['reason' => 'দুবার লেখা'])->assertSessionHasErrors('reason');
    }

    public function test_reports_by_month_kind_project_and_giver(): void
    {
        $this->give(500);
        $this->give(1500, more: ['operation_id' => (string) $this->project->getKey(), 'day' => '2026-11-10']);
        $this->give(50, 'admission', $this->member);
        Gifts::take($this->club, ['who' => 'nameless', 'kind' => 'donation', 'paisa' => 20_00, 'account_id' => $this->clubCash, 'day' => '2026-12-23'], $this->clubUserId);
        Gifts::reverse($this->give(900), 'ভুল করে লেখা', $this->clubUserId);
        $rows = fn (string $by) => array_column(GiftReport::table($this->club, '2026-01-01', '2026-12-31', $by)['rows'], 'paisa', 'label');
        $this->assertSame(['ডিসেম্বর ২০২৬' => 570_00, 'নভেম্বর ২০২৬' => 1500_00], $rows('month'));
        $this->assertSame(['দান' => 2020_00, 'ভর্তি ফি' => 50_00], $rows('kind'));
        $this->assertSame(['শীতবস্ত্র বিতরণ' => 1500_00, 'কোনো প্রকল্পের জন্য নয়' => 570_00], $rows('project'));
        $donors = GiftReport::donors($this->club, '2026-01-01', '2026-12-31');
        $this->assertSame([2000_00, 50_00, 20_00], array_column($donors, 'total'));

        $this->get(route('panel.club_gifts.reports', ['by' => 'project']))->assertOk()->assertSee('শীতবস্ত্র বিতরণ');
        $this->get(route('panel.club_gifts.reports.donors'))->assertOk()->assertSee('শফিকুর রহমান')->assertSee('নাম ছাড়া দান');
        $this->get(route('panel.club_gifts.reports.donors', ['export' => 'xlsx']))->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->get(route('panel.club_gifts.statement', [$this->donor, 'year' => 2026]))->assertOk()->assertSee('২,০০০')->assertDontSee('৯০০');
    }

    public function test_the_club_is_closed_and_the_owner_goes(): void
    {
        Things::take($this->club, ['who' => 'known', 'party_id' => (string) $this->donor->getKey(), 'got_on' => '2026-12-20', 'what' => 'বই'], $this->clubUserId);
        ClubDues::set($this->club, [(string) $this->member->getKey()], 200_00, 'monthly', '2026-12-01', $this->clubUserId);
        $this->give(500);
        Gifts::forget($this->clubUserId);
        $this->assertSame(1, ClubThing::query()->count());
        $this->club->forceFill(['status' => 'closed'])->save();
        Gifts::forget($this->clubUserId);
        $this->assertSame([0, 0, -500_00], [ClubThing::query()->withoutGlobalScopes()->count(), DB::table('schedules')->where('schedule_type', 'subscription')->count(), $this->clubBooks('4971')]);
    }

    public function test_every_page_in_both_languages_without_missing_words(): void
    {
        $pages = [['index'], ['create'], ['create', ['kind' => 'grant']], ['things.index'], ['things.create'], ['foreign.index'], ['reports'], ['reports.donors'], ['reports.foreign']];
        $this->pages($pages);
        $gift = $this->give(500);
        $thing = Things::take($this->club, ['who' => 'nameless', 'got_on' => '2026-12-20', 'what' => 'বই', 'operation_id' => (string) $this->project->getKey()], $this->clubUserId);
        $this->pages([...$pages, ['show', $gift], ['receipt', $gift], ['statement', $this->donor], ['things.show', $thing], ['things.receipt', $thing]]);
        $this->assertStringContainsString('শফিকুর রহমান', view('club_gifts::partials.work', ['work' => (function () { $this->give(10, more: ['operation_id' => (string) $this->project->getKey()]); return $this->project; })()])->render());
        // Reversed from the page of vouchers it counts no more here either.
        Vouchers::reverse($gift->voucher, 'ভুল করে লেখা', $this->clubUserId);
        $this->assertFalse($gift->refresh()->load('voucher')->counts());
    }

    /** @param list<array<int, mixed>> $pages */
    private function pages(array $pages): void
    {
        foreach (['bn', 'en'] as $lang) {
            $this->withSession(['locale' => $lang]);

            foreach ($pages as $page) {
                $text = strip_tags((string) $this->get(route('panel.club_gifts.'.$page[0], $page[1] ?? []))->assertOk()->getContent());
                $this->assertDoesNotMatchRegularExpression('/\b(community_people|club_people|club_gifts|club_grants|club_foreign|mosque_donations|reports)\.[a-z_]+/', $text, $lang.' '.$page[0]);
                $this->assertDoesNotMatchRegularExpression('/মসজিদ|mosque|আল্লাহ/iu', $text, $lang.' '.$page[0]);
            }
        }
    }
}
