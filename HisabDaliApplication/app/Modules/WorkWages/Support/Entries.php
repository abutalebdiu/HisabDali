<?php

namespace App\Modules\WorkWages\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Support\Num;
use App\Modules\WorkWages\Models\WorkEntry;
use App\Modules\WorkWages\Models\WorkWageRate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M70.03, M71.03, M72.03 What somebody did: the only writer of work_entries
 * (Reckon ties them to a reckoning). Other modules call it for work that
 * belongs to a paper of theirs (source_type, source_id):
 *
 *     Entries::write(...)     one person, one piece of work
 *     Entries::replace(...)   all who shared one piece of work, instead of those written before
 *     Entries::drop(...)      the paper was taken back; refused while a reckoning has it
 *     Entries::byOperation()  wages of an order or a season, reckoned and not yet
 *
 * The worth is fixed at that moment: pieces with the rate of their day, a
 * job with the sum that was agreed. Without a rate or a sum it waits (null)
 * and gets its worth when there is one. Callers catch WageException and show
 * userMessage(). Added by hand (batch 42).
 */
final class Entries
{
    /**
     * @param  array{party_id: string, contract?: bool, day: string, kind: string, source_type?: ?string, source_id?: ?string, operation_id?: ?string, item_id?: ?string, step?: ?string, qty?: mixed, share?: ?int, amount_paisa?: ?int, words?: ?string}  $row  contract: the caller vouches for the person (a sardar, owed on 2010); without it he has to be one of People::options
     *
     * @param  bool  $there  this work of this person was written before and gets another sum: that he left since, or HR is off, stops nothing (batch 51)
     *
     * @throws WageException hr_off, person, qty, sum, good, two_ways, entry_there
     */
    public static function write(Business $business, string $trade, array $row, string $userId, bool $there = false): WorkEntry
    {
        return DB::transaction(function () use ($business, $trade, $row, $userId, $there) {
            if (filled($row['source_id'] ?? null) && self::ofSource($business, (string) $row['source_type'], (string) $row['source_id'])->where('party_id', $row['party_id'])->whereRaw("coalesce(lower(step), '') = lower(?)", [(string) Steps::clean($row['step'] ?? null)])->exists()) {
                throw new WageException('entry_there');
            }

            return self::put($business, $trade, [$row], $userId, $there ? [strtolower((string) $row['party_id'])] : [])->first();
        });
    }

    /** A sum below zero that the next reckonings set off, or its opposite: for commission that has to go back (WorkEntry::BACK, batch 51). The person was written in this trade before. @param array<string, mixed> $row as in write() @throws WageException two_ways */
    public static function back(Business $business, string $trade, array $row, string $userId): WorkEntry
    {
        return self::put($business, $trade, [['kind' => WorkEntry::JOB, 'source_type' => WorkEntry::BACK] + $row], $userId, [strtolower((string) $row['party_id'])])->first();
    }

    /**
     * All who shared one piece of work, each with his part of the quantity (shares()); those written before for this paper go.
     *
     * @param  list<array<string, mixed>>  $rows  as in write(), source_type and source_id are filled in
     * @return Collection<int, WorkEntry>
     *
     * @throws WageException reckoned, many, hr_off, person, qty, sum, good, two_ways
     */
    public static function replace(Business $business, string $trade, string $sourceType, string $sourceId, array $rows, string $userId): Collection
    {
        return DB::transaction(function () use ($business, $trade, $sourceType, $sourceId, $rows, $userId) {
            count($rows) > (int) WageSettings::get('makers_max') * 5 && throw new WageException('many', [], 'people');
            // Who is written there already may stay, although he has left since.
            $there = self::ofSource($business, $sourceType, $sourceId)->pluck('party_id')->map(fn ($id) => (string) $id)->all();
            self::drop($business, $sourceType, $sourceId);

            return self::put($business, $trade, array_map(fn (array $r) => ['source_type' => $sourceType, 'source_id' => $sourceId] + $r, $rows), $userId, $there);
        });
    }

    /** The work of this paper counts no more. @throws WageException reckoned */
    public static function drop(Business $business, string $sourceType, string $sourceId): void
    {
        DB::transaction(function () use ($business, $sourceType, $sourceId) {
            $rows = self::ofSource($business, $sourceType, $sourceId)->orderBy('id')->lockForUpdate()->get();
            $rows->contains(fn (WorkEntry $e) => $e->isReckoned()) && throw new WageException('reckoned');
            $rows->isEmpty() || WorkEntry::query()->withoutGlobalScope('business')->whereKey($rows->modelKeys())->update(['dropped_at' => now(), 'updated_at' => now()]);
        });
    }

