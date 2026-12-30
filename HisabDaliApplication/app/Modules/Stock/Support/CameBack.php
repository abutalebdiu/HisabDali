<?php

namespace App\Modules\Stock\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Stock\Models\CostAdjustment;
use App\Modules\Stock\Models\StockMovement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M13.07 Goods that had gone and are here again: a sale taken back, goods
 * returned, a paper of the stock (damaged, counted) or a use undone, and the
 * other way round, a return undone. The engine moves them at the cost of the
 * day they went (BR-M13.07-10). Two things may have happened since that this
 * cost knows nothing of; StockService asks here after every such movement, in
 * the same transaction and with the item_costs rows locked:
 *
 *  1. The crop cycle they came from was completed, and what a harvest had
 *     cost was put right on what lay in the store that day (Costing, the
 *     true-up). The rule: the true-up is what it would have been had these
 *     goods been there. The difference goes between the stock and 5900 of the
 *     cycle, as the true-up itself did. Goods that left before the first
 *     harvest of the cycle are not of it and take no share.
 *  2. They were sold when the stock was at or below nothing, and the
 *     difference to what the goods cost that came in later went to 5910
 *     (BR-M13.07-09). The rule: 5910 holds what it would hold had the goods
 *     that are here again never gone, everything else having moved at the cost
 *     it did move at (difference()). Nothing came in yet: no difference.
 *     Goods that stay are never worth less than nothing: where others were
 *     sold at a higher cost than theirs, they are worth what they came back at
 *     (nothing, when goods went), and 5910 holds the rest until those others
 *     are undone too.
 *
 * A cycle that is opened again gives its true-up back out of what still lies
 * there; what was sold since took its share into the cost of goods sold, and
 * gives it back when it comes back itself (reopened(), soldShare()).
 *
 * All work out what should stand and write only what is missing to it, so
 * asking twice changes nothing, parts add up to the paisa, and when all is
 * undone nothing is left. Where the stock has not that much worth any more,
 * because the goods went on since, the rest is cost of goods sold. An ordinary
 * sale or purchase never comes here; the others cost one look at the index of
 * cost_adjustments. Added by hand (batch 46).
 */
final class CameBack
{
    /**
     * @param  list<StockMovement>  $rows  what the engine just wrote
     * @param  array<string, array{qty: int, value: int, rate: ?int, dirty: bool}>  $costs  the locked item_costs, changed here
     * @param  array<string, true>  $short  items of which goods came back while the books had nothing, or less, of them
     */
    public static function settle(Business $business, array $rows, array &$costs, string $date, array $short = []): void
    {
        $last = [];

        foreach ($rows as $row) {
            if ($row->transfer_group_id === null && ($row->reverses_movement_id !== null || $row->movement_type === 'sale_return_in')) {
                $last[(string) $row->item_id] = $row;
            }
        }

        if ($last === []) {
            return;
        }

        // Every change of worth of these items; what bricks put right (M72.04) is not this class's.
        $known = DB::table('cost_adjustments')->whereIn('item_id', array_keys($last))->where('status', 'posted')->orderBy('id')
            ->where(fn ($q) => $q->whereIn('kind', [CostAdjustment::TRUE_UP, CostAdjustment::SHORTAGE])->orWhereNotNull('inputs->reopened'))
            ->get(['id', 'item_id', 'kind', 'operation_id', 'amount_paisa', 'inputs'])->groupBy('item_id');
        ksort($last);
        $date = min($date, Carbon::now('Asia/Dhaka')->toDateString());

        foreach ($last as $itemId => $row) {
            $mine = $known->get($itemId, collect());
            $trueUps = $mine->where('kind', CostAdjustment::TRUE_UP);
            $reopened = $mine->where('kind', CostAdjustment::PUT_RIGHT);
            $shortages = $mine->where('kind', CostAdjustment::SHORTAGE);

            $cost = &$costs[$itemId];
            // What others took cost more than the goods that are here again: the few that stay would be worth less than nothing.
            $under = fn (): bool => $cost['qty'] > 0 && $cost['value'] < 0;

            if ($mine->isEmpty() && ! isset($short[$itemId]) && ! $under()) {
                continue;
            }

            $item = Item::withoutGlobalScope('business')->findOrFail($itemId);
            $moves = ValueReplay::moves((string) $business->getKey(), $itemId);

            foreach ($reopened as $rest) {
                self::soldShare($business, $item, $rest, $moves, $cost, $date);
            }

            foreach ($trueUps as $trueUp) {
                self::cropShare($business, $item, $trueUp, $moves, $cost, $date);
            }

            if ($shortages->isNotEmpty() || isset($short[$itemId]) || $under()) {
                $worth = DB::table('cost_adjustments')->where('item_id', $itemId)->where('status', 'posted')->whereIn('kind', [CostAdjustment::TRUE_UP, CostAdjustment::PUT_RIGHT])->pluck('amount_paisa', 'id')->all();
                $change = (int) $shortages->sum('amount_paisa') - self::difference($moves, $worth);
                $change = self::bounded($cost['qty'], $cost['value'], $change);

                if ($cost['qty'] > 0 && $cost['value'] + $change < 0) {
                    $q = Num::parse((string) $row->qty_base, Num::QTY);
                    $change = ($q > 0 ? Num::amount(min($q, $cost['qty']), Num::parse((string) $row->unit_cost, Num::RATE)) : 0) - $cost['value'];
                }

                if ($change !== 0) {
                    self::worth($cost, $change);
                    StockService::postRevaluation($business, $item, $row, -$change, $date, ['came_back' => true]);
                }
            }

            unset($cost, $under);
        }
    }

