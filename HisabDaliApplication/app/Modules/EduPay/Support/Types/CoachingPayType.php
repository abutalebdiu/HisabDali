<?php

namespace App\Modules\EduPay\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\MosquePay\Support\MosquePay;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * ED · coaching_pay (coaching_pay.v1, M74.04): what a teacher of a coaching
 * centre earned: one line of cost for each batch, one of what he is owed.
 *
 *   Dr 5140 pay, with the operation of the batch / Cr 2020 owed, the teacher
 *
 * [To confirm with the accountant.] Added by hand (batch 44).
 */
final class CoachingPayType extends BaseVoucherType
{
    public function key(): string
    {
        return 'coaching_pay';
    }

    public function auditPrefix(): string
    {
        return 'education.coaching.pay.'.$this->key();
    }

    /** What somebody earns stays out of the change log (Vouchers::create). */
    public function auditsSum(): bool
    {
        return false;
    }

    /** The journal is open to more people than the pay: whose post it is and the words written with it stay out of it. */
    public function memo(Voucher $voucher): ?string
    {
        return __('vouchers.types.'.$this->key(), [], 'bn').' '.$voucher->number;
    }

    public function subtotalMode(): string
    {
        return 'debit_side';
    }

    /** Settled in itself: what the person is owed is read from the ledger. */
    public function paidOf(Voucher $voucher, Collection $lines): int
    {
        return (int) $lines->where('side', 'debit')->sum('amount_paisa');
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [2, 200]]);
        $this->requirePositive($lines);
        [$costs, $owed] = [$lines->where('side', 'debit'), $lines->where('side', 'credit')];

        if ($costs->isEmpty() || $owed->count() !== 1 || (int) $costs->sum('amount_paisa') !== (int) $owed->first()->amount_paisa || $voucher->party_id === null) {
            throw new VoucherException('edu_pay_parts', __('edu_pay.errors.voucher_parts'));
        }

        if ($costs->contains(fn (VoucherLine $l) => (string) $this->account($voucher, $l->account_id)->code !== MosquePay::COST) || (string) $this->account($voucher, $owed->first()->account_id)->code !== MosquePay::OWED) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return $lines->map(fn (VoucherLine $line) => ['account' => $line->account_id, $line->side => (int) $line->amount_paisa, 'party_id' => $voucher->party_id, 'operation_id' => $line->side === 'debit' ? $line->operation_id : null, 'asset_id' => null, 'description' => $line->description])->values()->all();
    }
}
