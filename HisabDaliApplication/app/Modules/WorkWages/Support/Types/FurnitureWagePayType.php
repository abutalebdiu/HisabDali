<?php

namespace App\Modules\WorkWages\Support\Types;

use App\Modules\WorkWages\Support\Trades;

/** See WorkWagePayType. Added by hand (batch 42). */
final class FurnitureWagePayType extends WorkWagePayType
{
    protected function trade(): string
    {
        return Trades::FURNITURE;
    }
}
