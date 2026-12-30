<?php

namespace App\Modules\BrickDadons\Tests;

use App\Modules\BrickDadons\Support\Deals;
use App\Modules\BrickDadons\Support\Sardars;
use App\Modules\BrickSeasons\Support\KilnWork;
use App\Modules\BrickSeasons\Support\Seasons;
use App\Modules\Loans\Support\Loans;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\WorkWages\Support\Entries;
use App\Modules\WorkWages\Support\Trades;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M72.03 Where the money ahead of a kiln meets its season, its wages and the common pages of loans. Added by hand (batch 42). */
class DadonBooksTest extends TestCase
{
    use DadonSetup;
    use RefreshDatabase;

    private function party(string $code, string $partyId): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('l.party_id', $partyId)->where('a.code', $code)->selectRaw('coalesce(sum(l.debit - l.credit), 0) as n')->value('n');
    }

    public function test_what_was_agreed_counts_from_the_day_the_season_really_starts(): void
    {
        $kalam = (string) $this->kalam->party_id;
        Seasons::close($this->season, 'over');
        $next = Seasons::create($this->business, ['form_key' => (string) Str::uuid(), 'name' => '2027-28', 'starts_on' => '2027-01-20', 'ends_on' => null, 'note' => null], $this->by);
        $deal = fn ($season, int $taka) => Deals::save($this->business, null, ['operation_id' => (string) $season->operation_id, 'sardar_id' => (string) $this->kalam->id, 'work' => 'raw', 'rate_paisa' => $taka * 100, 'people' => null, 'agreed_on' => '2027-01-14', 'words' => null], $this->by);
        // The rate of the season before still stands.
        Seasons::reopen($this->season, 'one more');
        $deal($this->season, 900);
        Seasons::close($this->season->fresh(), 'over');
        $deal($next, 1000);

        // Six days earlier than planned.
        $next = Seasons::start($next);
        KilnWork::made($next, ['form_key' => (string) Str::uuid(), 'day' => '2027-01-14', 'qty' => 1000, 'party_id' => $kalam], $this->by);
        $this->assertSame([1000_00], Entries::query($this->business, Trades::BRICK)->pluck('amount_paisa')->all());

        // The first day is put right once more: what was agreed goes with it, also for a later change of the sum.
        Seasons::change($next, ['name' => '2027-28', 'starts_on' => '2027-01-12', 'ends_on' => null, 'note' => null]);
        Deals::save($this->business, Deals::of($this->business, (string) $next->operation_id, $this->kalam)->first(), ['rate_paisa' => 1100_00, 'people' => null, 'agreed_on' => '2027-01-14', 'words' => null], $this->by);
        $this->assertSame([1100_00], Entries::query($this->business, Trades::BRICK)->pluck('amount_paisa')->all());
    }

    public function test_an_agreement_written_after_the_first_bricks_counts_for_them_too(): void
    {
        $kalam = (string) $this->kalam->party_id;
        $deal = fn ($season, int $taka) => Deals::save($this->business, null, ['operation_id' => (string) $season->operation_id, 'sardar_id' => (string) $this->kalam->id, 'work' => 'raw', 'rate_paisa' => $taka * 100, 'people' => null, 'agreed_on' => '2027-01-14', 'words' => null], $this->by);
        DB::table('brick_seasons')->where('id', $this->before->id)->update(['state' => 'planned']);
        $deal($this->before, 900);
        DB::table('brick_seasons')->where('id', $this->before->id)->update(['state' => 'closed']);
        KilnWork::made($this->season, ['form_key' => (string) Str::uuid(), 'day' => '2027-01-05', 'qty' => 2000, 'party_id' => $kalam], $this->by);
        $this->assertSame([1800_00], Entries::query($this->business, Trades::BRICK)->pluck('amount_paisa')->all());
        $deal($this->season, 1000);
        $this->assertSame([2000_00], Entries::query($this->business, Trades::BRICK)->pluck('amount_paisa')->all());
    }

    public function test_somebody_of_the_staff_who_is_a_sardar_now_is_settled_where_he_is_owed(): void
    {
        $this->hr(true);
        $id = (string) $this->worker('Mokbul')->getKey();
        $this->earn($id, 3000, false);
        $sardar = Sardars::save($this->business, null, ['who' => 'Mokbul', 'works' => ['raw'], 'is_active' => true]);
        $id === (string) $sardar->party_id || DB::table('brick_sardars')->where('id', $sardar->id)->update(['party_id' => $id]);
        $this->give($id, 1000);
        $this->settle($id, ['off' => 1000, 'pay' => 2000]);
        $this->assertSame(0, $this->party('2020', $id));
        $this->assertSame(0, $this->party('2010', $id));
    }

    public function test_money_back_on_the_common_page_waits_in_the_same_row_as_a_settling(): void
    {
        $loan = $this->give((string) $this->kalam->party_id, 1000)->loan;
        $voucher = null;
        $locks = function (\Closure $do): array {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $do();
            DB::disableQueryLog();

            return array_values(array_unique(array_filter(array_map(fn (array $q) => preg_match('/from "(businesses|loans)".*for (?:no key )?update/', $q['query'], $m) ? $m[1] : null, DB::getQueryLog()))));
        };
        $this->assertSame(['businesses', 'loans'], $locks(function () use ($loan, &$voucher) {
            $voucher = Loans::record($loan, 'back', ['voucher_date' => '2027-01-14', 'principal_paisa' => 500_00, 'account_id' => $this->cash], $this->by);
        }));
        $this->assertSame(['businesses', 'loans'], $locks(fn () => Loans::reverse($loan, $voucher, 'wrong sum written', $this->by)));
        $voucher = Loans::record($loan, 'back', ['voucher_date' => '2027-01-14', 'principal_paisa' => 500_00, 'account_id' => $this->cash], $this->by);
        $this->assertSame(['businesses', 'loans'], $locks(fn () => Vouchers::reverse($voucher, 'wrong sum written', $this->by)));
    }
}
