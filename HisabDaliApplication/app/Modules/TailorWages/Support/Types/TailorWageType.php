<?php

namespace App\Modules\TailorWages\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/** DM · tailor_wage (tailor_wage.v1, M62.04): the piece wages of one tailor for the pieces of a reckoning: Dr 5140 (the person) / Cr 2020 (the person). No money moves. [To confirm with the accountant.] Added by hand (batch 38). */
final class TailorWageType extends BaseVoucherType
{
    public function key(): string
    {
        return 'tailor_wage';
    }

    public function auditPrefix(): string
    {
        return 'commerce.tailoring.wage.'.$this->key();
    }

    /** What somebody earns stays out of the change log (Vouchers::create). */
    public function auditsSum(): bool
    {
        return false;
    }

    /** The journal is open to more people than the pay: whose it is and the words written with it stay out of it. */
    public function memo(Voucher $voucher): ?string
    {
        return __('vouchers.types.'.$this->key(), [], 'bn').' '.$voucher->number;
    }

    public function subtotalMode(): string
    {
        return 'debit_side';
    }

    /** Settled in itself: what the person is owed is read from the ledger. */
    public function paidOf(Voucher $voucher, Collection $lines): int
    {
        return (int) $lines->where('side', 'debit')->sum('amount_paisa');
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [2, 2]]);
        $this->requirePositive($lines);
        [$cost, $owed] = [$lines->firstWhere('side', 'debit'), $lines->firstWhere('side', 'credit')];

        if ($cost === null || $owed === null || (int) $cost->amount_paisa !== (int) $owed->amount_paisa || $voucher->party_id === null) {
            throw new VoucherException('tailor_wage_parts', __('tailor_wages.errors.voucher_parts'));
        }

        if ((string) $this->account($voucher, $cost->account_id)->code !== '5140' || (string) $this->account($voucher, $owed->account_id)->code !== '2020') {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return $lines->map(fn (VoucherLine $line) => ['account' => $line->account_id, $line->side => (int) $line->amount_paisa, 'party_id' => $voucher->party_id, 'operation_id' => null, 'asset_id' => null, 'description' => $line->description])->values()->all();
    }
}
