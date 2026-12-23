<?php

namespace App\Modules\Depreciation\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Depreciation\Support\DepreciationSettings;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * DN · depreciation (depreciation.v1, M33.05): what assets lost in a period,
 * one line for each: Dr 5970 (asset) / Cr 1490 (asset). No money moves.
 * (DP was taken by the daily deposit.) Added by hand (batch 25).
 */
final class DepreciationType extends AssetPaper
{
    public function key(): string
    {
        return 'depreciation';
    }

    protected function codes(): array
    {
        return [DepreciationSettings::EXPENSE];
    }

    protected function touchesCost(): bool
    {
        return false;
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        parent::check($voucher, $lines);

        foreach ($lines as $line) {
            if ($line->asset_id === null || $line->side !== 'debit') {
                throw new VoucherException('bad_line', __('depreciation.errors.not_balanced'));
            }
        }

        if ($this->account($voucher, $lines->first()->account_id)->code !== DepreciationSettings::EXPENSE || $lines->pluck('account_id')->unique()->count() !== 1) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }
    }

    /** One line stands for both sides. */
    protected function balanced(array $sums): void {}

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return $lines->flatMap(fn (VoucherLine $l) => [
            ['account' => $l->account_id, 'debit' => (int) $l->amount_paisa, 'asset_id' => $l->asset_id, 'party_id' => null, 'operation_id' => null],
            ['account' => DepreciationSettings::ACCUMULATED, 'credit' => (int) $l->amount_paisa, 'asset_id' => $l->asset_id, 'party_id' => null, 'operation_id' => null],
        ])->values()->all();
    }
}
