<?php

namespace App\Modules\BrickDadons\Tests;

use App\Modules\BrickDadons\Support\DadonBook;
use App\Modules\BrickDadons\Support\Dadons;
use App\Modules\BrickDadons\Support\Deals;
use App\Modules\BrickDadons\Support\Sardars;
use App\Modules\BrickDadons\Support\Settling;
use App\Modules\BrickSeasons\Support\Seasons;
use App\Modules\Loans\Support\Loans;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\WorkWages\Support\Entries;
use App\Modules\WorkWages\Support\Rates;
use App\Modules\WorkWages\Support\Trades;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M72.03 Sardars, agreements, money given ahead and settling, in the books. Added by hand (batch 42). */
class DadonTest extends TestCase
{
    use DadonSetup;
    use RefreshDatabase;

    public function test_a_sardar_is_a_supplier_once_and_his_place_is_encrypted(): void
    {
        $id = (string) $this->kalam->party_id;
        $this->assertSame(['Jobbar', 'Kalam'], array_values(Sardars::options($this->business)));
        $this->assertTrue(Sardars::is($this->business, $id));
        $this->assertSame(['supplier'], $this->kalam->party->roles()->pluck('role_key')->all());
        $this->assertSame('Satkhira', $this->kalam->fresh()->from_where);
        $this->assertStringNotContainsString('Satkhira', (string) DB::table('brick_sardars')->where('id', $this->kalam->id)->value('from_where'));
        $this->assertSame('sardar_there', $this->refusal(fn () => $this->sardar('Kalam')));
        $this->assertSame('mobile_other', $this->refusal(fn () => $this->sardar('Somebody', ['raw'], '01711000042')));
        $this->assertSame('sardar_name', $this->refusal(fn () => $this->sardar(' ')));
        // He left the work: not offered any more, still a sardar.
        Sardars::save($this->business, $this->kalam, ['works' => ['raw'], 'is_active' => false]);
        $this->assertSame(['Jobbar'], array_values(Sardars::options($this->business)));
        $this->assertTrue(Sardars::is($this->business, $id));
        $this->assertSame('not_here', $this->refusal(fn () => $this->give($id, 100)));
        Sardars::delete($this->jobbar);
        $this->assertSame(1, DB::table('brick_sardars')->count());
        $this->assertStringNotContainsString('1711000042', DB::table('audit_logs')->get()->toJson());
    }

    public function test_an_agreement_is_a_rate_from_the_first_day_of_the_season(): void
    {
        $data = ['operation_id' => (string) $this->season->operation_id, 'sardar_id' => (string) $this->kalam->id, 'work' => 'raw', 'rate_paisa' => 900_00, 'people' => 18, 'agreed_on' => '2026-10-30', 'words' => 'Rice from the kiln'];
        $deal = Deals::save($this->business, null, $data, $this->by);
        $entry = Entries::write($this->business, Trades::BRICK, ['party_id' => (string) $this->kalam->party_id, 'contract' => true, 'day' => '2026-11-01', 'kind' => 'piece', 'source_type' => 'brick_raw', 'source_id' => (string) Str::uuid(), 'operation_id' => (string) $this->season->operation_id, 'step' => 'raw', 'qty' => '25500'], $this->by);
        $this->assertSame(22950_00, $entry->amount_paisa);
        $this->assertSame('deal_there', $this->refusal(fn () => Deals::save($this->business, null, $data, $this->by)));
        // Another rate while nothing is reckoned: the work follows.
        Deals::save($this->business, $deal, ['rate_paisa' => 1000_00, 'agreed_on' => '2026-10-30'], $this->by);
        $this->assertSame([1, 25500_00], [Rates::query($this->business, Trades::BRICK)->count(), $entry->fresh()->amount_paisa]);
        // Without the key of the rate it stays.
        $this->assertSame(1000_00, Deals::save($this->business, $deal, ['people' => 5, 'agreed_on' => '2026-10-30'], $this->by)->rate_paisa);
        $this->reckon((string) $this->kalam->party_id);
        $this->assertSame('rate_used', $this->refusal(fn () => Deals::save($this->business, $deal, ['rate_paisa' => 1100_00, 'agreed_on' => '2026-10-30'], $this->by)));
        $this->assertSame('rate_used', $this->refusal(fn () => Deals::delete($deal)));
        $other = Deals::save($this->business, null, ['work' => 'other', 'rate_paisa' => 50_00] + $data, $this->by);
        $this->assertSame(1, Rates::query($this->business, Trades::BRICK)->count());
        Deals::delete($other);
        $this->assertSame('season', $this->refusal(fn () => Deals::save($this->business, null, ['operation_id' => (string) $this->before->operation_id, 'work' => 'load'] + $data, $this->by)));
        $this->assertSame('sardar_used', $this->refusal(fn () => Sardars::delete($this->kalam)));
        $this->assertStringNotContainsString('Rice', (string) DB::table('brick_deals')->value('words'));
    }

