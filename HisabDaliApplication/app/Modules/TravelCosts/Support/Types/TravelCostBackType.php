<?php

namespace App\Modules\TravelCosts\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\TravelCosts\Support\Costs;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * TQ · travel_cost_back (travel_cost_back.v1, M44.05): a cost given back or
 * lost: Dr money or 2010 the supplier what comes back, Dr 5964 what is lost
 * (meta lost_paisa) / Cr where the cost stood (1160, 5961 to 5963, or 5964
 * when something comes back that was written as lost). [To confirm with the
 * accountant, G4.] Added by hand (batch 28).
 */
final class TravelCostBackType extends TravelCostVoucher
{
    public function key(): string
    {
        return 'travel_cost_back';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1], VoucherLine::PAYMENT => [0, 1]]);
        $this->requirePositive($lines);
        $this->groupOrFail($voucher);
        $code = $this->codeOf($voucher, $this->ofKind($lines, VoucherLine::ACCOUNT)->first()->account_id);

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            $this->paymentAccount($voucher, $line->account_id);
        }

        $lost = self::lost($voucher);
        $due = (int) $voucher->total_paisa - (int) $voucher->paid_paisa - $lost;
        $this->sums($lost >= 0 && $due >= 0 && ($code !== Costs::LOST || $lost === 0));

        if ($due > 0 && $voucher->party_id === null) {
            throw new VoucherException('travel_cost_supplier', __('travel_costs.errors.back_account'), ['field' => 'account_id']);
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $line = $this->ofKind($lines, VoucherLine::ACCOUNT)->first();
        $plain = ['party_id' => null, 'asset_id' => null, 'operation_id' => null];
        $rows = [];

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $pay) {
            $rows[] = ['account' => $pay->account_id, 'debit' => (int) $pay->amount_paisa] + $plain;
        }

        $lost = self::lost($voucher);

        if (($due = (int) $voucher->total_paisa - (int) $voucher->paid_paisa - $lost) > 0) {
            $rows[] = ['account' => '2010', 'debit' => $due, 'party_id' => $voucher->party_id] + $plain;
        }
        if ($lost > 0) {
            $rows[] = ['account' => Costs::LOST, 'debit' => $lost, 'operation_id' => $voucher->operation_id] + $plain;
        }

        $rows[] = ['account' => $line->account_id, 'credit' => (int) $line->amount_paisa, 'operation_id' => $voucher->operation_id, 'description' => $line->description] + $plain;

        return $rows;
    }

    private static function lost(Voucher $voucher): int
    {
        return (int) (((array) $voucher->meta)['lost_paisa'] ?? 0);
    }
}
