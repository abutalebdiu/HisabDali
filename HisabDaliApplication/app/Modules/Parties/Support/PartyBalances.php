<?php

namespace App\Modules\Parties\Support;

use Illuminate\Support\Facades\DB;

/**
 * What a party owes or is owed on given accounts, from the posted ledger
 * (Σ debit − Σ credit over the party's lines). The SRS reads this from
 * the read model party_balances (M13.11), which is not built; the sum is
 * the same figure. A reversed voucher and its reversal both stay in the
 * ledger and cancel out. Positive = পাবো (they owe the business).
 */
final class PartyBalances
{
    /** Balance in paisa on these account codes. */
    public static function onCodes(string $businessId, string $partyId, array $codes): int
    {
        return array_sum(self::byCode($businessId, $partyId, $codes));
    }

    /**
     * Balance per account code, only codes with lines.
     *
     * @param  list<string>  $codes
     * @return array<string, int>
     */
    public static function byCode(string $businessId, string $partyId, array $codes): array
    {
        if ($codes === []) {
            return [];
        }

        return DB::table('ledger_lines')
            ->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')
            ->where('ledger_lines.business_id', $businessId)
            ->where('ledger_lines.party_id', $partyId)
            ->whereIn('accounts.code', array_map('strval', $codes))
            ->groupBy('accounts.code')
            ->selectRaw('accounts.code AS code, COALESCE(SUM(ledger_lines.debit), 0) - COALESCE(SUM(ledger_lines.credit), 0) AS net')
            ->pluck('net', 'code')
            ->map(fn ($v) => (int) $v)
            ->all();
    }

    /** A customer's due on 1100 (positive বাকি, negative অগ্রিম). */
    public static function receivable(string $businessId, string $partyId): int
    {
        return self::onCodes($businessId, $partyId, [(string) PartiesSettings::get('credit.account')]);
    }

    /**
     * Dues on 1100 for many parties at once: party id => paisa.
     *
     * @param  list<string>  $partyIds
     * @return array<string, int>
     */
    public static function receivables(string $businessId, array $partyIds): array
    {
        if ($partyIds === []) {
            return [];
        }

        return DB::table('ledger_lines')
            ->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')
            ->where('ledger_lines.business_id', $businessId)
            ->whereIn('ledger_lines.party_id', $partyIds)
            ->where('accounts.code', (string) PartiesSettings::get('credit.account'))
            ->groupBy('ledger_lines.party_id')
            ->selectRaw('ledger_lines.party_id AS party_id, COALESCE(SUM(ledger_lines.debit), 0) - COALESCE(SUM(ledger_lines.credit), 0) AS net')
            ->pluck('net', 'party_id')
            ->map(fn ($v) => (int) $v)
            ->all();
    }
}
