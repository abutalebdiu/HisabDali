<?php

namespace App\Modules\CoopPassbook\Support;

use App\Models\JournalEntry;
use App\Models\Voucher;
use App\Modules\CoopLoans\Support\LoanFigures;
use App\Modules\CoopMembers\Models\CoopShareMove;
use App\Modules\CoopMembers\Support\CoopBooks;
use App\Modules\CoopMembers\Support\MemberList;
use App\Modules\CoopProfit\Support\ProfitPlan;
use App\Modules\Loans\Support\LoanSettings;
use App\Modules\Parties\Models\Party;
use App\Support\Display;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * M49.04 The account of one member with the society, read from the ledger:
 * savings (2200), shares (3060), fee (4977), fine (4978) and, for whoever may
 * see loans, loans (1120) with their service charge (4976); for whoever may see
 * shared profit, what of it is still to get (2210, batch 31). One line for one
 * entry of the books, with what is held and owed after it. Something written
 * and taken back on the same day is not shown at all, as the balance never
 * changed. Added by hand (batch 30).
 */
final class Passbook
{
    /** Whoever asks for everything. */
    public const FIRST = '2000-01-01';

    /**
     * Lines of a period, by day, and what stood before it.
     *
     * @return array{lines: Collection<int, object>, before: array{saving: int, share: int, loan: int, profit?: int}, after: array{saving: int, share: int, loan: int, profit?: int}, last: ?string}
     */
    public static function of(Party $party, string $from, string $until, bool $loans, bool $profit = false): array
    {
        $rows = self::entries($party, $loans, $profit);
        $pairs = self::pairs($rows, fn (object $a, object $b) => $a->day === $b->day);

        return self::cut($rows->sortBy([fn ($a, $b) => $a->day <=> $b->day, fn ($a, $b) => $a->at <=> $b->at])->values(), $pairs, fn (object $r) => $r->day < $from ? -1 : ($r->day > $until ? 1 : 0), $profit);
    }

    /**
     * What was written since the last print, in the order it was written, so
     * the page goes on where the last one ended. null = never printed.
     *
     * @return array{lines: Collection<int, object>, before: array{saving: int, share: int, loan: int, profit?: int}, after: array{saving: int, share: int, loan: int, profit?: int}, last: ?string}
     */
    public static function since(Party $party, ?Carbon $printed, bool $loans, bool $profit = false): array
    {
        $rows = self::entries($party, $loans, $profit);
        $new = fn (object $r) => $printed === null || Carbon::parse($r->at)->gt($printed);
        $pairs = self::pairs($rows, fn (object $a, object $b) => $a->day === $b->day && $new($a) && $new($b));

        return self::cut($rows, $pairs, fn (object $r) => $new($r) ? 0 : -1, $profit);
    }

    /** @return array{saving: int, share: int, loan: int} what stands in the books now; loan without the service charge that is still to come */
    public static function now(Party $party, bool $loans = true): array
    {
        return self::many((string) $party->business_id, [(string) $party->getKey()], $loans)[(string) $party->getKey()];
    }

    /** @param list<string> $ids @return array<string, array{saving: int, share: int, loan: int}> by party */
    public static function many(string $businessId, array $ids, bool $loans = true): array
    {
        [$saving, $share] = [CoopBooks::all($businessId, CoopBooks::SAVINGS, $ids), CoopBooks::all($businessId, CoopBooks::SHARES, $ids)];
        $loan = $loans ? CoopBooks::all($businessId, self::loanCode(), $ids) : [];

        return collect($ids)->mapWithKeys(fn (string $id) => [$id => ['saving' => $saving[$id] ?? 0, 'share' => $share[$id] ?? 0, 'loan' => -($loan[$id] ?? 0)]])->all();
    }

    public static function loanCode(): string
    {
        return LoanSettings::accountCode('lending');
    }

    // ------------------------------------------------------------------ steps

