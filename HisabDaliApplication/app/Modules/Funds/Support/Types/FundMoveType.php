<?php

namespace App\Modules\Funds\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Funds\Support\FundMoves;
use App\Modules\Funds\Support\Funds;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use App\Support\Access\CurrentBusiness;
use Illuminate\Support\Collection;

/**
 * MV · fund_move (fund_move.v1, M48.05): money of one fund becomes money of
 * another; no cash account moves. Both lines stand on 3050, each with its own
 * fund in meta.fund_id (null = the general one): Dr the fund it leaves, Cr the
 * fund it goes to. The header names no fund. Written by Support\FundMoves
 * only. Added by hand (batch 30).
 */
final class FundMoveType extends BaseVoucherType
{
    public function key(): string
    {
        return 'fund_move';
    }

    public function auditPrefix(): string
    {
        $business = CurrentBusiness::get();

        return ($business === null ? 'community.mosque' : Funds::area($business)).'.fund.move';
    }

    public function subtotalMode(): string
    {
        return 'debit_side';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [2, 2]]);
        $this->requirePositive($lines);
        $sides = $lines->keyBy('side');
        $fund = fn (string $side): ?string => $sides[$side]->meta['fund_id'] ?? null;

        if ($sides->count() !== 2 || (int) $sides['debit']->amount_paisa !== (int) $sides['credit']->amount_paisa || $fund('debit') === $fund('credit') || $voucher->fund_id !== null) {
            throw new VoucherException('fund_sides', __('funds.errors.sides'), ['field' => 'to_fund']);
        }

        foreach ($lines as $line) {
            if ((string) $this->account($voucher, $line->account_id)->code !== FundMoves::ACCOUNT) {
                throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
            }
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return $lines->map(fn (VoucherLine $l) => ['account' => $l->account_id, $l->side => (int) $l->amount_paisa, 'fund_id' => $l->meta['fund_id'] ?? null, 'description' => $l->description])->values()->all();
    }
}
