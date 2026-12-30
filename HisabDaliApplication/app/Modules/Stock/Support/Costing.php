<?php

namespace App\Modules\Stock\Support;

use App\Models\Business;
use App\Models\JournalEntry;
use App\Models\Operation;
use App\Models\Unit;
use App\Models\UnitConversion;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BooksLock;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Stock\Models\CostAdjustment;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * M13.07 crop cost rule: what a harvest is worth, and the true-up when the
 * crop cycle is completed (SRS R1 Part 3a M13.07).
 *
 *  - cycleCost(): C, the production cost booked on the cycle so far: debit
 *    − credit of ledger lines that carry the cycle's operation_id on
 *    expense accounts (BR-M13.07-06), leaving out 5175 landlord share,
 *    5230 spoilage, 5240 seed kept, 5910 and 5920 (config
 *    hisabdali.stock.not_production_cost) and the contra account 5900.
 *    Activity costs not posted (activities.cost_paisa with no entry) are
 *    counted only when count_unposted_activity_costs is on (off: they are
 *    not in the books).
 *  - movedToStock(): M, credit − debit on 5900 with the cycle's id.
 *  - harvested(): H, the main crop harvested on the cycle (posted rows).
 *  - planned(): P, the expected yield of the cycle in kg, from
 *    operations.planned_qty / planned_qty_unit (Agent C), else the
 *    attribute planned_qty_base; null when unknown.
 *  - estimate(): BR-M13.07-07 (CostMath::harvestEstimate).
 *  - completeCycle() / reopenCycle(): BR-M13.07-08 true-up and its
 *    reversal. The crop cycle module calls them when the cycle moves to
 *    completed, and from completed back (reported to the lead).
 *    Goods that left before the completion and are here again after it take
 *    their share of the true-up then (CameBack, batch 46).
 *  - reconcile(): BR-M13.07-11, stock value against the ledger.
 */
final class Costing
{
    public static function cycleCost(Business $business, string $operationId): int
    {
        $exclude = array_map('strval', (array) StockSettings::get('not_production_cost'));
        $exclude[] = StockAccounts::named('crop_cost_moved');

        $row = DB::table('ledger_lines')
            ->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')
            ->where('ledger_lines.business_id', $business->id)
            ->where('ledger_lines.operation_id', $operationId)
            ->where('ledger_lines.is_closing', false) // M13.20
            ->where('accounts.account_type', 'expense')
            ->where('accounts.subtype', 'expense')
            ->whereNotIn('accounts.code', $exclude)
            ->selectRaw('COALESCE(SUM(ledger_lines.debit), 0) AS d, COALESCE(SUM(ledger_lines.credit), 0) AS c')
            ->first();

        $cost = (int) $row->d - (int) $row->c;

        if (StockSettings::get('count_unposted_activity_costs')) {
            $cost += (int) DB::table('activities')->where('business_id', $business->id)->where('operation_id', $operationId)
                ->where('status', 'done')->whereNull('entry_id')->sum('cost_paisa');
        }

        return $cost;
    }

    public static function movedToStock(Business $business, string $operationId): int
    {
        $row = DB::table('ledger_lines')
            ->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')
            ->where('ledger_lines.business_id', $business->id)
            ->where('ledger_lines.operation_id', $operationId)
            ->where('ledger_lines.is_closing', false) // M13.20
            ->where('accounts.code', StockAccounts::named('crop_cost_moved'))
            ->selectRaw('COALESCE(SUM(ledger_lines.debit), 0) AS d, COALESCE(SUM(ledger_lines.credit), 0) AS c')
            ->first();

        return (int) $row->c - (int) $row->d;
    }

    /** Main crop harvested on the cycle (thousandths of kg), posted harvests only. */
    public static function harvested(string $operationId, ?string $exceptHarvestId = null): int
    {
        $sum = DB::table('harvests')->where('operation_id', $operationId)->where('status', 'posted')->where('line_role', 'main')
            ->when($exceptHarvestId, fn ($q) => $q->where('id', '!=', $exceptHarvestId))
            ->sum('qty_base');

        return Num::parse((string) ($sum ?? '0'), Num::QTY);
    }

    /** Expected yield in thousandths of kg, or null. */
    public static function planned(Business $business, object $operation): ?int
    {
        $qty = $operation->planned_qty ?? null;
        $unitKey = $operation->planned_qty_unit ?? null;

        if ($qty !== null && (float) $qty > 0) {
            $milli = Num::parse((string) $qty, Num::QTY);

            if ($unitKey === null || $unitKey === '' || $unitKey === 'kg') {
                return $milli;
            }

            $unit = Unit::where('key', $unitKey)->first();
            $row = $unit ? UnitConversion::resolve($unit, $business) : null;

            return $row ? Num::toBase($milli, Num::parse((string) $row->factor, Num::FACTOR)) : null;
        }

        $attributes = is_string($operation->attributes ?? null) ? json_decode($operation->attributes, true) : (array) ($operation->attributes ?? []);
        $base = $attributes['planned_qty_base'] ?? null;

        return $base !== null && (float) $base > 0 ? Num::parse((string) $base, Num::QTY) : null;
    }

