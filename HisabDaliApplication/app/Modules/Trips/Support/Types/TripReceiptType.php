<?php

namespace App\Modules\Trips\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Trips\Models\TripEntry;
use App\Modules\Trips\Support\TripSettings;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * TC · trip_receipt (trip_receipt.v1, M39.04): money of a customer for one
 * load, before the trip (an advance, 1100 below zero) or after it. One
 * payment line; meta.kind says which way it went:
 *
 *   receipt  Dr payment account / Cr 1100 (customer, trip)
 *   refund   Dr 1100 (customer, trip) / Cr payment account
 *
 * Added by hand (batch 24).
 */
final class TripReceiptType extends BaseVoucherType
{
    public function key(): string
    {
        return 'trip_receipt';
    }

    public function auditPrefix(): string
    {
        return 'transport.trip.receipt';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::PAYMENT => [1, 1]]);
        $this->requirePositive($lines);
        $this->paymentAccount($voucher, $lines->first()->account_id);

        if ($voucher->party_id === null || $voucher->operation_id === null || ! in_array($this->kind($voucher), [TripEntry::RECEIPT, TripEntry::REFUND], true)) {
            throw new VoucherException('trip_parts', __('trips.errors.voucher_parts'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $amount = (int) $lines->first()->amount_paisa;
        [$money, $due] = $this->kind($voucher) === TripEntry::RECEIPT ? ['debit', 'credit'] : ['credit', 'debit'];

        return [
            ['account' => $lines->first()->account_id, $money => $amount, 'party_id' => null, 'asset_id' => null, 'operation_id' => null],
            ['account' => TripSettings::DUE, $due => $amount, 'party_id' => $voucher->party_id, 'asset_id' => null, 'operation_id' => $voucher->operation_id],
        ];
    }

    private function kind(Voucher $voucher): string
    {
        return (string) (((array) $voucher->meta)['kind'] ?? '');
    }
}
