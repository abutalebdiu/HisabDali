<?php

namespace App\Modules\Stock\Support;

use App\Models\Business;
use App\Models\JournalEntry;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BooksLock;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Stock\Models\StockEntry;
use App\Modules\Stock\Models\StockEntryLine;
use App\Modules\Stock\Models\StockLocation;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * M09.02 Stock movement papers (number SA-YY-SRV0-NNNN), one item each:
 *
 *  - transfer: from one store to another, two movements with one group, at
 *    the average; no ledger entry (BR-M09.02-03).
 *  - adjust_in: found more; at the average, or at the cost typed when the
 *    item has none (MSG-M09.02-04); Dr stock / Cr 5910.
 *  - adjust_out: found less; at the average; Dr 5910 / Cr stock.
 *  - damage: spoiled or lost; at the average; Dr 5230 / Cr stock.
 *  - count: the counted quantity; the difference from the books becomes an
 *    adjust_in or adjust_out (BR-M09.02-04); no difference → MSG-M09.02-06.
 *
 * A reason of 5–200 characters is needed except for a transfer
 * (MSG-M09.02-02). reverse() undoes a paper (FR-M09.02-04): opposite
 * movements at the original cost and the ledger entry reversed.
 *
 * Data: item_id, store_id, to_store_id (transfer), qty (entered unit; for
 * count the counted quantity), unit_id, rate (optional, per entered unit),
 * reason, date.
 */
