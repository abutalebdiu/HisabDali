<?php

namespace App\Modules\InputUse\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\BooksLock;
use App\Modules\Stock\Support\CostMath;
use App\Modules\Stock\Support\Num;
use Illuminate\Support\Facades\DB;

/**
 * The cost an out-movement will take, worked out before the voucher is made
 * (FR-M06.03-03, FR-M08.05-03: "the server costs each line"). Added by hand
 * (batch 8), shared by InputUse (M06.03) and CropUses (M08.05).
 *
 * The voucher engine needs each line's amount before StockService moves
 * the stock, but StockService alone decides the cost (moving average, or
 * the whole value left when the line empties the item, BR-M13.07-02). So,
 * inside the caller's transaction, this locks the item_costs rows FOR
 * UPDATE in the same order StockService does (by item id) and repeats its
 * arithmetic line by line (CostMath::outCost). StockService then runs under
 * the same locks and gives exactly these figures; the voucher types still
 * post from the movements themselves, so the books follow the stock even
 * if the two ever differed.
 */
final class OutCosts
{
    /**
     * @param  list<array{item_id: string, qty_base: int}>  $lines  out-lines in the order they will move
     * @return list<int>  paisa per line, ≥ 0
     */
    public static function preview(Business $business, array $lines): array
    {
        $ids = array_values(array_unique(array_map(fn ($l) => (string) $l['item_id'], $lines)));
        sort($ids);
        $state = [];

        if ($ids !== []) {
            BooksLock::take((string) $business->getKey()); // batch 47: before the stock, for a voucher follows
            $rows = DB::table('item_costs')->where('business_id', $business->getKey())->whereIn('item_id', $ids)
                ->orderBy('item_id')->lockForUpdate()->get();

            foreach ($rows as $row) {
                $state[(string) $row->item_id] = [
                    'qty' => Num::parse((string) $row->qty_on_hand, Num::QTY),
                    'value' => (int) $row->value_paisa,
                    'rate' => $row->avg_unit_cost === null ? null : Num::parse((string) $row->avg_unit_cost, Num::RATE),
                ];
            }
        }

        $out = [];

        foreach ($lines as $line) {
            $id = (string) $line['item_id'];
            $q = (int) $line['qty_base'];
            $s = $state[$id] ?? ['qty' => 0, 'value' => 0, 'rate' => null];
            $cost = max(0, CostMath::outCost($s['qty'], $s['value'], $s['rate'], $q));

            $s['qty'] -= $q;
            $s['value'] -= $cost;

            if ($s['qty'] > 0) {
                $s['rate'] = CostMath::average($s['qty'], $s['value']);
            }

            $state[$id] = $s;
            $out[] = $cost;
        }

        return $out;
    }

    /** Rate per entered unit in paisa (voucher_lines.rate_paisa): round(amount ÷ qty), qty in thousandths. */
    public static function rate(int $amountPaisa, int $qtyMilli): ?int
    {
        return $qtyMilli > 0 ? Num::mulDiv($amountPaisa, 1000, $qtyMilli) : null;
    }
}
