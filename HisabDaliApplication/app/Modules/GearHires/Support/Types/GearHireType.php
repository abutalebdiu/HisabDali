<?php

namespace App\Modules\GearHires\Support\Types;

use App\Models\Operation;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * M68.05 What the vouchers of a deposit for things lent share: the header
 * names the hire (operation_id of type gear_hire) and its customer
 * (party_id), and lines on 1100 and 2140 carry both, so what is open of one
 * hire is read from the ledger. Money accounts carry neither. The pattern of
 * a rental of vehicles (M39.03). Added by hand (batch 41).
 */
abstract class GearHireType extends BaseVoucherType
{
    /** What the customer owes. */
    public const DUE = '1100';

    /** Deposits held, to be given back. */
    public const DEPOSIT = '2140';

    public function auditPrefix(): string
    {
        return 'service.events.hire.'.$this->key();
    }

    protected function ofHire(Voucher $voucher): void
    {
        $hire = $voucher->operation_id === null ? null : Operation::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('operation_type', Operation::GEAR_HIRE)->find($voucher->operation_id);

        if ($hire === null || $voucher->party_id === null || (string) $hire->party_id !== (string) $voucher->party_id) {
            throw new VoucherException('hire_parts', __('gear_hires.errors.voucher_parts'));
        }
    }

    /** One payment line above zero on an account of the business. */
    protected function onePayment(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::PAYMENT => [1, 1]]);
        $this->requirePositive($lines);
        $this->paymentAccount($voucher, $lines->first()->account_id);
        $this->ofHire($voucher);
    }

    /** @return array<string, mixed> money in or out */
    protected function moneyRow(string $accountId, string $side, int $amount): array
    {
        return ['account' => $accountId, $side => $amount, 'party_id' => null, 'asset_id' => null, 'operation_id' => null];
    }

    /** @return array<string, mixed> on 1100 or 2140 */
    protected function customerRow(Voucher $voucher, string $code, string $side, int $amount): array
    {
        return ['account' => $code, $side => $amount, 'party_id' => $voucher->party_id, 'asset_id' => null, 'operation_id' => $voucher->operation_id];
    }
}
