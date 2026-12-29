<?php

namespace App\Modules\EduFees\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * EF, EZ · school_fee, coaching_fee (…v1; M73.02, M74.02): fees that a
 * guardian paid for one or more students.
 *
 *   Dr cash, bank or wallet / Cr 4995 monthly, 4977 admission, 4996 exam, 4997 other
 *
 * Fees are income on the day the money comes: what is asked for and not paid
 * stands with the fees (EduFees) and not in the books. The guardian is on
 * the income lines, the batch of a coaching centre as their operation. No
 * name of a child is ever in the books. [To confirm with the accountant.]
 * Added by hand (batch 43); EU tutor_fee: a private tutor (M75.02, batch 44).
 */
abstract class EduFeeType extends BaseVoucherType
{
    /** kind of a fee => account */
    public const ACCOUNTS = ['monthly' => '4995', 'admission' => '4977', 'exam' => '4996', 'other' => '4997'];

    /** One of Houses. */
    abstract protected function house(): string;

    public function key(): string
    {
        return Houses::get($this->house())['fee'];
    }

    public function auditPrefix(): string
    {
        return Houses::get($this->house())['area'].'.fee.'.$this->key();
    }

    /** What somebody paid stays out of the change log (Vouchers::create). */
    public function auditsSum(): bool
    {
        return false;
    }

    /** The journal is open to more people than the fees: words written with a receipt stay out of it. */
    public function memo(Voucher $voucher): ?string
    {
        return __('vouchers.types.'.$this->key(), [], 'bn').' '.$voucher->number;
    }

    public function subtotalMode(): string
    {
        return 'debit_side';
    }

    public function paidOf(Voucher $voucher, Collection $lines): int
    {
        return (int) $lines->where('side', 'debit')->sum('amount_paisa');
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [2, 200]]);
        $this->requirePositive($lines);
        [$in, $fees] = [$lines->where('side', 'debit'), $lines->where('side', 'credit')];

        if ($voucher->party_id === null || $in->count() !== 1 || $fees->isEmpty() || (int) $fees->sum('amount_paisa') !== (int) $in->first()->amount_paisa) {
            throw new VoucherException('edu_fee_parts', __('edu_fees.errors.voucher_parts'));
        }

        $this->paymentAccount($voucher, $in->first()->account_id);

        if ($fees->contains(fn (VoucherLine $l) => ! in_array((string) $this->account($voucher, $l->account_id)->code, self::ACCOUNTS, true))) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return $lines->map(fn (VoucherLine $line) => ['account' => $line->account_id, $line->side => (int) $line->amount_paisa, 'asset_id' => null, 'description' => $line->description,
            'operation_id' => $line->side === 'credit' ? $line->operation_id : null, 'party_id' => $line->side === 'credit' ? $voucher->party_id : null])->values()->all();
    }
}
