<?php

namespace App\Modules\WorkWages\Support\Types;

use App\Modules\WorkWages\Support\Trades;

/** See WorkWageType. Added by hand (batch 42). */
final class FurnitureWageType extends WorkWageType
{
    protected function trade(): string
    {
        return Trades::FURNITURE;
    }
}