    /** One entry that was written by hand or a day. @throws WageException reckoned */
    public static function dropOne(WorkEntry $entry): void
    {
        DB::transaction(function () use ($entry) {
            $row = WorkEntry::query()->withoutGlobalScope('business')->lockForUpdate()->findOrFail($entry->getKey());
            $row->isReckoned() && throw new WageException('reckoned');
            $row->stands() && $row->forceFill(['dropped_at' => now()])->save();
        });
    }

    /** The sum agreed for a job, or another one. @throws WageException reckoned, sum */
    public static function agree(WorkEntry $entry, int $paisa): void
    {
        DB::transaction(function () use ($entry, $paisa) {
            $row = WorkEntry::query()->withoutGlobalScope('business')->lockForUpdate()->findOrFail($entry->getKey());
            ($row->isReckoned() || ! $row->stands()) && throw new WageException('reckoned');
            ($row->kind !== WorkEntry::JOB || $paisa <= 0) && throw new WageException('sum', [], 'amount');
            $row->forceFill(['amount_paisa' => $paisa])->save();
        });
    }

    /** Entries of these papers that count, by paper then person. @param list<string> $ids @return Collection<int, WorkEntry> */
    public static function of(string $sourceType, array $ids): Collection
    {
        return $ids === [] ? new \Illuminate\Database\Eloquent\Collection : WorkEntry::query()->withoutGlobalScope('business')->standing()->where('source_type', $sourceType)->whereIn('source_id', $ids)->with(['party:id,name', 'item.baseUnit'])->orderBy('source_id')->orderBy('created_at')->orderBy('id')->get();
    }

    /**
     * Wages named to orders or seasons. reckoned: read from the ledger (5140 of the vouchers of reckonings), paisa; open: written with a worth
     * and not reckoned yet, paisa; unrated: how many pieces of work wait for a rate or a sum. What is paid with a salary, or was done
     * before the day the reckoning begins, is not in open and unrated.
     *
     * @param  list<string>  $operationIds
     * @return array<string, array{reckoned: int, open: int, unrated: int}> every id asked for
     */
    public static function byOperation(Business $business, array $operationIds): array
    {
        $out = array_fill_keys($operationIds, ['reckoned' => 0, 'open' => 0, 'unrated' => 0]);

        if ($out === []) {
            return [];
        }

        $wages = array_map(fn (string $t) => Trades::get($t)['wage'], Trades::keys());

        foreach (DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('vouchers as v', 'v.id', '=', 'e.voucher_id')->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('l.business_id', $business->getKey())->whereIn('l.operation_id', $operationIds)->whereIn('v.voucher_type', $wages)->where('a.code', WageBook::COST)
            ->groupBy('l.operation_id')->selectRaw('l.operation_id::text as op, sum(l.debit - l.credit) as n')->get() as $r) {
            $out[$r->op]['reckoned'] = (int) $r->n;
        }

        $open = WorkEntry::query()->withoutGlobalScope('business')->standing()->where('business_id', $business->getKey())->whereIn('operation_id', $operationIds)->whereNull('run_id')->toBase()->get(['trade', 'party_id', 'operation_id', 'day', 'amount_paisa']);

        foreach ($open->groupBy('trade') as $trade => $rows) {
            $since = People::settings($business, (string) $trade)['since'];
            $salary = People::paidInHr($business, (string) $trade, $rows->pluck('party_id')->unique()->values()->all());

            foreach ($rows as $r) {
                if (($since === null || $r->day >= $since) && ! in_array((string) $r->party_id, $salary, true)) {
                    $out[$r->operation_id]['open'] += (int) $r->amount_paisa;
                    $out[$r->operation_id]['unrated'] += $r->amount_paisa === null ? 1 : 0;
                }
            }
        }

        return $out;
    }

    /**
     * A quantity divided by shares, to the last thousandth.
     *
     * @param  array<string, int>  $shares  party id => share
     * @return array<string, string> party id => quantity
     */
    public static function shares(mixed $qty, array $shares): array
    {
        [$all, $sum, $upTo, $out] = [Num::parse($qty, Num::QTY), array_sum($shares), 0, []];

        foreach ($sum > 0 ? $shares : [] as $id => $share) {
            $out[(string) $id] = Num::format(Num::mulDiv($all, $upTo + $share, $sum) - Num::mulDiv($all, $upTo, $sum), Num::QTY);
            $upTo += $share;
        }

        return $out;
    }

