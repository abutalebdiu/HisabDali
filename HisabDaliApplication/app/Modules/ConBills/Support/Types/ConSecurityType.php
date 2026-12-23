<?php

namespace App\Modules\ConBills\Support\Types;

use App\Modules\ConBills\Support\ConBooks;

/** WS · con_security (con_security.v1, M45.05): security money for a tender or a work is given: Dr 1175 (client, project) / Cr money. [To confirm with the accountant.] Added by hand (batch 28). */
final class ConSecurityType extends ConType
{
    public function key(): string
    {
        return 'con_security';
    }

    protected function accounts(): array
    {
        return [ConBooks::SECURITY => 'debit'];
    }

    protected function moneySide(): ?string
    {
        return 'credit';
    }
}
