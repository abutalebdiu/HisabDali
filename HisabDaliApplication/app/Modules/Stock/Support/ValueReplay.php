<?php

namespace App\Modules\Stock\Support;

use App\Models\Voucher;
use Illuminate\Support\Facades\DB;

/**
 * M13.07 What an item in the stock would be worth now, had goods come in at
 * another cost: all its movements once more through the moving average, by the
 * sums of StockService. For who puts right the worth of goods that came in
 * long ago (bricks whose costs were taken back, M72.04): the difference of
 * two replays is what of it is still in the stock, the rest went with what was
 * sold. Reads only; the caller holds the item_costs row. Added by hand (batch 44).
 */
final class ValueReplay
{
    /** The movements of one item, in the order they were written. @return list<object> */
    public static function moves(string $businessId, string $itemId): array
    {
        $moves = DB::table('stock_movements as m')->where('m.business_id', $businessId)->where('m.item_id', $itemId)->whereNull('m.transfer_group_id')->orderBy('m.id')
            ->get(['m.id', 'm.movement_type', 'm.qty_base', 'm.balance_after', 'm.total_cost_paisa', 'm.source_type', 'm.source_id', 'm.reverses_movement_id', 'm.operation_id']);
        // A return comes back at the cost of its sale. Asked by id (batch 46): vouchers have no index on their id as text.
        $voucher = (new Voucher)->getMorphClass();
        $returns = $moves->where('movement_type', 'sale_return_in')->where('source_type', $voucher)->pluck('source_id')->unique();
        $sales = $returns->chunk(1000)->flatMap(fn ($ids) => DB::table('vouchers')->whereIn('id', $ids->values())->get(['id', 'ref_voucher_id']))->pluck('ref_voucher_id', 'id');

        return $moves->each(fn (object $m) => $m->ref_voucher_id = $m->movement_type === 'sale_return_in' && $m->source_type === $voucher ? $sales->get($m->source_id) : null)->all();
    }

    /** @param list<object> $moves of moves() @param array<string, int> $worth source id of a process_in => what these goods cost instead, in paisa */
    public static function value(array $moves, array $worth): int
    {
        return self::run($moves, $worth)['value'];
    }

    /** The same with the cost of every movement, signed as the engine writes it. @param list<object> $moves @param array<string, int> $worth @return array{value: int, totals: array<string, int>} */
    public static function run(array $moves, array $worth): array
    {
        [$value, $rate] = [0, null];
        $totals = $sold = [];

        foreach ($moves as $m) {
            $q = Num::parse((string) $m->qty_base, Num::QTY);
            $before = Num::parse((string) $m->balance_after, Num::QTY) - $q;
            $total = match (true) {
                $m->reverses_movement_id !== null => -($totals[$m->reverses_movement_id] ?? -(int) $m->total_cost_paisa),
                $q < 0 => -CostMath::outCost($before, $value, $rate, -$q),
                $m->movement_type === 'process_in' => $worth[(string) $m->source_id] ?? (int) $m->total_cost_paisa,
                // Counted more than the books had: they came in at the average of that moment (batch 45).
                $m->movement_type === 'adjust_in' && $before > 0 => Num::amount($q, (int) CostMath::average($before, $value)),
                isset($sold[(string) $m->ref_voucher_id]) => Num::amount($q, $sold[(string) $m->ref_voucher_id]),
                default => (int) $m->total_cost_paisa,
            };
            $again = $q > 0 && $m->reverses_movement_id === null ? CostMath::shortageDifference($before, $value, $q, $total) : 0;
            $value += $total - $again;
            $rate = $before + $q > 0 ? CostMath::average($before + $q, $value) : ($rate ?? ($q > 0 ? Num::unitCost($total, $q) : null));
            $totals[$m->id] = $total;
            $m->movement_type !== 'sale_out' || $sold[(string) $m->source_id] = Num::unitCost(-$total, -$q);
        }

        return ['value' => $value, 'totals' => $totals];
    }
}