    /**
     * The cycle is open again: Costing::reopenCycle has taken the entry of its
     * true-up back; here go the shares it gave to goods that came back. What of
     * all that lies in the store no more went with what was sold since, so that
     * part comes back out of the cost of goods sold. The item_costs row is locked.
     *
     * @return int paisa the stock changes by, the true-up itself with it
     */
    public static function reopened(Business $business, CostAdjustment $trueUp, string $reason, ?string $userId): int
    {
        $rows = self::shares((string) $trueUp->operation_id, (string) $trueUp->getKey());
        $pool = (int) $trueUp->amount_paisa + (int) $rows->sum('amount_paisa');

        foreach ($rows as $row) {
            $entry = Posting::reverse((string) $row->journal_entry_id, $reason, Posting::SYSTEM, $userId);
            self::keep($row, -(int) $row->amount_paisa, ['undoes' => (string) $row->getKey()], $entry->entry_date->toDateString(), (string) $entry->getKey());
        }

        $cost = DB::table('item_costs')->where('item_id', $trueUp->item_id)->first();

        if ($pool === 0 || $cost === null) {
            return 0;
        }

        $moves = ValueReplay::moves((string) $business->getKey(), (string) $trueUp->item_id);
        [$onHand, $back] = self::sinceThen($moves, (string) $trueUp->getKey(), (string) $trueUp->operation_id);
        $now = Num::parse((string) $cost->qty_on_hand, Num::QTY);
        $had = max(0, min($onHand + $back, (int) ($trueUp->inputs['H_total'] ?? 0)));
        // As at the completion: what lies there is of this cycle as far as it can be.
        $there = $had === 0 ? 0 : Num::mulDiv($pool, max(0, min($now, $had)), $had);
        $rest = $pool + self::bounded($now, (int) $cost->value_paisa, -$there);

        if ($rest !== 0) {
            $sold = -array_sum(self::cameBetween($moves, (string) $trueUp->getKey()));
            $row = self::keep($trueUp, $rest, ['reopened' => (string) $trueUp->getKey(), 'qty' => $sold], Carbon::now('Asia/Dhaka')->toDateString());
            self::post($business, Item::withoutGlobalScope('business')->findOrFail($trueUp->item_id), $row, $rest, 0);
        }

        return $rest - $pool;
    }

    /**
     * What an item should have on 5910 for goods that went when there were
     * none: its movements once more, without those that were undone and less
     * what was returned, everything at the cost it really had. Whatever is
     * left on an empty store belongs there too.
     *
     * @param  list<object>  $moves  of ValueReplay::moves()
     * @param  array<string, int>  $worth  changes of worth without a movement: cost_adjustments id => paisa
     */
    public static function difference(array $moves, array $worth): int
    {
        $qty = $cost = $outs = [];

        foreach ($moves as $m) {
            $id = (string) $m->id;
            [$q, $c] = [Num::parse((string) $m->qty_base, Num::QTY), (int) $m->total_cost_paisa];

            if ($m->reverses_movement_id !== null && isset($qty[$m->reverses_movement_id])) {
                $qty[$m->reverses_movement_id] += $q;
                $cost[$m->reverses_movement_id] += $c;

                continue;
            }

            [$qty[$id], $cost[$id]] = [$q, $c];
            $m->movement_type !== 'sale_out' || $outs[(string) $m->source_id][] = $id;
        }

        foreach ($moves as $m) {
            $id = (string) $m->id;

            if ($m->movement_type !== 'sale_return_in' || ($qty[$id] ?? 0) <= 0) {
                continue;
            }

            // What the sale took last comes back first.
            foreach (array_reverse($outs[(string) $m->ref_voucher_id] ?? []) as $out) {
                $take = min($qty[$id], max(0, -$qty[$out]));

                if ($take > 0) {
                    $paisa = Num::mulDiv($cost[$id], $take, $qty[$id]);
                    $qty[$out] += $take;
                    $cost[$out] += $paisa;
                    $qty[$id] -= $take;
                    $cost[$id] -= $paisa;
                }

                if ($qty[$id] === 0) {
                    break;
                }
            }
        }

        // Ids are given in the order of writing, those of movements and of changes of worth alike.
        $all = $cost + $worth;
        ksort($all, SORT_STRING);
        [$there, $value, $sum] = [0, 0, 0];

        foreach ($all as $id => $paisa) {
            $q = $qty[$id] ?? 0;
            $d = $q > 0 ? CostMath::shortageDifference($there, $value, $q, (int) $paisa) : 0;
            $there += $q;
            $value += (int) $paisa - $d;
            $sum += $d;
        }

        return $there === 0 ? $sum + $value : $sum;
    }

