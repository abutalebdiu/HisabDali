<?php

namespace App\Modules\BookWarnings\Support;

use RuntimeException;

/** M36.06 A refusal in the person's words (book_warnings.errors.*). Added by hand (batch 24). */
final class WarningException extends RuntimeException
{
    public function __construct(string $key, array $values = [])
    {
        parent::__construct(__('book_warnings.errors.'.$key, $values));
    }
}