final class Adjustments
{
    public static function create(Business $business, string $kind, array $data, string $channel = Posting::ONLINE, ?string $userId = null, ?string $clientUuid = null): StockEntry
    {
        if (! in_array($kind, StockEntry::KINDS, true)) {
            throw new \InvalidArgumentException("Unknown stock paper kind {$kind}");
        }

        $userId ??= Auth::id();
        StockAccounts::ensureBooks($business);
        $date = (string) $data['date'];

        return DB::transaction(function () use ($business, $kind, $data, $channel, $userId, $clientUuid, $date) {
            Posting::assertOpen($business, $date, $channel); // a transfer writes no entry, but the period is closed all the same (M13.20)
            $item = Item::withoutGlobalScope('business')->where('business_id', $business->id)->findOrFail($data['item_id']);
            $store = StockLocation::withoutGlobalScope('business')->where('business_id', $business->id)->findOrFail($data['store_id']);
            $to = $kind === 'transfer'
                ? StockLocation::withoutGlobalScope('business')->where('business_id', $business->id)->findOrFail($data['to_store_id'])
                : null;

            if ($to && $to->id === $store->id) {
                throw new StockException(StockException::SAME_STORE);
            }
            if ($to && $to->isArchived()) {
                throw new StockException(StockException::STORE_ARCHIVED, ['store' => $to->name]);
            }

            $factor = ItemUnits::factor($item, $business, $data['unit_id'] ?? null, $date)
                ?? throw new \InvalidArgumentException('Unit cannot be used for this item.');
            $qty = Num::parse((string) $data['qty'], Num::QTY);
            $qtyBase = Num::toBase($qty, $factor);
            $rate = isset($data['rate']) && $data['rate'] !== '' && $data['rate'] !== null ? Num::parse((string) $data['rate'], Num::RATE) : null;
            $reason = isset($data['reason']) ? trim((string) $data['reason']) : null;

            $counted = null;
            $book = null;
            $type = match ($kind) {
                'transfer' => 'transfer',
                'adjust_in' => 'adjust_in',
                'adjust_out' => 'adjust_out',
                'damage' => 'damage_out',
                'count' => null,
            };

            if ($kind === 'count') {
                BooksLock::take((string) $business->id);
                // Lock the store's balance row while the difference is worked out.
                DB::table('stock_balances')->where('item_id', $item->id)->where('stock_location_id', $store->id)->lockForUpdate()->first();
                $counted = $qtyBase;
                $book = StockService::onHand($item->id, $store->id);
                $difference = $counted - $book;

                if ($difference === 0) {
                    throw new StockException(StockException::NO_DIFFERENCE);
                }

                $type = $difference > 0 ? 'adjust_in' : 'adjust_out';
                $qtyBase = abs($difference);
            }

            $entry = new StockEntry;
            $entry->forceFill([
                'business_id' => $business->id,
                'entry_type' => StockEntry::ADJUSTMENT,
                'kind' => $kind,
                'number' => Numbers::next($business->id, 'stock_entries', 'adjustment', $date),
                'entry_date' => $date,
                'notes' => $reason,
                'status' => StockEntry::POSTED,
                'client_uuid' => $clientUuid,
                'created_by' => $userId,
            ]);
            $entry->save();

            if ($type === 'transfer') {
                $rows = StockService::transfer($business, $item, $store, $to, $qtyBase, $entry, $date,
                    qty: Num::format($qty, 3), unitId: $data['unit_id'], factor: $factor, reason: $reason, channel: $channel,
                    lotId: ($data['lot_id'] ?? null) ?: null);   // M09.03 (batch 7): the lot picked on the form, if any
                $amount = abs((int) $rows[0]->total_cost_paisa);
            } else {
                $line = ['item' => $item, 'store' => $store, 'type' => $type, 'qty_base' => $qtyBase];

                // M09.03 (batch 7, Lots module): the lot picked for a found-less or damaged line, and the
                // "use the expired lot anyway" tick (MSG-M09.03-01). Without them the pick order applies.
                if ($kind !== 'count' && ! empty($data['lot_id'])) {
                    $line += ['lot_id' => (string) $data['lot_id'], 'confirm_expired' => ! empty($data['confirm_expired'])];
                }

                if ($kind === 'count') {
                    $line += ['qty' => Num::format($qtyBase, 3), 'unit_id' => $item->base_unit_id, 'factor' => 1000000];
                } else {
                    $line += ['qty' => Num::format($qty, 3), 'unit_id' => $data['unit_id'], 'factor' => $factor];
                }

                // The cost typed is used only when the item has no average yet (MSG-M09.02-04).
                if ($type === 'adjust_in' && $rate !== null && ! self::hasCost($item)) {
                    $line['total_paisa'] = $kind === 'count'
                        ? Num::amount($qtyBase, Num::mulDiv($rate, 1000000, $factor))
                        : Num::amount($qty, $rate);
                }

                $rows = StockService::move($business, [$line], $entry, $date, $reason, channel: $channel, userId: $userId);
                $amount = abs((int) $rows[0]->total_cost_paisa);
            }

            $entryLine = new StockEntryLine;
            $entryLine->forceFill([
                'stock_entry_id' => $entry->id,
                'business_id' => $business->id,
                'line_no' => 1,
                'item_id' => $item->id,
                'stock_location_id' => $store->id,
                'to_stock_location_id' => $to?->id,
                'qty' => Num::format($qty, 3),
                'unit_id' => $data['unit_id'],
                'factor' => Num::format($factor, 6),
                'qty_base' => Num::format($qtyBase, 3),
                'rate' => $rate === null ? null : Num::format($rate, 4),
                'amount_paisa' => $amount,
                'counted_qty_base' => $counted === null ? null : Num::format($counted, 3),
                'book_qty_base' => $book === null ? null : Num::format($book, 3),
            ]);
            $entryLine->save();

            $journal = null;

            if ($type !== 'transfer' && $amount > 0) {
                $stock = StockAccounts::stockAccount($business, $item);
                $other = StockAccounts::named($type === 'damage_out' ? 'damage' : 'count_difference');
                $lines = $type === 'adjust_in'
                    ? [$stock => ['debit' => $amount], $other => ['credit' => $amount]]
                    : [$other => ['debit' => $amount], $stock => ['credit' => $amount]];

                $journal = Posting::post(
                    business: $business,
                    date: $date,
                    lines: $lines,
                    source: $entry,
                    memo: mb_substr(__('stock.memo.adjustment', ['kind' => __('stock.kinds.'.$kind), 'item' => $item->name, 'number' => $entry->number]), 0, 250),
                    channel: $channel,
                    rule: 'stock.'.$kind.'.v1',
                    userId: $userId,
                );
            }

            $flags = collect($rows)->contains(fn ($r) => $r->shortage) ? ['shortage'] : [];
            $entry->forceFill(['total_paisa' => $amount, 'journal_entry_id' => $journal?->id, 'flags' => $flags])->save();

            Audit::record('core.inventory.movement.created', $entry,
                summary: __('stock.movement.saved', ['kind' => __('stock.kinds.'.$kind), 'item' => $item->name, 'qty' => StockQty::text($item, Num::format($qtyBase, 3), $business)]),
                meta: ['kind' => $kind, 'amount_paisa' => $amount, 'reason' => $reason],
                business: $business);

            return $entry;
        });
    }

