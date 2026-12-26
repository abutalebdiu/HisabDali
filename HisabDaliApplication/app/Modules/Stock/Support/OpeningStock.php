<?php

namespace App\Modules\Stock\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Stock\Models\StockEntry;
use App\Modules\Stock\Models\StockEntryLine;
use App\Modules\Stock\Models\StockLocation;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * M09.01 Opening stock (শুরুর মজুদ): one paper (stock_entries, type
 * opening, number OS-YY-SRV0-NNNN) with up to 50 lines; each line makes an
 * "opening" movement at its own price, and the paper posts one entry
 * Dr stock account(s) / Cr 3030 Opening balance equity (BR-M13.07-05,
 * FR-M09.01-03).
 *
 * Lines: ['item_id', 'store_id', 'qty' (in the entered unit), 'unit_id',
 * 'rate' (price per entered unit), and 'new_lot' ['lot_no', 'expires_on'] when
 * known (batch 36)]. warnings() finds MSG-M09.01-06 (the
 * same item and store already has opening stock) and MSG-M09.01-07 (zero
 * price); the form asks for a tick before create() is called.
 */
final class OpeningStock
{
    /**
     * @param  list<array{item_id: string, store_id: string, qty: string, unit_id: string, rate: string}>  $lines
     * @return array{duplicates: list<string>, zero: list<string>}
     */
    public static function warnings(Business $business, array $lines): array
    {
        $duplicates = [];
        $zero = [];

        foreach ($lines as $line) {
            $item = Item::withoutGlobalScope('business')->where('business_id', $business->id)->find($line['item_id'] ?? null);
            $store = StockLocation::withoutGlobalScope('business')->where('business_id', $business->id)->find($line['store_id'] ?? null);

            if (! $item || ! $store) {
                continue;
            }

            $earlier = StockEntryLine::withoutGlobalScope('business')
                ->join('stock_entries', 'stock_entries.id', '=', 'stock_entry_lines.stock_entry_id')
                ->where('stock_entries.business_id', $business->id)
                ->where('stock_entries.entry_type', StockEntry::OPENING)
                ->where('stock_entries.status', StockEntry::POSTED)
                ->where('stock_entry_lines.item_id', $item->id)
                ->where('stock_entry_lines.stock_location_id', $store->id)
                ->orderByDesc('stock_entries.entry_date')
                ->value('stock_entries.entry_date');

            if ($earlier) {
                $duplicates[] = __('stock.opening.exists_warning', [
                    'item' => $item->name, 'store' => $store->name, 'date' => Display::date(\Illuminate\Support\Carbon::parse($earlier)),
                ]);
            }

            if (Num::parse((string) ($line['rate'] ?? '0'), Num::RATE) === 0) {
                $zero[] = $item->name;
            }
        }

        return ['duplicates' => $duplicates, 'zero' => $zero];
    }

    /** @param  list<array{item_id: string, store_id: string, qty: string, unit_id: string, rate: string}>  $lines */
    public static function create(
        Business $business,
        array $lines,
        string $date,
        ?string $notes = null,
        string $channel = Posting::ONLINE,
        ?string $userId = null,
        ?string $clientUuid = null,
        bool $audit = true,
    ): StockEntry {
        $userId ??= Auth::id();
        StockAccounts::ensureBooks($business);

        return DB::transaction(function () use ($business, $lines, $date, $notes, $channel, $userId, $clientUuid, $audit) {
            $entry = new StockEntry;
            $entry->forceFill([
                'business_id' => $business->id,
                'entry_type' => StockEntry::OPENING,
                'number' => Numbers::next($business->id, 'stock_entries', 'opening', $date),
                'entry_date' => $date,
                'notes' => $notes,
                'status' => StockEntry::POSTED,
                'client_uuid' => $clientUuid,
                'created_by' => $userId,
            ]);
            $entry->save();

            $moves = [];
            $byAccount = [];
            $total = 0;

            foreach (array_values($lines) as $i => $line) {
                $item = Item::withoutGlobalScope('business')->where('business_id', $business->id)->findOrFail($line['item_id']);
                $store = StockLocation::withoutGlobalScope('business')->where('business_id', $business->id)->findOrFail($line['store_id']);
                $factor = ItemUnits::factor($item, $business, $line['unit_id'] ?? null, $date)
                    ?? throw new \InvalidArgumentException('Unit cannot be used for this item.');
                $qty = Num::parse((string) $line['qty'], Num::QTY);
                $rate = Num::parse((string) ($line['rate'] ?? '0'), Num::RATE);
                $qtyBase = Num::toBase($qty, $factor);
                $amount = Num::amount($qty, $rate);
                $total += $amount;

                $entryLine = new StockEntryLine;
                $entryLine->forceFill([
                    'stock_entry_id' => $entry->id,
                    'business_id' => $business->id,
                    'line_no' => $i + 1,
                    'item_id' => $item->id,
                    'stock_location_id' => $store->id,
                    'qty' => Num::format($qty, 3),
                    'unit_id' => $line['unit_id'],
                    'factor' => Num::format($factor, 6),
                    'qty_base' => Num::format($qtyBase, 3),
                    'rate' => Num::format($rate, 4),
                    'amount_paisa' => $amount,
                ]);
                $entryLine->save();

                $moves[] = [
                    'item' => $item, 'store' => $store, 'type' => 'opening', 'qty_base' => $qtyBase,
                    'qty' => Num::format($qty, 3), 'unit_id' => $line['unit_id'], 'factor' => $factor, 'total_paisa' => $amount,
                ] + (isset($line['new_lot']) ? ['new_lot' => $line['new_lot']] : []); // batch 36 (M60.01): the lot number and expiry it came with

                $code = StockAccounts::stockAccount($business, $item);
                $byAccount[$code] = ($byAccount[$code] ?? 0) + $amount;
            }

            StockService::move($business, $moves, $entry, $date, channel: $channel, userId: $userId);

            $ledger = [];
            foreach ($byAccount as $code => $amount) {
                $ledger[] = ['account' => (string) $code, 'debit' => $amount];
            }
            $ledger[] = ['account' => StockAccounts::named('opening_equity'), 'credit' => $total];

            $journal = Posting::post(
                business: $business,
                date: $date,
                lines: $ledger,
                source: $entry,
                memo: __('stock.memo.opening', ['number' => $entry->number]),
                channel: $channel,
                rule: 'stock.opening.v1',
                userId: $userId,
            );

            $entry->forceFill(['total_paisa' => $total, 'journal_entry_id' => $journal?->id])->save();

            if ($audit) {
                Audit::record('core.inventory.opening.created', $entry,
                    summary: __('stock.opening.saved', ['n' => Display::number(count($moves)), 'amount' => Display::money(Num::taka($total))]),
                    meta: ['total_paisa' => $total, 'lines' => count($moves)],
                    business: $business);
            }

            return $entry;
        });
    }
}
