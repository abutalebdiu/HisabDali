<?php

namespace App\Modules\LivestockBooks\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/** M30.02 What buying, selling and home use of animals and fish share. Added by hand (batch 25). */
abstract class LivestockType extends BaseVoucherType
{
    /** Codes an account line may stand on. @return list<string> */
    abstract protected function accountCodes(): array;

    public function auditPrefix(): string
    {
        return 'agri.livestock.'.$this->key();
    }

    protected function common(Voucher $voucher, Collection $lines): void
    {
        $this->requirePositive($lines);

        if ((int) $voucher->discount_paisa !== 0) {
            throw new VoucherException('discount_not_allowed', __('livestock_books.errors.no_discount'));
        }

        if ($voucher->party_id === null && (int) $voucher->paid_paisa < (int) $voucher->total_paisa) {
            throw new VoucherException('due_needs_party', __('livestock_books.errors.party'), ['field' => 'party_id']);
        }

        foreach ($this->ofKind($lines, VoucherLine::ACCOUNT) as $line) {
            if (! in_array($this->account($voucher, $line->account_id)->code, $this->accountCodes(), true)) {
                throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
            }
        }

        foreach ($this->ofKind($lines, VoucherLine::CHARGE) as $line) {
            $this->paymentAccount($voucher, $line->paid_from_account_id);
        }
    }

    /** The lines on the animal, group or pond: of the line itself, else of the voucher. Lines that share all are summed. */
    protected function unitRows(Voucher $voucher, Collection $lines, string $side): array
    {
        $rows = [];

        foreach ($this->ofKind($lines, VoucherLine::ACCOUNT) as $line) {
            $asset = $line->asset_id ?: $voucher->asset_id;
            $operation = $line->asset_id ? $line->operation_id : ($line->operation_id ?: $voucher->operation_id);
            $key = $line->account_id.'|'.$asset.'|'.$operation;
            $rows[$key] ??= ['account' => $line->account_id, $side => 0, 'party_id' => null, 'asset_id' => $asset, 'operation_id' => $operation];
            $rows[$key][$side] += (int) $line->amount_paisa;
        }

        return array_values($rows);
    }

    protected function paymentRows(Collection $lines, string $side): array
    {
        return $this->ofKind($lines, VoucherLine::PAYMENT)
            ->map(fn (VoucherLine $l) => ['account' => $l->account_id, $side => (int) $l->amount_paisa, 'party_id' => null, 'asset_id' => null, 'operation_id' => null])->all();
    }

    protected function dueRow(Voucher $voucher, string $account, string $side): array
    {
        return ['account' => $account, $side => (int) $voucher->total_paisa - (int) $voucher->paid_paisa, 'party_id' => $voucher->party_id, 'asset_id' => null, 'operation_id' => null];
    }

    /** Carriage is a cost of the animal or batch it was paid for: of its own line, when several share it (batch 47), else of the voucher. */
    protected function transportRows(Voucher $voucher, Collection $lines): array
    {
        $rows = [];

        foreach ($this->ofKind($lines, VoucherLine::CHARGE) as $line) {
            $rows[] = ['account' => $line->account_id, 'debit' => (int) $line->amount_paisa, 'party_id' => null, 'asset_id' => $line->asset_id ?: $voucher->asset_id, 'operation_id' => $line->operation_id ?: $voucher->operation_id];
            $rows[] = ['account' => $line->paid_from_account_id, 'credit' => (int) $line->amount_paisa, 'party_id' => null, 'asset_id' => null, 'operation_id' => null];
        }

        return $rows;
    }
}
