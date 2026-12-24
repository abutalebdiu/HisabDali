<?php

namespace App\Modules\CoopProfit\Tests;

use App\Models\AuditLog;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CoopMembers\Support\Leaving;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\CoopPassbook\Support\Passbook;
use App\Modules\CoopPassbook\Support\SocietyReport;
use App\Modules\CoopProfit\Support\Payouts;
use App\Modules\CoopProfit\Support\ProfitReport;
use App\Modules\CoopProfit\Support\ProfitShares;
use App\Modules\CoopSavings\Models\CoopSavingRow;
use App\Modules\CoopSavings\Support\PayBacks;
use App\Modules\CoopSavings\Support\Savings;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\YearClose\Support\YearBooks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M49.05 Shared profit given to the members and to the development fund. Added by hand (batch 31). */
class PayoutTest extends TestCase
{
    use ProfitSetup;
    use RefreshDatabase;

    /** ৳1,000: 750 for member 1, 250 for member 2. */
    private function ready(array $keep = [], int $earned = 1000): void
    {
        $this->earned($earned);
        $this->closeYear();
        $this->shared(keep: $keep);
    }

    public function test_into_the_savings_no_money_moves(): void
    {
        $this->ready();
        $cash = $this->coopBooks('1010');
        [$voucher] = $this->paid([1 => 750]);
        $this->assertSame([0, $cash, -1950_00, 1950_00], [$this->coopBooks('2210', $this->members[1]), $this->coopBooks('1010'), $this->coopBooks('2200', $this->members[1]), Savings::bySeries($this->members[1])['main']]);
        $this->assertTrue(Payouts::toSavings($voucher));
        $this->assertSame('GD', substr($voucher->number, 0, 2));
        // It stands on the page of the savings, without a receipt of a sheet: there is no sheet.
        $row = CoopSavingRow::query()->where('voucher_id', $voucher->getKey())->sole();
        $this->get(route('panel.coop_savings.member', $this->members[1]))->assertOk()->assertSee(__('coop_savings.lines.profit'))->assertDontSee(route('panel.coop_savings.receipt', $row), false);
        $this->get(route('panel.coop_savings.receipt', $row))->assertNotFound();
        // It is there to be paid back like any saving, and then the voucher cannot simply be undone.
        PayBacks::ask($this->coop, $this->members[1], ['series' => 'main', 'sum' => 1950_00, 'day' => '2027-07-10', 'account_id' => $this->coopCash, 'key' => (string) Str::uuid(), 'yes' => true], $this->coopUserId);
        $this->refused('coop_profit_spent', fn () => Vouchers::reverse($voucher, 'ভুল হয়েছে', $this->coopUserId));
    }

    public function test_in_money_in_parts_and_never_more_than_there_is(): void
    {
        $this->ready();
        $cash = $this->coopBooks('1010');
        $key = (string) Str::uuid();
        $made = $this->paid([1 => 500, 2 => 250], $this->coopCash, key: $key);
        $this->assertCount(2, $made);
        // The same form again does nothing more.
        $this->assertSame(collect($made)->map->getKey()->all(), collect($this->paid([1 => 500, 2 => 250], $this->coopCash, key: $key))->map->getKey()->all());
        $this->assertSame([$cash - 750_00, -250_00, 0], [$this->coopBooks('1010'), $this->coopBooks('2210', $this->members[1]), $this->coopBooks('2210', $this->members[2])]);
        $this->refused('more_than_open', fn () => $this->paid([1 => 251], $this->coopCash));
        $this->refused('more_than_open', fn () => $this->paid([1 => 100, 2 => 1], $this->coopCash));
        $this->refused('more_than_open', fn () => $this->paid([3 => 1], $this->coopCash));
        $this->refused('nobody', fn () => $this->paid([1 => 0], $this->coopCash));
        $this->assertSame(-250_00, $this->coopBooks('2210', $this->members[1]));
        // Not on a day before it was agreed.
        $this->refused('not_yet', fn () => $this->paid([1 => 100], $this->coopCash, '2027-07-09'));
        $log = AuditLog::query()->where('event', 'like', 'community.association%profit%')->get()->toJson();
        $this->assertStringNotContainsString('75000', $log);
        $this->assertStringNotContainsString('আব্দুল করিম', json_encode(json_decode($log), JSON_UNESCAPED_UNICODE));
    }

