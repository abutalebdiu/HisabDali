<?php

namespace App\Modules\CoopProfit\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\CoopMembers\Support\CoopBooks;
use App\Modules\CoopProfit\Support\ProfitPlan;
use Illuminate\Support\Collection;

/**
 * GD · coop_profit_pay (coop_profit_pay.v1, M49.05): shared profit given.
 *
 *     Dr 2210 the member / Cr cash, bank or wallet
 *     Dr 2210 the member / Cr 2200 the member: into the savings, no money moves
 *     Dr 2220 / Cr cash, bank or wallet: to the cooperative development fund, nobody named
 *
 * Added by hand (batch 31).
 */
final class CoopProfitPayType extends CoopProfitType
{
    public function key(): string
    {
        return 'coop_profit_pay';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [2, 2]]);
        $this->requirePositive($lines);
        $this->balanced($lines);
        $codes = $this->codes($voucher, $lines);
        [$from, $to] = [$lines->firstWhere('side', 'debit'), $lines->firstWhere('side', 'credit')];
        $member = $voucher->party_id !== null;

        if ($codes[(string) $from->account_id] !== ($member ? ProfitPlan::MEMBERS : ProfitPlan::ACCOUNTS['dev'])) {
            throw $this->wrong();
        }

        if (! $member || $codes[(string) $to->account_id] !== CoopBooks::SAVINGS) {
            $this->paymentAccount($voucher, $to->account_id);
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $codes = $this->codes($voucher, $lines);

        return $lines->map(fn (VoucherLine $l) => ['account' => $l->account_id, $l->side => (int) $l->amount_paisa, 'operation_id' => null, 'asset_id' => null, 'description' => $l->description,
            'party_id' => in_array($codes[(string) $l->account_id], [ProfitPlan::MEMBERS, CoopBooks::SAVINGS], true) ? $voucher->party_id : null])->values()->all();
    }
}
