<?php

namespace App\Modules\Imports\Support;

use RuntimeException;

/**
 * M26.10 A refusal of the import (bad file, has errors, cannot undo ...).
 * The message is the person's text in the page language; codeKey says
 * which rule refused. Added by hand.
 */
class ImportException extends RuntimeException
{
    /** @param  array<string, mixed>  $context */
    public function __construct(public readonly string $codeKey, string $message, public readonly array $context = [])
    {
        parent::__construct($message);
    }
}
