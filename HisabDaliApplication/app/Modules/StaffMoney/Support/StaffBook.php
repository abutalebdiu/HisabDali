<?php

namespace App\Modules\StaffMoney\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\JournalEntry;
use App\Modules\Hr\Models\Employee;
use App\Modules\Labour\Support\WageBook;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M79.09 Reading what an employee is owed (2020 Wages payable) and has out
 * as an advance (1110), always from the lines of the ledger, so it is one
 * figure with the wages of the farm (M07) and never another than the books.
 * Added by hand (batch 19).
 */
final class StaffBook
{
    /** Owed per party in paisa; negative = paid too much. @param list<string>|null $partyIds @return array<string, int> */
    public static function owed(string $businessId, ?array $partyIds, ?string $asOf = null): array
    {
        return self::sums($businessId, 'owed', $partyIds, $asOf);
    }

    /** Out as an advance per party in paisa. @param list<string>|null $partyIds @return array<string, int> */
    public static function out(string $businessId, ?array $partyIds, ?string $asOf = null): array
    {
        return array_map(fn (int $v) => -$v, self::sums($businessId, 'advance', $partyIds, $asOf));
    }

    public static function owedTo(Employee $employee): int
    {
        return self::owed((string) $employee->business_id, [(string) $employee->party_id])[(string) $employee->party_id] ?? 0;
    }

    public static function outOf(Employee $employee): int
    {
        return self::out((string) $employee->business_id, [(string) $employee->party_id])[(string) $employee->party_id] ?? 0;
    }

