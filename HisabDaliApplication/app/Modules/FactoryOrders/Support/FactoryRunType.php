<?php

namespace App\Modules\FactoryOrders\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Items\Models\Item;
use App\Modules\Lots\Support\VoucherLots;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * FN · factory_run (factory_run.v1, M70.02): goods made out of raw materials
 * for one production order (operation_id). Every line is an item line;
 * meta.side says 'out' (materials) or 'in' (what was made).
 *
 *   each line 'out'   process_out at the moving average (first)
 *   each line 'in'    process_in with the value of its line (amount_paisa)
 *   Dr stock account of what came in / Cr stock account of what went in,
 *   summed by account; the same account on both sides is not written.
 *
 * What was made is worth together exactly what went into it, what was spoilt
 * on the way included: no profit and no loss is made by producing. Wages and
 * other costs of the order are M70.03 and M70.04. The pattern of bake_run
 * (M67.02). The caller (FactoryOrders, the only writer) works the values out
 * under a lock with OutCosts::preview. [To confirm with the accountant, G4.]
 * Added by hand (batch 41).
 */
final class FactoryRunType extends BaseVoucherType
{
    public const OUT = 'out';

    public const IN = 'in';

    public function key(): string
    {
        return 'factory_run';
    }

    public function auditPrefix(): string
    {
        return 'commerce.factory.order.voucher';
    }

    /** The worth that goes in and comes out is one sum, not two. */
    public function subtotalMode(): string
    {
        return 'in_side';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ITEM => [2, 100]]);

        if (! $voucher->operation_id) {
            throw new VoucherException('operation_required', __('factory_orders.errors.no_order'));
        }

        foreach ($lines as $line) {
            if (! $line->stock_location_id || Num::parse((string) $line->qty_base, Num::QTY) <= 0 || (int) $line->amount_paisa < 0 || ! in_array(data_get($line->meta, 'side'), [self::OUT, self::IN], true)) {
                throw new VoucherException('bad_line', __('factory_orders.errors.line'));
            }
        }

        if ($this->side($lines, self::OUT)->isEmpty() || $this->side($lines, self::IN)->isEmpty()) {
            throw new VoucherException('bad_line', __('factory_orders.errors.both'));
        }
    }

    public function stockMoves(Voucher $voucher, Collection $lines): array
    {
        $moves = [];

        foreach ([self::OUT, self::IN] as $side) {
            foreach ($this->side($lines, $side) as $line) {
                $moves[] = [
                    'item' => $line->item_id,
                    'store' => $line->stock_location_id,
                    'type' => $side === self::OUT ? 'process_out' : 'process_in',
                    'qty_base' => Num::parse((string) $line->qty_base, Num::QTY),
                    'qty' => (string) $line->qty,
                    'unit_id' => $line->unit_id,
                    'factor' => Num::parse((string) ($line->factor ?? '1'), Num::FACTOR),
                ] + ($side === self::OUT ? VoucherLots::out($line) : ['total_paisa' => (int) $line->amount_paisa]);
            }
        }

        return $moves;
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $business = Business::query()->findOrFail($voucher->business_id);
        StockAccounts::ensureBooks($business);
        $items = Item::withoutGlobalScope('business')->whereIn('id', $lines->pluck('item_id')->unique()->all())->get()->keyBy('id');
        $movements = collect($voucher->getRelation('movements') ?? [])->values();
        $net = [];
        $at = 0;

        foreach ([[self::OUT, -1], [self::IN, 1]] as [$side, $sign]) {
            foreach ($this->side($lines, $side) as $line) {
                $move = $movements[$at++] ?? null;
                $account = StockAccounts::stockAccount($business, $items[$line->item_id]);
                $net[$account] = ($net[$account] ?? 0) + $sign * ($move ? abs((int) $move->total_cost_paisa) : (int) $line->amount_paisa);
            }
        }

        if (array_sum($net) !== 0) {
            throw new VoucherException('total_mismatch', __('factory_orders.errors.total'));
        }

        $out = [];

        foreach (array_filter($net) as $account => $amount) {
            $out[] = ['account' => (string) $account, $amount > 0 ? 'debit' : 'credit' => abs($amount), 'operation_id' => null, 'asset_id' => null, 'party_id' => null];
        }

        return $out;
    }

    private function side(Collection $lines, string $side): Collection
    {
        return $this->ofKind($lines, VoucherLine::ITEM)->filter(fn ($l) => data_get($l->meta, 'side') === $side)->values();
    }
}
