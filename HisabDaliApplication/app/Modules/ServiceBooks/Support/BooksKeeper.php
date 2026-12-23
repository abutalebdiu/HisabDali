<?php

namespace App\Modules\ServiceBooks\Support;

use App\Models\Voucher;
use App\Modules\ServiceBooks\Models\BookEntry;
use App\Modules\Vouchers\Support\VoucherKeeper;
use App\Modules\Vouchers\Support\Vouchers;

/**
 * M81.11 Vouchers of service bookings that are reversed, from whatever page:
 * one that was written by itself and is taken out by hand is never written
 * again; and an expense for HisabDali takes the entry about the buyers' fee
 * back with it. Added by hand (batch 23).
 */
final class BooksKeeper implements VoucherKeeper
{
    private const TYPES = ['sale', 'collection', 'service_fee', 'service_let_off'];

    public static function beforeReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type !== 'expense') {
            return;
        }

        foreach (Voucher::withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('ref_voucher_id', $voucher->getKey())->where('voucher_type', 'service_fee_paid')->where('status', Voucher::POSTED)->get() as $paid) {
            Vouchers::reverse($paid, (string) __('service_books.notes.with_expense', ['number' => $voucher->number], 'bn'));
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if (in_array($voucher->voucher_type, self::TYPES, true)) {
            // One that JobBooks takes back itself is marked "undone" before.
            BookEntry::query()->where('voucher_id', $voucher->getKey())->where('state', BookEntry::WRITTEN)->update(['state' => BookEntry::TAKEN_OUT, 'updated_at' => now()]);
        }
    }
}