    /** Pieces that wait for a rate get their worth where one fits now, and written days follow theirs. Called by Rates. */
    public static function price(Business $business, string $trade): void
    {
        $table = Rates::table($business, $trade);
        $rows = WorkEntry::query()->withoutGlobalScope('business')->standing()->where('business_id', $business->getKey())->where('trade', $trade)->where('kind', WorkEntry::PIECE)->whereNull('amount_paisa')->whereNull('run_id')->orderBy('id')->lockForUpdate()->get();

        foreach ($rows->groupBy(fn (WorkEntry $e) => $e->source_type.'|'.($e->source_id ?? $e->getKey())) as $shared) {
            self::value($table, $shared);
            $shared->each(fn (WorkEntry $e) => $e->isDirty() && $e->save());
        }

        // Days an order was chosen for follow the rate of their day until they are reckoned.
        foreach (self::query($business, $trade)->where('kind', WorkEntry::DAY)->whereNull('run_id')->orderBy('id')->lockForUpdate()->get() as $e) {
            $rate = Rates::day($table, (string) $e->party_id, $e->day->toDateString());
            $e->forceFill(['rate_id' => $rate?->getKey(), 'rate_paisa' => $rate?->rate_paisa, 'amount_paisa' => Days::worth($rate, Num::parse((string) $e->qty, Num::QTY))]);
            $e->isDirty() && $e->save();
        }
    }

    /** Work not reckoned yet that has its worth from this rate waits again. Called by Rates, which prices it anew. */
    public static function unprice(WorkWageRate $rate): void
    {
        WorkEntry::query()->withoutGlobalScope('business')->standing()->where('rate_id', $rate->getKey())->whereNull('run_id')->where('kind', WorkEntry::PIECE)->update(['amount_paisa' => null, 'rate_paisa' => null, 'per_qty' => null, 'rate_id' => null, 'updated_at' => now()]);
    }

    /**
     * A rate of one person changes what his day has in it, from its first day. A wage by the day: pieces valued with a rate for everybody wait for
     * their worth again (the day has them in it), or no wage by the day any more, or a piece rate of his own: pieces that were in the day do.
     * Without this the same work is paid twice or not at all. $agreed: the rate comes out of an agreement that counts for all open work of this
     * step. Called by Rates, which prices it anew.
     */
    public static function unpriceOf(WorkWageRate $rate, bool $agreed = false): void
    {
        if ($rate->party_id === null) {
            return;
        }

        $open = WorkEntry::query()->withoutGlobalScope('business')->standing()->where('business_id', $rate->business_id)->where('trade', $rate->trade)->where('party_id', $rate->party_id)->where('kind', WorkEntry::PIECE)->whereNull('run_id')->whereNotNull('amount_paisa')->where('day', '>=', $rate->starts_on->toDateString());
        $other = fn (\Closure $which) => WorkWageRate::query()->withoutGlobalScope('business')->where('business_id', $rate->business_id)->where('trade', $rate->trade)->where($which)->select('id');

        if ($agreed) {
            $open->whereRaw("coalesce(lower(step), '') = ?", [Steps::key($rate->step)]);
        } else {
            $open->whereIn('rate_id', $other(fn ($q) => $rate->basis === WorkWageRate::DAY && $rate->rate_paisa > 0 ? $q->whereNull('party_id') : $q->where('basis', WorkWageRate::DAY)));
        }

        $open->update(['amount_paisa' => null, 'rate_paisa' => null, 'per_qty' => null, 'rate_id' => null, 'updated_at' => now()]);
    }

    public static function query(Business $business, string $trade): Builder
    {
        return WorkEntry::query()->withoutGlobalScope('business')->standing()->where('work_entries.business_id', $business->getKey())->where('work_entries.trade', $trade);
    }

    // --------------------------------------------------------------- inside

