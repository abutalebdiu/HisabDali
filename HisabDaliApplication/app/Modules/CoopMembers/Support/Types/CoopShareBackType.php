<?php

namespace App\Modules\CoopMembers\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\CoopMembers\Support\CoopBooks;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/** GB · coop_share_back (coop_share_back.v1, M49.01): money of shares given back: Dr 3060 (member) / Cr money. [To confirm with the accountant.] Added by hand (batch 30). */
final class CoopShareBackType extends BaseVoucherType
{
    public function key(): string
    {
        return 'coop_share_back';
    }

    public function auditPrefix(): string
    {
        return 'community.association.'.$this->key();
    }

    /** What somebody got stays out of the change log (Vouchers::create). */
    public function auditsSum(): bool
    {
        return false;
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1], VoucherLine::PAYMENT => [1, 1]]);
        $this->requirePositive($lines);
        [$shares, $money] = [$this->ofKind($lines, VoucherLine::ACCOUNT)->first(), $this->ofKind($lines, VoucherLine::PAYMENT)->first()];
        $this->paymentAccount($voucher, $money->account_id);

        if ($voucher->party_id === null || $shares->side !== 'debit' || (int) $shares->amount_paisa !== (int) $money->amount_paisa) {
            throw new VoucherException('coop_parts', __('coop_members.errors.voucher_parts'));
        }

        if ((string) $this->account($voucher, $shares->account_id)->code !== CoopBooks::SHARES) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return $lines->map(fn (VoucherLine $l) => $l->line_kind === VoucherLine::PAYMENT
            ? ['account' => $l->account_id, 'credit' => (int) $l->amount_paisa, 'party_id' => null]
            : ['account' => $l->account_id, 'debit' => (int) $l->amount_paisa, 'party_id' => $voucher->party_id])->values()->all();
    }
}
