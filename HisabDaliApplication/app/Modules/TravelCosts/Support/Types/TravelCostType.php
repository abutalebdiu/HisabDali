<?php

namespace App\Modules\TravelCosts\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/** TB · travel_cost (travel_cost.v1, M44.05): a cost of a group: Dr 1160 before it leaves, 5961 to 5963 after that, 5964 when it was cancelled / Cr money, the rest Cr 2010 the supplier. [To confirm with the accountant, G4.] Added by hand (batch 28). */
final class TravelCostType extends TravelCostVoucher
{
    public function key(): string
    {
        return 'travel_cost';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1], VoucherLine::PAYMENT => [0, 1]]);
        $this->requirePositive($lines);
        $this->groupOrFail($voucher);
        $this->codeOf($voucher, $this->ofKind($lines, VoucherLine::ACCOUNT)->first()->account_id);

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            $this->paymentAccount($voucher, $line->account_id);
        }

        if ($voucher->party_id === null && (int) $voucher->paid_paisa !== (int) $voucher->total_paisa) {
            throw new VoucherException('travel_cost_supplier', __('travel_costs.errors.supplier'), ['field' => 'party_id']);
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $line = $this->ofKind($lines, VoucherLine::ACCOUNT)->first();
        $rows = [['account' => $line->account_id, 'debit' => (int) $line->amount_paisa, 'party_id' => null, 'asset_id' => null, 'operation_id' => $voucher->operation_id, 'description' => $line->description]];

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $pay) {
            $rows[] = ['account' => $pay->account_id, 'credit' => (int) $pay->amount_paisa, 'party_id' => null, 'asset_id' => null, 'operation_id' => null];
        }

        if (($due = (int) $voucher->total_paisa - (int) $voucher->paid_paisa) > 0) {
            $rows[] = ['account' => '2010', 'credit' => $due, 'party_id' => $voucher->party_id, 'asset_id' => null, 'operation_id' => null];
        }

        return $rows;
    }
}
