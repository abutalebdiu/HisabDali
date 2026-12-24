<?php

namespace App\Modules\Funds\Tests;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Voucher;
use App\Modules\Cheques\Support\Cheques;
use App\Modules\ClubGifts\Models\ClubGift;
use App\Modules\ClubGifts\Models\ClubGrant;
use App\Modules\ClubGifts\Support\Gifts;
use App\Modules\ClubGifts\Support\Grants;
use App\Modules\ClubPeople\Support\ClubDues;
use App\Modules\ClubPeople\Support\ClubException;
use App\Modules\ClubPeople\Tests\ClubSetup;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CommunityWorks\Support\WorkCosts;
use App\Modules\CommunityWorks\Support\Works;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\FundBook;
use App\Modules\Funds\Support\FundMoves;
use App\Modules\Funds\Support\FundReport;
use App\Modules\Funds\Support\Funds;
use App\Modules\Funds\Support\FundStatement;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Loans\Support\Loans;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M51.04 Accounts by fund of a club: money given for one purpose kept apart. Added by hand (batch 32). */
class ClubFundsTest extends TestCase
{
    use ClubSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpClub();
    }

    public function test_a_payment_under_two_headings_is_told_to_the_paisa(): void
    {
        $loan = Loans::create($this->club, ['loan_kind' => 'borrowing', 'party_id' => (string) $this->clubDonor()->getKey(), 'started_on' => '2026-12-01', 'amount_paisa' => 5000_00, 'account_id' => $this->clubCash], $this->clubUserId);
        Loans::record($loan, 'back', ['voucher_date' => '2026-12-05', 'principal_paisa' => 1000_00, 'interest_paisa' => 70_00, 'account_id' => $this->clubCash], $this->clubUserId);
        $out = array_column(FundReport::month($this->club, '2026-12-01', '2026-12-31')[0]['out'], 'paisa', 'code');
        $this->assertSame(['2100' => 1000_00, '5210' => 70_00], array_intersect_key($out, ['2100' => 1, '5210' => 1]));
    }

    /** @param array<string, mixed> $more */
    private function purpose(string $name = 'শীতবস্ত্র', array $more = []): Fund
    {
        return FundBook::add($this->club, $more + ['name' => $name, 'kind' => Fund::PURPOSE, 'what_for' => 'কম্বল কেনা'], $this->clubUserId);
    }

    /** @param array<string, mixed> $more */
    private function gives(int $taka, array $more = []): ClubGift
    {
        return Gifts::take($this->club, $more + ['kind' => 'donation', 'who' => 'nameless', 'paisa' => $taka * 100, 'account_id' => $this->clubCash, 'day' => '2026-12-10'], $this->clubUserId);
    }

    private function spends(int $taka, ?Fund $fund, string $day = '2026-12-15', ?string $work = null): Voucher
    {
        $id = (string) Account::withoutGlobalScope('business')->where('business_id', $this->club->getKey())->where('code', '5290')->sole()->getKey();

        return CategoryVouchers::record($this->club, 'expense', ['voucher_date' => $day, 'operation_id' => $work, 'lines' => [['account_id' => $id, 'amount_paisa' => $taka * 100]], 'payments' => [['account_id' => $this->clubCash, 'amount_paisa' => $taka * 100]], 'fund_id' => $fund?->getKey()], $this->clubUserId);
    }

    private function has(?Fund $fund): int
    {
        return intdiv(Funds::money((string) $this->club->getKey(), $fund?->getKey()), 100);
    }

    private function complete(TestResponse $page): TestResponse
    {
        $page->assertOk();
        preg_match_all('/\b(funds|reports|vouchers|club_gifts|club_grants)\.[a-z_]+(\.[a-z_0-9]+)*\b(?!["\/])/', strip_tags(preg_replace('/<(script|style).*?<\/\1>/s', '', $page->getContent())), $keys);
        $this->assertSame([], $keys[0]);

        return $page;
    }

    public function test_a_purpose_fund_is_written_from_the_form_and_starts_closed(): void
    {
        $donor = $this->clubDonor();
        $this->assertSame(['purpose', 'other'], Funds::kinds($this->club));
        $form = $this->complete($this->get(route('panel.funds.create')))->assertSee('name="what_for"', false)->assertSee($donor->name);
        $main = (string) preg_replace('/^.*<main|<\/main>.*$/s', '', (string) $form->getContent());
        $this->assertSame(0, preg_match('/যাকাত|মসজিদ|এতিম|আলেম|ভবন/u', $main));

        $data = ['name' => 'শীতবস্ত্র', 'kind' => 'purpose', 'target' => '৫০,০০০', 'form_key' => (string) Str::uuid()];
        $this->post(route('panel.funds.store'), $data)->assertSessionHasErrors('what_for');
        $this->post(route('panel.funds.store'), $data + ['what_for' => 'শীতের কম্বল কেনা', 'donor_id' => (string) $donor->getKey(), 'until_on' => '2027-02-28'])->assertSessionHasNoErrors();
        $fund = Fund::query()->sole();
        $this->assertSame([5000000, true, 'শীতের কম্বল কেনা', '2027-02-28', (string) $donor->getKey()], [$fund->target_paisa, $fund->closed, $fund->what_for, $fund->until_on->toDateString(), (string) $fund->donor_id]);
        $this->complete($this->get(route('panel.funds.show', $fund)))->assertSee('শীতের কম্বল কেনা')->assertSee($donor->name);
        $this->assertStringNotContainsString($donor->name, (string) AuditLog::query()->where('event', 'like', '%.fund.%')->get()->toJson(JSON_UNESCAPED_UNICODE));
        $this->put(route('panel.funds.update', $fund), ['name' => 'শীতের কাপড়', 'what_for' => 'কম্বল ও সোয়েটার', 'donor_id' => '', 'until_on' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['কম্বল ও সোয়েটার', null, null], [$fund->refresh()->what_for, $fund->until_on, $fund->donor_id]);

        // Another club's donor and somebody who is not on the list are not taken.
        $this->put(route('panel.funds.update', $fund), ['name' => 'শীতের কাপড়', 'what_for' => 'কম্বল', 'donor_id' => (string) Str::uuid()])->assertSessionHasErrors('donor_id');
    }

    public function test_money_for_a_purpose_stands_there_from_the_start_and_is_not_overspent(): void
    {
        $fund = $this->purpose();
        $this->complete($this->get(route('panel.club_gifts.create')))->assertSee('name="fund_id"', false);
        $this->post(route('panel.club_gifts.store'), ['kind' => 'donation', 'who' => 'nameless', 'amount' => '৫০০০', 'account_id' => $this->clubCash, 'fund_id' => (string) $fund->getKey(), 'day' => '2026-12-10', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $gift = ClubGift::query()->sole();
        $this->assertSame([5000, 10000], [$this->has($fund), $this->has(null)]);
        $this->complete($this->get(route('panel.club_gifts.show', $gift)))->assertSee('শীতবস্ত্র');

        $this->spends(4000, $fund);
        $this->assertThrows(fn () => $this->spends(1001, $fund), VoucherException::class);
        // The gift cannot be taken back while its money is spent.
        $this->assertThrows(fn () => Gifts::reverse($gift->load('voucher'), 'ভুল করে লেখা হয়েছিল', $this->clubUserId), VoucherException::class);
        $this->assertSame([1000, 10000], [$this->has($fund), $this->has(null)]);

        $this->post(route('panel.club_gifts.store'), ['kind' => 'donation', 'who' => 'nameless', 'amount' => '10', 'account_id' => $this->clubCash, 'fund_id' => (string) Str::uuid(), 'day' => '2026-12-10', 'form_key' => (string) Str::uuid()])->assertSessionHasErrors('fund_id');
        $this->post(route('panel.club_gifts.store'), ['kind' => 'donation', 'who' => 'nameless', 'amount' => '10', 'account_id' => $this->clubCash, 'fund_id' => '', 'day' => '2026-12-10', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->assertSame(10010, $this->has(null));
    }

    public function test_subscriptions_may_go_to_a_fund(): void
    {
        $member = $this->clubMember();
        $fund = $this->purpose('পাঠাগার');
        ClubDues::set($this->club, [(string) $member->getKey()], 200_00, 'monthly', '2026-12-01', $this->clubUserId);
        $this->get(route('panel.club_dues.sheet'))->assertOk()->assertSee('name="fund_id"', false);
        $this->post(route('panel.club_dues.collect'), ['form_key' => (string) Str::uuid(), 'amount' => [(string) $member->getKey() => '২০০'], 'seen' => [(string) $member->getKey() => 0], 'account_id' => $this->clubCash, 'fund_id' => (string) $fund->getKey(), 'day' => '2026-12-20'])->assertSessionHasNoErrors();
        $this->assertSame([200, 10000], [$this->has($fund), $this->has(null)]);
    }

    public function test_a_grant_gets_its_own_fund_in_one_press_and_its_money_goes_there(): void
    {
        $donor = $this->clubDonor();
        $grant = Grants::save($this->club, null, ['party_id' => (string) $donor->getKey(), 'name' => 'শীত ২০২৬', 'agreed_on' => '2026-12-01', 'promised_paisa' => 20000_00, 'purpose' => 'কম্বল দেওয়া', 'until_on' => '2027-03-31'], $this->clubUserId);
        $this->complete($this->get(route('panel.club_grants.show', $grant)))->assertSee('value="শীত ২০২৬"', false);

        foreach ([1, 2] as $time) {
            $this->post(route('panel.club_grants.fund', $grant), ['fund_name' => 'শীত ২০২৬'])->assertSessionHasNoErrors();
        }

        $fund = Fund::query()->sole();
        $this->assertSame(['purpose', 'কম্বল দেওয়া', '2027-03-31', (string) $donor->getKey(), (string) $fund->getKey()], [$fund->kind, $fund->what_for, $fund->until_on->toDateString(), (string) $fund->donor_id, (string) $grant->refresh()->fund_id]);
        $this->complete($this->get(route('panel.club_grants.show', $grant)))->assertSee(route('panel.funds.show', $fund), false);

        $this->post(route('panel.club_gifts.store'), ['kind' => 'grant', 'grant_id' => (string) $grant->getKey(), 'amount' => '8000', 'account_id' => $this->clubCash, 'fund_id' => 'auto', 'day' => '2026-12-12', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->assertSame([8000, 10000], [$this->has($fund), $this->has(null)]);
        // Changed by whoever writes it: the general fund.
        $this->gives(1000, ['kind' => 'grant', 'grant_id' => (string) $grant->getKey(), 'fund_id' => '']);
        $this->assertSame([8000, 11000], [$this->has($fund), $this->has(null)]);

        // Whoever may not set funds does not make one.
        $other = Grants::save($this->club, null, ['party_id' => (string) $donor->getKey(), 'name' => 'বই', 'agreed_on' => '2026-12-01', 'promised_paisa' => 100_00, 'purpose' => 'বই কেনা'], $this->clubUserId);
        $this->asClubStaff('manager', ['community.club.fund.manage']);
        $this->get(route('panel.club_grants.show', $other))->assertOk()->assertDontSee(route('panel.club_grants.fund', $other), false);
        $this->post(route('panel.club_grants.fund', $other))->assertForbidden();
        $this->assertNull($other->refresh()->fund_id);
    }

    public function test_a_gift_for_a_project_goes_to_the_usual_fund_of_the_project(): void
    {
        $fund = $this->purpose();
        $work = Works::save($this->club, Works::PROGRAM, null, ['name' => 'শীতবস্ত্র বিতরণ', 'starts_on' => '2026-12-01', 'fund_id' => (string) $fund->getKey(), 'started' => true], $this->clubUserId);
        $this->gives(3000, ['operation_id' => (string) $work->getKey()]);
        $this->assertSame(3000, $this->has($fund));
        $this->get(route('panel.club_programs.cost', $work))->assertOk()->assertSee('name="fund_id"', false);
        $head = array_key_first(WorkCosts::headings($this->club, Works::PROGRAM));
        WorkCosts::record($this->club, $work, ['paisa' => 500_00, 'day' => '2026-12-11', 'heading_id' => $head, 'account_id' => $this->clubCash, 'fund_id' => (string) $fund->getKey()], $this->clubUserId);
        $this->assertSame(2500, $this->has($fund));
    }

    public function test_the_statement_tells_givers_only_to_whoever_may_see_them_and_adds_up(): void
    {
        $donor = $this->clubDonor();
        $fund = $this->purpose();
        $work = Works::save($this->club, Works::PROGRAM, null, ['name' => 'কম্বল বিতরণ', 'starts_on' => '2026-12-01', 'started' => true], $this->clubUserId);
        FundMoves::move($this->club, null, (string) $fund->getKey(), 1000_00, '2026-11-20', 'আগে থেকে হাতে থাকা', $this->clubUserId);
        FundMoves::move($this->club, null, (string) $fund->getKey(), 500_00, '2026-12-02', 'আরও কিছু', $this->clubUserId);
        $this->gives(5000, ['who' => 'known', 'party_id' => (string) $donor->getKey(), 'fund_id' => (string) $fund->getKey()]);
        $this->gives(700, ['fund_id' => (string) $fund->getKey()]);
        $this->spends(1200, $fund, '2026-12-15', (string) $work->getKey());
        $this->spends(300, $fund);
        $s = FundStatement::of($this->club, $fund, '2026-12-01', '2026-12-31', true);
        $this->assertSame([1000_00, 5700_00, 1500_00, 500_00, 0, 5700_00], [$s['opening'], $s['in_total'], $s['out_total'], $s['moved_in'], $s['moved_out'], $s['closing']]);
        $this->assertSame($s['closing'], $s['opening'] + $s['in_total'] - $s['out_total'] + $s['moved_in'] - $s['moved_out']);
        $this->assertSame([['name' => $donor->name, 'paisa' => 5000_00], ['name' => 'নাম ছাড়া', 'paisa' => 700_00]], $s['in'][0]['parts']);
        $this->assertSame(['কম্বল বিতরণ', 1200_00], [$s['out'][0]['name'], $s['out'][0]['paisa']]);

        $url = route('panel.funds.statement', [$fund, 'period' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-23']);
        $this->complete($this->get($url))->assertSee($donor->name)->assertSee('কম্বল বিতরণ');
        $this->get($url.'&export=xlsx')->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->get($url.'&export=pdf')->assertOk()->assertSee($donor->name);
        app()->setLocale('en');
        $this->complete($this->withSession(['locale' => 'en'])->get($url));
        app()->setLocale('bn');

        $this->asClubStaff('manager', ['community.club.donor.view']);
        $this->get($url)->assertOk()->assertDontSee($donor->name)->assertDontSee('নাম ছাড়া');
        $this->get($url.'&export=pdf')->assertOk()->assertDontSee($donor->name);
        $this->get(route('panel.funds.show', $fund))->assertOk()->assertDontSee(__('funds.given_by'));
    }

    public function test_all_funds_together_are_the_money_of_the_books(): void
    {
        $fund = $this->purpose();
        $this->gives(2000, ['fund_id' => (string) $fund->getKey(), 'account_id' => $this->clubBank]);
        $this->gives(300);
        $this->spends(450, null);
        $rows = FundReport::month($this->club, '2026-07-01', '2026-12-31');
        $this->assertSame($this->clubBooks('1010') + $this->clubBooks('1020'), FundReport::whole($rows)['closing']);
        $page = $this->complete($this->get(route('panel.funds.report.club', ['period' => 'this_year'])))->assertSee('সব ফান্ড পাশাপাশি')->assertSee('৳১১,৮৫০');
        $this->assertStringNotContainsString('মসজিদ', strip_tags((string) preg_replace('/^.*<main|<\/main>.*$/s', '', (string) $page->getContent())));
    }

    public function test_it_is_moved_out_only_after_it_was_opened_with_a_reason(): void
    {
        $fund = $this->purpose();
        FundMoves::move($this->club, null, (string) $fund->getKey(), 4000_00, '2026-12-01', 'হাতে থাকা কম্বলের টাকা', $this->clubUserId);
        $this->assertSame([4000, 6000], [$this->has($fund), $this->has(null)]);
        $out = ['from_fund' => (string) $fund->getKey(), 'to_fund' => '', 'amount' => '১০০০', 'day' => '2026-12-20', 'why' => 'বেঁচে যাওয়া টাকা', 'form_key' => (string) Str::uuid()];
        $this->post(route('panel.funds.move.store'), $out)->assertSessionHasErrors('from_fund');
        $this->post(route('panel.funds.closed', $fund), ['closed' => 0, 'why' => ''])->assertSessionHasErrors('why');
        $this->post(route('panel.funds.closed', $fund), ['closed' => 0, 'why' => 'দাতা রাজি হয়েছেন'])->assertSessionHasNoErrors();
        $this->post(route('panel.funds.move.store'), $out)->assertSessionHasNoErrors();
        $this->assertSame([3000, 7000], [$this->has($fund), $this->has(null)]);
        $this->asClubStaff('data_entry');
        $this->get(route('panel.funds.index'))->assertOk();
        $this->post(route('panel.funds.move.store'), ['form_key' => (string) Str::uuid()] + $out)->assertForbidden();
    }

    public function test_warnings_when_the_time_is_over_and_when_a_cost_stands_before_the_money(): void
    {
        $fund = $this->purpose('শীতবস্ত্র', ['until_on' => '2026-12-20']);
        $this->get(route('panel.funds.index'))->assertOk()->assertDontSee('এখনো ৳');
        $this->gives(1000, ['fund_id' => (string) $fund->getKey()]);
        $this->get(route('panel.funds.index'))->assertOk()->assertSee('এখনো ৳১,০০০.০০ আছে');
        $this->assertSame([], Funds::belowOnDays((string) $this->club->getKey()));
        $this->spends(400, $fund, '2026-12-05');
        $this->assertSame([(string) $fund->getKey() => ['day' => '2026-12-05', 'paisa' => 400_00, 'until' => '2026-12-10']], Funds::belowOnDays((string) $this->club->getKey()));
        $this->complete($this->get(route('panel.funds.show', $fund)))->assertSee('৳৪০০.০০ কম ছিল');
    }

    public function test_a_fund_is_no_way_round_the_gate_for_money_from_abroad(): void
    {
        $abroad = People::add($this->club, People::DONOR, ['name' => 'Helping Hands', 'donor_from' => 'body', 'donor_country' => 'Norway'], $this->clubUserId);
        $fund = $this->purpose();
        // No fund stands in the name of a donor from abroad, and the list does not offer one.
        $this->get(route('panel.funds.create'))->assertOk()->assertDontSee('Helping Hands');
        $this->put(route('panel.funds.update', $fund), ['name' => 'শীতবস্ত্র', 'what_for' => 'কম্বল', 'donor_id' => (string) $abroad->getKey()])->assertSessionHasErrors('donor_id');
        $this->assertNull($fund->refresh()->donor_id);

        // Whatever kind the money is called and whatever fund is chosen: nothing is written.
        foreach (['donation', 'grant', 'foreign'] as $kind) {
            $this->assertThrows(fn () => $this->gives(5000, ['kind' => $kind, 'who' => 'known', 'party_id' => (string) $abroad->getKey(), 'fund_id' => (string) $fund->getKey()]), ClubException::class);
        }

        // The voucher itself refuses too, with a fund on it.
        $this->assertThrows(fn () => Vouchers::create($this->club, 'club_gift', ['voucher_date' => '2026-12-10', 'party_id' => $abroad->getKey(), 'fund_id' => (string) $fund->getKey(), 'meta' => ['kind' => 'donation']], [['line_kind' => 'payment', 'account_id' => $this->clubCash, 'amount_paisa' => 100]], $this->clubUserId), VoucherException::class);
        // Terms with such a donor cannot be written, so no fund can be made from them either; also not from terms that were there before.
        $this->assertThrows(fn () => Grants::save($this->club, null, ['party_id' => (string) $abroad->getKey(), 'name' => 'X', 'agreed_on' => '2026-12-01', 'promised_paisa' => 100_00, 'purpose' => 'x'], $this->clubUserId), ClubException::class);
        $grant = (new ClubGrant)->forceFill(['business_id' => $this->club->getKey(), 'number' => 1, 'party_id' => $abroad->getKey(), 'name' => 'আগের', 'agreed_on' => '2026-12-01', 'promised_paisa' => 100_00, 'purpose' => 'x']);
        $grant->save();
        $this->post(route('panel.club_grants.fund', $grant))->assertSessionHasErrors('fund_name');
        $this->assertSame([0, 0, 1], [ClubGift::query()->count(), $this->has($fund), Fund::query()->count()]);
        $this->assertSame(0, DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('a.code', '4984')->count());
    }

    public function test_loans_and_cheques_name_a_fund_too(): void
    {
        $fund = $this->purpose();
        $lender = $this->clubDonor('ধারদাতা', '+8801711000799');
        $this->complete($this->get(route('panel.loans.create')))->assertSee('name="fund_id"', false);
        $loan = Loans::create($this->club, ['loan_kind' => 'borrowing', 'party_id' => (string) $lender->getKey(), 'started_on' => '2026-12-01', 'amount_paisa' => 100_00, 'account_id' => $this->clubCash], $this->clubUserId);
        $this->get(route('panel.loans.money', $loan))->assertOk()->assertSee('name="fund_id"', false);
        $back = ['action' => 'back', 'voucher_date' => '2026-12-20', 'account_id' => $this->clubCash, 'principal' => '40', 'fund_id' => (string) $fund->getKey(), 'client_uuid' => (string) Str::uuid7()];
        $this->post(route('panel.loans.money', $loan), $back)->assertSessionHasErrors('fund_id');
        $this->gives(500, ['fund_id' => (string) $fund->getKey()]);
        $this->post(route('panel.loans.money', $loan), ['client_uuid' => (string) Str::uuid7()] + $back)->assertSessionHasNoErrors();
        $this->assertSame(460, $this->has($fund));

        $cheque = Cheques::create($this->club, ['direction' => 'issued', 'party_id' => (string) $lender->getKey(), 'bank_name' => 'নমুনা ব্যাংক', 'cheque_no' => '0001', 'cheque_date' => '2026-12-20', 'entry_date' => '2026-12-20', 'amount' => '300'], $this->clubUserId);
        $this->complete($this->get(route('panel.cheques.show', $cheque)))->assertSee('name="fund_id"', false);
        $clear = fn (string $fundId) => $this->post(route('panel.cheques.money_step', [$cheque, 'clear']), ['on_date' => '2026-12-22', 'money_account_id' => $this->clubBank, 'fund_id' => $fundId]);
        $clear((string) $this->purpose('খালি ফান্ড')->getKey())->assertSessionHasErrors('fund_id');
        $clear((string) $fund->getKey())->assertSessionHasNoErrors();
        $this->assertSame(['cleared', 160], [$cheque->refresh()->status, $this->has($fund)]);
    }

    public function test_another_club_sees_and_uses_none_of_it(): void
    {
        $fund = $this->purpose();
        ['user' => $user, 'business' => $other] = $this->signInOwner('club');
        $this->openBusinessAs($user, $other);
        $this->get(route('panel.funds.show', $fund))->assertNotFound();
        $this->get(route('panel.funds.statement', $fund))->assertNotFound();
        $this->put(route('panel.funds.update', $fund), ['name' => 'x', 'what_for' => 'xyz'])->assertNotFound();
    }
}
