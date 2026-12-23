<?php

namespace App\Modules\CityBus\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\CityBus\Support\BusSettings;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/** BY · bus_owner_pay (bus_owner_pay.v1, M40.03): money given to another owner of a bus out of what is owed: Dr 2150 (owner) / Cr money. Added by hand (batch 26). */
final class BusOwnerPayType extends BaseVoucherType
{
    public function key(): string
    {
        return 'bus_owner_pay';
    }

    public function auditPrefix(): string
    {
        return 'transport.city_bus.owner_pay';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::PAYMENT => [1, 1]]);
        $this->requirePositive($lines);
        $this->paymentAccount($voucher, $lines->first()->account_id);

        if ($voucher->party_id === null) {
            throw new VoucherException('bus_owner', __('bus_shares.errors.owner'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $line = $lines->first();

        return [
            ['account' => BusSettings::OWED, 'debit' => (int) $line->amount_paisa, 'party_id' => $voucher->party_id, 'asset_id' => null, 'operation_id' => null],
            ['account' => $line->account_id, 'credit' => (int) $line->amount_paisa, 'party_id' => null, 'asset_id' => null, 'operation_id' => null],
        ];
    }
}