    /** Every entry of the member as it was written. @return Collection<int, object> */
    private static function entries(Party $party, bool $loans, bool $profit): Collection
    {
        $loan = self::loanCode();
        // Income of a loan: the charge of M49.03, or interest of a loan written in M13.05 before.
        $income = [LoanFigures::CHARGE, (string) LoanSettings::get('interest_income_account')];
        $own = [CoopBooks::SAVINGS, CoopBooks::SHARES, CoopBooks::FEES, CoopBooks::FINES, ...($profit ? [ProfitPlan::MEMBERS] : [])];
        $rows = CoopBooks::lines((string) $party->business_id, $loans ? [...$own, $loan, ...$income] : $own)->where('l.party_id', $party->getKey())
            ->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')->leftJoin('loans as n', 'n.operation_id', '=', 'l.operation_id')
            ->where(fn ($q) => $q->whereNotIn('a.code', $income)->orWhereNotNull('n.id'))
            ->orderBy('e.posted_at')->orderBy('l.entry_date')->orderBy('e.id')
            ->get(['l.entry_id', 'l.entry_date', 'l.debit', 'l.credit', 'a.code', 'e.posted_at', 'e.entry_kind', 'e.reverses_entry_id', 'e.voucher_id', 'v.voucher_type', 'v.number'])->groupBy('entry_id');
        $vouchers = Voucher::query()->withoutGlobalScope('business')->whereIn('id', $rows->map(fn (Collection $g) => $g->first())->whereIn('voucher_type', ['coop_join', 'coop_share_back'])->pluck('voucher_id')->unique())->with('lines.account')->get()->keyBy(fn (Voucher $v) => (string) $v->getKey());
        $moves = CoopShareMove::query()->withoutGlobalScope('business')->where('party_id', $party->getKey())->with('other')->get()->keyBy(fn (CoopShareMove $m) => (string) $m->voucher_id);

        return $rows->map(function (Collection $g, string $id) use ($loan, $income, $vouchers, $moves) {
            $first = $g->first();
            $sum = fn (array $codes) => (int) $g->whereIn('code', $codes)->sum(fn (object $r) => (int) $r->credit - (int) $r->debit);
            [$saving, $principal, $charge] = [$sum([CoopBooks::SAVINGS]), -$sum([$loan]), $sum($income)];
            $voucher = $vouchers->get((string) $first->voucher_id);
            $type = (string) $first->voucher_type;
            $what = $voucher !== null ? MemberList::words($voucher, $moves->get((string) $first->voucher_id)) : self::words($type);

            return (object) [
                'id' => $id, 'reverses' => $first->reverses_entry_id, 'day' => substr((string) $first->entry_date, 0, 10), 'at' => (string) $first->posted_at, 'voucher_id' => $first->voucher_id === null ? null : (string) $first->voucher_id, 'number' => Display::digits((string) $first->number),
                'words' => $first->entry_kind === JournalEntry::REVERSAL ? (string) __('coop_passbook.undone', ['what' => $what]) : $what,
                'saving_in' => max(0, $saving), 'saving_out' => max(0, -$saving), 'share' => $sum([CoopBooks::SHARES]), 'fee' => $sum([CoopBooks::FEES]), 'fine' => $sum([CoopBooks::FINES]), 'profit' => $sum([ProfitPlan::MEMBERS]),
                // Given, and what came back of loan and charge together.
                'loan_out' => max(0, $principal - $charge), 'loan_in' => max(0, $charge - $principal), 'principal' => $principal,
            ];
        })->values();
    }

    private static function words(string $type): string
    {
        $key = 'coop_passbook.types.'.$type;

        return (string) (($own = __($key)) !== $key ? $own : __('coop_passbook.types.other'));
    }

    /** Ids of entries that are left out, because one takes the other back. @param Collection<int, object> $rows @param \Closure(object, object): bool $both @return array<string, true> */
    private static function pairs(Collection $rows, \Closure $both): array
    {
        $by = $rows->keyBy('id');
        $out = [];

        foreach ($rows as $row) {
            $old = $row->reverses === null ? null : $by->get($row->reverses);

            if ($old !== null && $both($old, $row)) {
                $out[$old->id] = $out[$row->id] = true;
            }
        }

        return $out;
    }

    /**
     * Running balances over all rows in their order, and those that are asked for.
     *
     * @param  Collection<int, object>  $rows
     * @param  array<string, true>  $hidden
     * @param  \Closure(object): int  $place  -1 before, 0 in it, 1 after
     * @return array{lines: Collection<int, object>, before: array{saving: int, share: int, loan: int, profit?: int}, after: array{saving: int, share: int, loan: int, profit?: int}, last: ?string}
     */
    private static function cut(Collection $rows, array $hidden, \Closure $place, bool $profit): array
    {
        $now = $before = $after = ['saving' => 0, 'share' => 0, 'loan' => 0] + ($profit ? ['profit' => 0] : []);
        $lines = collect();
        $last = null;

        foreach ($rows as $row) {
            $now = ['saving' => $now['saving'] + $row->saving_in - $row->saving_out, 'share' => $now['share'] + $row->share, 'loan' => $now['loan'] + $row->principal] + ($profit ? ['profit' => $now['profit'] + $row->profit] : []);
            $where = $place($row);
            $where < 0 && $before = $now;
            $where <= 0 && $after = $now;

            if ($where === 0) {
                $last = $last === null ? $row->at : max($last, $row->at);
                isset($hidden[$row->id]) || $lines->push((object) ((array) $row + ['saving' => $now['saving'], 'shares' => $now['share'], 'loan' => $now['loan'], 'profit_left' => $now['profit'] ?? 0]));
            }
        }

        return ['lines' => $lines, 'before' => $before, 'after' => $after, 'last' => $last];
    }
}
