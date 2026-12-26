<?php

namespace App\Modules\CoopProfit\Tests;

use App\Models\AuditLog;
use App\Models\Voucher;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\CoopMembers\Support\Shares;
use App\Modules\CoopProfit\Models\ProfitShare;
use App\Modules\CoopProfit\Support\Payouts;
use App\Modules\CoopProfit\Support\ProfitPlan;
use App\Modules\CoopProfit\Support\ProfitShares;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\YearClose\Support\YearBooks;
use App\Modules\YearClose\Support\YearCloseException;
use App\Modules\YearClose\Support\YearCloses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M49.05 What is kept back, how the rest is shared, and writing it in the books. Added by hand (batch 31). */
class ProfitPlanTest extends TestCase
{
    use ProfitSetup;
    use RefreshDatabase;

    private const PERCENT = ['reserve' => ['how' => 'percent', 'value' => 1500], 'dev' => ['how' => 'percent', 'value' => 300]];

    public function test_only_a_closed_year_with_a_profit_can_be_shared(): void
    {
        $this->refused('not_closed', fn () => $this->drafted());
        $this->earned(-300);
        $this->closeYear();
        $this->refused('loss', fn () => $this->drafted());
        $this->assertSame(0, ProfitShare::query()->count());
    }

    public function test_shares_count_by_the_months_they_were_held(): void
    {
        $this->earned(800);
        $this->closeYear();
        // 10 shares × 6 month ends against 20 × 1.
        $this->drafted();
        $this->assertSame([1 => 600_00, 2 => 200_00], $this->parts());
        // As they stood on the last day: 10 against 20.
        $this->drafted(['way' => 'shares', 'shares_by' => 'end']);
        $this->assertSame([1 => 266_67, 2 => 533_33], $this->parts());
    }

    public function test_savings_count_by_their_average_and_both_together(): void
    {
        $this->earned(1000);
        $this->closeYear();
        // 1,200 × 6 month ends against 600 × 3 (April, May, June).
        $this->drafted(['way' => 'savings']);
        $this->assertSame([1 => 800_00, 3 => 200_00], $this->parts());
        $row = ProfitPlan::parts($this->coop, ProfitShares::of($this->coop, self::YEAR), 1000_00)->firstWhere('number', 1);
        $this->assertSame(600_00, $row->saving);
        // 40% by shares (300, 100), 60% by savings (480, 120).
        $this->drafted(['way' => 'both', 'shares_bp' => 4000]);
        $this->assertSame([1 => 780_00, 2 => 100_00, 3 => 120_00], $this->parts());
        $this->refused('bp', fn () => $this->drafted(['way' => 'both', 'shares_bp' => 0]));
        // Everybody the same: five members of the last day, to the last paisa.
        $this->drafted(['way' => 'equal'], ['reserve' => ['how' => 'sum', 'value' => 999_97]]);
        $this->assertSame([1 => 1, 2 => 1, 3 => 1], $this->parts());
    }

    public function test_who_left_during_the_year_keeps_the_part_for_what_was_held(): void
    {
        $this->earned(800);
        Shares::handOver($this->coop, $this->members[1], $this->members[4], ['day' => '2027-04-01', 'key' => (string) Str::uuid(), 'count' => 10, 'approved_on' => '2027-04-01', 'approved_words' => 'কমিটি'], $this->coopUserId);
        $this->closeYear();
        $this->drafted();
        // January to March for 1, April to June for 4, June for 2: 30, 30, 20 share-months.
        $this->assertSame([1 => 300_00, 2 => 200_00, 4 => 300_00], $this->parts());
        // Left out with a reason; the others take the rest by the rule.
        $this->refused('why', fn () => ProfitShares::change($this->coop, self::YEAR, $this->id(1), 0, ' ', $this->coopUserId));
        ProfitShares::change($this->coop, self::YEAR, $this->id(1), 0, 'নিজেই নিতে চাননি', $this->coopUserId);
        $this->assertSame([2 => 320_00, 4 => 480_00], $this->parts());
        ProfitShares::change($this->coop, self::YEAR, $this->id(2), 500_00, 'সভার সিদ্ধান্ত', $this->coopUserId);
        $this->assertSame([2 => 500_00, 4 => 300_00], $this->parts());
        $this->refused('changed_more', fn () => ProfitShares::change($this->coop, self::YEAR, $this->id(2), 900_00, 'বেশি', $this->coopUserId));
        $this->refused('changed_rest', fn () => ProfitShares::change($this->coop, self::YEAR, $this->id(4), 100_00, 'কমানো হলো', $this->coopUserId));
        ProfitShares::change($this->coop, self::YEAR, $this->id(1), null, null, $this->coopUserId);
        $this->assertSame([1 => 150_00, 2 => 500_00, 4 => 150_00], $this->parts());
        $share = $this->agreed();
        $this->assertSame(['সভার সিদ্ধান্ত', 500_00], [$share->parts()->where('party_id', $this->id(2))->value('why'), -$this->coopBooks('2210', $this->members[2])]);
    }

