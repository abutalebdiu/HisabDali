<?php

namespace App\Modules\Trips\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Trips\Support\TripSettings;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * TF · trip_freight (trip_freight.v1, M39.04): the freight of a load, or the
 * fares of a bus. One account line on 4952 and, when money came at once, one
 * payment line:
 *
 *   Dr payment account     what was paid at once
 *   Dr 1100 (customer, trip)   the rest
 *   Cr 4952 (vehicle, trip)    the whole
 *
 * [To confirm with the accountant, G4.] Added by hand (batch 24).
 */
final class TripFreightType extends BaseVoucherType
{
    public function key(): string
    {
        return 'trip_freight';
    }

    public function auditPrefix(): string
    {
        return 'transport.trip.freight';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1], VoucherLine::PAYMENT => [0, 1]]);
        $this->requirePositive($lines);

        if ($voucher->asset_id === null || $voucher->operation_id === null || ($voucher->party_id === null && (int) $voucher->paid_paisa < (int) $voucher->total_paisa)) {
            throw new VoucherException('trip_parts', __('trips.errors.voucher_parts'));
        }

        if ($this->account($voucher, $this->ofKind($lines, VoucherLine::ACCOUNT)->first()->account_id)->code !== TripSettings::INCOME) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            $this->paymentAccount($voucher, $line->account_id);
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $income = $this->ofKind($lines, VoucherLine::ACCOUNT)->first();
        $rows = [];

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            $rows[] = ['account' => $line->account_id, 'debit' => (int) $line->amount_paisa, 'party_id' => null, 'asset_id' => null, 'operation_id' => null];
        }

        $rows[] = ['account' => TripSettings::DUE, 'debit' => (int) $voucher->total_paisa - (int) $voucher->paid_paisa, 'party_id' => $voucher->party_id, 'asset_id' => null, 'operation_id' => $voucher->operation_id];
        $rows[] = ['account' => $income->account_id, 'credit' => (int) $income->amount_paisa, 'party_id' => null, 'asset_id' => $voucher->asset_id, 'operation_id' => $voucher->operation_id];

        return $rows;
    }
}
