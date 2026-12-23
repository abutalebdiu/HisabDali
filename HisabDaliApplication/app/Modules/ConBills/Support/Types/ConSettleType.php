<?php

namespace App\Modules\ConBills\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\ConBills\Support\ConBooks;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/** WT · con_settle (con_settle.v1, M45.05): retention or security that does not come back: Dr 5995 / Cr 1170 or 1175; VAT or tax that stood apart is used or given up: Dr 5996 or 3020 / Cr 1180 or 1185, line by line for each project. [To confirm with the accountant.] Added by hand (batch 28). */
final class ConSettleType extends ConType
{
    private bool $several = false;

    public function key(): string
    {
        return 'con_settle';
    }

    protected function accounts(): array
    {
        return [ConBooks::LOST => 'debit', ConBooks::TAKEN => 'debit', ConBooks::OWNER => 'debit', ConBooks::RETENTION => 'credit', ConBooks::SECURITY => 'credit', ConBooks::APART['vat'] => 'credit', ConBooks::APART['tax'] => 'credit'];
    }

    protected function moneySide(): ?string
    {
        return null;
    }

    /** Tax is a private matter: the change log does not say how much. */
    public function auditsSum(): bool
    {
        return false;
    }

    /** VAT and tax of several projects may go in one voucher: then the lines name them, not the header. */
    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->several = $voucher->operation_id === null;

        if ($this->several && $lines->contains(fn (VoucherLine $l) => $l->operation_id === null || in_array((string) $this->account($voucher, $l->account_id)->code, ConBooks::WITH_PARTY, true))) {
            throw new VoucherException('con_parts', __('con_bills.errors.voucher_parts'));
        }

        parent::check($voucher, $lines);
    }

    protected function projectOf(Voucher $voucher): ?ConProject
    {
        return $this->several ? null : parent::projectOf($voucher);
    }
}
