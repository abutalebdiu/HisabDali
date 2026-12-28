<?php

namespace App\Modules\MfsEntries\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * M65 What the vouchers of an agent have in common: account lines only, each
 * on a cash, bank or wallet account of the business (a float is one of them),
 * and the commission (4994) on the credit side. Both sides are equal. No
 * party: whose money it was is never kept. [To confirm with the accountant.]
 * Added by hand (batch 39).
 */
abstract class MfsVoucher extends BaseVoucherType
{
    public const COMMISSION = '4994';

    public function memo(Voucher $voucher): ?string
    {
        return __('vouchers.types.'.$this->key(), [], 'bn').' '.$voucher->number;
    }

    public function subtotalMode(): string
    {
        return 'debit_side';
    }

    /** Money only changes places: nobody owes anything after it. @param Collection<int, VoucherLine> $lines */
    public function paidOf(Voucher $voucher, Collection $lines): int
    {
        return (int) $lines->where('side', 'debit')->sum('amount_paisa');
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [2, 4]]);
        $this->requirePositive($lines);
        $sum = ['debit' => 0, 'credit' => 0];
        $commission = 0;

        foreach ($lines as $line) {
            $sum[$line->side] += (int) $line->amount_paisa;

            if ((string) $this->account($voucher, $line->account_id)->code === self::COMMISSION) {
                $line->side === 'credit' || throw new VoucherException('mfs_parts', __('mfs_entries.errors.voucher_parts'));
                $commission += (int) $line->amount_paisa;
            } else {
                $this->paymentAccount($voucher, $line->account_id);
            }
        }

        if ($sum['debit'] !== $sum['credit'] || $voucher->party_id !== null || ! $this->fits($lines, $commission, $sum['debit'])) {
            throw new VoucherException('mfs_parts', __('mfs_entries.errors.voucher_parts'));
        }
    }

    /** What this one type asks besides. @param Collection<int, VoucherLine> $lines */
    abstract protected function fits(Collection $lines, int $commission, int $total): bool;

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return $lines->map(fn (VoucherLine $line) => ['account' => $line->account_id, $line->side => (int) $line->amount_paisa, 'party_id' => null, 'operation_id' => null, 'asset_id' => null, 'description' => $line->description])->values()->all();
    }
}
