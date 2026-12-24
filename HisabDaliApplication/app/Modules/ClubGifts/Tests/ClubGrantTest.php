<?php

namespace App\Modules\ClubGifts\Tests;

use App\Modules\ClubGifts\Models\ClubGrant;
use App\Modules\ClubGifts\Support\Gifts;
use App\Modules\ClubGifts\Support\Grants;
use App\Modules\ClubPeople\Support\ClubException;
use App\Modules\ClubPeople\Tests\ClubSetup;
use App\Modules\CommunityWorks\Models\CommunityWork;
use App\Modules\CommunityWorks\Support\Works;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Models\Party;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M51.02 Terms of grants. The test of hisab:crud club_grants, by hand since the pages are (batch 31). */
class ClubGrantTest extends TestCase
{
    use ClubSetup;
    use RefreshDatabase;

    private Party $donor;

    private CommunityWork $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpClub();
        $this->donor = $this->clubDonor('আলোর পথ ফাউন্ডেশন', null);
        $this->project = Works::save($this->club, Works::PROGRAM, null, ['name' => 'শীতবস্ত্র বিতরণ', 'starts_on' => '2026-11-01', 'started' => true], $this->clubUserId);
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function form(array $more = []): array
    {
        return $more + ['party_id' => (string) $this->donor->getKey(), 'name' => 'শীতবস্ত্র ২০২৬', 'agreed_on' => '2026-11-10', 'promised' => '১০০০০', 'purpose' => 'শীতের কম্বল দেওয়া', 'operation_id' => (string) $this->project->getKey(), 'from_on' => '2026-11-15', 'until_on' => '2027-02-28',
            'parts' => [['day' => '2026-12-01', 'sum' => '৬০০০'], ['day' => '', 'sum' => ''], ['day' => '2027-01-15', 'sum' => '৪০০০']], 'report_on' => '2027-01-10', 'form_key' => (string) Str::uuid()];
    }

    private function grant(array $more = []): ClubGrant
    {
        $this->post(route('panel.club_grants.store'), $this->form($more))->assertSessionHasNoErrors();

        return ClubGrant::query()->orderByDesc('number')->first();
    }

    private function spend(int $taka): void
    {
        CategoryVouchers::record($this->club, 'expense', ['voucher_date' => '2026-12-20', 'operation_id' => (string) $this->project->getKey(), 'lines' => [['account_id' => (string) SystemAccounts::ensure($this->club, '5972')->getKey(), 'amount_paisa' => $taka * 100]], 'payments' => [['account_id' => $this->clubCash, 'amount_paisa' => $taka * 100]]], $this->clubUserId);
    }

    public function test_terms_are_written_once_and_are_no_income(): void
    {
        $form = $this->form();
        $this->post(route('panel.club_grants.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.club_grants.store'), $form)->assertSessionHasNoErrors();
        $grant = ClubGrant::query()->sole();
        $this->assertSame([10000_00, [['day' => '2026-12-01', 'paisa' => 6000_00], ['day' => '2027-01-15', 'paisa' => 4000_00]]], [$grant->promised_paisa, $grant->dueParts()]);
        $this->assertSame(0, DB::table('vouchers')->where('business_id', $this->club->getKey())->where('voucher_type', 'club_gift')->count());
        $this->get(route('panel.club_grants.index', ['q' => 'an-১']))->assertOk()->assertSee('শীতবস্ত্র ২০২৬');
        $this->get(route('panel.club_grants.show', $grant))->assertOk()->assertSee('তারিখ পেরিয়েছে, আসতে বাকি ৳৬,০০০');
        // The report is due in less than 30 days.
        $this->get(route('panel.club_gifts.index'))->assertSee('দাতাকে প্রতিবেদন দেওয়ার সময় হয়েছে:');
        $this->put(route('panel.club_grants.update', $grant), $this->form(['reported_on' => '2026-12-22']))->assertSessionHasNoErrors();
        $this->get(route('panel.club_gifts.index'))->assertDontSee('দাতাকে প্রতিবেদন দেওয়ার সময় হয়েছে:');
    }

    public function test_what_is_not_taken(): void
    {
        foreach (['party_id' => ['party_id' => (string) $this->clubMember()->getKey()], 'name' => ['name' => ''], 'promised' => ['promised' => '০'], 'until_on' => ['until_on' => '2026-11-01'], 'operation_id' => ['operation_id' => (string) Str::uuid()], 'parts' => ['promised' => '৯০০০'], 'parts.0.sum' => ['parts' => [['day' => '2026-12-01', 'sum' => '']]]] as $field => $more) {
            $this->post(route('panel.club_grants.store'), $this->form($more))->assertSessionHasErrors($field);
        }

        $this->assertSame(0, ClubGrant::query()->count());
    }