    public function test_a_year_goes_back_only_while_nothing_of_it_was_given(): void
    {
        $this->ready();
        $share = ProfitShares::of($this->coop, self::YEAR);
        [$voucher] = $this->paid([2 => 100], $this->coopCash);
        $this->assertTrue(Payouts::taken($share));
        $this->refused('coop_profit_given', fn () => ProfitShares::undo($share, 'সভায় বদলেছে', $this->coopUserId));
        $this->refused('coop_profit_given', fn () => Vouchers::reverse($share->vouchers()->first(), 'সভায় বদলেছে', $this->coopUserId));
        Vouchers::reverse($voucher, 'ভুল হয়েছে', $this->coopUserId);
        $this->assertFalse(Payouts::taken($share));
        ProfitShares::undo($share, 'সভায় বদলেছে', $this->coopUserId);
        $this->assertSame(0, $this->coopBooks('2210'));
    }

    public function test_the_oldest_year_is_given_first(): void
    {
        $this->ready();
        $first = ProfitShares::of($this->coop, self::YEAR);
        $this->coopClock('2028-07-10 11:00');
        $this->earned(300, '2028-01-05');
        $this->closeYear('2027-07-01');
        // By the last day: 10 against 20 shares.
        $second = $this->shared(['way' => 'shares', 'shares_by' => 'end'], first: '2027-07-01', day: '2028-07-10');
        $this->assertSame(850_00, Payouts::of($this->members[1]));
        $this->paid([1 => 750], $this->coopCash, '2028-07-10');
        $this->assertSame([true, false], [Payouts::taken($first), Payouts::taken($second)]);
        $this->paid([1 => 1], $this->coopCash, '2028-07-10');
        $this->assertTrue(Payouts::taken($second));
    }

    public function test_the_development_fund_is_paid_by_itself(): void
    {
        $this->ready(['dev' => ['how' => 'percent', 'value' => 300]]);
        $share = ProfitShares::of($this->coop, self::YEAR);
        $form = fn (?string $key = null, string $day = '2027-07-10') => ['to' => $this->coopCash, 'day' => $day, 'key' => $key ?? (string) Str::uuid()];
        $this->refused('fund_more', fn () => Payouts::payFund($this->coop, 30_01, $form(), $this->coopUserId));
        $this->refused('fund_not_yet', fn () => Payouts::payFund($this->coop, 10_00, $form(day: '2027-07-09'), $this->coopUserId));
        $voucher = Payouts::payFund($this->coop, 20_00, $form($key = (string) Str::uuid()), $this->coopUserId);
        $this->assertSame((string) $voucher->getKey(), (string) Payouts::payFund($this->coop, 20_00, $form($key), $this->coopUserId)->getKey());
        $this->assertSame([10_00, null], [Payouts::fund($this->coop), $voucher->party_id]);
        $this->refused('coop_profit_given', fn () => ProfitShares::undo($share, 'সভায় বদলেছে', $this->coopUserId));
        $this->get(route('panel.coop_profit.receipt', $voucher))->assertOk()->assertSee('সমবায় উন্নয়ন তহবিল');
    }

    public function test_nobody_leaves_while_shared_profit_is_open_and_who_left_gets_money_only(): void
    {
        $this->ready();
        $this->assertSame(250_00, Leaving::open($this->members[2])['profit']);
        $this->get(route('panel.coop_members.show', $this->members[2]))->assertOk()->assertSee('লভ্যাংশের বাকি টাকা দিয়ে দিন')->assertSee(route('panel.coop_profit.pay', ['party' => $this->id(2)]), false);
        // Somebody who left before the profit was shared.
        People::end($this->coop, People::MEMBER, $this->members[2], '2027-07-05', null);
        $this->refused('not_now_member', fn () => $this->paid([2 => 250]));
        $this->paid([2 => 250], $this->coopCash);
        $this->assertArrayNotHasKey('profit', Leaving::open($this->members[2]));
        $this->assertFalse(Members::isActive($this->members[2]));
    }

