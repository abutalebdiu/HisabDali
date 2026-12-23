<?php

namespace App\Modules\Trips\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Trips\Support\TripSettings;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * TD · trip_reduction (trip_reduction.v1, M39.04): less is paid than was
 * agreed (goods short, late, or let off): Dr 4960, income down on a line of
 * its own (vehicle, trip) / Cr 1100 (customer, trip). No money moves. [To
 * confirm with the accountant, G4.] Added by hand (batch 24).
 */
final class TripReductionType extends BaseVoucherType
{
    public function key(): string
    {
        return 'trip_reduction';
    }

    public function auditPrefix(): string
    {
        return 'transport.trip.reduction';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1]]);
        $this->requirePositive($lines);

        if ($voucher->party_id === null || $voucher->operation_id === null || $voucher->asset_id === null) {
            throw new VoucherException('trip_parts', __('trips.errors.voucher_parts'));
        }

        if ($this->account($voucher, $lines->first()->account_id)->code !== TripSettings::REDUCTION) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $amount = (int) $lines->first()->amount_paisa;

        return [
            ['account' => $lines->first()->account_id, 'debit' => $amount, 'party_id' => null, 'asset_id' => $voucher->asset_id, 'operation_id' => $voucher->operation_id],
            ['account' => TripSettings::DUE, 'credit' => $amount, 'party_id' => $voucher->party_id, 'asset_id' => null, 'operation_id' => $voucher->operation_id],
        ];
    }
}
