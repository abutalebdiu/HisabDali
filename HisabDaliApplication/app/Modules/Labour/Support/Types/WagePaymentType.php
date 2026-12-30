<?php

namespace App\Modules\Labour\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Labour\Support\LabourSettings;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * WP · wage_payment (wage_payment.v2, M07.03): wages given to a worker, in
 * money, out of his advance, or both: Dr 2020 (the worker), all of it / Cr
 * the account of the money, Cr 1110 (the worker) what is taken off. At most
 * one line of each. Payments of before batch 50 have their own entry
 * (wage_payment.v1, WagePosting). Added by hand (batch 50).
 */
final class WagePaymentType extends BaseVoucherType
{
    public function key(): string
    {
        return 'wage_payment';
    }

    public function postingRule(Voucher $voucher): string
    {
        return 'wage_payment.v2';
    }

    public function auditPrefix(): string
    {
        return 'agri.labor.wage_payment';
    }

    /** What somebody gets stays out of the change log (Vouchers::create). */
    public function auditsSum(): bool
    {
        return false;
    }

    public function memo(Voucher $voucher): ?string
    {
        return mb_substr((string) __('wage_payments.memo', ['name' => $voucher->party?->name], 'bn'), 0, 250);
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::PAYMENT => [1, 2]]);
        $this->requirePositive($lines);

        if ($voucher->party_id === null) {
            throw new VoucherException('wage_party', __('wage_advances.errors.voucher_party'));
        }

        [$offs, $money] = $lines->partition(fn (VoucherLine $l) => $this->isOff($voucher, $l));
        $money->each(fn (VoucherLine $l) => $this->paymentAccount($voucher, $l->account_id));

        // One of each at most; an advance is always that of the same worker.
        if ($offs->count() > 1 || $money->count() > 1 || $offs->contains(fn (VoucherLine $l) => $l->party_id !== null && $l->party_id !== $voucher->party_id)) {
            throw new VoucherException('wage_parts', __('wage_advances.errors.voucher_parts'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $none = ['operation_id' => null, 'asset_id' => null];

        return [
            ['account' => LabourSettings::account('wages_payable'), 'debit' => (int) $lines->sum('amount_paisa'), 'party_id' => $voucher->party_id] + $none,
            ...$lines->map(fn (VoucherLine $l) => ['account' => $l->account_id, 'credit' => (int) $l->amount_paisa, 'party_id' => $this->isOff($voucher, $l) ? $voucher->party_id : null] + $none)->values()->all(),
        ];
    }

    private function isOff(Voucher $voucher, VoucherLine $line): bool
    {
        return (string) $this->account($voucher, $line->account_id)->code === LabourSettings::account('advance');
    }
}