    // ------------------------------------------------------------------ steps

    /** @param list<object> $moves @param array{qty: int, value: int, rate: ?int, dirty: bool} $cost */
    private static function cropShare(Business $business, Item $item, object $trueUp, array $moves, array &$cost, string $date): void
    {
        $inputs = (array) json_decode((string) $trueUp->inputs, true);
        [$r, $harvested] = [(int) ($inputs['R'] ?? 0), (int) ($inputs['H_total'] ?? 0)];

        if ($r === 0 || $harvested <= 0) {
            return;
        }

        [$onHand, $back] = self::sinceThen($moves, (string) $trueUp->id, (string) $trueUp->operation_id);
        $part = fn (int $q) => CostMath::trueUp($r, 0, $q, $harvested)[0];
        $target = $part($onHand + $back) - $part($onHand);
        $rows = self::shares((string) $trueUp->operation_id, (string) $trueUp->id);
        $full = $target - (int) $rows->sum(fn ($s) => (int) $s->inputs['full']);
        $stock = self::bounded($cost['qty'], $cost['value'], $target - (int) $rows->sum('amount_paisa'));

        if ($full !== 0 || $stock !== 0) {
            $row = self::keep(self::like($business, $item, $trueUp), $stock, ['true_up' => (string) $trueUp->id, 'full' => $full], $date);
            self::post($business, $item, $row, $stock, $full);
            self::worth($cost, $stock);
        }
    }

    /**
     * Goods sold between a true-up and the reopening of its cycle carry their
     * share of it; when they come back it does not belong to them any more.
     *
     * @param  list<object>  $moves
     * @param  array{qty: int, value: int, rate: ?int, dirty: bool}  $cost
     */
    private static function soldShare(Business $business, Item $item, object $rest, array $moves, array &$cost, string $date): void
    {
        $inputs = (array) json_decode((string) $rest->inputs, true);
        $sold = (int) ($inputs['qty'] ?? 0);

        if ($sold <= 0) {
            return;
        }

        $back = max(0, min($sold, array_sum(self::cameBetween($moves, (string) $inputs['reopened'], (string) $rest->id))));
        $done = (int) DB::table('cost_adjustments')->where('operation_id', $rest->operation_id)->where('kind', CostAdjustment::PUT_RIGHT)->where('inputs->of', (string) $rest->id)->sum('amount_paisa');
        $stock = self::bounded($cost['qty'], $cost['value'], -Num::mulDiv((int) $rest->amount_paisa, $back, $sold) - $done);

        if ($stock !== 0) {
            $row = self::keep(self::like($business, $item, $rest), $stock, ['of' => (string) $rest->id], $date);
            self::post($business, $item, $row, $stock, 0);
            self::worth($cost, $stock);
        }
    }

    /** The entry of a row: what the stock takes, against what the cycle gives up (5900) and, for the rest, the cost of goods sold. */
    private static function post(Business $business, Item $item, CostAdjustment $row, int $stock, int $full): void
    {
        $cycle = Operation::withoutGlobalScope('business')->findOrFail($row->operation_id);
        $by = array_filter([StockAccounts::stockAccount($business, $item) => $stock, StockAccounts::named('crop_cost_moved') => -$full, (string) config('hisabdali.sales.accounts.cogs', '5010') => $full - $stock]);

        $entry = Posting::post(
            business: $business,
            date: $row->adjusted_on->toDateString(),
            lines: array_map(fn (int $paisa) => $paisa > 0 ? ['debit' => $paisa] : ['credit' => -$paisa], $by),
            source: $row,
            dimensions: ['operation_id' => $cycle->getKey(), 'asset_id' => $cycle->asset_id],
            memo: mb_substr(__('stock.memo.crop_back', ['cycle' => $cycle->title, 'item' => $item->name]), 0, 250),
            channel: Posting::SYSTEM,
            rule: 'stock.crop_back.v1',
        );

        $row->forceFill(['journal_entry_id' => $entry?->getKey(), 'adjusted_on' => $entry?->entry_date ?? $row->adjusted_on])->save();
    }

