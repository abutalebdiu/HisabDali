<?php

namespace App\Modules\SackAdvances\Database\Seeders;

use App\Models\Business;

/**
 * M61.04 Part of the demo of a rice mill and cold storage (RiceMillDemoSeeder).
 * Nothing is made on purpose: advances against sacks are shut for everybody
 * until an admin has written the papers down, and a demo opens no such door.
 * So the demo shows the page that says why it is shut and what to bring.
 * Added by hand (batch 37).
 */
final class SackAdvanceDemo
{
    public static function fill(Business $business, string $userId): void {}
}
