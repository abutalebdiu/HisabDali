<?php

namespace App\Modules\TravelBookings\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\TravelBookings\Support\Payments;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/** TM · travel_receipt (travel_receipt.v1, M44.03): an instalment comes in: Dr money / Cr 2160 (paid ahead), or Cr 1100 once the journey is income (meta "to"). [To confirm with the accountant, G4.] Added by hand (batch 27). */
final class TravelReceiptType extends TravelType
{
    public function key(): string
    {
        return 'travel_receipt';
    }

    protected function accounts(): array
    {
        return [];
    }

    protected function moneySide(): ?string
    {
        return 'debit';
    }

    /** The money is the sum of the voucher; there is no other line. */
    public function subtotalMode(): string
    {
        return 'all_lines';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::PAYMENT => [1, 1]]);
        $this->requirePositive($lines);
        $this->paymentAccount($voucher, $lines->first()->account_id);
        $this->bookingOf($voucher);

        if (! in_array(self::to($voucher), [Payments::HELD, Payments::DUE], true)) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $amount = (int) $lines->first()->amount_paisa;

        return [
            ['account' => $lines->first()->account_id, 'debit' => $amount, 'party_id' => null, 'asset_id' => null, 'operation_id' => null],
            ['account' => self::to($voucher), 'credit' => $amount, 'party_id' => $voucher->party_id, 'asset_id' => null, 'operation_id' => $this->bookingOf($voucher)->operation_id],
        ];
    }

    /** 2160 or 1100. */
    public static function to(Voucher $voucher): string
    {
        return (string) (((array) $voucher->meta)['to'] ?? '');
    }
}
