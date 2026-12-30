<?php

namespace App\Modules\Labour\Support;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use Illuminate\Support\Facades\DB;

/**
 * What the business owes each worker, read from the ledger (SRS
 * BR-M07.01-05, FR-M07.01-06): Σ credit − Σ debit of the worker's lines on
 * 2020 Wages payable. Positive is "বাকি" (the farm owes the worker),
 * negative is "অগ্রিম" (the worker was paid more than the wages).
 *
 * Stand-in: the SRS reads this from party_balances, a read model kept by
 * the posting service (FR-M07.01-10). That table is not built yet, so the
 * lines are summed here; the figure is the same. net() is what is left when
 * the advance on 1110 (M07.03, WageMoney) is set against it (batch 50).
 */
class WageBook
{
    /** Account id of a code for a business, or null when its chart has no such account. */
    public static function accountId(string $businessId, string $code): ?string
    {
        return Account::withoutGlobalScope('business')->where('business_id', $businessId)->where('code', $code)->value('id');
    }

    /**
     * Owed per worker in paisa: party id => amount (positive বাকি, negative অগ্রিম).
     * With $partyIds null, every party with a 2020 line.
     *
     * @param  list<string>|null  $partyIds
     * @return array<string, int>
     */
    public static function owed(string $businessId, ?array $partyIds = null, ?string $asOf = null): array
    {
        $accountId = self::accountId($businessId, LabourSettings::account('wages_payable'));

        if ($accountId === null || $partyIds === []) {
            return [];
        }

        return JournalLine::withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->where('account_id', $accountId)
            ->whereNotNull('party_id')
            ->when($partyIds !== null, fn ($q) => $q->whereIn('party_id', $partyIds))
            ->when($asOf, fn ($q) => $q->where('entry_date', '<=', $asOf))
            ->groupBy('party_id')
            ->select('party_id', DB::raw('COALESCE(SUM(credit), 0) - COALESCE(SUM(debit), 0) AS owed'))
            ->pluck('owed', 'party_id')
            ->map(fn ($v) => (int) $v)
            ->all();
    }

    /**
     * As owed(), for a page: who may not see salaries (M79, batch 19) sees of
     * a worker who is an employee too only what the farm owes him, never the
     * salary or advances that stand on the same account.
     *
     * @param  list<string>|null  $partyIds
     * @return array<string, int>
     */
    public static function shown(string $businessId, ?array $partyIds = null): array
    {
        $all = self::owed($businessId, $partyIds);

        // Batch 30: with the pay of a team (M47) or a mosque (M48), as far as the reader may not see it.
        $kept = \App\Modules\Payroll\Support\SalaryVeil::rules();

        if ($kept === [] || $all === []) {
            return $all;
        }

        $farm = DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->where('l.business_id', $businessId)
            ->where('l.account_id', self::accountId($businessId, LabourSettings::account('wages_payable')))->whereIn('l.party_id', array_keys($all))
            ->whereNotIn('e.posting_rule', $kept)->groupBy('l.party_id')
            ->selectRaw('l.party_id, COALESCE(SUM(l.credit), 0) - COALESCE(SUM(l.debit), 0) AS owed')->pluck('owed', 'party_id');
        $paid = DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->where('l.business_id', $businessId)->whereIn('l.party_id', array_keys($all))
            ->whereIn('e.posting_rule', $kept)->distinct()->pluck('l.party_id')->flip();

        return array_map(fn (string $id) => isset($paid[$id]) ? max(0, min((int) ($farm[$id] ?? 0), $all[$id])) : $all[$id], array_combine(array_keys($all), array_map(strval(...), array_keys($all))));
    }

    /**
     * shown() less what each has out as an advance (FR-M07.03-14): positive
     * is "বাকি", negative is "অগ্রিম". Added by hand (batch 50).
     *
     * @param  list<string>|null  $partyIds
     * @return array<string, int>
     */
    public static function net(string $businessId, ?array $partyIds = null): array
    {
        $net = self::shown($businessId, $partyIds);

        foreach (WageMoney::out($businessId, $partyIds) as $id => $out) {
            $net[$id] = ($net[$id] ?? 0) - $out;
        }

        return $net;
    }

    /** Owed to one worker in paisa. */
    public static function owedTo(string $businessId, string $partyId, ?string $asOf = null): int
    {
        return self::owed($businessId, [$partyId], $asOf)[$partyId] ?? 0;
    }

    /**
     * The worker's wage bills, payments and their reversals in date order,
     * with the amount owed after each (FR-M07.02-13, the 2020 statement of
     * the SRS API). Newest first for the page.
     *
     * @return list<array{date: \Carbon\CarbonInterface, kind: string, memo: ?string, bill: int, paid: int, owed: int, reversal: bool, source_type: string, source_id: string}>
     */
    public static function statement(string $businessId, string $partyId, int $limit = 100): array
    {
        $accountId = self::accountId($businessId, LabourSettings::account('wages_payable'));

        if ($accountId === null) {
            return [];
        }

        $lines = JournalLine::withoutGlobalScope('business')
            ->where('ledger_lines.business_id', $businessId)
            ->where('ledger_lines.account_id', $accountId)
            ->where('ledger_lines.party_id', $partyId)
            ->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.entry_id')
            // Batch 19 (M79): salary lines only for who may see salaries.
            ->when(($kept = \App\Modules\Payroll\Support\SalaryVeil::rules()) !== [], fn ($q) => $q->whereNotIn('ledger_entries.posting_rule', $kept))
            ->orderBy('ledger_lines.entry_date')->orderBy('ledger_entries.posted_at')->orderBy('ledger_lines.line_no')
            ->get(['ledger_lines.entry_date', 'ledger_lines.debit', 'ledger_lines.credit', 'ledger_entries.entry_kind', 'ledger_entries.description', 'ledger_entries.source_type', 'ledger_entries.source_id']);

        $owed = 0;
        $rows = [];

        foreach ($lines as $line) {
            $owed += (int) $line->credit - (int) $line->debit;
            $rows[] = [
                'date' => $line->entry_date,
                'kind' => (int) $line->credit > 0 ? 'bill' : 'payment',
                'memo' => $line->description,
                'bill' => (int) $line->credit,
                'paid' => (int) $line->debit,
                'owed' => $owed,
                'reversal' => $line->entry_kind === JournalEntry::REVERSAL,
                'source_type' => (string) $line->source_type,
                'source_id' => (string) $line->source_id,
            ];
        }

        return array_slice(array_reverse($rows), 0, $limit);
    }

    /**
     * Payment accounts a wage can be paid from (cash, bank, mobile wallet;
     * M07.02 field account_id): id => "1010 নগদ টাকা".
     *
     * @return array<string, string>
     */
    public static function paymentAccounts(): array
    {
        return Account::query()->pickable()
            ->where('is_payment_account', true)
            ->whereIn('subtype', ['cash', 'bank', 'mobile_wallet'])
            ->orderBy('code')->get()
            ->mapWithKeys(fn (Account $a) => [(string) $a->id => $a->optionLabel()])
            ->all();
    }

    /** The default payment account (1010 Cash) of the open business, or the first one. */
    public static function defaultPaymentAccount(array $options): ?string
    {
        $cash = Account::query()->where('code', LabourSettings::account('default_payment'))->value('id');

        return $cash && isset($options[$cash]) ? (string) $cash : (array_key_first($options) !== null ? (string) array_key_first($options) : null);
    }
}
