<?php

namespace App\Modules\DriverLedger\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\DailyDeposits\Models\DailyDeposit;
use App\Modules\DailyDeposits\Support\DailySettings;
use App\Modules\DailyDeposits\Support\Roster;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M38.06 The account of one driver: every entry on 1100 of his party, in the
 * order of time and in words he understands, with what stands after it. An
 * entry that was taken back is left out together with the entry that took it
 * back, in the opening balance too, so the last line is what the books say
 * at the end of the span; what was folded away is listed apart. Money of a
 * day on which he brings what he earned (a variable target) is not on 1100:
 * it is shown as handed in and moves no balance.
 *
 *     DriverBook::statement($business, $party, '2026-10-01', '2026-12-23');
 *     DriverBook::apart($business, $party);   // advances and salary, never part of the above
 *
 * No notes and reasons here: the driver reads the same rows. Reads only. In
 * paisa; above zero he owes, below zero he paid ahead. Added by hand (batch 24).
 */
final class DriverBook
{
    /** Voucher type => what it is to a driver; anything else is "other". */
    public const KINDS = ['daily_due' => 'due', 'daily_deposit' => 'deposit', 'daily_waiver' => 'waiver', 'daily_write_off' => 'write_off', 'incident_share' => 'share', 'opening_balance' => 'opening'];

    /** Advances to workers and employees, and cash given to somebody to spend. */
    private const ADVANCES = ['1110', '1130'];

    private const WAGES = '2020';

    /**
     * @return array{from: string, to: string, opening: int, closing: int, rows: list<array<string, mixed>>, folded: list<array<string, mixed>>, sums: array{due: int, deposit: int, income: int, let: int, share: int, up: int, down: int}}
     *                                                                                                                                                                                                                                       row: day, kind, type (voucher type of another entry), up, down, income, running, vehicle, about (the day a let-off is for), shift, number, voucher_id; folded: day, back_on, kind, type, amount, number, voucher_id; sums: up and down = other entries
     */
    public static function statement(Business $business, Party $party, string $from, string $to): array
    {
        [$id, $who] = [(string) $business->getKey(), (string) $party->getKey()];
        $opening = (int) self::lines($id, $who, $to)->where('l.entry_date', '<', $from)->selectRaw('COALESCE(SUM(l.debit), 0) - COALESCE(SUM(l.credit), 0) AS net')->value('net');

        $entries = self::lines($id, $who, $to)->where('l.entry_date', '>=', $from)
            ->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->leftJoin('daily_deposit_days as due', 'due.due_voucher_id', '=', 'v.id')
            ->leftJoin('daily_let_offs as o', 'o.voucher_id', '=', 'v.id')
            ->leftJoin('daily_deposit_days as od', 'od.id', '=', 'o.daily_deposit_day_id')
            ->leftJoin('daily_deposits as p', 'p.voucher_id', '=', 'v.id')
            ->leftJoin('daily_deposit_days as pd', 'pd.id', '=', 'p.daily_deposit_day_id')
            ->groupBy('e.id', 'e.entry_date', 'e.posted_at', 'v.id', 'v.voucher_type', 'v.number', 'v.asset_id', 'od.day', 'od.shift', 'due.shift', 'pd.shift')
            ->selectRaw('e.id, e.entry_date, e.posted_at, v.id AS voucher_id, v.voucher_type, v.number, v.asset_id, od.day AS about, COALESCE(due.shift, pd.shift, od.shift) AS shift, SUM(l.debit) AS up, SUM(l.credit) AS down')->get()
            ->map(fn (object $e) => ['at' => [substr((string) $e->entry_date, 0, 10), (string) $e->posted_at, (string) $e->id], 'asset' => $e->asset_id === null ? null : (string) $e->asset_id, 'row' => [
                'day' => substr((string) $e->entry_date, 0, 10), 'kind' => self::KINDS[(string) $e->voucher_type] ?? 'other', 'type' => (string) $e->voucher_type, 'up' => (int) $e->up, 'down' => (int) $e->down, 'income' => 0,
                'about' => $e->about === null ? null : substr((string) $e->about, 0, 10), 'shift' => $e->shift, 'number' => $e->number, 'voucher_id' => $e->voucher_id === null ? null : (string) $e->voucher_id,
            ]]);

        // What he brought on days without a fixed sum.
        $brought = DailyDeposit::query()->withoutGlobalScope('business')->where('daily_deposits.business_id', $id)->where('party_id', $who)->where('kind', DailyDeposit::INCOME)->whereBetween('daily_deposits.day', [$from, $to])->live()
            ->with(['voucher:id,number,voucher_type,created_at', 'dailyDay:id,shift'])->get()
            ->map(fn (DailyDeposit $d) => ['at' => [$d->day->toDateString(), (string) $d->voucher->created_at, (string) $d->getKey()], 'asset' => $d->asset_id === null ? null : (string) $d->asset_id, 'row' => [
                'day' => $d->day->toDateString(), 'kind' => 'brought', 'type' => 'daily_deposit', 'up' => 0, 'down' => 0, 'income' => $d->amount_paisa, 'about' => null, 'shift' => $d->dailyDay?->shift, 'number' => $d->voucher->number, 'voucher_id' => (string) $d->voucher_id,
            ]]);

        $all = $entries->concat($brought)->sort(fn ($a, $b) => $a['at'] <=> $b['at'])->values();
        $vehicles = self::vehicles($id, $all->pluck('asset')->filter()->unique()->values()->all());
        $running = $opening;
        $sums = ['due' => 0, 'deposit' => 0, 'income' => 0, 'let' => 0, 'share' => 0, 'up' => 0, 'down' => 0];
        $rows = [];

        foreach ($all as $e) {
            $r = $e['row'];
            $running += $r['up'] - $r['down'];
            $rows[] = $r + ['vehicle' => $vehicles[$e['asset']] ?? '', 'running' => $running];

            match ($r['kind']) {
                'due' => $sums['due'] += $r['up'] - $r['down'],
                'deposit' => $sums['deposit'] += $r['down'] - $r['up'],
                'brought' => $sums['income'] += $r['income'],
                'waiver', 'write_off' => $sums['let'] += $r['down'] - $r['up'],
                'share' => $sums['share'] += $r['up'] - $r['down'],
                default => [$sums['up'] += $r['up'], $sums['down'] += $r['down']],
            };
        }

        return ['from' => $from, 'to' => $to, 'opening' => $opening, 'closing' => $running, 'rows' => $rows, 'folded' => self::folded($id, $who, $from, $to), 'sums' => $sums];
    }

