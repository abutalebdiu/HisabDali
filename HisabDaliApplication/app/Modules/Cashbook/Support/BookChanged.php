<?php

namespace App\Modules\Cashbook\Support;

use RuntimeException;

/**
 * The book balance changed between the preview and the save of a cash
 * count (FR-M13.02-11, rule book_changed, MSG-M13.02-15). Nothing is saved.
 */
final class BookChanged extends RuntimeException
{
    public function __construct(public readonly int $book)
    {
        parent::__construct('book_changed');
    }
}
