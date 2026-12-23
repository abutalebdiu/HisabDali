<?php

namespace App\Modules\Rentals\Support;

use App\Models\Voucher;
use App\Modules\Ledger\Support\Money;
use App\Modules\Rentals\Models\Rental;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/**
 * M39.03 Vouchers of a rental that are reversed, from whatever page. The
 * order is the other way round of the writing: money that went back before
 * the money that came in, what was taken of a deposit before the bill. After
 * it the rental stands as its money does. Added by hand (batch 24).
 */
final class RentalKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        // The rental is locked before the voucher, as when money is written.
        if (($row = self::rental($voucher)) === null || ! $voucher->isPosted()) {
            return;
        }

        $money = RentalMoney::of($row);
        $amount = (int) $voucher->total_paisa;

        match (true) {
            $voucher->voucher_type === 'rental_deposit' && $money['deposit'] < $amount => self::refuse('back_first'),
            $voucher->voucher_type === 'rental_receipt' && $money['paid'] < $amount => self::refuse('refund_first'),
            $voucher->voucher_type === 'rental_receipt' && $row->state === Rental::CANCELLED && $money['bill'] > $money['paid'] - $amount => self::refuse('kept_first'),
            // Part of the deposit was taken for this bill.
            $voucher->voucher_type === 'rental_invoice' && $row->state !== Rental::CANCELLED && ($taken = self::taken($row)) > 0 => self::refuse('taken_first', ['amount' => Money::show($taken)]),
            default => null,
        };
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if (($row = self::rental($voucher)) === null) {
            return;
        }

        if ((string) $row->invoice_voucher_id === (string) $voucher->getKey()) {
            Rentals::write($row, ['invoice_voucher_id' => null]);
        }

        Rentals::settle($row);
    }

    /** What was taken of the deposit for the rent and still stands. */
    public static function taken(Rental $row): int
    {
        return (int) RentalBooks::live($row)->where('voucher_type', 'rental_deposit_back')->selectRaw('coalesce(sum(total_paisa - paid_paisa), 0) as n')->value('n');
    }

    private static function rental(Voucher $voucher): ?Rental
    {
        if ($voucher->operation_id === null || ! in_array($voucher->voucher_type, RentalBooks::TYPES, true)) {
            return null;
        }

        $rental = Rental::query()->withoutGlobalScope('business')->find($voucher->operation_id);

        return $rental === null ? null : Rentals::lock($rental);
    }

    /** @param array<string, string> $values */
    private static function refuse(string $reason, array $values = []): never
    {
        throw new VoucherException('rental_'.$reason, __('rentals.errors.'.$reason, $values), ['field' => 'reason']);
    }
}