    /**
     * How much lay in the stores when a cycle was completed, and how much of
     * what had gone by then, after its first harvest, is here again (less than
     * nothing: more had come than is true).
     *
     * @param  list<object>  $moves
     * @return array{0: int, 1: int}
     */
    private static function sinceThen(array $moves, string $then, string $operationId): array
    {
        [$onHand, $back, $first] = [0, 0, null];

        foreach (self::rooted($moves) as [$m, $q, $root, $from]) {
            $id = (string) $m->id;
            $m->movement_type === 'harvest_in' && (string) $m->operation_id === $operationId && $first ??= $id;

            if (strcmp($id, $then) < 0) {
                $onHand += $q;
            } elseif ($from !== $id && $first !== null && strcmp($from, $then) < 0 && strcmp($from, $first) > 0 && ! ($root->movement_type === 'harvest_in' && (string) $root->operation_id === $operationId)) {
                $back += $q;
            }
        }

        return [$onHand, $back];
    }

    /** What went after $from, less what of it came back; with $until: only what came back after it of what went before it. @param list<object> $moves @return list<int> quantities, signed */
    private static function cameBetween(array $moves, string $from, ?string $until = null): array
    {
        $out = [];

        foreach (self::rooted($moves) as [$m, $q, $root, $first]) {
            if (strcmp($first, $from) > 0 && ($first !== (string) $root->id || (float) $root->qty_base < 0) && ($until === null || (strcmp((string) $m->id, $until) > 0 && strcmp($first, $until) < 0))) {
                $out[] = $q;
            }
        }

        return $out;
    }

    /** Every movement with where it began: the sale of a return, what a reversal took back. @param list<object> $moves @return iterable<array{0: object, 1: int, 2: object, 3: string}> the movement, its quantity, what it takes back in the end, and the id of the first of all */
    private static function rooted(array $moves): iterable
    {
        $by = $sale = [];

        foreach ($moves as $m) {
            $by[(string) $m->id] = $root = $m;
            $m->movement_type !== 'sale_out' || $sale[(string) $m->source_id] ??= (string) $m->id;

            while ($root->reverses_movement_id !== null && isset($by[$root->reverses_movement_id])) {
                $root = $by[$root->reverses_movement_id];
            }

            yield [$m, Num::parse((string) $m->qty_base, Num::QTY), $root, $root->movement_type === 'sale_return_in' ? ($sale[(string) $root->ref_voucher_id] ?? (string) $root->id) : (string) $root->id];
        }
    }

    /** What a true-up gave to goods that came back: amount_paisa went to the stock, full left the cycle. @return Collection<int, CostAdjustment> */
    private static function shares(string $operationId, string $trueUpId): Collection
    {
        return CostAdjustment::withoutGlobalScope('business')->where('operation_id', $operationId)->where('kind', CostAdjustment::PUT_RIGHT)->where('inputs->true_up', $trueUpId)->orderBy('id')->get();
    }

    /** @param array<string, mixed> $inputs */
    private static function keep(CostAdjustment $of, int $stock, array $inputs, string $date, ?string $entryId = null): CostAdjustment
    {
        $row = new CostAdjustment;
        $row->forceFill([
            'business_id' => $of->business_id, 'kind' => CostAdjustment::PUT_RIGHT, 'operation_id' => $of->operation_id, 'item_id' => $of->item_id,
            'adjusted_on' => $date, 'amount_paisa' => $stock, 'inputs' => $inputs, 'status' => 'posted', 'journal_entry_id' => $entryId,
        ])->save();

        return $row;
    }

    private static function like(Business $business, Item $item, object $row): CostAdjustment
    {
        return (new CostAdjustment)->forceFill(['business_id' => $business->getKey(), 'operation_id' => $row->operation_id, 'item_id' => $item->getKey()]);
    }

    /** As much of a change as the stock can take: goods that are there are never worth less than nothing, and none are worth nothing. */
    private static function bounded(int $qty, int $value, int $change): int
    {
        return match (true) {
            $change < 0 && $qty >= 0 => min(0, max($change, -$value)),
            $change > 0 && $qty <= 0 => max(0, min($change, -$value)),
            default => $change,
        };
    }

    /** @param array{qty: int, value: int, rate: ?int, dirty: bool} $cost */
    private static function worth(array &$cost, int $change): void
    {
        $cost['value'] += $change;
        $cost['rate'] = CostMath::average($cost['qty'], $cost['value']) ?? $cost['rate'];
        $cost['dirty'] = true;
    }
}
