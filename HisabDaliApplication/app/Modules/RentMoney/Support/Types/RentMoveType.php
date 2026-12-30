<?php

namespace App\Modules\RentMoney\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/** BM · rent_move (rent_move.v1, M55.05): a tenant goes to another unit and the account goes along: the advance (2140) and what is owed (1100) leave the old unit and stand on the new one. The voucher carries the new unit, each line the old one. Added by hand (batch 34). */
final class RentMoveType extends RentType
{
    /** Mark in the meta of a voucher that brings money of a general page, without a unit, to a unit. */
    public const GENERAL = 'from_general';

    public function key(): string
    {
        return 'rent_move';
    }

    public function subtotalMode(): string
    {
        return 'all_lines';
    }

    public function paidOf(Voucher $voucher, Collection $lines): int
    {
        return 0;
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireLines($voucher, $lines, [self::ADVANCE, self::DUE], 2);
        // Batch 51 (M55.03): money of a general page stands on no unit and is set against the bills of one.
        $general = (bool) $voucher->metaValue(self::GENERAL);
        $lines->contains(fn (VoucherLine $l) => ($l->asset_id === null) !== $general || (string) $l->asset_id === (string) $voucher->asset_id) && throw new VoucherException('rent_unit', __('rent_money.errors.same_unit'));
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        // side = the side on which the sum leaves the old unit.
        return $lines->flatMap(fn (VoucherLine $l) => [
            ['asset_id' => $l->asset_id] + $this->own($voucher, (string) $l->account_id, $l->side === 'debit' ? 'debit' : 'credit', (int) $l->amount_paisa),
            $this->own($voucher, (string) $l->account_id, $l->side === 'debit' ? 'credit' : 'debit', (int) $l->amount_paisa),
        ])->values()->all();
    }
}
