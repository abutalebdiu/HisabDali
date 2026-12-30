<?php

namespace App\Modules\Cashbook\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * M13.02 The daily cashbook (SRS R1 Part 4b M13.02, FR-M13.02-06, -07,
 * BR-M13.02-03, -04). Every figure is read from the ledger lines of the
 * payment accounts; nothing here writes.
 *
 * One account: opening = Σ (debit − credit) before the day, the day's
 * lines in posting order with money in (debit), money out (credit) and the
 * running balance, then the closing.
 *
 * "সব টাকা" (all): the lines of every payment account, taken per entry.
 * When one entry both takes money out of one payment account and puts it
 * into another (a transfer), the transfer is shown as one line
 * "নিজের অ্যাকাউন্টে" with no effect, and only the rest (a charge) counts.
 */
final class CashBook
{
    public const ALL = 'all';

    /** Ids of the business's payment accounts, archived ones included (their old lines still count). */
    public static function accountIds(Business|string $business): array
    {
        return Account::withoutGlobalScope('business')
            ->where('business_id', $business instanceof Business ? $business->getKey() : $business)
            ->where('is_payment_account', true)
            ->whereIn('subtype', (array) CashbookSettings::get('kinds'))
            ->pluck('id')->map(fn ($id) => (string) $id)->all();
    }

    /** Σ (debit − credit) of the accounts' lines dated before $date. */
    public static function openingBefore(string $businessId, array $accountIds, string $date): int
    {
        if ($accountIds === []) {
            return 0;
        }

        $row = JournalLine::withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->whereIn('account_id', $accountIds)
            ->where('entry_date', '<', $date)
            ->selectRaw('COALESCE(SUM(debit), 0) AS d, COALESCE(SUM(credit), 0) AS c')
            ->first();

        return (int) ($row->d ?? 0) - (int) ($row->c ?? 0);
    }

    /**
     * The day view (FR-M13.02-06, -07).
     *
     * @return array{opening: int, in: int, out: int, closing: int, lines: list<array<string, mixed>>}
     */
    public static function day(Business $business, string $accountId, string $date, bool $isOwner): array
    {
        $businessId = (string) $business->getKey();
        $ids = $accountId === self::ALL ? self::accountIds($business) : [$accountId];
        $opening = self::openingBefore($businessId, $ids, $date);
        $rows = self::rows($businessId, $ids, $date, $date, $accountId === self::ALL, $isOwner);

        $balance = $opening;
        $in = 0;
        $out = 0;

        foreach ($rows as $i => $row) {
            $balance += $row['in'] - $row['out'];
            $in += $row['in'];
            $out += $row['out'];
            $rows[$i]['balance'] = $balance;
        }

        return ['opening' => $opening, 'in' => $in, 'out' => $out, 'closing' => $balance, 'lines' => $rows];
    }

    /**
     * The range view (PG-W17): one row per day with opening, in, out and
     * closing, and the day's lines for "expand".
     *
     * @return array{opening: int, in: int, out: int, closing: int, days: list<array{date: string, opening: int, in: int, out: int, closing: int, lines: list<array<string, mixed>>}>}
     */
    public static function range(Business $business, string $accountId, string $from, string $to, bool $isOwner): array
    {
        $businessId = (string) $business->getKey();
        $ids = $accountId === self::ALL ? self::accountIds($business) : [$accountId];
        $opening = self::openingBefore($businessId, $ids, $from);
        $rows = collect(self::rows($businessId, $ids, $from, $to, $accountId === self::ALL, $isOwner))->groupBy('date');

        $days = [];
        $balance = $opening;
        $totalIn = 0;
        $totalOut = 0;

        for ($day = Carbon::parse($from); $day->toDateString() <= $to; $day->addDay()) {
            $date = $day->toDateString();
            $lines = $rows->get($date, collect())->values()->all();
            $in = array_sum(array_column($lines, 'in'));
            $out = array_sum(array_column($lines, 'out'));
            $start = $balance;
            foreach ($lines as $i => $line) {
                $balance += $line['in'] - $line['out'];
                $lines[$i]['balance'] = $balance;
            }
            $days[] = ['date' => $date, 'opening' => $start, 'in' => $in, 'out' => $out, 'closing' => $balance, 'lines' => $lines];
            $totalIn += $in;
            $totalOut += $out;
        }

        return ['opening' => $opening, 'in' => $totalIn, 'out' => $totalOut, 'closing' => $balance, 'days' => $days];
    }

