<?php

namespace App\Modules\WorkWages\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Support\Num;
use App\Modules\WorkWages\Models\WorkEntry;
use App\Modules\WorkWages\Models\WorkWageRate;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * M70.03, M71.03, M72.03 What a business pays for work: the only writer of
 * work_wage_rates. By the piece (for so many), for one good or all, one step
 * or all, one person or everybody; or by the day, for one person. For a
 * piece of work one rate counts, the narrowest: a rate of the person before
 * one of the good before one of the step before one for all, the newest that
 * has begun; ৳0 ends a rate from that day. Who is paid by the day gets
 * nothing more for pieces, unless there is a piece rate of his own; open
 * pieces follow when either is written later (Entries::unpriceOf). A rate
 * that was reckoned with is not changed any more: a new one from a new day
 * takes its place. The software proposes no rate, and no sum goes into the
 * change log. Added by hand (batch 42).
 */
final class Rates
{
    /** @return Collection<int, WorkWageRate> by good, step and person, the newest first */
    public static function of(Business $business, string $trade): Collection
    {
        $name = fn (WorkWageRate $r) => [$r->basis === WorkWageRate::DAY, $r->item !== null, (string) $r->item?->name, (string) $r->step, (string) $r->party?->name];

        return self::query($business, $trade)->with(['item.baseUnit', 'party:id,name'])->get()->sort(fn ($a, $b) => [$name($a), $b->starts_on->toDateString()] <=> [$name($b), $a->starts_on->toDateString()])->values();
    }

    /** All rates ready to be asked. @return array<string, list<WorkWageRate>> newest first */
    public static function table(Business $business, string $trade): array
    {
        $out = [];

        foreach (self::query($business, $trade)->orderByDesc('starts_on')->get() as $r) {
            $out[self::key($r->basis, $r->party_id, $r->item_id, $r->step)][] = $r;
        }

        return $out;
    }

    /** The rate of a piece of work, or null. @param array<string, list<WorkWageRate>> $table */
    public static function piece(array $table, ?string $itemId, ?string $step, string $partyId, string $day): ?WorkWageRate
    {
        return self::narrowest($table, $itemId, $step, [$partyId], $day)
            // Paid by the day: the day has it in it.
            ?? self::day($table, $partyId, $day)
            ?? self::narrowest($table, $itemId, $step, [null], $day);
    }

    /** What somebody gets for a day, or null. @param array<string, list<WorkWageRate>> $table */
    public static function day(array $table, string $partyId, string $day): ?WorkWageRate
    {
        return self::running($table[self::key(WorkWageRate::DAY, $partyId, null, null)] ?? [], $day);
    }

    /**
     * What a number of pieces is worth: from piece $from to piece $to of the same work, so that the parts of several add up to the paisa.
     *
     * @param  int  $from  thousandths
     * @param  int  $to  thousandths
     */
    public static function worth(WorkWageRate $rate, int $from, int $to): int
    {
        if ($rate->basis === WorkWageRate::DAY) {
            return 0;
        }

        $per = Num::parse((string) $rate->per_qty, Num::QTY);

        return Num::mulDiv($rate->rate_paisa, $to, $per) - Num::mulDiv($rate->rate_paisa, $from, $per);
    }

