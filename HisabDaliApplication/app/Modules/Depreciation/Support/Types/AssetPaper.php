<?php

namespace App\Modules\Depreciation\Support\Types;

use App\Models\Account;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Depreciation\Support\DepreciationSettings;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * M33.05 What the vouchers about the cost and depreciation of assets share.
 * Every line is an account line with its own side, asset and person, and
 * goes into the ledger as it stands; the money is a line too, since what a
 * sold asset brought can be more than what the books take out. Made only by
 * Books, Runs and Disposals; the meta says what the paper is about in money
 * (about_paisa) and how much of it is still owed (due_paisa). Added by hand
 * (batch 25).
 */
abstract class AssetPaper extends BaseVoucherType
{
    /** Accounts it may touch besides those of money. */
    abstract protected function codes(): array;

    /** May it touch the account an asset's cost stands on? */
    protected function touchesCost(): bool
    {
        return true;
    }

    public function auditPrefix(): string
    {
        return 'core.asset.'.$this->key();
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 499]]);
        $this->requirePositive($lines);
        $sums = ['debit' => 0, 'credit' => 0];
        $accounts = Account::withoutGlobalScope('business')->where('business_id', $voucher->business_id)->whereIn('id', $lines->pluck('account_id')->unique()->values())->get()->keyBy('id');

        foreach ($lines as $line) {
            $account = $accounts->get($line->account_id);
            $ok = $account !== null && (in_array($account->code, $this->codes(), true)
                || ($account->is_payment_account && $account->isActive())
                || ($this->touchesCost() && $account->subtype === 'fixed_asset' && ! in_array($account->code, (array) DepreciationSettings::get('not_cost_accounts'), true)));

            if (! $ok) {
                throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
            }

            if (! isset($sums[$line->side])) {
                throw new VoucherException('bad_side', __('vouchers.errors.bad_side'));
            }

            $sums[$line->side] += (int) $line->amount_paisa;
        }

        $this->balanced($sums);
        // The sum on the paper is what it is about (the cost, the price), not all that moves in the books.
        $about = (int) $voucher->metaValue('about_paisa', max($sums));
        $voucher->forceFill(['subtotal_paisa' => $about, 'discount_paisa' => 0, 'total_paisa' => $about, 'paid_paisa' => $about - (int) $voucher->metaValue('due_paisa', 0)]);
    }

    /** @param array{debit: int, credit: int} $sums */
    protected function balanced(array $sums): void
    {
        if ($sums['debit'] !== $sums['credit']) {
            throw new VoucherException('not_balanced', __('depreciation.errors.not_balanced'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return $lines->map(fn (VoucherLine $l) => ['account' => $l->account_id, $l->side => (int) $l->amount_paisa, 'asset_id' => $l->asset_id, 'party_id' => $l->party_id, 'operation_id' => null, 'description' => $l->description])->values()->all();
    }
}