    public function test_nobody_with_shares_or_savings_is_said_in_words(): void
    {
        $this->earned(400);
        DB::table('vouchers')->where('business_id', $this->coop->getKey())->whereIn('voucher_type', ['coop_join'])->update(['status' => Voucher::REVERSED]);
        $this->closeYear();
        $this->drafted();
        $this->refused('no_shares', fn () => $this->parts());
        $this->get(route('panel.coop_profit.parts', self::YEAR))->assertOk()->assertSee('কারও শেয়ার লেখা নেই');
    }

    public function test_a_registered_cooperative_keeps_the_parts_of_the_law(): void
    {
        CoopSettings::save($this->coop, ['kind' => CoopSettings::REGISTERED]);
        $this->earned(1000);
        $close = $this->closeYear();
        // It lends nothing, so nothing is asked for bad debts.
        $this->assertSame(self::PERCENT, ProfitPlan::propose($this->coop, $close));
        $this->refused('least', fn () => $this->drafted(keep: ['reserve' => ['how' => 'sum', 'value' => 149_99]] + self::PERCENT));
        $this->refused('least', fn () => $this->drafted(keep: ['reserve' => self::PERCENT['reserve']]));
        $this->refused('other_most', fn () => $this->drafted(keep: self::PERCENT + ['other' => ['how' => 'percent', 'value' => 1001]]));
        $this->refused('other_name', fn () => ProfitShares::keep($this->coop, self::YEAR, self::PERCENT + ['other' => ['how' => 'percent', 'value' => 500]], ' ', $this->coopUserId));
        $share = $this->shared(keep: self::PERCENT + ['other' => ['how' => 'percent', 'value' => 1000]]);
        $this->assertSame([150_00, 0, 30_00, 100_00, 720_00], [$share->reserve_paisa, $share->bad_paisa, $share->dev_paisa, $share->other_paisa, $share->members_paisa]);
        $this->assertSame([-150_00, 0, -100_00, -30_00, -720_00], array_map(fn (string $c) => $this->coopBooks($c), ['3070', '3080', '3090', '2220', '2210']));
        $this->assertSame([-540_00, -180_00], [$this->coopBooks('2210', $this->members[1]), $this->coopBooks('2210', $this->members[2])]);
    }

    public function test_a_registered_cooperative_that_lends_keeps_a_part_for_bad_debts(): void
    {
        CoopSettings::save($this->coop, ['kind' => CoopSettings::REGISTERED]);
        Posting::post($this->coop, '2027-02-01', ['1120' => ['debit' => 500_00, 'party_id' => $this->id(4)], '1010' => ['credit' => 500_00]], ['type' => 'test', 'id' => (string) Str::uuid()]);
        $this->earned(1000);
        $close = $this->closeYear();
        $this->assertSame(['reserve', 'bad', 'dev'], array_keys(ProfitPlan::propose($this->coop, $close)));
        $this->refused('least', fn () => $this->drafted(keep: self::PERCENT));
    }

    public function test_the_kind_of_society_is_asked_first(): void
    {
        CoopSettings::save($this->coop, ['kind' => null]);
        $this->earned(1000);
        $this->closeYear();
        $this->refused('kind_first', fn () => $this->drafted());
        $this->get(route('panel.coop_profit.keep', self::YEAR))->assertOk()->assertSee('নিবন্ধিত সমবায় কি না')->assertDontSee('name="reserve"', false);
    }

    public function test_more_than_the_whole_is_refused_however_large(): void
    {
        $this->earned(900000000);
        $this->closeYear();
        $this->refused('too_much', fn () => $this->drafted(['way' => 'shares'], ['reserve' => ['how' => 'percent', 'value' => 99999999999999]]));
        $this->refused('too_much', fn () => $this->drafted(['way' => 'shares'], ['reserve' => ['how' => 'sum', 'value' => 99999999999999]]));
    }

