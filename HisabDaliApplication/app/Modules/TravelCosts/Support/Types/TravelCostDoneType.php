<?php

namespace App\Modules\TravelCosts\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\TravelCosts\Support\Costs;
use Illuminate\Support\Collection;

/** TJ · travel_cost_done (travel_cost_done.v1, M44.05): the group left: Dr 5961 to 5963 / Cr 1160 with what was paid ahead for it, dated like its income. [Day and way to confirm with the accountant, G4.] Added by hand (batch 28). */
final class TravelCostDoneType extends TravelCostVoucher
{
    public function key(): string
    {
        return 'travel_cost_done';
    }

    public function subtotalMode(): string
    {
        return 'debit_side';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [2, 4]]);
        $this->requirePositive($lines);
        $this->groupOrFail($voucher);
        $codes = $lines->map(fn (VoucherLine $l) => $this->codeOf($voucher, $l->account_id, [Costs::AHEAD, ...array_values(Costs::ACCOUNTS)]));
        $this->sums($codes->unique()->count() === $lines->count() && (int) $lines->sum(fn (VoucherLine $l) => $l->side === 'debit' ? (int) $l->amount_paisa : -(int) $l->amount_paisa) === 0);
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return $lines->map(fn (VoucherLine $l) => ['account' => $l->account_id, (string) $l->side => (int) $l->amount_paisa, 'party_id' => null, 'asset_id' => null, 'operation_id' => $voucher->operation_id])->values()->all();
    }
}