    /** What an entry is, in the language of the page (or $locale). @param array<string, mixed> $row */
    public static function word(array $row, ?string $locale = null): string
    {
        $word = (string) __('driver_ledger.kinds.'.$row['kind'], [], $locale);

        if ($row['kind'] !== 'other' || $row['type'] === '') {
            return $word;
        }

        return $word.': '.($locale === null ? Vouchers::label($row['type']) : __('vouchers.types.'.$row['type'], [], $locale));
    }

    /** The rest of the line: vehicle, shift, the day it is for. @param array<string, mixed> $row */
    public static function more(array $row, callable $date, ?string $locale = null): string
    {
        return implode(' · ', array_filter([
            $row['vehicle'],
            in_array($row['shift'], ['day', 'night'], true) ? __('daily_deposits.shifts.'.$row['shift'], [], $locale) : null,
            $row['about'] !== null && $row['about'] !== $row['day'] ? __('driver_ledger.for_day', ['day' => $date($row['about'])], $locale) : null,
        ]));
    }

    /**
     * Advances out and pay owed, from the ledger, now: another account than the one above.
     *
     * @return array{advance: int, wages: int} advance above zero: he has it; wages above zero: the business owes him
     */
    public static function apart(string $businessId, string $partyId): array
    {
        $net = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $businessId)->where('l.party_id', $partyId)->whereIn('a.code', [...self::ADVANCES, self::WAGES])
            ->groupBy('a.code')->selectRaw('a.code, SUM(l.debit) - SUM(l.credit) AS net')->pluck('net', 'code');

        return ['advance' => (int) $net->only(self::ADVANCES)->sum(), 'wages' => -(int) $net->get(self::WAGES, 0)];
    }

    /** Lines of 1100 up to a day, without what was taken back by then and what took it back. */
    private static function lines(string $businessId, string $partyId, string $to): Builder
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')
            ->where('l.business_id', $businessId)->where('l.party_id', $partyId)->where('a.code', DailySettings::DUE_ACCOUNT)->where('l.entry_date', '<=', $to)->whereNull('e.reverses_entry_id')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ledger_entries as r')->whereColumn('r.reverses_entry_id', 'e.id')->where('r.entry_date', '<=', $to));
    }

    /** Pairs taken back in the span, the newest first. @return list<array<string, mixed>> */
    private static function folded(string $businessId, string $partyId, string $from, string $to): array
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('ledger_entries as r', 'r.id', '=', 'l.entry_id')->join('ledger_entries as e', 'e.id', '=', 'r.reverses_entry_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->where('l.business_id', $businessId)->where('l.party_id', $partyId)->where('a.code', DailySettings::DUE_ACCOUNT)->whereBetween('r.entry_date', [$from, $to])
            ->groupBy('r.id', 'r.entry_date', 'r.posted_at', 'e.entry_date', 'v.id', 'v.voucher_type', 'v.number')->orderByDesc('r.entry_date')->orderByDesc('r.posted_at')->orderByDesc('r.id')
            ->selectRaw('r.entry_date AS back_on, e.entry_date AS day, v.id AS voucher_id, v.voucher_type, v.number, ABS(SUM(l.debit) - SUM(l.credit)) AS amount')->get()
            ->map(fn (object $f) => ['day' => substr((string) $f->day, 0, 10), 'back_on' => substr((string) $f->back_on, 0, 10), 'kind' => self::KINDS[(string) $f->voucher_type] ?? 'other', 'type' => (string) $f->voucher_type, 'amount' => (int) $f->amount, 'number' => $f->number, 'voucher_id' => $f->voucher_id === null ? null : (string) $f->voucher_id])->all();
    }

    /** @param list<string> $ids @return array<string, string> */
    private static function vehicles(string $businessId, array $ids): array
    {
        return $ids === [] ? [] : Asset::query()->withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('id', $ids)->get()->mapWithKeys(fn (Asset $a) => [(string) $a->getKey() => Roster::label($a)])->all();
    }
}