    public function test_the_passbook_and_the_reports_show_it(): void
    {
        $this->ready();
        $this->paid([1 => 300]);
        $this->paid([1 => 200], $this->coopCash);
        $book = Passbook::of($this->members[1], '2027-07-01', '2027-07-31', true, true);
        $this->assertSame([['বছরের মুনাফার ভাগ', 0, 750_00, 750_00], ['লভ্যাংশ দেওয়া', 300_00, -300_00, 450_00], ['লভ্যাংশ দেওয়া', 0, -200_00, 250_00]], $book['lines']->map(fn (object $l) => [$l->words, $l->saving_in, $l->profit, $l->profit_left])->all());
        $this->assertSame([1200_00, 1500_00, 250_00], [$book['before']['saving'], $book['after']['saving'], $book['after']['profit']]);
        // Without the right to it only the saving is there.
        $this->assertSame([300_00], Passbook::of($this->members[1], '2027-07-01', '2027-07-31', true)['lines']->pluck('saving_in')->all());
        $this->get(route('panel.coop_passbook.show', [$this->members[1], 'period' => 'custom', 'from' => '2027-07-01', 'to' => '2027-07-10']))->assertOk()->assertSee('লভ্যাংশ পাবেন')->assertSee('বছরের মুনাফার ভাগ');
        $this->get(route('panel.coop_passbook.print', [$this->members[1], 'new' => 1]))->assertOk()->assertSee('লভ্যাংশ');
        $this->get(route('panel.coop_savings.member', $this->members[1]))->assertOk()->assertSee('লভ্যাংশ থেকে সঞ্চয়ে');
        $this->assertSame('লভ্যাংশ থেকে সঞ্চয়ে', Savings::lines($this->members[1], '2027-07-01', '2027-07-31')->first()->words);
        // The society: savings grew by what stayed there, cash fell by what was given.
        $july = SocietyReport::months($this->coop, '2027-07-01', '2027-07-31')[0];
        $this->assertSame([300_00, 0, 0], [$july['saving_in'], $july['other_income'], $july['cost']]);
        $rows = ProfitReport::rows($this->coop, '2027-07-01', '2027-07-31', 'member');
        $this->assertSame([[750_00, 300_00, 200_00, 250_00], [250_00, 0, 0, 250_00]], array_map(fn (array $r) => [$r['shared'], $r['saved'], $r['paid'], $r['open']], $rows));
        $years = ProfitReport::rows($this->coop, '2027-01-01', '2027-12-31', 'year');
        $this->assertSame([1000_00, 1000_00], [$years[0]['profit'], $years[0]['members']]);
        $sheet = YearBooks::carry(YearBooks::balances((string) $this->coop->getKey(), '2027-07-31'));
        $this->assertSame($sheet['debit'], $sheet['credit']);
    }

    public function test_a_voucher_with_other_parts_is_refused(): void
    {
        $this->ready();
        $id = fn (string $code) => (string) SystemAccounts::ensure($this->coop, $code)->getKey();
        $line = fn (string $code, string $side, int $sum, ?int $n = null) => ['line_kind' => 'account', 'account_id' => $id($code), 'side' => $side, 'amount_paisa' => $sum, 'party_id' => $n === null ? null : $this->id($n)];
        $try = fn (string $type, array $head, array $lines) => fn () => Vouchers::create($this->coop, $type, $head + ['voucher_date' => '2027-07-10'], $lines, $this->coopUserId);
        $meta = ['meta' => ['share_id' => (string) Str::uuid()]];

        foreach ([
            $try('coop_profit', $meta, [$line('1010', 'debit', 100), $line('3070', 'credit', 100)]),
            $try('coop_profit', $meta, [$line('3010', 'debit', 100), $line('2210', 'credit', 100)]),
            $try('coop_profit', $meta, [$line('3010', 'debit', 100), $line('3070', 'credit', 99)]),
            $try('coop_profit', [], [$line('3010', 'debit', 100), $line('3070', 'credit', 100)]),
            $try('coop_profit_pay', [], [$line('2210', 'debit', 100), $line('1010', 'credit', 100)]),
            $try('coop_profit_pay', ['party_id' => $this->id(1)], [$line('2220', 'debit', 100), $line('1010', 'credit', 100)]),
        ] as $do) {
            $this->refused('coop_profit_parts', $do);
        }

        $this->refused('not_payment_account', $try('coop_profit_pay', [], [$line('2220', 'debit', 100), $line('2200', 'credit', 100)]));
    }
}
