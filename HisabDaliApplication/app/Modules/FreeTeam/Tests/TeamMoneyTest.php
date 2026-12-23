<?php

namespace App\Modules\FreeTeam\Tests;

use App\Models\AuditLog;
use App\Modules\FreeTeam\Models\FreeTeamEarning;
use App\Modules\FreeTeam\Models\FreeTeamPayment;
use App\Modules\FreeTeam\Models\FreeTeamRun;
use App\Modules\FreeTeam\Support\Earnings;
use App\Modules\FreeTeam\Support\Pays;
use App\Modules\FreeTeam\Support\People;
use App\Modules\FreeTeam\Support\Team;
use App\Modules\FreeTeam\Support\TeamReport;
use App\Modules\FreeTeam\Support\Works;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M47.04 What the team earns, gets and is owed, always as the ledger says. Added by hand (batch 29). */
class TeamMoneyTest extends TestCase
{
    use RefreshDatabase;
    use TeamSetup;

    public function test_approved_hours_are_paid_once_also_when_approved_late(): void
    {
        $this->freeHours($this->support, 150, '2026-12-10', $this->freeMember, true);
        $this->freeHours($this->support, 60, '2026-12-11', $this->freeMember);
        $this->freeHours($this->support, 45, '2026-12-21', $this->freeMember, true);
        $this->assertSame([(string) $this->support->getKey() => 195], Earnings::waiting($this->tania));

        $first = $this->earned($this->tania, $this->support, ['basis' => 'hours', 'day' => '2026-12-15', 'hour' => 400_00]);
        $this->assertSame([150, 1000_00], [$first->minutes, $first->amount_paisa]);
        $this->assertSame(1000_00, $this->freeBalance('5976', $this->support));
        $this->assertSame(-1000_00, $this->freeBalance('2020', null, (string) $this->tania->party_id));
        $this->refused('no_hours', fn () => $this->earned($this->tania, $this->support, ['basis' => 'hours', 'day' => '2026-12-15', 'hour' => 400_00]));

        // Those of the 11th are approved afterwards: they come with the next time, nothing twice.
        \App\Modules\FreeTime\Support\Time::approve(\App\Modules\FreeTime\Models\FreeTime::query()->where('on_day', '2026-12-11')->get(), true, $this->freeUserId);
        $second = $this->earned($this->tania, $this->support, ['basis' => 'hours', 'day' => '2026-12-23', 'hour' => 333_33]);
        $this->assertSame([105, 583_33], [$second->minutes, $second->amount_paisa]);
        $this->assertSame([], Earnings::waiting($this->tania));

        // The login stays with the person, else somebody else could be paid for the same hours.
        $this->refused('login_fixed', fn () => People::change($this->tania, ['name' => 'তানিয়া', 'kind' => 'member']));

        // Taken back, the hours can be written again.
        Earnings::undo($second, 'ভুল দর লেখা', $this->freeUserId);
        $this->assertSame(105, Earnings::minutes($this->support, $this->tania, '2026-12-23'));
        $this->assertSame(1000_00, Team::figures($this->support)['earned']);
        $this->refused('rate_missing', fn () => $this->earned($this->tania, $this->support, ['basis' => 'hours', 'day' => '2026-12-23']));
    }

    public function test_a_piece_in_parts_and_more_than_agreed_with_a_yes(): void
    {
        $work = $this->agreed($this->roni, $this->website);
        $this->assertSame(0, $this->freeBalance('2010', null, (string) $this->roni->party_id));
        $key = (string) Str::uuid();
        $one = $this->earned($this->roni, $this->website, ['amount' => 3000_00, 'key' => $key], $work);
        $this->assertTrue($one->is($this->earned($this->roni, $this->website, ['amount' => 3000_00, 'key' => $key], $work)));
        $this->refused('over_agreed', fn () => $this->earned($this->roni, $this->website, ['amount' => 2500_00], $work));
        $this->refused('over_agreed', fn () => $this->earned($this->roni, $this->website, ['amount' => 2500_00, 'yes' => true], $work));
        $more = $this->earned($this->roni, $this->website, ['amount' => 2500_00, 'yes' => true, 'reason' => 'extra size', 'finished' => true], $work);
        $this->assertSame('extra size', $more->over_reason);
        $this->assertSame('done', $work->refresh()->state);
        $this->assertSame(-5500_00, $this->freeBalance('2010', null, (string) $this->roni->party_id));
        $this->assertSame(0, $this->freeBalance('2020'));
        $this->refused('work_closed', fn () => $this->earned($this->roni, $this->website, ['amount' => 1_00], $work));
        $this->refused('work_step', fn () => Works::move($work, 'cancelled'));
        Works::move($work, 'open');
        $this->refused('work_earned', fn () => Works::move($work->refresh(), 'cancelled'));
        $this->refused('work', fn () => $this->earned($this->tania, $this->website, ['amount' => 1_00], $work));
        $this->refused('what_missing', fn () => $this->earned($this->tania, $this->website, ['amount' => 1_00, 'what' => null]));
    }

