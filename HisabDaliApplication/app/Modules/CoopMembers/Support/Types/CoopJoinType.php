<?php

namespace App\Modules\CoopMembers\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\CoopMembers\Support\CoopBooks;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * GJ · coop_join (coop_join.v1, M49.01): admission fee and shares of a
 * member, as Support\Shares says. meta.kind: take (Dr money / Cr 4977, 3060),
 * old (Dr 3030 / Cr 3060), hand (Dr 3060 meta.from_party_id / Cr 3060).
 * [To confirm with the accountant.] Added by hand (batch 30).
 */
final class CoopJoinType extends BaseVoucherType
{
    /** The counterpart of what was there before the books (as opening_balance). */
    private const OPENING = '3030';

    public function key(): string
    {
        return 'coop_join';
    }

    public function auditPrefix(): string
    {
        return 'community.association.'.$this->key();
    }

    /** What somebody gave stays out of the change log (Vouchers::create). */
    public function auditsSum(): bool
    {
        return false;
    }

    /** Nothing is ever owed on it: what is still to come for shares stands in the register. */
    public function paidOf(Voucher $voucher, Collection $lines): int
    {
        return (int) $this->ofKind($lines, VoucherLine::ACCOUNT)->sum('amount_paisa');
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $kind = self::kind($voucher);
        $money = $kind === 'take' ? 1 : 0;
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1 + $money], VoucherLine::PAYMENT => [$money, $money]]);
        $this->requirePositive($lines);
        $parts = $this->ofKind($lines, VoucherLine::ACCOUNT);

        if ($voucher->party_id === null || $parts->contains(fn (VoucherLine $l) => $l->side !== 'credit') || ($money === 1 && (int) $parts->sum('amount_paisa') !== (int) $this->ofKind($lines, VoucherLine::PAYMENT)->first()->amount_paisa)) {
            throw new VoucherException('coop_parts', __('coop_members.errors.voucher_parts'));
        }

        $money === 1 && $this->paymentAccount($voucher, $this->ofKind($lines, VoucherLine::PAYMENT)->first()->account_id);
        $codes = $parts->map(fn (VoucherLine $l) => (string) $this->account($voucher, $l->account_id)->code);

        if ($codes->unique()->count() !== $codes->count() || $codes->diff($kind === 'take' ? [CoopBooks::FEES, CoopBooks::SHARES] : [CoopBooks::SHARES])->isNotEmpty()) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }

        $from = (string) ($voucher->meta['from_party_id'] ?? '');

        if ($kind === 'hand' && ($from === (string) $voucher->party_id || ! Str::isUuid($from) || ! Party::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->whereKey($from)->exists())) {
            throw new VoucherException('coop_parts', __('coop_members.errors.voucher_parts'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $rows = [];

        foreach ($lines as $line) {
            $sum = (int) $line->amount_paisa;

            if ($line->line_kind === VoucherLine::PAYMENT) {
                $rows[] = ['account' => $line->account_id, 'debit' => $sum, 'party_id' => null];

                continue;
            }

            self::kind($voucher) === 'old' && $rows[] = ['account' => self::OPENING, 'debit' => $sum, 'party_id' => null];
            self::kind($voucher) === 'hand' && $rows[] = ['account' => $line->account_id, 'debit' => $sum, 'party_id' => (string) $voucher->meta['from_party_id']];
            $rows[] = ['account' => $line->account_id, 'credit' => $sum, 'party_id' => $voucher->party_id];
        }

        return $rows;
    }

    public static function kind(Voucher $voucher): string
    {
        $kind = $voucher->meta['kind'] ?? 'take';

        return in_array($kind, ['old', 'hand'], true) ? $kind : 'take';
    }
}
