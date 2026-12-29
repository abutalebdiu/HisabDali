<?php

namespace App\Modules\DiagReferrers\Support;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * DY · referral_fee_pay (referral_fee_pay.v1, M77.03): money given to a
 * referring doctor: Dr 2010 the doctor / Cr cash, bank or wallet. [To confirm
 * with the accountant.] Added by hand (batch 45).
 */
final class ReferralFeePayType extends BaseVoucherType
{
    public const OWED = '2010';

    public function key(): string
    {
        return 'referral_fee_pay';
    }

    public function auditPrefix(): string
    {
        return 'health.diagnostic.referrer.'.$this->key();
    }

    /** What a doctor gets stays out of the change log (Vouchers::create). */
    public function auditsSum(): bool
    {
        return false;
    }

    /** The journal is open to more people than these accounts: words written with it stay out of it. */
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
        [$debit, $credit] = [$lines->firstWhere('side', 'debit'), $lines->firstWhere('side', 'credit')];

        if ($debit === null || $credit === null || (int) $debit->amount_paisa !== (int) $credit->amount_paisa || $voucher->party_id === null) {
            throw new VoucherException('referral_parts', __('diag_referrers.errors.voucher_parts'));
        }

        $this->paymentAccount($voucher, $credit->account_id);

        if ((string) $this->account($voucher, $debit->account_id)->code !== self::OWED) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }
    }

    public function paidOf(Voucher $voucher, Collection $lines): int
    {
        return (int) $lines->where('side', 'debit')->sum('amount_paisa');
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return $lines->map(fn (VoucherLine $line) => ['account' => $line->account_id, $line->side => (int) $line->amount_paisa, 'party_id' => (string) $this->account($voucher, $line->account_id)->code === self::OWED ? $voucher->party_id : null, 'operation_id' => null, 'asset_id' => null, 'description' => $line->description])->values()->all();
    }
}
