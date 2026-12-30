<?php

namespace App\Modules\WorkWages\Support\Types;

use App\Modules\WorkWages\Support\Trades;

/** See WorkWagePayType. Added by hand (batch 47). */
final class GarageWagePayType extends WorkWagePayType
{
    protected function trade(): string
    {
        return Trades::GARAGE;
    }
}
