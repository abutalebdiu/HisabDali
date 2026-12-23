<?php

namespace App\Modules\ServiceBooks\Support;

use RuntimeException;

/** Something of a bill that cannot be written as it is: the problem is a key of lang service_books.problems. Added by hand (batch 23). */
class BooksException extends RuntimeException
{
    public function __construct(public readonly string $problem, public readonly ?string $note = null)
    {
        parent::__construct($problem.($note === null ? '' : ': '.$note));
    }
}
