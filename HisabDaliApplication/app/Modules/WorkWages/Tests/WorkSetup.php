<?php

namespace App\Modules\WorkWages\Tests;

use App\Models\BusinessModule;
use App\Modules\FactoryGoods\Tests\FactorySetup;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\AttendanceWriter;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\WorkWages\Models\WorkEntry;
use App\Modules\WorkWages\Models\WorkWagePayment;
use App\Modules\WorkWages\Models\WorkWageRate;
use App\Modules\WorkWages\Support\Entries;
use App\Modules\WorkWages\Support\Pays;
use App\Modules\WorkWages\Support\People;
use App\Modules\WorkWages\Support\Rates;
use App\Modules\WorkWages\Support\Reckon;
use App\Modules\WorkWages\Support\WageBook;
use App\Modules\WorkWages\Support\WageException;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M70.03 The workshop of FactorySetup with HR, two workers (Karim, Rahim) who are there since 1 January 2027, ৳50,000 in cash and grain for buckets. Names invented. Added by hand (batch 42). */
trait WorkSetup
{
    use FactorySetup {
        setUp as private setUpFactory;
    }

    protected Party $karim;

    protected Party $rahim;

    protected string $by;

    protected string $cash;

    protected string $trade = 'factory';

    protected function setUp(): void
    {
        $this->setUpFactory();
        $this->hr(true);
        $this->by = (string) $this->user->id;
        $this->cash = (string) SalesBook::cashAccountId($this->business);
        Posting::post($this->business, '2027-01-01', ['1010' => 50000_00, '3010' => -50000_00], ['type' => 'test', 'id' => (string) Str::uuid()], memo: 'start');
        $this->stock('grain', 1000, 100000);
        $this->bom('bucket', '10', ['grain' => ['5', 'kg']]);
        [$this->karim, $this->rahim] = [People::add($this->business, ['name' => 'Karim'], $this->by), People::add($this->business, ['name' => 'Rahim'], $this->by)];
        DB::table('employees')->update(['joined_on' => '2027-01-01']);
    }

    protected function hr(bool $on): void
    {
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $this->business->id, 'module' => 'M79'], ['enabled' => $on]);
        $this->business = $this->business->fresh();
        $this->freshAccess();
    }

    /** ৳ for every $per pieces. @param array<string, mixed> $more item_id, step, party_id, basis, starts_on */
    protected function rate(int|float $taka, ?string $per = '1', array $more = []): WorkWageRate
    {
        return Rates::save($this->business, $this->trade, null, $more + ['item_id' => null, 'step' => null, 'party_id' => null, 'basis' => 'piece', 'per_qty' => $per, 'rate_paisa' => (int) round($taka * 100), 'starts_on' => '2027-01-01', 'note' => null], $this->by);
    }

    /** @param array<string, mixed> $more */
    protected function work(Party $who, array $more = []): WorkEntry
    {
        return Entries::write($this->business, $this->trade, $more + ['party_id' => (string) $who->id, 'day' => '2027-01-14', 'kind' => 'piece', 'qty' => '10'], $this->by);
    }

    /** @param array<string, string> $marks day => mark */
    protected function came(Party $who, array $marks): void
    {
        $id = (string) Employee::query()->withoutGlobalScope('business')->where('party_id', $who->id)->value('id');

        foreach ($marks as $day => $mark) {
            AttendanceWriter::sheet($this->business, $day, [$id => $mark], 'Written late', $this->by);
        }
    }

    /** @param list<Party> $people @param array<string, mixed> $hand add, add_words, less, less_words of the first @return Collection<int, \App\Modules\WorkWages\Models\WorkWageRun> */
    protected function reckon(array $people, array $hand = [], string $to = '2027-01-14', ?string $key = null): Collection
    {
        $plan = Reckon::plan($this->business, $this->trade, $to)['people'];
        $rows = [];

        foreach ($people as $i => $p) {
            $rows[(string) $p->getKey()] = ($i === 0 ? $hand : []) + ['seen' => $plan[(string) $p->getKey()]['sum'] ?? 0];
        }

        return Reckon::save($this->business, $this->trade, $to, $rows, $key ?? (string) Str::uuid(), $this->by);
    }

    protected function pay(Party $party, int $taka, bool $ahead = false, ?string $key = null): WorkWagePayment
    {
        return Pays::pay($this->business, $this->trade, [(string) $party->getKey() => $taka * 100], ['account_id' => $this->cash, 'day' => '2027-01-14', 'key' => $key ?? (string) Str::uuid(), 'ahead' => $ahead], $this->by)->first();
    }

    protected function owedTo(Party $party): int
    {
        return WageBook::owedTo((string) $this->business->getKey(), $this->trade, (string) $party->getKey());
    }

    protected function refuses(string $reason, Closure $do): void
    {
        try {
            $do();
        } catch (WageException $e) {
            $this->assertStringNotContainsString('.errors.', $e->userMessage());
            $this->assertSame($reason, $e->reason);

            return;
        } catch (VoucherException $e) {
            $this->assertSame($reason, $e->codeKey);

            return;
        }

        $this->fail('Nothing was refused: '.$reason);
    }

    /** What was reckoned = 5140 of the vouchers = what 2020 and 2010 say together with what was given. */
    protected function booksAgree(): void
    {
        $runs = (int) DB::table('work_wage_runs')->whereNull('undone_at')->sum('total_paisa');
        $lines = (int) DB::table('work_wage_lines')->where('stands', true)->sum('amount_paisa');
        $sum = fn (array $codes, string $like) => (int) DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('vouchers as v', 'v.id', '=', 'e.voucher_id')->join('accounts as a', 'a.id', '=', 'l.account_id')->whereIn('a.code', $codes)->where('v.voucher_type', 'like', $like)->selectRaw('coalesce(sum(l.debit - l.credit), 0) as n')->value('n');
        $this->assertSame($runs, $lines);
        $this->assertSame($runs, $sum(['5140'], '%\_wage'));
        $this->assertSame($runs, -$sum(['2020', '2010'], '%\_wage'));
        $paid = (int) DB::table('work_wage_payments as p')->join('vouchers as v', 'v.id', '=', 'p.voucher_id')->where('v.status', 'posted')->sum('p.amount_paisa');
        $this->assertSame($paid, $sum(['2020', '2010'], '%\_wage\_pay'));
        $this->assertSame(0, (int) DB::table('ledger_lines')->selectRaw('sum(debit - credit) as n')->value('n'));
    }
}