    /**
     * Work that waited for a rate gets its worth when this one fits; work not reckoned yet that was valued with this very rate follows it.
     *
     * @param  array{item_id?: ?string, step?: ?string, party_id?: ?string, basis: string, per_qty?: ?string, rate_paisa: int, starts_on: string, note?: ?string, contract?: bool}  $data  contract: the caller vouches for the person (a sardar)
     *
     * @throws WageException good, hr_off, person, per_qty, day_one, rate_there, rate_used
     */
    public static function save(Business $business, string $trade, ?WorkWageRate $rate, array $data, string $userId): WorkWageRate
    {
        return WageBook::locked($business, $trade, function () use ($business, $trade, $rate, $data, $userId) {
            $row = $rate === null ? new WorkWageRate : self::query($business, $trade)->findOrFail($rate->getKey());
            $row->exists && self::mustBeFree($row);
            $piece = $data['basis'] === WorkWageRate::PIECE;
            $facts = ['item_id' => ($data['item_id'] ?? null) ?: null, 'step' => Steps::clean($data['step'] ?? null), 'party_id' => ($data['party_id'] ?? null) ?: null];
            $facts['item_id'] === null || Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($facts['item_id'])->exists() || throw new WageException('good', [], 'item_id');
            // One of the staff, a sardar, or who stood there before: without HR no new worker gets a rate (the owner's rule of 29 Dec 2026).
            $facts['party_id'] === null || ($data['contract'] ?? false) || ($row->exists && (string) $row->party_id === strtolower($facts['party_id']))
                || isset(People::contractors($business, $trade)[strtolower($facts['party_id'])]) || People::pick($business, $trade, $facts['party_id'], 'party_id');
            $piece && Num::parse((string) ($data['per_qty'] ?? ''), Num::QTY) <= 0 && throw new WageException('per_qty', [], 'per_qty');
            ! $piece && $facts['party_id'] === null && throw new WageException('day_one', [], 'party_id');
            $piece || $facts = ['item_id' => null, 'step' => null] + $facts;
            self::same($business, $trade, $data['basis'], $facts, $data['starts_on'])->when($row->exists, fn ($q) => $q->whereKeyNot($row->getKey()))->exists() && throw new WageException('rate_there', [], 'starts_on');
            $new = ! $row->exists;
            $row->forceFill($facts + ['business_id' => $business->getKey(), 'trade' => $trade, 'basis' => $data['basis'], 'per_qty' => $piece ? $data['per_qty'] : null, 'rate_paisa' => $data['rate_paisa'], 'starts_on' => $data['starts_on'], 'note' => $data['note'] ?? null] + ($new ? ['created_by' => $userId] : []))->save();
            $row->load(['item', 'party']);
            Audit::record(Trades::get($trade)['area'].'.wage.rate_'.($new ? 'created' : 'updated'), $row, summary: __('work_wages.audit.rate_'.($new ? 'created' : 'updated'), ['what' => $row->auditLabel()], 'bn'), business: $business);
            $new || Entries::unprice($row);
            Entries::unpriceOf($row);
            Entries::price($business, $trade);

            return $row;
        });
    }

    /**
     * As save(), for a rate that comes out of an agreement: the one of the same person, work and day is changed as long as nothing was reckoned with it.
     *
     * @param  array{item_id?: ?string, step?: ?string, party_id?: ?string, basis: string, per_qty?: ?string, rate_paisa: int, starts_on: string, note?: ?string, contract?: bool}  $data
     *
     * @throws WageException good, hr_off, person, per_qty, day_one, rate_used
     */
    public static function put(Business $business, string $trade, array $data, string $userId): WorkWageRate
    {
        return WageBook::locked($business, $trade, function () use ($business, $trade, $data, $userId) {
            $there = self::same($business, $trade, $data['basis'], ['item_id' => ($data['item_id'] ?? null) ?: null, 'step' => Steps::clean($data['step'] ?? null), 'party_id' => ($data['party_id'] ?? null) ?: null], $data['starts_on'])->first();

            if ($there !== null && $there->rate_paisa === $data['rate_paisa'] && Num::parse((string) $there->per_qty, Num::QTY) === Num::parse((string) ($data['per_qty'] ?? ''), Num::QTY)) {
                return $there;
            }

            $rate = self::save($business, $trade, $there, $data, $userId);
            // Written after the first work: what was agreed counts for that too, not the rate of the season before.
            Entries::unpriceOf($rate, true);
            Entries::price($business, $trade);

            return $rate;
        });
    }

