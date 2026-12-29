<?php

namespace App\Modules\BrickGoods\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * BQ · brick_stock (brick_stock.v1, M72.04): ready bricks of a kiln sorted by
 * class and taken into the stock. Every line is an item line.
 *
 *   each line   process_in with the value of its line (amount_paisa, may be 0)
 *   Dr stock account of the item / Cr 5901 cost of bricks moved to stock, with
 *   the operation of the season
 *
 * Coal, soil and wages were costs on the day they were written; what the
 * sorted bricks cost leaves the costs of the season here and comes back as
 * cost of goods sold when they are sold, as with a harvest (M08.01). The
 * caller (BrickGoods, the only writer) works the values out. [To confirm
 * with the accountant, G4.] Added by hand (batch 43).
 */
final class BrickStockType extends BaseVoucherType
{
    public const MOVED = '5901';

    public function key(): string
    {
        return 'brick_stock';
    }

    public function auditPrefix(): string
    {
        return 'commerce.brick.stock.voucher';
    }

    /** What bricks cost is only for who has commerce.brick.cost.view; more people read the change log. */
    public function auditsSum(): bool
    {
        return false;
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ITEM => [1, 20]]);

        if ($voucher->operation_id === null) {
            throw new VoucherException('no_season', __('brick_goods.errors.no_season'));
        }

        foreach ($lines as $line) {
            if (! $line->stock_location_id || Num::parse((string) $line->qty_base, Num::QTY) <= 0 || (int) $line->amount_paisa < 0) {
                throw new VoucherException('bad_line', __('brick_goods.errors.line'));
            }
        }
    }

    public function stockMoves(Voucher $voucher, Collection $lines): array
    {
        return $lines->map(fn (VoucherLine $line) => [
            'item' => $line->item_id, 'store' => $line->stock_location_id, 'type' => 'process_in', 'qty_base' => Num::parse((string) $line->qty_base, Num::QTY), 'qty' => (string) $line->qty,
            'unit_id' => $line->unit_id, 'factor' => Num::parse((string) ($line->factor ?? '1'), Num::FACTOR), 'total_paisa' => (int) $line->amount_paisa,
        ])->values()->all();
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $business = Business::query()->findOrFail($voucher->business_id);
        StockAccounts::ensureBooks($business);
        $items = Item::withoutGlobalScope('business')->whereIn('id', $lines->pluck('item_id')->unique()->all())->get()->keyBy('id');
        $sums = [];

        foreach ($lines as $line) {
            $account = StockAccounts::stockAccount($business, $items[$line->item_id]);
            $sums[$account] = ($sums[$account] ?? 0) + (int) $line->amount_paisa;
        }

        $sums = array_filter($sums);
        $out = [];

        foreach ($sums as $account => $paisa) {
            $out[] = ['account' => (string) $account, 'debit' => $paisa, 'operation_id' => null, 'asset_id' => null, 'party_id' => null];
        }

        $sums === [] || $out[] = ['account' => (string) SystemAccounts::ensure($business, self::MOVED)->getKey(), 'credit' => array_sum($sums), 'operation_id' => $voucher->operation_id, 'asset_id' => null, 'party_id' => null];

        return $out;
    }
}
