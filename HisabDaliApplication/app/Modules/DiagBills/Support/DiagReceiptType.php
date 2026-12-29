<?php

namespace App\Modules\DiagBills\Support;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * DF · diag_receipt (diag_receipt.v1, M77.02): money taken for a bill of a
 * diagnostic centre, ahead, whole or the rest, on that day:
 *
 *   Dr cash, bank or wallet / Cr 4999 income from tests
 *
 * That somebody had tests is health data: the voucher has no party, no name
 * and no test, only the number of the bill. What is still owed stands on the
 * bill, not in the books. [To confirm with the accountant.] Added by hand
 * (batch 45).
 */
final class DiagReceiptType extends BaseVoucherType
{
    public const INCOME = '4999';

    public function key(): string
    {
        return 'diag_receipt';
    }

    public function auditPrefix(): string
    {
        return 'health.diagnostic.bill.'.$this->key();
    }

    /** What somebody paid for tests stays out of the change log (Vouchers::create). */
    public function auditsSum(): bool
    {
        return false;
    }

    /** The journal is open to more people than the desk: words written with it stay out of it. */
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

        // Nobody is named: a party here would write into the books who had tests.
        if ($in === null || $fee === null || (int) $in->amount_paisa !== (int) $fee->amount_paisa || $voucher->party_id !== null) {
            throw new VoucherException('diag_bill_parts', __('diag_bills.errors.voucher_parts'));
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
        return $lines->map(fn (VoucherLine $line) => ['account' => $line->account_id, $line->side => (int) $line->amount_paisa, 'party_id' => null, 'operation_id' => null, 'asset_id' => null, 'description' => $line->description])->values()->all();
    }
}
