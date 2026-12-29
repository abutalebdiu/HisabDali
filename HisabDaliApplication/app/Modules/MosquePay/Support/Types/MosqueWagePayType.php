<?php

namespace App\Modules\MosquePay\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\MosquePay\Support\MosquePay;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/** (Batch 45: the operation of the owed line, M76.04, goes along; a mosque and a school write none.) MP · mosque_wage_pay (mosque_wage_pay.v1, M48.03): money given to the imam, muazzin or khadem: Dr 2020 (the person) / Cr cash, bank or wallet, out of the fund of the voucher. [To confirm with the accountant.] Added by hand (batch 30). */
class MosqueWagePayType extends BaseVoucherType
{
    public function key(): string
    {
        return 'mosque_wage_pay';
    }

    public function auditPrefix(): string
    {
        return 'community.mosque.pay.'.$this->key();
    }

    /** What somebody gets stays out of the change log (Vouchers::create). */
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

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1], VoucherLine::PAYMENT => [1, 1]]);
        $this->requirePositive($lines);
        [$owed, $money] = [$this->ofKind($lines, VoucherLine::ACCOUNT)->first(), $this->ofKind($lines, VoucherLine::PAYMENT)->first()];
        $this->paymentAccount($voucher, $money->account_id);

        if ($voucher->party_id === null || $owed->side !== 'debit' || (int) $owed->amount_paisa !== (int) $money->amount_paisa) {
            throw new VoucherException('mosque_pay_parts', __('mosque_pay.errors.voucher_parts'));
        }

        if ((string) $this->account($voucher, $owed->account_id)->code !== MosquePay::OWED) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return $lines->map(fn (VoucherLine $line) => $line->line_kind === VoucherLine::PAYMENT
            ? ['account' => $line->account_id, 'credit' => (int) $line->amount_paisa, 'party_id' => null, 'operation_id' => null, 'asset_id' => null]
            : ['account' => $line->account_id, 'debit' => (int) $line->amount_paisa, 'party_id' => $voucher->party_id, 'operation_id' => $line->operation_id, 'asset_id' => null, 'description' => $line->description])->values()->all();
    }
}
