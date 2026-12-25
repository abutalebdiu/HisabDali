<?php

namespace App\Modules\MessMoney\Support;

use App\Models\Business;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Support\Mess;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M54.04 What the books say of a mess: the account of each member (2230, by
 * party) and the costs of a time by heading. Reading only, always from the
 * ledger, whole paisa. Above zero = the mess owes him, below zero = he owes
 * the mess. The parts of a month that is not finished are not in here yet;
 * MonthBook takes them off for "so far".
 *
 * Added by hand (batch 33).
 */
final class MessBooks
{
    public static function balance(Business $business, MessMember $member, ?string $asOf = null): int
    {
        return (int) self::account($business)->where('l.party_id', $member->party_id)->when($asOf !== null, fn (Builder $q) => $q->where('l.entry_date', '<=', $asOf))
            ->selectRaw('COALESCE(SUM(l.credit), 0) - COALESCE(SUM(l.debit), 0) as s')->value('s');
    }

    /** @return array<string, int> party id => paisa, also those at zero who ever had an entry */
    public static function balances(Business $business, ?string $asOf = null): array
    {
        return self::account($business)->whereNotNull('l.party_id')->when($asOf !== null, fn (Builder $q) => $q->where('l.entry_date', '<=', $asOf))
            ->groupBy('l.party_id')->selectRaw('l.party_id, SUM(l.credit) - SUM(l.debit) as s')->pluck('s', 'party_id')->map(fn ($s) => (int) $s)->all();
    }

    /**
     * What moved on the accounts of the members in a time: party id => voucher type => paisa (credit less debit).
     *
     * @return array<string, array<string, int>>
     */
    public static function moves(Business $business, string $from, string $until, ?string $partyId = null): array
    {
        $out = [];

        foreach (self::account($business)->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')->whereNotNull('l.party_id')
            ->when($partyId !== null, fn (Builder $q) => $q->where('l.party_id', $partyId))->whereBetween('l.entry_date', [$from, $until])
            ->groupBy('l.party_id', 'v.voucher_type')->selectRaw('l.party_id, v.voucher_type, SUM(l.credit) - SUM(l.debit) as s')->get() as $row) {
            $out[(string) $row->party_id][(string) ($row->voucher_type ?? 'other')] = (int) $row->s;
        }

        return $out;
    }

    /**
     * Costs of a time by heading, whatever page wrote them, corrections taken off.
     *
     * @return array<string, int> account id => paisa, without those at zero
     */
    public static function costs(Business $business, string $from, string $until): array
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $business->getKey())->where('a.account_type', 'expense')
            ->where('l.is_closing', false)->whereBetween('l.entry_date', [$from, $until])->groupBy('l.account_id', 'a.code')->orderBy('a.code')
            ->havingRaw('SUM(l.debit) <> SUM(l.credit)')->selectRaw('l.account_id, SUM(l.debit) - SUM(l.credit) as s')->pluck('s', 'account_id')->map(fn ($s) => (int) $s)->all();
    }

    /** Lines of 2230 of this mess. */
    private static function account(Business $business): Builder
    {
        return DB::table('ledger_lines as l')->where('l.business_id', $business->getKey())
            ->whereIn('l.account_id', DB::table('accounts')->where('business_id', $business->getKey())->where('code', Mess::ACCOUNT)->select('id'));
    }
}
