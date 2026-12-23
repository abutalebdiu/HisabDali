<?php

namespace App\Modules\VehicleIncidents\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\VehicleIncidents\Support\IncidentSettings;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * VI · incident_cost (incident_cost.v1, M37.06): what an accident, damage or
 * a fine costs. One account line on 5955 and at most one payment line:
 * Dr 5955 (vehicle) / Cr the payment account, and Cr 2010 (party) for what
 * is not paid yet. [To confirm with the accountant, G4.] Added by hand
 * (batch 24).
 */
final class IncidentCostType extends IncidentType
{
    public function key(): string
    {
        return 'incident_cost';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1], VoucherLine::PAYMENT => [0, 1]]);
        $this->requirePositive($lines);
        $this->requireVehicle($voucher);
        $this->requireAccount($voucher, $lines, (string) IncidentSettings::get('cost_account'));
        $paid = $this->ofKind($lines, VoucherLine::PAYMENT)->first();
        $paid === null || $this->paymentAccount($voucher, $paid->account_id);

        if ($this->left($lines) > 0 && $voucher->party_id === null) {
            throw new VoucherException('due_needs_party', __('vehicle_incidents.errors.due_party'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $cost = $this->ofKind($lines, VoucherLine::ACCOUNT)->first();
        $rows = [['account' => $cost->account_id, 'debit' => (int) $cost->amount_paisa, 'party_id' => null, 'asset_id' => $voucher->asset_id, 'operation_id' => null]];

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $paid) {
            $rows[] = ['account' => $paid->account_id, 'credit' => (int) $paid->amount_paisa, 'party_id' => null, 'asset_id' => null, 'operation_id' => null];
        }

        if (($left = $this->left($lines)) > 0) {
            $rows[] = ['account' => (string) IncidentSettings::get('payable_account'), 'credit' => $left, 'party_id' => $voucher->party_id, 'asset_id' => null, 'operation_id' => null];
        }

        return $rows;
    }

    private function left(Collection $lines): int
    {
        return (int) $this->ofKind($lines, VoucherLine::ACCOUNT)->sum('amount_paisa') - (int) $this->ofKind($lines, VoucherLine::PAYMENT)->sum('amount_paisa');
    }
}
