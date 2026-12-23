<?php

namespace App\Modules\Rentals\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Rentals\Support\RentalMoney;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * RI · rental_invoice (rental_invoice.v1, M39.03): the bill of a rental,
 * once, after the vehicle is back; also what is kept of an advance when a
 * booking is called off. Account lines on 4951: the rent and each charge.
 * Dr 1100 (customer, rental) what is to be paid, Dr 4960 (vehicle, rental)
 * what is let off / Cr 4951 (vehicle, rental) a row per line. No money moves
 * and no VAT is worked out. [To confirm with the accountant, G4.] Added by
 * hand (batch 24).
 */
final class RentalInvoiceType extends RentalType
{
    public function key(): string
    {
        return 'rental_invoice';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 99]]);
        $this->requirePositive($lines);
        $this->ofRental($voucher);

        if ($voucher->asset_id === null) {
            throw new VoucherException('rental_parts', __('rentals.errors.voucher_parts'));
        }

        foreach ($lines->pluck('account_id')->unique() as $id) {
            if ($this->account($voucher, $id)->code !== RentalMoney::INCOME) {
                throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
            }
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $ofVehicle = ['party_id' => null, 'asset_id' => $voucher->asset_id, 'operation_id' => $voucher->operation_id];
        $rows = [];
        (int) $voucher->total_paisa > 0 && $rows[] = $this->customerRow($voucher, RentalMoney::DUE, 'debit', (int) $voucher->total_paisa);
        (int) $voucher->discount_paisa > 0 && $rows[] = ['account' => RentalMoney::DISCOUNT, 'debit' => (int) $voucher->discount_paisa] + $ofVehicle;

        foreach ($lines as $line) {
            $rows[] = ['account' => $line->account_id, 'credit' => (int) $line->amount_paisa, 'description' => $line->description] + $ofVehicle;
        }

        return $rows;
    }
}