    public function test_percent_is_reckoned_from_all_the_money_so_far_less_what_was_written(): void
    {
        $work = $this->agreed($this->tania, $this->website, ['basis' => 'percent', 'percent_bp' => 1250, 'what' => 'Lead']);
        $this->refused('percent_work', fn () => $this->earned($this->tania, $this->website, ['basis' => 'percent', 'base' => 100_00]));
        // Nothing came in yet: a typed base needs a yes and a reason.
        $this->refused('nothing_more', fn () => $this->earned($this->tania, $this->website, [], $work));
        $this->refused('over_received', fn () => $this->earned($this->tania, $this->website, ['base' => 48000_00], $work));
        $sure = ['yes' => true, 'reason' => 'money is on its way'];
        $this->assertSame(6000_00, $this->earned($this->tania, $this->website, ['base' => 48000_00] + $sure, $work)->amount_paisa);
        $this->refused('nothing_more', fn () => $this->earned($this->tania, $this->website, ['base' => 48000_00] + $sure, $work));
        $this->assertSame(4_17, $this->earned($this->tania, $this->website, ['base' => 48033_33] + $sure, $work)->amount_paisa);
        $this->assertSame(6004_17, Team::figures($this->website)['earned']);
    }

    public function test_percent_of_money_that_really_came(): void
    {
        $come = fn (int $taka) => \App\Modules\FreeInvoices\Support\Receipts::pay($this->agency, $this->shapla, ['form_key' => (string) Str::uuid(), 'day' => '2026-12-20', 'currency' => 'BDT', 'got_paisa' => $taka * 100, 'account_id' => $this->freeBank, 'advance' => true, 'project_id' => (string) $this->schoolSite->getKey()], $this->freeUserId);
        $work = $this->agreed($this->roni, $this->schoolSite, ['basis' => 'percent', 'percent_bp' => 1000, 'what' => 'Design share']);
        $come(10000);
        $this->assertSame([1000_00, 10000_00], array_values($this->earned($this->roni, $this->schoolSite, [], $work)->only(['amount_paisa', 'base_paisa'])));
        $come(5000);
        $this->assertSame(500_00, $this->earned($this->roni, $this->schoolSite, [], $work)->amount_paisa);
        $this->refused('nothing_more', fn () => $this->earned($this->roni, $this->schoolSite, [], $work));
    }

    public function test_paying_many_at_once_never_more_than_owed_and_once_for_a_form(): void
    {
        $this->earned($this->tania, $this->website, ['amount' => 2000_00, 'day' => '2026-12-10']);
        $this->earned($this->tania, $this->support, ['amount' => 1000_00, 'day' => '2026-12-18']);
        $this->earned($this->roni, $this->website, ['amount' => 4000_00]);
        [$t, $r] = [(string) $this->tania->getKey(), (string) $this->roni->getKey()];

        $this->refused('more_than_owed', fn () => $this->paid([$t => 100, $r => 4001]));
        $this->assertSame(0, FreeTeamRun::query()->count());
        $key = (string) Str::uuid();
        $run = $this->paid([$t => 2500, $r => 4000], ['key' => $key, 'reference' => 'TX-9']);
        $this->assertTrue($run->is($this->paid([$t => 2500, $r => 4000], ['key' => $key])));
        $this->assertSame(2, FreeTeamPayment::query()->count());
        $this->assertSame(-6500_00, $this->freeAccountBalance($this->freeCash));
        $this->assertSame(500_00, Team::owedTo($this->tania));
        $this->assertSame(0, $this->freeBalance('2010', null, (string) $this->roni->party_id));

        // The oldest work first: what is left is of the last work.
        $this->assertSame(['earned' => 6000_00, 'paid' => 6000_00, 'owed' => 0], Team::figures($this->website));
        $this->assertSame(['earned' => 1000_00, 'paid' => 500_00, 'owed' => 500_00], Team::figures($this->support));
        $this->refused('nobody_paid', fn () => $this->paid([$t => 0]));
        $this->refused('has_balance', fn () => People::archive($this->tania, true));

        // Paid work does not go back before its money does, from any page.
        $earning = FreeTeamEarning::query()->where('person_id', $r)->sole();
        $this->refused('paid_first', fn () => Vouchers::reverse($earning->voucher, 'test reason', $this->freeUserId));
        $this->assertSame(2, Pays::undoAll($run, 'wrong account', $this->freeUserId));
        $this->assertSame(0, $this->freeAccountBalance($this->freeCash));
        $this->refused('undone', fn () => Pays::undoAll($run, 'wrong account', $this->freeUserId));
        Vouchers::reverse($earning->voucher->refresh(), 'test reason', $this->freeUserId);
        $this->assertFalse($earning->refresh()->load('voucher')->stands());
        $this->assertSame(0, Team::owedTo($this->roni));
        $sums = DB::table('ledger_lines')->where('business_id', $this->agency->getKey())->selectRaw('sum(debit) as d, sum(credit) as c')->first();
        $this->assertSame((int) $sums->d, (int) $sums->c);
        $this->assertStringNotContainsString('6,500', (string) AuditLog::query()->where('business_id', $this->agency->getKey())->get()->toJson(JSON_UNESCAPED_UNICODE));
    }

