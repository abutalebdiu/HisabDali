<?php

namespace App\Modules\ServiceBooks\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/** M81.11 What the vouchers about HisabDali's fee and about letting off share: one line on one system account against what the buyer owes (1100), no money. Added by hand (batch 23). */
abstract class ServiceMoveType extends BaseVoucherType
{
    /** The system account of the line. */
    abstract protected function accountCode(): string;

    /** The side of that account; the buyer's 1100 stands on the other. */
    abstract protected function side(): string;

    public function auditPrefix(): string
    {
        return 'commerce.service.books.'.$this->key();
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1]]);
        $this->requirePositive($lines);

        if ($voucher->party_id === null) {
            throw new VoucherException('service_party', __('service_books.errors.party'));
        }

        if ($this->account($voucher, $lines->first()->account_id)->code !== $this->accountCode()) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $amount = (int) $lines->first()->amount_paisa;
        $none = ['party_id' => null, 'asset_id' => null, 'operation_id' => null];

        return [
            ['account' => $lines->first()->account_id, $this->side() => $amount, 'operation_id' => $voucher->operation_id] + $none,
            ['account' => '1100', $this->side() === 'debit' ? 'credit' : 'debit' => $amount, 'party_id' => $voucher->party_id] + $none,
        ];
    }
}
