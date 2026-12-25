<?php

namespace App\Modules\MessMoney\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Mess\Support\Mess;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/** EH · mess_share (mess_share.v1, M54.05): the end of a month: Dr 2230 each member, his part in the costs / Cr 4991, together exactly the costs of the month. A line of the other side (side credit) gives something back. Written by Support\Months only. Added by hand (batch 33). */
final class MessShareType extends MessType
{
    public function key(): string
    {
        return 'mess_share';
    }

    public function subtotalMode(): string
    {
        return 'debit_side';
    }

    public function paidOf(Voucher $voucher, Collection $lines): int
    {
        return 0;
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 490]]);
        $this->requirePositive($lines);

        foreach ($lines as $line) {
            if ($line->party_id === null || $this->account($voucher, $line->account_id)->code !== Mess::ACCOUNT) {
                throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
            }
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $rows = $lines->map(fn (VoucherLine $line) => ['account' => $line->account_id, $line->side === 'credit' ? 'credit' : 'debit' => (int) $line->amount_paisa, 'party_id' => $line->party_id])->values()->all();
        $net = (int) $lines->where('side', '<>', 'credit')->sum('amount_paisa') - (int) $lines->where('side', 'credit')->sum('amount_paisa');

        if ($net !== 0) {
            $rows[] = ['account' => Mess::SHARED, $net > 0 ? 'credit' : 'debit' => abs($net), 'party_id' => null];
        }

        return $rows;
    }
}
