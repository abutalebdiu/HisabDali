<?php

namespace App\Modules\Sales\Support;

use App\Models\Voucher;
use App\Modules\Ledger\Support\BooksLock;
use App\Modules\Stock\Models\StockMovement;
use App\Modules\Stock\Support\CostMath;
use App\Modules\Stock\Support\Num;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Cost of goods sold and returned (M13.07), as StockService works it out.
 *
 * The sale posts Dr 5010 / Cr stock with the cost of each line's sale_out
 * movement (BR-M12.01-01). The voucher engine (Vouchers::create) runs the
 * type's stockMoves and ledgerLines in one transaction; this class works
 * in either order:
 *
 *  - the movements are already written (stock first): their total_cost is
 *    read back, each line matched to its movement by item, store and base
 *    quantity, in line order;
 *  - the ledger comes first: the same moving-average arithmetic StockService
 *    uses (CostMath::outCost on the locked item_costs rows) is run on the
 *    lines in order, so the figure is the one StockService then writes in
 *    the same transaction.
 *
 * A line "moves stock" when it has a store (SaleBuilder leaves the store
 * empty for service items and items that keep no stock).
 */
final class SaleCosts
{
    /** Non-reversal movements a voucher wrote, oldest first. */
    public static function movements(Voucher $voucher, array $types): Collection
    {
        return StockMovement::withoutGlobalScope('business')
            ->where('business_id', $voucher->business_id)
            ->where('source_type', $voucher->getMorphClass())
            ->where('source_id', (string) $voucher->getKey())
            ->whereIn('movement_type', $types)
            ->orderBy('created_at')->orderBy('id')
            ->get();
    }

    /**
     * Stocked lines of a list, keyed by their position (or id when $byId).
     *
     * @return array<string|int, array{item: string, store: string, qty_base: int}>
     */
    public static function stocked(Collection $lines, bool $byId = false): array
    {
        $out = [];

        foreach ($lines->values() as $i => $line) {
            if (data_get($line, 'line_kind') !== 'item' || ! data_get($line, 'stock_location_id')) {
                continue;
            }

            $key = $byId ? (string) data_get($line, 'id') : $i;
            $out[$key] = [
                'item' => (string) data_get($line, 'item_id'),
                'store' => (string) data_get($line, 'stock_location_id'),
                'qty_base' => abs(Num::parse((string) (data_get($line, 'qty_base') ?? '0'), Num::QTY)),
            ];
        }

        return $out;
    }

    /**
     * Pair each stocked line with its movement (same item, store and size,
     * first unused one).
     *
     * @param  array<string|int, array{item: string, store: string, qty_base: int}>  $stocked
     * @return array<string|int, StockMovement>
     */
    public static function match(array $stocked, Collection $movements): array
    {
        $used = [];
        $out = [];

        foreach ($stocked as $key => $line) {
            foreach ($movements as $m) {
                if (isset($used[$m->id])) {
                    continue;
                }

                if ((string) $m->item_id === $line['item'] && (string) $m->stock_location_id === $line['store']
                    && abs(Num::parse((string) $m->qty_base, Num::QTY)) === $line['qty_base']) {
                    $used[$m->id] = true;
                    $out[$key] = $m;
                    break;
                }
            }
        }

        return $out;
    }

    /**
     * Cost (paisa) of each stocked line of a sale, keyed by its position in $lines.
     *
     * @return array<int, int>
     */
    public static function forSale(Voucher $voucher, Collection $lines): array
    {
        $stocked = self::stocked($lines);

        if ($stocked === []) {
            return [];
        }

        // Vouchers::create moves stock first and puts the rows on the movements relation.
        $moves = $voucher->relationLoaded('movements')
            ? $voucher->movements->filter(fn ($m) => $m->movement_type === 'sale_out')->values()
            : ($voucher->getKey() ? self::movements($voucher, ['sale_out']) : collect());

        if ($moves->isNotEmpty()) {
            return array_map(fn (StockMovement $m) => abs((int) $m->total_cost_paisa), self::match($stocked, $moves));
        }

        return self::simulate((string) $voucher->business_id, $stocked);
    }

    /**
     * The moving-average cost StockService will take for these outs, in
     * order (BR-M13.07-01, -02 zero-out, -09 shortage at the last average).
     *
     * @param  array<int, array{item: string, store: string, qty_base: int}>  $stocked
     * @return array<int, int>
     */
    public static function simulate(string $businessId, array $stocked): array
    {
        $itemIds = array_values(array_unique(array_column($stocked, 'item')));
        sort($itemIds);

        BooksLock::take($businessId);
        $state = [];
        foreach (DB::table('item_costs')->where('business_id', $businessId)->whereIn('item_id', $itemIds)->orderBy('item_id')->lockForUpdate()->get() as $row) {
            $state[$row->item_id] = [
                'qty' => Num::parse((string) $row->qty_on_hand, Num::QTY),
                'value' => (int) $row->value_paisa,
                'rate' => $row->avg_unit_cost === null ? null : Num::parse((string) $row->avg_unit_cost, Num::RATE),
            ];
        }

        $out = [];

        foreach ($stocked as $key => $line) {
            $s = $state[$line['item']] ?? ['qty' => 0, 'value' => 0, 'rate' => null];
            $cost = CostMath::outCost($s['qty'], $s['value'], $s['rate'], $line['qty_base']);
            $s['qty'] -= $line['qty_base'];
            $s['value'] -= $cost;
            if ($s['qty'] > 0) {
                $s['rate'] = CostMath::average($s['qty'], $s['value']);
            }
            $state[$line['item']] = $s;
            $out[$key] = $cost;
        }

        return $out;
    }

    /**
     * Unit cost (ten-thousandths of a taka per base unit) of each item line of
     * a posted sale, read from its sale_out movement: sale line id => unit cost.
     * A return brings goods back at this cost (FR-M12.03-05).
     *
     * @return array<string, int>
     */
    public static function saleLineUnitCosts(Voucher $sale): array
    {
        $lines = SalesBook::lines($sale, 'item');
        $matched = self::match(self::stocked($lines, byId: true), self::movements($sale, ['sale_out']));

        return array_map(fn (StockMovement $m) => Num::parse((string) $m->unit_cost, Num::RATE), $matched);
    }

    /** Average cost per base unit of an item now (ten-thousandths), or null. */
    public static function averageNow(string $businessId, string $itemId): ?int
    {
        $row = DB::table('item_costs')->where('business_id', $businessId)->where('item_id', $itemId)->first();

        if (! $row) {
            return null;
        }

        $qty = Num::parse((string) $row->qty_on_hand, Num::QTY);

        return $qty > 0
            ? CostMath::average($qty, (int) $row->value_paisa)
            : ($row->avg_unit_cost === null ? null : Num::parse((string) $row->avg_unit_cost, Num::RATE));
    }
}
