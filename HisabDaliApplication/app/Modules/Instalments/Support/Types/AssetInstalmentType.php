<?php

namespace App\Modules\Instalments\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Instalments\Models\InstalmentPlan;
use App\Modules\Instalments\Support\InstalmentMoney;
use App\Modules\Instalments\Support\InstalmentSettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * AI · asset_instalment (asset_instalment.v1, M13.10): money paid on a plan.
 * The principal is one account line on 2120 with a payment line of the same
 * sum, the interest one charge line on 5210 paid from the same account (as a
 * loan repayment is written). Dr 2120 principal (seller, plan), Dr 5210
 * interest (asset, plan) / Cr the money. Added by hand (batch 21).
 */
final class AssetInstalmentType extends BaseVoucherType
{
    use OfPlan;

    public function key(): string
    {
        return 'asset_instalment';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $plan = $this->plan($voucher);
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [0, 1], VoucherLine::PAYMENT => [0, 1], VoucherLine::CHARGE => [0, 1]]);
        $this->requirePositive($lines);
        $principal = (int) $this->ofKind($lines, VoucherLine::ACCOUNT)->sum('amount_paisa');

        foreach ($this->ofKind($lines, VoucherLine::ACCOUNT) as $line) {
            if ($this->account($voucher, $line->account_id)->code !== (string) InstalmentSettings::get('debt_account')) {
                throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
            }
        }
        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            $this->paymentAccount($voucher, $line->account_id);
        }
        foreach ($this->ofKind($lines, VoucherLine::CHARGE) as $line) {
            if ($this->account($voucher, $line->account_id)->code !== (string) InstalmentSettings::get('interest_account')) {
                throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
            }
            $this->paymentAccount($voucher, $line->paid_from_account_id);
        }

        if ($lines->isEmpty() || (int) $voucher->paid_paisa !== $principal) {
            throw InstalmentSettings::refuse('amount_needed');
        }
        if ($plan->state !== InstalmentPlan::ACTIVE) {
            throw InstalmentSettings::refuse('not_running');
        }
        if ($principal > ($money = InstalmentMoney::of($plan))['owed']) {
            throw InstalmentSettings::refuse('more_than_left', ['left' => Money::show($money['left'])]);
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $plan = $this->plan($voucher);
        $none = ['party_id' => null, 'operation_id' => null, 'asset_id' => null];
        $rows = [];

        foreach ($this->ofKind($lines, VoucherLine::ACCOUNT) as $line) {
            $rows[] = ['account' => $line->account_id, 'debit' => (int) $line->amount_paisa, 'party_id' => $plan->party_id, 'operation_id' => $plan->operation_id, 'asset_id' => $plan->asset_id];
        }
        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            $rows[] = ['account' => $line->account_id, 'credit' => (int) $line->amount_paisa] + $none;
        }
        foreach ($this->ofKind($lines, VoucherLine::CHARGE) as $line) {
            $rows[] = ['account' => $line->account_id, 'debit' => (int) $line->amount_paisa, 'description' => $line->description, 'party_id' => null, 'operation_id' => $plan->operation_id, 'asset_id' => $plan->asset_id];
            $rows[] = ['account' => $line->paid_from_account_id, 'credit' => (int) $line->amount_paisa] + $none;
        }

        return $rows;
    }
}
