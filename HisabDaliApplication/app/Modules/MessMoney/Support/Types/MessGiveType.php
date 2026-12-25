<?php

namespace App\Modules\MessMoney\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Mess\Support\Mess;
use Illuminate\Support\Collection;

/** EG · mess_give (mess_give.v1, M54.04): a member gives money to the mess: Dr cash, bank or wallet / Cr 2230 (the member). Added by hand (batch 33). */
final class MessGiveType extends MessType
{
    public function key(): string
    {
        return 'mess_give';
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
            ['account' => $lines->first()->account_id, 'debit' => $amount, 'party_id' => null],
            ['account' => Mess::ACCOUNT, 'credit' => $amount, 'party_id' => $voucher->party_id],
        ];
    }
}
