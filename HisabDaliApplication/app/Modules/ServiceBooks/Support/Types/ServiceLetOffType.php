<?php

namespace App\Modules\ServiceBooks\Support\Types;

use App\Modules\ServiceBooks\Support\BooksSettings;

/**
 * SD · service_let_off (service_let_off.v1, M81.11): what of a service bill the buyer need not pay (ছাড়): Dr 4970, income down on a line of its own (job card) / Cr 1100 (buyer).
 * meta.allocations names the sale it closes, as in a collection. [To confirm with the accountant, G4.] Added by hand (batch 23).
 */
final class ServiceLetOffType extends ServiceMoveType
{
    public function key(): string
    {
        return 'service_let_off';
    }

    protected function accountCode(): string
    {
        return BooksSettings::LET_OFF_ACCOUNT;
    }

    protected function side(): string
    {
        return 'debit';
    }
}
