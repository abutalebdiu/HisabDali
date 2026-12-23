<?php

namespace App\Modules\DailyDeposits\Support;

use App\Modules\DailyDeposits\Models\DailyDay;
use App\Modules\DailyDeposits\Models\DailyDeposit;
use App\Modules\Parties\Support\PartyBalances;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M38 What drivers owe, always read from the ledger (1100 by party; below
 * zero is an advance), and what vehicles brought in on a day. In paisa.
 *
 *     DriverMoney::due($businessId, $partyId)            // one driver, now
 *     DriverMoney::dues($businessId, $partyIds)          // many: party id => paisa
 *     DriverMoney::before($businessId, $partyIds, $day)  // what was owed when that day began
 *     DriverMoney::ofDay($businessId, $day)              // the sums of a day, for a card
 *
 * Reads only. Added by hand (batch 21).
 */
final class DriverMoney
{
    public static function due(string $businessId, string $partyId): int
    {
        return PartyBalances::onCodes($businessId, $partyId, [DailySettings::DUE_ACCOUNT]);
    }

    /** @param list<string> $partyIds @return array<string, int> every id has a value */
    public static function dues(string $businessId, array $partyIds): array
    {
        return self::sums($businessId, $partyIds, fn (Builder $q) => $q);
    }

    /** @param list<string> $partyIds @return array<string, int> */
    public static function before(string $businessId, array $partyIds, string $day): array
    {
        return self::sums($businessId, $partyIds, fn (Builder $q) => $q->where('ledger_lines.entry_date', '<', $day));
    }

    /** What was still owed right after a deposit was written: a receipt printed again says the same. */
    public static function after(DailyDeposit $deposit): int
    {
        $entry = DB::table('ledger_entries')->where('id', $deposit->voucher?->journal_entry_id)->first(['id', 'posted_at']);

        if ($entry === null) {
            return self::due((string) $deposit->business_id, (string) $deposit->party_id);
        }

        return self::sums((string) $deposit->business_id, [(string) $deposit->party_id], fn (Builder $q) => $q->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.entry_id')
            ->where(fn ($w) => $w->where('ledger_entries.posted_at', '<', $entry->posted_at)->orWhere(fn ($s) => $s->where('ledger_entries.posted_at', $entry->posted_at)->where('ledger_entries.id', '<=', $entry->id))))[(string) $deposit->party_id];
    }

    /**
     * The sums of a day.
     *
     * @return array{due: int, in: int, left: int, drivers: int, waiting: int, stood: int} left = what is still missing of the dues of that day; waiting = drivers it is missing from
     */
    public static function ofDay(string $businessId, string $day): array
    {
        $out = ['due' => 0, 'in' => 0, 'left' => 0, 'drivers' => 0, 'waiting' => 0, 'stood' => 0];
        $rows = DailyDay::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('day', $day)->where('state', '!=', DailyDay::DROPPED)->with(['dueVoucher', 'deposits.voucher', 'letOffs.voucher'])->get();

        foreach ($rows as $row) {
            $left = max(0, $row->due() - $row->paid() - $row->letOff());
            $out['due'] += $row->due();
            $out['left'] += $left;
            $out['drivers']++;
            $out['waiting'] += $left > 0 || ($row->mode === DailyDay::VARIABLE && ! $row->stood() && $row->paid() === 0) ? 1 : 0;
            $out['stood'] += $row->stood() ? 1 : 0;
        }

        // Old money on the driver's own page came in on that day too.
        $out['in'] = (int) DailyDeposit::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('day', $day)->live()->sum('amount_paisa');

        return $out;
    }

    /** @param list<string> $partyIds @param callable(Builder): Builder $narrow @return array<string, int> */
    private static function sums(string $businessId, array $partyIds, callable $narrow): array
    {
        $partyIds = array_values(array_unique(array_filter($partyIds)));

        if ($partyIds === []) {
            return [];
        }

        return $narrow(DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')
            ->where('ledger_lines.business_id', $businessId)->whereIn('ledger_lines.party_id', $partyIds)->where('accounts.code', DailySettings::DUE_ACCOUNT))
            ->groupBy('ledger_lines.party_id')->selectRaw('ledger_lines.party_id AS party_id, COALESCE(SUM(ledger_lines.debit), 0) - COALESCE(SUM(ledger_lines.credit), 0) AS net')
            ->pluck('net', 'party_id')->map(fn ($v) => (int) $v)->all() + array_fill_keys($partyIds, 0);
    }
}
