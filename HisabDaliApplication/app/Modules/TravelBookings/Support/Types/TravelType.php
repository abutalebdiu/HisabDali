<?php

namespace App\Modules\TravelBookings\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\TravelBookings\Models\TravelBooking;
use App\Modules\TravelBookings\Support\Payments;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * M44.03 What the vouchers of a booking share: the header names the
 * operation of the group and the customer, meta the booking; lines on 2160
 * and 1100 carry the customer and the operation of the booking, money
 * carries neither, income and charges keep the operation of the group. Both
 * sides are written out line by line. [To confirm with the accountant, G4.]
 * Added by hand (batch 27).
 */
abstract class TravelType extends BaseVoucherType
{
    /** @return array<string, string> account code => its side */
    abstract protected function accounts(): array;

    /** debit: money in; credit: money out; null: no money. */
    abstract protected function moneySide(): ?string;

    public function auditPrefix(): string
    {
        return 'service.travel.'.$this->key();
    }

    public function subtotalMode(): string
    {
        return 'debit_side';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, count($this->accounts())], VoucherLine::PAYMENT => [0, $this->moneySide() === null ? 0 : 1]]);
        $this->requirePositive($lines);
        $this->bookingOf($voucher);
        $seen = [];

        foreach ($this->ofKind($lines, VoucherLine::ACCOUNT) as $line) {
            $code = (string) $this->account($voucher, $line->account_id)->code;

            if (($this->accounts()[$code] ?? null) !== $line->side || isset($seen[$code])) {
                throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
            }

            $seen[$code] = true;
        }

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            $this->paymentAccount($voucher, $line->account_id);
        }

        if ((int) $lines->sum(fn (VoucherLine $l) => ($this->sideOf($l) === 'debit' ? 1 : -1) * (int) $l->amount_paisa) !== 0) {
            throw new VoucherException('travel_sides', __('travel_bookings.errors.voucher_sides'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $booking = $this->bookingOf($voucher);

        return $lines->map(function (VoucherLine $line) use ($voucher, $booking) {
            $row = ['account' => $line->account_id, $this->sideOf($line) => (int) $line->amount_paisa, 'party_id' => null, 'asset_id' => null];

            if ($line->line_kind === VoucherLine::PAYMENT) {
                return $row + ['operation_id' => null];
            }

            $own = in_array((string) $this->account($voucher, $line->account_id)->code, [Payments::HELD, Payments::DUE], true);

            return $own ? ['party_id' => $voucher->party_id, 'operation_id' => $booking->operation_id] + $row : $row + ['description' => $line->description];
        })->values()->all();
    }

    protected function sideOf(VoucherLine $line): string
    {
        return $line->line_kind === VoucherLine::PAYMENT ? (string) $this->moneySide() : (string) $line->side;
    }

    /** @throws VoucherException not a booking of this business and customer */
    protected function bookingOf(Voucher $voucher): TravelBooking
    {
        $booking = Payments::bookingOf($voucher);

        if ($booking === null || $voucher->party_id === null || (string) $booking->party_id !== (string) $voucher->party_id) {
            throw new VoucherException('travel_parts', __('travel_bookings.errors.voucher_parts'));
        }

        return $booking;
    }
}
