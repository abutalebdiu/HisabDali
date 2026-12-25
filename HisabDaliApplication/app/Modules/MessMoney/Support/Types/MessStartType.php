<?php

namespace App\Modules\MessMoney\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Mess\Support\Mess;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/** ET · mess_start (mess_start.v1, M54.04): what a member had paid in, or owed, before the mess used HisabDali: Dr 3030 / Cr 2230 (the member), or the other way round when he owed (side debit). Written by Support\Opening only. Added by hand (batch 33). */
final class MessStartType extends MessType
{
    public function key(): string
    {
        return 'mess_start';
    }

    public function subtotalMode(): string
    {
        return 'all_lines';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireMember($voucher);
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1]]);
        $this->requirePositive($lines);

        if ($this->account($voucher, $lines->first()->account_id)->code !== Mess::ACCOUNT) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $line = $lines->first();
        $amount = (int) $line->amount_paisa;
        $owes = $line->side === 'debit';

        return [
            ['account' => $line->account_id, $owes ? 'debit' : 'credit' => $amount, 'party_id' => $voucher->party_id],
            ['account' => '3030', $owes ? 'credit' : 'debit' => $amount, 'party_id' => null],
        ];
    }
}
