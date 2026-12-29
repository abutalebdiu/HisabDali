<?php

namespace App\Modules\ChamberFees\Support;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * HF · chamber_fee (chamber_fee.v1, M76.02): the fee of one visit to a
 * doctor's chamber, taken on that day:
 *
 *   Dr cash, bank or wallet / Cr 4998 visit fees
 *
 * A doctor with several chambers: the line of the fee has the operation of
 * the chamber (M76.04), so each has its own accounts.
 *
 * That somebody comes to a doctor is health data: the voucher has no party
 * and no name, only the number of the serial. [To confirm with the
 * accountant.] Added by hand (batch 44).
 */
final class ChamberFeeType extends BaseVoucherType
{
    public const INCOME = '4998';

    public function key(): string
    {
        return 'chamber_fee';
    }

    public function auditPrefix(): string
    {
        return 'health.chamber.fee.'.$this->key();
    }

    /** What was paid for a visit stays out of the change log (Vouchers::create). */
    public function auditsSum(): bool
    {
        return false;
    }

    /** The journal is open to more people than the desk: words written with a fee stay out of it. */
    public function memo(Voucher $voucher): ?string
    {
        return __('vouchers.types.'.$this->key(), [], 'bn').' '.$voucher->number;
    }

    public function subtotalMode(): string
    {
        return 'debit_side';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [2, 2]]);
        $this->requirePositive($lines);
        [$in, $fee] = [$lines->firstWhere('side', 'debit'), $lines->firstWhere('side', 'credit')];

        // Nobody is named: a party here would write into the books who is ill.
        if ($in === null || $fee === null || (int) $in->amount_paisa !== (int) $fee->amount_paisa || $voucher->party_id !== null) {
            throw new VoucherException('chamber_fee_parts', __('chamber_fees.errors.voucher_parts'));
        }

        $this->paymentAccount($voucher, $in->account_id);

        if ((string) $this->account($voucher, $fee->account_id)->code !== self::INCOME) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }
    }

    public function paidOf(Voucher $voucher, Collection $lines): int
    {
        return (int) $lines->where('side', 'debit')->sum('amount_paisa');
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return $lines->map(fn (VoucherLine $line) => ['account' => $line->account_id, $line->side => (int) $line->amount_paisa, 'party_id' => null, 'operation_id' => $line->operation_id, 'asset_id' => null, 'description' => $line->description])->values()->all();
    }
}
