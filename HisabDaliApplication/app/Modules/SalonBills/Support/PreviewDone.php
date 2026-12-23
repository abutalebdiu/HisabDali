<?php

namespace App\Modules\SalonBills\Support;

use App\Modules\SalonBills\Models\SalonBill;
use RuntimeException;

/** Thrown to take a tried bill back again (Bills::preview); never seen by anybody. Added by hand (batch 26). */
final class PreviewDone extends RuntimeException
{
    public function __construct(public readonly SalonBill $bill)
    {
        parent::__construct('preview');
    }
}
