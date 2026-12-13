<?php

namespace App\Modules\Labour\Support;

use RuntimeException;

/** A payment above what the worker is owed (FR-M07.02-09, MSG-M07.02-05). $owed is in paisa. */
class WageOverpaid extends RuntimeException
{
    public function __construct(public readonly int $owed)
    {
        parent::__construct('more than owed');
    }
}