    /**
     * The lines of the accounts between two dates, in the order (entry_date,
     * posted_at, line_no). For "all", lines of one entry are taken together.
     *
     * @return list<array<string, mixed>>
     */
    private static function rows(string $businessId, array $ids, string $from, string $to, bool $all, bool $isOwner): array
    {
        if ($ids === []) {
            return [];
        }

        $lines = JournalLine::withoutGlobalScope('business')
            ->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.entry_id')
            ->where('ledger_lines.business_id', $businessId)
            ->whereIn('ledger_lines.account_id', $ids)
            ->whereBetween('ledger_lines.entry_date', [$from, $to])
            ->orderBy('ledger_lines.entry_date')->orderBy('ledger_entries.posted_at')->orderBy('ledger_lines.line_no')
            ->get([
                'ledger_lines.entry_id', 'ledger_lines.entry_date', 'ledger_lines.line_no', 'ledger_lines.account_id',
                'ledger_lines.debit', 'ledger_lines.credit', 'ledger_lines.party_id', 'ledger_lines.description AS line_description',
                'ledger_entries.entry_kind', 'ledger_entries.source_type', 'ledger_entries.source_id', 'ledger_entries.voucher_id',
                'ledger_entries.description', 'ledger_entries.posted_late', 'ledger_entries.posted_at', 'ledger_entries.posting_rule',
            ]);

        if ($lines->isEmpty()) {
            return [];
        }

        $vouchers = self::vouchersFor($businessId, $lines);
        $names = Account::withoutGlobalScope('business')->whereIn('id', $ids)->get()->keyBy(fn ($a) => (string) $a->id);
        $partyIds = array_values(array_unique(array_merge(
            $lines->pluck('party_id')->filter()->map(fn ($id) => (string) $id)->all(),
            collect($vouchers)->pluck('party_id')->filter()->all(),
        )));
        $parties = $partyIds === [] ? collect() : Party::withoutGlobalScope('business')->whereIn('id', $partyIds)->pluck('name', 'id')
            ->mapWithKeys(fn ($name, $id) => [(string) $id => $name]);

        $out = [];

        if (! $all) {
            foreach ($lines as $line) {
                $out[] = self::row($line, collect([$line]), $vouchers, $parties, $isOwner) + [
                    'in' => (int) $line->debit,
                    'out' => (int) $line->credit,
                    'transfer' => null,
                ];
            }

            return $out;
        }

        foreach ($lines->groupBy('entry_id') as $entryLines) {
            $first = $entryLines->first();
            $debit = (int) $entryLines->sum('debit');
            $credit = (int) $entryLines->sum('credit');
            $transfer = null;

            if ($debit > 0 && $credit > 0) {
                // Money moved between own accounts (FR-M13.02-07, MSG-M13.02-07).
                $transfer = [
                    'from' => $entryLines->where('credit', '>', 0)->map(fn ($l) => $names->get((string) $l->account_id)?->label())->filter()->unique()->implode(', '),
                    'to' => $entryLines->where('debit', '>', 0)->map(fn ($l) => $names->get((string) $l->account_id)?->label())->filter()->unique()->implode(', '),
                    'amount' => min($debit, $credit),
                ];
            }

            $net = $debit - $credit;
            $out[] = self::row($first, $entryLines, $vouchers, $parties, $isOwner) + [
                'in' => max(0, $net),
                'out' => max(0, -$net),
                'transfer' => $transfer,
            ];
        }

        return $out;
    }

    /** What every row shows: document, type, party, description, late chip, link. */
    private static function row(object $line, Collection $lines, array $vouchers, Collection $parties, bool $isOwner): array
    {
        $voucher = $vouchers[(string) $line->entry_id] ?? null;
        $type = $voucher['voucher_type'] ?? null;
        $hidden = ! $isOwner && $type !== null && in_array($type, (array) CashbookSettings::get('owner_only_types'), true);
        // Batch 30: whose pay, gift or saving it is only for who may see it; the sum stays in the book.
        $person = \App\Modules\Payroll\Support\SalaryVeil::hides($line->posting_rule);
        $partyId = $voucher['party_id'] ?? $lines->pluck('party_id')->filter()->first();

        return [
            'date' => $line->entry_date instanceof \DateTimeInterface ? $line->entry_date->format('Y-m-d') : substr((string) $line->entry_date, 0, 10),
            'entry_id' => (string) $line->entry_id,
            'account_id' => (string) $line->account_id,
            'number' => $hidden ? null : ($voucher['number'] ?? null),
            'voucher_id' => $hidden ? null : ($voucher['id'] ?? null),
            'voucher_type' => $type,
            'voucher_date' => $voucher['voucher_date'] ?? null,
            'party' => $hidden || $person || ! $partyId ? null : $parties->get($partyId),
            'description' => $hidden ? null : ($person ? __('payroll.hidden_person') : \App\Modules\Operations\Support\OthersWork::clean($line->description ?: $line->line_description)),
            'owner_only' => $hidden,
            'reversal' => $line->entry_kind === JournalEntry::REVERSAL,
            'late' => (bool) $line->posted_late,
        ];
    }

    /**
     * The voucher of each entry, when the entry came from one: entry id =>
     * [id, number, voucher_type, voucher_date, party_id]. The posting
     * service stores voucher_id; a voucher source (source = the voucher) is
     * read too.
     */
    private static function vouchersFor(string $businessId, Collection $lines): array
    {
        if (! class_exists(Voucher::class)) {
            return [];
        }

        $morph = (new Voucher)->getMorphClass();
        $byEntry = [];

        foreach ($lines->unique('entry_id') as $line) {
            $id = $line->voucher_id ?: ($line->source_type === $morph ? $line->source_id : null);
            if ($id) {
                $byEntry[(string) $line->entry_id] = (string) $id;
            }
        }

        if ($byEntry === []) {
            return [];
        }

        $vouchers = Voucher::withoutGlobalScope('business')->where('business_id', $businessId)
            ->whereIn('id', array_values(array_unique($byEntry)))
            ->get(['id', 'number', 'voucher_type', 'voucher_date', 'party_id'])
            ->keyBy(fn ($v) => (string) $v->id);

        $out = [];

        foreach ($byEntry as $entryId => $voucherId) {
            $v = $vouchers->get($voucherId);
            if ($v) {
                $out[$entryId] = [
                    'id' => (string) $v->id,
                    'number' => $v->number,
                    'voucher_type' => $v->voucher_type,
                    'voucher_date' => $v->voucher_date ? Carbon::parse($v->voucher_date)->toDateString() : null,
                    'party_id' => $v->party_id ? (string) $v->party_id : null,
                ];
            }
        }

        return $out;
    }

    /** Saturday (by the setting) of the week of $date (range view default). */
    public static function weekStart(string $date): string
    {
        $day = Carbon::parse($date);
        $start = (int) CashbookSettings::get('week_starts_on');

        while ($day->dayOfWeek !== $start) {
            $day->subDay();
        }

        return $day->toDateString();
    }
}
