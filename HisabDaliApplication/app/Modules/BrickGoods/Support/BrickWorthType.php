<?php

namespace App\Modules\BrickGoods\Support;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * BV · brick_worth (brick_worth.v1, M72.04): what sorted bricks are worth is
 * put right, because a cost of their season was taken back or written anew.
 * No brick moves. Only account lines, each with its side:
 *
 *   less   Dr 5901 with the season / Cr stock (what is still there), Cr 5010
 *          (what is not there any more)
 *   more   the other way round
 *   back   bricks sold or written off before that come back: Dr 5010 / Cr stock,
 *          nothing on 5901 (bricks that were found and go again: the other way)
 *
 * Written by PutRight alone, which works the sums out and has the stock engine
 * change the value of the goods in the same transaction. Added by hand (batch 44).
 */
final class BrickWorthType extends BaseVoucherType
{
    public function key(): string
    {
        return 'brick_worth';
    }

    public function auditPrefix(): string
    {
        return 'commerce.brick.stock.worth_right';
    }

    /** What bricks cost is only for who has commerce.brick.cost.view. */
    public function auditsSum(): bool
    {
        return false;
    }

    public function subtotalMode(): string
    {
        return 'debit_side';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [2, 10]]);
        $this->requirePositive($lines);
        $moved = $lines->filter(fn (VoucherLine $l) => $this->account($voucher, $l->account_id)->code === BrickStockType::MOVED);

        if ($voucher->operation_id === null || $voucher->metaValue('brick_worth') === null || $moved->count() > 1 || $lines->contains(fn (VoucherLine $l) => ! in_array($l->side, ['debit', 'credit'], true))) {
            throw new VoucherException('brick_worth', __('brick_goods.errors.worth_line'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return $lines->map(fn (VoucherLine $l) => [
            'account' => $l->account_id, $l->side => (int) $l->amount_paisa, 'party_id' => null, 'asset_id' => null,
            'operation_id' => $this->account($voucher, $l->account_id)->code === BrickStockType::MOVED ? $voucher->operation_id : null,
        ])->all();
    }

    /** Cost of goods sold: what sold bricks took with them. */
    public static function sold(): string
    {
        return (string) (config('hisabdali.sales.accounts.cogs') ?? '5010');
    }
}
