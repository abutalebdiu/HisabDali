<?php

namespace App\Modules\ConBills\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\ConBills\Support\ConBooks;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * M45.05 What the vouchers of a contractor's bills share: the header names
 * the client and the operation of the project; money carries neither, every
 * other line the operation, and 1100, 1170, 1175 and 2190 the client. Both
 * sides are written out line by line. [To confirm with the accountant.]
 * Added by hand (batch 28).
 */
abstract class ConType extends BaseVoucherType
{
    /** @return array<string, string> account code => its side */
    abstract protected function accounts(): array;

    /** debit: money in; credit: money out; null: no money. */
    abstract protected function moneySide(): ?string;

    public function auditPrefix(): string
    {
        return 'service.contractor.'.$this->key();
    }

    public function subtotalMode(): string
    {
        return 'debit_side';
    }

    /** Settled in themselves; only a bill leaves something to come. */
    public function paidOf(Voucher $voucher, Collection $lines): int
    {
        $paid = (int) $this->ofKind($lines, VoucherLine::PAYMENT)->sum('amount_paisa');

        return $paid > 0 ? $paid : (int) $lines->where('side', 'debit')->sum('amount_paisa');
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 200], VoucherLine::PAYMENT => [0, $this->moneySide() === null ? 0 : 1]]);
        $this->requirePositive($lines);
        $this->projectOf($voucher);

        foreach ($this->ofKind($lines, VoucherLine::ACCOUNT) as $line) {
            if (($this->accounts()[(string) $this->account($voucher, $line->account_id)->code] ?? null) !== $line->side) {
                throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
            }
        }

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            $this->paymentAccount($voucher, $line->account_id);
        }

        if ((int) $lines->sum(fn (VoucherLine $l) => ($this->sideOf($l) === 'debit' ? 1 : -1) * (int) $l->amount_paisa) !== 0) {
            throw new VoucherException('con_sides', __('con_bills.errors.voucher_sides'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return $lines->map(function (VoucherLine $line) use ($voucher) {
            $row = ['account' => $line->account_id, $this->sideOf($line) => (int) $line->amount_paisa, 'asset_id' => null];

            $account = $this->account($voucher, $line->account_id);

            if ($account->is_payment_account) {
                return $row + ['party_id' => null, 'operation_id' => null];
            }

            return $row + ['party_id' => in_array((string) $account->code, ConBooks::WITH_PARTY, true) ? $voucher->party_id : null, 'operation_id' => $line->operation_id ?? $voucher->operation_id, 'description' => $line->description];
        })->values()->all();
    }

    protected function sideOf(VoucherLine $line): string
    {
        return $line->line_kind === VoucherLine::PAYMENT ? (string) $this->moneySide() : (string) $line->side;
    }

    /** @throws VoucherException not a project of this business and client */
    protected function projectOf(Voucher $voucher): ?ConProject
    {
        $project = $voucher->operation_id === null ? null : ConProject::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('operation_id', $voucher->operation_id)->first();

        if ($project === null || $voucher->party_id === null || (string) $project->party_id !== (string) $voucher->party_id) {
            throw new VoucherException('con_parts', __('con_bills.errors.voucher_parts'));
        }

        return $project;
    }
}
