<?php

namespace App\Modules\Instalments\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Instalments\Support\InstalmentSettings;
use App\Modules\Vouchers\Support\BaseVoucherType;
use Illuminate\Support\Collection;

/**
 * AP · asset_purchase (asset_purchase.v1, M13.10): a thing bought in
 * instalments. One account line on a fixed asset account with the cash
 * price, and one payment line with what was paid down (none when nothing
 * was). Dr the asset / Cr the money, Cr 2120 what is still owed (seller,
 * plan). Interest is not in it: it becomes a cost when it is paid. Added by
 * hand (batch 21).
 */
final class AssetPurchaseType extends BaseVoucherType
{
    use OfPlan;

    public function key(): string
    {
        return 'asset_purchase';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $plan = $this->plan($voucher);
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1], VoucherLine::PAYMENT => [0, 1]]);
        $this->requirePositive($lines);
        $account = $this->account($voucher, $this->ofKind($lines, VoucherLine::ACCOUNT)[0]->account_id);

        if ($account->subtype !== 'fixed_asset' || ! $account->isActive()) {
            throw InstalmentSettings::refuse('no_account', [], 'account_id');
        }
        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            $this->paymentAccount($voucher, $line->account_id);
        }
        if ((int) $voucher->total_paisa !== $plan->price_paisa || (int) $voucher->paid_paisa !== $plan->down_paisa) {
            throw InstalmentSettings::refuse('not_of_plan', [], 'price');
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $plan = $this->plan($voucher);
        $line = $this->ofKind($lines, VoucherLine::ACCOUNT)[0];
        $rows = [['account' => $line->account_id, 'debit' => (int) $line->amount_paisa, 'party_id' => null, 'operation_id' => $plan->operation_id, 'asset_id' => $plan->asset_id]];

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $paid) {
            $rows[] = ['account' => $paid->account_id, 'credit' => (int) $paid->amount_paisa, 'party_id' => null, 'operation_id' => null, 'asset_id' => null];
        }

        $rows[] = ['account' => (string) InstalmentSettings::get('debt_account'), 'credit' => (int) $voucher->total_paisa - (int) $voucher->paid_paisa, 'party_id' => $plan->party_id, 'operation_id' => $plan->operation_id, 'asset_id' => $plan->asset_id];

        return $rows;
    }
}