    public function test_money_ahead_is_a_loan_each_time_and_never_a_cost(): void
    {
        $id = (string) $this->kalam->party_id;
        $key = (string) Str::uuid();
        $first = $this->give($id, 30000, '2026-11-05', key: $key);
        $this->assertSame((string) $first->id, (string) $this->give($id, 30000, '2026-11-05', key: $key)->id);
        $this->give($id, 12000, '2026-12-01');
        $this->give((string) $this->jobbar->party_id, 8000);
        $this->assertSame([3, 3], [DB::table('loans')->where('kept_by', 'brick')->count(), DB::table('brick_dadons')->count()]);
        $this->assertSame([50000_00, 450000_00], [$this->net('1120'), $this->net('1010')]);
        $this->assertSame(0, (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('a.code', 'like', '5%')->sum('l.debit'));
        $this->assertSame(['people' => 2, 'paisa' => 50000_00], Dadons::openOf($this->season));
        $this->assertSame(['people' => 0, 'paisa' => 0], Dadons::openOf($this->before));
        $this->assertSame('season', $this->refusal(fn () => $this->give($id, 100, '2026-11-05', $this->before)));
        // By mistake: as if it never was.
        Dadons::undo($first, 'a wrong sum was written', $this->by);
        $this->assertSame([12000_00, 20000_00], [$this->left($id), $this->net('1120')]);
        $this->assertSame('undone', $this->refusal(fn () => Dadons::undo($first, 'a wrong sum was written', $this->by)));
        // Neither the sum nor who has it stands in the change log of the loan.
        $log = DB::table('audit_logs')->whereIn('subject_type', ['loan', 'voucher'])->get()->toJson();
        $this->assertStringNotContainsString('12000', $log.str_replace(',', '', $log));
    }

    public function test_no_interest_and_no_more_money_on_the_common_pages(): void
    {
        $loan = $this->give((string) $this->kalam->party_id, 5000)->loan;
        $money = ['voucher_date' => '2027-01-14', 'account_id' => $this->cash, 'principal_paisa' => 1000_00];
        $this->assertSame('brick_dadons.errors.no_interest', $this->refusal(fn () => Loans::record($loan, 'back', $money + ['interest_paisa' => 100], $this->by)));
        $this->assertSame('brick_dadons.errors.own_loan', $this->refusal(fn () => Loans::record($loan, 'more', $money, $this->by)));
        $this->assertSame('brick_dadons.errors.no_interest', $this->refusal(fn () => Loans::updateTerms($loan, ['name' => $loan->name, 'interest_terms' => 'ten percent'], $this->by)));
        $this->assertSame('brick_dadons.errors.no_interest', $this->refusal(fn () => Loans::updateTerms($loan, ['name' => $loan->name, 'charge_per_instalment_paisa' => 500], $this->by)));
        Loans::record($loan, 'back', $money, $this->by);
        $this->assertSame(4000_00, $this->left((string) $this->kalam->party_id));
        $this->assertSame(1000_00, (int) DadonBook::rows($this->business)->sum('back'));
    }

    public function test_the_end_of_the_season_for_a_sardar(): void
    {
        $id = (string) $this->kalam->party_id;
        $this->give($id, 10000, '2026-11-05');
        $this->give($id, 15000, '2026-12-05');
        $this->earn($id, 32000);
        $plan = Settling::plan($this->business, $id, $this->season);
        $this->assertSame([true, 32000_00, 25000_00, 25000_00], [$plan['contract'], $plan['wages']['owed'], $plan['left'], $plan['propose']]);
        $key = (string) Str::uuid();
        $settling = $this->settle($id, ['off' => 25000, 'pay' => 5000], $key);
        $this->assertSame((string) $settling->id, (string) $this->settle($id, ['off' => 25000, 'pay' => 5000], $key)->id);
        $this->assertSame([0, 2000_00], [$this->left($id), $this->owed($id)]);
        // The books: nothing lent any more, 2010 says what is owed, the cost is the wage alone.
        $this->assertSame([0, -2000_00, 32000_00, 0], [$this->net('1120'), $this->net('2010'), $this->net('5140'), $this->net('2020')]);
        $this->assertSame(['settled', 'settled'], DB::table('loans')->orderBy('started_on')->pluck('status')->all());
        $this->assertSame([25000_00, 5000_00, 2000_00, 0], array_map($settling->figure(...), ['off', 'pay', 'owed_left', 'left_after']));
        // As a whole back again, once.
        Settling::undo($settling, 'counted wrong', $this->by);
        $this->assertSame([25000_00, 32000_00, 25000_00, -32000_00], [$this->left($id), $this->owed($id), $this->net('1120'), $this->net('2010')]);
        $this->assertSame(['active', 'active'], DB::table('loans')->pluck('status')->all());
        $this->assertSame('undone', $this->refusal(fn () => Settling::undo($settling, 'once more', $this->by)));
    }

    public function test_what_is_left_stays_comes_back_or_is_let_off(): void
    {
        $id = (string) $this->kalam->party_id;
        $this->give($id, 10000, '2026-11-05');
        $this->give($id, 10000, '2026-12-05');
        $this->earn($id, 13000);
        $this->settle($id, ['off' => 13000]);
        $this->assertSame([7000_00, 0], [$this->left($id), $this->owed($id)]);
        $this->assertSame([0, 7000_00], DadonBook::rows($this->business, null, $id)->pluck('left')->all());
        $this->settle($id, ['rest' => 'back', 'back' => 3000]);
        $this->assertSame([4000_00, 480000_00 + 3000_00], [$this->left($id), $this->net('1010')]);
        $this->assertSame('back_more', $this->refusal(fn () => $this->settle($id, ['rest' => 'back', 'back' => 4001])));
        $this->assertSame('sure', $this->refusal(fn () => $this->settle($id, ['rest' => 'let_off', 'sure' => false])));
        $this->assertSame('let_words', $this->refusal(fn () => $this->settle($id, ['rest' => 'let_off', 'words' => null])));
        $let = $this->settle($id, ['rest' => 'let_off']);
        $this->assertSame([0, 0, 4000_00], [$this->left($id), $this->net('1120'), $this->net('5974')]);
        $this->assertSame(['given' => 20000_00, 'off' => 13000_00, 'back' => 3000_00, 'let' => 4000_00, 'left' => 0], DadonBook::total(DadonBook::rows($this->business)));
        Settling::undo($let, 'he works on with us', $this->by);
        $this->assertSame([4000_00, 0], [$this->left($id), $this->net('5974')]);
    }

    public function test_refusals_and_a_part_during_the_season(): void
    {
        $id = (string) $this->kalam->party_id;
        $this->give($id, 10000);
        $this->earn($id, 4000);
        $this->assertSame('off_owed', $this->refusal(fn () => $this->settle($id, ['off' => 4001])));
        $this->assertSame('pay_more', $this->refusal(fn () => $this->settle($id, ['off' => 3000, 'pay' => 1001])));
        $this->assertSame('nothing', $this->refusal(fn () => $this->settle($id)));
        $this->assertSame('moved', $this->refusal(fn () => $this->settle($id, ['off' => 1000, 'seen' => '1:1'])));
        $this->assertSame('account', $this->refusal(fn () => $this->settle($id, ['pay' => 10, 'account_id' => null])));
        $this->assertSame('before_loan', $this->refusal(fn () => $this->settle($id, ['off' => 10, 'day' => '2026-11-04'])));
        $this->settle($id, ['off' => 1000]);
        $this->assertSame([9000_00, 3000_00], [$this->left($id), $this->owed($id)]);
        $this->earn($id, 20000);
        $this->assertSame('off_left', $this->refusal(fn () => $this->settle($id, ['off' => 9001])));
        // Work that is not reckoned is pointed out, not counted.
        $this->earn($id, 700, reckon: false);
        $w = Settling::plan($this->business, $id, $this->season)['wages'];
        $this->assertSame([700_00, 23000_00, 24000_00, 1000_00], [$w['open'], $w['owed'], $w['earned'], $w['off']]);
        $this->assertSame($w['owed'], $w['before'] + $w['earned'] - $w['got'] - $w['off'] - $w['elsewhere']);
    }

    public function test_a_paper_taken_back_on_a_common_page_leaves_all_right(): void
    {
        $id = (string) $this->kalam->party_id;
        $dadon = $this->give($id, 6000);
        $this->earn($id, 9000);
        $settling = $this->settle($id, ['off' => 6000, 'pay' => 1000]);
        // The money itself cannot go while something was taken off for it.
        $this->assertNotNull($this->refusal(fn () => Dadons::undo($dadon, 'written by mistake', $this->by)));
        Vouchers::reverse($settling->vouchers()->firstWhere('voucher_type', 'brick_dadon_off'), 'taken back in the books', $this->by);
        $this->assertSame([6000_00, 8000_00], [$this->left($id), $this->owed($id)]);
        $this->assertSame('active', $dadon->loan->fresh()->status);
        // The rest of the settling can still go.
        Settling::undo($settling, 'the rest too', $this->by);
        $this->assertSame([6000_00, 9000_00], [$this->left($id), $this->owed($id)]);
    }

    public function test_a_worker_only_with_hr_and_what_is_left_settled_without_it(): void
    {
        $this->hr(true);
        $karim = (string) $this->worker('Karim')->id;
        $this->give($karim, 5000);
        $this->earn($karim, 3000, false);
        $this->hr(false);
        $this->assertSame(['sardars' => Sardars::options($this->business), 'staff' => []], Dadons::options($this->business));
        $this->assertSame('hr_off', $this->refusal(fn () => $this->give($karim, 100)));
        $this->settle($karim, ['off' => 2000, 'pay' => 1000]);
        $this->assertSame([3000_00, 0, 0, 3000_00], [$this->left($karim), $this->owed($karim), $this->net('2020'), $this->net('1120')]);
        $this->hr(true);
        $other = Suppliers::quickAdd($this->business, 'Coal house');
        $this->assertSame('person', $this->refusal(fn () => $this->give((string) $other->id, 100)));
    }

    public function test_carried_over_into_the_next_season(): void
    {
        $id = (string) $this->kalam->party_id;
        $this->business->refresh();
        DB::table('brick_seasons')->where('id', $this->season->id)->update(['state' => 'planned']);
        Seasons::reopen($this->before->fresh(), 'for the test');
        $this->give($id, 9000, '2026-02-01', $this->before);
        $this->give($id, 4000, '2027-01-10');
        $people = DadonBook::people(DadonBook::rows($this->business));
        $this->assertSame([13000_00, 9000_00], [$people[$id]['left'], $people[$id]['rows'][0]['left']]);
        $this->assertSame([9000_00, 4000_00], [Dadons::openOf($this->before)['paisa'], Dadons::openOf($this->season)['paisa']]);
        $this->assertSame($this->net('1120'), (int) $people->sum('left'));
    }
}
