<?php

namespace App\Support\Business;

use App\Modules\Ledger\Support\BooksLock;
use Illuminate\Database\Eloquent\Builder;

/**
 * Queries on Business. lockForUpdate() takes the one lock of the books
 * (BooksLock::MODE): one writer at a time as before, but a row somebody has
 * just saved of the same business (a new customer) does not stand in the
 * way. With FOR UPDATE two people who had each written a new customer waited
 * for each other, and one of them had to press again. Added by hand (batch 51).
 *
 * @extends Builder<\App\Models\Business>
 */
class BusinessBuilder extends Builder
{
    public function lockForUpdate(): static
    {
        $this->query->lock(BooksLock::MODE);

        return $this;
    }
}