    public function test_a_payment_or_a_debt_of_another_page_counts(): void
    {
        $this->earned($this->roni, $this->website, ['amount' => 4000_00]);
        $expense = \App\Modules\Ledger\Support\SystemAccounts::ensure($this->agency, '5977');
        // A bill of another page: owed too, but not from here.
        \App\Modules\IncomeExpense\Support\CategoryVouchers::record($this->agency, 'expense', ['voucher_date' => '2026-12-21', 'party_id' => (string) $this->roni->party_id, 'lines' => [['account_id' => (string) $expense->getKey(), 'amount_paisa' => 700_00]], 'payments' => []], $this->freeUserId);
        $balance = Team::balances((string) $this->agency->getKey(), [$this->roni])[(string) $this->roni->getKey()];
        $this->assertSame([4000_00, 4700_00], [$balance['owed'], $balance['books']]);
        $this->refused('more_than_owed', fn () => $this->paid([(string) $this->roni->getKey() => 4700]));
    }

    public function test_the_kind_stays_once_work_is_written_and_a_mobile_is_one_person(): void
    {
        $data = ['name' => 'রনি ডিজাইন', 'mobile' => '+8801711223344'];
        $this->refused('already_here', fn () => $this->teamPerson('Other', ['mobile' => '+8801711223344']));
        $this->refused('mobile_taken', fn () => $this->teamPerson('Other', ['mobile' => '+8801711445577']));
        $this->assertSame((string) $this->shapla->getKey(), (string) People::add($this->agency, ['name' => 'x', 'kind' => 'member', 'mobile' => '+8801711445577'], $this->freeUserId, true)->party_id);
        $this->refused('login_used', fn () => $this->teamPerson('Third', ['membership_id' => (string) $this->freeMember->getKey()]));
        $this->assertSame('member', People::change($this->roni, ['kind' => 'member'] + $data)->kind);
        $this->earned($this->roni, $this->website, ['amount' => 100_00]);
        $this->assertSame(-100_00, $this->freeBalance('2020', null, (string) $this->roni->party_id));
        $this->refused('kind_fixed', fn () => People::change($this->roni, ['kind' => 'subcontractor'] + $data));
    }

    public function test_the_report_agrees_with_the_ledger(): void
    {
        $this->freeHours($this->support, 90, '2026-12-10', $this->freeMember, true);
        $this->earned($this->tania, $this->support, ['basis' => 'hours', 'hour' => 400_00]);
        $this->earned($this->roni, $this->website, ['amount' => 1500_00, 'day' => '2026-11-28']);
        $this->paid([(string) $this->tania->getKey() => 200]);
        $all = [(string) $this->support->getKey(), (string) $this->website->getKey()];

        foreach (TeamReport::BY as $by) {
            $rows = TeamReport::rows($this->agency, $all, '2026-07-01', '2026-12-31', $by);
            $this->assertCount(2, $rows);
            $this->assertSame($this->freeBalance('5976'), array_sum(array_column($rows, 'total')), $by);
            $by === 'project' || $this->assertSame(200_00, array_sum(array_column($rows, 'paid')));
            $by === 'month' || $this->assertSame(1900_00, array_sum(array_column($rows, 'owed')));
        }
    }
}
