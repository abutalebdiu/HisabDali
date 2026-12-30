<?php

namespace App\Modules\WorkWages\Support\Types;

use App\Modules\WorkWages\Support\Trades;

/** See WorkWageType. Added by hand (batch 47). */
final class GarageWageType extends WorkWageType
{
    protected function trade(): string
    {
        return Trades::GARAGE;
    }
}
