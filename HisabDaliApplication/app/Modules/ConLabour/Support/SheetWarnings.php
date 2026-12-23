<?php

namespace App\Modules\ConLabour\Support;

use RuntimeException;

/** Things on a sheet the person should look at; it is saved once they say yes. Added by hand (batch 28). */
final class SheetWarnings extends RuntimeException
{
    /** @param list<string> $words */
    public function __construct(public readonly array $words)
    {
        parent::__construct('warnings');
    }
}
