<?php

namespace App\Modules\FreeInvoices\Support\Types;

use App\Models\Voucher;
use App\Modules\FreeInvoices\Support\ClientBooks;
use Illuminate\Support\Collection;

/** FV · free_invoice (free_invoice.v1, M47.02): Dr 1100 the client / Cr 4962 the project, in taka at the rate of the day. [To confirm with the accountant.] Added by hand (batch 29). */
final class FreeInvoiceType extends FreeType
{
    public function key(): string
    {
        return 'free_invoice';
    }

    protected function accounts(): array
    {
        return [ClientBooks::DUE => ['debit'], ClientBooks::INCOME => ['credit']];
    }

    protected function takesMoney(): bool
    {
        return false;
    }

    /** All of it is still to come. */
    public function paidOf(Voucher $voucher, Collection $lines): int
    {
        return 0;
    }
}
