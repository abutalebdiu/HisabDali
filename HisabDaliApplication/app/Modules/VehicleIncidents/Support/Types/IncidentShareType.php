<?php

namespace App\Modules\VehicleIncidents\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\VehicleIncidents\Support\IncidentSettings;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * VS · incident_share (incident_share.v1, M37.06): the part of the cost that
 * the driver bears. Dr 1100 (driver) / Cr 5960 (vehicle); no money moves. He
 * pays it off with his daily deposits, where it is part of what he owes.
 * [To confirm with the accountant, G4.] Added by hand (batch 24).
 */
final class IncidentShareType extends IncidentType
{
    public function key(): string
    {
        return 'incident_share';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1]]);
        $this->requirePositive($lines);
        $this->requireVehicle($voucher);
        $this->requireAccount($voucher, $lines, (string) IncidentSettings::get('back_account'));

        if ($voucher->party_id === null) {
            throw new VoucherException('incident_driver', __('vehicle_incidents.errors.no_driver'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $line = $lines->first();

        return [
            ['account' => (string) IncidentSettings::get('due_account'), 'debit' => (int) $line->amount_paisa, 'party_id' => $voucher->party_id, 'asset_id' => null, 'operation_id' => null],
            ['account' => $line->account_id, 'credit' => (int) $line->amount_paisa, 'party_id' => null, 'asset_id' => $voucher->asset_id, 'operation_id' => null],
        ];
    }
}
