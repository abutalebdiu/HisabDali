<?php

namespace App\Modules\WorkWages\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\WorkWages\Support\Trades;
use Illuminate\Support\Collection;

/**
 * WG, UG, XG · factory_wage, furniture_wage, brick_wage (…v1; M70.03, M71.03,
 * M72.03): the wages of one person for a reckoning.
 *
 *   Dr 5140 (the person)   one line for each order or season the work was for (operation_id of the line), one without
 *   Cr 2020 (the person)   one of the staff; 2010 for a contractor who is a supplier (the sardar of a brick kiln, meta.contract)
 *
 * No money moves. [To confirm with the accountant, G4.] Added by hand (batch 42).
 */
abstract class WorkWageType extends BaseVoucherType
{
    /** One of Trades. */
    abstract protected function trade(): string;

    public function key(): string
    {
        return Trades::get($this->trade())['wage'];
    }

    public function auditPrefix(): string
    {
        return Trades::get($this->trade())['area'].'.wage.'.$this->key();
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
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [2, 200]]);
        $this->requirePositive($lines);
        [$cost, $owed] = [$lines->where('side', 'debit'), $lines->where('side', 'credit')];

        if ($voucher->party_id === null || $cost->isEmpty() || $owed->count() !== 1 || (int) $cost->sum('amount_paisa') !== (int) $owed->first()->amount_paisa) {
            throw new VoucherException('work_wage_parts', __('work_wages.errors.voucher_parts'));
        }

        $to = data_get($voucher->meta, 'contract') ? '2010' : '2020';

        if ((string) $this->account($voucher, $owed->first()->account_id)->code !== $to || $cost->contains(fn (VoucherLine $l) => (string) $this->account($voucher, $l->account_id)->code !== '5140')) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return $lines->map(fn (VoucherLine $line) => ['account' => $line->account_id, $line->side => (int) $line->amount_paisa, 'party_id' => $voucher->party_id, 'operation_id' => $line->side === 'debit' ? $line->operation_id : null, 'asset_id' => null, 'description' => $line->description])->values()->all();
    }
}