    /**
     * The value of a main-crop harvest of $h (thousandths of kg). Returns
     * [amount, inputs] where inputs records C, M, P, H for the voucher.
     */
    public static function estimate(Business $business, object $operation, int $h, ?string $exceptHarvestId = null): array
    {
        $c = self::cycleCost($business, $operation->id);
        $m = self::movedToStock($business, $operation->id);
        $p = self::planned($business, $operation);
        $before = self::harvested($operation->id, $exceptHarvestId);

        // A correction is valued as if the harvest it replaces were not there:
        // its quantity is left out of H, so its value comes out of M too.
        if ($exceptHarvestId !== null) {
            $m -= (int) DB::table('harvests')->where('id', $exceptHarvestId)->where('status', 'posted')->value('amount_paisa');
        }

        return [CostMath::harvestEstimate($c, $m, $h, $p, $before), ['C' => $c, 'M' => $m, 'P' => $p, 'H' => $before, 'h' => $h]];
    }

    /**
     * BR-M13.07-08 true-up when a cycle is completed. Idempotent: a cycle
     * with a posted true-up that was not reversed gets nothing new.
     */
    public static function completeCycle(Operation $operation, ?string $date = null, ?string $userId = null): ?CostAdjustment
    {
        $business = Business::findOrFail($operation->business_id);
        $date ??= now('Asia/Dhaka')->toDateString();
        $userId ??= Auth::id();

        return DB::transaction(function () use ($business, $operation, $date, $userId) {
            $open = CostAdjustment::withoutGlobalScope('business')->where('operation_id', $operation->id)
                ->where('kind', CostAdjustment::TRUE_UP)->where('status', 'posted')->first();

            if ($open) {
                return $open;
            }

            $item = self::mainItem($operation->id);
            $hTotal = self::harvested($operation->id);

            if (! $item || $hTotal <= 0) {
                return null;
            }

            BooksLock::take((string) $business->getKey());
            // The stock first: whoever holds it may be writing on 5900 of this cycle (CameBack, batch 46).
            $cost = DB::table('item_costs')->where('item_id', $item->id)->lockForUpdate()->first();
            $c = self::cycleCost($business, $operation->id);
            $m = self::movedToStock($business, $operation->id);
            $onHand = $cost ? Num::parse((string) $cost->qty_on_hand, Num::QTY) : 0;
            // Stand-in: stock is not kept by lot, so "still in stock from this cycle" is the item's stock, at most what the cycle gave.
            $left = max(0, min($onHand, $hTotal));
            [$part, $r] = CostMath::trueUp($c, $m, $left, $hTotal);

            $seq = (int) CostAdjustment::withoutGlobalScope('business')->where('operation_id', $operation->id)
                ->where('kind', CostAdjustment::TRUE_UP)->max('completion_seq') + 1;

            $adjustment = new CostAdjustment;
            $adjustment->forceFill([
                'business_id' => $business->id,
                'kind' => CostAdjustment::TRUE_UP,
                'operation_id' => $operation->id,
                'item_id' => $item->id,
                'completion_seq' => $seq,
                'adjusted_on' => $date,
                'amount_paisa' => $part,
                'inputs' => ['C' => $c, 'M' => $m, 'R' => $r, 'Q' => $left, 'H_total' => $hTotal],
                'status' => 'posted',
            ]);
            $adjustment->save();

            if ($part !== 0) {
                StockAccounts::ensureBooks($business);
                $stock = StockAccounts::stockAccount($business, $item);
                $moved = StockAccounts::named('crop_cost_moved');

                $entry = Posting::post(
                    business: $business,
                    date: $date,
                    lines: $part > 0
                        ? [$stock => ['debit' => $part], $moved => ['credit' => $part]]
                        : [$moved => ['debit' => -$part], $stock => ['credit' => -$part]],
                    source: $adjustment,
                    dimensions: ['operation_id' => $operation->id, 'asset_id' => $operation->asset_id],
                    memo: mb_substr(__('stock.costing.true_up_posted', ['cycle' => $operation->title, 'amount' => \App\Support\Display::money(Num::taka(abs($part)))]), 0, 250),
                    channel: Posting::SYSTEM,
                    rule: 'stock.true_up.v1',
                    userId: $userId,
                );

                self::addValue($item->id, $part);
                $adjustment->forceFill(['journal_entry_id' => $entry?->id])->save();
            }

            Audit::record('core.ledger.costing.true_up_posted', $adjustment,
                summary: __('stock.costing.true_up_posted', ['cycle' => $operation->title, 'amount' => \App\Support\Display::money(Num::taka(abs($part)))]),
                meta: ['amount_paisa' => $part, 'R' => $r], business: $business);

            return $adjustment;
        });
    }