    /**
     * Everybody of the business with what they are owed and have out; those
     * who left only while something is open.
     *
     * @return Collection<int, array{employee: Employee, owed: int, out: int}>
     */
    public static function everybody(Business $business, ?string $sectionId = null): Collection
    {
        $people = Employee::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))->with(['party', 'post', 'section'])->get();
        $parties = $people->map(fn (Employee $e) => (string) $e->party_id)->all();
        $owed = self::owed((string) $business->getKey(), $parties);
        $out = self::out((string) $business->getKey(), $parties);

        return $people->map(fn (Employee $e) => ['employee' => $e, 'owed' => $owed[(string) $e->party_id] ?? 0, 'out' => $out[(string) $e->party_id] ?? 0])
            ->filter(fn (array $r) => ! $r['employee']->isLeft() || $r['owed'] !== 0 || $r['out'] !== 0)
            ->sortBy(fn (array $r) => $r['employee']->displayName())->values();
    }

    /**
     * One row for each entry of the ledger that touches the employee: earned
     * (Cr 2020), paid (Dr 2020), advance given (Dr 1110) and come back
     * (Cr 1110), with what stands after it.
     *
     * @return array{opening: array{owed: int, out: int}, rows: list<array{date: \Carbon\CarbonInterface, what: string, undo: bool, earned: int, paid: int, given: int, back: int, owed: int, out: int, source_type: string, source_id: string}>, closing: array{owed: int, out: int}, sums: array{earned: int, paid: int, given: int, back: int}}
     */
    public static function statement(Employee $employee, string $from, string $to): array
    {
        [$owedAccount, $advanceAccount] = [self::account((string) $employee->business_id, 'owed'), self::account((string) $employee->business_id, 'advance')];
        $before = \Illuminate\Support\Carbon::parse($from)->subDay()->toDateString();
        $party = (string) $employee->party_id;
        $owed = self::owed((string) $employee->business_id, [$party], $before)[$party] ?? 0;
        $out = self::out((string) $employee->business_id, [$party], $before)[$party] ?? 0;
        $opening = ['owed' => $owed, 'out' => $out];
        $sums = ['earned' => 0, 'paid' => 0, 'given' => 0, 'back' => 0];
        $rows = [];

        $entries = DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')
            ->where('l.business_id', $employee->business_id)->where('l.party_id', $party)->whereIn('l.account_id', array_filter([$owedAccount, $advanceAccount]))->whereBetween('l.entry_date', [$from, $to])
            ->groupBy('e.id', 'e.entry_date', 'e.posted_at', 'e.description', 'e.posting_rule', 'e.entry_kind', 'e.source_type', 'e.source_id')
            ->orderBy('e.entry_date')->orderBy('e.posted_at')->orderBy('e.id')
            ->selectRaw('e.id, e.entry_date, e.posted_at, e.description, e.posting_rule, e.entry_kind, e.source_type, e.source_id,
                coalesce(sum(l.credit) filter (where l.account_id = ?), 0) as earned, coalesce(sum(l.debit) filter (where l.account_id = ?), 0) as paid,
                coalesce(sum(l.debit) filter (where l.account_id = ?), 0) as given, coalesce(sum(l.credit) filter (where l.account_id = ?), 0) as back', [$owedAccount, $owedAccount, $advanceAccount, $advanceAccount])->get();

        // Batch 26 (M79.10): what of a salary went to tax and the provident fund is not in "earned" here; the line says so.
        $kept = DB::table('pay_lines')->where('employee_id', $employee->getKey())->where('kept_paisa', '>', 0)->whereIn('pay_run_id', $entries->where('posting_rule', 'payroll.v1')->pluck('source_id')->all())->pluck('kept_paisa', 'pay_run_id');

        foreach ($entries as $e) {
            $row = ['earned' => (int) $e->earned, 'paid' => (int) $e->paid, 'given' => (int) $e->given, 'back' => (int) $e->back];
            $undo = $e->entry_kind === JournalEntry::REVERSAL;

            // An entry taken back is the same column with a minus, not money the other way.
            if ($undo) {
                $row = ['earned' => -$row['paid'], 'paid' => -$row['earned'], 'given' => -$row['back'], 'back' => -$row['given']];
            }

            $owed += $row['earned'] - $row['paid'];
            $out += $row['given'] - $row['back'];

            foreach ($row as $key => $paisa) {
                $sums[$key] += $paisa;
            }

            $rows[] = ['date' => \Illuminate\Support\Carbon::parse($e->entry_date), 'what' => self::what((string) $e->posting_rule, (string) $e->description, (string) $e->source_id).(isset($kept[$e->source_id]) ? ' '.__('staff_money.kept', ['amount' => \App\Modules\Ledger\Support\Money::show((int) $kept[$e->source_id])]) : ''), 'undo' => $undo] + $row
                + ['owed' => $owed, 'out' => $out, 'source_type' => (string) $e->source_type, 'source_id' => (string) $e->source_id];
        }

        return ['opening' => $opening, 'rows' => $rows, 'closing' => ['owed' => $owed, 'out' => $out], 'sums' => $sums];
    }

    /** What an entry was, in the language of the page; the memo of the ledger when it is not one of ours. */
    private static function what(string $rule, string $memo, string $sourceId): string
    {
        // A salary sheet or bonus says its own name.
        if (in_array($rule, ['payroll.v1', 'bonus.v1'], true)) {
            return \App\Modules\Payroll\Support\PayRuns::label($sourceId) ?: $memo;
        }

        $key = 'staff_money.rules.'.str_replace('.', '_', $rule);
        $number = preg_match('/\b((?:[SE][AP]|FS)-\d+)\b/', $memo, $m) ? ' '.\App\Support\Display::digits($m[1]) : '';

        return \Illuminate\Support\Facades\Lang::has($key) ? __($key).$number : $memo;
    }

    public static function account(string $businessId, string $which): ?string
    {
        return WageBook::accountId($businessId, (string) StaffMoneySettings::get('accounts.'.$which));
    }

    /** Accounts money can go out of or come into: id => label. @return array<string, string> */
    public static function moneyAccounts(): array
    {
        return WageBook::paymentAccounts();
    }

    public static function isMoneyAccount(string $businessId, string $accountId): bool
    {
        return Account::query()->withoutGlobalScope('business')->where('business_id', $businessId)->whereKey($accountId)->pickable()->where('is_payment_account', true)->whereIn('subtype', ['cash', 'bank', 'mobile_wallet'])->exists();
    }

    /** Credit less debit per party. @param list<string>|null $partyIds @return array<string, int> */
    private static function sums(string $businessId, string $which, ?array $partyIds, ?string $asOf): array
    {
        $account = self::account($businessId, $which);

        if ($account === null || $partyIds === []) {
            return [];
        }

        return DB::table('ledger_lines')->where('business_id', $businessId)->where('account_id', $account)->whereNotNull('party_id')->when($partyIds !== null, fn ($q) => $q->whereIn('party_id', $partyIds))
            ->when($asOf, fn ($q) => $q->where('entry_date', '<=', $asOf))->groupBy('party_id')->selectRaw('party_id, coalesce(sum(credit), 0) - coalesce(sum(debit), 0) as net')->pluck('net', 'party_id')->map(fn ($v) => (int) $v)->all();
    }
}
