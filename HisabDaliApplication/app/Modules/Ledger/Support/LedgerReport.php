<?php

namespace App\Modules\Ledger\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\JournalLine;
use App\Modules\AirTickets\Support\TicketVeil;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * M13.01 Read views of the books: balances, account statement and trial
 * balance (SRS R1 Part 2b M13.01). Every figure is summed from
 * ledger_lines; nothing is stored (FR-M13.01-02). Amounts are paisa.
 */
class LedgerReport
{
    /** Today in Dhaka, Y-m-d. */
    public static function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }

    /** A Y-m-d date typed in a query string, from 2000 up to today, or the fallback. */
    public static function pickDate(mixed $value, string $fallback): string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return $fallback;
        }

        try {
            $date = Carbon::createFromFormat('!Y-m-d', $value)->toDateString();
        } catch (\Throwable) {
            return $fallback;
        }

        return $date === $value && $date >= '2000-01-01' && $date <= self::today() ? $date : $fallback;
    }

    /** First day of the fiscal year that holds $date (FR-M13.01-09): July to June unless the business has another first month (M13.20). */
    public static function fiscalYearStart(?string $date = null, ?Business $business = null): string
    {
        return \App\Modules\YearClose\Support\FiscalYear::start($date ?? self::today(), $business);
    }

    /**
     * Σ debit and Σ credit per account up to a date, in one grouped query.
     *
     * @return array<string, array{debit: int, credit: int}>
     */
    public static function sums(Business|string $business, ?string $asOf = null): array
    {
        $rows = JournalLine::withoutGlobalScope('business')
            ->where('business_id', $business instanceof Business ? $business->getKey() : $business)
            ->when($asOf, fn ($q) => $q->where('entry_date', '<=', $asOf))
            ->groupBy('account_id')
            ->selectRaw('account_id, COALESCE(SUM(debit), 0) AS d, COALESCE(SUM(credit), 0) AS c')
            ->get();

        $out = [];

        foreach ($rows as $row) {
            $out[$row->account_id] = ['debit' => (int) $row->d, 'credit' => (int) $row->c];
        }

        return $out;
    }

    /** Balance of an account from its sums, in its normal direction (BR-M13.01-01). */
    public static function balanceFrom(Account $account, array $sums): int
    {
        $s = $sums[$account->id] ?? ['debit' => 0, 'credit' => 0];

        return $account->isDebitNormal() ? $s['debit'] - $s['credit'] : $s['credit'] - $s['debit'];
    }

    /**
     * Trial balance as of a date (FR-M13.01-05): every account with a
     * non-zero balance, its debit or credit balance, the totals and
     * whether they agree. A difference is logged for the platform admins
     * (stand-in for NTF-10) and written to the audit log without amounts.
     *
     * @return array{rows: list<array{account: Account, debit: int, credit: int}>, total_debit: int, total_credit: int, balanced: bool}
     */
    public static function trialBalance(Business $business, string $asOf): array
    {
        $sums = self::sums($business, $asOf);
        $accounts = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->whereIn('id', array_keys($sums))->orderBy('code')->get();

        $rows = [];
        $totalDebit = 0;
        $totalCredit = 0;

        foreach ($accounts as $account) {
            $net = $sums[$account->id]['debit'] - $sums[$account->id]['credit'];

            if ($net === 0) {
                continue;
            }

            $debit = max($net, 0);
            $credit = max(-$net, 0);
            $rows[] = ['account' => $account, 'debit' => $debit, 'credit' => $credit];
            $totalDebit += $debit;
            $totalCredit += $credit;
        }

        $balanced = $totalDebit === $totalCredit;

        if (! $balanced) {
            Log::error('Trial balance does not balance (NTF-10 posting_error)', ['business_id' => $business->getKey(), 'as_of' => $asOf]);
            \App\Support\Audit\Audit::record('core.ledger.trial_balance.unbalanced', $business, meta: ['as_of' => $asOf], business: $business, actorType: 'system');
        }

        return ['rows' => $rows, 'total_debit' => $totalDebit, 'total_credit' => $totalCredit, 'balanced' => $balanced];
    }

    /**
     * Account statement (FR-M13.01-04, BR-M13.01-09): opening balance
     * before $from, the lines from $from to $to ordered by date, posting
     * time and line number with a running balance, and the closing balance.
     * Paged by config hisabdali.ledger.statement_per_page.
     *
     * @return array{opening: ?int, closing: ?int, money_in: ?int, money_out: ?int, lines: LengthAwarePaginator, hidden: bool} hidden = some lines are shown without their sum; a null sum is not to be seen by this reader
     */
    public static function statement(Account $account, string $from, string $to, int $page = 1): array
    {
        $sign = $account->isDebitNormal() ? 1 : -1;
        $base = fn () => JournalLine::withoutGlobalScope('business')
            ->where('ledger_lines.business_id', $account->business_id)
            ->where('ledger_lines.account_id', $account->id);

        $before = $base()->where('ledger_lines.entry_date', '<', $from)
            ->selectRaw('COALESCE(SUM(debit), 0) AS d, COALESCE(SUM(credit), 0) AS c')->first();
        $opening = $sign * ((int) $before->d - (int) $before->c);

        $inRange = fn () => $base()->whereBetween('ledger_lines.entry_date', [$from, $to]);

        $period = $inRange()->selectRaw('COALESCE(SUM(debit), 0) AS d, COALESCE(SUM(credit), 0) AS c')->first();
        $moneyIn = (int) $period->d;
        $moneyOut = (int) $period->c;

        $perPage = (int) LedgerSettings::get('statement_per_page');
        $ordered = fn () => $inRange()
            ->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.entry_id')
            ->orderBy('ledger_lines.entry_date')->orderBy('ledger_entries.posted_at')->orderBy('ledger_entries.id')->orderBy('ledger_lines.line_no');

        $paginator = $ordered()->select('ledger_lines.*')
            ->with(['entry', 'party'])
            ->paginate($perPage, ['*'], 'page', $page);

        // Running balance carried from the lines on earlier pages.
        $offset = ($paginator->currentPage() - 1) * $perPage;
        $carried = $opening;

        if ($offset > 0) {
            $earlier = $ordered()->limit($offset)->get(['ledger_lines.debit', 'ledger_lines.credit']);
            $carried += $sign * ((int) $earlier->sum('debit') - (int) $earlier->sum('credit'));
        }

        // Batch 28 (M44.04): what tickets cost only for who may see it; a balance after each line would tell it too, so none is given then.
        $code = (string) $account->code;
        $hidden = in_array($code, TicketVeil::ACCOUNTS, true) && TicketVeil::isOn()
            && $inRange()->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.entry_id')->whereIn('ledger_entries.posting_rule', TicketVeil::RULES)->exists();

        $paginator->getCollection()->transform(function (JournalLine $line) use (&$carried, $sign, $hidden, $code) {
            $carried += $sign * ($line->debit - $line->credit);
            $line->setAttribute('running_balance', $hidden ? null : $carried);
            $hidden && TicketVeil::line($line, $line->entry?->posting_rule, $code);

            // Batch 51: nor the name of a site or project of somebody else.
            $line->setAttribute('description', \App\Modules\Operations\Support\OthersWork::clean($line->description));
            $line->entry?->setAttribute('description', \App\Modules\Operations\Support\OthersWork::clean($line->entry->description));

            // Batch 19 (M79.05): whose salary it is only for who may see salaries.
            return \App\Modules\Payroll\Support\SalaryVeil::line($line, $line->entry?->posting_rule);
        });

        // Batch 30 (M44.04): a sum that is of one ticket alone would tell its buying price too: null, "not to be seen" on the page.
        $veiled = in_array($code, TicketVeil::ACCOUNTS, true) && TicketVeil::isOn();
        $lone = fn (?string $first, string $last): bool => $veiled && TicketVeil::lone((string) $account->business_id, $first, $last);
        $one = $lone($from, $to);

        return [
            'opening' => $lone(null, Carbon::parse($from)->subDay()->toDateString()) ? null : $opening,
            'closing' => $one || $lone(null, $to) ? null : $opening + $sign * ($moneyIn - $moneyOut),
            'money_in' => $one ? null : $moneyIn,
            'money_out' => $one ? null : $moneyOut,
            'lines' => $paginator,
            'hidden' => $hidden,
        ];
    }

    /**
     * The chart grouped the farmer way with balances (PG-A71).
     *
     * @return array<string, Collection<int, Account>> group => accounts, each with "balance" set
     */
    public static function grouped(Business $business, ?string $asOf, bool $archived = false): array
    {
        $sums = self::sums($business, $asOf);
        $accounts = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where('status', $archived ? Account::ARCHIVED : Account::ACTIVE)
            ->orderBy('code')->get();

        $groups = array_fill_keys(array_keys(Account::GROUPS), collect());

        foreach ($accounts as $account) {
            $account->setAttribute('balance', self::balanceFrom($account, $sums));
            $groups[$account->group()]->push($account);
        }

        return array_filter($groups, fn (Collection $c) => $c->isNotEmpty());
    }
}
