<?php

namespace App\Modules\MessMoney\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Mess\Support\Mess;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/** EO · mess_own_cost (mess_own_cost.v1, M54.03): a member paid the bazar or a bill from his own pocket: Dr heading of the cost / Cr 2230 (the member). The money of the mess does not move. Added by hand (batch 33). */
final class MessOwnCostType extends MessType
{
    public function key(): string
    {
        return 'mess_own_cost';
    }

    /** Paid at once, by the member: nothing stays owed to a shop. */
    public function paidOf(Voucher $voucher, Collection $lines): int
    {
        return (int) $lines->sum('amount_paisa');
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireMember($voucher);
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 50]]);
        $this->requirePositive($lines);

        foreach ($lines as $line) {
            $account = $this->account($voucher, $line->account_id);

            if ($account->account_type !== 'expense' || ! $account->isActive()) {
                throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
            }
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $rows = $lines->map(fn (VoucherLine $line) => ['account' => $line->account_id, 'debit' => (int) $line->amount_paisa, 'party_id' => null, 'description' => $line->description])->values()->all();
        $rows[] = ['account' => Mess::ACCOUNT, 'credit' => (int) $lines->sum('amount_paisa'), 'party_id' => $voucher->party_id];

        return $rows;
    }
}