    /** Reverse the open true-up of a cycle that was reopened (MSG-M13.07-06). */
    public static function reopenCycle(Operation $operation, ?string $userId = null): ?CostAdjustment
    {
        $business = Business::findOrFail($operation->business_id);

        return DB::transaction(function () use ($business, $operation, $userId) {
            BooksLock::take((string) $business->getKey());
            // The stock first, as whoever moves goods does (batch 46).
            $itemId = CostAdjustment::withoutGlobalScope('business')->where('operation_id', $operation->id)->where('kind', CostAdjustment::TRUE_UP)->where('status', 'posted')->value('item_id');
            $itemId === null || DB::table('item_costs')->where('item_id', $itemId)->lockForUpdate()->first();

            $adjustment = CostAdjustment::withoutGlobalScope('business')->where('operation_id', $operation->id)
                ->where('kind', CostAdjustment::TRUE_UP)->where('status', 'posted')->lockForUpdate()->first();

            if (! $adjustment) {
                return null;
            }

            $reason = __('stock.costing.true_up_reversed', ['cycle' => mb_substr($operation->title, 0, 120)]);

            if ($adjustment->journal_entry_id && ($entry = JournalEntry::withoutGlobalScope('business')->find($adjustment->journal_entry_id))) {
                Posting::reverse($entry, $reason, Posting::SYSTEM, $userId);
            }

            // Batch 46: what goods that came back since took of it goes too, and only what still lies in the store leaves it.
            if ($adjustment->item_id && ($change = CameBack::reopened($business, $adjustment, $reason, $userId)) !== 0) {
                self::addValue($adjustment->item_id, $change);
            }

            $adjustment->forceFill(['status' => 'reversed', 'reversed_at' => now()])->save();

            Audit::record('core.ledger.costing.true_up_reversed', $adjustment,
                summary: __('stock.costing.true_up_reversed', ['cycle' => $operation->title]),
                business: $business);

            return $adjustment;
        });
    }

    /**
     * BR-M13.07-11: stock value by account (item_costs) against the ledger
     * balance of the stock accounts. Returns the accounts that differ:
     * [code => ['stock' => paisa, 'ledger' => paisa, 'difference' => paisa]].
     * Run nightly (the scheduler line is reported to the lead).
     */
    public static function reconcile(Business $business): array
    {
        $byAccount = [];

        $items = Item::withoutGlobalScope('business')->where('business_id', $business->id)->get()->keyBy('id');
        StockAccounts::learn($business, $items);
        $codeOf = [];

        foreach (DB::table('item_costs')->where('business_id', $business->id)->get() as $row) {
            $item = $items[$row->item_id] ?? null;
            if (! $item) {
                continue;
            }
            $code = $codeOf[StockAccounts::kindOf($item)] ??= StockAccounts::stockAccount($business, $item);
            $byAccount[$code] = ($byAccount[$code] ?? 0) + (int) $row->value_paisa;
        }

        $codes = array_unique([...array_keys($byAccount), ...self::stockCodes($business)]);
        $out = [];

        foreach ($codes as $code) {
            $row = DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')
                ->where('ledger_lines.business_id', $business->id)->where('accounts.code', (string) $code)
                ->selectRaw('COALESCE(SUM(ledger_lines.debit), 0) AS d, COALESCE(SUM(ledger_lines.credit), 0) AS c')->first();
            $ledger = (int) $row->d - (int) $row->c;
            $stock = $byAccount[$code] ?? 0;

            if ($ledger !== $stock) {
                $out[(string) $code] = ['stock' => $stock, 'ledger' => $ledger, 'difference' => $stock - $ledger];
            }
        }

        return $out;
    }

    /** The main crop item a cycle's harvests went into (the newest posted one). */
    public static function mainItem(string $operationId): ?Item
    {
        $itemId = DB::table('harvests')->where('operation_id', $operationId)->where('status', 'posted')->where('line_role', 'main')
            ->orderByDesc('harvested_on')->value('item_id');

        return $itemId ? Item::withoutGlobalScope('business')->find($itemId) : null;
    }

    private static function addValue(string $itemId, int $paisa): void
    {
        $row = DB::table('item_costs')->where('item_id', $itemId)->lockForUpdate()->first();

        if (! $row) {
            return;
        }

        $value = (int) $row->value_paisa + $paisa;
        $qty = Num::parse((string) $row->qty_on_hand, Num::QTY);

        DB::table('item_costs')->where('item_id', $itemId)->update([
            'value_paisa' => $value,
            'avg_unit_cost' => $qty > 0 ? Num::format(Num::unitCost($value, $qty), 4) : $row->avg_unit_cost,
            'updated_at' => now(),
        ]);
    }

    /** @return list<string> stock account codes in use for the business's chart */
    private static function stockCodes(Business $business): array
    {
        $codes = [];
        foreach ((array) StockSettings::get('stock_accounts') as $map) {
            foreach ((array) $map as $code) {
                $codes[] = (string) $code;
            }
        }

        return DB::table('accounts')->where('business_id', $business->id)->whereIn('code', array_unique($codes))->pluck('code')->all();
    }
}
