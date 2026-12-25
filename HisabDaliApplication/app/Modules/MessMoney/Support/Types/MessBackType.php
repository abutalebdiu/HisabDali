<?php

namespace App\Modules\MessMoney\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Mess\Support\Mess;
use Illuminate\Support\Collection;

/** EB · mess_back (mess_back.v1, M54.04): money paid back to a member: Dr 2230 (the member) / Cr cash, bank or wallet. Added by hand (batch 33). */
final class MessBackType extends MessType
{
    public function key(): string
    {
        return 'mess_back';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireMember($voucher);
        $this->requireKinds($lines, [VoucherLine::PAYMENT => [1, 1]]);
        $this->requirePositive($lines);
        $this->paymentAccount($voucher, $lines->first()->account_id);
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $amount = (int) $lines->first()->amount_paisa;

        return [
            ['account' => Mess::ACCOUNT, 'debit' => $amount, 'party_id' => $voucher->party_id],
            ['account' => $lines->first()->account_id, 'credit' => $amount, 'party_id' => null],
        ];
    }
}