    public function test_losses_of_earlier_years_are_made_good_once(): void
    {
        $this->earned(-600);
        $this->closeYear();
        $this->coopClock('2028-07-10 11:00');
        $this->earned(1000, '2028-01-05');
        $close = $this->closeYear('2027-07-01');
        $this->assertSame(600_00, ProfitPlan::losses($this->coop, $close));
        $this->refused('losses_most', fn () => $this->drafted(keep: ['losses' => ['how' => 'sum', 'value' => 600_01]], first: '2027-07-01'));
        // Half of what is left at a registered cooperative: 1000 − 15% − 3% = 820, half of it 410.
        CoopSettings::save($this->coop, ['kind' => CoopSettings::REGISTERED]);
        $this->assertSame(['how' => 'sum', 'value' => 410_00], ProfitPlan::propose($this->coop, $close)['losses']);
        $this->refused('losses_least', fn () => $this->drafted(keep: self::PERCENT, first: '2027-07-01'));
        CoopSettings::save($this->coop, ['kind' => CoopSettings::UNREGISTERED]);
        $share = $this->shared(keep: ['losses' => ['how' => 'sum', 'value' => 400_00]], first: '2027-07-01', day: '2028-07-10');
        $this->assertSame([400_00, 600_00], [$share->losses_paisa, $share->members_paisa]);
        // It stays in the capital, only the part of the members left it: 10,000 − 600 + 1,000 − 600.
        $this->assertSame(-9800_00, $this->coopBooks('3010'));
        $this->coopClock('2029-07-10 11:00');
        $this->earned(500, '2029-01-05');
        $this->assertSame(200_00, ProfitPlan::losses($this->coop, $this->closeYear('2028-07-01')));
        $this->get(route('panel.coop_profit.show', '2028-07-01'))->assertOk()->assertSee('৳২০০');
    }

    public function test_it_is_written_once_and_the_books_stay_balanced(): void
    {
        $this->earned(1000);
        $this->closeYear();
        $this->drafted();
        $seal = $this->seal();
        $book = fn (array $with = []) => ProfitShares::book($this->coop, self::YEAR, $with + ['day' => '2027-07-10', 'words' => 'সভা', 'seal' => $seal], $this->coopUserId);
        $this->refused('who_agreed', fn () => $book(['words' => ' ']));
        $this->refused('day_early', fn () => $book(['day' => '2027-06-30']));
        $this->refused('changed', fn () => $book(['seal' => str_repeat('a', 40)]));
        $this->refused('meeting', fn () => $book(['meeting_id' => (string) Str::uuid()]));
        $before = YearBooks::carry(YearBooks::balances((string) $this->coop->getKey(), '2027-07-10'));
        $share = $book();
        $this->assertSame((string) $share->getKey(), (string) $book()->getKey());
        $this->assertSame(1, Voucher::query()->where('voucher_type', 'coop_profit')->count());
        $this->refused('booked', fn () => $this->drafted());
        $this->refused('booked', fn () => $book(['day' => '2027-07-09']));
        $voucher = $share->vouchers()->first();
        $this->assertSame(['GP', 1000_00, null], [substr($voucher->number, 0, 2), $voucher->total_paisa, $voucher->party_id]);
        // What the society has equals what it owes and its own part, before and after.
        $after = YearBooks::carry(YearBooks::balances((string) $this->coop->getKey(), '2027-07-10'));
        $this->assertSame([$before['debit'], $before['debit']], [$after['debit'], $after['credit']]);
        $this->assertSame(1000_00, $after['totals']['liability'] - $before['totals']['liability']);
        // The year itself is as it was.
        $this->assertSame(0, YearBooks::result(YearBooks::balances((string) $this->coop->getKey(), '2027-07-10'))['profit']);
        // Neither a sum nor a name of who gets what in the change log.
        $log = AuditLog::query()->where('event', 'like', 'community.association%profit%')->get();
        $this->assertNotEmpty($log);
        // Without the ids: a random one can hold these digits too.
        $words = (string) preg_replace('/[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}|"id":\d+/', '', $log->toJson());
        $this->assertStringNotContainsString('750', $words);
        $this->assertStringNotContainsString('1000', $words);
        // Late lines cannot come into the shared year either way.
        $this->assertSame('2027-07-10', $voucher->voucher_date->toDateString());
    }