    /** A rate out of an agreement begins on another day, because the season does; what was reckoned stays as it is, open work is valued anew. Nothing happens when one stands on that day already. */
    public static function move(WorkWageRate $rate, string $day): void
    {
        $business = Business::query()->findOrFail($rate->business_id);
        WageBook::locked($business, $rate->trade, function () use ($business, $rate, $day) {
            $facts = ['item_id' => $rate->item_id, 'step' => $rate->step, 'party_id' => $rate->party_id];

            if (self::same($business, $rate->trade, $rate->basis, $facts, $day)->exists()) {
                return;
            }

            $rate->forceFill(['starts_on' => $day])->save();
            Audit::record(Trades::get($rate->trade)['area'].'.wage.rate_updated', $rate, summary: __('work_wages.audit.rate_updated', ['what' => $rate->load(['item', 'party'])->auditLabel()], 'bn'), business: $business);
            Entries::unprice($rate);
            Entries::unpriceOf($rate, true);
            Entries::price($business, $rate->trade);
        });
    }

    /** @throws WageException rate_used */
    public static function delete(WorkWageRate $rate): void
    {
        $business = Business::query()->findOrFail($rate->business_id);
        WageBook::locked($business, $rate->trade, function () use ($business, $rate) {
            self::mustBeFree($rate);
            Audit::record(Trades::get($rate->trade)['area'].'.wage.rate_deleted', $rate, summary: __('work_wages.audit.rate_deleted', ['what' => $rate->load('item')->auditLabel()], 'bn'), business: $business);
            Entries::unprice($rate);
            $rate->delete();
            Entries::price($business, $rate->trade);
        });
    }

    /** Was something reckoned with it? */
    public static function used(WorkWageRate $rate): bool
    {
        return WorkEntry::query()->withoutGlobalScope('business')->where('rate_id', $rate->getKey())->whereNotNull('run_id')->exists();
    }

    /** Which of these were reckoned with. @param list<string> $rateIds @return array<string, true> */
    public static function usedOf(array $rateIds): array
    {
        return WorkEntry::query()->withoutGlobalScope('business')->whereIn('rate_id', $rateIds)->whereNotNull('run_id')->distinct()->pluck('rate_id')->mapWithKeys(fn ($id) => [(string) $id => true])->all();
    }

    public static function query(Business $business, string $trade): Builder
    {
        Trades::get($trade);

        return WorkWageRate::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('trade', $trade);
    }

    private static function mustBeFree(WorkWageRate $rate): void
    {
        self::used($rate) && throw new WageException('rate_used', [], 'form');
    }

    /** @param array{item_id: ?string, step: ?string, party_id: ?string} $facts */
    private static function same(Business $business, string $trade, string $basis, array $facts, string $day): Builder
    {
        $q = self::query($business, $trade)->where('basis', $basis)->whereDate('starts_on', $day);

        foreach (['item_id', 'party_id'] as $column) {
            $facts[$column] === null ? $q->whereNull($column) : $q->where($column, $facts[$column]);
        }

        return $q->whereRaw("coalesce(lower(step), '') = lower(?)", [(string) $facts['step']]);
    }

    /** @param array<string, list<WorkWageRate>> $table @param list<?string> $parties */
    private static function narrowest(array $table, ?string $itemId, ?string $step, array $parties, string $day): ?WorkWageRate
    {
        foreach ($parties as $party) {
            foreach (array_unique([$itemId, null]) as $item) {
                foreach (array_unique([Steps::clean($step), null]) as $s) {
                    // Ended: the next one that is less particular.
                    if (($rate = self::running($table[self::key(WorkWageRate::PIECE, $party, $item, $s)] ?? [], $day)) !== null) {
                        return $rate;
                    }
                }
            }
        }

        return null;
    }

    /** @param list<WorkWageRate> $rates newest first */
    private static function running(array $rates, string $day): ?WorkWageRate
    {
        foreach ($rates as $rate) {
            if ($rate->starts_on->toDateString() <= $day) {
                return $rate->rate_paisa > 0 ? $rate : null;
            }
        }

        return null;
    }

    private static function key(string $basis, ?string $partyId, ?string $itemId, ?string $step): string
    {
        return $basis.'|'.strtolower((string) $partyId).'|'.strtolower((string) $itemId).'|'.Steps::key($step);
    }
}
