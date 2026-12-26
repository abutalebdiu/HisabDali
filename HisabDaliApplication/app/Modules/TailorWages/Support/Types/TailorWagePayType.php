<?php

namespace App\Modules\TailorWages\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/** DT · tailor_wage_pay (tailor_wage_pay.v1, M62.04): money given to a tailor: Dr 2020 (the person) / Cr cash, bank or wallet. [To confirm with the accountant.] Added by hand (batch 38). */
final class TailorWagePayType extends BaseVoucherType
{
    public function key(): string
    {
        return 'tailor_wage_pay';
    }

    public function auditPrefix(): string
    {
        return 'commerce.tailoring.wage.'.$this->key();
    }

    /** What somebody gets stays out of the change log (Vouchers::create). */
    public function auditsSum(): bool
    {
        return false;
    }

    /** The journal is open to more people than the pay: whose it is and the words written with it stay out of it. */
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
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1], VoucherLine::PAYMENT => [1, 1]]);
        $this->requirePositive($lines);
        [$owed, $money] = [$this->ofKind($lines, VoucherLine::ACCOUNT)->first(), $this->ofKind($lines, VoucherLine::PAYMENT)->first()];
        $this->paymentAccount($voucher, $money->account_id);

        if ($voucher->party_id === null || $owed->side !== 'debit' || (int) $owed->amount_paisa !== (int) $money->amount_paisa) {
            throw new VoucherException('tailor_wage_parts', __('tailor_wages.errors.voucher_parts'));
        }

        if ((string) $this->account($voucher, $owed->account_id)->code !== '2020') {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return $lines->map(fn (VoucherLine $line) => $line->line_kind === VoucherLine::PAYMENT
            ? ['account' => $line->account_id, 'credit' => (int) $line->amount_paisa, 'party_id' => null, 'operation_id' => null, 'asset_id' => null]
            : ['account' => $line->account_id, 'debit' => (int) $line->amount_paisa, 'party_id' => $voucher->party_id, 'operation_id' => null, 'asset_id' => null, 'description' => $line->description])->values()->all();
    }
}
