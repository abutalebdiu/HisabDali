<?php

namespace App\Modules\ServiceBooks\Support\Types;

use App\Modules\ServiceBooks\Support\BooksSettings;

/**
 * SF · service_fee (service_fee.v1, M81.11): the fee the buyer of a service pays HisabDali through the provider: Dr 1100 (buyer) / Cr 2130 (owed to HisabDali).
 * The provider only collects it, so it is no income. [To confirm with the accountant, G4.] Added by hand (batch 23).
 */
final class ServiceFeeType extends ServiceMoveType
{
    public function key(): string
    {
        return 'service_fee';
    }

    protected function accountCode(): string
    {
        return BooksSettings::FEE_ACCOUNT;
    }

    protected function side(): string
    {
        return 'credit';
    }
}
