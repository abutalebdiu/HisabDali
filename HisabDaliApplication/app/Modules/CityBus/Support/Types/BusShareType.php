<?php

namespace App\Modules\CityBus\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\CityBus\Support\BusSettings;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * BO · bus_share (bus_share.v1, M40.03): what the other owners of a bus get
 * of its income for a time: Dr 5985 / Cr 2150, one line for each owner. The
 * vehicle is on the voucher but not on the lines, so its own income and
 * costs stay what they were. [To confirm with the accountant, G4.] Added by
 * hand (batch 26).
 */
final class BusShareType extends BaseVoucherType
{
    public function key(): string
    {
        return 'bus_share';
    }

    public function auditPrefix(): string
    {
        return 'transport.city_bus.share';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, (int) BusSettings::get('owners_max')]]);
        $this->requirePositive($lines);

        foreach ($lines as $line) {
            if ($line->party_id === null || $this->account($voucher, $line->account_id)->code !== BusSettings::SHARED) {
                throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
            }
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $rows = [];

        foreach ($lines as $line) {
            $rows[] = ['account' => $line->account_id, 'debit' => (int) $line->amount_paisa, 'party_id' => $line->party_id, 'asset_id' => null, 'operation_id' => null];
            $rows[] = ['account' => BusSettings::OWED, 'credit' => (int) $line->amount_paisa, 'party_id' => $line->party_id, 'asset_id' => null, 'operation_id' => null];
        }

        return $rows;
    }
}
