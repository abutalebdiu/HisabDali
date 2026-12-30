<?php

namespace App\Modules\Labour\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Labour\Support\LabourSettings;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/** M07.03 What an advance to a worker and its coming back share: one line of money, the worker on 1110. Added by hand (batch 50). */
abstract class AdvanceMoneyType extends BaseVoucherType
{
    /** @return list<array<string, mixed>> */
    abstract protected function rows(Voucher $voucher, VoucherLine $money): array;

    public function auditPrefix(): string
    {
        return 'agri.labor.'.$this->key();
    }

    /** What somebody was given stays out of the change log (Vouchers::create). */
    public function auditsSum(): bool
    {
        return false;
    }

    /** Whose it is, as with a wage payment; the note stays on the voucher (a family's need is nobody else's). */
    public function memo(Voucher $voucher): ?string
    {
        return mb_substr((string) __('wage_advances.memo.'.$this->key(), ['name' => $voucher->party?->name, 'number' => $voucher->number], 'bn'), 0, 250);
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::PAYMENT => [1, 1]]);
        $this->requirePositive($lines);
        $this->paymentAccount($voucher, $lines->first()->account_id);

        if ($voucher->party_id === null) {
            throw new VoucherException('wage_party', __('wage_advances.errors.voucher_party'));
        }

        if ($voucher->operation_id !== null) {
            throw new VoucherException('wage_no_crop', __('wage_advances.errors.voucher_crop'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return $this->rows($voucher, $lines->first());
    }

    /** @return array<string, mixed> */
    protected function advanceRow(Voucher $voucher, string $side, int $paisa): array
    {
        return ['account' => LabourSettings::account('advance'), $side => $paisa, 'party_id' => $voucher->party_id, 'operation_id' => null, 'asset_id' => null];
    }

    /** @return array<string, mixed> */
    protected function moneyRow(VoucherLine $money, string $side): array
    {
        return ['account' => $money->account_id, $side => (int) $money->amount_paisa, 'party_id' => null, 'operation_id' => null, 'asset_id' => null];
    }
}
