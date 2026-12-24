<?php

namespace App\Modules\CoopProfit\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\CoopProfit\Support\ProfitPlan;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * GP · coop_profit (coop_profit.v1, M49.05): the profit of a closed year shared out.
 *
 *     Dr 3010 capital / Cr 3070 reserve fund, 3080 bad debts, 3090 other funds, 2220 cooperative development fund, 2210 each member
 *
 * Every line is an account with its side; a member stands on the line, never
 * on the voucher. Added by hand (batch 31).
 */
class CoopProfitType extends BaseVoucherType
{
    public function key(): string
    {
        return 'coop_profit';
    }

    public function auditPrefix(): string
    {
        return 'community.association.'.$this->key();
    }

    /** What is shared and who gets it stays out of the change log (Vouchers::create). */
    public function auditsSum(): bool
    {
        return false;
    }

    public function subtotalMode(): string
    {
        return 'debit_side';
    }

    /** Nothing is owed on the voucher itself; what a member has still to get stands on 2210. */
    public function paidOf(Voucher $voucher, Collection $lines): int
    {
        return (int) $lines->where('side', 'debit')->sum('amount_paisa');
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [2, 499]]);
        $this->requirePositive($lines);
        $this->balanced($lines);
        blank($voucher->meta['share_id'] ?? null) && throw $this->wrong();
        $codes = $this->codes($voucher, $lines);

        foreach ($lines as $line) {
            $code = $codes[(string) $line->account_id];
            $fits = $line->side === 'debit' ? $code === ProfitPlan::CAPITAL : in_array($code, [...array_values(ProfitPlan::ACCOUNTS), ProfitPlan::MEMBERS], true);

            if (! $fits || ($line->party_id !== null) !== ($code === ProfitPlan::MEMBERS)) {
                throw $this->wrong();
            }
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return $lines->map(fn (VoucherLine $l) => ['account' => $l->account_id, $l->side => (int) $l->amount_paisa, 'party_id' => $l->party_id, 'operation_id' => null, 'asset_id' => null, 'description' => $l->description])->values()->all();
    }

    protected function balanced(Collection $lines): void
    {
        if ($lines->where('side', 'debit')->count() !== 1 || (int) $lines->where('side', 'debit')->sum('amount_paisa') !== (int) $lines->where('side', 'credit')->sum('amount_paisa')) {
            throw $this->wrong();
        }
    }

    /** Codes by account id, each account read once. @return array<string, string> */
    protected function codes(Voucher $voucher, Collection $lines): array
    {
        return $lines->pluck('account_id')->unique()->mapWithKeys(fn ($id) => [(string) $id => (string) $this->account($voucher, $id)->code])->all();
    }

    protected function wrong(): VoucherException
    {
        return new VoucherException('coop_profit_parts', __('coop_profit.errors.voucher_parts'));
    }
}