    /** @param list<array<string, mixed>> $rows @param list<string> $there @return Collection<int, WorkEntry> */
    private static function put(Business $business, string $trade, array $rows, string $userId, array $there): Collection
    {
        Trades::get($trade);
        $ids = array_values(array_unique(array_map(fn (array $r) => strtolower((string) $r['party_id']), $rows)));
        $contracts = People::contracts($business, $trade, $ids);
        $written = $ids === [] ? [] : WorkEntry::query()->withoutGlobalScope('business')->standing()->where('business_id', $business->getKey())->where('trade', $trade)->whereIn('party_id', $ids)->distinct()->pluck('party_id')->map(fn ($id) => (string) $id)->all();
        $goods = array_values(array_unique(array_filter(array_column($rows, 'item_id'))));
        Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', $goods)->count() === count($goods) || throw new WageException('good', [], 'item_id');
        $entries = collect();

        foreach ($rows as $r) {
            $party = strtolower((string) $r['party_id']);
            $contract = (bool) ($r['contract'] ?? false);
            $contract || in_array($party, $there, true) || People::pick($business, $trade, $party, 'party_id');
            // One person is owed on one account in one trade.
            $contract !== isset($contracts[$party]) && in_array($party, $written, true) && throw new WageException('two_ways', ['name' => People::find($business, $party)?->name], 'party_id');
            in_array($r['kind'], WorkEntry::KINDS, true) || throw new \InvalidArgumentException('Unknown kind of work: '.$r['kind']);
            $qty = filled($r['qty'] ?? null) ? Num::parse($r['qty'], Num::QTY) : null;
            ($r['kind'] !== WorkEntry::JOB || $qty !== null) && ($qty ?? 0) <= 0 && throw new WageException('qty', [], 'qty');
            $sum = $r['kind'] === WorkEntry::PIECE ? null : ($r['amount_paisa'] ?? null);
            $r['kind'] === WorkEntry::JOB && $sum !== null && $sum <= 0 && ($r['source_type'] ?? null) !== WorkEntry::BACK && throw new WageException('sum', [], 'amount');
            $e = new WorkEntry;
            $e->forceFill([
                'business_id' => $business->getKey(), 'trade' => $trade, 'party_id' => $party, 'contract' => $contract, 'day' => $r['day'], 'kind' => $r['kind'],
                'source_type' => ($r['source_type'] ?? null) ?: null, 'source_id' => ($r['source_id'] ?? null) ?: null, 'operation_id' => ($r['operation_id'] ?? null) ?: null, 'item_id' => ($r['item_id'] ?? null) ?: null,
                'step' => Steps::clean($r['step'] ?? null), 'qty' => $qty === null ? null : Num::format($qty, Num::QTY), 'share' => ($r['share'] ?? null) ?: null, 'amount_paisa' => $sum, 'words' => filled($r['words'] ?? null) ? mb_substr(trim((string) $r['words']), 0, 120) : null, 'created_by' => $userId,
            ]);
            $entries->push($e);
        }

        self::value($entries->contains(fn (WorkEntry $e) => $e->kind === WorkEntry::PIECE) ? Rates::table($business, $trade) : [], $entries);
        $entries->each->save();

        return $entries;
    }

    /** The worth of pieces of one paper; the same good, step and rate shared by several adds up to the paisa. @param array<string, list<WorkWageRate>> $table @param Collection<int, WorkEntry> $entries */
    private static function value(array $table, Collection $entries): void
    {
        $upTo = [];

        foreach ($entries->where('kind', WorkEntry::PIECE)->whereNull('amount_paisa') as $e) {
            $rate = Rates::piece($table, $e->item_id, $e->step, (string) $e->party_id, $e->day->toDateString());

            if ($rate === null) {
                continue;
            }

            $qty = Num::parse((string) $e->qty, Num::QTY);
            $from = $upTo[$key = $rate->getKey().'|'.$e->item_id.'|'.Steps::key($e->step)] ?? 0;
            $upTo[$key] = $from + $qty;
            $e->forceFill(['rate_id' => $rate->getKey(), 'rate_paisa' => $rate->basis === WorkWageRate::DAY ? null : $rate->rate_paisa, 'per_qty' => $rate->basis === WorkWageRate::DAY ? null : $rate->per_qty, 'amount_paisa' => Rates::worth($rate, $from, $from + $qty)]);
        }
    }

    private static function ofSource(Business $business, string $sourceType, string $sourceId): Builder
    {
        return WorkEntry::query()->withoutGlobalScope('business')->standing()->where('business_id', $business->getKey())->where('source_type', $sourceType)->where('source_id', $sourceId);
    }
}
