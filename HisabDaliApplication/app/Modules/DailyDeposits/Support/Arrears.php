<?php

namespace App\Modules\DailyDeposits\Support;

use App\Modules\Ledger\Support\Money;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M38.03 Which days a driver's arrears are from. Nothing is stored: money
 * pays the oldest due first, so what is still owed is the newest dues that
 * add up to the balance of 1100. What was let off or given up for one day
 * comes off that day's due before that. An entry and its reversal are both
 * left out; money ahead of any due pays the next one. The parts always add
 * up to the balance of the books, to the paisa.
 *
 *     Arrears::of($businessId, $partyIds, '2026-12-23');   // as it stood when that day was over; null = all there is
 *
 * Reads only. Added by hand (batch 22).
 */
final class Arrears
{
    /**
     * @param  list<string>  $partyIds
     * @return array<string, list<array{day: string, left: int, due: int, row: ?string, asset: ?string, voucher: ?string}>> party id => parts, oldest first; only who owes. row = the row of the day, null for another entry (an opening balance, a sale, his part of an accident, which its voucher tells); due = the whole of it, less what was let off
     */
    public static function of(string $businessId, array $partyIds, ?string $day = null): array
    {
        $partyIds = array_values(array_unique(array_filter($partyIds)));

        if ($partyIds === []) {
            return [];
        }

        $day ??= '9999-12-31';
        $in = implode(', ', array_fill(0, count($partyIds), '?'));

        $rows = DB::select(<<<SQL
            WITH moves AS (
                SELECT ll.party_id, e.id, e.entry_date, e.posted_at, e.voucher_id, SUM(ll.debit) - SUM(ll.credit) AS net
                FROM ledger_lines ll
                JOIN accounts a ON a.id = ll.account_id
                JOIN ledger_entries e ON e.id = ll.entry_id
                WHERE ll.business_id = ? AND ll.party_id IN ({$in}) AND a.code = ? AND ll.entry_date <= ? AND e.reverses_entry_id IS NULL
                  AND NOT EXISTS (SELECT 1 FROM ledger_entries r WHERE r.reverses_entry_id = e.id AND r.entry_date <= ?)
                GROUP BY ll.party_id, e.id, e.entry_date, e.posted_at, e.voucher_id
            ), lets AS (
                SELECT l.daily_deposit_day_id AS row_id, SUM(l.amount_paisa) AS paisa
                FROM daily_let_offs l
                WHERE l.business_id = ? AND l.daily_deposit_day_id IS NOT NULL AND EXISTS (SELECT 1 FROM moves m WHERE m.voucher_id = l.voucher_id)
                GROUP BY l.daily_deposit_day_id
            ), owed AS (
                SELECT party_id, SUM(net) AS paisa FROM moves GROUP BY party_id HAVING SUM(net) > 0
            ), dues AS (
                SELECT m.party_id, m.id, m.entry_date, m.posted_at, m.voucher_id, d.id AS row_id, d.asset_id, GREATEST(0, m.net - COALESCE(lets.paisa, 0)) AS paisa
                FROM moves m
                LEFT JOIN daily_deposit_days d ON d.due_voucher_id = m.voucher_id
                LEFT JOIN lets ON lets.row_id = d.id
                WHERE m.net > 0
            ), stack AS (
                SELECT dues.*, owed.paisa AS owed, COALESCE(SUM(dues.paisa) OVER (PARTITION BY dues.party_id ORDER BY dues.entry_date DESC, dues.posted_at DESC, dues.id DESC ROWS BETWEEN UNBOUNDED PRECEDING AND 1 PRECEDING), 0) AS newer
                FROM dues JOIN owed ON owed.party_id = dues.party_id
            )
            SELECT party_id, entry_date, row_id, asset_id, voucher_id, paisa, LEAST(paisa, owed - newer) AS rest FROM stack WHERE paisa > 0 AND newer < owed ORDER BY entry_date, posted_at, id
            SQL, [$businessId, ...$partyIds, DailySettings::DUE_ACCOUNT, $day, $day, $businessId]);

        $out = [];

        foreach ($rows as $r) {
            $out[(string) $r->party_id][] = ['day' => substr((string) $r->entry_date, 0, 10), 'left' => (int) $r->rest, 'due' => (int) $r->paisa, 'row' => $r->row_id === null ? null : (string) $r->row_id, 'asset' => $r->asset_id === null ? null : (string) $r->asset_id, 'voucher' => $r->voucher_id === null ? null : (string) $r->voucher_id];
        }

        return $out;
    }

    /**
     * The same in words: "৩ দিনের বাকি: ১২, ১৩, ১৪ ডিসেম্বর", many days as "… থেকে", and what is from no day.
     *
     * @param  list<array{day: string, left: int, row: ?string}>  $parts
     */
    public static function words(array $parts): string
    {
        $days = array_values(array_unique(array_column(array_filter($parts, fn ($p) => $p['row'] !== null), 'day')));
        $other = array_sum(array_column(array_filter($parts, fn ($p) => $p['row'] === null), 'left'));
        $out = [];

        if ($days !== []) {
            $list = count($days) > 8 ? __('daily_arrears.since', ['day' => self::dates([$days[0]])]) : self::dates($days);
            $out[] = trans_choice('daily_arrears.days_from', count($days), ['count' => Display::number(count($days)), 'days' => $list]);
        }

        if ($other > 0) {
            $out[] = __('daily_arrears.other', ['amount' => Money::show($other)]);
        }

        return implode('; ', $out);
    }

    /** "১২, ১৩, ১৪ ডিসেম্বর", "৩১ ডিসেম্বর ২০২৬, ১ জানুয়ারি"; the year when it is not this one. @param list<string> $days in order */
    public static function dates(array $days): string
    {
        $year = substr(DailySettings::today(), 0, 4);
        $by = [];

        foreach ($days as $day) {
            $by[substr($day, 0, 7)][] = Display::number((int) substr($day, 8, 2));
        }

        return implode(', ', array_map(fn (string $month, array $list) => implode(', ', $list).' '.__('daily_deposits.months.'.CarbonImmutable::parse($month.'-01')->month).(str_starts_with($month, $year) ? '' : ' '.Display::digits(substr($month, 0, 4))), array_keys($by), $by));
    }
}
