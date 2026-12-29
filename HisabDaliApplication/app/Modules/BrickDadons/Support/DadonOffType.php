<?php

namespace App\Modules\BrickDadons\Support;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * DJ · brick_dadon_off (brick_dadon_off.v1, M72.03): what somebody lent by
 * the kiln (a loan of M13.05) gives back out of what he earned. No money moves.
 *
 *   Dr 2020 (the person)   one of the staff; 2010 for a sardar who is a contractor (meta.contract)
 *   Cr 1120 (the person, his loan)   one line for each loan (operation_id of the line)
 *
 * Never more than he earned and is still owed, and never more than the loan:
 * BrickDadons, the only writer, looks under a lock. [To confirm with the
 * accountant, G4; the legal side with a lawyer.] Added by hand (batch 42).
 */
final class DadonOffType extends BaseVoucherType
{
    public const LENT = '1120';

    public function key(): string
    {
        return 'brick_dadon_off';
    }

    public function auditPrefix(): string
    {
        return 'commerce.brick.dadon.off';
    }

    /** What somebody owes stays out of the change log (Vouchers::create). */
    public function auditsSum(): bool
    {
        return false;
    }

    public function memo(Voucher $voucher): ?string
    {
        return __('vouchers.types.'.$this->key(), [], 'bn').' '.$voucher->number;
    }

    public function subtotalMode(): string
    {
        return 'debit_side';
    }

    public function paidOf(Voucher $voucher, Collection $lines): int
    {
        return (int) $lines->where('side', 'debit')->sum('amount_paisa');
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [2, 100]]);
        $this->requirePositive($lines);
        [$owed, $lent] = [$lines->where('side', 'debit'), $lines->where('side', 'credit')];

        if ($voucher->party_id === null || $owed->count() !== 1 || $lent->isEmpty() || (int) $lent->sum('amount_paisa') !== (int) $owed->first()->amount_paisa || $lent->contains(fn (VoucherLine $l) => $l->operation_id === null)) {
            throw new VoucherException('dadon_parts', __('brick_dadons.errors.voucher_parts'));
        }

        $from = data_get($voucher->meta, 'contract') ? '2010' : '2020';

        if ((string) $this->account($voucher, $owed->first()->account_id)->code !== $from || $lent->contains(fn (VoucherLine $l) => (string) $this->account($voucher, $l->account_id)->code !== self::LENT)) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return $lines->map(fn (VoucherLine $line) => ['account' => $line->account_id, $line->side => (int) $line->amount_paisa, 'party_id' => $voucher->party_id, 'operation_id' => $line->side === 'credit' ? $line->operation_id : null, 'asset_id' => null, 'description' => $line->description])->values()->all();
    }
}