    public function test_a_shared_year_is_opened_only_after_the_sharing_is_taken_back(): void
    {
        $this->earned(1000);
        $close = $this->closeYear();
        $share = $this->shared();

        try {
            YearCloses::reopen($this->coop, $close, 'ভুল খরচ লেখা হয়েছে', $this->coopUserId);
            $this->fail('opened');
        } catch (YearCloseException $e) {
            $this->assertSame('shared', $e->reason);
            $this->assertStringNotContainsString('.errors.', $e->userMessage());
        }

        $this->post(route('panel.year_close.reopen', self::YEAR), ['reason' => 'ভুল খরচ লেখা হয়েছে'])->assertSessionHasErrors('year');
        ProfitShares::undo($share, 'সভায় বদলেছে', $this->coopUserId);
        $this->assertSame([0, ProfitShare::UNDONE], [$this->coopBooks('2210'), $share->refresh()->state]);
        // The rules stayed as a draft, and the year can be opened, changed, closed and shared again.
        YearCloses::reopen($this->coop, $close, 'ভুল খরচ লেখা হয়েছে', $this->coopUserId);
        $this->refused('not_closed', fn () => $this->drafted());
        $this->earned(-200, '2027-05-02');
        $this->closeYear();
        $this->assertSame([1 => 600_00, 2 => 200_00], $this->parts());
        $this->agreed();
        $this->assertSame(-800_00, $this->coopBooks('2210'));
        $this->assertSame(2, ProfitShare::query()->count());
    }

    public function test_more_members_than_lines_make_more_vouchers_that_go_back_together(): void
    {
        config()->set('hisabdali.coop_profit.chunk', 5);
        $this->earned(1000);

        foreach (range(1, 3) as $n) {
            $this->members[] = Members::add($this->coop, ['name' => 'নতুন '.$n, 'since' => '2026-11-01'], $this->coopUserId);
        }

        $this->closeYear();
        $share = $this->shared(['way' => 'equal'], ['reserve' => ['how' => 'sum', 'value' => 200_00]]);
        $this->assertSame(8, $share->people);
        // Nine lines beside the capital: five and four.
        $this->assertSame([600_00, 400_00], $share->vouchers()->pluck('total_paisa')->all());
        $this->assertSame([-800_00, -200_00], [$this->coopBooks('2210'), $this->coopBooks('3070')]);
        // From the page of the second voucher.
        Vouchers::reverse($share->vouchers()->get()->last(), 'ভুল হয়েছে', $this->coopUserId);
        $this->assertSame([0, 0, 0], [$this->coopBooks('2210'), $this->coopBooks('3070'), $share->vouchers()->where('status', Voucher::POSTED)->count()]);
        $this->assertSame(ProfitShare::UNDONE, $share->refresh()->state);
        $this->assertSame(ProfitShare::DRAFT, ProfitShares::of($this->coop, self::YEAR)->state);
    }

    public function test_the_whole_profit_can_stay_in_the_funds(): void
    {
        $this->earned(1000);
        $this->closeYear();
        ProfitShares::keep($this->coop, self::YEAR, ['reserve' => ['how' => 'percent', 'value' => 10000]], null, $this->coopUserId);
        $this->get(route('panel.coop_profit.parts', self::YEAR))->assertOk();
        $share = $this->agreed();
        $this->assertSame([0, 0, 1000_00], [$share->people, $share->members_paisa, $share->reserve_paisa]);
        $this->assertSame([], Payouts::open($this->coop));
        $this->get(route('panel.coop_profit.show', self::YEAR))->assertOk();
        $this->get(route('panel.coop_profit.print', self::YEAR))->assertOk();
    }

    public function test_words_about_people_go_with_the_account_of_the_owner(): void
    {
        $this->earned(800);
        $this->closeYear();
        $this->drafted();
        ProfitShares::change($this->coop, self::YEAR, $this->id(1), 100_00, 'নিজের কথা', $this->coopUserId);
        $share = $this->agreed();
        ProfitShares::forget($this->coopUserId);
        $this->assertNotNull($share->refresh()->decided_words);
        $this->coop->forceFill(['status' => 'closed'])->save();
        ProfitShares::forget($this->coopUserId);
        $this->assertNull($share->refresh()->decided_words);
        $this->assertSame('-', $share->parts()->where('party_id', $this->id(1))->value('why'));
    }
}
