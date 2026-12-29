<?php

namespace App\Modules\WorkWages\Tests;

use App\Modules\BrickDadons\Tests\DadonSetup;
use App\Modules\WorkWages\Models\WorkEntry;
use App\Modules\WorkWages\Models\WorkWageRun;
use App\Modules\WorkWages\Support\Entries;
use App\Modules\WorkWages\Support\Pays;
use App\Modules\WorkWages\Support\People;
use App\Modules\WorkWages\Support\Rates;
use App\Modules\WorkWages\Support\Reckon;
use App\Modules\WorkWages\Support\Trades;
use App\Modules\WorkWages\Support\WageBook;
use App\Modules\WorkWages\Support\WageException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M72.03 Wages of a brick kiln without HR: a sardar is a supplier (2010), a worker needs HR. Added by hand (batch 42). */
class WorkWageKilnTest extends TestCase
{
    use DadonSetup;
    use RefreshDatabase;

    private const BASE = '/panel/brick_wages';

    public function test_a_sardar_is_rated_reckoned_and_paid_without_hr(): void
    {
        $kalam = (string) $this->kalam->party_id;
        $season = (string) $this->season->operation_id;
        foreach (['', '/work', '/attendance', '/reckon', '/pay', '/rates', '/rates/create', '/report'] as $page) {
            $this->get(self::BASE.$page)->assertOk();
        }
        $this->post(self::BASE.'/rates', ['party_id' => $kalam, 'step' => 'raw', 'basis' => 'piece', 'per_qty' => '১০০০', 'rate' => '৯৫০.৫০', 'starts_on' => '2026-11-01'])->assertSessionHasNoErrors();
        $e = Entries::write($this->business, Trades::BRICK, ['party_id' => $kalam, 'contract' => true, 'day' => '2027-01-10', 'kind' => 'piece', 'step' => 'raw', 'qty' => 12500, 'operation_id' => $season], $this->by);
        $this->assertSame(11881_25, $e->amount_paisa);
        $this->post(self::BASE.'/work', ['form_key' => (string) Str::uuid(), 'party_id' => $kalam, 'work_day' => '2027-01-11', 'kind' => 'job', 'step' => 'fire', 'sum' => '5000', 'operation_id' => $season])->assertSessionHasNoErrors();
        $this->assertTrue(WorkEntry::query()->withoutGlobalScope('business')->where('kind', 'job')->sole()->contract);
        $this->assertSame(['reckoned' => 0, 'open' => 16881_25, 'unrated' => 0], Entries::byOperation($this->business, [$season])[$season]);
        // As one of the staff the same person is refused, and so is a worker without HR.
        foreach (['hr_off' => false] as $reason => $contract) {
            try {
                Entries::write($this->business, Trades::BRICK, ['party_id' => $kalam, 'contract' => $contract, 'day' => '2027-01-10', 'kind' => 'piece', 'qty' => 5], $this->by);
                $this->fail('Nothing was refused');
            } catch (WageException $x) {
                $this->assertSame($reason, $x->reason);
            }
        }

        $this->get(self::BASE.'/reckon')->assertOk()->assertSee('rows['.$kalam.'][on]', false);
        $this->post(self::BASE.'/reckon', ['to' => '2027-01-14', 'form_key' => (string) Str::uuid(), 'rows' => [$kalam => ['on' => 1, 'seen' => 16881_25]]])->assertSessionHasNoErrors();
        $run = WorkWageRun::query()->withoutGlobalScope('business')->sole();
        $this->assertTrue($run->contract);
        $of = fn (string $code) => (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.code', $code)->selectRaw('coalesce(sum(l.debit - l.credit), 0) as n')->value('n');
        $this->assertSame([16881_25, -16881_25, 0], [$of('5140'), $of('2010'), $of('2020')]);
        $this->assertSame(16881_25, Entries::byOperation($this->business, [$season])[$season]['reckoned']);
        $this->assertSame(16881_25, WageBook::owedTo((string) $this->business->id, Trades::BRICK, $kalam));

        // Paid with money for food ahead, without HR.
        $this->post(self::BASE.'/pay', ['account_id' => $this->cash, 'day' => '2027-01-14', 'form_key' => (string) Str::uuid(), 'ahead' => 1, 'pay' => [$kalam => ['on' => 1, 'amount' => '20000']]])->assertSessionHasNoErrors();
        $this->assertSame(-3118_75, WageBook::owedTo((string) $this->business->id, Trades::BRICK, $kalam));
        // One who never worked here gets the same with the word of the caller only.
        $paid = Pays::pay($this->business, Trades::BRICK, [(string) $this->jobbar->party_id => 500_00], ['account_id' => $this->cash, 'day' => '2027-01-14', 'key' => (string) Str::uuid(), 'ahead' => true, 'contract' => true], $this->by);
        $this->assertTrue($paid->first()->contract && People::isContract($this->business, Trades::BRICK, (string) $this->jobbar->party_id));
        foreach (['', '/people/'.$kalam, '/runs/'.$run->id, '/runs/'.$run->id.'/slip', '/report?by=step', '/work'] as $page) {
            $this->get(self::BASE.$page)->assertOk()->assertDontSee('01711000042')->assertDontSee('1711000042');
        }
        $this->withSession(['locale' => 'en'])->get(self::BASE.'/report?by=step')->assertOk()->assertSee('Making raw bricks')->assertSee('12,500');
        Reckon::undo($run, 'Written wrongly', $this->by);
        $this->assertSame([-20500_00 * -1, 0], [$of('2010'), $of('5140')]);
    }

    public function test_with_hr_a_worker_and_a_sardar_stand_on_their_own_accounts(): void
    {
        $this->hr(true);
        $worker = (string) People::add($this->business, ['name' => 'Selim'], $this->by)->id;
        Rates::put($this->business, Trades::BRICK, ['basis' => 'piece', 'step' => 'unload', 'per_qty' => '1000', 'rate_paisa' => 300_00, 'starts_on' => '2026-11-01'], $this->by);

        foreach ([[$worker, false], [(string) $this->jobbar->party_id, true]] as [$who, $contract]) {
            Entries::write($this->business, Trades::BRICK, ['party_id' => $who, 'contract' => $contract, 'day' => '2027-01-12', 'kind' => 'piece', 'step' => 'unload', 'qty' => '2000', 'operation_id' => (string) $this->season->operation_id], $this->by);
        }

        $rows = array_map(fn (array $p) => ['seen' => $p['sum']], Reckon::plan($this->business, Trades::BRICK, '2027-01-14')['people']);
        $this->assertCount(2, $rows);
        Reckon::save($this->business, Trades::BRICK, '2027-01-14', $rows, (string) Str::uuid(), $this->by);
        $of = fn (string $code) => (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.code', $code)->selectRaw('coalesce(sum(l.credit - l.debit), 0) as n')->value('n');
        $this->assertSame([600_00, 600_00, -1200_00], [$of('2010'), $of('2020'), $of('5140')]);

        try {
            Entries::write($this->business, Trades::BRICK, ['party_id' => $worker, 'contract' => true, 'day' => '2027-01-12', 'kind' => 'job', 'amount_paisa' => 5_00], $this->by);
            $this->fail('Nothing was refused');
        } catch (WageException $x) {
            $this->assertSame('two_ways', $x->reason);
        }
    }
}
