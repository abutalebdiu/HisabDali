<?php

namespace App\Modules\BakeBatches\Support;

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
 * AU · bake_run (bake_run.v1, M67.02): bread or sweets made out of raw
 * materials. Every line is an item line; meta.side says 'out' (flour, sugar,
 * milk) or 'in' (what was made).
 *
 *   each line 'out'   process_out at the moving average (first)
 *   each line 'in'    process_in with the value of its line (amount_paisa)
 *   Dr stock account of what came in / Cr stock account of what went in,
 *   summed by account; the same account on both sides is not written.
 *
 * What was made is worth together exactly what went into it: no profit and
 * no loss is made by baking, and wages, gas and electricity stay costs of
 * their own. The pattern of mill_run (M61.01). The caller (BakeBatches, the
 * only writer) works the values out under a lock with OutCosts::preview.
 * [To confirm with the accountant, G4.] Added by hand (batch 40).
 */
final class BakeRunType extends BaseVoucherType
{
    public const OUT = 'out';

    public const IN = 'in';

    public function key(): string
    {
        return 'bake_run';
    }

    public function auditPrefix(): string
    {
        return 'commerce.bakery.batch.voucher';
    }

    /** The worth that goes in and comes out is one sum, not two. */
    public function subtotalMode(): string
    {
        return 'in_side';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ITEM => [2, 100]]);

        foreach ($lines as $line) {
            if (! $line->stock_location_id || Num::parse((string) $line->qty_base, Num::QTY) <= 0 || (int) $line->amount_paisa < 0 || ! in_array(data_get($line->meta, 'side'), [self::OUT, self::IN], true)) {
                throw new VoucherException('bad_line', __('bake_batches.errors.line'));
            }
        }

        if ($this->side($lines, self::OUT)->isEmpty() || $this->side($lines, self::IN)->isEmpty()) {
            throw new VoucherException('bad_line', __('bake_batches.errors.both'));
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
            throw new VoucherException('total_mismatch', __('bake_batches.errors.total'));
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
