<?php

namespace App\Modules\FreeInvoices\Support\Types;

use App\Modules\FreeInvoices\Support\ClientBooks;

/**
 * FR · free_receipt (free_receipt.v1, M47.02): the client's money. He pays:
 * Dr money or 1190, 5998 and 5999 fees, 1185 tax a bank took / Cr 1100 at
 * what the invoice stands at, 2190 an advance; an advance is set: Dr 2190 /
 * Cr 1100; it goes back: Dr 2190 / Cr money or 1190; what was paid on an
 * invoice becomes an advance: Dr 1100 / Cr 2190. The difference of the rates
 * is 4963 or 5997. [To confirm with the accountant.] Added by hand (batch 29).
 */
final class FreeReceiptType extends FreeType
{
    public function key(): string
    {
        return 'free_receipt';
    }

    protected function accounts(): array
    {
        return [ClientBooks::DUE => ['debit', 'credit'], ClientBooks::ADVANCE => ['debit', 'credit'], ClientBooks::WALLETS => ['debit', 'credit'], ClientBooks::TAX => ['debit'], ClientBooks::FEE => ['debit'], ClientBooks::TRANSFER => ['debit'],
            ClientBooks::GAINED => ['credit'], ClientBooks::LOST => ['debit']];
    }

    protected function takesMoney(): bool
    {
        return true;
    }
}