    /** Does the item have a known cost (an average or a last average)? */
    public static function hasCost(Item $item): bool
    {
        $row = DB::table('item_costs')->where('item_id', $item->id)->first();

        return $row && ((float) $row->qty_on_hand > 0 || $row->avg_unit_cost !== null);
    }

    /**
     * Reverse a stock paper (opening or adjustment): opposite movements at
     * the original cost, the ledger entry reversed, the paper marked
     * reversed (FR-M09.02-04, MSG-M09.02-08). Online, a reversal that would
     * take stock below zero is refused like any out-movement.
     */
    public static function reverse(StockEntry $entry, string $reason, string $channel = Posting::ONLINE, ?string $userId = null): StockEntry
    {
        $userId ??= Auth::id();
        $reason = trim($reason);

        return DB::transaction(function () use ($entry, $reason, $channel, $userId) {
            \App\Modules\FactoryOrders\Support\FactoryRuns::entryAsked((string) $entry->getKey()); // batch 41 (M70.02): a paper of spoilt production locks its order first
            \App\Modules\BrickGoods\Support\WorthKeeper::entryAsked((string) $entry->getKey(), $userId); // batch 45 (M72.04): bricks whose worth was put right since
            $entry = StockEntry::withoutGlobalScope('business')->whereKey($entry->id)->lockForUpdate()->firstOrFail();

            if ($entry->isReversed()) {
                throw new StockException(StockException::ALREADY_REVERSED, ['number' => $entry->number]);
            }

            $business = Business::findOrFail($entry->business_id);
            $today = now('Asia/Dhaka')->toDateString();

            StockService::reverse($business, $entry, $today, $reason, channel: $channel, userId: $userId);

            if ($entry->journal_entry_id) {
                $journal = JournalEntry::withoutGlobalScope('business')->find($entry->journal_entry_id);
                if ($journal) {
                    Posting::reverse($journal, $reason, $channel, $userId);
                }
            }

            $entry->forceFill([
                'status' => StockEntry::REVERSED,
                'reversed_on' => $today,
                'reversal_reason' => $reason,
                'reversed_by' => $userId,
                'reversed_at' => now(),
            ])->save();

            \App\Modules\Serials\Support\SerialBook::entryUndone((string) $entry->getKey()); // batch 38 (M63.01): the piece this paper took off is there again
            \App\Modules\FactoryOrders\Support\FactoryRuns::entryUndone($entry, $reason, $userId); // batch 41 (M70.02): the production it belongs to is taken back too
            \App\Modules\BrickGoods\Support\WorthKeeper::entryUndone($entry, $userId); // batch 45 (M72.04): bricks come back at what they are worth now

            Audit::record('core.inventory.voucher.reversed', $entry,
                summary: __('stock.voucher.reversed', ['number' => $entry->number]),
                meta: ['reason' => $reason, 'amount_paisa' => $entry->total_paisa],
                business: $business);

            return $entry;
        });
    }
}