    public function test_what_came_what_is_open_and_more_spent_than_came(): void
    {
        $grant = $this->grant();
        $this->get(route('panel.club_gifts.create', ['grant' => $grant->getKey(), 'kind' => 'grant']))->assertOk()->assertSee('আলোর পথ ফাউন্ডেশন: শীতবস্ত্র ২০২৬');
        // Giver and project follow from the terms.
        $this->post(route('panel.club_gifts.store'), ['kind' => 'grant', 'grant_id' => (string) $grant->getKey(), 'amount' => '৭০০০', 'account_id' => $this->clubCash, 'day' => '2026-12-05', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->assertSame(-7000_00, $this->clubBooks('4983', $this->donor));
        $this->spend(5000);
        $figures = fn () => Grants::figures($this->club, [$grant])[(string) $grant->getKey()];
        $this->assertSame(['came' => 7000_00, 'open' => 3000_00, 'spent' => 5000_00, 'left' => 2000_00, 'project_came' => 7000_00], $figures());
        $this->assertSame([0, 3000_00], array_column(Grants::parts($grant, 7000_00), 'left'));
        $this->get(route('panel.club_grants.show', $grant))->assertDontSee('বেশি খরচ হয়েছে');
        $this->spend(3000);
        $this->assertSame(-1000_00, $figures()['left']);
        $this->get(route('panel.club_grants.show', $grant))->assertSee('প্রকল্পে তার চেয়ে ৳১,০০০.০০ বেশি খরচ হয়েছে');
        $this->get(route('panel.club_grants.index'))->assertSee('আসার চেয়ে খরচ বেশি');
        // With money written the donor stays.
        $this->put(route('panel.club_grants.update', $grant), $this->form(['party_id' => (string) $this->clubDonor()->getKey()]))->assertSessionHasErrors('party_id');
    }

    public function test_the_state_and_money_for_one_that_is_over(): void
    {
        $grant = $this->grant();
        $this->post(route('panel.club_grants.state', $grant), ['state' => 'ended'])->assertSessionHasErrors('state_words');
        $this->post(route('panel.club_grants.state', $grant), ['state' => 'ended', 'state_words' => 'দাতা আর দেবেন না'])->assertSessionHasNoErrors();
        $this->get(route('panel.club_grants.edit', $grant))->assertRedirect(route('panel.club_grants.show', $grant));
        $this->put(route('panel.club_grants.update', $grant), $this->form())->assertSessionHasErrors('name');

        try {
            Gifts::take($this->club, ['kind' => 'grant', 'grant_id' => (string) $grant->getKey(), 'paisa' => 100_00, 'account_id' => $this->clubCash, 'day' => '2026-12-05'], $this->clubUserId);
            $this->fail('Ended.');
        } catch (ClubException $e) {
            $this->assertSame('grant', $e->reason);
        }

        $this->post(route('panel.club_grants.state', $grant), ['state' => 'open'])->assertSessionHasNoErrors();
        $this->post(route('panel.club_grants.state', $grant), ['state' => 'done'])->assertSessionHasNoErrors();
        $this->assertSame(['done', null], [$grant->refresh()->state, $grant->state_words]);
        // The log says what happened and no sum.
        $log = DB::table('audit_logs')->where('event', 'like', 'community.club.grant.%')->get();
        $this->assertSame(['created', 'done', 'ended', 'open'], $log->map(fn ($r) => Str::afterLast($r->event, '.'))->sort()->values()->all());
        $this->assertDoesNotMatchRegularExpression('/10000|১০,?০০০/u', $log->map(fn ($r) => $r->summary.$r->meta.$r->changes)->implode(' '));
    }

    public function test_who_may_and_another_club(): void
    {
        $grant = $this->grant();
        $this->asClubStaff('data_entry');
        $this->get(route('panel.club_grants.show', $grant))->assertOk()->assertDontSee(route('panel.club_grants.edit', $grant));
        $this->get(route('panel.club_grants.create'))->assertForbidden();
        $this->put(route('panel.club_grants.update', $grant), $this->form())->assertForbidden();
        $this->post(route('panel.club_grants.state', $grant), ['state' => 'done'])->assertForbidden();
        $this->signInOwner('club');
        $this->get(route('panel.club_grants.show', $grant))->assertNotFound();
        $this->get(route('panel.club_grants.index'))->assertOk()->assertDontSee('শীতবস্ত্র ২০২৬');
    }

    public function test_every_page_in_both_languages_without_missing_words(): void
    {
        foreach ([null, $this->grant()] as $grant) {
            foreach (['bn', 'en'] as $lang) {
                $this->withSession(['locale' => $lang]);

                foreach ([['index'], ['create'], ...($grant === null ? [] : [['show', $grant], ['edit', $grant]])] as $page) {
                    $this->assertDoesNotMatchRegularExpression('/\b(club_people|club_gifts|club_grants|club_foreign|mosque_donations)\.[a-z_]+/', strip_tags((string) $this->get(route('panel.club_grants.'.$page[0], $page[1] ?? []))->assertOk()->getContent()), $lang.' '.$page[0]);
                }
            }
        }
    }
}
