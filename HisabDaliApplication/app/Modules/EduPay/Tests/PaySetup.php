<?php

namespace App\Modules\EduPay\Tests;

use App\Models\Account;
use App\Models\BusinessModule;
use App\Modules\EduBatches\Models\EduBatch;
use App\Modules\EduBatches\Models\EduTeacher;
use App\Modules\EduBatches\Tests\BatchSetup;
use App\Modules\EduDays\Models\EduSession;
use App\Modules\EduDays\Support\Sessions;
use App\Modules\EduPay\Models\EduPayPayment;
use App\Modules\EduPay\Models\EduPayRate;
use App\Modules\EduPay\Models\EduPaySlip;
use App\Modules\EduPay\Support\PayException;
use App\Modules\EduPay\Support\Pays;
use App\Modules\EduPay\Support\Rates;
use App\Modules\EduPay\Support\Reckon;
use App\Modules\EduPay\Support\Slips;
use App\Modules\Ledger\Support\Posting;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Vouchers\Support\VoucherException;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M74.04 The coaching centre of BatchSetup (Tuesday 12 January 2027, 11:00) with ৳50,000 in cash; lessons on Saturday, Monday and Wednesday from 2 January. Names and sums are invented. Added by hand (batch 44). */
trait PaySetup
{
    use BatchSetup {
        BatchSetup::setUp as setUpBatches;
    }

    protected string $cash;

    protected function setUp(): void
    {
        $this->setUpBatches();
        Posting::post($this->coaching, '2026-12-01', ['1010' => 50000_00, '3010' => -50000_00], ['type' => 'test', 'id' => (string) Str::uuid()], memo: 'start');
        $this->cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $this->coaching->getKey())->where('code', '1010')->value('id');
    }

    /** A rate in taka. */
    protected function rate(EduTeacher $t, int $taka, string $kind = 'lesson', ?EduBatch $batch = null, string $from = '2027-01-01'): EduPayRate
    {
        return Rates::save($this->coaching, null, ['teacher_id' => (string) $t->getKey(), 'kind' => $kind, 'group_id' => $batch?->group_id, 'amount_paisa' => $taka * 100, 'starts_on' => $from], $this->eduUserId());
    }

    /** A lesson was held. @param array<string, mixed> $more */
    protected function held(EduBatch $batch, string $day, array $more = []): EduSession
    {
        return Sessions::write($this->coaching, 'coaching', $more + ['group' => (string) $batch->group_id, 'day' => $day, 'from' => '17:00', 'state' => 'held', 'late' => true], $this->eduUserId());
    }

    /** @return array<string, mixed> one row of the month */
    protected function look(EduTeacher $t, string $month = '2027-01', ?string $until = null): array
    {
        return Reckon::of($this->coaching, $t, $month, $until);
    }

    /** What the page would send for him. @param array<string, mixed> $more */
    protected function write(EduTeacher $t, array $more = [], string $month = '2027-01', ?string $key = null, ?string $until = null): EduPaySlip
    {
        return Slips::write($this->coaching, $month, [(string) $t->getKey() => $more + ['seen' => $this->look($t, $month, $until)['seen']]], ['until' => $until, 'day' => max($month.'-01', min($month.'-28', Reckon::today())), 'key' => $key ?? (string) Str::uuid()], $this->eduUserId())->sole();
    }

    protected function give(EduTeacher $t, int $taka, ?string $key = null): EduPayPayment
    {
        return Pays::give($this->coaching, [(string) $t->getKey() => $taka * 100], ['account_id' => $this->cash, 'day' => Reckon::today(), 'key' => $key ?? (string) Str::uuid()], $this->eduUserId())->sole();
    }

    /** Debit less credit in taka. */
    protected function books(string $code, ?string $party = null, ?string $operation = null): int
    {
        return intdiv((int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->coaching->getKey())->where('a.code', $code)->when($party, fn ($q) => $q->where('l.party_id', $party))->when($operation, fn ($q) => $q->where('l.operation_id', $operation))->selectRaw('coalesce(sum(l.debit) - sum(l.credit), 0) as n')->value('n'), 100);
    }

    protected function no(Closure $do): ?string
    {
        try {
            $do();
        } catch (PayException $e) {
            $this->assertStringNotContainsString('.errors.', $e->userMessage());

            return $e->reason;
        } catch (VoucherException $e) {
            return $e->codeKey;
        }

        return null;
    }

    protected function hrOn(): void
    {
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $this->coaching->getKey(), 'module' => 'M79'], ['enabled' => true]);
        ModuleCatalog::flush();
        ModuleSwitch::flush();
        $this->coaching = $this->coaching->fresh();
        $this->openHouse('coaching');
    }

    /** @param array<string, mixed> $row @return list<string> "no_rate 2" */
    protected function openOf(array $row): array
    {
        return array_map(fn (array $o) => $o['why'].' '.$o['n'], $row['open']);
    }
}
