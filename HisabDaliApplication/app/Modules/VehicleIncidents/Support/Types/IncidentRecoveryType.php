<?php

namespace App\Modules\VehicleIncidents\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\VehicleIncidents\Support\IncidentSettings;
use Illuminate\Support\Collection;

/**
 * VR · incident_recovery (incident_recovery.v1, M37.06): money from an
 * insurer or the other side. One payment line: Dr the account it came to /
 * Cr 5960 (vehicle), so the cost goes down on a line of its own; it is never
 * income. [To confirm with the accountant, G4.] Added by hand (batch 24).
 */
final class IncidentRecoveryType extends IncidentType
{
    public function key(): string
    {
        return 'incident_recovery';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::PAYMENT => [1, 1]]);
        $this->requirePositive($lines);
        $this->requireVehicle($voucher);
        $this->paymentAccount($voucher, $lines->first()->account_id);
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $line = $lines->first();
        $back = SystemAccounts::ensure((string) $voucher->business_id, (string) IncidentSettings::get('back_account'));

        return [
            ['account' => $line->account_id, 'debit' => (int) $line->amount_paisa, 'party_id' => null, 'asset_id' => null, 'operation_id' => null],
            ['account' => (string) $back->getKey(), 'credit' => (int) $line->amount_paisa, 'party_id' => null, 'asset_id' => $voucher->asset_id, 'operation_id' => null],
        ];
    }
}
