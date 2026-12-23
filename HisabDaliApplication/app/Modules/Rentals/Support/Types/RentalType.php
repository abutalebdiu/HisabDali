<?php

namespace App\Modules\Rentals\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Rentals\Models\Rental;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * M39.03 What the vouchers of a rental share: the header names the rental
 * (operation_id) and its customer (party_id), and lines on 1100 and 2140
 * carry both, so what is open of one rental is read from the ledger. Money
 * accounts carry neither. Added by hand (batch 24).
 */
abstract class RentalType extends BaseVoucherType
{
    public function auditPrefix(): string
    {
        return 'transport.rental.'.$this->key();
    }

    protected function ofRental(Voucher $voucher): void
    {
        $rental = $voucher->operation_id === null ? null : Rental::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->find($voucher->operation_id);

        if ($rental === null || $voucher->party_id === null || (string) $rental->party_id !== (string) $voucher->party_id) {
            throw new VoucherException('rental_parts', __('rentals.errors.voucher_parts'));
        }
    }

    /** One payment line above zero on an account of the business. */
    protected function onePayment(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::PAYMENT => [1, 1]]);
        $this->requirePositive($lines);
        $this->paymentAccount($voucher, $lines->first()->account_id);
        $this->ofRental($voucher);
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
